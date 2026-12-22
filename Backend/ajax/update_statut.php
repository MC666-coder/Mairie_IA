<?php
require_once __DIR__ . '/../Config/session_init.php';
require_once __DIR__ . '/../Middleware/auth.php';
$agent_id = exiger_agent(); // endpoint réservé aux agents connectés
verifier_csrf();            // POST : jeton CSRF obligatoire
ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../Config/db.php';
require_once __DIR__ . '/../Fonctions/notifications_citoyen.php'; // notification + e-mail au citoyen
require_once __DIR__ . '/../Fonctions/historique_demande.php';     // mentionOrigineIA()

// Vérification ID demande
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    echo json_encode(["success" => false, "message" => "ID de demande invalide."]);
    exit;
}

$demande_id = intval($_GET['id']);
require_once __DIR__ . '/../Fonctions/acces_demandes.php';
$demandeDroits = exigerDroitDemande($pdo, $demande_id, 'peutTraiterDemande'); // statut : droit de traiter la demande
$nouveau_statut = $_POST['statut'] ?? null;

// Clôturer, ou rouvrir une demande clôturée : responsable du service ou direction
if (($nouveau_statut === 'cloturee' || $demandeDroits['statut'] === 'cloturee')
    && $nouveau_statut !== $demandeDroits['statut'] && !peutCloturerDemande($demandeDroits)) {
    refuser_acces(403, 'Seul le responsable du service (ou la direction) peut clôturer ou rouvrir une demande. Passez-la en « Résolue ».');
}

if (!$nouveau_statut) {
    echo json_encode(["success" => false, "message" => "Statut manquant."]);
    exit;
}

// Liste blanche : seules les valeurs de l'ENUM `demandes.statut` sont acceptées
// (empêche l'injection de HTML/JavaScript dans l'historique — faille XSS)
$statuts_autorises = [
    'nouvelle'   => 'Nouvelle',
    'analyse_ia' => 'Analyse IA',
    'en_cours'   => 'En cours',
    'en_attente' => 'En attente',
    'resolue'    => 'Résolue',
    'cloturee'   => 'Clôturée',
];
if (!is_string($nouveau_statut) || !isset($statuts_autorises[$nouveau_statut])) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Statut invalide."]);
    exit;
}

/* Vérification avant clôture (cloture_demande.php), faite ICI par le serveur :
   1. sans « confirme », on renvoie la liste de contrôle (la fenêtre l'affiche) ;
   2. un point en rouge oblige à écrire pourquoi on clôture quand même. */
$problemesCloture = [];
$justification = '';
$regroupees = [];        // demandes du groupe encore ouvertes (si c'est une demande principale)
$avecGroupe = false;     // clôturer aussi le groupe ?
if ($nouveau_statut === 'cloturee' && $demandeDroits['statut'] !== 'cloturee') {
    require_once __DIR__ . '/../Fonctions/cloture_demande.php';
    $controles = controlesCloture($pdo, $demandeDroits);
    // Signalements regroupés : la demande principale peut clôturer tout son groupe (groupe=1).
    // Pour chaque demande du groupe : réponse envoyée ? message du citoyen sans réponse ?
    if (empty($demandeDroits['demande_principale_id'])) {
        require_once __DIR__ . '/../Fonctions/regroupement_demandes.php';
        $regroupees = array_values(array_filter(demandesRegroupees($pdo, $demande_id),
            fn ($r) => $r['statut'] !== 'cloturee' && peutCloturerDemande($r)));
        $avecGroupe = $regroupees && ($_POST['groupe'] ?? '') === '1';
        foreach ($avecGroupe ? $regroupees : [] as $r) {
            foreach (controlesCloture($pdo, $r) as $c) {
                if ($c['cle'] !== 'resolue') {
                    $controles[] = ['cle' => $c['cle'] . '_' . $r['id'], 'ok' => $c['ok'], 'texte' => 'DEM-' . $r['id'] . ' : ' . $c['texte']];
                }
            }
        }
    }
    $problemesCloture = problemesCloture($controles);
    $idsGroupe = array_map(fn ($r) => (int) $r['id'], $regroupees);
    if (($_POST['confirme'] ?? '') !== '1') {
        http_response_code(409);
        echo json_encode(["success" => false, "verification" => true, "controles" => $controles, "regroupees" => $idsGroupe,
                          "message" => "Vérifiez le dossier avant de le clôturer."], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $justification = justificationCloture($_POST['justification'] ?? '');
    if ($problemesCloture && $justification === '') {
        http_response_code(422);
        echo json_encode(["success" => false, "verification" => true, "controles" => $controles, "regroupees" => $idsGroupe,
                          "message" => "Expliquez pourquoi vous clôturez quand même (" . JUSTIFICATION_CLOTURE_MIN . " caractères au moins)."], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

try {
    // Mise à jour du statut
    $update = $pdo->prepare("
        UPDATE demandes 
        SET statut = ?, date_mise_a_jour = NOW()
        WHERE id = ?
    ");
    $update->execute([$nouveau_statut, $demande_id]);

    $newDate = date('Y-m-d H:i:s');

    // Clôture malgré un point en rouge : la raison reste dans les notes internes
    $detailCloture = '';
    if ($problemesCloture) {
        $points = implode(' ; ', array_column($problemesCloture, 'texte'));
        $pdo->prepare("INSERT INTO notes_demandes (demande_id, agent_id, note, created_at) VALUES (?, ?, ?, NOW())")
            ->execute([$demande_id, $agent_id, "Clôture malgré : {$points}. Raison : {$justification}"]);
        $detailCloture = "\nClôturée malgré : {$points}\nRaison : {$justification}";
    }

    // Le citoyen est prévenu (notification, et e-mail pour les étapes importantes)
    notifierChangementStatut($pdo, $demande_id, (string) $demandeDroits['statut'], $nouveau_statut);

    // Récupération agent
    $agent = $pdo->prepare("SELECT prenom, nom FROM agents WHERE id = ?");
    $agent->execute([$agent_id]);
    $info = $agent->fetch();

    if (!$info) {
        echo json_encode(["success" => false, "message" => "Agent introuvable."]);
        exit;
    }

    $initiales = mb_strtoupper(
        mb_substr($info['prenom'], 0, 1) .
        mb_substr($info['nom'], 0, 1)
    );
    // Échappement à l'affichage (les noms sont stockés bruts en base)
    $initiales = htmlspecialchars($initiales, ENT_QUOTES, 'UTF-8');
    $auteur    = htmlspecialchars($info['prenom'] . ' ' . $info['nom'], ENT_QUOTES, 'UTF-8');

    // AJOUT DANS L'HISTORIQUE
    $log = $pdo->prepare("
        INSERT INTO historique_demandes (demande_id, agent_id, action, details, created_at)
        VALUES (?, ?, ?, ?, NOW())
    ");
    $log->execute([
        $demande_id,
        $agent_id,
        "Changement de statut",
        "Nouveau statut : {$nouveau_statut}" . mentionOrigineIA($pdo, $demande_id, 'statut', (string) $nouveau_statut) . $detailCloture
    ]);

    // Clôture du groupe : chaque citoyen est prévenu dans SA demande
    $clotureesGroupe = 0;
    if ($avecGroupe) {
        $majGroupe = $pdo->prepare("UPDATE demandes SET statut = 'cloturee', date_mise_a_jour = NOW() WHERE id = ? AND statut <> 'cloturee'");
        foreach ($regroupees as $r) {
            $majGroupe->execute([(int) $r['id']]);
            if ($majGroupe->rowCount() === 0) {
                continue;
            }
            notifierChangementStatut($pdo, (int) $r['id'], (string) $r['statut'], 'cloturee');
            $log->execute([(int) $r['id'], $agent_id, "Changement de statut",
                "Nouveau statut : cloturee\nClôturée avec le groupe de DEM-{$demande_id}" . $detailCloture]);
            $clotureesGroupe++;
        }
    }

    // HTML pour la timeline historique
    $history_html = "
        <div class='history-item' data-type='status' data-text='Nouveau statut : {$nouveau_statut}'>
            <div class='history-dot history-dot-status'></div>
            <div class='history-content'>
                <div class='history-header'>
                    <div class='history-avatar'>{$initiales}</div>
                    <div class='history-meta'>
                        <span class='history-author'>{$auteur}</span>
                        <span class='history-time'>{$newDate}</span>
                    </div>
                    <span class='history-tag history-tag-status'>Statut</span>
                </div>
                <div class='history-body'>
                    <strong>Changement de statut</strong><br>
                    Nouveau statut : {$nouveau_statut}
                </div>
            </div>
        </div>
    ";

    echo json_encode([
        "success" => true,
        "message" => $clotureesGroupe ? "Statut mis à jour ! Les {$clotureesGroupe} demandes regroupées sont aussi clôturées." : "Statut mis à jour !",
        "date_mise_a_jour" => $newDate,
        "history_html" => $history_html
    ]);

} catch (Exception $e) {
    echo json_encode([
        "success" => false,
        "message" => "Erreur lors de la mise à jour."
    ]);
}

exit;

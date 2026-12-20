<?php
/* =========================================================
   Bouton « Analyser cette demande » (page d'une demande)
   ---------------------------------------------------------
   POST JSON {"demande_id": n} + en-tête X-CSRF-Token.
   1. droits : voir la demande ET pouvoir la traiter ou l'orienter ;
   2. limite d'usage de l'IA par agent (en base, partagée avec l'assistant) ;
   3. le SERVEUR prépare le dossier masqué (analyse_demande_ia.php) ;
   4. l'IA renvoie une fiche JSON, vérifiée puis gardée (migration 029) ;
   5. une demande « Nouvelle » passe en « Analysée IA » (sans notification :
      ce n'est pas une étape humaine), et l'historique note qui l'a demandée.
   Rien n'est appliqué au dossier (service, priorité) : l'IA propose, l'agent décide.
   ========================================================= */

require_once __DIR__ . '/../Config/session_init.php';
require_once __DIR__ . '/../Middleware/auth.php';
$agentId = exiger_agent();

header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/errors.log');

require_once __DIR__ . '/../Config/db.php';
require_once __DIR__ . '/../Config/env.php';
require_once __DIR__ . '/../Middleware/permissions.php';
rafraichir_droits_agent();
verifier_csrf();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Méthode non autorisée.']);
    exit;
}

require_once __DIR__ . '/gemini.php';
require_once __DIR__ . '/contexte_agent.php';
require_once __DIR__ . '/analyse_demande_ia.php';

$donnees = json_decode((string) file_get_contents('php://input'), true);
$demandeId = (int) ($donnees['demande_id'] ?? 0);
exigerDroitDemande($pdo, $demandeId, 'peutAnalyserDemande');

// Un clic toutes les 5 secondes, et la limite horaire commune à l'assistant
if (time() - (int) ($_SESSION['derniere_analyse_ia'] ?? 0) < 5) {
    http_response_code(429);
    echo json_encode(['error' => 'Analyse déjà en cours, patientez quelques secondes.']);
    exit;
}
$_SESSION['derniere_analyse_ia'] = time();
// Session libérée avant l'appel à l'IA (jusqu'à une minute) : un double clic
// voit tout de suite l'horodatage (429), et l'agent peut ouvrir d'autres pages
session_write_close();
if (!compterAppelIAAgent($pdo, $agentId, MESSAGES_AGENT_PAR_HEURE)) {
    http_response_code(429);
    echo json_encode(['error' => 'Vous avez beaucoup utilisé l’assistant cette heure-ci. Réessayez un peu plus tard.']);
    exit;
}

$stmt = $pdo->prepare("
    SELECT d.id, d.message, d.statut, d.priorite, d.created_at, d.service_id, d.agent_id,
           td.libelle AS type_libelle, s.nom_service
    FROM demandes d
    LEFT JOIN types_demandes td ON td.id = d.type_id
    LEFT JOIN services s ON s.id = d.service_id
    WHERE d.id = ?
");
$stmt->execute([$demandeId]);
$demande = $stmt->fetch(PDO::FETCH_ASSOC);

$similaires = similairesDemande($pdo, $demande);
$context = contexteAgentConnecte($pdo);
$context['action'] = 'fiche';
$context['historique'] = [];

$reponse = callAgentAI(dossierPourIA($pdo, $demande, $similaires), $context);
$fiche = $reponse === null ? null : lireFicheIA($reponse, array_keys($context['services']), array_column($similaires, 'id'));
if ($fiche === null) {
    error_log('analyser_demande : réponse de l’IA absente ou illisible (DEM-' . $demandeId . ')');
    http_response_code(502);
    echo json_encode(['error' => 'L’IA n’a pas pu analyser la demande. Réessayez dans un instant.']);
    exit;
}

try {
    $pdo->beginTransaction();
    $pdo->prepare("
        UPDATE demandes
        SET analyse_ia = ?, analyse_ia_le = NOW(), analyse_ia_par = ?,
            urgence_detectee_ia = ?, score_confiance_ia = ?,
            statut = IF(statut = 'nouvelle', 'analyse_ia', statut)
        WHERE id = ?
    ")->execute([
        json_encode($fiche, JSON_UNESCAPED_UNICODE),
        $agentId,
        $fiche['priorite'] === 'haute' ? 1 : 0,
        $fiche['confiance'],
        $demandeId,
    ]);
    $details = 'Proposition de l’IA (non appliquée) : priorité ' . $fiche['priorite']
        . ($fiche['service'] ? ', service ' . $fiche['service'] : '');
    $pdo->prepare("INSERT INTO historique_demandes (demande_id, agent_id, action, details, created_at) VALUES (?, ?, ?, ?, NOW())")
        ->execute([$demandeId, $agentId, 'Analyse IA demandée', $details]);
    $pdo->commit();
} catch (PDOException $e) {
    $pdo->rollBack();
    error_log('analyser_demande : enregistrement impossible (migration 029 ?)');
    http_response_code(500);
    echo json_encode(['error' => 'L’analyse n’a pas pu être enregistrée.']);
    exit;
}

$agent = $pdo->prepare("SELECT CONCAT(prenom, ' ', nom) FROM agents WHERE id = ?");
$agent->execute([$agentId]);
$statut = $pdo->prepare("SELECT statut FROM demandes WHERE id = ?");
$statut->execute([$demandeId]);
$demande['statut'] = (string) $statut->fetchColumn();

echo json_encode([
    // Fiche + boutons « À appliquer en un clic » permis à cet agent (modèle 1)
    'html'   => htmlAnalyseIA($fiche, date('d/m/Y à H\hi'), (string) $agent->fetchColumn(), true, htmlBlocActionsIA($pdo, $fiche, $demande)),
    'statut' => $demande['statut'],
], JSON_UNESCAPED_UNICODE);

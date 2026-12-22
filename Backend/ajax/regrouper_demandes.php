<?php
/* =========================================================
   Signalements regroupés : regrouper, détacher, refuser (POST)
   ---------------------------------------------------------
   action=regrouper  principale=41 & ids[]=45 & ids[]=48
       Les demandes ids rejoignent le groupe de la principale ; elles
       passent à l'agent de la principale (seul l'agent assigné écrit
       au citoyen : il répondra à tout le groupe).
   action=detacher   id=45
       La demande redevient seule.
   action=refuser    ids[]=41 & ids[]=45 ...
       « Ce n'est pas le même problème » : l'IA ne proposera plus ces paires.
   Droit : TRAITER chacune des demandes (responsable du service, direction).
   Jeton CSRF obligatoire. Réponse JSON {success, message}.
   ========================================================= */

require_once __DIR__ . '/../Config/session_init.php';
require_once __DIR__ . '/../Middleware/auth.php';
$agent_id = exiger_agent();
verifier_csrf();
ini_set('display_errors', 0);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../Config/db.php';
require_once __DIR__ . '/../Middleware/permissions.php';
require_once __DIR__ . '/../Fonctions/acces_demandes.php';
require_once __DIR__ . '/../Fonctions/regroupement_demandes.php';
rafraichir_droits_agent();

function repondre(bool $ok, string $message, int $code = 200): never
{
    http_response_code($code);
    echo json_encode(['success' => $ok, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    repondre(false, 'Méthode non autorisée.', 405);
}
// Regrouper : réservé à ceux qui traitent les demandes d'un service ou de toute la mairie
if (!peutUnDe(['traiter_toutes_demandes', 'traiter_demandes_service'])) {
    repondre(false, 'Votre profil ne permet pas de regrouper des demandes.', 403);
}

$action = (string) ($_POST['action'] ?? '');
$ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])), fn ($i) => $i > 0)));

if ($action === 'detacher') {
    $id = (int) ($_POST['id'] ?? 0);
    $demande = exigerDroitDemande($pdo, $id, 'peutTraiterDemande');
    $principale = (int) ($demande['demande_principale_id'] ?? 0);
    if ($principale === 0) {
        repondre(false, 'Cette demande ne fait partie d’aucun groupe.', 409);
    }
    $pdo->prepare("UPDATE demandes SET demande_principale_id = NULL, date_mise_a_jour = NOW() WHERE id = ?")->execute([$id]);
    journaliserAction($pdo, $id, $agent_id, 'Détachée du regroupement', "Ne fait plus partie du groupe de DEM-{$principale}.");
    journaliserAction($pdo, $principale, $agent_id, 'Demande détachée du regroupement', "DEM-{$id} ne fait plus partie du groupe.");
    repondre(true, "DEM-{$id} a été détachée du groupe.");
}

if ($action === 'refuser') {
    if (count($ids) < 2 || count($ids) > REGROUPEMENT_MAX) {
        repondre(false, 'Demandes invalides.', 400);
    }
    foreach ($ids as $id) {
        exigerDroitDemande($pdo, $id, 'peutTraiterDemande');
    }
    enregistrerRefus($pdo, $ids, $agent_id);
    repondre(true, 'C’est noté : l’IA ne proposera plus de regrouper ' . listeNumeros($ids) . '.');
}

if ($action !== 'regrouper') {
    repondre(false, 'Action inconnue.', 400);
}

/* ---------- Regrouper ---------- */
$principaleId = (int) ($_POST['principale'] ?? 0);
$ids = array_values(array_diff($ids, [$principaleId]));
if ($principaleId <= 0 || !$ids) {
    repondre(false, 'Choisissez une demande principale et au moins une autre demande.', 400);
}
$principale = exigerDroitDemande($pdo, $principaleId, 'peutTraiterDemande');
if (!empty($principale['demande_principale_id'])) {
    repondre(false, "DEM-{$principaleId} fait déjà partie du groupe de DEM-{$principale['demande_principale_id']} : choisissez celle-ci comme principale.", 409);
}
if ($principale['statut'] === 'cloturee') {
    repondre(false, "DEM-{$principaleId} est clôturée : elle ne peut pas être la demande principale.", 409);
}
$dejaDansGroupe = count(demandesRegroupees($pdo, $principaleId));
if (1 + $dejaDansGroupe + count($ids) > REGROUPEMENT_MAX) {
    repondre(false, 'Un groupe compte ' . REGROUPEMENT_MAX . ' demandes au plus.', 409);
}

$aRattacher = [];
foreach ($ids as $id) {
    $d = exigerDroitDemande($pdo, $id, 'peutTraiterDemande');
    if ((int) $d['service_id'] !== (int) $principale['service_id']) {
        repondre(false, "DEM-{$id} n’est pas dans le même service que DEM-{$principaleId}.", 409);
    }
    if ($d['statut'] === 'cloturee') {
        repondre(false, "DEM-{$id} est clôturée : elle ne peut pas rejoindre un groupe.", 409);
    }
    if (!empty($d['demande_principale_id']) && (int) $d['demande_principale_id'] !== $principaleId) {
        repondre(false, "DEM-{$id} fait déjà partie du groupe de DEM-{$d['demande_principale_id']}. Détachez-la d’abord.", 409);
    }
    if (demandesRegroupees($pdo, $id)) {
        repondre(false, "DEM-{$id} est déjà la demande principale d’un autre groupe.", 409);
    }
    if ((int) ($d['demande_principale_id'] ?? 0) !== $principaleId) {
        $aRattacher[] = $d;
    }
}
if (!$aRattacher) {
    repondre(true, 'Ces demandes sont déjà dans le groupe.');
}

$agentPrincipale = $principale['agent_id'] !== null ? (int) $principale['agent_id'] : null;
$majGroupe = $pdo->prepare("UPDATE demandes SET demande_principale_id = ?, agent_id = COALESCE(?, agent_id), date_mise_a_jour = NOW() WHERE id = ?");
foreach ($aRattacher as $d) {
    $majGroupe->execute([$principaleId, $agentPrincipale, (int) $d['id']]);
    $detail = "Signalement du même problème que DEM-{$principaleId} : la réponse et la clôture se font depuis la demande principale.";
    if ($agentPrincipale !== null && (int) $d['agent_id'] !== $agentPrincipale) {
        $detail .= "\nConfiée à l’agent de la demande principale.";
    }
    journaliserAction($pdo, (int) $d['id'], $agent_id, 'Regroupée avec une autre demande', $detail);
}
$numeros = listeNumeros(array_column($aRattacher, 'id'));
journaliserAction($pdo, $principaleId, $agent_id, 'Signalements regroupés', "Demandes rattachées : {$numeros}.");
repondre(true, "Regroupement fait : {$numeros} rattachée" . (count($aRattacher) > 1 ? 's' : '') . " à DEM-{$principaleId}.");

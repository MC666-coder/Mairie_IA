<?php
/* =========================================================
   Réorienter une demande vers un autre service (POST, AJAX ou formulaire)
   ---------------------------------------------------------
   Droit : permission « reorienter_demande » (permissions.php)
     - administrateur, direction : toute demande ;
     - accueil : une demande pas encore prise en charge ;
     - responsable : une demande arrivée par erreur dans son service.
   La demande quitte l'agent qui l'avait : le nouveau service l'attribuera.
   ========================================================= */
require_once __DIR__ . '/../Config/session_init.php';
require_once __DIR__ . '/../Middleware/permissions.php';
$agent_id = exiger_agent();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    refuser_acces(405, 'Méthode non autorisée.');
}
verifier_csrf();

require_once __DIR__ . '/../Config/db.php';
require_once __DIR__ . '/../Fonctions/acces_demandes.php';
require_once __DIR__ . '/../Fonctions/historique_demande.php'; // journaliserAction()

$demandeId = (int) ($_POST['demande_id'] ?? 0);
$demande   = exigerDroitDemande($pdo, $demandeId, 'peutReorienterDemande');

$serviceId = ctype_digit((string) ($_POST['service_id'] ?? '')) ? (int) $_POST['service_id'] : 0;
$stmt = $pdo->prepare("SELECT nom_service FROM services WHERE id = ?");
$stmt->execute([$serviceId]);
$nouveau = $stmt->fetchColumn();
if ($nouveau === false) {
    refuser_acces(400, 'Choisissez un service dans la liste.');
}
if ($serviceId === (int) $demande['service_id']) {
    refuser_acces(400, 'La demande est déjà dans ce service.');
}

$stmt = $pdo->prepare("SELECT nom_service FROM services WHERE id = ?");
$stmt->execute([(int) $demande['service_id']]);
$ancien = $stmt->fetchColumn() ?: 'aucun service';

$pdo->prepare("UPDATE demandes SET service_id = ?, agent_id = NULL, date_mise_a_jour = NOW() WHERE id = ?")
    ->execute([$serviceId, $demandeId]);
journaliserAction($pdo, $demandeId, $agent_id, 'Réorientation', "Du service « $ancien » vers « $nouveau »" . mentionOrigineIA($pdo, $demandeId, 'reorienter', (string) $nouveau));
require_once __DIR__ . '/../Fonctions/notifications_citoyen.php';
notifierCitoyen($pdo, $demandeId, 'service', "Votre demande n°$demandeId a été transmise au service « $nouveau », qui va la traiter.");

if (requete_ajax()) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => true, 'message' => "Demande transmise au service « $nouveau »."]);
    exit;
}
// Formulaire classique : retour à la liste (l'agent peut ne plus voir la demande)
header('Location: ../../Agent-prenium/gestion_demandes.php?reorientee=' . $demandeId);
exit;

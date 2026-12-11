<?php
/* =========================================================
   Changer la priorité d'une demande (POST, AJAX)
   ---------------------------------------------------------
   Utilisé par le bouton « Priorité … » de la fiche d'analyse IA
   (gestion_demande.php) : l'IA propose, l'agent valide.
   Droit : pouvoir TRAITER la demande (peutTraiterDemande, permissions.php).
   Priorité interne à la mairie : le citoyen n'est pas prévenu.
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
require_once __DIR__ . '/../Fonctions/historique_demande.php'; // journaliserAction(), mentionOrigineIA()

$demandeId = (int) ($_POST['demande_id'] ?? 0);
exigerDroitDemande($pdo, $demandeId, 'peutTraiterDemande');

// Liste blanche : valeurs de l'ENUM demandes.priorite
$priorites = ['basse', 'normale', 'haute', 'urgente'];
$nouvelle = (string) ($_POST['priorite'] ?? '');
if (!in_array($nouvelle, $priorites, true)) {
    refuser_acces(400, 'Priorité invalide.');
}

$stmt = $pdo->prepare("SELECT priorite FROM demandes WHERE id = ?");
$stmt->execute([$demandeId]);
$ancienne = (string) $stmt->fetchColumn();
if ($ancienne === $nouvelle) {
    refuser_acces(400, 'La demande a déjà cette priorité.');
}

$pdo->prepare("UPDATE demandes SET priorite = ?, date_mise_a_jour = NOW() WHERE id = ?")
    ->execute([$nouvelle, $demandeId]);
journaliserAction($pdo, $demandeId, $agent_id, 'Changement de priorité', "Priorité : $ancienne → $nouvelle" . mentionOrigineIA($pdo, $demandeId, 'priorite', $nouvelle));

header('Content-Type: application/json; charset=utf-8');
echo json_encode(['success' => true, 'message' => "Priorité passée à « $nouvelle »."]);

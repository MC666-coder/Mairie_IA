<?php
/* =========================================================
   Boutons « À appliquer en un clic » recalculés (GET ?demande_id=n)
   ---------------------------------------------------------
   Appelé par analyse_ia.js après chaque changement sur la demande
   (bouton de l'IA ou carte « Traitement ») : la liste suit en direct
   l'état actuel de la demande et les droits de l'agent.
   Lecture seule, sans appel à l'IA : repart de la fiche déjà gardée.
   ========================================================= */
require_once __DIR__ . '/../Config/session_init.php';
require_once __DIR__ . '/../Middleware/auth.php';
exiger_agent();
header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', '0');

require_once __DIR__ . '/../Config/db.php';
require_once __DIR__ . '/../Middleware/permissions.php';
rafraichir_droits_agent();
require_once __DIR__ . '/analyse_demande_ia.php';

$demandeId = (int) ($_GET['demande_id'] ?? 0);
exigerDroitDemande($pdo, $demandeId, 'peutVoirDemande');

$stmt = $pdo->prepare("
    SELECT d.id, d.statut, d.priorite, d.service_id, d.agent_id, d.analyse_ia, s.nom_service
    FROM demandes d LEFT JOIN services s ON s.id = d.service_id
    WHERE d.id = ?
");
$stmt->execute([$demandeId]);
$demande = $stmt->fetch(PDO::FETCH_ASSOC);
$fiche = $demande['analyse_ia'] ? json_decode($demande['analyse_ia'], true) : null;

echo json_encode([
    'html' => is_array($fiche) && peutAnalyserDemande($demande) ? htmlBlocActionsIA($pdo, $fiche, $demande) : '<div id="actions-ia"></div>',
], JSON_UNESCAPED_UNICODE);

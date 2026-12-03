<?php
/* =========================================================
   Notifications du citoyen : « Tout marquer comme lu » (AJAX)
   ---------------------------------------------------------
   POST uniquement, citoyen connecté, jeton CSRF (en-tête X-CSRF-Token
   lu dans la page). Ne touche qu'aux notifications du citoyen connecté.
   Renvoie le bloc « Notifications » redessiné (HTML échappé côté serveur).
   ========================================================= */
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../Config/db.php';
require_once __DIR__ . '/../Middleware/auth.php';            // verifier_csrf()
require_once __DIR__ . '/../Fonctions/session_citoyen.php';
require_once __DIR__ . '/../Fonctions/tableau_citoyen.php';  // htmlBlocNotifications()

if (!isset($_SESSION['citoyen_id']) || !compteCitoyenToujoursActif()) {
    http_response_code(401);
    echo json_encode(['message' => 'Session expirée, veuillez vous reconnecter.']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['message' => 'Méthode non autorisée.']);
    exit;
}
verifier_csrf();

$citoyenId = (int) $_SESSION['citoyen_id'];
session_write_close();

try {
    marquerNotificationsLues($pdo, $citoyenId);
    echo json_encode([
        'succes'        => true,
        'notifications' => htmlBlocNotifications(notificationsCitoyen($pdo, $citoyenId), 0),
        'non_lues'      => 0,
    ], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    error_log('notifications citoyen : mise à jour impossible');
    http_response_code(500);
    echo json_encode(['message' => 'Réessayez dans un instant.']);
}

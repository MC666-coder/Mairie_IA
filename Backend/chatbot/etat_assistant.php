<?php
/* =========================================================
   État de l'assistant citoyen (GET) : {"pause": secondes}
   ---------------------------------------------------------
   Lu par chatbot.js à l'ouverture de la fenêtre : si l'IA est en pause
   après plusieurs pannes (pause_ia.php), la fenêtre affiche tout de suite
   « Assistant en pause » et les raccourcis, sans attendre un message.
   Aucune session, aucune donnée : seulement le temps de pause restant.
   ========================================================= */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
ini_set('display_errors', '0');

require_once __DIR__ . '/../Agent_API/pause_ia.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Méthode non autorisée.']);
    exit;
}
echo json_encode(['pause' => secondesPauseIA()]);

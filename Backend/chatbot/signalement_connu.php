<?php
/* =========================================================
   Formulaire citoyen : ce problème est-il déjà signalé ? (POST JSON)
   ---------------------------------------------------------
   {"sujet_id": 2, "lieu": "12 rue Crébillon", "description": "..."}
   + en-tête X-CSRF-Token. Citoyen connecté uniquement.
   Réponse : {"connu": {...}} ou {"connu": null}. Aucun appel à l'IA,
   rien n'est enregistré, aucune donnée d'un autre habitant
   (Fonctions/signalement_connu.php). La demande retrouvée est gardée en
   SESSION : le navigateur ne connaît pas son numéro.
   ========================================================= */
session_start();
header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', '0');

require_once __DIR__ . '/../Config/db.php';
require_once __DIR__ . '/../Middleware/auth.php';
require_once __DIR__ . '/../Fonctions/session_citoyen.php';
require_once __DIR__ . '/../Fonctions/signalement_connu.php';

const VERIFICATIONS_PAR_HEURE = 60;

function repondre(array $donnees, int $code = 200): never
{
    http_response_code($code);
    echo json_encode($donnees, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    repondre(['error' => 'Méthode non autorisée.'], 405);
}
verifier_csrf();
if (empty($_SESSION['citoyen_id']) || !compteCitoyenToujoursActif()) {
    repondre(['error' => 'Votre session a expiré. Reconnectez-vous.'], 401);
}
unset($_SESSION['signalement_connu']);

$donnees = json_decode((string) file_get_contents('php://input'), true);
$donnees = is_array($donnees) ? $donnees : [];
$sujet = is_int($donnees['sujet_id'] ?? null) ? sujetDemande($pdo, $donnees['sujet_id']) : null;
$lieu = lieuDemande($donnees['lieu'] ?? '');
$description = is_string($donnees['description'] ?? null) ? mb_substr($donnees['description'], 0, MESSAGE_MAX) : '';
if ($sujet === null || mb_strlen($lieu) < LIEU_MIN) {
    repondre(['error' => 'Sujet ou lieu manquant.'], 400);
}

// Anti-abus : pas de parcours de toutes les rues de la ville
$_SESSION['verif_connu_horodatages'] = array_values(array_filter(
    $_SESSION['verif_connu_horodatages'] ?? [], fn ($t) => $t > time() - 3600));
if (count($_SESSION['verif_connu_horodatages']) >= VERIFICATIONS_PAR_HEURE) {
    repondre(['error' => 'Trop de vérifications.', 'connu' => null], 429);
}
$_SESSION['verif_connu_horodatages'][] = time();

$connu = signalementsConnus($pdo, $sujet, $lieu, $description, (int) $_SESSION['citoyen_id'])[0] ?? null;
if ($connu === null) {
    repondre(['connu' => null]);
}
if ($connu['ma_demande'] === null) {
    $_SESSION['signalement_connu'] = $connu['principale'];
}
repondre(['connu' => carteSignalementConnu($connu, $sujet)]);

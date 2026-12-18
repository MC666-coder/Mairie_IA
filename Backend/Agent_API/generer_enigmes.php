<?php
/* =========================================================
   Générateur de questions du jeu (POST JSON)
   ---------------------------------------------------------
   {"texte": "texte source", "nombre": 1..5, "niveau": ""|facile|moyen|difficile,
    "forme": ""|qcm|texte|date} + en-tête X-CSRF-Token.
   1. droit gerer_jeu (comme la gestion du jeu) ;
   2. limite d'usage de l'IA par agent (en base, partagée avec l'assistant) ;
   3. propositions vérifiées par le serveur (enigmes_ia.php) ;
   4. RIEN n'est enregistré ici : l'agent ajoute lui-même chaque question.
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

function repondreEnigmesIA(int $code, array $corps): never
{
    http_response_code($code);
    echo json_encode($corps, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    repondreEnigmesIA(405, ['error' => 'Méthode non autorisée.']);
}
if (!peut('gerer_jeu')) {
    repondreEnigmesIA(403, ['error' => 'Votre profil ne permet pas de gérer le jeu.']);
}

require_once __DIR__ . '/enigmes_ia.php';
require_once __DIR__ . '/contexte_agent.php';   // compterAppelIAAgent()

$donnees = json_decode((string) file_get_contents('php://input'), true);
$texte  = trim((string) ($donnees['texte'] ?? ''));
$nombre = (int) ($donnees['nombre'] ?? ENIGMES_IA_NOMBRE_MAX);
$niveau = (string) ($donnees['niveau'] ?? '');
$forme  = (string) ($donnees['forme'] ?? '');

if (($niveau !== '' && !isset(NIVEAUX_ENIGME[$niveau])) || ($forme !== '' && !isset(FORMES_ENIGME[$forme]))
    || $nombre < 1 || $nombre > ENIGMES_IA_NOMBRE_MAX) {
    repondreEnigmesIA(400, ['error' => 'Demande invalide.']);
}
if (mb_strlen($texte) < ENIGMES_IA_SOURCE_MIN) {
    repondreEnigmesIA(400, ['error' => 'Collez un texte plus long (' . ENIGMES_IA_SOURCE_MIN . ' caractères au moins) : l’IA ne pose des questions que sur ce qu’il contient.']);
}
if (mb_strlen($texte) > ENIGMES_IA_SOURCE_MAX) {
    repondreEnigmesIA(400, ['error' => 'Texte trop long : ' . ENIGMES_IA_SOURCE_MAX . ' caractères au plus. Gardez le passage sur un seul lieu ou sujet.']);
}

// Un clic toutes les 5 secondes, et la limite horaire commune à l'assistant
if (time() - (int) ($_SESSION['derniere_generation_enigmes'] ?? 0) < 5) {
    repondreEnigmesIA(429, ['error' => 'Proposition déjà en cours, patientez quelques secondes.']);
}
$_SESSION['derniere_generation_enigmes'] = time();
// Session libérée avant l'appel à l'IA (jusqu'à une minute) : un double clic
// voit tout de suite l'horodatage (429), et l'agent peut ouvrir d'autres pages
session_write_close();
if (!compterAppelIAAgent($pdo, $agentId, MESSAGES_AGENT_PAR_HEURE)) {
    repondreEnigmesIA(429, ['error' => 'Vous avez beaucoup utilisé l’assistant cette heure-ci. Réessayez un peu plus tard.']);
}

$existantes = $pdo->query("SELECT id, titre, question, reponse FROM enigmes ORDER BY ordre, id")->fetchAll(PDO::FETCH_ASSOC);
$resultat = genererEnigmesIA($texte, $nombre, $niveau, $forme, $existantes);
if ($resultat === null) {
    repondreEnigmesIA(502, ['error' => 'L’IA n’a pas pu proposer de questions. Réessayez.']);
}
if (!$resultat['questions']) {
    repondreEnigmesIA(422, ['error' => 'Aucune proposition n’a passé les vérifications (réponse introuvable dans le texte, format du jeu…). Essayez un texte plus riche en faits précis : dates, noms, lieux.']);
}
repondreEnigmesIA(200, $resultat);

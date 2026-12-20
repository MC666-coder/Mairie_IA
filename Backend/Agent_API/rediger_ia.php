<?php
/* =========================================================
   Aide à la rédaction : actualité ou newsletter (POST JSON)
   ---------------------------------------------------------
   {"type": "actualite"|"newsletter", "mode": "proposer"|"clarifier", "texte": "..."}
   + en-tête X-CSRF-Token.
   1. droits : ceux de la page (publier_actualites / envoyer_newsletter) ;
   2. limite d'usage de l'IA par agent (en base, partagée avec l'assistant) ;
   3. texte pseudonymisé avant l'envoi (redaction_ia.php) ;
   4. renvoie les champs proposés : RIEN n'est enregistré ni publié ici.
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

require_once __DIR__ . '/redaction_ia.php';
require_once __DIR__ . '/contexte_agent.php';   // compterAppelIAAgent()

$donnees = json_decode((string) file_get_contents('php://input'), true);
$type  = (string) ($donnees['type'] ?? '');
$mode  = (string) ($donnees['mode'] ?? '');
$texte = trim((string) ($donnees['texte'] ?? ''));

$droit = ['actualite' => 'publier_actualites', 'newsletter' => 'envoyer_newsletter'][$type] ?? null;
if ($droit === null || !in_array($mode, ['proposer', 'clarifier'], true)) {
    http_response_code(400);
    echo json_encode(['error' => 'Demande invalide.']);
    exit;
}
if (!peut($droit)) {
    http_response_code(403);
    echo json_encode(['error' => 'Votre profil ne permet pas de rédiger ce contenu.']);
    exit;
}
if (mb_strlen($texte) < 10) {
    http_response_code(400);
    echo json_encode(['error' => $mode === 'clarifier' ? 'Écrivez d’abord le texte à rendre plus clair.' : 'Écrivez quelques notes : quoi, quand, où.']);
    exit;
}

// Un clic toutes les 5 secondes, et la limite horaire commune à l'assistant
if (time() - (int) ($_SESSION['derniere_redaction_ia'] ?? 0) < 5) {
    http_response_code(429);
    echo json_encode(['error' => 'Proposition déjà en cours, patientez quelques secondes.']);
    exit;
}
$_SESSION['derniere_redaction_ia'] = time();
// Session libérée avant l'appel à l'IA (jusqu'à une minute) : un double clic
// voit tout de suite l'horodatage (429), et l'agent peut ouvrir d'autres pages
session_write_close();
if (!compterAppelIAAgent($pdo, $agentId, MESSAGES_AGENT_PAR_HEURE)) {
    http_response_code(429);
    echo json_encode(['error' => 'Vous avez beaucoup utilisé l’assistant cette heure-ci. Réessayez un peu plus tard.']);
    exit;
}

$proposition = redigerAvecIA($type, $mode, $texte);
if ($proposition === null) {
    http_response_code(502);
    echo json_encode(['error' => 'L’IA n’a pas pu proposer de texte. Réessayez.']);
    exit;
}
echo json_encode(['proposition' => $proposition], JSON_UNESCAPED_UNICODE);

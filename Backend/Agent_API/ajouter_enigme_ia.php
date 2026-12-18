<?php
/* =========================================================
   Ajouter au jeu une question proposée par l'IA (POST JSON)
   ---------------------------------------------------------
   Champs du formulaire enigme_agent.php (titre, forme, niveau, question,
   reponse, faux1..3, autres_reponses, indice, lieu, explication),
   relus et éventuellement corrigés par l'agent + en-tête X-CSRF-Token.
   Mêmes vérifications que le formulaire (lireFormulaireEnigme) ;
   la question arrive MASQUÉE : l'agent ajoute une photo s'il veut,
   puis la remet dans le jeu depuis la liste.
   ========================================================= */

require_once __DIR__ . '/../Config/session_init.php';
require_once __DIR__ . '/../Middleware/auth.php';
$agentId = exiger_agent();

header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/errors.log');

require_once __DIR__ . '/../Config/db.php';
require_once __DIR__ . '/../Config/app.php';               // journal_securite()
require_once __DIR__ . '/../Middleware/permissions.php';
rafraichir_droits_agent();
verifier_csrf();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Méthode non autorisée.']);
    exit;
}
if (!peut('gerer_jeu')) {
    http_response_code(403);
    echo json_encode(['error' => 'Votre profil ne permet pas de gérer le jeu.']);
    exit;
}

require_once __DIR__ . '/../Fonctions/jeu_agent.php';

$donnees = json_decode((string) file_get_contents('php://input'), true);
$post = [];
foreach (['titre', 'forme', 'niveau', 'lieu', 'question', 'reponse', 'faux1', 'faux2', 'faux3',
          'autres_reponses', 'indice', 'explication'] as $champ) {
    $post[$champ] = is_string($donnees[$champ] ?? null) ? $donnees[$champ] : '';
}
$post['credit_image'] = '';
$post['actif'] = '';   // toujours masquée à l'ajout

[$question, , $erreur] = lireFormulaireEnigme($post);
if ($question === null) {
    http_response_code(422);
    echo json_encode(['error' => $erreur], JSON_UNESCAPED_UNICODE);
    exit;
}
$id = enregistrerEnigme($pdo, null, $question, null, null);
journal_securite('jeu.log', "Question #$id ajoutée (masquée) depuis le générateur IA, validée par l'agent #$agentId");
echo json_encode(['id' => $id, 'url' => 'enigme_agent.php?id=' . $id], JSON_UNESCAPED_UNICODE);

<?php
/* initialisation de la session */
require_once __DIR__ . '/../Config/session_init.php';
ob_start();
ob_clean();


header('Content-Type: application/json');
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/errors.log');

/* connexion à la base de données */
require_once __DIR__ . '/../Config/db.php';
/* chargement des clés API */
require_once __DIR__ . '/../Config/env.php';
/* fonctions API mairie */
require_once __DIR__ . '/gemini.php';

/* RGPD : les échanges avec l'IA agent ne sont JAMAIS enregistrés en base
   ni dans les journaux. Les derniers échanges (pseudonymisés) sont gardés
   dans la SESSION pour que l'assistant suive la conversation ; ils sont
   vidés à chaque nouvelle page (assistantAgent(), gabarit_agent.php). */
require_once __DIR__ . '/contexte_agent.php';  // profil, droits, pages, informations de la commune, limite en base

const HISTORIQUE_AGENT_MAX = 6;          // échanges gardés pour le contexte






// Vérification connexion agent

if (!isset($_SESSION['agent_id']) || !isset($_SESSION['agent_role'])) {
    echo json_encode(['error' => 'Vous devez être connecté pour accéder à cette API.']);
    exit();
}

// L'assistant oriente les demandes : réservé aux profils qui voient des demandes
// (pas l'élu en lecture seule ni la communication) — voir permissions.php
require_once __DIR__ . '/../Middleware/permissions.php';
rafraichir_droits_agent(); // compte désactivé : refusé tout de suite
verifier_csrf();           // POST : jeton CSRF obligatoire (en-tête X-CSRF-Token envoyé par assistant.js)
if (!peutUnDe(['voir_toutes_demandes', 'voir_demandes_service', 'voir_demandes_a_orienter'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Votre profil n’a pas accès à l’assistant des demandes.']);
    exit();
}

$agentId = (int) $_SESSION['agent_id'];
$agentRole = $_SESSION['agent_role'];

/* ---------------------------------------
   Vérification méthode POST + JSON valide
---------------------------------------- */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['error' => 'Méthode non autorisée.']);
    exit();
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);

if (!is_array($data)) {
    echo json_encode(['error' => 'Format JSON invalide.']);
    exit();
}

/* ---------------------------------------
   Anti-abus : 1 message par seconde (session) et
   MESSAGES_AGENT_PAR_HEURE par agent, compté EN BASE
   (table assistant_messages_ip, migration 028 : la clé est ici
   l'empreinte de l'identifiant de l'agent, effacée après 24 h)
---------------------------------------- */

if (!isset($_SESSION['last_ia_agent_message'])) {
    $_SESSION['last_ia_agent_message'] = 0;
}
if (time() - $_SESSION['last_ia_agent_message'] < 1) {
    echo json_encode(['error' => 'Veuillez patienter avant d’envoyer un nouveau message.']);
    exit();
}
$_SESSION['last_ia_agent_message'] = time();

if (!compterAppelIAAgent($pdo, $agentId, MESSAGES_AGENT_PAR_HEURE)) {
    http_response_code(429);
    echo json_encode(['error' => 'Vous avez envoyé beaucoup de messages à l’assistant cette heure-ci. Réessayez un peu plus tard.']);
    exit();
}

/* ---------------------------------------
   Validation du message
---------------------------------------- */

$message = trim($data['message'] ?? '');

if ($message === '' || strlen($message) < 2) {
    echo json_encode(['error' => 'Message invalide.']);
    exit();
}

/* ---------------------------------------
   Construction du contexte IA
---------------------------------------- */

// Profil, droits, pages, service et informations de la commune : lus côté serveur (contexte_agent.php)
$context = contexteAgentConnecte($pdo);
$context['historique'] = $_SESSION['chat_agent_historique'] ?? [];

/* sécurisation et passage à l'action */
$action = $data['action'] ?? 'free_prompt';
$allowed_actions= ['free_prompt', 'analyse', 'action', 'explication'];
if (!in_array($action, $allowed_actions, true)){
    $action = 'free_prompt';
}
$context['action'] = $action;

/* ---------------------------------------
   Appel IA agent
---------------------------------------- */

$IA_response = callAgentAI($message, $context);
$liens = [];
$demandes = [];

if (!$IA_response) {
    $IA_response = "L'assistant IA est momentanément indisponible.";
} else {
    // Liens fabriqués par le SERVEUR (liens_agent_ia.php) : pages du menu de l'agent
    // nommées dans la réponse, demandes citées qu'il a le droit de voir (lues en base)
    $liens = liensPagesReponseIA($IA_response);
    $demandes = cartesDemandesIA($pdo, $message, $IA_response);

    // Mémoire de la conversation : version pseudonymisée, réponse raccourcie
    $historique = $_SESSION['chat_agent_historique'] ?? [];
    $historique[] = ['agent' => sanitizeAgentMessage($message), 'assistant' => mb_substr($IA_response, 0, 1500)];
    $_SESSION['chat_agent_historique'] = array_slice($historique, -HISTORIQUE_AGENT_MAX);
}

/* ---------------------------------------
   Réponse finale (rien n'est conservé côté serveur)
---------------------------------------- */
$debug = ob_get_clean();
if ($debug !== '') {
    error_log("chat_agent : sortie inattendue (" . strlen($debug) . " octets)");
}

echo json_encode(['response' => $IA_response, 'liens' => $liens, 'demandes' => $demandes]);

exit();
?>
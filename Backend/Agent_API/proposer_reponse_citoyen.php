<?php
/* =========================================================
   Projet de réponse au citoyen (POST JSON)
   ---------------------------------------------------------
   {"demande_id": 12, "ton": "prise_en_charge"|"precision"|"finale"}
   + en-tête X-CSRF-Token.
   1. seul l'agent ASSIGNÉ peut écrire au citoyen : seul lui peut
      demander un projet (même règle que la zone de message) ;
   2. un clic toutes les 5 secondes + limite horaire de l'IA agent ;
   3. renvoie {message, a_verifier} : RIEN n'est envoyé ni enregistré.
   Logique et vérifications : reponse_citoyen_ia.php.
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

require_once __DIR__ . '/contexte_agent.php';        // compterAppelIAAgent()
require_once __DIR__ . '/reponse_citoyen_ia.php';

$donnees = json_decode((string) file_get_contents('php://input'), true);
$demandeId = (int) ($donnees['demande_id'] ?? 0);
$ton = (string) ($donnees['ton'] ?? '');
if (!isset(TONS_REPONSE_CITOYEN[$ton])) {
    http_response_code(400);
    echo json_encode(['error' => 'Choisissez le type de réponse.']);
    exit;
}
// 404 si invisible, 403 si l'agent n'est pas l'agent assigné
exigerDroitDemande($pdo, $demandeId, fn (array $d) => demandeAMoi($d) && peutTraiterDemande($d));

if (time() - (int) ($_SESSION['derniere_reponse_citoyen_ia'] ?? 0) < 5) {
    http_response_code(429);
    echo json_encode(['error' => 'Proposition déjà en cours, patientez quelques secondes.']);
    exit;
}
$_SESSION['derniere_reponse_citoyen_ia'] = time();
// Session libérée avant l'appel à l'IA : double clic refusé tout de suite, autres pages utilisables
session_write_close();
if (!compterAppelIAAgent($pdo, $agentId, MESSAGES_AGENT_PAR_HEURE)) {
    http_response_code(429);
    echo json_encode(['error' => 'Vous avez beaucoup utilisé l’assistant cette heure-ci. Réessayez un peu plus tard.']);
    exit;
}

$stmt = $pdo->prepare("
    SELECT d.*, td.libelle AS type_libelle, s.nom_service, s.delai_moyen
    FROM demandes d
    LEFT JOIN types_demandes td ON d.type_id = td.id
    LEFT JOIN services s ON d.service_id = s.id
    WHERE d.id = ?
");
$stmt->execute([$demandeId]);
$demande = $stmt->fetch(PDO::FETCH_ASSOC);

$proposition = proposerReponseCitoyen($pdo, $demande, $ton);
if ($proposition === null) {
    http_response_code(502);
    echo json_encode(['error' => 'L’IA n’a pas pu proposer de réponse. Réessayez dans un instant.']);
    exit;
}
echo json_encode($proposition, JSON_UNESCAPED_UNICODE);

<?php
/* =========================================================
   Réponse commune à un groupe de signalements (POST)
   ---------------------------------------------------------
   demande_id=41 (demande principale) & message=...
   Le même message est envoyé dans CHAQUE demande du groupe (principale
   comprise) : chaque citoyen le reçoit dans sa propre conversation,
   avec l'e-mail et la notification habituels, sans voir les autres.
   Règle de la mairie : seul l'agent ASSIGNÉ à la demande principale
   écrit ; les demandes du groupe lui sont confiées si besoin (tracé).
   Jeton CSRF obligatoire. Réponse JSON {success, message, envoyes}.
   ========================================================= */

require_once __DIR__ . '/../Config/session_init.php';
require_once __DIR__ . '/../Middleware/auth.php';
$agent_id = exiger_agent();
verifier_csrf();
ini_set('display_errors', 0);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../Config/db.php';
require_once __DIR__ . '/../Fonctions/acces_demandes.php';
require_once __DIR__ . '/../Fonctions/conversation_demande.php';   // notifierCitoyenNouveauMessage()
require_once __DIR__ . '/../Fonctions/notifications_citoyen.php';  // notifierCitoyen()
require_once __DIR__ . '/../Fonctions/regroupement_demandes.php';

function repondre(bool $ok, string $message, int $code = 200, int $envoyes = 0): never
{
    http_response_code($code);
    echo json_encode(['success' => $ok, 'message' => $message, 'envoyes' => $envoyes], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    repondre(false, 'Méthode non autorisée.', 405);
}

$principaleId = (int) ($_POST['demande_id'] ?? 0);
$principale = exigerDroitDemande($pdo, $principaleId, 'peutVoirDemande');
if (!empty($principale['demande_principale_id'])) {
    repondre(false, "Répondez depuis la demande principale (DEM-{$principale['demande_principale_id']}).", 409);
}
if ((int) $principale['agent_id'] !== $agent_id) {
    repondre(false, "Seul l'agent assigné à la demande principale peut répondre au groupe. Assignez-vous la demande d'abord.", 403);
}
if ($principale['statut'] === 'cloturee') {
    repondre(false, 'Cette demande est clôturée : la conversation est fermée.', 409);
}

$message = trim((string) ($_POST['message'] ?? ''));
if ($message === '') {
    repondre(false, 'Le message ne peut pas être vide.', 400);
}
if (mb_strlen($message) > 5000) {
    repondre(false, 'Le message est trop long (5000 caractères maximum).', 400);
}

// Demandes du groupe encore ouvertes (les clôturées ne reçoivent plus de message)
$groupe = array_values(array_filter(demandesRegroupees($pdo, $principaleId), fn ($d) => $d['statut'] !== 'cloturee'));
if (!$groupe) {
    repondre(false, 'Aucune autre demande ouverte dans ce groupe : répondez dans la conversation habituelle.', 409);
}

$insert = $pdo->prepare("INSERT INTO messages_demandes (demande_id, auteur_type, agent_id, message, statut, created_at)
                         VALUES (?, 'agent', ?, ?, 'nouveau', NOW())");
$confier = $pdo->prepare("UPDATE demandes SET agent_id = ?, date_mise_a_jour = NOW() WHERE id = ?");
$envoyes = 0;
try {
    foreach ([$principale, ...$groupe] as $d) {
        $id = (int) $d['id'];
        if ($id !== $principaleId && (int) $d['agent_id'] !== $agent_id) {
            $confier->execute([$agent_id, $id]);
            journaliserAction($pdo, $id, $agent_id, 'Confiée à l’agent du groupe', "Pour la réponse commune depuis DEM-{$principaleId}.");
        }
        $insert->execute([$id, $agent_id, $message]);
        journaliserAction($pdo, $id, $agent_id, 'Message envoyé au citoyen',
            ($id === $principaleId ? '' : "Réponse commune au groupe de DEM-{$principaleId}.\n") . $message);
        notifierCitoyenNouveauMessage($pdo, $id);
        notifierCitoyen($pdo, $id, 'message', 'Nouveau message de la mairie sur votre demande n°' . $id . '.');
        $envoyes++;
    }
} catch (Throwable $e) {
    error_log('repondre_groupe : ' . $e->getMessage());
    repondre(false, "Erreur pendant l'envoi : {$envoyes} message(s) envoyé(s) sur " . (1 + count($groupe)) . '.', 500, $envoyes);
}
repondre(true, "Message envoyé aux {$envoyes} citoyens du groupe.", 200, $envoyes);

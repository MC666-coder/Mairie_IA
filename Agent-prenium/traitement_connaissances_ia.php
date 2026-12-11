<?php
/* =========================================================
   Actions sur les fiches de l'IA citoyen
   action = enregistrer → crée ou modifie une fiche
   action = supprimer   → supprime (case de confirmation)
   Droit gerer_connaissances_ia ; jeton CSRF ; journal connaissances_ia.log.
   ========================================================= */
require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Middleware/permissions.php';
require_once __DIR__ . '/../Backend/Config/app.php';    // journal_securite()

header("X-Content-Type-Options: nosniff");

$agent_id = exiger_agent();
exiger_permission('gerer_connaissances_ia');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    refuser_acces(405, 'Méthode non autorisée.');
}
verifier_csrf();

require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Fonctions/connaissances_ia_agent.php';

function retourFiches(string $page, string $texte, string $type = 'succes'): never
{
    $_SESSION['fiches_ia_message'] = ['type' => $type, 'texte' => $texte];
    header('Location: ' . $page);
    exit;
}

$action = (string) ($_POST['action'] ?? '');
$id = ctype_digit((string) ($_POST['id'] ?? '')) ? (int) $_POST['id'] : 0;
$fiche = $id ? ficheIAParId($pdo, $id) : null;
if ($id && !$fiche) {
    retourFiches('connaissances_ia.php', 'Cette fiche est introuvable.', 'erreur');
}

if ($action === 'supprimer') {
    if (!$fiche) {
        retourFiches('connaissances_ia.php', 'Cette fiche est introuvable.', 'erreur');
    }
    if (empty($_POST['confirmation'])) {
        retourFiches('connaissances_ia.php?id=' . $id, 'Cochez la case de confirmation pour supprimer la fiche.', 'erreur');
    }
    $pdo->prepare("DELETE FROM ia_conn_ville WHERE id = ?")->execute([$id]);
    journal_securite('connaissances_ia.log', "Fiche IA #$id supprimée par l'agent #$agent_id");
    retourFiches('connaissances_ia.php', 'Fiche supprimée : l’assistant ne s’en sert plus.');
}

if ($action !== 'enregistrer') {
    refuser_acces(400, 'Action inconnue.');
}

[$donnees, $saisie, $erreur] = lireFormulaireFicheIA($_POST);
$page = 'connaissances_ia.php?' . ($id ? 'id=' . $id : 'nouvelle=1');
if ($erreur === '' && !$id && (int) $pdo->query("SELECT COUNT(*) FROM ia_conn_ville")->fetchColumn() >= FICHES_IA_MAX) {
    $erreur = 'Nombre maximal de fiches atteint (' . FICHES_IA_MAX . ') : regroupez ou supprimez des fiches.';
}
if ($erreur !== '') {
    $_SESSION['fiches_ia_saisie'] = $saisie;
    retourFiches($page, $erreur, 'erreur');
}

try {
    $id = enregistrerFicheIA($pdo, $id ?: null, $donnees);
} catch (PDOException $e) {
    error_log('traitement_connaissances_ia : ' . $e->getMessage());
    $_SESSION['fiches_ia_saisie'] = $saisie;
    retourFiches($page, 'La fiche n’a pas pu être enregistrée. Réessayez.', 'erreur');
}
journal_securite('connaissances_ia.log', "Fiche IA #$id enregistrée par l'agent #$agent_id");
retourFiches('connaissances_ia.php', 'Fiche enregistrée : l’assistant s’en sert dès le prochain message.');

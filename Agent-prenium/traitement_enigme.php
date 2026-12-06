<?php
/* =========================================================
   Jeu du patrimoine — enregistrement des questions (POST uniquement)
   ---------------------------------------------------------
   action = enregistrer → création ou modification (enigme_agent.php)
   action = monter | descendre → place dans le parcours
   action = afficher | masquer → la question entre ou sort du jeu
   action = supprimer   → effacée avec sa photo ET les points des
                          joueurs sur cette question (case de confirmation)
   Droit gerer_jeu ; jeton CSRF ; journal jeu.log.
   ========================================================= */
require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Middleware/permissions.php';
require_once __DIR__ . '/../Backend/Config/app.php';

header("X-Content-Type-Options: nosniff");

$agent_id = exiger_agent();
exiger_permission('gerer_jeu');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    refuser_acces(405, 'Méthode non autorisée.');
}
if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $_SESSION['jeu_message'] = ['type' => 'erreur', 'texte' => 'La photo est trop lourde (5 Mo au maximum).'];
    header('Location: gestion_jeu.php');
    exit;
}
verifier_csrf();

require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Fonctions/jeu_agent.php';

function retourJeu(string $page, string $texte, string $type = 'succes'): never
{
    $_SESSION['jeu_message'] = ['type' => $type, 'texte' => $texte];
    header('Location: ' . $page);
    exit;
}

$action = (string) ($_POST['action'] ?? '');
$id = ctype_digit((string) ($_POST['id'] ?? '')) ? (int) $_POST['id'] : 0;
$enigme = $id ? enigmeParId($pdo, $id) : null;
if ($id && !$enigme) {
    retourJeu('gestion_jeu.php', 'Cette question est introuvable.', 'erreur');
}
if (in_array($action, ['monter', 'descendre', 'afficher', 'masquer', 'supprimer'], true) && !$enigme) {
    retourJeu('gestion_jeu.php', 'Cette question est introuvable.', 'erreur');
}

/* ---------- Ordre et visibilité ---------- */
if ($action === 'monter' || $action === 'descendre') {
    deplacerEnigme($pdo, $id, $action === 'monter' ? 'haut' : 'bas');
    retourJeu('gestion_jeu.php', 'Ordre du parcours mis à jour.');
}
if ($action === 'afficher' || $action === 'masquer') {
    $pdo->prepare("UPDATE enigmes SET actif = ? WHERE id = ?")->execute([$action === 'afficher' ? 1 : 0, $id]);
    journal_securite('jeu.log', "Question #$id " . ($action === 'afficher' ? 'remise dans le jeu' : 'retirée du jeu') . " par l'agent #$agent_id");
    retourJeu('gestion_jeu.php', $action === 'afficher'
        ? 'La question est de nouveau dans le jeu.'
        : 'La question est retirée du jeu (les points déjà gagnés restent).');
}

/* ---------- Supprimer ---------- */
if ($action === 'supprimer') {
    if (empty($_POST['confirmation'])) {
        retourJeu('enigme_agent.php?id=' . $id, 'Cochez la case de confirmation pour supprimer la question.', 'erreur');
    }
    $pdo->prepare("DELETE FROM enigme_scores WHERE enigme_id = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM enigmes WHERE id = ?")->execute([$id]);
    supprimerImageEnvoyee($enigme['image'], DOSSIER_IMAGES_JEU);
    journal_securite('jeu.log', "Question #$id supprimée par l'agent #$agent_id");
    retourJeu('gestion_jeu.php', 'Question supprimée.');
}

/* ---------- Créer ou modifier ---------- */
if ($action !== 'enregistrer') {
    refuser_acces(400, 'Action inconnue.');
}
[$donnees, $saisie, $erreur] = lireFormulaireEnigme($_POST);
$page = 'enigme_agent.php' . ($id ? '?id=' . $id : '');
if ($erreur !== '') {
    $_SESSION['jeu_saisie'] = $saisie;
    retourJeu($page, $erreur, 'erreur');
}

[$nouvelleImage, $erreurImage] = enregistrerImageEnvoyee($_FILES['image'] ?? null, DOSSIER_IMAGES_JEU, 1400);
if ($erreurImage !== '') {
    $_SESSION['jeu_saisie'] = $saisie;
    retourJeu($page, $erreurImage, 'erreur');
}
$image = false;
if ($nouvelleImage !== null) {
    $image = $nouvelleImage;
} elseif (!empty($_POST['retirer_image'])) {
    $image = null;
}
$imageFinale = $image === false ? ($enigme['image'] ?? null) : $image;
if ($imageFinale && $donnees['credit_image'] === null) {
    supprimerImageEnvoyee($nouvelleImage, DOSSIER_IMAGES_JEU);
    $_SESSION['jeu_saisie'] = $saisie;
    retourJeu($page, 'Indiquez le crédit de la photo (auteur et licence) : c’est obligatoire pour la publier.', 'erreur');
}

try {
    $id = enregistrerEnigme($pdo, $id ?: null, $donnees, $image, $enigme['image'] ?? null);
} catch (PDOException $e) {
    error_log('traitement_enigme : ' . $e->getMessage());
    supprimerImageEnvoyee($nouvelleImage, DOSSIER_IMAGES_JEU);
    $_SESSION['jeu_saisie'] = $saisie;
    retourJeu($page, 'La question n’a pas pu être enregistrée. Réessayez.', 'erreur');
}
// L'ancienne photo envoyée n'est plus utilisée (les photos d'origine du jeu ne sont jamais effacées)
if ($image !== false && $enigme && $enigme['image'] && $enigme['image'] !== $image) {
    supprimerImageEnvoyee($enigme['image'], DOSSIER_IMAGES_JEU);
}
journal_securite('jeu.log', "Question #$id enregistrée par l'agent #$agent_id");
retourJeu('enigme_agent.php?id=' . $id, $donnees['actif']
    ? 'Question enregistrée : elle fait partie du jeu.'
    : 'Question enregistrée, mais masquée : les joueurs ne la voient pas.');

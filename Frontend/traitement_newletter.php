<?php
session_set_cookie_params([
    'httponly' => true,
    'secure'   => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
    'samesite' => 'Strict'
]);
session_start();
require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Fonctions/newsletter.php'; // double confirmation

/** Retour à la page Newsletter avec un message rouge, la saisie conservée. */
function retourNewsletter(string $code, array $saisie = []): never
{
    $_SESSION['newsletter_saisie'] = $saisie;
    header('Location: Newsletter.php?newsletter_error=' . $code);
    exit();
}

// Vérification méthode POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: Newsletter.php');
    exit();
}

// Nettoyage des données
$nom   = trim((string) ($_POST['nom_complet'] ?? ''));
$email = trim((string) ($_POST['email'] ?? ''));
$saisie = ['nom' => mb_substr($nom, 0, 50, 'UTF-8'), 'email' => mb_substr($email, 0, 150, 'UTF-8')];

// Vérification CSRF (sans détruire la session : un citoyen connecté resterait sinon déconnecté)
if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], (string) $_POST['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    retourNewsletter('csrf', $saisie);
}

// Vérification des champs (longueurs de la table newsletter_subscribers)
if ($nom === '' || mb_strlen($nom, 'UTF-8') > 50) {
    retourNewsletter('nom', $saisie);
}
if (mb_strlen($email, 'UTF-8') > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    retourNewsletter('email', $saisie);
}

// Anti-spam simple : 1 inscription toutes les 10 secondes
// (après la validation : une faute de frappe ne bloque pas le nouvel essai)
if (time() - (int) ($_SESSION['last_newsletter_submit'] ?? 0) < 10) {
    retourNewsletter('too_fast', $saisie);
}
$_SESSION['last_newsletter_submit'] = time();

// Double confirmation : l'adresse est enregistrée « à confirmer » et reçoit un lien.
// Personne ne peut donc abonner l'adresse d'un autre. Même réponse dans tous les cas
// (nouvelle adresse, déjà abonnée, à confirmer) : la page ne révèle pas qui est inscrit.
purgerNewsletterNonConfirmees($pdo);
$stmt = $pdo->prepare("SELECT id, confirme_le, jeton FROM newsletter_subscribers WHERE email = ?");
$stmt->execute([$email]);
$abonne = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$abonne) {
    $jeton = nouveauJetonNewsletter();
    $pdo->prepare("INSERT INTO newsletter_subscribers (nom_complet, email, jeton, created_at) VALUES (?, ?, ?, NOW())")
        ->execute([$nom, $email, $jeton]);
    envoyerConfirmationNewsletter($email, $nom, $jeton);
} elseif ($abonne['confirme_le'] === null) {
    // Pas encore confirmée : nouveau lien (le précédent a pu être perdu)
    $jeton = nouveauJetonNewsletter();
    $pdo->prepare("UPDATE newsletter_subscribers SET jeton = ? WHERE id = ?")->execute([$jeton, $abonne['id']]);
    envoyerConfirmationNewsletter($email, $nom, $jeton);
}
// Déjà abonnée et confirmée : rien n'est envoyé (pas de courrier inutile)

header('Location: Newsletter.php?inscription=ok');
exit();

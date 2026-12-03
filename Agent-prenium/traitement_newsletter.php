<?php
/* =========================================================
   Newsletter — enregistrement et envoi (POST uniquement)
   ---------------------------------------------------------
   action = enregistrer → brouillon créé ou modifié
   action = test        → enregistre puis envoie la lettre à l'adresse de l'agent
   action = envoyer     → envoie le brouillon à tous les abonnés confirmés
                          (case de confirmation ; une seule fois : la lettre
                          passe en « envoi » avant le premier e-mail)
   action = supprimer   → efface un brouillon
   Droit envoyer_newsletter ; jeton CSRF ; journal newsletter.log.
   ========================================================= */
require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Middleware/permissions.php';
require_once __DIR__ . '/../Backend/Config/app.php';

header("X-Content-Type-Options: nosniff");

$agent_id = exiger_agent();
exiger_permission('envoyer_newsletter');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    refuser_acces(405, 'Méthode non autorisée.');
}
verifier_csrf();

require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Fonctions/newsletter.php';

function retourNewsletterAgent(string $page, string $texte, string $type = 'succes'): never
{
    $_SESSION['newsletter_message'] = ['type' => $type, 'texte' => $texte];
    header('Location: ' . $page);
    exit;
}

$action = (string) ($_POST['action'] ?? '');
$id = ctype_digit((string) ($_POST['id'] ?? '')) ? (int) $_POST['id'] : 0;
$lettre = $id ? lettreParId($pdo, $id) : null;
if ($id && !$lettre) {
    retourNewsletterAgent('gestion_newsletter.php', 'Cette lettre est introuvable.', 'erreur');
}
if ($lettre && $lettre['statut'] !== 'brouillon') {
    retourNewsletterAgent('newsletter_agent.php?id=' . $id, 'Cette lettre est déjà envoyée : elle ne peut plus être modifiée.', 'erreur');
}
$page = 'newsletter_agent.php' . ($id ? '?id=' . $id : '');

/* ---------- Supprimer un brouillon ---------- */
if ($action === 'supprimer') {
    if (!$lettre) {
        retourNewsletterAgent('gestion_newsletter.php', 'Cette lettre est introuvable.', 'erreur');
    }
    $pdo->prepare("DELETE FROM newsletter_lettres WHERE id = ? AND statut = 'brouillon'")->execute([$id]);
    journal_securite('newsletter.log', "Brouillon #$id supprimé par l'agent #$agent_id");
    retourNewsletterAgent('gestion_newsletter.php', 'Brouillon supprimé.');
}

/* ---------- Envoyer à tous les abonnés ---------- */
if ($action === 'envoyer') {
    if (!$lettre) {
        retourNewsletterAgent('gestion_newsletter.php', 'Enregistrez la lettre avant de l’envoyer.', 'erreur');
    }
    if (empty($_POST['confirmation'])) {
        retourNewsletterAgent($page, 'Cochez la case de confirmation pour envoyer la lettre.', 'erreur');
    }
    if (compteursNewsletter($pdo)['confirmes'] === 0) {
        retourNewsletterAgent($page, 'Personne n’est encore abonné : la lettre n’a pas été envoyée.', 'erreur');
    }
    // Réservation : une seule requête peut passer la lettre de « brouillon » à « envoi » (pas de double envoi)
    $reserve = $pdo->prepare("UPDATE newsletter_lettres SET statut = 'envoi', envoyee_par = ?, envoyee_le = NOW()
                              WHERE id = ? AND statut = 'brouillon'");
    $reserve->execute([$agent_id, $id]);
    if ($reserve->rowCount() !== 1) {
        retourNewsletterAgent($page, 'Cette lettre est déjà en cours d’envoi.', 'erreur');
    }
    [$envoyes, $echecs] = envoyerLettreAuxAbonnes($pdo, $lettre);
    $pdo->prepare("UPDATE newsletter_lettres SET statut = 'envoyee', nb_destinataires = ?, nb_echecs = ? WHERE id = ?")
        ->execute([$envoyes, $echecs, $id]);
    journal_securite('newsletter.log', "Lettre #$id envoyée par l'agent #$agent_id : $envoyes envoi(s), $echecs échec(s)");
    retourNewsletterAgent($page, "Lettre envoyée à $envoyes abonné" . ($envoyes > 1 ? 's' : '') . '.'
        . ($echecs ? " $echecs envoi" . ($echecs > 1 ? 's ont' : ' a') . ' échoué (voir le journal du serveur de messagerie).' : ''),
        $echecs && !$envoyes ? 'erreur' : 'succes');
}

/* ---------- Enregistrer (et éventuellement s'envoyer un test) ---------- */
if (!in_array($action, ['enregistrer', 'test'], true)) {
    refuser_acces(400, 'Action inconnue.');
}
[$donnees, $saisie, $erreur] = lireFormulaireLettre($_POST);
if ($erreur !== '') {
    $_SESSION['newsletter_saisie'] = $saisie;
    retourNewsletterAgent($page, $erreur, 'erreur');
}
if ($lettre) {
    $pdo->prepare("UPDATE newsletter_lettres SET sujet = ?, contenu = ?, modifie_le = NOW() WHERE id = ? AND statut = 'brouillon'")
        ->execute([$donnees['sujet'], $donnees['contenu'], $id]);
} else {
    $pdo->prepare("INSERT INTO newsletter_lettres (sujet, contenu, cree_par) VALUES (?, ?, ?)")
        ->execute([$donnees['sujet'], $donnees['contenu'], $agent_id]);
    $id = (int) $pdo->lastInsertId();
}
$page = 'newsletter_agent.php?id=' . $id;

if ($action === 'test') {
    $stmt = $pdo->prepare("SELECT email FROM agents WHERE id = ?");
    $stmt->execute([$agent_id]);
    $email = (string) $stmt->fetchColumn();
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        retourNewsletterAgent($page, 'Brouillon enregistré, mais votre compte n’a pas d’adresse e-mail valide pour le test.', 'erreur');
    }
    $ok = sendMail($email, '[Test] ' . $donnees['sujet'], corpsLettre($donnees['sujet'], $donnees['contenu'], url_app('Frontend/Newsletter.php')));
    journal_securite('newsletter.log', "Test de la lettre #$id envoyé à l'agent #$agent_id");
    retourNewsletterAgent($page, $ok
        ? 'Brouillon enregistré. Un exemplaire de test vient d’être envoyé à votre adresse.'
        : 'Brouillon enregistré, mais l’envoi du test a échoué (serveur de messagerie).', $ok ? 'succes' : 'erreur');
}
retourNewsletterAgent($page, 'Brouillon enregistré.');

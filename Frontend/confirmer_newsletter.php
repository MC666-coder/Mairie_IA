<?php
/* =========================================================
   Newsletter : « Confirmer mon inscription » (lien reçu par e-mail)
   ---------------------------------------------------------
   GET  ?jeton=…  : page avec un bouton (un lien ouvert par un
                    antivirus de messagerie ne confirme donc rien) ;
   POST           : confirme l'adresse (jeton CSRF de la session).
   Jeton inconnu : même message que s'il était déjà utilisé.
   ========================================================= */
session_set_cookie_params([
    'httponly' => true,
    'secure'   => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
    'samesite' => 'Strict'
]);
session_start();
require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Fonctions/newsletter.php';
require_once __DIR__ . '/../Backend/Fonctions/page_auth.php';

header('Referrer-Policy: no-referrer'); // le jeton de l'adresse ne part pas vers d'autres sites
header('X-Robots-Tag: noindex');

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$jeton = jetonNewsletterValide($_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['jeton'] ?? null) : ($_GET['jeton'] ?? null));
$abonne = $jeton ? abonneParJeton($pdo, $jeton) : null;
$etat = $abonne ? ($abonne['confirme_le'] ? 'deja' : 'a_confirmer') : 'invalide';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $etat === 'a_confirmer') {
    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $etat = 'expire';
    } else {
        $pdo->prepare("UPDATE newsletter_subscribers SET confirme_le = NOW() WHERE id = ? AND confirme_le IS NULL")
            ->execute([$abonne['id']]);
        $etat = 'confirme';
    }
}

debutPageAuth('Newsletter', 'Newsletter', 'Confirmation de votre inscription.', 'newsletter');
$e = fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
?>
            <div class="carte-auth">
                <?php if ($etat === 'a_confirmer' || $etat === 'expire'): ?>
                    <?= enteteAuth('courrier', 'Confirmer votre inscription', 'Dernière étape pour recevoir la newsletter') ?>
                    <?php if ($etat === 'expire'): ?>
                        <p class="carte-auth-texte" role="alert">La page a expiré : cliquez de nouveau sur le bouton.</p>
                    <?php endif; ?>
                    <p class="carte-auth-texte">Vous recevrez par e-mail les informations de la mairie. Vous pourrez vous désinscrire à tout moment depuis chaque lettre.</p>
                    <form method="post" action="confirmer_newsletter.php">
                        <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="jeton" value="<?= $e($jeton) ?>">
                        <button type="submit" class="btn-submit">Confirmer mon inscription</button>
                    </form>
                <?php elseif ($etat === 'confirme' || $etat === 'deja'): ?>
                    <?= enteteAuth('valide', 'Inscription confirmée', 'Merci !') ?>
                    <p class="carte-auth-texte">Vous recevrez la prochaine newsletter de la mairie à votre adresse e-mail.</p>
                    <a class="btn-submit btn-lien" href="index.php">Retour à l’accueil</a>
                <?php else: ?>
                    <?= enteteAuth('alerte', 'Lien invalide', 'Ce lien ne peut pas être utilisé') ?>
                    <p class="carte-auth-texte">Il est peut-être incomplet, ou l’inscription a été annulée. Vous pouvez vous inscrire de nouveau.</p>
                    <a class="btn-submit btn-lien" href="Newsletter.php">S’inscrire à la newsletter</a>
                <?php endif; ?>
            </div>
<?php
finPageAuth();

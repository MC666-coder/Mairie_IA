<?php
/* =========================================================
   Newsletter : « Se désinscrire » (lien en bas de chaque lettre)
   ---------------------------------------------------------
   GET  ?jeton=…  : page avec un bouton (un lien ouvert par un
                    antivirus de messagerie ne désinscrit donc personne) ;
   POST           : l'inscription est EFFACÉE (nom et adresse), pas
                    seulement désactivée (RGPD : retrait du consentement).
   Jeton inconnu : même message que si la personne était déjà désinscrite.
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

header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex');

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$jeton = jetonNewsletterValide($_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['jeton'] ?? null) : ($_GET['jeton'] ?? null));
$abonne = $jeton ? abonneParJeton($pdo, $jeton) : null;
$etat = $abonne ? 'abonne' : 'introuvable';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $abonne) {
    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $etat = 'expire';
    } else {
        $pdo->prepare("DELETE FROM newsletter_subscribers WHERE id = ?")->execute([$abonne['id']]);
        $etat = 'desinscrit';
    }
}

debutPageAuth('Désinscription', 'Newsletter', 'Désinscription de la newsletter.', 'newsletter');
$e = fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
?>
            <div class="carte-auth">
                <?php if ($etat === 'abonne' || $etat === 'expire'): ?>
                    <?= enteteAuth('courrier', 'Se désinscrire', 'Vous ne recevrez plus la newsletter') ?>
                    <?php if ($etat === 'expire'): ?>
                        <p class="carte-auth-texte" role="alert">La page a expiré : cliquez de nouveau sur le bouton.</p>
                    <?php endif; ?>
                    <p class="carte-auth-texte">Votre nom et votre adresse seront effacés de la liste des abonnés.</p>
                    <form method="post" action="desinscription_newsletter.php">
                        <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="jeton" value="<?= $e($jeton) ?>">
                        <button type="submit" class="btn-submit">Me désinscrire</button>
                    </form>
                <?php else: ?>
                    <?= enteteAuth('valide', 'Vous êtes désinscrit', 'Vous ne recevrez plus la newsletter') ?>
                    <p class="carte-auth-texte">Votre adresse ne figure plus dans la liste des abonnés. Vous pouvez vous réinscrire à tout moment.</p>
                    <a class="btn-submit btn-lien" href="index.php">Retour à l’accueil</a>
                <?php endif; ?>
            </div>
<?php
finPageAuth();

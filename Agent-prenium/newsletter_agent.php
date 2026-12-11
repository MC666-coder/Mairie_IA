<?php
/* =========================================================
   NEWSLETTER — rédiger, tester et envoyer une lettre (portail agent)
   newsletter_agent.php        → nouvelle lettre
   newsletter_agent.php?id=3   → brouillon (modifiable) ou lettre envoyée (lecture)
   Actions : traitement_newsletter.php (POST + jeton CSRF).
   ========================================================= */
require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Middleware/permissions.php';
require_once __DIR__ . '/../Backend/Fonctions/gabarit_agent.php';

header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");

$agent_id = exiger_agent();
exiger_permission('envoyer_newsletter');

require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Fonctions/newsletter.php';
require_once __DIR__ . '/../Backend/Fonctions/panneau_redaction_ia.php'; // aide à la rédaction (IA)

$stmt = $pdo->prepare("
    SELECT a.nom AS nom_agent, a.prenom AS prenom_agent, a.role, a.niveau_acces, a.email, s.nom_service AS Nom_service
    FROM agents a LEFT JOIN services s ON a.service_id = s.id WHERE a.id = ?
");
$stmt->execute([$agent_id]);
$agent = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

$id = ctype_digit((string) ($_GET['id'] ?? '')) ? (int) $_GET['id'] : 0;
$lettre = $id ? lettreParId($pdo, $id) : null;
if ($id && !$lettre) {
    $_SESSION['newsletter_message'] = ['type' => 'erreur', 'texte' => 'Cette lettre est introuvable.'];
    header('Location: gestion_newsletter.php');
    exit;
}
$modifiable = !$lettre || $lettre['statut'] === 'brouillon';

$saisie = ['sujet' => (string) ($lettre['sujet'] ?? ''), 'contenu' => (string) ($lettre['contenu'] ?? '')];
$saisie = array_merge($saisie, array_map('strval', (array) ($_SESSION['newsletter_saisie'] ?? [])));
$message = $_SESSION['newsletter_message'] ?? null;
unset($_SESSION['newsletter_saisie'], $_SESSION['newsletter_message']);

$abonnes = compteursNewsletter($pdo)['confirmes'];
$jeton = jeton_csrf();
$titrePage = !$lettre ? 'Nouvelle lettre' : ($modifiable ? 'Modifier la lettre' : 'Lettre envoyée');
$inactif = $modifiable ? '' : 'disabled';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= eAgent($titrePage) ?> - Espace agent</title>
    <?= feuillesAgent() ?>
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline';
                   script-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self';
                   connect-src 'self' https://generativelanguage.googleapis.com;">
</head>
<body>

<?= debutPageAgent('newsletter', $agent) ?>

<main class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-10 lg:py-10">

    <a href="gestion_newsletter.php" class="-ml-2 inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-sm font-semibold text-encre-500 transition hover:bg-white hover:text-encre-900">
        <?= icone('fleche-gauche') ?> Newsletter
    </a>
    <h1 class="mt-3 text-2xl font-extrabold tracking-tight text-encre-900 sm:text-3xl"><?= eAgent($titrePage) ?></h1>

    <?php if ($message): ?>
        <div class="mt-5 flex items-start gap-2 rounded-xl px-4 py-3 text-sm font-medium ring-1 <?= $message['type'] === 'erreur'
                ? 'bg-red-50 text-red-800 ring-red-600/20' : 'bg-marque-50 text-marque-800 ring-marque-600/20' ?>"
             role="<?= $message['type'] === 'erreur' ? 'alert' : 'status' ?>">
            <?= icone($message['type'] === 'erreur' ? 'croix' : 'valide', 'mt-0.5') ?> <?= eAgent($message['texte']) ?>
        </div>
    <?php endif; ?>

    <div class="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">

        <div class="grid gap-6">
            <form action="traitement_newsletter.php" method="POST" class="carte-agent grid gap-4">
                <input type="hidden" name="csrf_token" value="<?= eAgent($jeton) ?>">
                <?php if ($lettre): ?><input type="hidden" name="id" value="<?= (int) $lettre['id'] ?>"><?php endif; ?>
                <fieldset class="m-0 grid min-w-0 gap-4 border-0 p-0" <?= $inactif ?>>
                    <legend class="etiquette-agent mb-1">La lettre</legend>
                    <div>
                        <label for="sujet" class="text-sm font-semibold text-encre-800">Objet de l’e-mail <span class="text-red-600">*</span></label>
                        <input type="text" id="sujet" name="sujet" required maxlength="<?= NEWSLETTER_LIMITES['sujet'] ?>"
                               value="<?= eAgent($saisie['sujet']) ?>" class="champ-agent mt-1 w-full" placeholder="Les rendez-vous de décembre">
                    </div>
                    <div>
                        <label for="contenu" class="text-sm font-semibold text-encre-800">Texte <span class="text-red-600">*</span></label>
                        <textarea id="contenu" name="contenu" required rows="14" maxlength="<?= NEWSLETTER_LIMITES['contenu'] ?>"
                                  class="champ-agent mt-1 w-full" aria-describedby="aide-contenu"><?= eAgent($saisie['contenu']) ?></textarea>
                        <p id="aide-contenu" class="mt-1 text-xs text-encre-500">Laissez une ligne vide entre deux paragraphes. L’en-tête de la mairie, le lien vers le site et le lien « Se désinscrire » sont ajoutés automatiquement.</p>
                        <?php if ($modifiable): ?><?= boutonPlusClairIA() ?><?php endif; ?>
                    </div>
                </fieldset>
                <?php if ($modifiable): ?>
                    <div class="flex flex-wrap justify-end gap-2 border-t border-encre-100 pt-4">
                        <button type="submit" name="action" value="enregistrer"
                                class="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-encre-800 ring-1 ring-encre-900/15 transition hover:bg-encre-50">
                            Enregistrer le brouillon
                        </button>
                        <button type="submit" name="action" value="test" class="bouton-agent"
                                title="<?= eAgent('Envoyé à ' . ($agent['email'] ?? '')) ?>">
                            <?= icone('envoyer') ?> M’envoyer un test
                        </button>
                    </div>
                <?php endif; ?>
            </form>

            <?php if ($lettre): ?>
                <!-- Aperçu : exactement le gabarit envoyé aux abonnés (version enregistrée) -->
                <section class="carte-agent" aria-labelledby="titre-apercu">
                    <h2 id="titre-apercu" class="titre-carte"><?= icone('oeil') ?> Aperçu de l’e-mail</h2>
                    <p class="mt-1 text-xs text-encre-500">Version enregistrée<?= $modifiable ? ' (enregistrez pour mettre l’aperçu à jour)' : '' ?>.</p>
                    <div class="mt-3 overflow-hidden rounded-xl ring-1 ring-encre-900/10">
                        <?= corpsLettre($lettre['sujet'], $lettre['contenu'], '#') ?>
                    </div>
                </section>
            <?php endif; ?>
        </div>

        <aside class="flex flex-col gap-4 lg:sticky lg:top-8 lg:max-h-[calc(100vh-4rem)] lg:overflow-y-auto" aria-label="Envoi">
            <?php if ($modifiable): ?>
                <?= panneauRedactionIA('newsletter', ['objet' => 'sujet', 'texte' => 'contenu'], $jeton) ?>
            <?php endif; ?>
            <div class="carte-agent">
                <h2 class="titre-carte"><?= icone('courrier') ?> Envoi</h2>
                <?php if (!$lettre): ?>
                    <p class="mt-2 text-sm text-encre-600">Enregistrez d’abord la lettre, puis envoyez-vous un test pour la relire dans votre messagerie.</p>
                <?php elseif (!$modifiable): ?>
                    <dl class="mt-3 grid gap-2 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-encre-500">Envoyée le</dt><dd class="font-medium text-encre-800"><?= eAgent(dateAgent($lettre['envoyee_le'])) ?></dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-encre-500">Abonnés</dt><dd class="font-medium text-encre-800"><?= (int) $lettre['nb_destinataires'] ?></dd></div>
                        <?php if ((int) $lettre['nb_echecs'] > 0): ?>
                            <div class="flex justify-between gap-3"><dt class="text-encre-500">Échecs</dt><dd class="font-medium text-red-700"><?= (int) $lettre['nb_echecs'] ?></dd></div>
                        <?php endif; ?>
                    </dl>
                <?php elseif ($abonnes === 0): ?>
                    <p class="mt-2 text-sm text-encre-600">Aucun abonné confirmé pour l’instant : la lettre ne peut pas encore être envoyée.</p>
                <?php else: ?>
                    <form method="POST" action="traitement_newsletter.php" class="mt-2 grid gap-3">
                        <input type="hidden" name="csrf_token" value="<?= eAgent($jeton) ?>">
                        <input type="hidden" name="id" value="<?= (int) $lettre['id'] ?>">
                        <p class="text-sm text-encre-600">La version <strong>enregistrée</strong> sera envoyée à <strong><?= $abonnes ?> abonné<?= $abonnes > 1 ? 's' : '' ?></strong>. Une lettre envoyée ne peut plus être modifiée.</p>
                        <label class="flex items-start gap-2 text-sm text-encre-800">
                            <input type="checkbox" name="confirmation" value="1" required class="mt-0.5 size-4 accent-marque-600">
                            J’ai relu le test et je confirme l’envoi
                        </label>
                        <button type="submit" name="action" value="envoyer" class="bouton-agent w-full justify-center">
                            <?= icone('envoyer') ?> Envoyer à <?= $abonnes ?> abonné<?= $abonnes > 1 ? 's' : '' ?>
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <?php if ($lettre && $modifiable): ?>
                <form method="POST" action="traitement_newsletter.php" class="carte-agent">
                    <input type="hidden" name="csrf_token" value="<?= eAgent($jeton) ?>">
                    <input type="hidden" name="id" value="<?= (int) $lettre['id'] ?>">
                    <button type="submit" name="action" value="supprimer"
                            class="inline-flex w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-red-700 ring-1 ring-red-600/30 transition hover:bg-red-50">
                        <?= icone('croix') ?> Supprimer ce brouillon
                    </button>
                </form>
            <?php endif; ?>
        </aside>
    </div>
</main>

<?php if ($modifiable): ?>
<script src="assets/js/redaction_ia.js?v=<?= @filemtime(__DIR__ . '/assets/js/redaction_ia.js') ?>" defer></script>
<?php endif; ?>
<?= finPageAgent() ?>
</body>
</html>

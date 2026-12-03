<?php
/* =========================================================
   NEWSLETTER — abonnés et lettres (portail agent)
   Administrateur, direction, communication (envoyer_newsletter).
   Rédaction : newsletter_agent.php ; actions : traitement_newsletter.php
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

$stmt = $pdo->prepare("
    SELECT a.nom AS nom_agent, a.prenom AS prenom_agent, a.role, a.niveau_acces, s.nom_service AS Nom_service
    FROM agents a LEFT JOIN services s ON a.service_id = s.id WHERE a.id = ?
");
$stmt->execute([$agent_id]);
$agent = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

purgerNewsletterNonConfirmees($pdo);
$compteurs = compteursNewsletter($pdo);
$lettres = $pdo->query("
    SELECT l.id, l.sujet, l.statut, l.cree_le, l.modifie_le, l.envoyee_le, l.nb_destinataires, l.nb_echecs,
           a.prenom, a.nom
    FROM newsletter_lettres l LEFT JOIN agents a ON a.id = COALESCE(l.envoyee_par, l.cree_par)
    ORDER BY (l.statut = 'brouillon') DESC, COALESCE(l.envoyee_le, l.modifie_le, l.cree_le) DESC
    LIMIT 100
")->fetchAll(PDO::FETCH_ASSOC);

$message = $_SESSION['newsletter_message'] ?? null;
unset($_SESSION['newsletter_message']);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Newsletter - Espace agent</title>
    <?= feuillesAgent() ?>
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline';
                   script-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self';
                   connect-src 'self' https://generativelanguage.googleapis.com;">
</head>
<body>

<?= debutPageAgent('newsletter', $agent) ?>

<main class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-10 lg:py-10">

    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight text-encre-900 sm:text-3xl">Newsletter</h1>
            <p class="mt-1 text-sm text-encre-500">Les lettres envoyées par e-mail aux habitants abonnés.</p>
        </div>
        <a href="newsletter_agent.php" class="bouton-agent"><?= icone('plus') ?> Nouvelle lettre</a>
    </div>

    <?php if ($message): ?>
        <div class="mt-5 flex items-start gap-2 rounded-xl px-4 py-3 text-sm font-medium ring-1 <?= $message['type'] === 'erreur'
                ? 'bg-red-50 text-red-800 ring-red-600/20' : 'bg-marque-50 text-marque-800 ring-marque-600/20' ?>"
             role="<?= $message['type'] === 'erreur' ? 'alert' : 'status' ?>">
            <?= icone($message['type'] === 'erreur' ? 'croix' : 'valide', 'mt-0.5') ?> <?= eAgent($message['texte']) ?>
        </div>
    <?php endif; ?>

    <div class="mt-6 grid gap-3 sm:grid-cols-2">
        <div class="carte-agent flex items-center gap-4">
            <span class="grid size-11 place-items-center rounded-xl bg-marque-50 text-xl text-marque-700"><?= icone('groupe') ?></span>
            <div><p class="text-2xl font-extrabold text-encre-900"><?= $compteurs['confirmes'] ?></p>
                <p class="text-sm text-encre-500">abonné<?= $compteurs['confirmes'] > 1 ? 's' : '' ?> confirmé<?= $compteurs['confirmes'] > 1 ? 's' : '' ?> : ils reçoivent les lettres</p></div>
        </div>
        <div class="carte-agent flex items-center gap-4">
            <span class="grid size-11 place-items-center rounded-xl bg-amber-50 text-xl text-amber-700"><?= icone('horloge') ?></span>
            <div><p class="text-2xl font-extrabold text-encre-900"><?= $compteurs['a_confirmer'] ?></p>
                <p class="text-sm text-encre-500">en attente de confirmation (effacées après <?= NEWSLETTER_NON_CONFIRMEE_JOURS ?> jours)</p></div>
        </div>
    </div>
    <p class="mt-2 text-xs text-encre-500">Pour protéger les abonnés, leurs adresses ne sont pas affichées ici. Chaque lettre contient un lien « Se désinscrire ».</p>

    <section class="mt-6 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-encre-900/5" aria-label="Lettres">
        <?php if (!$lettres): ?>
            <div class="px-5 py-14 text-center">
                <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-encre-100 text-2xl text-encre-400"><?= icone('courrier') ?></span>
                <p class="mt-3 font-semibold text-encre-900">Aucune lettre pour l’instant</p>
                <p class="mt-1 text-sm text-encre-500">Rédigez la première : vous pourrez vous l’envoyer en test avant de l’envoyer aux abonnés.</p>
            </div>
        <?php else: ?>
            <ul class="divide-y divide-encre-100">
                <?php foreach ($lettres as $l): ?>
                    <li class="flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-center sm:gap-5">
                        <div class="min-w-0 flex-1">
                            <p class="flex flex-wrap items-center gap-2">
                                <span class="truncate text-sm font-bold text-encre-900"><?= eAgent($l['sujet']) ?></span>
                                <?php if ($l['statut'] === 'brouillon'): ?>
                                    <span class="rounded-full bg-encre-100 px-2.5 py-0.5 text-xs font-semibold text-encre-600 ring-1 ring-encre-500/20">Brouillon</span>
                                <?php else: ?>
                                    <span class="rounded-full bg-marque-50 px-2.5 py-0.5 text-xs font-semibold text-marque-700 ring-1 ring-marque-600/20"><?= $l['statut'] === 'envoi' ? 'Envoi en cours' : 'Envoyée' ?></span>
                                <?php endif; ?>
                            </p>
                            <p class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs text-encre-500">
                                <span class="inline-flex items-center gap-1"><?= icone('horloge') ?>
                                    <?= $l['statut'] === 'brouillon'
                                        ? 'Modifiée le ' . eAgent(dateAgent($l['modifie_le'] ?? $l['cree_le']))
                                        : 'Envoyée le ' . eAgent(dateAgent($l['envoyee_le'])) . ' à ' . (int) $l['nb_destinataires'] . ' abonné' . ((int) $l['nb_destinataires'] > 1 ? 's' : '') ?></span>
                                <?php if ($l['prenom'] || $l['nom']): ?>
                                    <span class="inline-flex items-center gap-1"><?= icone('stylo') ?> <?= eAgent(trim($l['prenom'] . ' ' . $l['nom'])) ?></span>
                                <?php endif; ?>
                            </p>
                        </div>
                        <a href="newsletter_agent.php?id=<?= (int) $l['id'] ?>"
                           class="inline-flex w-fit items-center gap-1 rounded-lg bg-encre-50 px-3 py-1.5 text-xs font-semibold text-encre-700 ring-1 ring-encre-900/10 hover:bg-encre-100">
                            <?= icone($l['statut'] === 'brouillon' ? 'stylo' : 'oeil') ?> <?= $l['statut'] === 'brouillon' ? 'Modifier' : 'Voir' ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</main>

<?= finPageAgent() ?>
</body>
</html>

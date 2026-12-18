<?php
/* =========================================================
   JEU DU PATRIMOINE — les questions du parcours (portail agent)
   Administrateur, direction, communication (gerer_jeu).
   Formulaire : enigme_agent.php ; actions : traitement_enigme.php
   ========================================================= */
require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Middleware/permissions.php';
require_once __DIR__ . '/../Backend/Fonctions/gabarit_agent.php';

header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");

$agent_id = exiger_agent();
exiger_permission('gerer_jeu');

require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Fonctions/jeu_agent.php';

$stmt = $pdo->prepare("
    SELECT a.nom AS nom_agent, a.prenom AS prenom_agent, a.role, a.niveau_acces, s.nom_service AS Nom_service
    FROM agents a LEFT JOIN services s ON a.service_id = s.id WHERE a.id = ?
");
$stmt->execute([$agent_id]);
$agent = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

$enigmes = $pdo->query("SELECT * FROM enigmes ORDER BY ordre, id")->fetchAll(PDO::FETCH_ASSOC);
$stats = statistiquesEnigmes($pdo);
$actives = array_filter($enigmes, fn ($e) => (int) $e['actif'] === 1);
$pointsMax = array_sum(array_map('pointsMaximum', $actives));
$parNiveau = array_count_values(array_column($actives, 'niveau'));
$joueurs = (int) $pdo->query("SELECT COUNT(DISTINCT citoyens_id) FROM enigme_scores")->fetchColumn();

$message = $_SESSION['jeu_message'] ?? null;
unset($_SESSION['jeu_message']);
$jeton = jeton_csrf();
$couleursNiveau = [
    'facile' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
    'moyen' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
    'difficile' => 'bg-rose-50 text-rose-700 ring-rose-600/20',
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Jeu du patrimoine - Espace agent</title>
    <?= feuillesAgent() ?>
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline';
                   script-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self';
                   connect-src 'self' https://generativelanguage.googleapis.com;">
</head>
<body>

<?= debutPageAgent('jeu', $agent) ?>

<main class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-10 lg:py-10">

    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight text-encre-900 sm:text-3xl">Jeu du patrimoine</h1>
            <p class="mt-1 text-sm text-encre-500">Les questions du parcours, dans l’ordre où les joueurs les découvrent.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="generateur_enigmes.php"
               class="inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-violet-700 ring-1 ring-violet-600/30 transition hover:bg-violet-50">Proposer avec l’IA</a>
            <a href="enigme_agent.php" class="bouton-agent"><?= icone('plus') ?> Nouvelle question</a>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="mt-5 flex items-start gap-2 rounded-xl px-4 py-3 text-sm font-medium ring-1 <?= $message['type'] === 'erreur'
                ? 'bg-red-50 text-red-800 ring-red-600/20' : 'bg-marque-50 text-marque-800 ring-marque-600/20' ?>"
             role="<?= $message['type'] === 'erreur' ? 'alert' : 'status' ?>">
            <?= icone($message['type'] === 'erreur' ? 'croix' : 'valide', 'mt-0.5') ?> <?= eAgent($message['texte']) ?>
        </div>
    <?php endif; ?>

    <div class="mt-6 grid gap-3 sm:grid-cols-3">
        <div class="carte-agent"><p class="text-2xl font-extrabold text-encre-900"><?= count($actives) ?></p>
            <p class="text-sm text-encre-500">questions dans le jeu (<?= (int) ($parNiveau['facile'] ?? 0) ?> faciles, <?= (int) ($parNiveau['moyen'] ?? 0) ?> moyennes, <?= (int) ($parNiveau['difficile'] ?? 0) ?> difficiles)</p></div>
        <div class="carte-agent"><p class="text-2xl font-extrabold text-encre-900"><?= $pointsMax ?></p>
            <p class="text-sm text-encre-500">points possibles (sans les bonus de rapidité)</p></div>
        <div class="carte-agent"><p class="text-2xl font-extrabold text-encre-900"><?= $joueurs ?></p>
            <p class="text-sm text-encre-500">joueur<?= $joueurs > 1 ? 's' : '' ?> ayant commencé le parcours</p></div>
    </div>
    <p class="mt-2 text-xs text-encre-500">Le taux de réussite aide à régler le niveau : une question « difficile » trouvée par 90 % des joueurs est sans doute trop facile.</p>

    <section class="mt-6 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-encre-900/5" aria-label="Questions du parcours">
        <?php if (!$enigmes): ?>
            <div class="px-5 py-14 text-center">
                <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-encre-100 text-2xl text-encre-400"><?= icone('trophee') ?></span>
                <p class="mt-3 font-semibold text-encre-900">Aucune question pour l’instant</p>
            </div>
        <?php else: ?>
            <ol class="divide-y divide-encre-100">
                <?php $rang = 0; foreach ($enigmes as $i => $e):
                    $actif = (int) $e['actif'] === 1;
                    if ($actif) { $rang++; }
                    $s = $stats[(int) $e['id']] ?? ['joueurs' => 0, 'trouvees' => 0];
                    $taux = $s['joueurs'] > 0 ? (int) round(100 * $s['trouvees'] / $s['joueurs']) : null;
                    $image = urlImageEnigme($e['image'], '../Frontend/'); ?>
                    <li class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:gap-4 <?= $actif ? '' : 'bg-encre-50/60' ?>">
                        <span class="grid size-8 shrink-0 place-items-center rounded-full text-sm font-bold <?= $actif ? 'bg-marque-600 text-white' : 'bg-encre-200 text-encre-500' ?>"
                              title="<?= $actif ? 'Rang dans le parcours' : 'Masquée' ?>"><?= $actif ? $rang : '–' ?></span>
                        <?php if ($image): ?>
                            <img src="<?= eAgent($image) ?>" alt="" class="h-12 w-16 shrink-0 rounded-lg object-cover ring-1 ring-encre-900/10">
                        <?php endif; ?>
                        <div class="min-w-0 flex-1">
                            <p class="flex flex-wrap items-center gap-2">
                                <span class="text-sm font-bold text-encre-900"><?= eAgent($e['titre']) ?></span>
                                <span class="rounded-full px-2 py-0.5 text-[11px] font-bold ring-1 <?= $couleursNiveau[$e['niveau']] ?? '' ?>"><?= eAgent(NIVEAUX_ENIGME[$e['niveau']] ?? $e['niveau']) ?> · <?= pointsMaximum($e) ?> pts</span>
                                <span class="rounded-full bg-encre-100 px-2 py-0.5 text-[11px] font-semibold text-encre-600"><?= eAgent(FORMES_ENIGME[formeEnigme($e)]) ?></span>
                                <?php if (!$actif): ?><span class="rounded-full bg-encre-200 px-2 py-0.5 text-[11px] font-bold text-encre-600">Masquée</span><?php endif; ?>
                            </p>
                            <p class="mt-0.5 line-clamp-1 text-xs text-encre-500"><?= eAgent($e['question']) ?></p>
                            <p class="mt-1 text-xs text-encre-500">
                                <?= $taux === null ? 'Pas encore jouée' : 'Trouvée par ' . $taux . ' % des ' . $s['joueurs'] . ' joueur' . ($s['joueurs'] > 1 ? 's' : '') ?>
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5">
                            <form method="POST" action="traitement_enigme.php" class="flex gap-1">
                                <input type="hidden" name="csrf_token" value="<?= eAgent($jeton) ?>">
                                <input type="hidden" name="id" value="<?= (int) $e['id'] ?>">
                                <button type="submit" name="action" value="monter" <?= $i === 0 ? 'disabled' : '' ?>
                                        class="grid size-8 cursor-pointer place-items-center rounded-lg bg-encre-50 text-encre-600 ring-1 ring-encre-900/10 hover:bg-encre-100 disabled:cursor-default disabled:opacity-30"
                                        aria-label="Monter « <?= eAgent($e['titre']) ?> »"><?= icone('chevron-haut') ?></button>
                                <button type="submit" name="action" value="descendre" <?= $i === count($enigmes) - 1 ? 'disabled' : '' ?>
                                        class="grid size-8 cursor-pointer place-items-center rounded-lg bg-encre-50 text-encre-600 ring-1 ring-encre-900/10 hover:bg-encre-100 disabled:cursor-default disabled:opacity-30"
                                        aria-label="Descendre « <?= eAgent($e['titre']) ?> »"><?= icone('chevron-bas') ?></button>
                                <button type="submit" name="action" value="<?= $actif ? 'masquer' : 'afficher' ?>"
                                        class="inline-flex cursor-pointer items-center gap-1 rounded-lg bg-encre-50 px-2.5 py-1.5 text-xs font-semibold text-encre-700 ring-1 ring-encre-900/10 hover:bg-encre-100">
                                    <?= icone($actif ? 'oeil-barre' : 'oeil') ?> <?= $actif ? 'Masquer' : 'Remettre' ?>
                                </button>
                            </form>
                            <a href="enigme_agent.php?id=<?= (int) $e['id'] ?>"
                               class="inline-flex items-center gap-1 rounded-lg bg-encre-50 px-2.5 py-1.5 text-xs font-semibold text-encre-700 ring-1 ring-encre-900/10 hover:bg-encre-100"><?= icone('stylo') ?> Modifier</a>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>
</main>

<?= finPageAgent() ?>
</body>
</html>

<?php
/* =========================================================
   TENDANCES DES DEMANDES (portail agent)
   ---------------------------------------------------------
   7 derniers jours comparés aux 7 jours d'avant, graphique sur
   8 périodes de 7 jours, services et types en hausse. Tous les
   chiffres sont calculés par le serveur (tendances_demandes.php).
   Bouton facultatif : résumé en 3 phrases écrit par l'IA à partir
   des SEULS chiffres (Backend/Agent_API/resumer_tendances.php).
   Droit : statistiques de toute la mairie (administrateur, direction,
   élu), ou responsable pour son service.
   ========================================================= */

require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Middleware/permissions.php';
require_once __DIR__ . '/../Backend/Fonctions/gabarit_agent.php';

header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");

$agent_id = exiger_agent();
exiger_permission('statistiques_globales', 'traiter_demandes_service');

require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Fonctions/tendances_demandes.php';

$services = $pdo->query("SELECT id, nom_service FROM services ORDER BY nom_service")->fetchAll(PDO::FETCH_KEY_PAIR);
$demande = ctype_digit((string) ($_GET['service_id'] ?? '')) ? (int) $_GET['service_id'] : null;
if ($demande !== null && !isset($services[$demande])) {
    $demande = null;
}
[$condition, $params, $serviceRetenu] = perimetreTendances($demande);
$perimetre = $serviceRetenu ? ($services[$serviceRetenu] ?? 'Service') : 'Toute la mairie';
$t = tendancesDemandes($pdo, $condition, $params);

$stmt = $pdo->prepare("
    SELECT a.nom AS nom_agent, a.prenom AS prenom_agent, a.role, a.niveau_acces, s.nom_service AS Nom_service
    FROM agents a LEFT JOIN services s ON a.service_id = s.id WHERE a.id = ?
");
$stmt->execute([$agent_id]);
$agent = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

/** Écart avec les 7 jours d'avant : texte et couleur (une hausse est « bonne » ou « mauvaise » selon l'indicateur). */
function ecartTendance(?float $cour, ?float $prec, bool $hausseBonne, string $unite = ''): array
{
    if ($cour === null || $prec === null) {
        return ['—', 'text-encre-400'];
    }
    $e = round($cour - $prec, 1);
    if ($e == 0) {
        return ['= stable', 'text-encre-500'];
    }
    $texte = ($e > 0 ? '▲ +' : '▼ ') . str_replace('.', ',', (string) $e) . $unite;
    return [$texte, ($e > 0) === $hausseBonne ? 'text-marque-700' : 'text-red-700'];
}
$cartes = [
    ['Reçues',            $t['kpi']['recues'],   null,  ''],     // ni bonne ni mauvaise : couleur neutre
    ['Traitées',          $t['kpi']['traitees'], true,  ''],
    ['En retard',         $t['kpi']['retards'],  false, ''],
    ['1re réponse (moy.)', $t['kpi']['delai'],   false, ' j'],
];
$maxBarre = max(1, ...array_map(fn ($p) => max($p['recues'], $p['traitees']), $t['periodes']));
$courte = fn (DateTimeImmutable $d) => $d->format('d/m');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tendances - Espace agent</title>
    <?= feuillesAgent() ?>
    <meta name="csrf-token" content="<?= htmlspecialchars(jeton_csrf(), ENT_QUOTES, 'UTF-8') ?>">
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline';
                   script-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self';
                   connect-src 'self' https://generativelanguage.googleapis.com;">
</head>
<body>

<?= debutPageAgent('tendances', $agent) ?>

<main class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-10 lg:py-10">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight text-encre-900 sm:text-3xl">Tendances</h1>
            <p class="mt-1 text-sm text-encre-500"><?= eAgent($perimetre) ?> · 7 derniers jours (du <?= $courte($t['periodes'][TENDANCES_PERIODES - 1]['debut']) ?> au <?= $courte($t['periodes'][TENDANCES_PERIODES - 1]['fin']) ?>) comparés aux 7 jours d’avant.</p>
        </div>
        <?php if (peut('statistiques_globales')): ?>
            <form method="GET" data-filtres-auto class="relative">
                <label for="service_id" class="sr-only">Service</label>
                <select id="service_id" name="service_id" class="cursor-pointer appearance-none rounded-xl border border-encre-200 bg-white py-2.5 pr-9 pl-3 text-sm font-medium text-encre-700 outline-none focus:ring-4 focus:ring-marque-500/15">
                    <option value="">Toute la mairie</option>
                    <?php foreach ($services as $id => $nom): ?>
                        <option value="<?= (int) $id ?>" <?= $serviceRetenu === (int) $id ? 'selected' : '' ?>><?= eAgent($nom) ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-encre-400"><?= icone('chevron-bas') ?></span>
                <noscript><button type="submit" class="ml-2 rounded-xl bg-encre-900 px-3 py-2 text-sm font-semibold text-white">Voir</button></noscript>
            </form>
        <?php endif; ?>
    </div>

    <!-- CHIFFRES CLÉS -->
    <section class="mt-6 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4" aria-label="Chiffres des 7 derniers jours">
        <?php foreach ($cartes as [$libelle, [$cour, $prec], $hausseBonne, $unite]):
            [$texteEcart, $couleur] = ecartTendance($cour, $prec, (bool) $hausseBonne, $unite);
            if ($hausseBonne === null && $texteEcart !== '—') { $couleur = 'text-sky-700'; } ?>
            <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-encre-900/5 sm:p-5">
                <p class="text-sm font-medium text-encre-500"><?= eAgent($libelle) ?></p>
                <p class="mt-2 text-3xl font-extrabold tracking-tight text-encre-900"><?= $cour === null ? '—' : eAgent(str_replace('.', ',', (string) $cour) . $unite) ?></p>
                <p class="mt-1 text-xs font-semibold <?= $couleur ?>"><?= eAgent($texteEcart) ?> <span class="font-normal text-encre-400">vs 7 jours d’avant</span></p>
            </div>
        <?php endforeach; ?>
    </section>

    <!-- RÉSUMÉ DE L'IA (assets/js/tendances.js → resumer_tendances.php) -->
    <section class="mt-6 rounded-2xl bg-violet-50 p-4 ring-1 ring-violet-600/20 sm:p-5" aria-labelledby="titre-resume">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 id="titre-resume" class="flex items-center gap-2 font-bold text-violet-950"><?= icone('assistant') ?> Résumé de la semaine</h2>
                <p class="mt-0.5 text-sm text-violet-900/80">L’IA lit uniquement les chiffres de cette page (aucun message de citoyen) et les résume en 3 phrases.</p>
            </div>
            <button type="button" id="bouton-resume" data-service-id="<?= (int) ($serviceRetenu ?? 0) ?>"
                    class="inline-flex shrink-0 cursor-pointer items-center justify-center gap-2 rounded-xl bg-violet-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-violet-800 disabled:cursor-wait disabled:opacity-60">
                <?= icone('assistant') ?> <span>Résumer avec l’IA</span>
            </button>
        </div>
        <div id="resultat-resume" class="mt-3 text-sm text-violet-950" aria-live="polite"></div>
    </section>

    <div class="mt-6 grid gap-6 xl:grid-cols-[minmax(0,1fr)_320px]">
        <!-- GRAPHIQUE 8 PÉRIODES (SVG dessiné par le serveur, tableau des valeurs pour les lecteurs d'écran) -->
        <section class="carte-agent" aria-labelledby="titre-graphique">
            <h2 id="titre-graphique" class="titre-carte"><?= icone('tendance') ?> Reçues et traitées, par période de 7 jours</h2>
            <div class="mt-4 flex gap-4 text-xs text-encre-600" aria-hidden="true">
                <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-sky-500"></span> Reçues</span>
                <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-marque-500"></span> Traitées</span>
            </div>
            <svg viewBox="0 0 640 230" class="mt-2 w-full" role="img" aria-labelledby="titre-graphique" focusable="false">
                <line x1="0" y1="190" x2="640" y2="190" class="stroke-encre-200" stroke-width="1"/>
                <?php foreach ($t['periodes'] as $i => $p):
                    $x = 12 + $i * 79;
                    $hR = (int) round(160 * $p['recues'] / $maxBarre);
                    $hT = (int) round(160 * $p['traitees'] / $maxBarre);
                    $derniere = $i === TENDANCES_PERIODES - 1; ?>
                    <rect x="<?= $x ?>" y="<?= 190 - $hR ?>" width="26" height="<?= max($hR, 1) ?>" rx="3" class="fill-sky-500<?= $derniere ? '' : ' opacity-70' ?>"><title><?= $p['recues'] ?> reçue(s)</title></rect>
                    <rect x="<?= $x + 29 ?>" y="<?= 190 - $hT ?>" width="26" height="<?= max($hT, 1) ?>" rx="3" class="fill-marque-500<?= $derniere ? '' : ' opacity-70' ?>"><title><?= $p['traitees'] ?> traitée(s)</title></rect>
                    <text x="<?= $x + 13 ?>" y="<?= 184 - $hR ?>" text-anchor="middle" class="fill-encre-600 text-[13px]"><?= $p['recues'] ?></text>
                    <text x="<?= $x + 42 ?>" y="<?= 184 - $hT ?>" text-anchor="middle" class="fill-encre-600 text-[13px]"><?= $p['traitees'] ?></text>
                    <text x="<?= $x + 27 ?>" y="208" text-anchor="middle" class="text-[12px] <?= $derniere ? 'fill-encre-900 font-bold' : 'fill-encre-500' ?>"><?= $courte($p['debut']) ?></text>
                    <text x="<?= $x + 27 ?>" y="222" text-anchor="middle" class="text-[11px] fill-encre-400">→ <?= $courte($p['fin']) ?></text>
                <?php endforeach; ?>
            </svg>
            <table class="sr-only">
                <caption>Demandes reçues et traitées par période de 7 jours</caption>
                <thead><tr><th scope="col">Période</th><th scope="col">Reçues</th><th scope="col">Traitées</th></tr></thead>
                <tbody>
                    <?php foreach ($t['periodes'] as $p): ?>
                        <tr><th scope="row">du <?= $courte($p['debut']) ?> au <?= $courte($p['fin']) ?></th><td><?= $p['recues'] ?></td><td><?= $p['traitees'] ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>

        <div class="flex flex-col gap-6">
            <section class="carte-agent" aria-labelledby="titre-types">
                <h2 id="titre-types" class="titre-carte"><?= icone('tendance') ?> Types en hausse</h2>
                <?php if (!$t['types']): ?>
                    <p class="mt-3 text-sm text-encre-500">Aucun type de demande en nette hausse.</p>
                <?php else: ?>
                    <ul class="mt-3 space-y-2 text-sm">
                        <?php foreach ($t['types'] as $ty): ?>
                            <li class="flex items-center justify-between gap-3">
                                <span class="truncate text-encre-800"><?= eAgent($ty['libelle']) ?></span>
                                <span class="shrink-0 font-semibold text-sky-700"><?= $ty['cour'] ?> <span class="font-normal text-encre-400">(avant : <?= $ty['prec'] ?>)</span></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <p class="mt-4 border-t border-encre-100 pt-3 text-sm text-encre-600">
                    <?= icone('groupe') ?> <strong><?= $t['groupes'] ?></strong> groupe<?= $t['groupes'] > 1 ? 's' : '' ?> de signalements créé<?= $t['groupes'] > 1 ? 's' : '' ?> en 7 jours
                </p>
            </section>
        </div>
    </div>

    <!-- PAR SERVICE -->
    <section class="carte-agent mt-6" aria-labelledby="titre-services">
        <h2 id="titre-services" class="titre-carte"><?= icone('tableau') ?> Par service</h2>
        <?php if (!$t['services']): ?>
            <p class="mt-3 text-sm text-encre-500">Aucune demande sur les 14 derniers jours.</p>
        <?php else: ?>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-[520px] border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-encre-200 text-left text-xs font-semibold uppercase tracking-wider text-encre-500">
                            <th scope="col" class="py-2 pr-3">Service</th>
                            <th scope="col" class="px-2 py-2 text-right">Reçues (7 j)</th>
                            <th scope="col" class="px-2 py-2 text-right">7 jours d’avant</th>
                            <th scope="col" class="px-2 py-2 text-right">Écart</th>
                            <th scope="col" class="py-2 pl-2 text-right">En retard</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-encre-100">
                        <?php foreach ($t['services'] as $s): $e = $s['cour'] - $s['prec']; ?>
                            <tr>
                                <th scope="row" class="py-2.5 pr-3 text-left font-medium text-encre-800"><?= eAgent($s['nom']) ?></th>
                                <td class="px-2 py-2.5 text-right font-semibold text-encre-900"><?= $s['cour'] ?></td>
                                <td class="px-2 py-2.5 text-right text-encre-500"><?= $s['prec'] ?></td>
                                <td class="px-2 py-2.5 text-right font-semibold <?= $e > 0 ? 'text-sky-700' : ($e < 0 ? 'text-encre-500' : 'text-encre-400') ?>"><?= $e > 0 ? '+' . $e : ($e < 0 ? '−' . abs($e) : '=') ?></td>
                                <td class="py-2.5 pl-2 text-right <?= $s['retards'] > 0 ? 'font-bold text-red-700' : 'text-encre-400' ?>"><?= $s['retards'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <p class="mt-3 text-xs text-encre-500">« Traitée » = passée en Résolue ou Clôturée. « En retard » = échéance (réception + délai du service) dépassée sans traitement.</p>
    </section>
</main>

<?= finPageAgent() ?>
<script src="assets/js/tendances.js?v=<?= @filemtime(__DIR__ . '/assets/js/tendances.js') ?>" defer></script>
</body>
</html>

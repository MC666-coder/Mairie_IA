<?php
/* session_init.php : initialisation de la session pour les agents */
require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Fonctions/gabarit_agent.php'; // barre latérale, assistant IA, feuille agent.css


require_once __DIR__ . '/../Backend/Config/db.php';



/* ---------------------------------------------------------
   0) Sécurité HTTP renforcée
--------------------------------------------------------- */
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");
header("Referrer-Policy: strict-origin-when-cross-origin");
// frame-ancestors (anti-clickjacking) : envoyé pour toutes les pages par Backend/Config/entetes_securite.php

/* ---------------------------------------------------------
   1) Vérification de la session agent
--------------------------------------------------------- */
require_once __DIR__ . '/../Backend/Fonctions/acces_demandes.php'; // périmètre selon le profil
require_once __DIR__ . '/../Backend/Fonctions/delais_demandes.php'; // alertes de délai
require_once __DIR__ . '/../Backend/Agent_API/analyse_demande_ia.php'; // résumé court de l'analyse IA
$agent_id = exiger_agent(); // session + profil relu dans la base

/* ---------------------------------------------------------
   2) Récupération des infos agent
--------------------------------------------------------- */
$sql = $pdo->prepare("
    SELECT 
        a.nom AS nom_agent,
        a.prenom AS prenom_agent,
        a.role,
        a.niveau_acces,
        a.identifiant_agent,
        s.nom_service AS Nom_service
    FROM agents a
    LEFT JOIN services s ON a.service_id = s.id
    WHERE a.id = ?
");
$sql->execute([$agent_id]);
$agent = $sql->fetch();

if (!$agent) {
    session_destroy();
    header("Location: connexion_agent.php");
    exit;
}

/* ---------------------------------------------------------
   3) Récupération des statistiques
--------------------------------------------------------- */
// Chiffres et dernières demandes : seulement celles que le profil peut voir
$voitDemandes = peutUnDe(['voir_toutes_demandes', 'voir_demandes_service', 'voir_demandes_a_orienter']);
// Élu (lecture seule) : les chiffres de toute la mairie, sans accès au détail des demandes
$voitChiffres = $voitDemandes || peut('statistiques_globales');
[$conditionVisibles, $paramsVisibles] = conditionDemandesVisibles();
$conditionChiffres = peut('statistiques_globales') ? '1 = 1' : $conditionVisibles;
$paramsChiffres    = peut('statistiques_globales') ? [] : $paramsVisibles;
$sousTitre = match (true) {
    peut('voir_toutes_demandes')     => 'Voici l’activité des demandes citoyennes de toute la mairie.',
    peut('voir_demandes_service')    => 'Voici l’activité des demandes de votre service.',
    peut('voir_demandes_a_orienter') => 'Voici les nouvelles demandes à orienter vers les services.',
    peut('statistiques_globales')    => 'Voici l’activité de la mairie, service par service (lecture seule).',
    default                          => 'Bienvenue dans votre espace.',
};

/* Avancement par service (direction, administrateur, élus) : uniquement des nombres */
$parService = [];
if (peut('statistiques_globales')) {
    $parService = $pdo->query("
        SELECT s.nom_service,
               SUM(d.statut IN ('nouvelle', 'analyse_ia'))  AS a_traiter,
               SUM(d.statut IN ('en_cours', 'en_attente'))  AS en_cours,
               SUM(d.statut IN ('resolue', 'cloturee'))     AS terminees,
               COUNT(*)                                     AS total
        FROM demandes d
        LEFT JOIN services s ON s.id = d.service_id
        GROUP BY d.service_id, s.nom_service
        ORDER BY total DESC, s.nom_service
    ")->fetchAll(PDO::FETCH_ASSOC);
}

/* Alertes de délai (même périmètre que les chiffres ; échéance = réception + délai du service) */
$retards = ['nombre' => 0, 'bientot' => 0, 'parService' => [], 'liste' => []];
if ($voitChiffres) {
    try {
        [$condRetard, $paramsRetard] = conditionDelaiSql('retard');
        [$condBientot, $paramsBientot] = conditionDelaiSql('bientot');
        $stmt = $pdo->prepare("SELECT SUM($condRetard) AS retard, SUM($condBientot) AS bientot
                               FROM demandes d LEFT JOIN services s ON s.id = d.service_id WHERE $conditionChiffres");
        $stmt->execute([...$paramsRetard, ...$paramsBientot, ...$paramsChiffres]);
        $ligne = $stmt->fetch(PDO::FETCH_ASSOC);
        $retards['nombre']  = (int) ($ligne['retard'] ?? 0);
        $retards['bientot'] = (int) ($ligne['bientot'] ?? 0);
        if ($retards['nombre'] > 0) {
            // Où ça bloque : nombre de demandes en retard par service (chiffres seulement)
            $stmt = $pdo->prepare("SELECT s.nom_service, COUNT(*) AS n
                                   FROM demandes d JOIN services s ON s.id = d.service_id
                                   WHERE $condRetard AND $conditionChiffres
                                   GROUP BY s.id, s.nom_service ORDER BY n DESC, s.nom_service LIMIT 6");
            $stmt->execute([...$paramsRetard, ...$paramsChiffres]);
            $retards['parService'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        if ($voitDemandes && $retards['nombre'] > 0) {
            // Les plus en retard d'abord (numéro + service : pas de donnée personnelle)
            $stmt = $pdo->prepare("SELECT d.id, d.created_at, d.statut, s.nom_service, s.delai_moyen
                                   FROM demandes d JOIN services s ON s.id = d.service_id
                                   WHERE $condRetard AND $conditionVisibles
                                   ORDER BY " . sqlEcheanceDemande() . " ASC, d.id ASC LIMIT 4");
            $stmt->execute([...$paramsRetard, ...$paramsVisibles]);
            $retards['liste'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (PDOException $e) {
        error_log('dashboard_agent : calcul des retards impossible');
    }
}

$statQuery = $pdo->prepare("
    SELECT
    COALESCE(SUM(CASE WHEN d.statut = 'nouvelle' THEN 1 ELSE 0 END), 0) AS nouvelle_demandes,
    COALESCE(SUM(CASE WHEN d.statut = 'analyse_ia' THEN 1 ELSE 0 END), 0) AS analyse_ia,
    COALESCE(SUM(CASE WHEN d.statut = 'en_cours' THEN 1 ELSE 0 END), 0) AS en_cours,
    COALESCE(SUM(CASE WHEN d.statut = 'resolue' THEN 1 ELSE 0 END), 0) AS resolue
FROM demandes d
WHERE $conditionChiffres");
$statQuery->execute($paramsChiffres);
$stats = $statQuery->fetch(PDO::FETCH_ASSOC);

/* ---------------------------------------------------------
   4) Récupération des dernières demandes (premium)
--------------------------------------------------------- */
$lastRequests = $pdo->prepare("
    SELECT 
    d.id,
    d.type_id,
    td.code AS type_code,
    td.libelle AS type_libelle,
    td.couleur AS type_couleur,
    td.icone AS type_icone,

    d.message,
    d.priorite,
    d.statut,
    d.created_at,
    d.analyse_ia,

    s.id AS service_id,
    s.nom_service AS nom_service,
    s.description_service AS description_service,

    c.id AS citoyen_id,
    c.prenom_citoyen AS prenom_citoyen,
    c.nom_citoyen AS nom_citoyen

    FROM demandes d
    LEFT JOIN types_demandes td ON d.type_id = td.id
    LEFT JOIN services s ON d.service_id = s.id
    LEFT JOIN citoyens c ON d.citoyen_id = c.id

    WHERE $conditionVisibles
    ORDER BY d.created_at DESC
    LIMIT 10;

");
$lastRequests->execute($paramsVisibles);
$demandes = $lastRequests->fetchAll(PDO::FETCH_ASSOC);

/* Cartes de chiffres : un clic ouvre « Gestion des demandes » avec le filtre de statut déjà réglé */
$cartesStats = [
    ['Nouvelles demandes', $stats['nouvelle_demandes'], 'boite-reception', 'bg-sky-50 text-sky-600',       'nouvelle'],
    ['Analysées par l’IA', $stats['analyse_ia'],       'assistant',       'bg-violet-50 text-violet-600', 'analyse_ia'],
    ['En cours',           $stats['en_cours'],         'horloge',         'bg-amber-50 text-amber-600',   'en_cours'],
    ['Résolues',           $stats['resolue'],          'valide',          'bg-marque-50 text-marque-600', 'resolue'],
];
// Pas encore prises en charge : « Nouvelle » et « Analysée IA » (l'analyse ne traite pas la demande)
$nbNouvelles = (int) $stats['nouvelle_demandes'] + (int) $stats['analyse_ia'];
$ongletNouvelles = (int) $stats['nouvelle_demandes'] > 0 ? 'nouvelle' : 'analyse_ia';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de bord - Espace agent</title>
    <?= feuillesAgent() ?>

    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self';
                   img-src 'self' data:;
                   style-src 'self' 'unsafe-inline';
                   script-src 'self';
                   object-src 'none';
                   base-uri 'self';
                   connect-src 'self' https://generativelanguage.googleapis.com;">
</head>

<body>

<?= debutPageAgent('tableau', $agent) ?>

<main class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-10 lg:py-10">

    <!-- EN-TÊTE -->
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-sm font-medium text-encre-500"><?= eAgent(dateDuJourAgent()) ?></p>
            <h1 class="mt-1 text-2xl font-extrabold tracking-tight text-encre-900 sm:text-3xl">
                Bonjour, <?= eAgent($agent['prenom_agent']) ?>
            </h1>
            <p class="mt-1 text-sm text-encre-500"><?= eAgent($sousTitre) ?></p>
            <?php if (peutUnDe(['statistiques_globales', 'traiter_demandes_service'])): ?>
                <a href="tendances_demandes.php" class="mt-2 inline-flex items-center gap-1.5 text-sm font-semibold text-marque-700 hover:underline"><?= icone('tendance') ?> Tendances de la semaine</a>
            <?php endif; ?>
        </div>
        <!-- Raccourci vers les demandes que personne n'a encore prises en charge -->
        <?php if (!$voitDemandes): ?>
        <?php elseif ($nbNouvelles > 0): ?>
            <a href="gestion_demandes.php?statut=<?= $ongletNouvelles ?>"
               class="inline-flex items-center justify-center gap-2 rounded-xl bg-marque-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm shadow-marque-900/20 transition hover:bg-marque-700">
                <?= icone('boite-reception') ?> Traiter les nouvelles demandes
                <span class="rounded-full bg-white/20 px-2 py-0.5 text-xs font-bold"><?= $nbNouvelles ?></span>
            </a>
        <?php else: ?>
            <span class="inline-flex items-center justify-center gap-2 rounded-xl bg-encre-200 px-4 py-2.5 text-sm font-semibold text-encre-500">
                <?= icone('valide') ?> Aucune nouvelle demande
            </span>
        <?php endif; ?>
    </div>

    <?php if ($voitChiffres): ?>
    <!-- STATISTIQUES (limitées au périmètre du profil ; simples chiffres pour un élu) -->
    <section class="mt-8 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4" aria-label="Statistiques des demandes">
        <?php foreach ($cartesStats as [$libelle, $nombre, $icone, $couleurs, $statut]): ?>
            <?php if ($voitDemandes): ?>
            <a href="gestion_demandes.php?statut=<?= $statut ?>"
               title="Voir les demandes « <?= eAgent($libelle) ?> »"
               class="group rounded-2xl bg-white p-4 shadow-sm ring-1 ring-encre-900/5 transition hover:-translate-y-0.5 hover:shadow-md hover:ring-marque-500/30 sm:p-5">
            <?php else: ?>
            <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-encre-900/5 sm:p-5">
            <?php endif; ?>
                <div class="flex items-start justify-between gap-2">
                    <p class="text-sm font-medium text-encre-500"><?= eAgent($libelle) ?></p>
                    <span class="grid size-9 shrink-0 place-items-center rounded-xl text-lg <?= $couleurs ?>"><?= icone($icone) ?></span>
                </div>
                <p class="mt-2 text-3xl font-extrabold tracking-tight text-encre-900"><?= (int) $nombre ?></p>
            <?php if ($voitDemandes): ?>
                <p class="mt-1 inline-flex items-center gap-1 text-xs font-semibold text-encre-400 transition group-hover:text-marque-700">
                    Voir <?= icone('fleche-droite', 'transition group-hover:translate-x-0.5') ?>
                </p>
            </a>
            <?php else: ?>
            </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </section>
    <?php endif; ?>

    <?php if ($voitChiffres): ?>
    <!-- ALERTES DE DÉLAI (échéance = réception + délai du service ; chacun selon son périmètre) -->
    <section class="carte-agent mt-8 <?= $retards['nombre'] > 0 ? 'ring-red-600/20' : '' ?>" aria-labelledby="titre-retards">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h2 id="titre-retards" class="titre-carte"><?= icone('alerte') ?> Délais</h2>
                <?php if ($retards['nombre'] === 0 && $retards['bientot'] === 0): ?>
                    <p class="mt-2 inline-flex items-center gap-1.5 text-sm font-medium text-marque-700"><?= icone('valide') ?> Aucune demande en retard, aucune échéance dans les 2 jours.</p>
                <?php else: ?>
                    <p class="mt-2 flex flex-wrap items-baseline gap-x-2">
                        <span class="text-3xl font-extrabold tracking-tight <?= $retards['nombre'] > 0 ? 'text-red-700' : 'text-encre-900' ?>"><?= $retards['nombre'] ?></span>
                        <span class="text-sm text-encre-500">en retard<?= $retards['bientot'] > 0 ? ' · ' . $retards['bientot'] . ' à échéance dans 2 jours ou moins' : '' ?></span>
                    </p>
                <?php endif; ?>
            </div>
            <?php if ($voitDemandes && ($retards['nombre'] > 0 || $retards['bientot'] > 0)): ?>
                <div class="flex flex-wrap gap-2">
                    <?php if ($retards['nombre'] > 0): ?>
                        <a href="gestion_demandes.php?delai=retard" class="inline-flex items-center gap-1.5 rounded-full bg-red-50 px-3.5 py-1.5 text-sm font-semibold text-red-700 ring-1 ring-red-600/20 transition hover:bg-red-100">
                            En retard <span class="rounded-full bg-white px-2 py-0.5 text-xs font-bold"><?= $retards['nombre'] ?></span> <?= icone('fleche-droite') ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($retards['bientot'] > 0): ?>
                        <a href="gestion_demandes.php?delai=bientot" class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-3.5 py-1.5 text-sm font-semibold text-amber-800 ring-1 ring-amber-600/20 transition hover:bg-amber-100">
                            ≤ 2 jours <span class="rounded-full bg-white px-2 py-0.5 text-xs font-bold"><?= $retards['bientot'] ?></span> <?= icone('fleche-droite') ?>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($retards['parService'] || $retards['liste']): ?>
        <div class="mt-5 grid gap-6 lg:grid-cols-2">
            <?php if ($retards['parService']):
                $maxService = max(array_map(fn ($l) => (int) $l['n'], $retards['parService'])); ?>
                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-encre-500">Retards par service</h3>
                    <ul class="mt-3 space-y-2">
                        <?php foreach ($retards['parService'] as $l): ?>
                            <li class="grid grid-cols-[minmax(0,9rem)_1fr_2rem] items-center gap-3 text-sm">
                                <span class="truncate text-encre-700"><?= eAgent($l['nom_service']) ?></span>
                                <span class="h-2 rounded-full bg-encre-100" aria-hidden="true"><span class="block h-2 rounded-full bg-red-500" style="width: <?= max(6, (int) round(100 * (int) $l['n'] / $maxService)) ?>%"></span></span>
                                <span class="text-right font-bold text-red-700"><?= (int) $l['n'] ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            <?php if ($retards['liste']): ?>
                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-encre-500">Les plus en retard</h3>
                    <ul class="mt-2 divide-y divide-encre-100">
                        <?php foreach ($retards['liste'] as $d): $p = pastilleEcheance($d); ?>
                            <li>
                                <a href="gestion_demande.php?id=<?= (int) $d['id'] ?>" class="flex items-center justify-between gap-3 py-2 text-sm transition hover:text-marque-700">
                                    <span class="min-w-0 truncate"><span class="font-mono font-bold text-encre-900">DEM-<?= (int) $d['id'] ?></span> <span class="text-encre-500">· <?= eAgent($d['nom_service']) ?></span></span>
                                    <?php if ($p): ?><span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1 ring-inset <?= $p[1] ?>"><?= eAgent($p[0]) ?></span><?php endif; ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($parService): ?>
    <!-- AVANCEMENT PAR SERVICE (nombres uniquement, aucune donnée personnelle) -->
    <section class="carte-agent mt-8" aria-labelledby="titre-par-service">
        <h2 id="titre-par-service" class="titre-carte"><?= icone('tableau') ?> Avancement par service</h2>
        <div class="mt-4 overflow-x-auto">
            <table class="w-full min-w-[520px] border-collapse text-sm">
                <thead>
                    <tr class="border-b border-encre-200 text-left text-xs font-semibold uppercase tracking-wider text-encre-500">
                        <th scope="col" class="py-2 pr-3">Service</th>
                        <th scope="col" class="px-2 py-2 text-right">À traiter</th>
                        <th scope="col" class="px-2 py-2 text-right">En cours</th>
                        <th scope="col" class="px-2 py-2 text-right">Terminées</th>
                        <th scope="col" class="py-2 pl-2 text-right">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-encre-100">
                    <?php foreach ($parService as $ligne): ?>
                        <tr>
                            <th scope="row" class="py-2.5 pr-3 text-left font-medium text-encre-800"><?= eAgent($ligne['nom_service'] ?? 'Sans service') ?></th>
                            <td class="px-2 py-2.5 text-right <?= (int) $ligne['a_traiter'] > 0 ? 'font-bold text-sky-700' : 'text-encre-400' ?>"><?= (int) $ligne['a_traiter'] ?></td>
                            <td class="px-2 py-2.5 text-right text-encre-700"><?= (int) $ligne['en_cours'] ?></td>
                            <td class="px-2 py-2.5 text-right text-marque-700"><?= (int) $ligne['terminees'] ?></td>
                            <td class="py-2.5 pl-2 text-right font-semibold text-encre-900"><?= (int) $ligne['total'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($voitDemandes): ?>
    <!-- DERNIÈRES DEMANDES -->
    <section class="mt-8 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-encre-900/5" aria-labelledby="titre-dernieres">
        <div class="flex items-center justify-between gap-3 border-b border-encre-100 px-5 py-4">
            <h2 id="titre-dernieres" class="text-base font-bold text-encre-900">Dernières demandes citoyennes</h2>
            <a href="gestion_demandes.php" class="inline-flex items-center gap-1 text-sm font-semibold text-marque-700 hover:text-marque-800">
                Tout voir <?= icone('fleche-droite') ?>
            </a>
        </div>

        <?php if (empty($demandes)): ?>
            <div class="px-5 py-12 text-center">
                <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-marque-50 text-2xl text-marque-600"><?= icone('boite-reception') ?></span>
                <p class="mt-3 font-semibold text-encre-900">Aucune demande pour le moment</p>
                <p class="mt-1 text-sm text-encre-500">Les nouvelles demandes des citoyens apparaîtront ici.</p>
            </div>
        <?php else: ?>
            <ul class="divide-y divide-encre-100">
                <?php foreach ($demandes as $d): ?>
                    <?php [$prioTexte, $prioCouleur] = PRIORITES_AGENT[$d['priorite']] ?? [ucfirst((string) $d['priorite']), 'text-encre-700']; ?>
                    <li>
                        <a href="gestion_demande.php?id=<?= (int) $d['id'] ?>"
                           class="group grid gap-2 px-5 py-4 transition hover:bg-encre-50 md:grid-cols-[76px_minmax(0,1fr)_160px_116px_16px] md:items-center md:gap-4">
                            <div class="flex items-center justify-between gap-2 md:block">
                                <span class="font-mono text-sm font-bold text-encre-900">DEM-<?= (int) $d['id'] ?></span>
                                <span class="md:hidden"><?= pastilleStatut($d['statut']) ?></span>
                            </div>
                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold text-encre-900">
                                    <?= eAgent($d['type_libelle'] ?? 'Type non renseigné') ?>
                                    <span class="font-normal text-encre-400">·</span>
                                    <span class="font-medium text-encre-600"><?= eAgent($d['nom_service'] ?? 'Service à déterminer') ?></span>
                                </p>
                                <p class="mt-0.5 line-clamp-1 text-sm text-encre-500"><?= eAgent($d['message']) ?></p>
                                <?php if ($suggestionIA = resumeCourtAnalyseIA($d['analyse_ia'] ?? null)): ?>
                                    <!-- Proposition de l'IA (non appliquée : la priorité affichée reste celle de la mairie) -->
                                    <p class="mt-1.5 inline-flex max-w-full items-center gap-1 truncate rounded-full bg-violet-50 px-2 py-0.5 text-xs font-medium text-violet-700 ring-1 ring-violet-600/20">
                                        <?= icone('assistant') ?> <span class="truncate">IA : <?= eAgent($suggestionIA) ?></span>
                                    </p>
                                <?php endif; ?>
                            </div>
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-encre-500 md:block md:space-y-0.5">
                                <p class="flex items-center gap-1.5"><?= icone('utilisateur') ?> <?= eAgent(trim(($d['prenom_citoyen'] ?? '') . ' ' . ($d['nom_citoyen'] ?? '')) ?: 'Citoyen inconnu') ?></p>
                                <p class="flex items-center gap-1.5"><?= icone('horloge') ?> <?= eAgent(dateAgent($d['created_at'])) ?></p>
                            </div>
                            <div class="hidden md:block">
                                <?= pastilleStatut($d['statut']) ?>
                                <p class="mt-1 text-xs <?= $prioCouleur ?>">Priorité <?= eAgent(mb_strtolower($prioTexte, 'UTF-8')) ?></p>
                            </div>
                            <p class="text-xs md:hidden <?= $prioCouleur ?>">Priorité <?= eAgent(mb_strtolower($prioTexte, 'UTF-8')) ?></p>
                            <span class="hidden text-encre-300 transition group-hover:translate-x-0.5 group-hover:text-marque-600 md:block"><?= icone('chevron-droite') ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <?php elseif (peut('proposer_evenement')): ?>
        <!-- Profil sans accès aux demandes (Communication) -->
        <section class="carte-agent mt-8 flex flex-col items-start gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="titre-carte"><?= icone('calendrier') ?> Agenda de la commune</h2>
                <p class="mt-1 text-sm text-encre-500">Créez et publiez les événements visibles par les citoyens.</p>
            </div>
            <a href="gestion_evenements.php" class="bouton-agent"><?= icone('fleche-droite') ?> Gérer l’agenda</a>
        </section>
    <?php endif; ?>
</main>

<?= finPageAgent() ?>

</body>
</html>

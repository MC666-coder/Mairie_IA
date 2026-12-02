<?php
/* =========================================================
   TRAVAUX : carte des chantiers et des transports touchés
   ---------------------------------------------------------
   - Liste des chantiers (lisible sans JavaScript, au clavier et au
     lecteur d'écran : la carte n'est qu'un complément).
   - Carte MapLibre (assets/js/carte_travaux.js) : fonds OpenFreeMap
     « clair », « nuit » et « 3D », lignes Naolib aux couleurs
     officielles, déviations, lignes conseillées, arrêts fermés.
   - Données : table travaux + travaux_lignes (migration 020),
     réseau Naolib importé par scripts/importer_naolib.php.
   ========================================================= */
session_set_cookie_params([
    'httponly' => true,
    'secure'   => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
    'samesite' => 'Strict'
]);
session_start();

require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Fonctions/gabarit_public.php';
require_once __DIR__ . '/../Backend/Fonctions/travaux_publics.php';

try {
    $chantiers = travauxPublics($pdo);
} catch (PDOException $e) {
    error_log('travaux : lecture impossible');
    $chantiers = [];
}

function e(?string $texte): string
{
    return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8');
}

/** « 12 déc. » */
function dateCourte(string $date): string
{
    $mois = ['', 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    $t = strtotime($date);
    return date('j', $t) . ' ' . $mois[(int) date('n', $t)];
}

/** Couleurs officielles des lignes (fichier importé), pour les pastilles de la liste. */
$couleurs = [];
$fichierLignes = __DIR__ . '/assets/data/naolib-lignes.geojson';
if (is_file($fichierLignes)) {
    foreach (json_decode(file_get_contents($fichierLignes), true)['features'] ?? [] as $f) {
        $couleurs[$f['properties']['ligne']] = [$f['properties']['couleur'], $f['properties']['couleur_texte']];
    }
}
/** Couleur sûre (#rrggbb) pour un attribut style. */
function couleurSure(string $c, string $defaut): string
{
    return preg_match('/^#[0-9a-f]{6}$/i', $c) ? $c : $defaut;
}

// Données pour la carte : dans la page, en JSON non exécutable (compatible CSP)
$donnees = json_encode(['chantiers' => $chantiers, 'couleurs' => $couleurs],
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$v = fn (string $f) => @filemtime(__DIR__ . '/' . $f);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Travaux - Mairie de <?= nomCommune() ?></title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= $v('assets/css/style.css') ?>">
    <link rel="stylesheet" href="assets/vendor/maplibre/maplibre-gl.css?v=<?= $v('assets/vendor/maplibre/maplibre-gl.css') ?>">
    <?= feuillesGabarit() ?>
    <!-- Fonds de carte OpenFreeMap (tuiles, polices, icônes) : seul serveur extérieur autorisé -->
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self';
                   img-src 'self' data: blob: https://tiles.openfreemap.org;
                   style-src 'self' 'unsafe-inline';
                   script-src 'self';
                   worker-src 'self' blob:;
                   connect-src 'self' https://tiles.openfreemap.org;
                   object-src 'none';
                   base-uri 'self';
                   frame-ancestors 'none';">
    <script type="module" src="assets/js/carte_travaux.js?v=<?= $v('assets/js/carte_travaux.js') ?>"></script>
</head>
<body>
<div class="page-wrapper">

    <?= enTetePublic('travaux') ?>

    <main id="content_portail_citoyen" class="page-detail">
        <div class="mx-auto max-w-7xl text-left">

            <div class="mb-5 overflow-hidden rounded-3xl bg-gradient-to-br from-[#003b8e] via-[#1e3a9e] to-indigo-600 p-6 text-white shadow-lg sm:p-8">
                <p class="m-0 text-sm font-medium text-blue-100">Se déplacer en ville</p>
                <h1 class="m-0 mt-1 text-2xl font-extrabold tracking-tight text-white sm:text-3xl">Travaux et transports</h1>
                <p class="m-0 mt-2 max-w-2xl text-sm text-blue-100 sm:text-base">Les chantiers en cours et à venir, les bus déviés et les lignes à prendre à la place.</p>
            </div>

            <div class="grid items-start gap-5 lg:grid-cols-[340px_minmax(0,1fr)]">

                <!-- LISTE DES CHANTIERS (toujours lisible, même sans la carte) -->
                <section class="order-2 lg:order-1" aria-labelledby="titre-liste">
                    <h2 id="titre-liste" class="m-0 mb-3 flex items-center gap-2 text-sm font-bold uppercase tracking-wider text-slate-500"><?= icone('cone') ?> <?= count($chantiers) ?> chantier<?= count($chantiers) > 1 ? 's' : '' ?></h2>
                    <?php if (!$chantiers): ?>
                        <p class="m-0 rounded-2xl bg-white px-4 py-6 text-center text-sm text-slate-500 ring-1 ring-slate-900/5">Aucun chantier en cours ni à venir.</p>
                    <?php endif; ?>
                    <ul class="m-0 grid list-none gap-3 p-0">
                        <?php foreach ($chantiers as $c): ?>
                            <li>
                                <button type="button" data-chantier="<?= (int) $c['id'] ?>"
                                        class="carte-chantier w-full cursor-pointer rounded-2xl border-0 bg-white p-4 text-left shadow-sm ring-1 ring-slate-900/5 transition hover:ring-[#003b8e]/40 aria-pressed:ring-2 aria-pressed:ring-[#003b8e]"
                                        aria-pressed="false">
                                    <span class="flex items-center justify-between gap-2">
                                        <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-bold <?= $c['statut'] === 'en_cours' ? 'bg-amber-100 text-amber-900' : 'bg-slate-100 text-slate-700' ?>">
                                            <?= icone('cone') ?> <?= e(STATUTS_TRAVAUX[$c['statut']] ?? $c['statut']) ?>
                                        </span>
                                        <span class="text-xs text-slate-500"><?= e(dateCourte($c['date_debut'])) ?> → <?= e(dateCourte($c['date_fin'])) ?></span>
                                    </span>
                                    <span class="mt-2 block text-sm font-bold text-slate-900"><?= e($c['titre']) ?></span>
                                    <span class="mt-0.5 flex items-center gap-1 text-xs text-slate-500"><?= icone('position') ?> <?= e($c['rue']) ?></span>
                                    <span class="mt-2 block text-xs leading-relaxed text-slate-600"><?= e($c['impact']) ?></span>
                                    <?php if ($c['lignes']): ?>
                                        <span class="mt-3 flex flex-wrap gap-1.5">
                                            <?php foreach ($c['lignes'] as $l):
                                                [$fond, $texte] = $couleurs[$l['ligne']] ?? ['#475569', '#ffffff']; ?>
                                                <span class="inline-flex items-center gap-1 rounded-full bg-slate-50 py-0.5 pr-2 pl-0.5 text-xs font-semibold text-slate-700 ring-1 ring-slate-900/10">
                                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-extrabold"
                                                          style="background:<?= e(couleurSure($fond, '#475569')) ?>;color:<?= e(couleurSure($texte, '#ffffff')) ?>"><?= e($l['ligne']) ?></span>
                                                    <?= e(EFFETS_LIGNE[$l['effet']] ?? $l['effet']) ?>
                                                </span>
                                            <?php endforeach; ?>
                                        </span>
                                    <?php endif; ?>
                                </button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>

                <!-- CARTE -->
                <section class="order-1 lg:order-2" aria-label="Carte des travaux">
                    <div class="relative overflow-hidden rounded-3xl bg-slate-100 shadow-sm ring-1 ring-slate-900/5">
                        <div id="carte-travaux" class="h-[58vh] min-h-[360px] w-full lg:h-[620px]" role="region"
                             aria-label="Carte interactive des chantiers. La liste des chantiers donne les mêmes informations."></div>

                        <!-- Choix du style de carte -->
                        <div class="absolute top-3 left-3 z-10 flex rounded-full bg-white/90 p-1 shadow-md ring-1 ring-slate-900/10 backdrop-blur" role="group" aria-label="Style de la carte">
                            <button type="button" data-style="clair" class="bouton-style cursor-pointer rounded-full border-0 bg-transparent px-3 py-1.5 text-xs font-bold text-slate-600 aria-pressed:bg-[#003b8e] aria-pressed:text-white" aria-pressed="true">Clair</button>
                            <button type="button" data-style="nuit" class="bouton-style cursor-pointer rounded-full border-0 bg-transparent px-3 py-1.5 text-xs font-bold text-slate-600 aria-pressed:bg-[#003b8e] aria-pressed:text-white" aria-pressed="false">Nuit</button>
                            <button type="button" data-style="relief" class="bouton-style cursor-pointer rounded-full border-0 bg-transparent px-3 py-1.5 text-xs font-bold text-slate-600 aria-pressed:bg-[#003b8e] aria-pressed:text-white" aria-pressed="false">3D</button>
                        </div>

                        <!-- Fiche du chantier choisi (remplie par carte_travaux.js) -->
                        <div id="fiche-chantier" hidden
                             class="z-10 border-t border-slate-200 bg-white p-4 lg:absolute lg:bottom-4 lg:left-4 lg:w-[360px] lg:rounded-2xl lg:border-0 lg:shadow-xl lg:ring-1 lg:ring-slate-900/10"
                             aria-live="polite"></div>
                    </div>

                    <!-- Légende -->
                    <ul class="m-0 mt-3 flex list-none flex-wrap gap-x-5 gap-y-2 p-0 text-xs text-slate-600" aria-label="Légende de la carte">
                        <li class="flex items-center gap-2"><span class="inline-block h-1 w-7 rounded" style="background:repeating-linear-gradient(90deg,#94a3b8 0 6px,transparent 6px 10px)"></span> Trajet habituel coupé</li>
                        <li class="flex items-center gap-2"><span class="inline-block h-1.5 w-7 rounded bg-[#a877b2]"></span> Déviation (couleur de la ligne)</li>
                        <li class="flex items-center gap-2"><span class="inline-block h-1.5 w-7 rounded bg-[#0bbbef] shadow-[0_0_6px_#0bbbef]"></span> Ligne conseillée</li>
                        <li class="flex items-center gap-2"><span class="grid size-4 place-items-center rounded-full border-2 border-red-700 bg-white text-[9px] font-bold text-red-700">✕</span> Arrêt non desservi</li>
                        <li class="flex items-center gap-2"><span class="inline-block size-4 rounded-md bg-[#EF9F27]"></span> Chantier</li>
                    </ul>
                    <p class="m-0 mt-2 text-[11px] text-slate-500">Lignes et arrêts : Naolib – Nantes Métropole (données ouvertes, licence ODbL). Les tracés des lignes sont simplifiés (d’arrêt en arrêt). Chantiers de démonstration fictifs.</p>
                </section>
            </div>
        </div>
    </main>
</div>

<?= piedDePage() ?>

<!-- Données des chantiers pour la carte (JSON, jamais exécuté) -->
<script type="application/json" id="donnees-travaux"><?= $donnees ?></script>
</body>
</html>

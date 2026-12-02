<?php
/* =========================================================
   TRAVAUX — créer ou modifier un chantier (portail agent)
   travaux_agent.php          → nouveau chantier
   travaux_agent.php?id=3     → modification
   La carte (assets/js/editeur_travaux.js) sert à placer le chantier,
   dessiner la déviation d'une ligne et cocher les arrêts fermés ;
   tout est aussi saisissable sans elle (coordonnées, cases à cocher).
   Enregistrement : traitement_travaux.php (POST + jeton CSRF).
   ========================================================= */
require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Middleware/permissions.php';
require_once __DIR__ . '/../Backend/Fonctions/gabarit_agent.php';

header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");

$agent_id = exiger_agent();
if (!peutGererTravaux()) {
    refuser_acces(403, 'Accès refusé : la carte des travaux est gérée par le service Voirie et travaux.');
}

require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Fonctions/travaux_agent.php';

$stmt = $pdo->prepare("
    SELECT a.nom AS nom_agent, a.prenom AS prenom_agent, a.role, a.niveau_acces, s.nom_service AS Nom_service
    FROM agents a LEFT JOIN services s ON a.service_id = s.id WHERE a.id = ?
");
$stmt->execute([$agent_id]);
$agent = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

$id = ctype_digit((string) ($_GET['id'] ?? '')) ? (int) $_GET['id'] : 0;
$chantier = $id ? chantierParId($pdo, $id) : null;
if ($id && !$chantier) {
    $_SESSION['travaux_message'] = ['type' => 'erreur', 'texte' => 'Ce chantier est introuvable.'];
    header('Location: gestion_travaux.php');
    exit;
}

/* Valeurs du formulaire : saisie renvoyée après une erreur, sinon le chantier, sinon vide */
$saisie = ['titre' => '', 'rue' => '', 'description' => '', 'impact' => '', 'date_debut' => date('Y-m-d'),
           'date_fin' => date('Y-m-d', strtotime('+7 days')), 'latitude' => '', 'longitude' => '', 'rayon_m' => '60',
           'arrets_fermes' => [], 'lignes' => []];
if ($chantier) {
    foreach (['titre', 'rue', 'description', 'impact', 'date_debut', 'date_fin', 'latitude', 'longitude', 'rayon_m'] as $champ) {
        $saisie[$champ] = (string) $chantier[$champ];
    }
    $saisie['arrets_fermes'] = arretsFermes($chantier['arrets_fermes']);
    foreach ($chantier['lignes'] as $l) {
        $saisie['lignes'][] = ['ligne' => $l['ligne'], 'effet' => $l['effet'], 'message' => (string) $l['message'],
                               'minutes' => (string) $l['minutes_en_plus'], 'trace' => (string) $l['trace_deviation']];
    }
}
if (isset($_SESSION['travaux_saisie']) && is_array($_SESSION['travaux_saisie'])) {
    $saisie = array_merge($saisie, $_SESSION['travaux_saisie']);
}
$message = $_SESSION['travaux_message'] ?? null;
unset($_SESSION['travaux_saisie'], $_SESSION['travaux_message']);

$lignesConnues = lignesNaolib();
$jeton = jeton_csrf();
$titrePage = $chantier ? 'Modifier le chantier' : 'Nouveau chantier';

/** Une ligne touchée du formulaire ($i : numéro, ou __I__ pour le modèle copié par le JavaScript). */
function blocLigne(string|int $i, array $l, array $lignesConnues): string
{
    $e = 'eAgent';
    $options = '<option value="">Choisir une ligne…</option>';
    $connue = false;
    foreach ($lignesConnues as $num => [, , $nom]) {
        $choisie = (string) $num === ($l['ligne'] ?? '');
        $connue = $connue || $choisie;
        $options .= '<option value="' . $e((string) $num) . '"' . ($choisie ? ' selected' : '') . '>' . $e($num . ' — ' . $nom) . '</option>';
    }
    if (!$connue && ($l['ligne'] ?? '') !== '') { // ligne hors du réseau importé : gardée telle quelle
        $options .= '<option value="' . $e($l['ligne']) . '" selected>' . $e($l['ligne']) . '</option>';
    }
    $effets = '';
    foreach (EFFETS_LIGNE as $cle => $libelle) {
        $effets .= '<option value="' . $cle . '"' . (($l['effet'] ?? 'deviee') === $cle ? ' selected' : '') . '>' . $e($libelle) . '</option>';
    }
    $trace = $e($l['trace'] ?? '');
    $messageL = $e($l['message'] ?? '');
    $minutes = $e($l['minutes'] ?? '');
    $croix = icone('croix');
    $stylo = icone('stylo');

    return <<<HTML
<div class="ligne-touchee grid gap-3 rounded-xl bg-encre-50 p-3 ring-1 ring-encre-900/10 sm:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_110px]" data-index="{$i}">
    <label class="min-w-0"><span class="text-xs font-semibold text-encre-700">Ligne</span>
        <select name="lignes[{$i}][ligne]" class="champ-ligne champ-agent mt-1 w-full">{$options}</select></label>
    <label class="min-w-0"><span class="text-xs font-semibold text-encre-700">Effet</span>
        <select name="lignes[{$i}][effet]" class="champ-effet champ-agent mt-1 w-full">{$effets}</select></label>
    <label class="min-w-0"><span class="text-xs font-semibold text-encre-700">Minutes en plus</span>
        <input type="number" name="lignes[{$i}][minutes]" min="0" max="240" value="{$minutes}" class="champ-agent mt-1 w-full" placeholder="4"></label>
    <label class="min-w-0 sm:col-span-3"><span class="text-xs font-semibold text-encre-700">Message aux usagers</span>
        <input type="text" name="lignes[{$i}][message]" maxlength="255" value="{$messageL}" class="champ-agent mt-1 w-full"
               placeholder="Dévié par la rue de Strasbourg jusqu’à l’arrêt Hôtel de Ville."></label>
    <input type="hidden" name="lignes[{$i}][trace]" class="champ-trace" value="{$trace}">
    <div class="flex flex-wrap items-center gap-2 sm:col-span-3">
        <button type="button" class="bouton-dessiner inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-white px-3 py-1.5 text-xs font-semibold text-marque-700 ring-1 ring-marque-600/30 hover:bg-marque-50">{$stylo} Dessiner la déviation sur la carte</button>
        <span class="etat-trace text-xs text-encre-500"></span>
        <button type="button" class="bouton-retirer ml-auto inline-flex cursor-pointer items-center gap-1 rounded-lg px-2 py-1.5 text-xs font-semibold text-red-700 hover:bg-red-50">{$croix} Retirer la ligne</button>
    </div>
</div>
HTML;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= eAgent($titrePage) ?> - Espace agent</title>
    <?= feuillesAgent() ?>
    <link rel="stylesheet" href="../Frontend/assets/vendor/maplibre/maplibre-gl.css?v=<?= @filemtime(__DIR__ . '/../Frontend/assets/vendor/maplibre/maplibre-gl.css') ?>">
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self'; img-src 'self' data: blob: https://tiles.openfreemap.org;
                   style-src 'self' 'unsafe-inline'; script-src 'self'; worker-src 'self' blob:;
                   object-src 'none'; base-uri 'self'; form-action 'self';
                   connect-src 'self' https://tiles.openfreemap.org https://generativelanguage.googleapis.com;">
    <script type="module" src="assets/js/editeur_travaux.js?v=<?= @filemtime(__DIR__ . '/assets/js/editeur_travaux.js') ?>"></script>
</head>
<body>

<?= debutPageAgent('travaux', $agent) ?>

<main class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-10 lg:py-10">

    <a href="gestion_travaux.php" class="-ml-2 inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-sm font-semibold text-encre-500 transition hover:bg-white hover:text-encre-900">
        <?= icone('fleche-gauche') ?> Travaux
    </a>
    <div class="mt-3 flex flex-wrap items-center gap-3">
        <h1 class="text-2xl font-extrabold tracking-tight text-encre-900 sm:text-3xl"><?= eAgent($titrePage) ?></h1>
        <?php if ($chantier): ?>
            <span class="rounded-full bg-encre-100 px-3 py-1 text-xs font-semibold text-encre-700"><?= eAgent(STATUTS_TRAVAUX[$chantier['statut']] ?? $chantier['statut']) ?></span>
        <?php endif; ?>
    </div>

    <?php if ($message): ?>
        <div class="mt-5 flex items-start gap-2 rounded-xl px-4 py-3 text-sm font-medium ring-1 <?= $message['type'] === 'erreur'
                ? 'bg-red-50 text-red-800 ring-red-600/20' : 'bg-marque-50 text-marque-800 ring-marque-600/20' ?>"
             role="<?= $message['type'] === 'erreur' ? 'alert' : 'status' ?>">
            <?= icone($message['type'] === 'erreur' ? 'croix' : 'valide', 'mt-0.5') ?> <?= eAgent($message['texte']) ?>
        </div>
    <?php endif; ?>

    <form id="form-travaux" action="traitement_travaux.php" method="POST" class="mt-6 grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)]">
        <input type="hidden" name="csrf_token" value="<?= eAgent($jeton) ?>">
        <input type="hidden" name="action" value="enregistrer">
        <?php if ($chantier): ?><input type="hidden" name="id" value="<?= (int) $chantier['id'] ?>"><?php endif; ?>

        <!-- ============ INFORMATIONS ============ -->
        <div class="carte-agent grid gap-5">
            <fieldset class="m-0 grid min-w-0 gap-4 border-0 p-0">
                <legend class="etiquette-agent mb-1">Le chantier</legend>
                <label><span class="text-sm font-semibold text-encre-800">Titre <span class="text-red-600">*</span></span>
                    <input type="text" name="titre" required maxlength="255" value="<?= eAgent($saisie['titre']) ?>" class="champ-agent mt-1 w-full" placeholder="Réseau de chaleur place Foch"></label>
                <label><span class="text-sm font-semibold text-encre-800">Rue ou lieu <span class="text-red-600">*</span></span>
                    <input type="text" name="rue" required maxlength="255" value="<?= eAgent($saisie['rue']) ?>" class="champ-agent mt-1 w-full" placeholder="Place du Maréchal-Foch"></label>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label><span class="text-sm font-semibold text-encre-800">Début <span class="text-red-600">*</span></span>
                        <input type="date" name="date_debut" required value="<?= eAgent($saisie['date_debut']) ?>" class="champ-agent mt-1 w-full"></label>
                    <label><span class="text-sm font-semibold text-encre-800">Fin <span class="text-red-600">*</span></span>
                        <input type="date" name="date_fin" required value="<?= eAgent($saisie['date_fin']) ?>" class="champ-agent mt-1 w-full"></label>
                </div>
                <p class="-mt-2 text-xs text-encre-500">Le statut (à venir, en cours, terminé) se calcule tout seul avec les dates.</p>
                <label><span class="text-sm font-semibold text-encre-800">Impact pour les habitants <span class="text-red-600">*</span></span>
                    <input type="text" name="impact" required maxlength="255" value="<?= eAgent($saisie['impact']) ?>" class="champ-agent mt-1 w-full" placeholder="Bus C6 dévié, une voie fermée la nuit…"></label>
                <label><span class="text-sm font-semibold text-encre-800">Description <span class="text-red-600">*</span></span>
                    <textarea name="description" required rows="3" maxlength="5000" class="champ-agent mt-1 w-full" placeholder="Nature des travaux, horaires…"><?= eAgent($saisie['description']) ?></textarea></label>
            </fieldset>

            <fieldset class="m-0 grid min-w-0 gap-3 border-0 border-t border-encre-100 p-0 pt-5">
                <legend class="etiquette-agent float-left mb-1 w-full">Position (cliquez sur la carte)</legend>
                <div class="clear-left grid gap-3 sm:grid-cols-3">
                    <label><span class="text-xs font-semibold text-encre-700">Latitude</span>
                        <input type="text" id="latitude" name="latitude" inputmode="decimal" value="<?= eAgent($saisie['latitude']) ?>" class="champ-agent mt-1 w-full" placeholder="47.2197"></label>
                    <label><span class="text-xs font-semibold text-encre-700">Longitude</span>
                        <input type="text" id="longitude" name="longitude" inputmode="decimal" value="<?= eAgent($saisie['longitude']) ?>" class="champ-agent mt-1 w-full" placeholder="-1.5505"></label>
                    <label><span class="text-xs font-semibold text-encre-700">Zone : <output id="valeur-rayon"><?= (int) $saisie['rayon_m'] ?></output> m</span>
                        <input type="range" id="rayon_m" name="rayon_m" min="20" max="500" step="10" value="<?= (int) $saisie['rayon_m'] ?>" class="mt-3 w-full accent-emerald-600"></label>
                </div>
            </fieldset>

            <fieldset class="m-0 grid min-w-0 gap-3 border-0 border-t border-encre-100 p-0 pt-5">
                <legend class="etiquette-agent float-left mb-1 w-full">Arrêts non desservis</legend>
                <div id="arrets-proches" class="clear-left flex flex-wrap gap-2" data-coches="<?= eAgent(json_encode($saisie['arrets_fermes'], JSON_UNESCAPED_UNICODE)) ?>">
                    <?php foreach ($saisie['arrets_fermes'] as $nom): ?>
                        <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-full bg-red-50 px-3 py-1 text-xs font-semibold text-red-800 ring-1 ring-red-600/20">
                            <input type="checkbox" name="arrets_fermes[]" value="<?= eAgent($nom) ?>" checked class="accent-red-600"> <?= eAgent($nom) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
                <p class="text-xs text-encre-500">Les arrêts à moins de 400 m du chantier s’affichent ici quand il est placé. Cochez ceux qui ne sont plus desservis.</p>
            </fieldset>
        </div>

        <!-- ============ CARTE (éditeur) ============ -->
        <div class="flex flex-col gap-3 xl:sticky xl:top-6">
            <div class="relative overflow-hidden rounded-2xl bg-encre-100 shadow-sm ring-1 ring-encre-900/5">
                <div id="carte-editeur" class="h-[460px] w-full" role="region" aria-label="Carte : cliquez pour placer le chantier ou dessiner une déviation"></div>
                <div id="bandeau-mode" class="absolute inset-x-3 top-3 z-10 flex flex-wrap items-center gap-2 rounded-xl bg-white/95 px-3 py-2 text-xs font-semibold text-encre-800 shadow-md ring-1 ring-encre-900/10" aria-live="polite">
                    <span id="texte-mode">Cliquez sur la carte pour placer le chantier.</span>
                    <span id="outils-deviation" class="ml-auto hidden flex-wrap gap-1.5">
                        <button type="button" id="annuler-point" class="cursor-pointer rounded-lg bg-encre-100 px-2.5 py-1 hover:bg-encre-200">Annuler le dernier point</button>
                        <button type="button" id="effacer-trace" class="cursor-pointer rounded-lg bg-encre-100 px-2.5 py-1 text-red-700 hover:bg-red-50">Effacer</button>
                        <button type="button" id="terminer-trace" class="cursor-pointer rounded-lg bg-marque-600 px-2.5 py-1 text-white hover:bg-marque-700">Terminer</button>
                    </span>
                </div>
            </div>
            <p class="text-xs text-encre-500">Fond : OpenFreeMap / OpenStreetMap. Lignes : Naolib – Nantes Métropole (ODbL).</p>
        </div>

        <!-- ============ LIGNES TOUCHÉES ============ -->
        <section class="carte-agent xl:col-span-2" aria-labelledby="titre-lignes">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="titre-lignes" class="titre-carte"><?= icone('bus') ?> Lignes de transport touchées</h2>
                <button type="button" id="ajouter-ligne" class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-white px-3 py-1.5 text-sm font-semibold text-encre-700 ring-1 ring-encre-900/15 hover:bg-encre-50"><?= icone('plus') ?> Ajouter une ligne</button>
            </div>
            <p class="mt-1 text-sm text-encre-500">Une ligne <strong>déviée</strong> peut recevoir son tracé de déviation ; une ligne <strong>conseillée</strong> est proposée à la place.</p>
            <div id="lignes" class="mt-4 grid gap-3" data-prochain="<?= count($saisie['lignes']) ?>">
                <?php foreach ($saisie['lignes'] as $i => $l): ?>
                    <?= blocLigne($i, $l, $lignesConnues) ?>
                <?php endforeach; ?>
            </div>
            <template id="modele-ligne"><?= blocLigne('__I__', ['effet' => 'deviee'], $lignesConnues) ?></template>
        </section>

        <div class="flex flex-wrap justify-end gap-2 xl:col-span-2">
            <a href="gestion_travaux.php" class="inline-flex items-center rounded-xl px-4 py-2.5 text-sm font-semibold text-encre-600 hover:bg-encre-100">Annuler</a>
            <button type="submit" class="bouton-agent"><?= icone('valide') ?> Enregistrer le chantier</button>
        </div>
    </form>

    <?php if ($chantier): ?>
        <!-- Suppression (confirmation obligatoire) -->
        <form action="traitement_travaux.php" method="POST" class="carte-agent mt-6 flex flex-wrap items-center gap-3 ring-red-600/20">
            <input type="hidden" name="csrf_token" value="<?= eAgent($jeton) ?>">
            <input type="hidden" name="action" value="supprimer">
            <input type="hidden" name="id" value="<?= (int) $chantier['id'] ?>">
            <label class="flex items-center gap-2 text-sm text-encre-700">
                <input type="checkbox" name="confirmation" value="1" required class="size-4 accent-red-600"> Supprimer définitivement ce chantier
            </label>
            <button type="submit" class="ml-auto cursor-pointer rounded-xl bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700"><?= icone('croix') ?> Supprimer</button>
        </form>
    <?php endif; ?>
</main>

<?= finPageAgent() ?>
</body>
</html>

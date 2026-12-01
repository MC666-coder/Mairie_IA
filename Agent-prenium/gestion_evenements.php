<?php
/* =========================================================
   AGENDA MUNICIPAL — liste des événements (portail agent)
   Onglets par statut, recherche, publication rapide (selon le profil : permissions.php).
   ========================================================= */
require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Middleware/permissions.php';
require_once __DIR__ . '/../Backend/Fonctions/gabarit_agent.php';
require_once __DIR__ . '/../Backend/Fonctions/evenements_agent.php';

header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");

$agent_id = exiger_agent();
exiger_permission('proposer_evenement'); // agenda : pas pour le profil Accueil

require_once __DIR__ . '/../Backend/Config/db.php';

$stmt = $pdo->prepare("
    SELECT a.nom AS nom_agent, a.prenom AS prenom_agent, a.role, a.niveau_acces, s.nom_service AS Nom_service
    FROM agents a LEFT JOIN services s ON a.service_id = s.id
    WHERE a.id = ?
");
$stmt->execute([$agent_id]);
$agent = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$agent) {
    session_destroy();
    header("Location: connexion_agent.php");
    exit;
}

$responsable = peutPublierEvenements();

/* ---------------------------------------------------------
   Filtres (valeurs inconnues ignorées : liste blanche)
--------------------------------------------------------- */
$q             = trim((string) ($_GET['q'] ?? ''));
$filtre_statut = (string) ($_GET['statut'] ?? '');
$periode       = (string) ($_GET['periode'] ?? 'a_venir');
if (!isset(STATUTS_EVENEMENT[$filtre_statut])) { $filtre_statut = ''; }
if (!in_array($periode, ['a_venir', 'passes', 'tous'], true)) { $periode = 'a_venir'; }
if (mb_strlen($q, 'UTF-8') > 100) { $q = mb_substr($q, 0, 100, 'UTF-8'); }

$where  = [];
$params = [];
if ($q !== '') {
    $where[] = "(e.titre LIKE ? OR e.lieu LIKE ? OR s.nom_service LIKE ?)";
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
if ($periode === 'a_venir') {
    $where[] = "e.date_fin >= NOW()";
} elseif ($periode === 'passes') {
    $where[] = "e.date_fin < NOW()";
}
$jointures = "FROM evenements e LEFT JOIN services s ON s.id = e.service_id";

// Nombre par statut (onglets), avec les autres filtres
$compteurs = array_fill_keys(array_keys(STATUTS_EVENEMENT), 0);
$tous = 0;
$stmt = $pdo->prepare("SELECT e.statut, COUNT(*) AS n $jointures"
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " GROUP BY e.statut");
$stmt->execute($params);
foreach ($stmt as $ligne) {
    if (isset($compteurs[$ligne['statut']])) {
        $compteurs[$ligne['statut']] = (int) $ligne['n'];
    }
    $tous += (int) $ligne['n'];
}

if ($filtre_statut !== '') {
    $where[]  = "e.statut = ?";
    $params[] = $filtre_statut;
}
// À venir : le plus proche d'abord ; passés : le plus récent d'abord
$ordre = $periode === 'a_venir' ? 'e.date_debut ASC' : 'e.date_debut DESC';
$stmt = $pdo->prepare("
    SELECT e.id, e.titre, e.date_debut, e.date_fin, e.lieu, e.statut, e.visible_citoyens,
           e.agent_createur_id, e.agent_responsable_id, e.service_id, s.nom_service
    $jointures
    " . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . "
    ORDER BY $ordre, e.id DESC
    LIMIT 200
");
$stmt->execute($params);
$evenements = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* Message après une action (une seule fois) */
$message = $_SESSION['evenement_message'] ?? null;
unset($_SESSION['evenement_message']);

function urlEvenements(array $changements): string
{
    global $q, $filtre_statut, $periode;
    $tout = array_merge(['q' => $q, 'statut' => $filtre_statut, 'periode' => $periode], $changements);
    if ($tout['periode'] === 'a_venir') { unset($tout['periode']); } // valeur par défaut
    $tout = array_filter($tout, fn ($v) => $v !== '' && $v !== null);
    return 'gestion_evenements.php' . ($tout ? '?' . http_build_query($tout) : '');
}

/** « Sam. 5 déc. 2026 · 10h00 – 19h00 » ou sur deux jours. */
function periodeEvenement(string $debut, string $fin): string
{
    $d = strtotime($debut);
    $f = strtotime($fin);
    $jour = fn ($t) => date('d/m/Y', $t);
    return date('Y-m-d', $d) === date('Y-m-d', $f)
        ? $jour($d) . ' · ' . date('H\hi', $d) . ' – ' . date('H\hi', $f)
        : 'Du ' . $jour($d) . ' ' . date('H\hi', $d) . ' au ' . $jour($f) . ' ' . date('H\hi', $f);
}

$jeton = jeton_csrf();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agenda municipal - Espace agent</title>
    <?= feuillesAgent() ?>
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline';
                   script-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self';
                   connect-src 'self' https://generativelanguage.googleapis.com;">
</head>
<body>

<?= debutPageAgent('evenements', $agent) ?>

<main class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-10 lg:py-10">

    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight text-encre-900 sm:text-3xl">Agenda municipal</h1>
            <p class="mt-1 text-sm text-encre-500">
                <?= $responsable
                    ? 'Créez les événements de la commune et publiez-les dans l’agenda des citoyens.'
                    : 'Proposez des événements : votre responsable de service les valide avant leur publication.' ?>
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="../Frontend/agenda.php" target="_blank" rel="noopener"
               class="inline-flex items-center gap-1.5 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-encre-700 ring-1 ring-encre-900/10 transition hover:bg-encre-50">
                <?= icone('calendrier') ?> Voir l’agenda public
            </a>
            <a href="evenement_agent.php" class="bouton-agent"><?= icone('plus') ?> Nouvel événement</a>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="mt-5 flex items-start gap-2 rounded-xl px-4 py-3 text-sm font-medium ring-1 <?= $message['type'] === 'erreur'
                ? 'bg-red-50 text-red-800 ring-red-600/20' : 'bg-marque-50 text-marque-800 ring-marque-600/20' ?>"
             role="<?= $message['type'] === 'erreur' ? 'alert' : 'status' ?>">
            <?= icone($message['type'] === 'erreur' ? 'croix' : 'valide', 'mt-0.5') ?> <?= eAgent($message['texte']) ?>
        </div>
    <?php endif; ?>

    <!-- ONGLETS DE STATUT -->
    <nav class="-mx-4 mt-6 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0" aria-label="Filtrer par statut">
        <?php
        $onglets = ['' => ['Tous', $tous]];
        foreach (STATUTS_EVENEMENT as $cle => [$libelle]) {
            $onglets[$cle] = [$libelle, $compteurs[$cle]];
        }
        foreach ($onglets as $cle => [$libelle, $nombre]):
            $actif = $filtre_statut === (string) $cle; ?>
            <a href="<?= eAgent(urlEvenements(['statut' => $cle])) ?>" <?= $actif ? 'aria-current="page"' : '' ?>
               class="inline-flex shrink-0 items-center gap-2 rounded-full px-4 py-2 text-sm font-semibold whitespace-nowrap transition <?= $actif
                   ? 'bg-marque-600 text-white shadow-sm shadow-marque-900/20'
                   : 'bg-white text-encre-600 ring-1 ring-encre-900/5 hover:bg-encre-50 hover:text-encre-900' ?>">
                <?= eAgent($libelle) ?>
                <span class="rounded-full px-2 py-0.5 text-xs font-bold <?= $actif ? 'bg-white/20' : 'bg-encre-100 text-encre-500' ?>"><?= (int) $nombre ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <!-- RECHERCHE ET PÉRIODE -->
    <form method="GET" action="gestion_evenements.php" data-filtres-auto
          class="mt-4 flex flex-col gap-2 rounded-2xl bg-white p-3 shadow-sm ring-1 ring-encre-900/5 sm:flex-row sm:items-center">
        <?php if ($filtre_statut !== ''): ?>
            <input type="hidden" name="statut" value="<?= eAgent($filtre_statut) ?>">
        <?php endif; ?>
        <div class="relative min-w-0 flex-1">
            <label for="q" class="sr-only">Rechercher un événement</label>
            <span class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-encre-400"><?= icone('loupe') ?></span>
            <input type="search" id="q" name="q" value="<?= eAgent($q) ?>" maxlength="100"
                   placeholder="Titre, lieu ou service…"
                   class="w-full rounded-xl border border-encre-200 bg-encre-50 py-2.5 pr-3 pl-9 text-sm outline-none transition focus:border-marque-500 focus:bg-white focus:ring-4 focus:ring-marque-500/15">
        </div>
        <label class="relative">
            <span class="sr-only">Période</span>
            <select name="periode" class="w-full cursor-pointer appearance-none rounded-xl border border-encre-200 bg-white py-2.5 pr-9 pl-3 text-sm font-medium text-encre-700 outline-none focus:ring-4 focus:ring-marque-500/15">
                <option value="a_venir" <?= $periode === 'a_venir' ? 'selected' : '' ?>>À venir et en cours</option>
                <option value="passes"  <?= $periode === 'passes' ? 'selected' : '' ?>>Passés</option>
                <option value="tous"    <?= $periode === 'tous' ? 'selected' : '' ?>>Toutes les dates</option>
            </select>
            <span class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-encre-400"><?= icone('chevron-bas') ?></span>
        </label>
        <button type="submit" class="cursor-pointer rounded-xl bg-encre-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-encre-800">Rechercher</button>
    </form>

    <p class="mt-5 text-sm text-encre-500" role="status">
        <strong class="text-encre-900"><?= count($evenements) ?></strong> événement<?= count($evenements) > 1 ? 's' : '' ?>
    </p>

    <!-- LISTE -->
    <section class="mt-3 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-encre-900/5" aria-label="Liste des événements">
        <?php if (!$evenements): ?>
            <div class="px-5 py-14 text-center">
                <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-encre-100 text-2xl text-encre-400"><?= icone('calendrier') ?></span>
                <p class="mt-3 font-semibold text-encre-900">Aucun événement ici</p>
                <p class="mt-1 text-sm text-encre-500">Changez de période ou créez un nouvel événement.</p>
            </div>
        <?php else: ?>
            <ul class="divide-y divide-encre-100">
                <?php foreach ($evenements as $e):
                    $modifiable = peutModifierEvenement($e, $agent_id);
                    $public = estPublicEvenement($e); ?>
                    <li class="flex flex-col gap-3 px-5 py-4 lg:flex-row lg:items-center lg:gap-6">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <?= pastilleEvenement($e) ?>
                                <?php if ($public): ?>
                                    <span class="inline-flex items-center gap-1 text-xs font-medium text-marque-700"><?= icone('oeil') ?> Visible dans l’agenda</span>
                                <?php endif; ?>
                            </div>
                            <p class="mt-1.5 truncate text-sm font-bold text-encre-900"><?= eAgent($e['titre']) ?></p>
                            <p class="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-encre-500">
                                <span class="inline-flex items-center gap-1"><?= icone('horloge') ?> <?= eAgent(periodeEvenement($e['date_debut'], $e['date_fin'])) ?></span>
                                <?php if (!empty($e['lieu'])): ?>
                                    <span class="inline-flex items-center gap-1"><?= icone('position') ?> <?= eAgent($e['lieu']) ?></span>
                                <?php endif; ?>
                                <span class="inline-flex items-center gap-1"><?= icone('mallette') ?> <?= eAgent($e['nom_service'] ?? 'Service non attribué') ?></span>
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <?php if ($public): ?>
                                <a href="../Frontend/evenement.php?id=<?= (int) $e['id'] ?>" target="_blank" rel="noopener"
                                   class="inline-flex items-center gap-1 rounded-lg px-3 py-1.5 text-xs font-semibold text-encre-600 transition hover:bg-encre-100 hover:text-encre-900">
                                    <?= icone('lien') ?> Page publique
                                </a>
                            <?php endif; ?>

                            <a href="evenement_agent.php?id=<?= (int) $e['id'] ?>"
                               class="inline-flex items-center gap-1 rounded-lg bg-encre-50 px-3 py-1.5 text-xs font-semibold text-encre-700 ring-1 ring-encre-900/10 transition hover:bg-encre-100">
                                <?= icone($modifiable ? 'stylo' : 'oeil') ?> <?= $modifiable ? 'Modifier' : 'Consulter' ?>
                            </a>

                            <?php if (peutPublierEvenement($e)): ?>
                                <form method="POST" action="traitement_evenement.php" class="m-0">
                                    <input type="hidden" name="csrf_token" value="<?= eAgent($jeton) ?>">
                                    <input type="hidden" name="id" value="<?= (int) $e['id'] ?>">
                                    <?php if ($public): ?>
                                        <button type="submit" name="action" value="depublier"
                                                class="inline-flex cursor-pointer items-center gap-1 rounded-lg bg-white px-3 py-1.5 text-xs font-semibold text-red-700 ring-1 ring-red-600/30 transition hover:bg-red-50">
                                            <?= icone('oeil-barre') ?> Dépublier
                                        </button>
                                    <?php else: ?>
                                        <button type="submit" name="action" value="publier"
                                                class="inline-flex cursor-pointer items-center gap-1 rounded-lg bg-marque-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-marque-700">
                                            <?= icone('megaphone') ?> Publier
                                        </button>
                                    <?php endif; ?>
                                </form>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</main>

<?= finPageAgent() ?>
</body>
</html>

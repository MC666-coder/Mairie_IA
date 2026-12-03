<?php
/* =========================================================
   ACTUALITÉS — liste (portail agent)
   Administrateur, direction, communication (publier_actualites).
   Création / modification : actualite_agent.php ; actions : traitement_actualite.php
   ========================================================= */
require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Middleware/permissions.php';
require_once __DIR__ . '/../Backend/Fonctions/gabarit_agent.php';

header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");

$agent_id = exiger_agent();
exiger_permission('publier_actualites');

require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Fonctions/actualites_agent.php';

$stmt = $pdo->prepare("
    SELECT a.nom AS nom_agent, a.prenom AS prenom_agent, a.role, a.niveau_acces, s.nom_service AS Nom_service
    FROM agents a LEFT JOIN services s ON a.service_id = s.id WHERE a.id = ?
");
$stmt->execute([$agent_id]);
$agent = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

$filtre = (string) ($_GET['etat'] ?? 'publiee');
if (!isset(ETATS_ACTUALITE[$filtre])) {
    $filtre = 'publiee';
}
// Même règle que etatActualite(), en SQL
$conditions = [
    'publiee'    => "n.statut = 'publie' AND n.date_publication <= NOW()",
    'programmee' => "n.statut = 'publie' AND n.date_publication > NOW()",
    'brouillon'  => "n.statut <> 'publie'",
];
$compteurs = [];
foreach ($conditions as $cle => $condition) {
    $compteurs[$cle] = (int) $pdo->query("SELECT COUNT(*) FROM news n WHERE $condition")->fetchColumn();
}
$actualites = $pdo->query("
    SELECT n.id, n.titre, n.resume, n.image, n.a_la_une, n.statut, n.date_publication, n.modifie_le,
           a.prenom, a.nom
    FROM news n LEFT JOIN agents a ON a.id = COALESCE(n.modifie_par, n.agents_id)
    WHERE " . $conditions[$filtre] . "
    ORDER BY " . ($filtre === 'publiee' ? 'n.a_la_une DESC, n.date_publication DESC' : ($filtre === 'programmee' ? 'n.date_publication ASC' : 'COALESCE(n.modifie_le, n.created_at) DESC')) . "
    LIMIT 200
")->fetchAll(PDO::FETCH_ASSOC);

$message = $_SESSION['actualite_message'] ?? null;
unset($_SESSION['actualite_message']);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Actualités - Espace agent</title>
    <?= feuillesAgent() ?>
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline';
                   script-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self';
                   connect-src 'self' https://generativelanguage.googleapis.com;">
</head>
<body>

<?= debutPageAgent('actualites', $agent) ?>

<main class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-10 lg:py-10">

    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight text-encre-900 sm:text-3xl">Actualités</h1>
            <p class="mt-1 text-sm text-encre-500">Les annonces de la mairie, affichées sur la page Actualités et dans le bandeau de l’accueil.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="../Frontend/Actualités.php" target="_blank" rel="noopener"
               class="inline-flex items-center gap-1.5 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-encre-700 ring-1 ring-encre-900/10 transition hover:bg-encre-50">
                <?= icone('lien') ?> Voir la page publique
            </a>
            <a href="actualite_agent.php" class="bouton-agent"><?= icone('plus') ?> Nouvelle actualité</a>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="mt-5 flex items-start gap-2 rounded-xl px-4 py-3 text-sm font-medium ring-1 <?= $message['type'] === 'erreur'
                ? 'bg-red-50 text-red-800 ring-red-600/20' : 'bg-marque-50 text-marque-800 ring-marque-600/20' ?>"
             role="<?= $message['type'] === 'erreur' ? 'alert' : 'status' ?>">
            <?= icone($message['type'] === 'erreur' ? 'croix' : 'valide', 'mt-0.5') ?> <?= eAgent($message['texte']) ?>
        </div>
    <?php endif; ?>

    <nav class="-mx-4 mt-6 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0" aria-label="Filtrer par état">
        <?php foreach (ETATS_ACTUALITE as $cle => [$libelle]): $actif = $cle === $filtre; ?>
            <a href="gestion_actualites.php?etat=<?= $cle ?>" <?= $actif ? 'aria-current="page"' : '' ?>
               class="inline-flex shrink-0 items-center gap-2 rounded-full px-4 py-2 text-sm font-semibold whitespace-nowrap transition <?= $actif
                   ? 'bg-marque-600 text-white shadow-sm shadow-marque-900/20'
                   : 'bg-white text-encre-600 ring-1 ring-encre-900/5 hover:bg-encre-50 hover:text-encre-900' ?>">
                <?= eAgent($libelle . 's') ?>
                <span class="rounded-full px-2 py-0.5 text-xs font-bold <?= $actif ? 'bg-white/20' : 'bg-encre-100 text-encre-500' ?>"><?= $compteurs[$cle] ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <section class="mt-4 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-encre-900/5" aria-label="Liste des actualités">
        <?php if (!$actualites): ?>
            <div class="px-5 py-14 text-center">
                <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-encre-100 text-2xl text-encre-400"><?= icone('megaphone') ?></span>
                <p class="mt-3 font-semibold text-encre-900">Aucune actualité ici</p>
                <p class="mt-1 text-sm text-encre-500">Changez d’onglet ou écrivez une nouvelle actualité.</p>
            </div>
        <?php else: ?>
            <ul class="divide-y divide-encre-100">
                <?php foreach ($actualites as $a): $image = imageActualite($a['image']); ?>
                    <li class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:gap-5">
                        <?php if ($image): ?>
                            <img src="<?= eAgent($image) ?>" alt="" class="h-16 w-24 shrink-0 rounded-lg object-cover ring-1 ring-encre-900/10">
                        <?php else: ?>
                            <span class="grid h-16 w-24 shrink-0 place-items-center rounded-lg bg-encre-50 text-xl text-encre-300 ring-1 ring-encre-900/5"><?= icone('megaphone') ?></span>
                        <?php endif; ?>
                        <div class="min-w-0 flex-1">
                            <p class="flex flex-wrap items-center gap-2">
                                <span class="truncate text-sm font-bold text-encre-900"><?= eAgent($a['titre']) ?></span>
                                <?php if ($a['a_la_une'] && etatActualite($a) === 'publiee'): ?>
                                    <span class="rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-bold text-amber-800 ring-1 ring-amber-600/20">À la une</span>
                                <?php endif; ?>
                            </p>
                            <p class="mt-0.5 line-clamp-1 text-xs text-encre-500"><?= eAgent($a['resume']) ?></p>
                            <p class="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-encre-500">
                                <span class="inline-flex items-center gap-1"><?= icone('horloge') ?>
                                    <?= eAgent(match (etatActualite($a)) {
                                        'publiee'    => 'Publiée le ' . dateActualite($a['date_publication']),
                                        'programmee' => 'Programmée le ' . dateActualite($a['date_publication']) . ' à ' . date('H\hi', strtotime($a['date_publication'])),
                                        default      => 'Brouillon',
                                    }) ?></span>
                                <?php if ($a['prenom'] || $a['nom']): ?>
                                    <span class="inline-flex items-center gap-1"><?= icone('stylo') ?> <?= eAgent(trim($a['prenom'] . ' ' . $a['nom'])) ?></span>
                                <?php endif; ?>
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <?php if (etatActualite($a) === 'publiee'): ?>
                                <a href="../Frontend/actualite_details.php?id=<?= (int) $a['id'] ?>" target="_blank" rel="noopener"
                                   class="inline-flex items-center gap-1 rounded-lg px-3 py-1.5 text-xs font-semibold text-encre-600 hover:bg-encre-100 hover:text-encre-900"><?= icone('lien') ?> Sur le site</a>
                            <?php endif; ?>
                            <a href="actualite_agent.php?id=<?= (int) $a['id'] ?>"
                               class="inline-flex items-center gap-1 rounded-lg bg-encre-50 px-3 py-1.5 text-xs font-semibold text-encre-700 ring-1 ring-encre-900/10 hover:bg-encre-100"><?= icone('stylo') ?> Modifier</a>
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

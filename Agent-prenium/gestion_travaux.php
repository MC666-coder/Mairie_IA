<?php
/* =========================================================
   TRAVAUX — liste des chantiers (portail agent)
   Administrateur, direction, service « Voirie et travaux ».
   Création / modification : travaux_agent.php ; actions : traitement_travaux.php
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

actualiserStatutsTravaux($pdo); // statut toujours conforme aux dates

$filtre = (string) ($_GET['statut'] ?? 'en_cours');
if (!isset(STATUTS_TRAVAUX[$filtre])) {
    $filtre = 'en_cours';
}
$compteurs = array_fill_keys(array_keys(STATUTS_TRAVAUX), 0);
foreach ($pdo->query("SELECT statut, COUNT(*) AS n FROM travaux GROUP BY statut") as $l) {
    $compteurs[$l['statut']] = (int) $l['n'];
}
$stmt = $pdo->prepare("
    SELECT t.id, t.titre, t.rue, t.date_debut, t.date_fin, t.impact, t.statut,
           (SELECT GROUP_CONCAT(CONCAT(l.ligne, ':', l.effet) ORDER BY l.id SEPARATOR ',')
            FROM travaux_lignes l WHERE l.travaux_id = t.id) AS lignes
    FROM travaux t WHERE t.statut = ?
    ORDER BY " . ($filtre === 'termine' ? 't.date_fin DESC' : 't.date_debut ASC') . "
    LIMIT 200
");
$stmt->execute([$filtre]);
$chantiers = $stmt->fetchAll(PDO::FETCH_ASSOC);

$message = $_SESSION['travaux_message'] ?? null;
unset($_SESSION['travaux_message']);
$couleurs = lignesNaolib();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Travaux - Espace agent</title>
    <?= feuillesAgent() ?>
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline';
                   script-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self';
                   connect-src 'self' https://generativelanguage.googleapis.com;">
</head>
<body>

<?= debutPageAgent('travaux', $agent) ?>

<main class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-10 lg:py-10">

    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight text-encre-900 sm:text-3xl">Travaux</h1>
            <p class="mt-1 text-sm text-encre-500">Les chantiers affichés sur la carte publique, avec les bus déviés et les lignes conseillées.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="../Frontend/travaux.php" target="_blank" rel="noopener"
               class="inline-flex items-center gap-1.5 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-encre-700 ring-1 ring-encre-900/10 transition hover:bg-encre-50">
                <?= icone('position') ?> Voir la carte publique
            </a>
            <a href="travaux_agent.php" class="bouton-agent"><?= icone('plus') ?> Nouveau chantier</a>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="mt-5 flex items-start gap-2 rounded-xl px-4 py-3 text-sm font-medium ring-1 <?= $message['type'] === 'erreur'
                ? 'bg-red-50 text-red-800 ring-red-600/20' : 'bg-marque-50 text-marque-800 ring-marque-600/20' ?>"
             role="<?= $message['type'] === 'erreur' ? 'alert' : 'status' ?>">
            <?= icone($message['type'] === 'erreur' ? 'croix' : 'valide', 'mt-0.5') ?> <?= eAgent($message['texte']) ?>
        </div>
    <?php endif; ?>

    <nav class="-mx-4 mt-6 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0" aria-label="Filtrer par statut">
        <?php foreach (STATUTS_TRAVAUX as $cle => $libelle): $actif = $cle === $filtre; ?>
            <a href="gestion_travaux.php?statut=<?= $cle ?>" <?= $actif ? 'aria-current="page"' : '' ?>
               class="inline-flex shrink-0 items-center gap-2 rounded-full px-4 py-2 text-sm font-semibold whitespace-nowrap transition <?= $actif
                   ? 'bg-marque-600 text-white shadow-sm shadow-marque-900/20'
                   : 'bg-white text-encre-600 ring-1 ring-encre-900/5 hover:bg-encre-50 hover:text-encre-900' ?>">
                <?= eAgent($libelle) ?>
                <span class="rounded-full px-2 py-0.5 text-xs font-bold <?= $actif ? 'bg-white/20' : 'bg-encre-100 text-encre-500' ?>"><?= $compteurs[$cle] ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <section class="mt-4 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-encre-900/5" aria-label="Liste des chantiers">
        <?php if (!$chantiers): ?>
            <div class="px-5 py-14 text-center">
                <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-encre-100 text-2xl text-encre-400"><?= icone('cone') ?></span>
                <p class="mt-3 font-semibold text-encre-900">Aucun chantier ici</p>
                <p class="mt-1 text-sm text-encre-500">Changez d’onglet ou créez un nouveau chantier.</p>
            </div>
        <?php else: ?>
            <ul class="divide-y divide-encre-100">
                <?php foreach ($chantiers as $c): ?>
                    <li class="flex flex-col gap-3 px-5 py-4 lg:flex-row lg:items-center lg:gap-6">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-bold text-encre-900"><?= eAgent($c['titre']) ?></p>
                            <p class="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-encre-500">
                                <span class="inline-flex items-center gap-1"><?= icone('position') ?> <?= eAgent($c['rue']) ?></span>
                                <span class="inline-flex items-center gap-1"><?= icone('horloge') ?> du <?= eAgent(date('d/m/Y', strtotime($c['date_debut']))) ?> au <?= eAgent(date('d/m/Y', strtotime($c['date_fin']))) ?></span>
                            </p>
                            <?php if ($c['lignes']): ?>
                                <p class="mt-2 flex flex-wrap gap-1.5">
                                    <?php foreach (explode(',', $c['lignes']) as $paire):
                                        [$num, $effet] = array_pad(explode(':', $paire, 2), 2, '');
                                        [$fond, $texte] = $couleurs[$num] ?? ['#475569', '#ffffff']; ?>
                                        <span class="inline-flex items-center gap-1 rounded-full bg-encre-50 py-0.5 pr-2 pl-0.5 text-xs font-semibold text-encre-700 ring-1 ring-encre-900/10">
                                            <span class="rounded-full px-2 py-0.5 text-[11px] font-extrabold"
                                                  style="background:<?= preg_match('/^#[0-9a-f]{6}$/i', $fond) ? $fond : '#475569' ?>;color:<?= preg_match('/^#[0-9a-f]{6}$/i', $texte) ? $texte : '#ffffff' ?>"><?= eAgent($num) ?></span>
                                            <?= eAgent(EFFETS_LIGNE[$effet] ?? $effet) ?>
                                        </span>
                                    <?php endforeach; ?>
                                </p>
                            <?php endif; ?>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <?php if ($c['statut'] !== 'termine'): ?>
                                <a href="../Frontend/travaux.php?chantier=<?= (int) $c['id'] ?>" target="_blank" rel="noopener"
                                   class="inline-flex items-center gap-1 rounded-lg px-3 py-1.5 text-xs font-semibold text-encre-600 hover:bg-encre-100 hover:text-encre-900"><?= icone('lien') ?> Carte publique</a>
                            <?php endif; ?>
                            <a href="travaux_agent.php?id=<?= (int) $c['id'] ?>"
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

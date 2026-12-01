<?php
/* =========================================================
   AGENTS ET DROITS (portail agent, administrateur uniquement)
   ---------------------------------------------------------
   Liste des agents (fonction, profil, service, état du compte),
   modification d'un agent (agent_droits.php) et tableau
   « qui a le droit de faire quoi » tiré de permissions.php.
   ========================================================= */
require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Middleware/permissions.php';
require_once __DIR__ . '/../Backend/Fonctions/gabarit_agent.php';

header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");

$agent_id = exiger_agent();
exiger_permission('gerer_agents');

require_once __DIR__ . '/../Backend/Config/db.php';

$stmt = $pdo->prepare("
    SELECT a.nom AS nom_agent, a.prenom AS prenom_agent, a.role, a.niveau_acces, s.nom_service AS Nom_service
    FROM agents a LEFT JOIN services s ON a.service_id = s.id
    WHERE a.id = ?
");
$stmt->execute([$agent_id]);
$agent = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

/* Filtre par profil (liste blanche) */
$filtre = (string) ($_GET['profil'] ?? '');
if (!isset(PROFILS_AGENT[$filtre])) {
    $filtre = '';
}

$agents = $pdo->query("
    SELECT a.id, a.prenom, a.nom, a.email, a.role, a.niveau_acces, a.statut, a.doit_definir_mot_de_passe,
           a.identifiant_agent, s.nom_service
    FROM agents a LEFT JOIN services s ON s.id = a.service_id
    ORDER BY FIELD(a.niveau_acces, 'administrateur', 'direction', 'elu', 'responsable', 'agent', 'accueil', 'communication'),
             a.nom, a.prenom
")->fetchAll(PDO::FETCH_ASSOC);

$compteurs = array_fill_keys(array_keys(PROFILS_AGENT), 0);
foreach ($agents as $a) {
    if (isset($compteurs[$a['niveau_acces']])) {
        $compteurs[$a['niveau_acces']]++;
    }
}
$visibles = $filtre === '' ? $agents : array_filter($agents, fn ($a) => $a['niveau_acces'] === $filtre);

$message = $_SESSION['agents_message'] ?? null;
unset($_SESSION['agents_message']);

/** Pastille de l'état du compte. */
function etatCompte(array $a): string
{
    if ((int) $a['doit_definir_mot_de_passe'] === 1) {
        return '<span class="inline-flex rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-800 ring-1 ring-amber-600/20">En attente d’activation</span>';
    }
    return $a['statut'] === 'actif'
        ? '<span class="inline-flex rounded-full bg-marque-50 px-2.5 py-0.5 text-xs font-semibold text-marque-700 ring-1 ring-marque-600/20">Actif</span>'
        : '<span class="inline-flex rounded-full bg-encre-100 px-2.5 py-0.5 text-xs font-semibold text-encre-600 ring-1 ring-encre-500/20">Désactivé</span>';
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agents et droits - Espace agent</title>
    <?= feuillesAgent() ?>
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline';
                   script-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self';
                   connect-src 'self' https://generativelanguage.googleapis.com;">
</head>
<body>

<?= debutPageAgent('agents', $agent) ?>

<main class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-10 lg:py-10">

    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight text-encre-900 sm:text-3xl">Agents et droits</h1>
            <p class="mt-1 text-sm text-encre-500">La <strong>fonction</strong> est le poste de l’agent dans la mairie ; le <strong>profil</strong> décide de ce qu’il peut faire dans le portail.</p>
        </div>
        <a href="inscription_agent.php" class="bouton-agent"><?= icone('plus') ?> Créer un agent</a>
    </div>

    <?php if ($message): ?>
        <div class="mt-5 flex items-start gap-2 rounded-xl px-4 py-3 text-sm font-medium ring-1 <?= $message['type'] === 'erreur'
                ? 'bg-red-50 text-red-800 ring-red-600/20' : 'bg-marque-50 text-marque-800 ring-marque-600/20' ?>"
             role="<?= $message['type'] === 'erreur' ? 'alert' : 'status' ?>">
            <?= icone($message['type'] === 'erreur' ? 'croix' : 'valide', 'mt-0.5') ?> <?= eAgent($message['texte']) ?>
        </div>
    <?php endif; ?>

    <!-- ONGLETS PAR PROFIL -->
    <nav class="-mx-4 mt-6 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0" aria-label="Filtrer par profil">
        <?php
        $onglets = ['' => ['Tous', count($agents)]];
        foreach (PROFILS_AGENT as $cle => [$libelle]) {
            $onglets[$cle] = [$libelle, $compteurs[$cle]];
        }
        foreach ($onglets as $cle => [$libelle, $nombre]):
            $actif = $filtre === (string) $cle; ?>
            <a href="gestion_agents.php<?= $cle !== '' ? '?profil=' . eAgent($cle) : '' ?>" <?= $actif ? 'aria-current="page"' : '' ?>
               class="inline-flex shrink-0 items-center gap-2 rounded-full px-4 py-2 text-sm font-semibold whitespace-nowrap transition <?= $actif
                   ? 'bg-marque-600 text-white shadow-sm shadow-marque-900/20'
                   : 'bg-white text-encre-600 ring-1 ring-encre-900/5 hover:bg-encre-50 hover:text-encre-900' ?>">
                <?= eAgent($libelle) ?>
                <span class="rounded-full px-2 py-0.5 text-xs font-bold <?= $actif ? 'bg-white/20' : 'bg-encre-100 text-encre-500' ?>"><?= (int) $nombre ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <!-- LISTE DES AGENTS -->
    <section class="mt-4 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-encre-900/5" aria-label="Liste des agents">
        <?php if (!$visibles): ?>
            <p class="px-5 py-10 text-center text-sm text-encre-500">Aucun agent avec ce profil.</p>
        <?php else: ?>
            <ul class="divide-y divide-encre-100">
                <?php foreach ($visibles as $a):
                    $moi = (int) $a['id'] === $agent_id; ?>
                    <li class="flex flex-col gap-3 px-5 py-4 lg:flex-row lg:items-center lg:gap-6">
                        <div class="flex min-w-0 flex-1 items-center gap-3">
                            <span class="grid size-10 shrink-0 place-items-center rounded-full bg-marque-100 text-sm font-bold text-marque-800">
                                <?= eAgent(initialesProfilAgent(['prenom_agent' => $a['prenom'], 'nom_agent' => $a['nom']])) ?>
                            </span>
                            <div class="min-w-0">
                                <p class="truncate text-sm font-bold text-encre-900">
                                    <?= eAgent($a['prenom'] . ' ' . $a['nom']) ?>
                                    <?php if ($moi): ?><span class="ml-1 text-xs font-medium text-encre-400">(vous)</span><?php endif; ?>
                                </p>
                                <p class="truncate text-xs text-encre-500"><?= eAgent($a['role'] ?: '—') ?> · <?= eAgent($a['nom_service'] ?? 'Sans service') ?></p>
                                <p class="truncate text-xs text-encre-400"><?= eAgent($a['email']) ?></p>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-encre-50 px-2.5 py-0.5 text-xs font-semibold text-encre-700 ring-1 ring-encre-900/10">
                                <?= icone(PROFILS_AGENT[$a['niveau_acces']][2] ?? 'utilisateur') ?> <?= eAgent(libelleProfil($a['niveau_acces'])) ?>
                            </span>
                            <?= etatCompte($a) ?>
                            <a href="agent_droits.php?id=<?= (int) $a['id'] ?>"
                               class="inline-flex items-center gap-1 rounded-lg bg-encre-50 px-3 py-1.5 text-xs font-semibold text-encre-700 ring-1 ring-encre-900/10 transition hover:bg-encre-100">
                                <?= icone('stylo') ?> Modifier
                            </a>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <!-- QUI A LE DROIT DE FAIRE QUOI (tiré de permissions.php) -->
    <section class="carte-agent mt-8" aria-labelledby="titre-droits">
        <h2 id="titre-droits" class="titre-carte"><?= icone('bouclier') ?> Qui a le droit de faire quoi</h2>
        <p class="mt-1 text-sm text-encre-500">Réglage pour une petite commune : l’administrateur peut tout faire.</p>
        <div class="mt-4 overflow-x-auto">
            <table class="w-full min-w-[720px] border-collapse text-sm">
                <thead>
                    <tr class="border-b border-encre-200 text-left text-xs font-semibold uppercase tracking-wider text-encre-500">
                        <th scope="col" class="py-2 pr-3">Action</th>
                        <?php foreach (PROFILS_AGENT as [$libelle]): ?>
                            <th scope="col" class="px-2 py-2 text-center"><?= eAgent($libelle) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody class="divide-y divide-encre-100">
                    <?php foreach (array_keys(TABLEAU_DROITS) as $ligne): ?>
                        <tr>
                            <th scope="row" class="min-w-56 py-2.5 pr-3 text-left font-medium text-encre-800"><?= eAgent($ligne) ?></th>
                            <?php foreach (array_keys(PROFILS_AGENT) as $profil):
                                $droit = droitProfil($profil, $ligne); ?>
                                <td class="px-2 py-2.5 text-center">
                                    <?php if ($droit === 'tout'): ?>
                                        <span class="text-marque-600" title="Oui"><?= icone('valide') ?><span class="sr-only">Oui</span></span>
                                    <?php elseif ($droit !== ''): ?>
                                        <span class="rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-800"><?= eAgent($droit) ?></span>
                                    <?php else: ?>
                                        <span class="text-encre-300" aria-label="Non">—</span>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<?= finPageAgent() ?>
</body>
</html>

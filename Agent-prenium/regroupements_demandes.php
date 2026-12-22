<?php
/* =========================================================
   SIGNALEMENTS REGROUPÉS (portail agent)
   ---------------------------------------------------------
   - Groupes en cours : demandes principales et leurs signalements.
   - « Chercher les doublons avec l'IA » : l'IA PROPOSE des groupes
     (Backend/Agent_API/proposer_regroupements.php) ; l'agent valide,
     retire une demande ou refuse (Backend/ajax/regrouper_demandes.php).
   La réponse commune et la clôture du groupe se font depuis la page
   de la demande principale.
   Droit : traiter les demandes de son service ou de toute la mairie
   (responsable, direction, administrateur).
   ========================================================= */

require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Middleware/permissions.php';
require_once __DIR__ . '/../Backend/Fonctions/gabarit_agent.php';

header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");

$agent_id = exiger_agent();
exiger_permission('traiter_toutes_demandes', 'traiter_demandes_service');

require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Fonctions/regroupement_demandes.php';

/* Groupes en cours, dans le périmètre de l'agent */
$sql = "SELECT p.id, p.statut, p.created_at, s.nom_service, td.libelle AS type_libelle,
               GROUP_CONCAT(g.id ORDER BY g.created_at, g.id) AS regroupees
        FROM demandes p
        JOIN demandes g ON g.demande_principale_id = p.id
        LEFT JOIN services s ON s.id = p.service_id
        LEFT JOIN types_demandes td ON td.id = p.type_id
        WHERE p.demande_principale_id IS NULL";
$params = [];
if (!peut('traiter_toutes_demandes')) {
    $sql .= " AND p.service_id = ?";
    $params[] = serviceAgent();
}
$stmt = $pdo->prepare($sql . " GROUP BY p.id, p.statut, p.created_at, s.nom_service, td.libelle
                               ORDER BY p.statut = 'cloturee', p.created_at DESC LIMIT 50");
$stmt->execute($params);
$groupes = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("
    SELECT a.nom AS nom_agent, a.prenom AS prenom_agent, a.role, a.niveau_acces, s.nom_service AS Nom_service
    FROM agents a LEFT JOIN services s ON a.service_id = s.id WHERE a.id = ?
");
$stmt->execute([$agent_id]);
$agent = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Signalements regroupés - Espace agent</title>
    <?= feuillesAgent() ?>
    <meta name="csrf-token" content="<?= htmlspecialchars(jeton_csrf(), ENT_QUOTES, 'UTF-8') ?>">
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline';
                   script-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self';
                   connect-src 'self' https://generativelanguage.googleapis.com;">
</head>
<body>

<?= debutPageAgent('demandes', $agent) ?>

<main class="mx-auto max-w-5xl px-4 py-6 sm:px-6 lg:px-10 lg:py-10">
    <a href="gestion_demandes.php" class="-ml-2 inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-sm font-semibold text-encre-500 transition hover:bg-white hover:text-encre-900">
        <?= icone('fleche-gauche') ?> Gestion des demandes
    </a>
    <h1 class="mt-3 text-2xl font-extrabold tracking-tight text-encre-900 sm:text-3xl">Signalements regroupés</h1>
    <p class="mt-1 max-w-3xl text-sm text-encre-500">Quand plusieurs citoyens signalent le même problème, regroupez leurs demandes : vous répondez une seule fois depuis la demande principale, et chaque citoyen reçoit le message dans sa propre demande, sans voir les autres.</p>

    <!-- PROPOSITIONS DE L'IA (assets/js/regroupements.js) -->
    <section class="carte-agent mt-6" aria-labelledby="titre-propositions">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 id="titre-propositions" class="titre-carte"><?= icone('assistant') ?> Doublons possibles</h2>
                <p class="mt-1 text-sm text-encre-500">L’IA compare les demandes ouvertes des 60 derniers jours<?= peut('traiter_toutes_demandes') ? '' : ' de votre service' ?> (textes masqués). Elle propose, vous décidez.</p>
            </div>
            <button type="button" id="chercher-regroupements"
                    class="inline-flex shrink-0 cursor-pointer items-center justify-center gap-2 rounded-xl bg-violet-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-violet-800 disabled:cursor-wait disabled:opacity-60">
                <?= icone('assistant') ?> <span>Chercher les doublons avec l’IA</span>
            </button>
        </div>
        <p id="message-regroupements" class="mt-3 text-sm" role="status" aria-live="polite"></p>
        <div id="propositions-regroupements" class="mt-3 space-y-3"></div>
    </section>

    <!-- GROUPES EN COURS -->
    <section class="carte-agent mt-6" aria-labelledby="titre-groupes">
        <h2 id="titre-groupes" class="titre-carte"><?= icone('groupe') ?> Groupes en cours</h2>
        <?php if (!$groupes): ?>
            <p class="mt-3 text-sm text-encre-500">Aucun groupe pour l’instant.</p>
        <?php else: ?>
            <ul class="mt-3 divide-y divide-encre-100">
                <?php foreach ($groupes as $g):
                    $ids = array_map('intval', explode(',', (string) $g['regroupees'])); ?>
                    <li class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <a href="gestion_demande.php?id=<?= (int) $g['id'] ?>" class="font-mono text-sm font-bold text-encre-900 hover:text-marque-700 hover:underline">DEM-<?= (int) $g['id'] ?></a>
                            <span class="text-sm text-encre-600">· <?= eAgent($g['type_libelle'] ?? 'Type non renseigné') ?> · <?= eAgent($g['nom_service'] ?? 'Sans service') ?></span>
                            <p class="mt-0.5 text-xs text-encre-500">Regroupées :
                                <?php foreach ($ids as $i => $id): ?><?= $i ? ', ' : '' ?><a href="gestion_demande.php?id=<?= $id ?>" class="font-mono font-semibold hover:underline">DEM-<?= $id ?></a><?php endforeach; ?>
                            </p>
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <span class="rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-800 ring-1 ring-sky-600/20"><?= 1 + count($ids) ?> signalements</span>
                            <?= pastilleStatut($g['statut']) ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</main>

<?= finPageAgent() ?>
<script src="assets/js/regroupements.js?v=<?= @filemtime(__DIR__ . '/assets/js/regroupements.js') ?>" defer></script>
</body>
</html>

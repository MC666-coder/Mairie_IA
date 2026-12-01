<?php
/* =========================================================
   DONNÉES PERSONNELLES (référent RGPD — permission « rgpd »)
   ---------------------------------------------------------
   - demandes RGPD en attente (envoyées par les citoyens) ;
   - recherche d'un citoyen par son e-mail exact, fiche de ses données
     (en nombres), export et anonymisation ;
   - registre des demandes (obligatoire), sans donnée personnelle.
   Actions : traitement_rgpd.php (POST + jeton CSRF, journalisées).
   ========================================================= */
require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Middleware/permissions.php';
require_once __DIR__ . '/../Backend/Fonctions/gabarit_agent.php';

header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("Cache-Control: no-store"); // page avec données personnelles : pas de cache

$agent_id = exiger_agent();
exiger_permission('rgpd');

require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Fonctions/rgpd.php';

$stmt = $pdo->prepare("
    SELECT a.nom AS nom_agent, a.prenom AS prenom_agent, a.role, a.niveau_acces, s.nom_service AS Nom_service
    FROM agents a LEFT JOIN services s ON a.service_id = s.id WHERE a.id = ?
");
$stmt->execute([$agent_id]);
$agent = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

/* Citoyen affiché : identifiant choisi après une recherche (jamais l'e-mail dans l'adresse) */
$citoyenId = ctype_digit((string) ($_GET['citoyen'] ?? '')) ? (int) $_GET['citoyen'] : 0;
$compte    = $citoyenId ? compteCitoyen($pdo, $citoyenId) : null;
$donnees   = $compte ? donneesCitoyen($pdo, $citoyenId) : null;
$enCours   = $compte ? demandesNonTerminees($pdo, $citoyenId) : 0;
$attenteEffacement = $compte ? demandeRgpdEnAttente($pdo, $citoyenId, 'effacement') : null;

$filtre   = (string) ($_GET['registre'] ?? '');
$registre = registreRgpd($pdo, $filtre);
$enAttente = registreRgpd($pdo, 'en_attente');

$message = $_SESSION['rgpd_message'] ?? null;
unset($_SESSION['rgpd_message']);
$jeton = jeton_csrf();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Données personnelles - Espace agent</title>
    <?= feuillesAgent() ?>
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline';
                   script-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self';
                   connect-src 'self' https://generativelanguage.googleapis.com;">
</head>
<body>

<?= debutPageAgent('rgpd', $agent) ?>

<main class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-10 lg:py-10">

    <h1 class="text-2xl font-extrabold tracking-tight text-encre-900 sm:text-3xl">Données personnelles</h1>
    <p class="mt-1 text-sm text-encre-500">Répondez aux demandes des citoyens sur leurs données (RGPD) : copie de leurs données ou effacement. Chaque action est inscrite au registre.</p>

    <?php if ($message): ?>
        <div class="mt-5 flex items-start gap-2 rounded-xl px-4 py-3 text-sm font-medium ring-1 <?= $message['type'] === 'erreur'
                ? 'bg-red-50 text-red-800 ring-red-600/20' : 'bg-marque-50 text-marque-800 ring-marque-600/20' ?>"
             role="<?= $message['type'] === 'erreur' ? 'alert' : 'status' ?>">
            <?= icone($message['type'] === 'erreur' ? 'croix' : 'valide', 'mt-0.5') ?> <?= eAgent($message['texte']) ?>
        </div>
    <?php endif; ?>

    <!-- DEMANDES EN ATTENTE -->
    <?php if ($enAttente): ?>
        <section class="mt-6 rounded-2xl bg-amber-50 p-5 ring-1 ring-amber-600/20" aria-labelledby="titre-attente">
            <h2 id="titre-attente" class="flex items-center gap-2 text-base font-bold text-amber-900"><?= icone('alerte') ?> <?= count($enAttente) ?> demande(s) en attente</h2>
            <p class="mt-1 text-xs text-amber-800">Le RGPD impose de répondre dans un délai d’un mois.</p>
            <ul class="mt-3 grid gap-2">
                <?php foreach ($enAttente as $r):
                    $echeance = date('d/m/Y', strtotime($r['demandee_le'] . ' +1 month')); ?>
                    <li class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-white px-4 py-3 text-sm ring-1 ring-amber-600/10">
                        <span><strong><?= eAgent(TYPES_RGPD[$r['type']] ?? $r['type']) ?></strong> · citoyen n° <?= (int) $r['citoyen_id'] ?> · reçue le <?= eAgent(dateAgent($r['demandee_le'])) ?> · <span class="font-semibold text-amber-800">à traiter avant le <?= $echeance ?></span></span>
                        <a href="donnees_personnelles.php?citoyen=<?= (int) $r['citoyen_id'] ?>#fiche" class="inline-flex items-center gap-1 rounded-lg bg-encre-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-encre-800">Ouvrir <?= icone('fleche-droite') ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <!-- RECHERCHE -->
    <form method="POST" action="traitement_rgpd.php" class="carte-agent mt-6 flex flex-col gap-3 sm:flex-row sm:items-end">
        <input type="hidden" name="csrf_token" value="<?= eAgent($jeton) ?>">
        <input type="hidden" name="action" value="rechercher">
        <div class="min-w-0 flex-1">
            <label for="email" class="text-sm font-semibold text-encre-800">Adresse e-mail exacte du citoyen</label>
            <input type="email" id="email" name="email" required maxlength="150" autocomplete="off"
                   class="champ-agent mt-1 w-full" placeholder="prenom.nom@exemple.fr">
        </div>
        <button type="submit" class="bouton-agent"><?= icone('loupe') ?> Rechercher</button>
    </form>

    <!-- FICHE DU CITOYEN -->
    <?php if ($compte): ?>
        <section id="fiche" class="carte-agent mt-6" aria-labelledby="titre-fiche">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 id="titre-fiche" class="titre-carte"><?= icone('utilisateur') ?> Citoyen n° <?= (int) $compte['id'] ?></h2>
                    <?php if ($compte['anonymise_le']): ?>
                        <p class="mt-1 text-sm font-semibold text-encre-600">Compte anonymisé le <?= eAgent(dateAgent($compte['anonymise_le'])) ?></p>
                    <?php else: ?>
                        <p class="mt-1 text-sm text-encre-700"><?= eAgent(trim($compte['prenom_citoyen'] . ' ' . $compte['nom_citoyen'])) ?> · <?= eAgent($compte['email_citoyen']) ?><?= $compte['telephone_citoyen'] ? ' · ' . eAgent($compte['telephone_citoyen']) : '' ?></p>
                        <p class="text-xs text-encre-500">Inscrit le <?= eAgent(dateAgent($compte['created_at'])) ?></p>
                    <?php endif; ?>
                </div>
                <?php if ($attenteEffacement): ?>
                    <span class="rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-800 ring-1 ring-amber-600/20">Demande d’effacement en attente</span>
                <?php endif; ?>
            </div>

            <dl class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6">
                <?php foreach (resumeDonnees($donnees) as $libelle => $nombre): ?>
                    <div class="rounded-xl bg-encre-50 p-3 ring-1 ring-encre-900/5">
                        <dt class="text-xs text-encre-500"><?= eAgent($libelle) ?></dt>
                        <dd class="m-0 text-xl font-extrabold text-encre-900"><?= (int) $nombre ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>

            <div class="mt-5 grid gap-4 lg:grid-cols-2">
                <!-- Export (droit d'accès et de portabilité) -->
                <form method="POST" action="traitement_rgpd.php" class="rounded-xl p-4 ring-1 ring-encre-900/10">
                    <input type="hidden" name="csrf_token" value="<?= eAgent($jeton) ?>">
                    <input type="hidden" name="action" value="exporter">
                    <input type="hidden" name="citoyen_id" value="<?= (int) $compte['id'] ?>">
                    <h3 class="text-sm font-bold text-encre-900">Copie des données (accès, portabilité)</h3>
                    <p class="mt-1 text-xs text-encre-500">Fichier JSON avec le compte, les demandes, les échanges, les documents (noms), les notifications, le jeu et la newsletter. À remettre au citoyen par un moyen sûr.</p>
                    <button type="submit" class="bouton-agent mt-3"><?= icone('envoyer') ?> Télécharger le fichier</button>
                </form>

                <!-- Effacement (anonymisation) -->
                <?php if (!$compte['anonymise_le']): ?>
                    <form method="POST" action="traitement_rgpd.php" class="rounded-xl p-4 ring-1 ring-red-600/20">
                        <input type="hidden" name="csrf_token" value="<?= eAgent($jeton) ?>">
                        <input type="hidden" name="action" value="anonymiser">
                        <input type="hidden" name="citoyen_id" value="<?= (int) $compte['id'] ?>">
                        <h3 class="text-sm font-bold text-red-800">Effacement (anonymisation)</h3>
                        <p class="mt-1 text-xs text-encre-600">Supprime l’identité, l’e-mail, le téléphone, le mot de passe, les notifications, les scores et la newsletter. Les demandes sont gardées, sans nom (dossiers administratifs). <strong>Irréversible.</strong></p>
                        <?php if ($enCours > 0): ?>
                            <p class="mt-2 flex items-start gap-1.5 text-xs font-semibold text-amber-800"><?= icone('alerte', 'mt-0.5 shrink-0') ?> <?= $enCours ?> demande(s) encore en cours : l’effacement sera possible une fois qu’elles seront résolues ou clôturées.</p>
                        <?php else: ?>
                            <label class="mt-3 flex items-start gap-2 text-xs text-encre-700">
                                <input type="checkbox" name="confirmation" value="1" required class="mt-0.5 size-4 accent-red-600">
                                Je confirme l’anonymisation définitive de ce compte.
                            </label>
                            <button type="submit" class="mt-3 inline-flex cursor-pointer items-center gap-2 rounded-xl bg-red-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-red-700"><?= icone('croix') ?> Anonymiser le compte</button>
                        <?php endif; ?>
                    </form>
                <?php endif; ?>
            </div>

            <?php if ($attenteEffacement): ?>
                <!-- Refus motivé (ex. demandes en cours, obligation légale) -->
                <form method="POST" action="traitement_rgpd.php" class="mt-4 rounded-xl bg-encre-50 p-4 ring-1 ring-encre-900/10">
                    <input type="hidden" name="csrf_token" value="<?= eAgent($jeton) ?>">
                    <input type="hidden" name="action" value="refuser">
                    <input type="hidden" name="registre_id" value="<?= (int) $attenteEffacement['id'] ?>">
                    <input type="hidden" name="citoyen_id" value="<?= (int) $compte['id'] ?>">
                    <label for="motif" class="text-sm font-semibold text-encre-800">Refuser la demande d’effacement (motif obligatoire)</label>
                    <textarea id="motif" name="motif" required maxlength="500" rows="2" class="champ-agent mt-1 w-full"
                              placeholder="Ex. : demande d’urbanisme en cours d’instruction ; nouvelle demande possible après la décision."></textarea>
                    <button type="submit" class="mt-2 cursor-pointer rounded-xl bg-encre-900 px-4 py-2 text-sm font-semibold text-white hover:bg-encre-800">Refuser avec ce motif</button>
                </form>
            <?php endif; ?>
        </section>
    <?php elseif ($citoyenId): ?>
        <p class="mt-6 text-sm text-encre-500">Citoyen introuvable.</p>
    <?php endif; ?>

    <!-- REGISTRE -->
    <section class="mt-8 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-encre-900/5" aria-labelledby="titre-registre">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-encre-100 px-5 py-4">
            <h2 id="titre-registre" class="titre-carte"><?= icone('texte') ?> Registre des demandes RGPD</h2>
            <nav class="flex flex-wrap gap-1.5" aria-label="Filtrer le registre">
                <?php foreach (['' => 'Toutes'] + ETATS_RGPD as $cle => $libelle): ?>
                    <a href="donnees_personnelles.php<?= $cle !== '' ? '?registre=' . $cle : '' ?>"
                       class="rounded-lg px-3 py-1.5 text-xs font-semibold <?= $filtre === $cle ? 'bg-marque-600 text-white' : 'bg-encre-50 text-encre-600 hover:bg-encre-100' ?>"><?= eAgent($libelle) ?></a>
                <?php endforeach; ?>
            </nav>
        </div>
        <?php if (!$registre): ?>
            <p class="px-5 py-8 text-center text-sm text-encre-500">Aucune demande inscrite au registre.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-sm">
                    <thead class="bg-encre-50 text-left text-xs font-semibold uppercase tracking-wider text-encre-500">
                        <tr><th class="px-5 py-2">N°</th><th class="px-3 py-2">Demande</th><th class="px-3 py-2">Citoyen</th><th class="px-3 py-2">Origine</th><th class="px-3 py-2">Reçue le</th><th class="px-3 py-2">État</th><th class="px-3 py-2">Traitée par / motif</th></tr>
                    </thead>
                    <tbody class="divide-y divide-encre-100">
                        <?php foreach ($registre as $r): ?>
                            <tr>
                                <td class="px-5 py-2.5 font-mono text-xs">RGPD-<?= (int) $r['id'] ?></td>
                                <td class="px-3 py-2.5"><?= eAgent(TYPES_RGPD[$r['type']] ?? $r['type']) ?></td>
                                <td class="px-3 py-2.5"><a class="text-marque-700 hover:underline" href="donnees_personnelles.php?citoyen=<?= (int) $r['citoyen_id'] ?>#fiche">n° <?= (int) $r['citoyen_id'] ?></a></td>
                                <td class="px-3 py-2.5 text-encre-600"><?= eAgent(ORIGINES_RGPD[$r['origine']] ?? $r['origine']) ?></td>
                                <td class="px-3 py-2.5 text-encre-600"><?= eAgent(dateAgent($r['demandee_le'])) ?></td>
                                <td class="px-3 py-2.5"><span class="rounded-full px-2 py-0.5 text-xs font-semibold <?= match ($r['statut']) {
                                    'en_attente' => 'bg-amber-50 text-amber-800', 'refusee' => 'bg-red-50 text-red-700', default => 'bg-marque-50 text-marque-700' } ?>"><?= eAgent(ETATS_RGPD[$r['statut']] ?? $r['statut']) ?></span></td>
                                <td class="px-3 py-2.5 text-xs text-encre-600">
                                    <?= $r['agent_id'] ? eAgent(trim($r['agent_prenom'] . ' ' . $r['agent_nom'])) . ($r['traitee_le'] ? ' · ' . eAgent(dateAgent($r['traitee_le'])) : '') : '—' ?>
                                    <?php if ($r['motif']): ?><span class="block text-encre-500"><?= eAgent($r['motif']) ?></span><?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</main>

<?= finPageAgent() ?>
</body>
</html>

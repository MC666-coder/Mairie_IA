<?php
/* =========================================================
   CE QUE SAIT L'IA — fiches de l'assistant des citoyens
   Liste des fiches, formulaire de création (?nouvelle=1)
   ou de modification (?id=N). Actions : traitement_connaissances_ia.php
   Droit : gerer_connaissances_ia.
   ========================================================= */
require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Middleware/permissions.php';
require_once __DIR__ . '/../Backend/Fonctions/gabarit_agent.php';

header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");

$agent_id = exiger_agent();
exiger_permission('gerer_connaissances_ia');

require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Fonctions/connaissances_ia_agent.php';

$stmt = $pdo->prepare("
    SELECT a.nom AS nom_agent, a.prenom AS prenom_agent, a.role, a.niveau_acces, s.nom_service AS Nom_service
    FROM agents a LEFT JOIN services s ON a.service_id = s.id WHERE a.id = ?
");
$stmt->execute([$agent_id]);
$agent = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

$fiches = $pdo->query("SELECT id, categorie, titre, contenu, updated_at FROM ia_conn_ville ORDER BY categorie, titre")->fetchAll(PDO::FETCH_ASSOC);

// Formulaire ouvert : modification (?id=) ou nouvelle fiche (?nouvelle=1)
$id = ctype_digit((string) ($_GET['id'] ?? '')) ? (int) $_GET['id'] : 0;
$ficheEditee = $id ? ficheIAParId($pdo, $id) : null;
$formulaire = $ficheEditee !== null || isset($_GET['nouvelle']);
$saisie = $_SESSION['fiches_ia_saisie'] ?? ($ficheEditee ?: ['categorie' => 'mairie', 'titre' => '', 'contenu' => '']);
unset($_SESSION['fiches_ia_saisie']);

$message = $_SESSION['fiches_ia_message'] ?? null;
unset($_SESSION['fiches_ia_message']);
$jeton = jeton_csrf();
$seuilAncienne = (new DateTimeImmutable('-1 year'))->format('Y-m-d');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ce que sait l’IA - Espace agent</title>
    <?= feuillesAgent() ?>
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline';
                   script-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self';">
</head>
<body>

<?= debutPageAgent('connaissances', $agent) ?>

<main class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-10 lg:py-10">

    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight text-encre-900 sm:text-3xl">Ce que sait l’IA</h1>
            <p class="mt-1 max-w-3xl text-sm text-encre-500">Les fiches que l’assistant des citoyens utilise pour répondre, jour et nuit. Une information absente ici, il répond « je n’ai pas cette information » et donne le téléphone de la mairie.</p>
        </div>
        <?php if (!$formulaire): ?>
            <a href="connaissances_ia.php?nouvelle=1" class="bouton-agent"><?= icone('plus') ?> Nouvelle fiche</a>
        <?php endif; ?>
    </div>

    <?php if ($message): ?>
        <div class="mt-5 flex items-start gap-2 rounded-xl px-4 py-3 text-sm font-medium ring-1 <?= $message['type'] === 'erreur'
                ? 'bg-red-50 text-red-800 ring-red-600/20' : 'bg-marque-50 text-marque-800 ring-marque-600/20' ?>"
             role="<?= $message['type'] === 'erreur' ? 'alert' : 'status' ?>">
            <?= icone($message['type'] === 'erreur' ? 'croix' : 'valide', 'mt-0.5') ?> <?= eAgent($message['texte']) ?>
        </div>
    <?php endif; ?>

    <div class="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">

        <div class="grid gap-6">
            <?php if ($formulaire): ?>
                <form action="traitement_connaissances_ia.php" method="POST" class="carte-agent grid gap-4" aria-labelledby="titre-formulaire">
                    <h2 id="titre-formulaire" class="text-lg font-bold text-encre-900"><?= $ficheEditee ? 'Modifier la fiche' : 'Nouvelle fiche' ?></h2>
                    <input type="hidden" name="csrf_token" value="<?= eAgent($jeton) ?>">
                    <input type="hidden" name="action" value="enregistrer">
                    <?php if ($ficheEditee): ?><input type="hidden" name="id" value="<?= (int) $ficheEditee['id'] ?>"><?php endif; ?>
                    <div class="grid gap-4 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                        <div>
                            <label for="titre" class="text-sm font-semibold text-encre-800">Titre <span class="text-red-600">*</span></label>
                            <input type="text" id="titre" name="titre" required minlength="3" maxlength="<?= LIMITES_FICHE_IA['titre'] ?>"
                                   value="<?= eAgent($saisie['titre']) ?>" class="champ-agent mt-1 w-full" placeholder="Tarifs des concessions au cimetière">
                        </div>
                        <div>
                            <label for="categorie" class="text-sm font-semibold text-encre-800">Catégorie</label>
                            <select id="categorie" name="categorie" class="champ-agent mt-1 w-full">
                                <?php foreach (CATEGORIES_FICHE_IA as $cle => $libelle): ?>
                                    <option value="<?= $cle ?>" <?= ($saisie['categorie'] ?? '') === $cle ? 'selected' : '' ?>><?= eAgent($libelle) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label for="contenu" class="text-sm font-semibold text-encre-800">Ce que l’assistant doit savoir <span class="text-red-600">*</span></label>
                        <textarea id="contenu" name="contenu" required minlength="10" rows="8" maxlength="<?= LIMITES_FICHE_IA['contenu'] ?>"
                                  class="champ-agent mt-1 w-full" aria-describedby="aide-contenu"
                                  placeholder="Concession de 15 ans : 250 €. Concession de 30 ans : 480 €. Demande au service Cimetière, sur rendez-vous le mardi matin."><?= eAgent($saisie['contenu']) ?></textarea>
                        <p id="aide-contenu" class="mt-1 text-xs text-encre-500">Des faits précis : chiffres, jours, lieux, pièces à fournir. <?= LIMITES_FICHE_IA['contenu'] ?> caractères au plus. Jamais de nom d’habitant ni de donnée personnelle.</p>
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <button type="submit" class="bouton-agent cursor-pointer"><?= icone('valide') ?> Enregistrer</button>
                        <a href="connaissances_ia.php" class="inline-flex items-center rounded-xl px-4 py-2.5 text-sm font-semibold text-encre-600 ring-1 ring-encre-900/10 hover:bg-encre-50">Annuler</a>
                    </div>
                </form>

                <?php if ($ficheEditee): ?>
                    <form action="traitement_connaissances_ia.php" method="POST" class="carte-agent">
                        <input type="hidden" name="csrf_token" value="<?= eAgent($jeton) ?>">
                        <input type="hidden" name="id" value="<?= (int) $ficheEditee['id'] ?>">
                        <p class="text-sm font-semibold text-encre-900">Supprimer cette fiche</p>
                        <p class="mt-1 text-xs text-encre-500">L’assistant ne connaîtra plus cette information.</p>
                        <label class="mt-3 flex items-center gap-2 text-sm text-encre-700">
                            <input type="checkbox" name="confirmation" value="1" required class="size-4 accent-red-600"> Je confirme la suppression
                        </label>
                        <button type="submit" name="action" value="supprimer"
                                class="mt-3 inline-flex cursor-pointer items-center justify-center rounded-xl bg-red-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-red-700">
                            Supprimer la fiche
                        </button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>

            <section class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-encre-900/5" aria-label="Fiches de l’assistant">
                <?php if (!$fiches): ?>
                    <div class="px-5 py-14 text-center">
                        <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-encre-100 text-2xl text-encre-400"><?= icone('ampoule') ?></span>
                        <p class="mt-3 font-semibold text-encre-900">Aucune fiche pour l’instant</p>
                    </div>
                <?php else: ?>
                    <ul class="divide-y divide-encre-100">
                        <?php foreach ($fiches as $f): ?>
                            <?php $ancienne = $f['updated_at'] && substr($f['updated_at'], 0, 10) < $seuilAncienne; ?>
                            <li class="flex flex-wrap items-start justify-between gap-3 px-5 py-4 <?= (int) $f['id'] === $id ? 'bg-marque-50/50' : '' ?>">
                                <div class="min-w-0 flex-1">
                                    <p class="flex flex-wrap items-center gap-2">
                                        <span class="rounded-full bg-encre-100 px-2 py-0.5 text-xs font-semibold text-encre-600"><?= eAgent(CATEGORIES_FICHE_IA[$f['categorie']] ?? 'Autre') ?></span>
                                        <span class="font-semibold text-encre-900"><?= eAgent($f['titre']) ?></span>
                                    </p>
                                    <p class="mt-1 line-clamp-2 text-sm text-encre-600"><?= eAgent($f['contenu']) ?></p>
                                    <p class="mt-1 text-xs <?= $ancienne ? 'font-semibold text-amber-700' : 'text-encre-400' ?>">
                                        Mise à jour le <?= $f['updated_at'] ? date('d/m/Y', strtotime($f['updated_at'])) : '—' ?><?= $ancienne ? ' · plus d’un an : à vérifier' : '' ?>
                                    </p>
                                </div>
                                <a href="connaissances_ia.php?id=<?= (int) $f['id'] ?>" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-semibold text-marque-700 ring-1 ring-marque-600/20 hover:bg-marque-50">
                                    <?= icone('stylo') ?> Modifier<span class="sr-only"> : <?= eAgent($f['titre']) ?></span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        </div>

        <aside class="grid gap-4">
            <div class="carte-agent">
                <p class="etiquette-agent">Déjà connu automatiquement</p>
                <p class="mt-2 text-sm text-encre-600">Inutile d’en faire une fiche, l’assistant le lit directement sur le site :</p>
                <ul class="mt-2 grid gap-1 text-sm text-encre-700">
                    <li>• adresse, téléphone et horaires (jours fériés compris)</li>
                    <li>• services municipaux et délais moyens</li>
                    <li>• chantiers, bus déviés, arrêts fermés</li>
                    <li>• agenda et actualités publiés</li>
                    <li>• démarches nationales (carte d’identité, état civil, urbanisme…)</li>
                </ul>
            </div>
            <div class="carte-agent">
                <p class="etiquette-agent">Bonnes fiches</p>
                <ul class="mt-2 grid gap-1 text-sm text-encre-700">
                    <li>• Une fiche par sujet, avec un titre clair.</li>
                    <li>• Les chiffres exacts (tarifs, jours, heures).</li>
                    <li>• Ce qui est propre à la commune.</li>
                    <li>• Relue au moins une fois par an.</li>
                </ul>
                <p class="mt-3 text-xs text-encre-500"><?= count($fiches) ?> fiche<?= count($fiches) > 1 ? 's' : '' ?> sur <?= FICHES_IA_MAX ?> possibles.</p>
            </div>
        </aside>
    </div>
</main>

<?= finPageAgent() ?>
</body>
</html>

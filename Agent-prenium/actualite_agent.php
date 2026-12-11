<?php
/* =========================================================
   ACTUALITÉS — écrire ou modifier une actualité (portail agent)
   actualite_agent.php         → nouvelle actualité
   actualite_agent.php?id=12   → modification
   Enregistrement : traitement_actualite.php (POST + jeton CSRF).
   ========================================================= */
require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Middleware/permissions.php';
require_once __DIR__ . '/../Backend/Fonctions/gabarit_agent.php';
require_once __DIR__ . '/../Backend/Config/app.php'; // NOM_COMMUNE (exemple de crédit photo)

header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");

$agent_id = exiger_agent();
exiger_permission('publier_actualites');

require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Fonctions/actualites_agent.php';
require_once __DIR__ . '/../Backend/Fonctions/panneau_redaction_ia.php'; // aide à la rédaction (IA)

$stmt = $pdo->prepare("
    SELECT a.nom AS nom_agent, a.prenom AS prenom_agent, a.role, a.niveau_acces, s.nom_service AS Nom_service
    FROM agents a LEFT JOIN services s ON a.service_id = s.id WHERE a.id = ?
");
$stmt->execute([$agent_id]);
$agent = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

$id = ctype_digit((string) ($_GET['id'] ?? '')) ? (int) $_GET['id'] : 0;
$actu = $id ? actualiteParId($pdo, $id) : null;
if ($id && !$actu) {
    $_SESSION['actualite_message'] = ['type' => 'erreur', 'texte' => 'Cette actualité est introuvable.'];
    header('Location: gestion_actualites.php');
    exit;
}
$etat = $actu ? etatActualite($actu) : 'brouillon';
$enLigne = $actu && $actu['statut'] === 'publie'; // publiée ou programmée

/* Valeurs : saisie renvoyée après une erreur, sinon l'actualité, sinon vide.
   Date d'un brouillon : affichée seulement si elle est dans le futur (programmation voulue),
   sinon vide = « à la publication ». */
$saisie = ['titre' => '', 'resume' => '', 'contenu' => '', 'image_alt' => '', 'credit_image' => '',
           'date_publication' => '', 'a_la_une' => ''];
if ($actu) {
    foreach (['titre', 'resume', 'contenu', 'image_alt', 'credit_image'] as $champ) {
        $saisie[$champ] = (string) ($actu[$champ] ?? '');
    }
    if ($enLigne || strtotime($actu['date_publication']) > time()) {
        $saisie['date_publication'] = date('Y-m-d\TH:i', strtotime($actu['date_publication']));
    }
    $saisie['a_la_une'] = $actu['a_la_une'] ? '1' : '';
}
$saisie = array_merge($saisie, array_map('strval', (array) ($_SESSION['actualite_saisie'] ?? [])));
$message = $_SESSION['actualite_message'] ?? null;
unset($_SESSION['actualite_saisie'], $_SESSION['actualite_message']);

$image = $actu ? imageActualite($actu['image']) : null;
$jeton = jeton_csrf();
$titrePage = $actu ? 'Modifier l’actualité' : 'Nouvelle actualité';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= eAgent($titrePage) ?> - Espace agent</title>
    <?= feuillesAgent() ?>
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline';
                   script-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self';
                   connect-src 'self' https://generativelanguage.googleapis.com;">
</head>
<body>

<?= debutPageAgent('actualites', $agent) ?>

<main class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-10 lg:py-10">

    <a href="gestion_actualites.php" class="-ml-2 inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-sm font-semibold text-encre-500 transition hover:bg-white hover:text-encre-900">
        <?= icone('fleche-gauche') ?> Actualités
    </a>

    <div class="mt-3 flex flex-wrap items-center gap-3">
        <h1 class="text-2xl font-extrabold tracking-tight text-encre-900 sm:text-3xl"><?= eAgent($titrePage) ?></h1>
        <?php if ($actu): ?><?= pastilleActualite($actu) ?><?php endif; ?>
    </div>

    <?php if ($message): ?>
        <div class="mt-5 flex items-start gap-2 rounded-xl px-4 py-3 text-sm font-medium ring-1 <?= $message['type'] === 'erreur'
                ? 'bg-red-50 text-red-800 ring-red-600/20' : 'bg-marque-50 text-marque-800 ring-marque-600/20' ?>"
             role="<?= $message['type'] === 'erreur' ? 'alert' : 'status' ?>">
            <?= icone($message['type'] === 'erreur' ? 'croix' : 'valide', 'mt-0.5') ?> <?= eAgent($message['texte']) ?>
        </div>
    <?php endif; ?>

    <div class="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">

        <form id="form-actualite" action="traitement_actualite.php" method="POST" enctype="multipart/form-data" class="carte-agent grid gap-6">
            <input type="hidden" name="csrf_token" value="<?= eAgent($jeton) ?>">
            <input type="hidden" name="action" value="enregistrer">
            <input type="hidden" name="MAX_FILE_SIZE" value="<?= IMAGE_ACTUALITE_MAX_OCTETS ?>">
            <?php if ($actu): ?>
                <input type="hidden" name="id" value="<?= (int) $actu['id'] ?>">
            <?php endif; ?>

            <fieldset class="m-0 grid min-w-0 gap-4 border-0 p-0">
                <legend class="etiquette-agent mb-1">L’actualité</legend>
                <div>
                    <label for="titre" class="text-sm font-semibold text-encre-800">Titre <span class="text-red-600">*</span></label>
                    <input type="text" id="titre" name="titre" required maxlength="<?= LIMITES_ACTUALITE['titre'] ?>"
                           value="<?= eAgent($saisie['titre']) ?>" class="champ-agent mt-1 w-full" placeholder="Ouverture de la patinoire place Royale">
                </div>
                <div>
                    <label for="resume" class="text-sm font-semibold text-encre-800">Résumé <span class="text-red-600">*</span></label>
                    <textarea id="resume" name="resume" required rows="2" maxlength="<?= LIMITES_ACTUALITE['resume'] ?>"
                              class="champ-agent mt-1 w-full" aria-describedby="aide-resume"
                              placeholder="Une ou deux phrases : ce qu’il faut retenir"><?= eAgent($saisie['resume']) ?></textarea>
                    <p id="aide-resume" class="mt-1 text-xs text-encre-500">Affiché sur la carte de l’actualité et sous le titre de l’article. <?= LIMITES_ACTUALITE['resume'] ?> caractères au plus.</p>
                </div>
                <div>
                    <label for="contenu" class="text-sm font-semibold text-encre-800">Texte de l’article <span class="text-red-600">*</span></label>
                    <textarea id="contenu" name="contenu" required rows="12" maxlength="<?= LIMITES_ACTUALITE['contenu'] ?>"
                              class="champ-agent mt-1 w-full" aria-describedby="aide-contenu"><?= eAgent($saisie['contenu']) ?></textarea>
                    <p id="aide-contenu" class="mt-1 text-xs text-encre-500">Laissez une ligne vide entre deux paragraphes.</p>
                    <?= boutonPlusClairIA() ?>
                </div>
            </fieldset>

            <fieldset class="m-0 grid min-w-0 gap-4 border-0 border-t border-encre-100 p-0 pt-5">
                <legend class="etiquette-agent float-left mb-1 w-full">Photo</legend>
                <div class="clear-left grid gap-4 sm:grid-cols-[minmax(0,1fr)_220px]">
                    <div class="grid content-start gap-4">
                        <div>
                            <label for="image" class="text-sm font-semibold text-encre-800"><?= $image ? 'Remplacer la photo' : 'Ajouter une photo' ?></label>
                            <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp"
                                   class="champ-agent mt-1 w-full file:mr-3 file:rounded-lg file:border-0 file:bg-encre-100 file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-encre-700"
                                   aria-describedby="aide-image">
                            <p id="aide-image" class="mt-1 text-xs text-encre-500">JPEG, PNG ou WebP, 5 Mo au plus. Format paysage conseillé. Facultatif.</p>
                        </div>
                        <div>
                            <label for="image_alt" class="text-sm font-semibold text-encre-800">Description de la photo</label>
                            <input type="text" id="image_alt" name="image_alt" maxlength="<?= LIMITES_ACTUALITE['image_alt'] ?>"
                                   value="<?= eAgent($saisie['image_alt']) ?>" class="champ-agent mt-1 w-full"
                                   placeholder="Patineurs sur la piste illuminée, place Royale" aria-describedby="aide-alt">
                            <p id="aide-alt" class="mt-1 text-xs text-encre-500">Obligatoire avec une photo : elle est lue aux personnes aveugles ou malvoyantes.</p>
                        </div>
                        <div>
                            <label for="credit_image" class="text-sm font-semibold text-encre-800">Crédit photo</label>
                            <input type="text" id="credit_image" name="credit_image" maxlength="<?= LIMITES_ACTUALITE['credit_image'] ?>"
                                   value="<?= eAgent($saisie['credit_image']) ?>" class="champ-agent mt-1 w-full" placeholder="© Ville de <?= eAgent(NOM_COMMUNE) ?>">
                        </div>
                    </div>
                    <div>
                        <p class="text-sm font-semibold text-encre-800">Aperçu</p>
                        <div class="mt-1 overflow-hidden rounded-xl bg-encre-50 ring-1 ring-encre-900/10">
                            <img id="apercu-image" src="<?= eAgent($image ?? '') ?>" alt="" class="aspect-[4/3] w-full object-cover" <?= $image ? '' : 'hidden' ?>>
                            <p id="sans-image" class="grid aspect-[4/3] place-items-center text-center text-xs text-encre-400" <?= $image ? 'hidden' : '' ?>>Pas de photo :<br>un visuel bleu est affiché</p>
                        </div>
                        <?php if ($image): ?>
                            <label class="mt-2 flex items-center gap-2 text-xs text-encre-700">
                                <input type="checkbox" name="retirer_image" value="1" class="size-4 accent-red-600"> Retirer la photo
                            </label>
                        <?php endif; ?>
                    </div>
                </div>
            </fieldset>

            <fieldset class="m-0 grid min-w-0 gap-4 border-0 border-t border-encre-100 p-0 pt-5">
                <legend class="etiquette-agent float-left mb-1 w-full">Publication</legend>
                <div class="clear-left grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="date_publication" class="text-sm font-semibold text-encre-800">Date de publication</label>
                        <input type="datetime-local" id="date_publication" name="date_publication"
                               value="<?= eAgent($saisie['date_publication']) ?>" class="champ-agent mt-1 w-full" aria-describedby="aide-date">
                        <p id="aide-date" class="mt-1 text-xs text-encre-500">Vide : tout de suite. Une date future programme l’actualité, qui apparaîtra seule à cette date.</p>
                    </div>
                    <div class="flex items-start gap-3 rounded-xl bg-amber-50/60 p-3 ring-1 ring-amber-600/15">
                        <input type="checkbox" id="a_la_une" name="a_la_une" value="1" <?= $saisie['a_la_une'] === '1' ? 'checked' : '' ?>
                               class="mt-0.5 size-4 shrink-0 accent-amber-600">
                        <label for="a_la_une" class="text-sm text-encre-800"><span class="font-semibold">Mettre à la une</span><br>
                            <span class="text-xs text-encre-500">Affichée en grand en haut de la page Actualités. Remplace l’actualité à la une actuelle.</span></label>
                    </div>
                </div>
            </fieldset>

            <div class="flex flex-wrap justify-end gap-2 border-t border-encre-100 pt-5">
                <?php if ($enLigne): ?>
                    <button type="submit" name="suite" value="publier" class="bouton-agent"><?= icone('valide') ?> Enregistrer les modifications</button>
                <?php else: ?>
                    <button type="submit" name="suite" value="brouillon" class="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-encre-800 ring-1 ring-encre-900/15 transition hover:bg-encre-50">
                        Enregistrer le brouillon
                    </button>
                    <button type="submit" name="suite" value="publier" class="bouton-agent"><?= icone('megaphone') ?> Publier</button>
                <?php endif; ?>
            </div>
        </form>

        <!-- ============ ÉTAT ET ACTIONS ============ -->
        <aside class="flex flex-col gap-4 lg:sticky lg:top-8 lg:max-h-[calc(100vh-4rem)] lg:overflow-y-auto" aria-label="Publication">
            <?= panneauRedactionIA('actualite', ['titre' => 'titre', 'resume' => 'resume', 'texte' => 'contenu'], $jeton) ?>
            <div class="carte-agent">
                <h2 class="titre-carte"><?= icone('megaphone') ?> Sur le site</h2>
                <p class="mt-2 text-sm text-encre-600">
                    <?= eAgent(match ($etat) {
                        'publiee'    => 'Visible par tous sur la page Actualités' . ($actu['a_la_une'] ? ', à la une.' : '.'),
                        'programmee' => 'Programmée : visible à partir du ' . dateActualite($actu['date_publication']) . ' à ' . date('H\hi', strtotime($actu['date_publication'])) . '.',
                        default      => $actu ? 'Brouillon : visible seulement par les agents.' : 'Enregistrez un brouillon, ou publiez directement.',
                    }) ?>
                </p>
                <?php if ($actu): ?>
                    <a href="../Frontend/actualite_details.php?id=<?= (int) $actu['id'] ?>" target="_blank" rel="noopener"
                       class="mt-4 inline-flex w-full items-center justify-center gap-1.5 rounded-xl bg-encre-50 px-4 py-2.5 text-sm font-semibold text-encre-700 ring-1 ring-encre-900/10 hover:bg-encre-100">
                        <?= icone('oeil') ?> <?= $etat === 'publiee' ? 'Voir sur le site' : 'Aperçu de l’article' ?>
                    </a>
                    <?php if ($enLigne): ?>
                        <form method="POST" action="traitement_actualite.php" class="mt-2">
                            <input type="hidden" name="csrf_token" value="<?= eAgent($jeton) ?>">
                            <input type="hidden" name="id" value="<?= (int) $actu['id'] ?>">
                            <button type="submit" name="action" value="retirer"
                                    class="inline-flex w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-red-700 ring-1 ring-red-600/30 transition hover:bg-red-50">
                                <?= icone('oeil-barre') ?> Retirer du site
                            </button>
                        </form>
                    <?php endif; ?>
                    <dl class="mt-4 grid gap-2 text-xs">
                        <div class="flex justify-between gap-3"><dt class="text-encre-500">Créée le</dt><dd class="text-right font-medium text-encre-800"><?= eAgent(dateAgent($actu['created_at'])) ?></dd></div>
                        <?php if ($actu['modifie_le']): ?>
                            <div class="flex justify-between gap-3"><dt class="text-encre-500">Modifiée le</dt><dd class="text-right font-medium text-encre-800"><?= eAgent(dateAgent($actu['modifie_le'])) ?></dd></div>
                        <?php endif; ?>
                    </dl>
                <?php endif; ?>
            </div>

            <?php if ($actu): ?>
                <form method="POST" action="traitement_actualite.php" class="carte-agent">
                    <h2 class="titre-carte text-red-700"><?= icone('croix') ?> Supprimer</h2>
                    <p class="mt-2 text-xs text-encre-600">L’actualité et sa photo seront effacées définitivement.</p>
                    <input type="hidden" name="csrf_token" value="<?= eAgent($jeton) ?>">
                    <input type="hidden" name="id" value="<?= (int) $actu['id'] ?>">
                    <label class="mt-3 flex items-center gap-2 text-xs text-encre-700">
                        <input type="checkbox" name="confirmation" value="1" required class="size-4 accent-red-600"> Je confirme la suppression
                    </label>
                    <button type="submit" name="action" value="supprimer"
                            class="mt-3 inline-flex w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-red-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-red-700">
                        Supprimer l’actualité
                    </button>
                </form>
            <?php endif; ?>
        </aside>
    </div>
</main>

<?= finPageAgent() ?>
<script src="assets/js/actualite_agent.js?v=<?= @filemtime(__DIR__ . '/assets/js/actualite_agent.js') ?>" defer></script>
<script src="assets/js/redaction_ia.js?v=<?= @filemtime(__DIR__ . '/assets/js/redaction_ia.js') ?>" defer></script>
</body>
</html>

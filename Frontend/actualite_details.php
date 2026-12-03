<?php
/* =========================================================
   Une actualité de la mairie (page publique)
   ---------------------------------------------------------
   Visible si elle est publiée et que sa date est passée
   (sinon : page « introuvable », sans dire si elle existe).
   APERÇU : un agent qui a le droit de publier les actualités
   voit aussi un brouillon ou une actualité programmée, avec un
   bandeau qui le signale (lien « Aperçu » du portail agent).
   ========================================================= */
session_set_cookie_params([
    'httponly' => true,
    'secure'   => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
    'samesite' => 'Strict'
]);
session_start();

require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Fonctions/gabarit_public.php';
require_once __DIR__ . '/../Backend/Fonctions/icones.php';
require_once __DIR__ . '/../Backend/Fonctions/actualites.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$actu = null;
$apercu = false;
if ($id) {
    try {
        $stmt = $pdo->prepare("SELECT *, (" . CONDITION_ACTUALITE_PUBLIQUE . ") AS visible FROM news WHERE id = ?");
        $stmt->execute([$id]);
        $actu = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (PDOException $e) {
        error_log('actualite_details : lecture impossible');
    }
    if ($actu && !$actu['visible']) {
        // Pas encore visible : seulement pour un agent qui gère les actualités (droits relus en base)
        if (!empty($_SESSION['agent_id'])) {
            require_once __DIR__ . '/../Backend/Middleware/permissions.php';
            rafraichir_droits_agent();
            $apercu = peut('publier_actualites');
        }
        if (!$apercu) {
            $actu = null;
        }
    }
}
if (!$actu) {
    http_response_code(404);
} else {
    $image = imageActualite($actu['image']);
    // Les 3 autres actualités les plus récentes
    $autres = array_values(array_filter(actualitesPubliques($pdo, 4), fn ($a) => (int) $a['id'] !== (int) $actu['id']));
    $autres = array_slice($autres, 0, 3);
}

function e(?string $texte): string
{
    return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $actu ? e($actu['titre']) . ' - ' : 'Actualité introuvable - ' ?>Mairie de <?= nomCommune() ?></title>
    <?php if ($apercu): ?><meta name="robots" content="noindex"><?php endif; ?>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= @filemtime(__DIR__ . '/assets/css/style.css') ?>">
    <?= feuillesGabarit() ?>
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self';
                   img-src 'self' data:;
                   style-src 'self' 'unsafe-inline';
                   script-src 'self';
                   object-src 'none';
                   base-uri 'self';
                   frame-ancestors 'none';">
</head>
<body>
<div class="page-wrapper">

    <?= enTetePublic('actualites') ?>

    <main id="content_portail_citoyen" class="page-detail">
        <div class="mx-auto max-w-3xl text-left">

            <a href="Actualités.php" class="-ml-2 inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-sm font-semibold text-slate-600 no-underline transition hover:bg-white hover:text-[#003b8e]">
                <?= icone('fleche-gauche') ?> Toutes les actualités
            </a>

            <?php if (!$actu): ?>
                <div class="mt-4 rounded-3xl bg-white p-8 text-center shadow-sm ring-1 ring-slate-900/5">
                    <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-slate-100 text-2xl text-slate-400"><?= icone('megaphone') ?></span>
                    <h1 class="m-0 mt-4 text-xl font-extrabold text-slate-900">Actualité introuvable</h1>
                    <p class="m-0 mt-2 text-sm text-slate-500">Cette actualité n’existe pas ou n’est plus publiée.</p>
                    <a href="Actualités.php" class="mt-5 inline-flex items-center gap-2 rounded-full bg-[#003b8e] px-5 py-2.5 text-sm font-semibold text-white no-underline hover:bg-[#002a66]">Voir les actualités</a>
                </div>
            <?php else: ?>

                <?php if ($apercu): ?>
                    <p class="m-0 mt-4 flex items-start gap-2 rounded-2xl bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 ring-1 ring-amber-600/20" role="status">
                        <?= icone('oeil', 'mt-0.5') ?>
                        <span>Aperçu réservé aux agents : <?= $actu['statut'] === 'publie'
                            ? 'cette actualité est programmée et sera visible le ' . e(dateActualite($actu['date_publication'])) . ' à ' . date('H\hi', strtotime($actu['date_publication'])) . '.'
                            : 'ce brouillon n’est pas visible des citoyens.' ?></span>
                    </p>
                <?php endif; ?>

                <article class="mt-4 overflow-hidden rounded-3xl bg-white shadow-sm ring-1 ring-slate-900/5">
                    <?php if ($image): ?>
                        <figure class="m-0">
                            <img src="<?= e($image) ?>" alt="<?= e($actu['image_alt'] ?? '') ?>" class="block max-h-[28rem] w-full object-cover">
                            <?php if (!empty($actu['credit_image'])): ?>
                                <figcaption class="px-5 pt-2 text-right text-xs text-slate-400 sm:px-8">Photo : <?= e($actu['credit_image']) ?></figcaption>
                            <?php endif; ?>
                        </figure>
                    <?php else: ?>
                        <div class="h-2 bg-gradient-to-r from-[#003b8e] to-indigo-600" aria-hidden="true"></div>
                    <?php endif; ?>

                    <div class="p-5 sm:p-8">
                        <p class="m-0 flex flex-wrap items-center gap-2 text-sm text-slate-500">
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-[#e6eef9] px-3 py-1 font-semibold text-[#003b8e]"><?= icone('megaphone') ?> Actualité</span>
                            <time datetime="<?= e(date('Y-m-d', strtotime($actu['date_publication']))) ?>">Publiée le <?= e(dateActualite($actu['date_publication'])) ?></time>
                        </p>
                        <h1 class="m-0 mt-3 text-2xl leading-tight font-extrabold tracking-tight text-slate-900 sm:text-3xl"><?= e($actu['titre']) ?></h1>
                        <p class="m-0 mt-3 text-base font-medium text-slate-700 sm:text-lg"><?= e($actu['resume']) ?></p>

                        <div class="mt-6 grid gap-4 border-t border-slate-100 pt-6 text-base leading-relaxed text-slate-700">
                            <?= paragraphesActualite($actu['contenu'], 'm-0') ?>
                        </div>
                    </div>
                </article>

                <?php if ($autres): ?>
                    <section class="mt-8" aria-labelledby="titre-autres">
                        <h2 id="titre-autres" class="m-0 mb-3 text-lg font-bold text-slate-900">À lire aussi</h2>
                        <ul class="m-0 grid list-none gap-3 p-0 sm:grid-cols-3">
                            <?php foreach ($autres as $a): ?>
                                <li>
                                    <a href="actualite_details.php?id=<?= (int) $a['id'] ?>"
                                       class="group flex h-full flex-col gap-1 rounded-2xl bg-white p-4 no-underline shadow-sm ring-1 ring-slate-900/5 transition hover:shadow-md">
                                        <span class="text-xs text-slate-500"><?= e(dateActualite($a['date_publication'])) ?></span>
                                        <span class="line-clamp-3 text-sm font-bold text-slate-900 group-hover:text-[#003b8e]"><?= e($a['titre']) ?></span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </section>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </main>

</div>

<?= piedDePage() ?>

</body>
</html>

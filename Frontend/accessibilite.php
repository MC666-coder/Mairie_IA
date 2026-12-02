<?php
/* =========================================================
   DÉCLARATION D'ACCESSIBILITÉ (page publique, obligatoire pour une
   commune : article 47 de la loi n° 2005-102 du 11 février 2005, RGAA)
   ---------------------------------------------------------
   Honnête : tant qu'aucun audit RGAA n'a été fait, le site est
   déclaré « non conforme » (formule officielle). Après un audit,
   mettre à jour l'état, le taux de conformité et la date.
   ========================================================= */
session_set_cookie_params([
    'httponly' => true,
    'secure'   => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
    'samesite' => 'Strict'
]);
session_start();

require_once __DIR__ . '/../Backend/Config/app.php';
require_once __DIR__ . '/../Backend/Fonctions/gabarit_public.php';

function e(?string $texte): string
{
    return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8');
}

/** Ce qui est déjà fait pour l'accessibilité (vérifiable dans le code du site). */
$efforts = [
    'Pages en français déclarées comme telles, titres de page explicites, titres de sections hiérarchisés.',
    'Chaque champ de formulaire a une étiquette ; les erreurs sont écrites en clair, pas seulement en couleur.',
    'L’information n’est jamais donnée par la couleur seule : badges et statuts ont toujours une icône et un texte.',
    'Couleurs choisies pour un contraste suffisant entre le texte et le fond.',
    'Navigation possible au clavier, focus visible, menus et fenêtres qui se ferment avec la touche Échap.',
    'Mise en page adaptée aux téléphones et au zoom du navigateur.',
    'L’agenda propose, à côté du calendrier, une liste des prochains événements.',
];

/** Contenus dont l'accessibilité n'est pas encore garantie. */
$limites = [
    'Le calendrier mensuel de l’agenda (utilisez la liste « À venir » à côté, ou la page de chaque événement).',
    'Le jeu d’énigmes du patrimoine.',
    'L’assistant d’accueil (fenêtre de discussion) avec un lecteur d’écran.',
    'Les documents (PDF, images) envoyés par les citoyens ou par la mairie, qui peuvent ne pas être accessibles.',
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accessibilité - Commune de <?= e(NOM_COMMUNE) ?></title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= @filemtime(__DIR__ . '/assets/css/style.css') ?>">
    <?= feuillesGabarit() ?>
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline';
                   script-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'none';">
</head>
<body>
<div class="page-wrapper">

    <?= enTetePublic('') ?>

    <main id="content_portail_citoyen" class="page-detail">
        <article class="mx-auto max-w-3xl text-left">
            <?= navigationLegale('accessibilite') ?>
            <div class="mb-6 overflow-hidden rounded-3xl bg-gradient-to-br from-[#003b8e] via-[#1e3a9e] to-indigo-600 p-6 text-white shadow-lg sm:p-8">
                <p class="m-0 text-sm font-medium text-blue-100">Informations légales</p>
                <h1 class="m-0 mt-1 text-2xl font-extrabold tracking-tight text-white sm:text-3xl">Déclaration d’accessibilité</h1>
                <p class="m-0 mt-2 text-sm text-blue-100 sm:text-base">Un site utilisable par tous, y compris les personnes en situation de handicap.</p>
            </div>

            <section class="rounded-3xl bg-white p-5 shadow-sm ring-1 ring-slate-900/5 sm:p-7">
                <p class="m-0 text-sm leading-relaxed text-slate-700">
                    La <strong>mairie de <?= e(NOM_COMMUNE) ?></strong> s’engage à rendre son site internet accessible,
                    conformément à l’article 47 de la loi n° 2005-102 du 11 février 2005.
                    Cette déclaration s’applique au site de la commune et à l’espace citoyen.
                </p>

                <h2 class="m-0 mt-7 text-lg font-bold text-slate-900">État de conformité</h2>
                <p class="mt-2 rounded-2xl bg-amber-50 p-4 text-sm leading-relaxed text-amber-900 ring-1 ring-amber-600/20">
                    Le site est <strong>non conforme</strong> au référentiel général d’amélioration de l’accessibilité (RGAA 4.1) :
                    il n’a pas encore fait l’objet d’un audit de conformité. Un audit sera réalisé avant la mise en service officielle.
                </p>

                <h2 class="m-0 mt-7 text-lg font-bold text-slate-900">Ce qui est déjà fait</h2>
                <ul class="mt-2 grid gap-1.5 pl-5 text-sm leading-relaxed text-slate-700">
                    <?php foreach ($efforts as $effort): ?><li><?= e($effort) ?></li><?php endforeach; ?>
                </ul>

                <h2 class="m-0 mt-7 text-lg font-bold text-slate-900">Contenus dont l’accessibilité n’est pas encore garantie</h2>
                <ul class="mt-2 grid gap-1.5 pl-5 text-sm leading-relaxed text-slate-700">
                    <?php foreach ($limites as $limite): ?><li><?= e($limite) ?></li><?php endforeach; ?>
                </ul>
                <p class="mt-2 text-sm text-slate-700">Pour toutes ces démarches, vous pouvez aussi contacter la mairie, qui vous aidera ou vous transmettra l’information sous une autre forme.</p>

                <h2 class="m-0 mt-7 text-lg font-bold text-slate-900">Technologies utilisées</h2>
                <p class="mt-2 text-sm text-slate-700">HTML, CSS, JavaScript.</p>

                <h2 class="m-0 mt-7 text-lg font-bold text-slate-900">Signaler une difficulté</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-700">
                    Si vous n’arrivez pas à accéder à un contenu ou à un service, contactez la mairie pour être orienté vers une solution
                    ou obtenir le contenu sous une autre forme :
                </p>
                <ul class="mt-2 grid gap-1 pl-5 text-sm text-slate-700">
                    <li>E-mail : <a href="mailto:<?= e(MAIRIE_EMAIL) ?>" class="font-semibold text-[#003b8e]"><?= e(MAIRIE_EMAIL) ?></a></li>
                    <li>Téléphone : <?= e(MAIRIE_TELEPHONE) ?></li>
                    <li>Adresse : <?= e(MAIRIE_ADRESSE) ?></li>
                </ul>

                <h2 class="m-0 mt-7 text-lg font-bold text-slate-900">Voies de recours</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-700">
                    Si vous avez signalé un défaut d’accessibilité qui vous empêche d’accéder à un contenu ou à un service
                    et que vous n’avez pas obtenu de réponse satisfaisante, vous pouvez saisir le <strong>Défenseur des droits</strong> :
                </p>
                <ul class="mt-2 grid gap-1 pl-5 text-sm text-slate-700">
                    <li>par le <a href="https://formulaire.defenseurdesdroits.fr/" class="font-semibold text-[#003b8e]" rel="noopener">formulaire en ligne</a> ;</li>
                    <li>en contactant le <a href="https://www.defenseurdesdroits.fr/carte-des-delegues" class="font-semibold text-[#003b8e]" rel="noopener">délégué de votre région</a> ;</li>
                    <li>par téléphone : 09 69 39 00 00 ;</li>
                    <li>par courrier, gratuitement et sans timbre : Défenseur des droits, Libre réponse 71120, 75342 Paris CEDEX 07.</li>
                </ul>

                <p class="m-0 mt-7 text-xs text-slate-500">Déclaration établie le <?= e(date('d/m/Y', @filemtime(__FILE__) ?: time())) ?>.</p>
            </section>
        </article>
    </main>
</div>

<?= piedDePage() ?>

</body>
</html>

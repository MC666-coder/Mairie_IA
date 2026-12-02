<?php
/* =========================================================
   MENTIONS LÉGALES (page publique, obligatoire : loi LCEN, art. 6)
   ---------------------------------------------------------
   Éditeur, directeur de la publication, hébergeur, propriété
   intellectuelle, crédits. Coordonnées lues dans .env :
   NOM_COMMUNE, MAIRIE_ADRESSE / _TELEPHONE / _EMAIL,
   DIRECTEUR_PUBLICATION, HEBERGEUR_NOM / _ADRESSE / _TELEPHONE.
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

/** Logiciels libres utilisés par le site : nom => [usage, licence]. */
$credits = [
    'Tailwind CSS' => ['mise en forme des pages', 'MIT'],
    'FullCalendar' => ['calendrier de l’agenda', 'MIT'],
    'React'        => ['jeu d’énigmes du patrimoine', 'MIT'],
    'Lucide'       => ['icônes', 'ISC'],
    'PHP dotenv'   => ['réglages du site', 'BSD-3-Clause'],
    'MapLibre GL'  => ['carte des travaux', 'BSD-3-Clause'],
    'OpenFreeMap, OpenMapTiles et OpenStreetMap' => ['fond de la carte des travaux (© contributeurs OpenStreetMap)', 'ODbL et BSD/CC-BY'],
    'Naolib – Nantes Métropole' => ['lignes et arrêts de transport (données ouvertes)', 'ODbL'],
];

/* Photos du jeu du patrimoine : auteur et licence lus dans la table enigmes
   (une seule source : ce qui s'affiche sous la photo dans le jeu). */
require_once __DIR__ . '/../Backend/Config/db.php';
$photos = [];
try {
    $photos = $pdo->query("SELECT titre, credit_image FROM enigmes
                           WHERE actif = 1 AND image IS NOT NULL AND credit_image IS NOT NULL
                           ORDER BY ordre")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('mentions-legales : crédits photos illisibles');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mentions légales - Mairie de <?= e(NOM_COMMUNE) ?></title>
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
            <?= navigationLegale('mentions') ?>
            <div class="mb-6 overflow-hidden rounded-3xl bg-gradient-to-br from-[#003b8e] via-[#1e3a9e] to-indigo-600 p-6 text-white shadow-lg sm:p-8">
                <p class="m-0 text-sm font-medium text-blue-100">Informations légales</p>
                <h1 class="m-0 mt-1 text-2xl font-extrabold tracking-tight text-white sm:text-3xl">Mentions légales</h1>
                <p class="m-0 mt-2 text-sm text-blue-100 sm:text-base">Qui publie ce site, qui l’héberge, et dans quelles conditions l’utiliser.</p>
            </div>

            <section class="rounded-3xl bg-white p-5 shadow-sm ring-1 ring-slate-900/5 sm:p-7">
                <!-- Le site porte le nom d'une vraie ville : il doit dire clairement qu'il n'est pas officiel -->
                <p class="m-0 mb-6 rounded-2xl bg-amber-50 p-4 text-sm leading-relaxed text-amber-900 ring-1 ring-amber-600/20">
                    <strong>Site de démonstration.</strong> Ce site est un projet de démonstration : il n’est pas le site officiel
                    de la ville de <?= e(NOM_COMMUNE) ?> et n’est affilié ni à sa mairie ni à ses services.
                    Les coordonnées, actualités et événements affichés sont fictifs.
                    Pour vos démarches officielles, adressez-vous directement à votre mairie.
                </p>

                <h2 class="m-0 text-lg font-bold text-slate-900">Éditeur du site</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-700">
                    <strong>Mairie de <?= e(NOM_COMMUNE) ?></strong><br>
                    <?= e(MAIRIE_ADRESSE) ?><br>
                    Téléphone : <?= e(MAIRIE_TELEPHONE) ?> · E-mail :
                    <a href="mailto:<?= e(MAIRIE_EMAIL) ?>" class="font-semibold text-[#003b8e]"><?= e(MAIRIE_EMAIL) ?></a>
                </p>

                <h2 class="m-0 mt-7 text-lg font-bold text-slate-900">Directeur de la publication</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-700"><?= e(DIRECTEUR_PUBLICATION) ?>.</p>

                <h2 class="m-0 mt-7 text-lg font-bold text-slate-900">Hébergeur</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-700">
                    <strong><?= e(HEBERGEUR_NOM) ?></strong><br>
                    <?= e(HEBERGEUR_ADRESSE) ?>
                    <?php if (HEBERGEUR_TELEPHONE !== ''): ?><br>Téléphone : <?= e(HEBERGEUR_TELEPHONE) ?><?php endif; ?>
                </p>

                <h2 class="m-0 mt-7 text-lg font-bold text-slate-900">Données personnelles</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-700">
                    La façon dont la mairie utilise vos données et vos droits sont expliqués dans la
                    <a href="politique-confidentialite.php" class="font-semibold text-[#003b8e]">politique de confidentialité</a>.
                    Vous pouvez télécharger vos données ou demander leur effacement depuis
                    <a href="mes_donnees.php" class="font-semibold text-[#003b8e]">Mes données</a>.
                </p>

                <h2 class="m-0 mt-7 text-lg font-bold text-slate-900">Propriété intellectuelle</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-700">
                    Les textes, images et logos publiés par la mairie sur ce site lui appartiennent ou sont utilisés avec autorisation.
                    Les informations publiques (actualités, agenda, horaires) peuvent être reprises en citant la source
                    « Mairie de <?= e(NOM_COMMUNE) ?> » et la date de consultation, sans en déformer le sens.
                    Toute autre reproduction demande l’accord préalable de la mairie.
                </p>

                <h2 class="m-0 mt-7 text-lg font-bold text-slate-900">Crédits</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-700">Le site utilise les logiciels libres suivants, que nous remercions :</p>
                <ul class="mt-2 grid gap-1 pl-5 text-sm text-slate-700">
                    <?php foreach ($credits as $nom => [$usage, $licence]): ?>
                        <li><strong><?= e($nom) ?></strong> — <?= e($usage) ?> (licence <?= e($licence) ?>)</li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($photos): ?>
                    <p class="mt-3 text-sm leading-relaxed text-slate-700">Photos du jeu du patrimoine, sous licence libre (<a href="https://commons.wikimedia.org/" class="font-semibold text-[#003b8e]" rel="noopener">Wikimedia Commons</a>), dans une version réduite :</p>
                    <ul class="mt-2 grid gap-1 pl-5 text-sm text-slate-700">
                        <?php foreach ($photos as $photo): ?>
                            <li><strong><?= e($photo['titre']) ?></strong> — <?= e($photo['credit_image']) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <h2 class="m-0 mt-7 text-lg font-bold text-slate-900">Liens vers d’autres sites</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-700">
                    Les liens vers des sites extérieurs (service-public.fr, CNIL…) sont donnés pour vous aider.
                    La mairie ne contrôle pas leur contenu et n’en est pas responsable.
                </p>

                <h2 class="m-0 mt-7 text-lg font-bold text-slate-900">Responsabilité</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-700">
                    La mairie veille à l’exactitude des informations publiées, mais elles peuvent contenir des erreurs ou ne pas être à jour.
                    Pour une démarche importante, vérifiez auprès de la mairie. L’assistant d’accueil (intelligence artificielle)
                    oriente et aide à préparer les demandes : ses réponses ne valent pas décision de la mairie.
                </p>

                <h2 class="m-0 mt-7 text-lg font-bold text-slate-900">Accessibilité</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-700">
                    L’état d’accessibilité du site et les moyens de signaler une difficulté sont décrits dans la
                    <a href="accessibilite.php" class="font-semibold text-[#003b8e]">déclaration d’accessibilité</a>.
                </p>

                <p class="m-0 mt-7 text-xs text-slate-500">Dernière mise à jour : <?= e(date('d/m/Y', @filemtime(__FILE__) ?: time())) ?></p>
            </section>
        </article>
    </main>
</div>

<?= piedDePage() ?>

</body>
</html>

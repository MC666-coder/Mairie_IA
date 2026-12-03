<?php
/* =========================================================
   POLITIQUE DE CONFIDENTIALITÉ (page publique, obligatoire)
   ---------------------------------------------------------
   Décrit ce que fait VRAIMENT le site : données collectées, pourquoi,
   qui les voit, combien de temps, droits du citoyen et comment les
   exercer (page « Mes données » ou e-mail du référent RGPD).
   Coordonnées : .env (NOM_COMMUNE, MAIRIE_ADRESSE, DPO_EMAIL).
   Si le site change (nouvelle donnée, nouveau prestataire), mettre
   cette page à jour.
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

/** Un traitement : [titre, données, finalité, base légale, durée]. */
$traitements = [
    ['Votre compte citoyen',
     'Nom, prénom, adresse e-mail, téléphone (facultatif), mot de passe (enregistré chiffré, jamais lisible).',
     'Vous identifier et vous permettre de suivre vos démarches en ligne.',
     'Mission d’intérêt public de la commune (art. 6.1.e du RGPD).',
     'Tant que vous utilisez votre compte. Vous pouvez en demander l’effacement à tout moment.'],
    ['Vos demandes et échanges avec la mairie',
     'Le contenu de vos demandes, vos messages avec les agents, les documents que vous envoyez ou recevez.',
     'Traiter vos démarches et vous répondre.',
     'Mission d’intérêt public de la commune (art. 6.1.e du RGPD).',
     'Le temps du traitement, puis la durée de conservation des documents administratifs fixée par les règles des archives publiques. Après effacement de votre compte, elles sont gardées sans votre nom.'],
    ['Les notifications de suivi',
     'Le numéro de votre demande et un court message (« prise en charge », « transmise au service… », « nouveau message »), sans le contenu de votre dossier. Un e-mail court vous prévient aussi des étapes importantes.',
     'Vous tenir informé de l’avancement de vos demandes.',
     'Mission d’intérêt public de la commune (art. 6.1.e du RGPD).',
     '6 mois, puis elles sont effacées automatiquement (et tout de suite si votre compte est effacé).'],
    ['L’assistant d’accueil (intelligence artificielle)',
     'Les messages que vous écrivez à l’assistant.',
     'Vous orienter et préparer votre demande. Vos échanges avec l’assistant ne sont pas enregistrés : seule la demande que vous confirmez est conservée.',
     'Mission d’intérêt public de la commune (art. 6.1.e du RGPD).',
     'Aucune conservation par la mairie (le temps de la conversation seulement).'],
    ['La newsletter',
     'Nom et adresse e-mail, date de confirmation de l’inscription.',
     'Vous envoyer les informations de la commune. Vous confirmez votre inscription par un lien reçu par e-mail : personne ne peut inscrire votre adresse à votre place.',
     'Votre consentement (art. 6.1.a du RGPD).',
     'Jusqu’à votre désinscription (lien « Se désinscrire » dans chaque lettre), qui efface votre nom et votre adresse. Une inscription jamais confirmée est effacée au bout de 30 jours.'],
    ['Le jeu d’énigmes du patrimoine',
     'Votre pseudo et vos scores.',
     'Faire fonctionner le jeu et son classement.',
     'Votre consentement, en choisissant de jouer (art. 6.1.a du RGPD).',
     'Tant que vous gardez votre compte.'],
    ['La sécurité du service',
     'Journaux techniques (date, action, numéro de compte) : jamais de mot de passe ni d’adresse e-mail.',
     'Détecter les accès anormaux et savoir qui a fait quoi dans le portail des agents.',
     'Obligation de sécurité des données (art. 32 du RGPD).',
     'Le temps nécessaire à la sécurité du service.'],
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Politique de confidentialité - Mairie de <?= e(NOM_COMMUNE) ?></title>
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
            <?= navigationLegale('confidentialite') ?>
            <div class="mb-6 overflow-hidden rounded-3xl bg-gradient-to-br from-[#003b8e] via-[#1e3a9e] to-indigo-600 p-6 text-white shadow-lg sm:p-8">
                <p class="m-0 text-sm font-medium text-blue-100">Vos données personnelles</p>
                <h1 class="m-0 mt-1 text-2xl font-extrabold tracking-tight text-white sm:text-3xl">Politique de confidentialité</h1>
                <p class="m-0 mt-2 text-sm text-blue-100 sm:text-base">Ce que la mairie fait de vos données, et vos droits.</p>
            </div>

            <section class="rounded-3xl bg-white p-5 shadow-sm ring-1 ring-slate-900/5 sm:p-7">
                <h2 class="m-0 text-lg font-bold text-slate-900">Qui est responsable de vos données ?</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-700">
                    La <strong>mairie de <?= e(NOM_COMMUNE) ?></strong>, <?= e(MAIRIE_ADRESSE) ?>.
                    Pour toute question sur vos données, écrivez au référent RGPD :
                    <a href="mailto:<?= e(DPO_EMAIL) ?>" class="font-semibold text-[#003b8e]"><?= e(DPO_EMAIL) ?></a>.
                </p>

                <h2 class="m-0 mt-7 text-lg font-bold text-slate-900">Quelles données, pourquoi, combien de temps ?</h2>
                <div class="mt-3 grid gap-3">
                    <?php foreach ($traitements as [$titre, $donnees, $finalite, $base, $duree]): ?>
                        <div class="rounded-2xl bg-slate-50 p-4 ring-1 ring-slate-900/5">
                            <h3 class="m-0 text-base font-bold text-slate-900"><?= e($titre) ?></h3>
                            <dl class="m-0 mt-2 grid gap-1.5 text-sm text-slate-700 sm:grid-cols-[140px_1fr]">
                                <dt class="font-semibold text-slate-500">Données</dt><dd class="m-0"><?= e($donnees) ?></dd>
                                <dt class="font-semibold text-slate-500">Pourquoi</dt><dd class="m-0"><?= e($finalite) ?></dd>
                                <dt class="font-semibold text-slate-500">Base légale</dt><dd class="m-0"><?= e($base) ?></dd>
                                <dt class="font-semibold text-slate-500">Durée</dt><dd class="m-0"><?= e($duree) ?></dd>
                            </dl>
                        </div>
                    <?php endforeach; ?>
                </div>

                <h2 class="m-0 mt-7 text-lg font-bold text-slate-900">Qui peut voir vos données ?</h2>
                <ul class="mt-2 grid gap-1.5 pl-5 text-sm leading-relaxed text-slate-700">
                    <li>Seuls les <strong>agents du service concerné</strong> par votre demande, leur responsable et la direction de la mairie. L’accueil ne voit que les nouvelles demandes, pour les orienter.</li>
                    <li>Les élus ne voient que des chiffres (nombre de demandes par service), jamais votre nom.</li>
                    <li>Les messages écrits à l’assistant d’accueil sont transmis, le temps de la réponse, à un <strong>prestataire d’intelligence artificielle</strong> (Google — Gemini, ou Anthropic — Claude, selon le réglage de la mairie), qui peut traiter les données hors de l’Union européenne. N’y écrivez pas d’informations sensibles (santé, numéro de sécurité sociale…).</li>
                    <li>La <strong>carte des travaux</strong> affiche un fond de carte fourni par <strong>OpenFreeMap</strong> : quand vous l’ouvrez, votre navigateur télécharge les images de la carte sur leurs serveurs, qui voient donc votre adresse IP (comme pour tout site visité). Aucune autre donnée ne leur est transmise, et la mairie ne sait pas quelles zones vous regardez.</li>
                    <li>Vos données ne sont <strong>jamais vendues</strong> ni utilisées pour de la publicité.</li>
                </ul>

                <h2 class="m-0 mt-7 text-lg font-bold text-slate-900">Cookies</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-700">
                    Le site utilise un seul cookie, <strong>indispensable</strong> pour rester connecté (cookie de session, supprimé à la fermeture du navigateur).
                    Aucun cookie de mesure d’audience ni de publicité : aucun consentement n’est donc demandé.
                </p>

                <h2 class="m-0 mt-7 text-lg font-bold text-slate-900">Vos droits</h2>
                <ul class="mt-2 grid gap-1.5 pl-5 text-sm leading-relaxed text-slate-700">
                    <li><strong>Accès et portabilité</strong> : obtenir une copie de vos données, dans un fichier réutilisable.</li>
                    <li><strong>Rectification</strong> : faire corriger une donnée inexacte.</li>
                    <li><strong>Effacement</strong> : faire supprimer votre compte et vos données. Les demandes déjà traitées sont des documents administratifs que la mairie doit conserver : elles sont alors gardées <strong>sans votre nom</strong>. Une demande encore en cours doit d’abord être terminée.</li>
                    <li><strong>Opposition et limitation</strong> : vous opposer à un traitement ou en demander la suspension, dans les cas prévus par la loi.</li>
                    <li><strong>Retrait du consentement</strong> (newsletter, jeu) : à tout moment.</li>
                </ul>
                <p class="mt-3 text-sm leading-relaxed text-slate-700">
                    <strong>Comment faire ?</strong> Connectez-vous et ouvrez
                    <a href="mes_donnees.php" class="font-semibold text-[#003b8e]">Mes données</a> pour télécharger vos données ou demander leur effacement,
                    ou écrivez à <a href="mailto:<?= e(DPO_EMAIL) ?>" class="font-semibold text-[#003b8e]"><?= e(DPO_EMAIL) ?></a>.
                    La mairie vous répond dans un délai d’<strong>un mois</strong>.
                    Si vous n’êtes pas satisfait de la réponse, vous pouvez saisir la
                    <a href="https://www.cnil.fr/fr/plaintes" class="font-semibold text-[#003b8e]" rel="noopener">CNIL</a>.
                </p>

                <h2 class="m-0 mt-7 text-lg font-bold text-slate-900">Sécurité</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-700">
                    Mots de passe chiffrés, accès des agents limités à leur service, journal des actions sensibles,
                    protection contre les attaques courantes du web (injections, faux formulaires).
                    Pour bloquer les robots qui essaient de deviner les mots de passe, chaque échec de connexion
                    est noté avec l’adresse IP et une empreinte illisible de l’adresse e-mail (jamais l’adresse elle-même) :
                    ces informations sont effacées au bout de 24 heures.
                </p>

                <p class="m-0 mt-7 text-xs text-slate-500">Dernière mise à jour : <?= e(date('d/m/Y', @filemtime(__FILE__) ?: time())) ?></p>
            </section>
        </article>
    </main>
</div>

<?= piedDePage() ?>
</body>
</html>

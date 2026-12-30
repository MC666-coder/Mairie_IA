<?php
/* ---------------------------------------
   Sécurisation session
---------------------------------------- */

session_set_cookie_params([
    'httponly' => true,
    'secure'   => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
    'samesite' => 'Strict'
]);
session_start();
require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Fonctions/gabarit_public.php';
require_once __DIR__ . '/../Backend/Fonctions/carte_profil.php';
require_once __DIR__ . '/../Backend/Fonctions/icones.php';
require_once __DIR__ . '/../Backend/Fonctions/demande_citoyen.php'; // natures, sujets, longueurs
require_once __DIR__ . '/../Backend/Middleware/auth.php';            // jeton_csrf() pour la proposition de l'IA



// Vérification connexion citoyen
// Pas connecté ou session expirée : retour à la connexion avec un message
require_once __DIR__ . '/../Backend/Fonctions/session_citoyen.php';
exigerCitoyen();

$citoyenId = (int) $_SESSION['citoyen_id'];

/* ---------------------------------------
   Récupération sécurisée du citoyen
---------------------------------------- */

$getCitoyen = $pdo->prepare("
    SELECT id, nom_citoyen, prenom_citoyen 
    FROM citoyens 
    WHERE id = ?
    LIMIT 1
");
$getCitoyen->execute([$citoyenId]);
$citoyen = $getCitoyen->fetch(PDO::FETCH_ASSOC);

if (!$citoyen) {
    http_response_code(404);
    die("Citoyen non trouvé.");
}

/* ---------------------------------------
   Sujets proposés (nature + service), groupés par nature
---------------------------------------- */

$sujets = sujetsDemande($pdo);
$sujetsParNature = [];
foreach ($sujets as $s) {
    if (isset(NATURES_DEMANDE[$s['type_code']])) {
        $sujetsParNature[$s['type_code']][] = $s;
    }
}

/* ---------------------------------------
   Erreur du traitement : message rouge et saisie conservée
   (déposés en session par traitement_nouvelle_demande.php, affichés une seule fois)
---------------------------------------- */

$erreurDemande = (string) ($_SESSION['erreur_demande'] ?? '');
$saisie = array_merge(
    ['sujet_id' => '', 'lieu' => '', 'message' => ''],
    array_map('strval', (array) ($_SESSION['saisie_demande'] ?? []))
);
unset($_SESSION['erreur_demande'], $_SESSION['saisie_demande']);

// Arrivée depuis la page Services (« Faire une demande ») : ce service est montré
// en premier dans les tuiles et signalé à l'IA (simple indice, le citoyen décide)
$servicePrefere = ctype_digit((string) ($_GET['service'] ?? '')) ? (int) $_GET['service'] : 0;
if (!in_array($servicePrefere, array_map('intval', array_column($sujets, 'service_id')), true)) {
    $servicePrefere = 0;
}

/* ---------------------------------------
   Génération du token CSRF
---------------------------------------- */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Créer une demande - Mairie de <?= nomCommune() ?></title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= @filemtime(__DIR__ . '/assets/css/style.css') ?>">
    <link rel="stylesheet" href="assets/css/carte_profil.css?v=<?= @filemtime(__DIR__ . '/assets/css/carte_profil.css') ?>">
    <?= feuillesGabarit() ?>

    <!-- Content Security Policy stricte -->
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self';
                   img-src 'self' data:;
                   style-src 'self' 'unsafe-inline';
                   script-src 'self';
                   object-src 'none';
                   base-uri 'self';
                   connect-src 'self';
">
    <!-- Jeton lu par nouvelle_demande.js pour la proposition de l'IA (en-tête X-CSRF-Token) -->
    <meta name="csrf-token" content="<?= htmlspecialchars(jeton_csrf(), ENT_QUOTES, 'UTF-8') ?>">
</head>

<body>
<div class="page-wrapper">

    <?= enTeteCitoyen('demande', $citoyen, (int) $citoyenId) ?>

    <main id="content_portail_citoyen" class="page-detail page-nouvelle-demande">

        <!-- Retour au tableau de bord -->
        <a href="Portail_citoyen.php"
           class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-sm font-semibold text-slate-600 no-underline transition hover:bg-white hover:text-[#003b8e]">
            <?= icone('fleche-gauche') ?> Mes demandes
        </a>

        <!-- En-tête (dégradé bleu nuit) -->
        <div class="mt-3 mb-6 overflow-hidden rounded-3xl bg-gradient-to-br from-[#003b8e] via-[#1e3a9e] to-indigo-600 p-6 text-left text-white shadow-lg sm:p-8">
            <p class="m-0 text-sm font-medium text-blue-100">Espace citoyen</p>
            <h1 class="m-0 mt-1 text-2xl font-extrabold tracking-tight text-white sm:text-3xl">Nouvelle demande</h1>
            <p class="m-0 mt-2 max-w-2xl text-sm text-blue-100 sm:text-base">
                Décrivez votre besoin avec vos mots : nous trouvons le bon service, vous vérifiez, et c’est envoyé.
                Un agent de la mairie vous répondra dans votre espace.
            </p>
        </div>

        <?php if ($erreurDemande !== ''): ?>
            <div id="erreur-demande" class="mb-6 flex items-start gap-2 rounded-2xl bg-red-50 px-4 py-3 text-left text-sm font-medium text-red-800 ring-1 ring-red-600/20" role="alert">
                <?= icone('croix', 'mt-0.5') ?> <?= htmlspecialchars($erreurDemande, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form id="form-nouvelle-demande" action="traitement_nouvelle_demande.php" method="POST" autocomplete="off"
              class="grid items-start gap-6 text-left lg:grid-cols-[minmax(0,1fr)_340px]">

            <!-- CSRF -->
            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

            <!-- COLONNE PRINCIPALE (nouvelle_demande.js : proposition de l'IA, tuiles, lieu) -->
            <div class="flex min-w-0 flex-col gap-8 rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-900/5 sm:p-6">

                <!-- 1. Description -->
                <div>
                    <label for="message" class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900">
                        <span class="grid size-7 place-items-center rounded-full bg-[#e6eef9] text-sm text-[#003b8e]">1</span>
                        Décrivez votre demande
                    </label>
                    <textarea id="message" name="message" rows="5" required minlength="<?= MESSAGE_MIN ?>" maxlength="<?= MESSAGE_MAX ?>" dir="auto"
                              aria-describedby="compteur-message"
                              class="w-full resize-y rounded-2xl border border-slate-300 bg-white px-4 py-3 text-sm text-slate-800 outline-none transition focus:border-[#003b8e] focus:ring-4 focus:ring-[#003b8e]/15"
                              placeholder="Ex. : Le lampadaire devant le 12 rue Kervégan est éteint depuis lundi."><?= htmlspecialchars($saisie['message'], ENT_QUOTES, 'UTF-8') ?></textarea>
                    <div class="mt-1 flex flex-wrap justify-between gap-2 text-xs text-slate-500">
                        <span>Au moins <?= MESSAGE_MIN ?> caractères. Précisez le lieu et la date si besoin.</span>
                        <span id="compteur-message" data-max="<?= MESSAGE_MAX ?>">0 / <?= MESSAGE_MAX ?></span>
                    </div>
                    <!-- Proposition de l'IA (masquée sans JavaScript : les tuiles restent affichées) -->
                    <div id="zone-analyse" class="mt-3 flex flex-wrap items-center gap-3" hidden>
                        <button type="button" id="analyser-demande" data-service-prefere="<?= $servicePrefere ?>"
                                class="inline-flex cursor-pointer items-center gap-2 rounded-full border-0 bg-[#003b8e] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:brightness-110 disabled:cursor-wait disabled:opacity-60">
                            <?= icone('fleche-droite') ?> <span>Continuer</span>
                        </button>
                        <button type="button" id="choisir-directement" class="cursor-pointer border-0 bg-transparent p-0 text-sm font-semibold text-[#003b8e] underline-offset-2 hover:underline">Je préfère choisir le sujet moi-même</button>
                    </div>
                    <p id="etat-analyse" class="m-0 mt-2 text-sm text-slate-600" role="status" aria-live="polite"></p>
                </div>

                <!-- « Nous avons compris » : proposition de l'IA, le citoyen valide -->
                <div id="compris" class="rounded-2xl bg-indigo-50 p-4 text-sm text-indigo-950 ring-1 ring-indigo-600/20" hidden>
                    <p class="m-0 flex items-start gap-2"><?= icone('assistant', 'mt-0.5 shrink-0') ?>
                        <span><strong>Nous avons compris :</strong> <span id="compris-texte"></span></span>
                    </p>
                    <div id="compris-boutons" class="mt-3 flex flex-wrap gap-2">
                        <button type="button" id="compris-oui" class="cursor-pointer rounded-full border-0 bg-[#003b8e] px-4 py-2 text-sm font-semibold text-white hover:brightness-110">C’est bien ça</button>
                        <button type="button" id="compris-non" class="cursor-pointer rounded-full border-0 bg-white px-4 py-2 text-sm font-semibold text-[#003b8e] ring-1 ring-[#003b8e]/30 hover:bg-[#e6eef9]">Choisir moi-même</button>
                    </div>
                    <p id="compris-valide" class="m-0 mt-2 text-xs text-indigo-900/80" hidden>✓ Sujet validé. <button type="button" id="compris-modifier" class="cursor-pointer border-0 bg-transparent p-0 text-xs font-semibold text-[#003b8e] underline">Modifier</button></p>
                </div>

                <!-- 2. Choix dans les tuiles (affiché sans JavaScript, ou sur « Choisir moi-même ») -->
                <fieldset id="choix-manuel" class="m-0 min-w-0 border-0 p-0">
                    <legend class="mb-3 flex items-center gap-2 p-0 text-lg font-bold text-slate-900">
                        <span class="grid size-7 place-items-center rounded-full bg-[#e6eef9] text-sm text-[#003b8e]">2</span>
                        Que souhaitez-vous faire ?
                    </legend>
                    <div id="tuiles-natures" class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        <?php foreach (NATURES_DEMANDE as $code => $n): if (empty($sujetsParNature[$code])) continue; ?>
                            <label class="tuile-choix flex cursor-pointer items-start gap-3 rounded-2xl bg-slate-50 p-3 ring-1 ring-slate-900/5 transition hover:bg-white hover:ring-[#003b8e]/30 has-[:checked]:bg-[#e6eef9] has-[:checked]:ring-2 has-[:checked]:ring-[#003b8e] has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-[#003b8e]">
                                <input type="radio" name="nature" value="<?= $code ?>" class="sr-only">
                                <span class="tuile-icone grid size-9 shrink-0 place-items-center rounded-xl bg-white text-lg text-[#003b8e] shadow-sm ring-1 ring-slate-900/5"><?= icone($n['icone']) ?></span>
                                <span>
                                    <span class="block text-sm font-bold text-slate-800"><?= $n['libelle'] ?></span>
                                    <span class="block text-xs text-slate-500"><?= $n['aide'] ?></span>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <p class="m-0 mt-6 mb-3 text-base font-bold text-slate-900">Quel sujet ?</p>
                    <?php foreach (NATURES_DEMANDE as $code => $n): if (empty($sujetsParNature[$code])) continue;
                        // Service venu de la page Services : ses sujets d'abord
                        usort($sujetsParNature[$code], fn ($a, $b) => ((int) $b['service_id'] === $servicePrefere) <=> ((int) $a['service_id'] === $servicePrefere)); ?>
                        <div class="groupe-sujets mb-4" data-groupe-nature="<?= $code ?>">
                            <p class="m-0 mb-2 text-xs font-semibold uppercase tracking-wider text-slate-500"><?= $n['libelle'] ?></p>
                            <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                                <?php foreach ($sujetsParNature[$code] as $sj): ?>
                                    <label class="tuile-choix flex cursor-pointer flex-col gap-0.5 rounded-2xl bg-slate-50 p-3 text-sm ring-1 ring-slate-900/5 transition hover:bg-white hover:ring-[#003b8e]/30 has-[:checked]:bg-[#e6eef9] has-[:checked]:ring-2 has-[:checked]:ring-[#003b8e] has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-[#003b8e]">
                                        <input type="radio" name="sujet_id" value="<?= (int) $sj['id'] ?>" class="sr-only"
                                               data-nature="<?= $code ?>" data-nature-libelle="<?= htmlspecialchars($n['libelle'], ENT_QUOTES, 'UTF-8') ?>"
                                               data-libelle="<?= htmlspecialchars($sj['libelle'], ENT_QUOTES, 'UTF-8') ?>"
                                               data-service="<?= htmlspecialchars($sj['nom_service'], ENT_QUOTES, 'UTF-8') ?>"
                                               data-lieu="<?= (int) $sj['avec_lieu'] ?>"
                                               <?= $saisie['sujet_id'] === (string) $sj['id'] ? 'checked' : '' ?>>
                                        <span class="font-bold text-slate-800"><?= htmlspecialchars($sj['libelle'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <span class="text-xs text-slate-500">Service <?= htmlspecialchars($sj['nom_service'], ENT_QUOTES, 'UTF-8') ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </fieldset>

                <!-- 3. Lieu (pour un signalement ; repris du texte par l'IA, à vérifier) -->
                <div id="zone-lieu">
                    <label for="lieu" class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900">
                        <span class="grid size-7 place-items-center rounded-full bg-[#e6eef9] text-sm text-[#003b8e]">3</span>
                        Où exactement ?
                    </label>
                    <input type="text" id="lieu" name="lieu" maxlength="<?= LIEU_MAX ?>" value="<?= htmlspecialchars($saisie['lieu'], ENT_QUOTES, 'UTF-8') ?>"
                           class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-3 text-sm text-slate-800 outline-none transition focus:border-[#003b8e] focus:ring-4 focus:ring-[#003b8e]/15"
                           placeholder="Adresse ou endroit précis (ex. 12 rue Kervégan, parc de Procé)">
                    <p id="aide-lieu" class="m-0 mt-1 text-xs text-slate-500">Demandé pour un problème à signaler ou des travaux.</p>
                </div>

                <!-- Signalement déjà connu (nouvelle_demande.js → Backend/chatbot/signalement_connu.php) -->
                <input type="hidden" name="moi_aussi" id="moi-aussi" value="">
                <section id="deja-connu" class="rounded-2xl bg-[#e6eef9] p-4 text-sm text-slate-800 ring-1 ring-[#003b8e]/20" aria-labelledby="connu-titre" tabindex="-1" hidden>
                    <div class="flex items-start gap-3">
                        <span class="mt-0.5 shrink-0 text-lg text-[#003b8e]"><?= icone('position') ?></span>
                        <div class="min-w-0 flex-1">
                            <p id="connu-titre" class="m-0 text-base font-bold break-words text-slate-900"></p>
                            <p id="connu-infos" class="m-0 mt-0.5 text-xs text-slate-600"></p>
                            <ol class="m-0 mt-3 flex list-none gap-2 p-0 text-xs" aria-label="Avancement">
                                <li data-etape="recu" class="flex-1 border-0 border-t-4 border-solid border-green-600 pt-1 font-semibold text-green-800">Reçu</li>
                                <li data-etape="charge" class="flex-1 border-0 border-t-4 border-solid border-slate-300 pt-1 text-slate-600">Pris en charge</li>
                                <li data-etape="resolu" class="flex-1 border-0 border-t-4 border-solid border-slate-300 pt-1 text-slate-600">Résolu</li>
                            </ol>
                        </div>
                    </div>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <button type="button" id="connu-moi-aussi" class="cursor-pointer rounded-full border-0 bg-[#003b8e] px-4 py-2 text-sm font-semibold text-white hover:brightness-110 disabled:cursor-wait disabled:opacity-60">Moi aussi, me prévenir</button>
                        <a id="connu-ma-demande" href="Portail_citoyen.php" class="rounded-full bg-[#003b8e] px-4 py-2 text-sm font-semibold text-white no-underline hover:brightness-110" hidden>Voir ma demande</a>
                        <button type="button" id="connu-autre" class="cursor-pointer rounded-full border-0 bg-white px-4 py-2 text-sm font-semibold text-[#003b8e] ring-1 ring-[#003b8e]/30 hover:bg-slate-50">C’est un autre problème</button>
                    </div>
                    <p id="connu-aide" class="m-0 mt-3 text-xs text-slate-600"></p>
                </section>
            </div>

            <!-- COLONNE DE DROITE : récapitulatif en direct (nouvelle_demande.js) -->
            <aside class="flex min-w-0 flex-col gap-4 lg:sticky lg:top-24" aria-label="Récapitulatif de la demande">
                <div class="rounded-3xl bg-white p-5 shadow-sm ring-1 ring-slate-900/5">
                    <h2 class="m-0 text-sm font-bold uppercase tracking-wider text-slate-500">Récapitulatif</h2>
                    <dl class="m-0 mt-4 grid gap-3 text-sm">
                        <div class="flex items-start gap-2">
                            <span class="mt-0.5 text-slate-400"><?= icone('conversation') ?></span>
                            <div><dt class="text-xs text-slate-500">Nature</dt>
                                <dd class="m-0 font-medium text-slate-800" data-recap="nature" data-vide="À préciser">À préciser</dd></div>
                        </div>
                        <div class="flex items-start gap-2">
                            <span class="mt-0.5 text-slate-400"><?= icone('loupe') ?></span>
                            <div><dt class="text-xs text-slate-500">Sujet</dt>
                                <dd class="m-0 font-medium text-slate-800" data-recap="sujet" data-vide="À préciser">À préciser</dd></div>
                        </div>
                        <div class="flex items-start gap-2">
                            <span class="mt-0.5 text-slate-400"><?= icone('mairie') ?></span>
                            <div><dt class="text-xs text-slate-500">Service</dt>
                                <dd class="m-0 font-medium text-slate-800" data-recap="service" data-vide="Choisi d’après le sujet">Choisi d’après le sujet</dd></div>
                        </div>
                        <div class="flex items-start gap-2" data-recap-ligne="lieu">
                            <span class="mt-0.5 text-slate-400"><?= icone('position') ?></span>
                            <div class="min-w-0"><dt class="text-xs text-slate-500">Lieu</dt>
                                <dd class="m-0 font-medium break-words text-slate-800" data-recap="lieu" data-vide="À préciser">À préciser</dd></div>
                        </div>
                        <div class="flex items-start gap-2">
                            <span class="mt-0.5 text-slate-400"><?= icone('stylo') ?></span>
                            <div class="min-w-0"><dt class="text-xs text-slate-500">Message</dt>
                                <dd class="m-0 line-clamp-4 font-medium break-words text-slate-800" data-recap="message" data-vide="Pas encore écrit">Pas encore écrit</dd></div>
                        </div>
                    </dl>

                    <!-- Champs restants (rempli par le JS) -->
                    <p id="recap-manquant" class="m-0 mt-4 rounded-2xl bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800 ring-1 ring-amber-600/20" hidden></p>

                    <button type="submit" id="envoyer-demande"
                            class="mt-5 inline-flex w-full cursor-pointer items-center justify-center gap-2 rounded-full border-0 bg-gradient-to-r from-[#003b8e] to-indigo-600 px-5 py-3 text-sm font-semibold text-white shadow-md transition hover:brightness-110 disabled:cursor-not-allowed disabled:opacity-60">
                        <?= icone('envoyer') ?> Envoyer la demande
                    </button>
                    <p class="m-0 mt-3 text-center text-xs text-slate-500">
                        La mairie fixe la priorité. Vous suivrez l’avancement dans « Mes demandes ».
                    </p>
                </div>
            </aside>
        </form>
    </main>

    <script src="assets/js/nouvelle_demande.js?v=<?= @filemtime(__DIR__ . '/assets/js/nouvelle_demande.js') ?>"></script>


</div>

<?= piedDePage() ?>

</body>
</html>

<?php
/* =========================================================
   MES DONNÉES (espace citoyen) — droits RGPD du citoyen
   ---------------------------------------------------------
   - voir ce que la mairie détient sur lui (en nombres) ;
   - télécharger une copie de ses données (accès, portabilité) ;
   - demander l'effacement : la demande va au référent RGPD de la
     mairie, qui y répond (dans un délai d'un mois).
   Actions : traitement_mes_donnees.php (POST + jeton CSRF).
   ========================================================= */
session_set_cookie_params([
    'httponly' => true,
    'secure'   => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
    'samesite' => 'Strict'
]);
session_start();

require_once __DIR__ . '/../Backend/Fonctions/icones.php';
require_once __DIR__ . '/../Backend/Fonctions/gabarit_public.php';
require_once __DIR__ . '/../Backend/Fonctions/session_citoyen.php';
$citoyenId = exigerCitoyen();

require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Middleware/auth.php'; // jeton_csrf()
require_once __DIR__ . '/../Backend/Fonctions/rgpd.php';

header('Cache-Control: no-store');

$citoyen = compteCitoyen($pdo, $citoyenId);
if (!$citoyen || $citoyen['anonymise_le'] !== null) {
    // Compte effacé entre-temps : la session n'a plus de sens
    session_unset();
    session_destroy();
    header('Location: connexion_citoyen.php');
    exit;
}

$resume    = resumeDonnees(donneesCitoyen($pdo, $citoyenId));
$enCours   = demandesNonTerminees($pdo, $citoyenId);
$attente   = demandeRgpdEnAttente($pdo, $citoyenId, 'effacement');
$stmt = $pdo->prepare("SELECT * FROM registre_rgpd WHERE citoyen_id = ? AND type = 'effacement' AND statut = 'refusee' ORDER BY id DESC LIMIT 1");
$stmt->execute([$citoyenId]);
$dernierRefus = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

$message = $_SESSION['mes_donnees_message'] ?? null;
unset($_SESSION['mes_donnees_message']);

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
    <title>Mes données - Portail citoyen</title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= @filemtime(__DIR__ . '/assets/css/style.css') ?>">
    <link rel="stylesheet" href="assets/css/carte_profil.css?v=<?= @filemtime(__DIR__ . '/assets/css/carte_profil.css') ?>">
    <?= feuillesGabarit() ?>
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline';
                   script-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none';">
</head>
<body>
<div class="page-wrapper">

    <?= enTeteCitoyen('donnees', $citoyen, $citoyenId) ?>

    <main id="content_portail_citoyen">
        <div class="mx-auto max-w-3xl text-left">
            <p class="m-0 text-sm font-medium text-slate-500">Portail citoyen</p>
            <h1 class="m-0 mt-1 text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">Mes données personnelles</h1>
            <p class="m-0 mt-1 text-sm text-slate-500">Vos droits sur vos données (RGPD). Pour en savoir plus : <a href="politique-confidentialite.php" class="font-semibold text-[#003b8e]">politique de confidentialité</a>.</p>

            <?php if ($message): ?>
                <div class="mt-5 rounded-2xl px-4 py-3 text-sm font-medium ring-1 <?= $message['type'] === 'erreur'
                        ? 'bg-red-50 text-red-800 ring-red-600/20' : 'bg-emerald-50 text-emerald-800 ring-emerald-600/20' ?>"
                     role="<?= $message['type'] === 'erreur' ? 'alert' : 'status' ?>"><?= e($message['texte']) ?></div>
            <?php endif; ?>

            <!-- Ce que la mairie détient -->
            <section class="mt-6 rounded-3xl bg-white p-5 shadow-sm ring-1 ring-slate-900/5 sm:p-6" aria-labelledby="titre-detenu">
                <h2 id="titre-detenu" class="m-0 text-lg font-bold text-slate-900">Ce que la mairie détient sur vous</h2>
                <ul class="m-0 mt-3 grid list-none gap-1 p-0 text-sm text-slate-700">
                    <li><strong>Votre compte :</strong> <?= e(trim($citoyen['prenom_citoyen'] . ' ' . $citoyen['nom_citoyen'])) ?>, <?= e($citoyen['email_citoyen']) ?><?= $citoyen['telephone_citoyen'] ? ', ' . e($citoyen['telephone_citoyen']) : '' ?></li>
                </ul>
                <dl class="m-0 mt-4 grid grid-cols-2 gap-2 sm:grid-cols-3">
                    <?php foreach ($resume as $libelle => $nombre): ?>
                        <div class="rounded-2xl bg-slate-50 p-3 ring-1 ring-slate-900/5">
                            <dt class="text-xs text-slate-500"><?= e($libelle) ?></dt>
                            <dd class="m-0 text-xl font-extrabold text-slate-900"><?= (int) $nombre ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
            </section>

            <!-- Copie des données -->
            <section class="mt-5 rounded-3xl bg-white p-5 shadow-sm ring-1 ring-slate-900/5 sm:p-6" aria-labelledby="titre-copie">
                <h2 id="titre-copie" class="m-0 text-lg font-bold text-slate-900">Télécharger mes données</h2>
                <p class="m-0 mt-1 text-sm text-slate-600">Un fichier avec votre compte, vos demandes, vos échanges avec la mairie, la liste de vos documents, vos notifications et vos scores au jeu.</p>
                <form method="POST" action="traitement_mes_donnees.php" class="m-0 mt-4">
                    <input type="hidden" name="csrf_token" value="<?= e(jeton_csrf()) ?>">
                    <input type="hidden" name="action" value="exporter">
                    <button type="submit" class="inline-flex cursor-pointer items-center gap-2 rounded-full border-0 bg-[#003b8e] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#002a66]">
                        <?= icone('envoyer') ?> Télécharger (fichier JSON)
                    </button>
                </form>
            </section>

            <!-- Effacement -->
            <section class="mt-5 rounded-3xl bg-white p-5 shadow-sm ring-1 ring-slate-900/5 sm:p-6" aria-labelledby="titre-effacement">
                <h2 id="titre-effacement" class="m-0 text-lg font-bold text-slate-900">Demander l’effacement de mes données</h2>
                <p class="m-0 mt-1 text-sm text-slate-600">
                    Votre compte, votre e-mail, votre téléphone et vos données annexes seront supprimés.
                    Vos demandes déjà traitées sont des documents administratifs : la mairie doit les conserver,
                    mais elles ne porteront plus votre nom.
                </p>

                <?php if ($attente): ?>
                    <p class="m-0 mt-4 rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-600/20">
                        Votre demande d’effacement du <?= e(date('d/m/Y', strtotime($attente['demandee_le']))) ?> est en cours d’examen.
                        La mairie vous répondra au plus tard le <?= e(date('d/m/Y', strtotime($attente['demandee_le'] . ' +1 month'))) ?>.
                    </p>
                <?php else: ?>
                    <?php if ($dernierRefus): ?>
                        <p class="m-0 mt-4 rounded-2xl bg-slate-50 px-4 py-3 text-sm text-slate-700 ring-1 ring-slate-900/5">
                            Votre dernière demande a été refusée le <?= e(date('d/m/Y', strtotime($dernierRefus['traitee_le']))) ?> : <?= e($dernierRefus['motif']) ?>
                        </p>
                    <?php endif; ?>
                    <?php if ($enCours > 0): ?>
                        <p class="m-0 mt-4 text-sm text-amber-800">Vous avez <?= $enCours ?> demande(s) en cours : la mairie pourra effacer vos données une fois ces demandes terminées.</p>
                    <?php endif; ?>
                    <form method="POST" action="traitement_mes_donnees.php" class="m-0 mt-4">
                        <input type="hidden" name="csrf_token" value="<?= e(jeton_csrf()) ?>">
                        <input type="hidden" name="action" value="effacement">
                        <label class="flex items-start gap-2 text-sm text-slate-700">
                            <input type="checkbox" name="confirmation" value="1" required class="mt-1 size-4">
                            Je demande l’effacement de mes données et je comprends que je ne pourrai plus me connecter ensuite.
                        </label>
                        <button type="submit" class="mt-3 inline-flex cursor-pointer items-center gap-2 rounded-full border border-red-300 bg-white px-5 py-2.5 text-sm font-semibold text-red-700 transition hover:bg-red-50">
                            <?= icone('croix') ?> Envoyer ma demande d’effacement
                        </button>
                    </form>
                <?php endif; ?>
            </section>
        </div>
    </main>
</div>

<?= piedDePage() ?>
</body>
</html>

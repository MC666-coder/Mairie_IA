<?php
/* =========================================================
   Détail d'un événement public de l'agenda
   ---------------------------------------------------------
   Seuls les événements publiés et visibles des citoyens sont affichés
   (sinon : page « introuvable », sans indiquer s'il existe).
   Style « bandeau de couleur + tuiles » : la couleur dépend du public
   visé (enfants, jeunes, familles…), toujours avec icône et texte.
   ========================================================= */
session_set_cookie_params([
    'httponly' => true,
    'secure'   => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
    'samesite' => 'Strict'
]);
session_start();

require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Config/app.php'; // NOM_COMMUNE (itinéraire)
require_once __DIR__ . '/../Backend/Fonctions/gabarit_public.php';
require_once __DIR__ . '/../Backend/Fonctions/evenements_publics.php';
require_once __DIR__ . '/../Backend/Fonctions/publics_evenement.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$evenement = null;
if ($id) {
    try {
        $evenement = evenementPublic($pdo, $id);
    } catch (PDOException $e) {
        error_log("evenement : lecture impossible");
    }
}
if (!$evenement) {
    http_response_code(404);
}

function e(?string $texte): string
{
    return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8');
}

if ($evenement) {
    $texte    = $evenement['version_longue'] ?: $evenement['description'];
    $debut    = strtotime($evenement['date_debut']);
    $fin      = strtotime($evenement['date_fin']);
    $memeJour = date('Y-m-d', $debut) === date('Y-m-d', $fin);
    $termine  = $fin < time();

    // Public visé : couleur de la bande et du badge (bleu de la mairie si non précisé)
    $public      = PUBLICS_EVENEMENT[(string) ($evenement['public_vise'] ?? '')] ?? null;
    $textePublic = textePublic($evenement);
    $bande       = $public[3] ?? 'bg-[#003b8e]';

    // Itinéraire : l'adresse (numéro et rue) si elle est connue, sinon le nom du lieu,
    // toujours suivi de la commune (ouvre l'application de cartes sur mobile)
    $lieu       = trim((string) ($evenement['lieu'] ?? ''));
    $adresse    = trim((string) ($evenement['adresse'] ?? ''));
    $itineraire = lienCarteEvenement($lieu, $adresse, NOM_COMMUNE);
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $evenement ? e($evenement['titre']) . ' - ' : 'Événement introuvable - ' ?>Agenda municipal</title>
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

    <?= enTetePublic('agenda') ?>

    <main id="content_portail_citoyen" class="page-detail page-agenda">
        <div class="mx-auto max-w-3xl text-left">

            <a href="agenda.php" class="-ml-2 inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-sm font-semibold text-slate-600 no-underline transition hover:bg-white hover:text-[#003b8e]">
                <?= icone('fleche-gauche') ?> Retour à l’agenda
            </a>

            <?php if (!$evenement): ?>
                <div class="mt-4 rounded-3xl bg-white p-8 text-center shadow-sm ring-1 ring-slate-900/5">
                    <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-slate-100 text-2xl text-slate-400"><?= icone('calendrier') ?></span>
                    <h1 class="m-0 mt-4 text-xl font-extrabold text-slate-900">Événement introuvable</h1>
                    <p class="m-0 mt-2 text-sm text-slate-500">Cet événement n’existe pas ou n’est plus publié.</p>
                    <a href="agenda.php" class="mt-5 inline-flex items-center gap-2 rounded-full bg-[#003b8e] px-5 py-2.5 text-sm font-semibold text-white no-underline hover:bg-[#002a66]">Voir l’agenda</a>
                </div>
            <?php else: ?>
                <article class="mt-4 overflow-hidden rounded-3xl bg-white shadow-sm ring-1 ring-slate-900/5">
                    <!-- Bande de la couleur du public visé -->
                    <div class="h-2 <?= $bande ?>" aria-hidden="true"></div>

                    <div class="p-5 sm:p-8">
                        <!-- Badges : public visé, service, événement passé -->
                        <div class="flex flex-wrap items-center gap-2">
                            <?php if ($public && $textePublic !== ''): ?>
                                <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-semibold ring-1 <?= $public[2] ?>">
                                    <?= icone($public[1]) ?> <?= e($textePublic) ?>
                                </span>
                            <?php elseif ($textePublic !== ''): ?>
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-3 py-1 text-sm font-semibold text-slate-700"><?= icone('groupe') ?> <?= e($textePublic) ?></span>
                            <?php endif; ?>
                            <?php if ($termine): ?>
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-3 py-1 text-sm font-semibold text-slate-600"><?= icone('horloge') ?> Événement terminé</span>
                            <?php endif; ?>
                        </div>

                        <h1 class="m-0 mt-3 text-2xl leading-tight font-extrabold tracking-tight text-slate-900 sm:text-3xl"><?= e($evenement['titre']) ?></h1>
                        <?php if (!empty($evenement['version_courte'])): ?>
                            <p class="m-0 mt-2 text-base text-slate-600"><?= e($evenement['version_courte']) ?></p>
                        <?php endif; ?>

                        <!-- Tuiles pratiques : quand, où, organisé par -->
                        <dl class="m-0 mt-6 grid gap-3 sm:grid-cols-3">
                            <div class="rounded-2xl bg-slate-50 p-4 ring-1 ring-slate-900/5">
                                <dt class="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider text-slate-500"><?= icone('calendrier') ?> Quand</dt>
                                <dd class="m-0 mt-1.5 text-sm font-semibold text-slate-900">
                                    <?php if ($memeJour): ?>
                                        <?= e(ucfirst(dateEvenement($evenement['date_debut'], false))) ?>
                                        <span class="block font-medium text-slate-600"><?= date('H\hi', $debut) ?> – <?= date('H\hi', $fin) ?></span>
                                    <?php else: ?>
                                        Du <?= e(dateEvenement($evenement['date_debut'])) ?>
                                        <span class="block font-medium text-slate-600">au <?= e(dateEvenement($evenement['date_fin'])) ?></span>
                                    <?php endif; ?>
                                </dd>
                            </div>
                            <?php if ($lieu !== '' || $adresse !== ''): ?>
                                <div class="rounded-2xl bg-slate-50 p-4 ring-1 ring-slate-900/5">
                                    <dt class="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider text-slate-500"><?= icone('position') ?> Où</dt>
                                    <dd class="m-0 mt-1.5 text-sm font-semibold text-slate-900">
                                        <?= e($lieu !== '' ? $lieu : $adresse) ?>
                                        <?php if ($lieu !== '' && $adresse !== ''): ?>
                                            <span class="block font-medium text-slate-600"><?= e($adresse) ?></span>
                                        <?php endif; ?>
                                    </dd>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($evenement['nom_service'])): ?>
                                <div class="rounded-2xl bg-slate-50 p-4 ring-1 ring-slate-900/5">
                                    <dt class="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider text-slate-500"><?= icone('mairie') ?> Organisé par</dt>
                                    <dd class="m-0 mt-1.5 text-sm font-semibold text-slate-900"><?= e($evenement['nom_service']) ?></dd>
                                </div>
                            <?php endif; ?>
                        </dl>

                        <!-- Description -->
                        <div class="mt-6 text-base leading-relaxed text-slate-700" dir="auto">
                            <?= nl2br(e($texte)) ?>
                        </div>

                        <!-- Actions -->
                        <?php if (!$termine || $itineraire !== ''): ?>
                            <div class="mt-7 flex flex-col gap-2 border-t border-slate-100 pt-6 sm:flex-row">
                                <?php if (!$termine): ?>
                                    <a href="evenement_ics.php?id=<?= (int) $evenement['id'] ?>"
                                       class="inline-flex items-center justify-center gap-2 rounded-full bg-[#003b8e] px-5 py-2.5 text-sm font-semibold text-white no-underline shadow-sm transition hover:bg-[#002a66]">
                                        <?= icone('calendrier') ?> Ajouter à mon agenda
                                    </a>
                                <?php endif; ?>
                                <?php if ($itineraire !== ''): ?>
                                    <a href="<?= e($itineraire) ?>" target="_blank" rel="noopener noreferrer"
                                       class="inline-flex items-center justify-center gap-2 rounded-full border border-slate-300 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 no-underline transition hover:border-[#003b8e] hover:text-[#003b8e]">
                                        <?= icone('position') ?> Itinéraire
                                        <span class="sr-only">(ouvre une carte dans un nouvel onglet)</span>
                                    </a>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endif; ?>
        </div>
    </main>

</div>

<?= piedDePage() ?>

</body>
</html>

<?php
/* =========================================================
   JOURNAL DE SÉCURITÉ (lecture seule, permission « rgpd »)
   ---------------------------------------------------------
   Affiche les dernières lignes des journaux écrits par
   journal_securite() (Agent-prenium/logs/). Ces journaux ne
   contiennent ni mot de passe ni adresse e-mail.
   Seuls les fichiers de la liste ci-dessous peuvent être lus.
   ========================================================= */
require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Middleware/permissions.php';
require_once __DIR__ . '/../Backend/Fonctions/gabarit_agent.php';

header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("Cache-Control: no-store");

$agent_id = exiger_agent();
exiger_permission('rgpd');

require_once __DIR__ . '/../Backend/Config/db.php';

$stmt = $pdo->prepare("
    SELECT a.nom AS nom_agent, a.prenom AS prenom_agent, a.role, a.niveau_acces, s.nom_service AS Nom_service
    FROM agents a LEFT JOIN services s ON a.service_id = s.id WHERE a.id = ?
");
$stmt->execute([$agent_id]);
$agent = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

/** Journaux consultables : clé (dans l'adresse) => [fichier, libellé]. */
const JOURNAUX = [
    'connexion'  => ['connexion.log',       'Connexions'],
    'droits'     => ['droits_agents.log',   'Droits des agents'],
    'creation'   => ['creation_agents.log', 'Création de comptes'],
    'activation' => ['activation.log',      'Activation de comptes'],
    'motdepasse' => ['reset_request.log',   'Mots de passe oubliés'],
    'rgpd'       => ['rgpd.log',            'RGPD'],
    'agenda'     => ['evenements.log',      'Agenda'],
    'delais'     => ['delais_services.log', 'Délais des services'],
];
const LIGNES_AFFICHEES = 200;

$cle = (string) ($_GET['journal'] ?? 'connexion');
if (!isset(JOURNAUX[$cle])) {
    $cle = 'connexion';
}
[$fichier, $libelle] = JOURNAUX[$cle];
$chemin = __DIR__ . '/logs/' . $fichier; // nom fixe : aucun chemin venant de l'adresse

/** Les N dernières lignes d'un fichier, la plus récente en premier. */
function dernieresLignes(string $chemin, int $n): array
{
    if (!is_file($chemin)) {
        return [];
    }
    $lignes = file($chemin, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    return array_reverse(array_slice($lignes, -$n));
}

$lignes = dernieresLignes($chemin, LIGNES_AFFICHEES);
$total  = is_file($chemin) ? count(file($chemin, FILE_SKIP_EMPTY_LINES) ?: []) : 0;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Journal de sécurité - Espace agent</title>
    <?= feuillesAgent() ?>
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline';
                   script-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self';
                   connect-src 'self' https://generativelanguage.googleapis.com;">
</head>
<body>

<?= debutPageAgent('journal', $agent) ?>

<main class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-10 lg:py-10">

    <h1 class="text-2xl font-extrabold tracking-tight text-encre-900 sm:text-3xl">Journal de sécurité</h1>
    <p class="mt-1 text-sm text-encre-500">Qui a fait quoi et quand dans le portail. Lecture seule ; aucun mot de passe ni e-mail n’y est écrit.</p>

    <nav class="-mx-4 mt-6 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0" aria-label="Choisir un journal">
        <?php foreach (JOURNAUX as $k => [, $nom]): $actif = $k === $cle; ?>
            <a href="journal_securite.php?journal=<?= $k ?>" <?= $actif ? 'aria-current="page"' : '' ?>
               class="shrink-0 rounded-full px-4 py-2 text-sm font-semibold whitespace-nowrap transition <?= $actif
                   ? 'bg-marque-600 text-white' : 'bg-white text-encre-600 ring-1 ring-encre-900/5 hover:bg-encre-50' ?>"><?= eAgent($nom) ?></a>
        <?php endforeach; ?>
    </nav>

    <section class="mt-4 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-encre-900/5" aria-label="<?= eAgent($libelle) ?>">
        <p class="border-b border-encre-100 px-5 py-3 text-sm text-encre-500">
            <strong class="text-encre-900"><?= eAgent($libelle) ?></strong> ·
            <?= $total > LIGNES_AFFICHEES ? LIGNES_AFFICHEES . ' dernières lignes sur ' . $total : $total . ' ligne' . ($total > 1 ? 's' : '') ?>, les plus récentes en premier
        </p>
        <?php if (!$lignes): ?>
            <p class="px-5 py-10 text-center text-sm text-encre-500">Ce journal est vide pour l’instant.</p>
        <?php else: ?>
            <ol class="divide-y divide-encre-100 font-mono text-xs">
                <?php foreach ($lignes as $ligne):
                    // Format écrit par journal_securite() : « AAAA-MM-JJ HH:MM:SS - message »
                    [$date, $texte] = str_contains($ligne, ' - ') ? explode(' - ', $ligne, 2) : ['', $ligne]; ?>
                    <li class="flex flex-col gap-1 px-5 py-2 sm:flex-row sm:gap-4">
                        <time class="shrink-0 text-encre-400"><?= eAgent($date) ?></time>
                        <span class="break-all text-encre-800"><?= eAgent($texte) ?></span>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>
</main>

<?= finPageAgent() ?>
</body>
</html>

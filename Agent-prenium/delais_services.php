<?php
/* =========================================================
   DÉLAIS DE TRAITEMENT DES SERVICES (portail agent)
   ---------------------------------------------------------
   La mairie règle elle-même le délai habituel de chaque service
   (services.delai_moyen, en jours). Il sert à :
     - l'échéance et l'alerte de retard sur la page d'une demande ;
     - la réponse proposée par l'IA aux citoyens (vrais délais) ;
     - l'assistant des citoyens (« délai moyen de traitement »).
   Droit : gerer_delais (administrateur, direction).
   Chaque modification est tracée dans logs/delais_services.log.
   ========================================================= */
require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Middleware/permissions.php';
require_once __DIR__ . '/../Backend/Fonctions/gabarit_agent.php';

header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");

$agent_id = exiger_agent();
exiger_permission('gerer_delais');

require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Config/app.php';               // journal_securite()
require_once __DIR__ . '/../Backend/Fonctions/delais_demandes.php';

$message = '';
$erreur = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifier_csrf();
    $saisis = is_array($_POST['delai'] ?? null) ? $_POST['delai'] : [];
    $actuels = $pdo->query("SELECT id, nom_service, delai_moyen FROM services")->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    $changements = [];
    foreach ($saisis as $id => $valeur) {
        $id = (int) $id;
        $valeur = trim((string) $valeur);
        if (!isset($actuels[$id])) {
            continue;
        }
        if ($valeur === '') {
            $nouveau = null;   // aucun délai annoncé pour ce service
        } elseif (ctype_digit($valeur) && (int) $valeur >= DELAI_SERVICE_MIN && (int) $valeur <= DELAI_SERVICE_MAX) {
            $nouveau = (int) $valeur;
        } else {
            $erreur = 'Délai de « ' . $actuels[$id]['nom_service'] . ' » invalide : un nombre de jours entre '
                . DELAI_SERVICE_MIN . ' et ' . DELAI_SERVICE_MAX . ', ou vide pour aucun délai.';
            break;
        }
        $ancien = $actuels[$id]['delai_moyen'] === null ? null : (int) $actuels[$id]['delai_moyen'];
        if ($nouveau !== $ancien) {
            $changements[$id] = [$actuels[$id]['nom_service'], $ancien, $nouveau];
        }
    }
    if ($erreur === '') {
        $maj = $pdo->prepare("UPDATE services SET delai_moyen = ? WHERE id = ?");
        foreach ($changements as $id => [$nom, $ancien, $nouveau]) {
            $maj->execute([$nouveau, $id]);
            journal_securite('delais_services.log', "Agent #$agent_id : délai du service « $nom » "
                . ($ancien ?? 'aucun') . ' → ' . ($nouveau ?? 'aucun') . ' jour(s)');
        }
        $message = $changements ? count($changements) . ' délai(s) enregistré(s).' : 'Aucun changement.';
    }
}

$services = $pdo->query("SELECT id, nom_service, delai_moyen, actif FROM services ORDER BY actif DESC, nom_service")->fetchAll(PDO::FETCH_ASSOC);
$stmt = $pdo->prepare("
    SELECT a.nom AS nom_agent, a.prenom AS prenom_agent, a.role, a.niveau_acces, s.nom_service AS Nom_service
    FROM agents a LEFT JOIN services s ON a.service_id = s.id WHERE a.id = ?
");
$stmt->execute([$agent_id]);
$agent = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Délais des services - Espace agent</title>
    <?= feuillesAgent() ?>
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline';
                   script-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self';">
</head>
<body>

<?= debutPageAgent('demandes', $agent) ?>

<main class="mx-auto max-w-4xl px-4 py-6 sm:px-6 lg:px-10 lg:py-10">
    <a href="gestion_demandes.php" class="-ml-2 inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-sm font-semibold text-encre-500 transition hover:bg-white hover:text-encre-900">
        <?= icone('fleche-gauche') ?> Gestion des demandes
    </a>
    <h1 class="mt-3 text-2xl font-extrabold tracking-tight text-encre-900 sm:text-3xl">Délais de traitement des services</h1>
    <p class="mt-1 max-w-3xl text-sm text-encre-500">Le délai habituel, en jours, entre la réception d’une demande et sa réponse. Il fixe l’échéance affichée sur chaque demande (avec une alerte en cas de retard), les délais annoncés dans les réponses proposées par l’IA, et ce que l’assistant répond aux citoyens. Laissez vide si le service n’annonce pas de délai.</p>

    <?php if ($message): ?>
        <p class="mt-4 rounded-xl bg-marque-50 px-4 py-3 text-sm font-medium text-marque-800 ring-1 ring-marque-600/20" role="status"><?= eAgent($message) ?></p>
    <?php endif; ?>
    <?php if ($erreur): ?>
        <p class="mt-4 rounded-xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-600/20" role="alert"><?= eAgent($erreur) ?></p>
    <?php endif; ?>

    <form method="post" class="carte-agent mt-6">
        <input type="hidden" name="csrf_token" value="<?= eAgent(jeton_csrf()) ?>">
        <table class="w-full text-sm">
            <thead>
                <tr class="border-b border-encre-200 text-left text-xs font-semibold tracking-wide text-encre-500 uppercase">
                    <th scope="col" class="py-2">Service</th>
                    <th scope="col" class="py-2 text-right">Délai habituel</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($services as $s): ?>
                    <tr class="border-b border-encre-100 last:border-0">
                        <th scope="row" class="py-2.5 text-left font-medium text-encre-800">
                            <label for="delai-<?= (int) $s['id'] ?>"><?= eAgent($s['nom_service']) ?></label>
                            <?php if (!$s['actif']): ?><span class="ml-1 text-xs font-normal text-encre-400">(inactif)</span><?php endif; ?>
                        </th>
                        <td class="py-2.5 text-right">
                            <input type="number" id="delai-<?= (int) $s['id'] ?>" name="delai[<?= (int) $s['id'] ?>]"
                                   min="<?= DELAI_SERVICE_MIN ?>" max="<?= DELAI_SERVICE_MAX ?>" step="1" inputmode="numeric"
                                   value="<?= $s['delai_moyen'] === null ? '' : (int) $s['delai_moyen'] ?>" placeholder="aucun"
                                   class="champ-agent w-24 text-right"> <span class="text-encre-500">jours</span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <div class="mt-4 flex justify-end">
            <button type="submit" class="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-marque-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-marque-700">
                <?= icone('valide') ?> Enregistrer les délais
            </button>
        </div>
    </form>
</main>

<?= finPageAgent() ?>
</body>
</html>

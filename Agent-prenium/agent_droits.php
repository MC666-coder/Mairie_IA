<?php
/* =========================================================
   MODIFIER UN AGENT : fonction, profil, service, compte actif
   (administrateur uniquement). Enregistrement : traitement_agent.php
   ========================================================= */
require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Middleware/permissions.php';
require_once __DIR__ . '/../Backend/Fonctions/gabarit_agent.php';

header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");

$agent_id = exiger_agent();
exiger_permission('gerer_agents');

require_once __DIR__ . '/../Backend/Config/db.php';

$stmt = $pdo->prepare("
    SELECT a.nom AS nom_agent, a.prenom AS prenom_agent, a.role, a.niveau_acces, s.nom_service AS Nom_service
    FROM agents a LEFT JOIN services s ON a.service_id = s.id
    WHERE a.id = ?
");
$stmt->execute([$agent_id]);
$agent = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

$id = ctype_digit((string) ($_GET['id'] ?? '')) ? (int) $_GET['id'] : 0;
$stmt = $pdo->prepare("SELECT id, prenom, nom, email, role, niveau_acces, service_id, statut,
                              doit_definir_mot_de_passe, identifiant_agent
                       FROM agents WHERE id = ?");
$stmt->execute([$id]);
$cible = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$cible) {
    $_SESSION['agents_message'] = ['type' => 'erreur', 'texte' => 'Cet agent est introuvable.'];
    header('Location: gestion_agents.php');
    exit;
}

$moi      = (int) $cible['id'] === $agent_id;
$enAttente = (int) $cible['doit_definir_mot_de_passe'] === 1;
$services = $pdo->query("SELECT id, nom_service FROM services ORDER BY nom_service")->fetchAll(PDO::FETCH_ASSOC);

$message = $_SESSION['agents_message'] ?? null;
unset($_SESSION['agents_message']);

// Fonction actuelle hors liste (ancienne valeur) : conservée comme choix possible
$fonctions = FONCTIONS_AGENT;
if ($cible['role'] !== '' && !isset($fonctions[$cible['role']])) {
    $fonctions = [$cible['role'] => $cible['niveau_acces']] + $fonctions;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier un agent - Espace agent</title>
    <?= feuillesAgent() ?>
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline';
                   script-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self';
                   connect-src 'self' https://generativelanguage.googleapis.com;">
</head>
<body>

<?= debutPageAgent('agents', $agent) ?>

<main class="mx-auto max-w-4xl px-4 py-6 sm:px-6 lg:px-10 lg:py-10">

    <a href="gestion_agents.php" class="-ml-2 inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-sm font-semibold text-encre-500 transition hover:bg-white hover:text-encre-900">
        <?= icone('fleche-gauche') ?> Agents et droits
    </a>

    <div class="mt-3 flex items-center gap-3">
        <span class="grid size-12 shrink-0 place-items-center rounded-full bg-marque-100 text-base font-bold text-marque-800">
            <?= eAgent(initialesProfilAgent(['prenom_agent' => $cible['prenom'], 'nom_agent' => $cible['nom']])) ?>
        </span>
        <div class="min-w-0">
            <h1 class="truncate text-2xl font-extrabold tracking-tight text-encre-900"><?= eAgent($cible['prenom'] . ' ' . $cible['nom']) ?></h1>
            <p class="truncate text-sm text-encre-500"><?= eAgent($cible['email']) ?> · <?= eAgent($cible['identifiant_agent'] ?? '') ?></p>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="mt-5 flex items-start gap-2 rounded-xl px-4 py-3 text-sm font-medium ring-1 <?= $message['type'] === 'erreur'
                ? 'bg-red-50 text-red-800 ring-red-600/20' : 'bg-marque-50 text-marque-800 ring-marque-600/20' ?>"
             role="<?= $message['type'] === 'erreur' ? 'alert' : 'status' ?>">
            <?= icone($message['type'] === 'erreur' ? 'croix' : 'valide', 'mt-0.5') ?> <?= eAgent($message['texte']) ?>
        </div>
    <?php endif; ?>

    <?php if ($moi): ?>
        <p class="mt-5 flex items-start gap-2 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-600/20">
            <?= icone('cadenas', 'mt-0.5') ?> C’est votre compte : vous ne pouvez changer ni votre profil ni le désactiver (un autre administrateur doit le faire).
        </p>
    <?php endif; ?>

    <form method="POST" action="traitement_agent.php" class="carte-agent mt-6 grid gap-6" id="form-agent-droits">
        <input type="hidden" name="csrf_token" value="<?= eAgent(jeton_csrf()) ?>">
        <input type="hidden" name="id" value="<?= (int) $cible['id'] ?>">

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="role" class="text-sm font-semibold text-encre-800">Fonction dans la mairie</label>
                <select id="role" name="role" required class="champ-agent mt-1 w-full">
                    <?php foreach ($fonctions as $fonction => $profilPropose): ?>
                        <option value="<?= eAgent($fonction) ?>" data-profil="<?= eAgent($profilPropose) ?>" <?= $cible['role'] === $fonction ? 'selected' : '' ?>><?= eAgent($fonction) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="service_id" class="text-sm font-semibold text-encre-800">Service</label>
                <select id="service_id" name="service_id" required class="champ-agent mt-1 w-full">
                    <?php foreach ($services as $s): ?>
                        <option value="<?= (int) $s['id'] ?>" <?= (int) $cible['service_id'] === (int) $s['id'] ? 'selected' : '' ?>><?= eAgent($s['nom_service']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <fieldset class="m-0 min-w-0 border-0 border-t border-encre-100 p-0 pt-5" <?= $moi ? 'disabled' : '' ?>>
            <legend class="etiquette-agent float-left mb-3 w-full">Profil d’accès</legend>
            <div class="clear-left grid gap-2 sm:grid-cols-2">
                <?php foreach (PROFILS_AGENT as $cle => [$libelle, $description, $icone]): ?>
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl bg-encre-50 p-4 ring-1 ring-encre-900/10 transition hover:ring-marque-500/40 has-[:checked]:ring-2 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-marque-500 has-[:checked]:bg-marque-50 has-[:checked]:ring-marque-600 has-[:disabled]:cursor-not-allowed">
                        <input type="radio" name="niveau_acces" value="<?= $cle ?>" class="sr-only" required
                               data-libelle="<?= eAgent($libelle) ?>" <?= $cible['niveau_acces'] === $cle ? 'checked' : '' ?>>
                        <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-white text-base text-marque-700 ring-1 ring-encre-900/5"><?= icone($icone) ?></span>
                        <span class="min-w-0">
                            <span class="block text-sm font-bold text-encre-900"><?= eAgent($libelle) ?></span>
                            <span class="block text-xs text-encre-600"><?= eAgent($description) ?></span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <fieldset class="m-0 min-w-0 border-0 border-t border-encre-100 p-0 pt-5" <?= ($moi || $enAttente) ? 'disabled' : '' ?>>
            <legend class="etiquette-agent mb-2">Compte</legend>
            <?php if ($enAttente): ?>
                <p class="text-sm text-encre-600">En attente d’activation : l’agent n’a pas encore choisi son mot de passe (lien reçu par e-mail).</p>
            <?php else: ?>
                <label class="flex cursor-pointer items-start gap-3">
                    <input type="checkbox" name="actif" value="1" class="mt-1 size-4 accent-emerald-600" <?= $cible['statut'] === 'actif' ? 'checked' : '' ?>>
                    <span>
                        <span class="block text-sm font-semibold text-encre-900">Compte actif</span>
                        <span class="block text-xs text-encre-500">Décochez au départ de l’agent : il est déconnecté tout de suite et ne peut plus se connecter. Son historique est conservé.</span>
                    </span>
                </label>
            <?php endif; ?>
        </fieldset>

        <div class="flex justify-end gap-2 border-t border-encre-100 pt-5">
            <a href="gestion_agents.php" class="inline-flex items-center rounded-xl px-4 py-2.5 text-sm font-semibold text-encre-600 hover:bg-encre-100">Annuler</a>
            <button type="submit" class="bouton-agent"><?= icone('valide') ?> Enregistrer</button>
        </div>
    </form>
</main>

<?= finPageAgent() ?>
<script src="assets/js/agent_droits.js?v=<?= @filemtime(__DIR__ . '/assets/js/agent_droits.js') ?>" defer></script>
</body>
</html>

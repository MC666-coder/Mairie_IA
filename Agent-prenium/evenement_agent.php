<?php
/* =========================================================
   AGENDA MUNICIPAL — créer ou modifier un événement (portail agent)
   evenement_agent.php          → nouvel événement
   evenement_agent.php?id=12    → modification (ou consultation si non modifiable)
   Enregistrement : traitement_evenement.php (POST + jeton CSRF).
   ========================================================= */
require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Middleware/permissions.php';
require_once __DIR__ . '/../Backend/Fonctions/gabarit_agent.php';
require_once __DIR__ . '/../Backend/Fonctions/evenements_agent.php';
require_once __DIR__ . '/../Backend/Config/app.php'; // NOM_COMMUNE (lien vers la carte)

header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");

$agent_id = exiger_agent();
exiger_permission('proposer_evenement'); // agenda : pas pour le profil Accueil

require_once __DIR__ . '/../Backend/Config/db.php';

$stmt = $pdo->prepare("
    SELECT a.nom AS nom_agent, a.prenom AS prenom_agent, a.role, a.niveau_acces, a.service_id, s.nom_service AS Nom_service
    FROM agents a LEFT JOIN services s ON a.service_id = s.id
    WHERE a.id = ?
");
$stmt->execute([$agent_id]);
$agent = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$agent) {
    session_destroy();
    header("Location: connexion_agent.php");
    exit;
}

$responsable = peutPublierEvenements();

/* Événement modifié (ou nouveau) */
$id = ctype_digit((string) ($_GET['id'] ?? '')) ? (int) $_GET['id'] : 0;
$evenement = $id ? evenementParId($pdo, $id) : null;
if ($id && !$evenement) {
    $_SESSION['evenement_message'] = ['type' => 'erreur', 'texte' => 'Cet événement est introuvable.'];
    header('Location: gestion_evenements.php');
    exit;
}
$modifiable = !$evenement || peutModifierEvenement($evenement, $agent_id);

/* Valeurs du formulaire : saisie renvoyée après une erreur, sinon l'événement, sinon vide */
$saisie = [
    'titre' => '', 'lieu' => '', 'adresse' => '', 'description' => '', 'version_courte' => '', 'version_longue' => '',
    'date_debut' => '', 'date_fin' => '', 'service_id' => (string) ($agent['service_id'] ?? ''),
    'agent_responsable_id' => (string) $agent_id,
    'public_vise' => '', 'age_min' => '', 'age_max' => '',
];
if ($evenement) {
    foreach (['titre', 'lieu', 'adresse', 'description', 'version_courte', 'version_longue',
              'public_vise', 'age_min', 'age_max'] as $champ) {
        $saisie[$champ] = (string) ($evenement[$champ] ?? '');
    }
    $saisie['date_debut'] = dateVersChamp($evenement['date_debut']);
    $saisie['date_fin']   = dateVersChamp($evenement['date_fin']);
    $saisie['service_id'] = (string) $evenement['service_id'];
    $saisie['agent_responsable_id'] = (string) ($evenement['agent_responsable_id'] ?? '');
}
$saisie = array_merge($saisie, array_map('strval', (array) ($_SESSION['evenement_saisie'] ?? [])));
$message = $_SESSION['evenement_message'] ?? null;
unset($_SESSION['evenement_saisie'], $_SESSION['evenement_message']);

$services = $pdo->query("SELECT id, nom_service FROM services ORDER BY nom_service")->fetchAll(PDO::FETCH_ASSOC);
$agents   = $pdo->query("SELECT id, prenom, nom FROM agents ORDER BY nom, prenom")->fetchAll(PDO::FETCH_ASSOC);

/* Qui a créé / validé l'événement (bloc d'information) */
$noms = [];
foreach ($agents as $a) {
    $noms[(int) $a['id']] = trim($a['prenom'] . ' ' . $a['nom']);
}
$public = $evenement && estPublicEvenement($evenement);
$jeton  = jeton_csrf();
$titrePage = !$evenement ? 'Nouvel événement' : ($modifiable ? 'Modifier l’événement' : 'Consulter l’événement');
$inactif = $modifiable ? '' : 'disabled';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= eAgent($titrePage) ?> - Espace agent</title>
    <?= feuillesAgent() ?>
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline';
                   script-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self';
                   connect-src 'self' https://generativelanguage.googleapis.com;">
</head>
<body>

<?= debutPageAgent('evenements', $agent) ?>

<main class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-10 lg:py-10">

    <a href="gestion_evenements.php" class="-ml-2 inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-sm font-semibold text-encre-500 transition hover:bg-white hover:text-encre-900">
        <?= icone('fleche-gauche') ?> Agenda municipal
    </a>

    <div class="mt-3 flex flex-wrap items-center gap-3">
        <h1 class="text-2xl font-extrabold tracking-tight text-encre-900 sm:text-3xl"><?= eAgent($titrePage) ?></h1>
        <?php if ($evenement): ?><?= pastilleEvenement($evenement) ?><?php endif; ?>
    </div>

    <?php if ($message): ?>
        <div class="mt-5 flex items-start gap-2 rounded-xl px-4 py-3 text-sm font-medium ring-1 <?= $message['type'] === 'erreur'
                ? 'bg-red-50 text-red-800 ring-red-600/20' : 'bg-marque-50 text-marque-800 ring-marque-600/20' ?>"
             role="<?= $message['type'] === 'erreur' ? 'alert' : 'status' ?>">
            <?= icone($message['type'] === 'erreur' ? 'croix' : 'valide', 'mt-0.5') ?> <?= eAgent($message['texte']) ?>
        </div>
    <?php endif; ?>

    <?php if (!$modifiable): ?>
        <p class="mt-5 flex items-start gap-2 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-600/20">
            <?= icone('cadenas', 'mt-0.5') ?> Cet événement est déjà validé ou appartient à un autre agent : seul son responsable de service ou la direction peut le modifier.
        </p>
    <?php endif; ?>

    <div class="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">

        <form id="form-evenement" action="traitement_evenement.php" method="POST" class="carte-agent grid gap-6">
            <input type="hidden" name="csrf_token" value="<?= eAgent($jeton) ?>">
            <input type="hidden" name="action" value="enregistrer">
            <?php if ($evenement): ?>
                <input type="hidden" name="id" value="<?= (int) $evenement['id'] ?>">
            <?php endif; ?>

            <fieldset class="m-0 grid min-w-0 gap-4 border-0 p-0" <?= $inactif ?>>
                <legend class="etiquette-agent mb-1">L’événement</legend>
                <div>
                    <label for="titre" class="text-sm font-semibold text-encre-800">Titre <span class="text-red-600">*</span></label>
                    <input type="text" id="titre" name="titre" required maxlength="<?= LIMITES_EVENEMENT['titre'] ?>"
                           value="<?= eAgent($saisie['titre']) ?>" class="champ-agent mt-1 w-full" placeholder="Marché de Noël">
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="date_debut" class="text-sm font-semibold text-encre-800">Début <span class="text-red-600">*</span></label>
                        <input type="datetime-local" id="date_debut" name="date_debut" required
                               value="<?= eAgent($saisie['date_debut']) ?>" class="champ-agent mt-1 w-full">
                    </div>
                    <div>
                        <label for="date_fin" class="text-sm font-semibold text-encre-800">Fin <span class="text-red-600">*</span></label>
                        <input type="datetime-local" id="date_fin" name="date_fin" required
                               value="<?= eAgent($saisie['date_fin']) ?>" class="champ-agent mt-1 w-full">
                    </div>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="lieu" class="text-sm font-semibold text-encre-800">Nom du lieu</label>
                        <input type="text" id="lieu" name="lieu" maxlength="<?= LIMITES_EVENEMENT['lieu'] ?>"
                               value="<?= eAgent($saisie['lieu']) ?>" class="champ-agent mt-1 w-full" placeholder="Salle des fêtes"
                               aria-describedby="aide-lieu">
                        <p id="aide-lieu" class="mt-1 text-xs text-encre-500">Affiché aux citoyens.</p>
                    </div>
                    <div>
                        <label for="adresse" class="text-sm font-semibold text-encre-800">Adresse</label>
                        <input type="text" id="adresse" name="adresse" maxlength="<?= LIMITES_EVENEMENT['adresse'] ?>"
                               value="<?= eAgent($saisie['adresse']) ?>" class="champ-agent mt-1 w-full" placeholder="12 rue de la Plage"
                               autocomplete="off" aria-describedby="aide-adresse">
                        <p id="aide-adresse" class="mt-1 text-xs text-encre-500">Numéro et rue (la commune est ajoutée seule).</p>
                        <!-- Vérifier sur la carte AVANT d'enregistrer : lien mis à jour pendant la saisie (evenement_agent.js) -->
                        <?php $carte = lienCarteEvenement($saisie['lieu'], $saisie['adresse'], NOM_COMMUNE); ?>
                        <a id="voir-carte" href="<?= eAgent($carte ?: '#') ?>" target="_blank" rel="noopener noreferrer"
                           data-url="<?= eAgent(URL_CARTE) ?>" data-commune="<?= eAgent(NOM_COMMUNE) ?>"
                           class="mt-1.5 inline-flex items-center gap-1.5 rounded-lg px-2 py-1 -ml-2 text-xs font-semibold text-marque-700 transition hover:bg-marque-50 hover:text-marque-800"
                           <?= $carte === '' ? 'hidden' : '' ?>>
                            <?= icone('position') ?> Voir l’adresse sur la carte
                            <span class="sr-only">(ouvre Google Maps dans un nouvel onglet)</span>
                        </a>
                    </div>
                </div>
            </fieldset>

            <fieldset class="m-0 grid min-w-0 gap-4 border-0 border-t border-encre-100 p-0 pt-5" <?= $inactif ?>>
                <legend class="etiquette-agent float-left mb-1 w-full">Textes pour les citoyens</legend>
                <div class="clear-left">
                    <label for="version_courte" class="text-sm font-semibold text-encre-800">Résumé</label>
                    <input type="text" id="version_courte" name="version_courte" maxlength="<?= LIMITES_EVENEMENT['version_courte'] ?>"
                           value="<?= eAgent($saisie['version_courte']) ?>" class="champ-agent mt-1 w-full"
                           placeholder="Une phrase affichée dans le calendrier" aria-describedby="aide-resume">
                    <p id="aide-resume" class="mt-1 text-xs text-encre-500">Affiché dans la liste de l’agenda. Facultatif.</p>
                </div>
                <div>
                    <label for="description" class="text-sm font-semibold text-encre-800">Description <span class="text-red-600">*</span></label>
                    <textarea id="description" name="description" required rows="5" maxlength="<?= LIMITES_EVENEMENT['description'] ?>"
                              class="champ-agent mt-1 w-full" placeholder="Programme, public concerné, inscription…"><?= eAgent($saisie['description']) ?></textarea>
                </div>
                <div>
                    <label for="version_longue" class="text-sm font-semibold text-encre-800">Texte détaillé</label>
                    <textarea id="version_longue" name="version_longue" rows="4" maxlength="<?= LIMITES_EVENEMENT['version_longue'] ?>"
                              class="champ-agent mt-1 w-full" placeholder="Facultatif : texte plus complet pour la page de l’événement"><?= eAgent($saisie['version_longue']) ?></textarea>
                </div>
            </fieldset>

            <fieldset class="m-0 grid min-w-0 gap-4 border-0 border-t border-encre-100 p-0 pt-5" <?= $inactif ?>>
                <legend class="etiquette-agent float-left mb-1 w-full">Public visé</legend>
                <div class="clear-left grid gap-4 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)]">
                    <div>
                        <label for="public_vise" class="text-sm font-semibold text-encre-800">Pour qui ?</label>
                        <select id="public_vise" name="public_vise" class="champ-agent mt-1 w-full" aria-describedby="aide-public">
                            <option value="">Non précisé</option>
                            <?php foreach (PUBLICS_EVENEMENT as $cle => [$libelle]): ?>
                                <option value="<?= $cle ?>" <?= $saisie['public_vise'] === $cle ? 'selected' : '' ?>><?= eAgent($libelle) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="age_min" class="text-sm font-semibold text-encre-800">Âge min.</label>
                        <input type="number" id="age_min" name="age_min" min="0" max="<?= AGE_MAX_EVENEMENT ?>" inputmode="numeric"
                               value="<?= eAgent($saisie['age_min']) ?>" class="champ-agent mt-1 w-full" placeholder="8">
                    </div>
                    <div>
                        <label for="age_max" class="text-sm font-semibold text-encre-800">Âge max.</label>
                        <input type="number" id="age_max" name="age_max" min="0" max="<?= AGE_MAX_EVENEMENT ?>" inputmode="numeric"
                               value="<?= eAgent($saisie['age_max']) ?>" class="champ-agent mt-1 w-full" placeholder="14">
                    </div>
                </div>
                <p id="aide-public" class="-mt-2 text-xs text-encre-500">Affiché en couleur sur la page de l’événement (ex. « Jeunes · 8-14 ans »). Âges facultatifs.</p>
            </fieldset>

            <fieldset class="m-0 grid min-w-0 gap-4 border-0 border-t border-encre-100 p-0 pt-5" <?= $inactif ?>>
                <legend class="etiquette-agent float-left mb-1 w-full">Organisation</legend>
                <div class="clear-left grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="service_id" class="text-sm font-semibold text-encre-800">Service organisateur <span class="text-red-600">*</span></label>
                        <select id="service_id" name="service_id" required class="champ-agent mt-1 w-full">
                            <option value="">Choisir un service…</option>
                            <?php foreach ($services as $s): ?>
                                <option value="<?= (int) $s['id'] ?>" <?= $saisie['service_id'] === (string) $s['id'] ? 'selected' : '' ?>><?= eAgent($s['nom_service']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="agent_responsable_id" class="text-sm font-semibold text-encre-800">Agent responsable</label>
                        <select id="agent_responsable_id" name="agent_responsable_id" class="champ-agent mt-1 w-full">
                            <option value="">Aucun</option>
                            <?php foreach ($agents as $a): ?>
                                <option value="<?= (int) $a['id'] ?>" <?= $saisie['agent_responsable_id'] === (string) $a['id'] ? 'selected' : '' ?>><?= eAgent($a['prenom'] . ' ' . $a['nom']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </fieldset>

            <?php if ($modifiable): ?>
                <div class="flex flex-wrap justify-end gap-2 border-t border-encre-100 pt-5">
                    <?php if ($responsable): ?>
                        <?php if ($evenement): ?>
                            <button type="submit" name="suite" value="garder" class="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-encre-800 ring-1 ring-encre-900/15 transition hover:bg-encre-50">
                                <?= icone('valide') ?> Enregistrer
                            </button>
                        <?php else: ?>
                            <button type="submit" name="suite" value="brouillon" class="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-encre-800 ring-1 ring-encre-900/15 transition hover:bg-encre-50">
                                Enregistrer le brouillon
                            </button>
                        <?php endif; ?>
                        <?php if (!$public): ?>
                            <button type="submit" name="suite" value="publier" class="bouton-agent"><?= icone('megaphone') ?> Enregistrer et publier</button>
                        <?php endif; ?>
                    <?php else: ?>
                        <button type="submit" name="suite" value="brouillon" class="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-encre-800 ring-1 ring-encre-900/15 transition hover:bg-encre-50">
                            Enregistrer le brouillon
                        </button>
                        <button type="submit" name="suite" value="soumettre" class="bouton-agent"><?= icone('envoyer') ?> Envoyer pour validation</button>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </form>

        <!-- ============ PUBLICATION ============ -->
        <aside class="flex flex-col gap-4 lg:sticky lg:top-8" aria-label="Publication">
            <div class="carte-agent">
                <h2 class="titre-carte"><?= icone('megaphone') ?> Publication</h2>
                <?php if (!$evenement): ?>
                    <p class="mt-2 text-sm text-encre-600">
                        <?= $responsable
                            ? 'Enregistrez en brouillon, ou publiez directement : l’événement apparaîtra aussitôt dans l’agenda des citoyens.'
                            : 'Enregistrez en brouillon, puis envoyez-le pour validation : son responsable de service le publiera dans l’agenda.' ?>
                    </p>
                <?php else: ?>
                    <p class="mt-2 text-sm text-encre-600">
                        <?= $public
                            ? 'Visible par les citoyens dans l’agenda de la commune.'
                            : 'Non visible par les citoyens.' ?>
                    </p>
                    <dl class="mt-4 grid gap-2 text-xs">
                        <div class="flex justify-between gap-3"><dt class="text-encre-500">Créé par</dt><dd class="text-right font-medium text-encre-800"><?= eAgent($noms[(int) $evenement['agent_createur_id']] ?? '—') ?></dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-encre-500">Créé le</dt><dd class="text-right font-medium text-encre-800"><?= eAgent(dateAgent($evenement['created_at'])) ?></dd></div>
                        <?php if (!empty($evenement['valide_par'])): ?>
                            <div class="flex justify-between gap-3"><dt class="text-encre-500">Décision de</dt><dd class="text-right font-medium text-encre-800"><?= eAgent($noms[(int) $evenement['valide_par']] ?? '—') ?></dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-encre-500">Le</dt><dd class="text-right font-medium text-encre-800"><?= eAgent(dateAgent($evenement['date_validation'])) ?></dd></div>
                        <?php endif; ?>
                    </dl>

                    <?php if (peutPublierEvenement($evenement)): ?>
                        <form method="POST" action="traitement_evenement.php" class="mt-4 grid gap-2">
                            <input type="hidden" name="csrf_token" value="<?= eAgent($jeton) ?>">
                            <input type="hidden" name="id" value="<?= (int) $evenement['id'] ?>">
                            <input type="hidden" name="retour" value="fiche">
                            <?php if ($public): ?>
                                <a href="../Frontend/evenement.php?id=<?= (int) $evenement['id'] ?>" target="_blank" rel="noopener"
                                   class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-encre-50 px-4 py-2.5 text-sm font-semibold text-encre-700 ring-1 ring-encre-900/10 hover:bg-encre-100">
                                    <?= icone('lien') ?> Voir la page publique
                                </a>
                                <button type="submit" name="action" value="depublier"
                                        class="inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-red-700 ring-1 ring-red-600/30 transition hover:bg-red-50">
                                    <?= icone('oeil-barre') ?> Retirer de l’agenda
                                </button>
                            <?php else: ?>
                                <button type="submit" name="action" value="publier" class="bouton-agent w-full"><?= icone('megaphone') ?> Publier tel quel</button>
                                <?php if ($evenement['statut'] === 'en_attente'): ?>
                                    <button type="submit" name="action" value="refuser"
                                            class="inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-red-700 ring-1 ring-red-600/30 transition hover:bg-red-50">
                                        <?= icone('croix') ?> Refuser
                                    </button>
                                <?php endif; ?>
                            <?php endif; ?>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </aside>
    </div>
</main>

<?= finPageAgent() ?>
<script src="assets/js/evenement_agent.js?v=<?= @filemtime(__DIR__ . '/assets/js/evenement_agent.js') ?>" defer></script>
</body>
</html>

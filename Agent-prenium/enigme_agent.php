<?php
/* =========================================================
   JEU DU PATRIMOINE — écrire ou modifier une question (portail agent)
   enigme_agent.php        → nouvelle question (ajoutée à la fin du parcours)
   enigme_agent.php?id=12  → modification
   Enregistrement : traitement_enigme.php (POST + jeton CSRF).
   ========================================================= */
require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Middleware/permissions.php';
require_once __DIR__ . '/../Backend/Fonctions/gabarit_agent.php';

header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");

$agent_id = exiger_agent();
exiger_permission('gerer_jeu');

require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Fonctions/jeu_agent.php';

$stmt = $pdo->prepare("
    SELECT a.nom AS nom_agent, a.prenom AS prenom_agent, a.role, a.niveau_acces, s.nom_service AS Nom_service
    FROM agents a LEFT JOIN services s ON a.service_id = s.id WHERE a.id = ?
");
$stmt->execute([$agent_id]);
$agent = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

$id = ctype_digit((string) ($_GET['id'] ?? '')) ? (int) $_GET['id'] : 0;
$enigme = $id ? enigmeParId($pdo, $id) : null;
if ($id && !$enigme) {
    $_SESSION['jeu_message'] = ['type' => 'erreur', 'texte' => 'Cette question est introuvable.'];
    header('Location: gestion_jeu.php');
    exit;
}

$saisie = ['titre' => '', 'forme' => 'qcm', 'niveau' => 'moyen', 'lieu' => '', 'question' => '', 'reponse' => '',
           'faux1' => '', 'faux2' => '', 'faux3' => '', 'autres_reponses' => '', 'indice' => '', 'explication' => '',
           'credit_image' => '', 'actif' => '1'];
if ($enigme) {
    foreach (['titre', 'niveau', 'lieu', 'question', 'reponse', 'indice', 'explication', 'credit_image'] as $champ) {
        $saisie[$champ] = (string) ($enigme[$champ] ?? '');
    }
    $saisie['forme'] = formeEnigme($enigme);
    [$saisie['faux1'], $saisie['faux2'], $saisie['faux3']] = array_pad(mauvaisesPropositions($enigme), 3, '');
    $saisie['autres_reponses'] = str_replace('|', "\n", (string) ($enigme['reponses_acceptees'] ?? ''));
    $saisie['actif'] = (int) $enigme['actif'] === 1 ? '1' : '';
}
$saisie = array_merge($saisie, array_map('strval', (array) ($_SESSION['jeu_saisie'] ?? [])));
$message = $_SESSION['jeu_message'] ?? null;
unset($_SESSION['jeu_saisie'], $_SESSION['jeu_message']);

$image = $enigme ? urlImageEnigme($enigme['image'], '../Frontend/') : null;
$joueurs = 0;
if ($enigme) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM enigme_scores WHERE enigme_id = ?");
    $stmt->execute([$id]);
    $joueurs = (int) $stmt->fetchColumn();
}
$jeton = jeton_csrf();
$titrePage = $enigme ? 'Modifier la question' : 'Nouvelle question';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= eAgent($titrePage) ?> - Espace agent</title>
    <?= feuillesAgent() ?>
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline';
                   script-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self';
                   connect-src 'self' https://generativelanguage.googleapis.com;">
</head>
<body>

<?= debutPageAgent('jeu', $agent) ?>

<main class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-10 lg:py-10">

    <a href="gestion_jeu.php" class="-ml-2 inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-sm font-semibold text-encre-500 transition hover:bg-white hover:text-encre-900">
        <?= icone('fleche-gauche') ?> Jeu du patrimoine
    </a>
    <h1 class="mt-3 text-2xl font-extrabold tracking-tight text-encre-900 sm:text-3xl"><?= eAgent($titrePage) ?></h1>

    <?php if ($message): ?>
        <div class="mt-5 flex items-start gap-2 rounded-xl px-4 py-3 text-sm font-medium ring-1 <?= $message['type'] === 'erreur'
                ? 'bg-red-50 text-red-800 ring-red-600/20' : 'bg-marque-50 text-marque-800 ring-marque-600/20' ?>"
             role="<?= $message['type'] === 'erreur' ? 'alert' : 'status' ?>">
            <?= icone($message['type'] === 'erreur' ? 'croix' : 'valide', 'mt-0.5') ?> <?= eAgent($message['texte']) ?>
        </div>
    <?php endif; ?>

    <div class="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_300px]">

        <form id="form-enigme" action="traitement_enigme.php" method="POST" enctype="multipart/form-data" class="carte-agent grid gap-6">
            <input type="hidden" name="csrf_token" value="<?= eAgent($jeton) ?>">
            <input type="hidden" name="action" value="enregistrer">
            <input type="hidden" name="MAX_FILE_SIZE" value="<?= IMAGE_ENVOYEE_MAX_OCTETS ?>">
            <?php if ($enigme): ?><input type="hidden" name="id" value="<?= (int) $enigme['id'] ?>"><?php endif; ?>

            <?php if (!$enigme): ?>
                <!-- Remplir avec l'IA (une question à partir d'un texte) : assets/js/remplir_enigme_ia.js -->
                <div id="remplir-ia" data-csrf="<?= eAgent($jeton) ?>" class="rounded-xl bg-violet-50/60 p-4 ring-1 ring-violet-600/15">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-sm text-encre-700">Partir d’un texte fiable ? L’IA remplit les champs, vous relisez.</p>
                        <button type="button" data-ouvrir-remplir-ia aria-expanded="false" aria-controls="zone-remplir-ia"
                                class="inline-flex cursor-pointer items-center rounded-lg bg-white px-3 py-1.5 text-xs font-semibold text-violet-700 ring-1 ring-violet-600/30 transition hover:bg-violet-50">
                            Remplir avec l’IA à partir d’un texte
                        </button>
                    </div>
                    <div id="zone-remplir-ia" class="mt-3 grid gap-2" hidden>
                        <label for="source-remplir-ia" class="text-sm font-semibold text-encre-800">Texte source</label>
                        <textarea id="source-remplir-ia" rows="5" maxlength="8000" class="champ-agent w-full resize-y text-sm"
                                  placeholder="Collez un passage fiable sur le lieu ou le sujet (archives, office de tourisme…)"></textarea>
                        <p class="text-xs text-encre-500">La forme et le niveau choisis ci-dessous sont respectés. Pour plusieurs questions d’un coup : <a href="generateur_enigmes.php" class="font-semibold text-violet-700 underline">Proposer avec l’IA</a>.</p>
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button" data-remplir-ia
                                    class="inline-flex cursor-pointer items-center rounded-xl bg-violet-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-violet-700 disabled:opacity-60">
                                Remplir les champs
                            </button>
                        </div>
                        <div id="resultat-remplir-ia" aria-live="polite"></div>
                    </div>
                </div>
            <?php endif; ?>

            <fieldset class="m-0 grid min-w-0 gap-4 border-0 p-0">
                <legend class="etiquette-agent mb-1">La question</legend>
                <div class="grid gap-4 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                    <div>
                        <label for="titre" class="text-sm font-semibold text-encre-800">Titre <span class="text-red-600">*</span></label>
                        <input type="text" id="titre" name="titre" required maxlength="<?= LIMITES_ENIGME['titre'] ?>"
                               value="<?= eAgent($saisie['titre']) ?>" class="champ-agent mt-1 w-full" placeholder="Un monument du centre historique"
                               aria-describedby="aide-titre">
                        <p id="aide-titre" class="mt-1 text-xs text-encre-500">Visible pendant la question : il ne doit pas donner la réponse.</p>
                    </div>
                    <div>
                        <label for="niveau" class="text-sm font-semibold text-encre-800">Niveau</label>
                        <select id="niveau" name="niveau" class="champ-agent mt-1 w-full">
                            <?php foreach (NIVEAUX_ENIGME as $cle => $libelle): ?>
                                <option value="<?= $cle ?>" <?= $saisie['niveau'] === $cle ? 'selected' : '' ?>><?= eAgent($libelle) ?> (<?= POINTS_PAR_NIVEAU[$cle] ?> pts)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div>
                    <label for="question" class="text-sm font-semibold text-encre-800">Question <span class="text-red-600">*</span></label>
                    <textarea id="question" name="question" required rows="3" maxlength="<?= LIMITES_ENIGME['question'] ?>"
                              class="champ-agent mt-1 w-full" placeholder="Quel est ce monument du centre historique de Nantes ?"><?= eAgent($saisie['question']) ?></textarea>
                </div>
            </fieldset>

            <fieldset class="m-0 grid min-w-0 gap-4 border-0 border-t border-encre-100 p-0 pt-5">
                <legend class="etiquette-agent float-left mb-1 w-full">La réponse</legend>
                <div class="clear-left grid gap-2 sm:grid-cols-3" role="radiogroup" aria-label="Forme de la question">
                    <?php foreach (FORMES_ENIGME as $cle => $libelle): ?>
                        <label class="flex cursor-pointer items-start gap-2 rounded-xl p-3 text-sm ring-1 ring-encre-900/10 has-[:checked]:bg-marque-50 has-[:checked]:ring-marque-600/40">
                            <input type="radio" name="forme" value="<?= $cle ?>" <?= $saisie['forme'] === $cle ? 'checked' : '' ?> class="mt-0.5 accent-marque-600">
                            <span class="font-semibold text-encre-800"><?= eAgent($libelle) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div>
                    <label for="reponse" class="text-sm font-semibold text-encre-800">Bonne réponse <span class="text-red-600">*</span></label>
                    <input type="text" id="reponse" name="reponse" required maxlength="<?= LIMITES_ENIGME['reponse'] ?>"
                           value="<?= eAgent($saisie['reponse']) ?>" class="champ-agent mt-1 w-full" aria-describedby="aide-reponse">
                    <p id="aide-reponse" class="mt-1 text-xs text-encre-500" data-aide-forme="date">Une année, par exemple 1598. Le joueur a 6 essais, guidé par « plus ancien / plus récent ».</p>
                </div>
                <div class="grid gap-3 sm:grid-cols-3" data-forme="qcm">
                    <?php foreach ([1, 2, 3] as $n): ?>
                        <div>
                            <label for="faux<?= $n ?>" class="text-sm font-semibold text-encre-800">Mauvaise proposition <?= $n ?></label>
                            <input type="text" id="faux<?= $n ?>" name="faux<?= $n ?>" maxlength="<?= LIMITES_ENIGME['proposition'] ?>"
                                   value="<?= eAgent($saisie['faux' . $n]) ?>" class="champ-agent mt-1 w-full">
                        </div>
                    <?php endforeach; ?>
                    <p class="text-xs text-encre-500 sm:col-span-3">Conseil : des propositions crédibles et locales (d’autres lieux ou personnages de la commune), sinon la réponse se devine. Elles sont mélangées pour chaque joueur. Une seule chance en niveau difficile.</p>
                </div>
                <div data-forme="texte">
                    <label for="autres_reponses" class="text-sm font-semibold text-encre-800">Autres réponses acceptées</label>
                    <textarea id="autres_reponses" name="autres_reponses" rows="3" maxlength="<?= LIMITES_ENIGME['autres_reponses'] ?>"
                              class="champ-agent mt-1 w-full" placeholder="Verne" aria-describedby="aide-autres"><?= eAgent($saisie['autres_reponses']) ?></textarea>
                    <p id="aide-autres" class="mt-1 text-xs text-encre-500">Une par ligne. Majuscules, accents, « le / la / les » et une petite faute de frappe sont déjà tolérés.</p>
                </div>
            </fieldset>

            <fieldset class="m-0 grid min-w-0 gap-4 border-0 border-t border-encre-100 p-0 pt-5">
                <legend class="etiquette-agent float-left mb-1 w-full">Aide et explication</legend>
                <div class="clear-left grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="indice" class="text-sm font-semibold text-encre-800">Indice</label>
                        <input type="text" id="indice" name="indice" maxlength="<?= LIMITES_ENIGME['indice'] ?>"
                               value="<?= eAgent($saisie['indice']) ?>" class="champ-agent mt-1 w-full" aria-describedby="aide-indice">
                        <p id="aide-indice" class="mt-1 text-xs text-encre-500">Facultatif. S’il est demandé, les points sont divisés par 2.</p>
                    </div>
                    <div>
                        <label for="lieu" class="text-sm font-semibold text-encre-800">Lieu ou thème</label>
                        <input type="text" id="lieu" name="lieu" maxlength="<?= LIMITES_ENIGME['lieu'] ?>"
                               value="<?= eAgent($saisie['lieu']) ?>" class="champ-agent mt-1 w-full" placeholder="Place Graslin" aria-describedby="aide-lieu">
                        <p id="aide-lieu" class="mt-1 text-xs text-encre-500">Affiché seulement après la réponse.</p>
                    </div>
                </div>
                <div>
                    <label for="explication" class="text-sm font-semibold text-encre-800">Explication</label>
                    <textarea id="explication" name="explication" rows="3" maxlength="<?= LIMITES_ENIGME['explication'] ?>"
                              class="champ-agent mt-1 w-full" placeholder="Ce que le joueur apprend une fois la question terminée"><?= eAgent($saisie['explication']) ?></textarea>
                </div>
            </fieldset>

            <fieldset class="m-0 grid min-w-0 gap-4 border-0 border-t border-encre-100 p-0 pt-5">
                <legend class="etiquette-agent float-left mb-1 w-full">Photo (facultative)</legend>
                <div class="clear-left grid gap-4 sm:grid-cols-[minmax(0,1fr)_200px]">
                    <div class="grid content-start gap-4">
                        <div>
                            <label for="image" class="text-sm font-semibold text-encre-800"><?= $image ? 'Remplacer la photo' : 'Ajouter une photo' ?></label>
                            <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp"
                                   class="champ-agent mt-1 w-full file:mr-3 file:rounded-lg file:border-0 file:bg-encre-100 file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-encre-700">
                            <p class="mt-1 text-xs text-encre-500">JPEG, PNG ou WebP, 5 Mo au plus. Vérifiez qu’elle ne montre pas la réponse écrite (panneau, enseigne…).</p>
                        </div>
                        <div>
                            <label for="credit_image" class="text-sm font-semibold text-encre-800">Crédit photo</label>
                            <input type="text" id="credit_image" name="credit_image" maxlength="<?= LIMITES_ENIGME['credit_image'] ?>"
                                   value="<?= eAgent($saisie['credit_image']) ?>" class="champ-agent mt-1 w-full"
                                   placeholder="Auteur, licence CC BY-SA 4.0, via Wikimedia Commons" aria-describedby="aide-credit">
                            <p id="aide-credit" class="mt-1 text-xs text-encre-500">Obligatoire avec une photo (auteur et licence).</p>
                        </div>
                    </div>
                    <div>
                        <p class="text-sm font-semibold text-encre-800">Aperçu</p>
                        <div class="mt-1 overflow-hidden rounded-xl bg-encre-50 ring-1 ring-encre-900/10">
                            <img id="apercu-image" src="<?= eAgent($image ?? '') ?>" alt="" class="aspect-[4/3] w-full object-cover" <?= $image ? '' : 'hidden' ?>>
                            <p id="sans-image" class="grid aspect-[4/3] place-items-center text-center text-xs text-encre-400" <?= $image ? 'hidden' : '' ?>>Pas de photo</p>
                        </div>
                        <?php if ($image): ?>
                            <label class="mt-2 flex items-center gap-2 text-xs text-encre-700">
                                <input type="checkbox" name="retirer_image" value="1" class="size-4 accent-red-600"> Retirer la photo
                            </label>
                        <?php endif; ?>
                    </div>
                </div>
            </fieldset>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-encre-100 pt-5">
                <label class="flex items-center gap-2 text-sm text-encre-800">
                    <input type="checkbox" name="actif" value="1" <?= $saisie['actif'] === '1' ? 'checked' : '' ?> class="size-4 accent-marque-600">
                    Dans le jeu (décochez pour la préparer sans la montrer)
                </label>
                <button type="submit" class="bouton-agent"><?= icone('valide') ?> Enregistrer la question</button>
            </div>
        </form>

        <aside class="flex flex-col gap-4 lg:sticky lg:top-8">
            <div class="carte-agent text-sm text-encre-600">
                <h2 class="titre-carte"><?= icone('trophee') ?> Bonnes pratiques</h2>
                <ul class="mt-2 grid list-disc gap-1.5 pl-4 text-xs">
                    <li>Un fait vérifiable, tiré d’une source fiable.</li>
                    <li>Un titre et une question qui ne donnent pas la réponse.</li>
                    <li>Facile : choix multiples. Moyen et difficile : réponse à écrire ou année, plus exigeantes.</li>
                    <li>Une photo sous licence libre, avec son auteur.</li>
                </ul>
            </div>
            <?php if ($enigme): ?>
                <form method="POST" action="traitement_enigme.php" class="carte-agent">
                    <h2 class="titre-carte text-red-700"><?= icone('croix') ?> Supprimer</h2>
                    <p class="mt-2 text-xs text-encre-600">
                        <?= $joueurs > 0
                            ? "Les points de $joueurs joueur" . ($joueurs > 1 ? 's' : '') . " sur cette question seront effacés. Pour la retirer sans toucher aux scores, décochez plutôt « Dans le jeu »."
                            : 'La question et sa photo seront effacées définitivement.' ?>
                    </p>
                    <input type="hidden" name="csrf_token" value="<?= eAgent($jeton) ?>">
                    <input type="hidden" name="id" value="<?= (int) $enigme['id'] ?>">
                    <label class="mt-3 flex items-center gap-2 text-xs text-encre-700">
                        <input type="checkbox" name="confirmation" value="1" required class="size-4 accent-red-600"> Je confirme la suppression
                    </label>
                    <button type="submit" name="action" value="supprimer"
                            class="mt-3 inline-flex w-full cursor-pointer items-center justify-center rounded-xl bg-red-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-red-700">
                        Supprimer la question
                    </button>
                </form>
            <?php endif; ?>
        </aside>
    </div>
</main>

<?= finPageAgent() ?>
<script src="assets/js/actualite_agent.js?v=<?= @filemtime(__DIR__ . '/assets/js/actualite_agent.js') ?>" defer></script>
<script src="assets/js/enigme_agent.js?v=<?= @filemtime(__DIR__ . '/assets/js/enigme_agent.js') ?>" defer></script>
<?php if (!$enigme): ?>
<script src="assets/js/remplir_enigme_ia.js?v=<?= @filemtime(__DIR__ . '/assets/js/remplir_enigme_ia.js') ?>" defer></script>
<?php endif; ?>
</body>
</html>

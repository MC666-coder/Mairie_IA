<?php
/* =========================================================
   JEU DU PATRIMOINE — proposer des questions avec l'IA (portail agent)
   ---------------------------------------------------------
   « L'IA propose, l'agent valide », en 3 étapes :
     1. l'agent colle un texte FIABLE (archives, office de tourisme…) ;
     2. il relit chaque proposition, avec la phrase du texte qui la
        justifie, la corrige s'il veut, l'ajoute ou l'écarte ;
     3. les questions ajoutées arrivent MASQUÉES dans la liste du jeu.
   Comportement : assets/js/generateur_enigmes.js ;
   serveur : Backend/Agent_API/generer_enigmes.php et ajouter_enigme_ia.php.
   Droit : gerer_jeu.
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
$jeton = jeton_csrf();
$etapes = ['Texte source', 'Relire les propositions', 'Ajouter au jeu'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Proposer des questions avec l’IA - Espace agent</title>
    <?= feuillesAgent() ?>
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline';
                   script-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self';
                   connect-src 'self';">
</head>
<body>

<?= debutPageAgent('jeu', $agent) ?>

<main id="generateur-enigmes" data-csrf="<?= eAgent($jeton) ?>"
      class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-10 lg:py-10">

    <a href="gestion_jeu.php" class="-ml-2 inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-sm font-semibold text-encre-500 transition hover:bg-white hover:text-encre-900">
        <?= icone('fleche-gauche') ?> Jeu du patrimoine
    </a>
    <h1 class="mt-3 text-2xl font-extrabold tracking-tight text-encre-900 sm:text-3xl">Proposer des questions avec l’IA</h1>
    <p class="mt-1 max-w-3xl text-sm text-encre-500">L’IA propose des questions tirées uniquement de votre texte, vous les relisez et choisissez celles qui entrent dans le jeu. Elles arrivent masquées : ajoutez une photo si vous voulez, puis remettez-les dans le parcours.</p>

    <ol id="etapes-generateur" class="mt-5 flex flex-wrap gap-2 text-sm" aria-label="Étapes">
        <?php foreach ($etapes as $i => $libelle): ?>
            <li data-etape="<?= $i + 1 ?>" class="rounded-full px-3 py-1 font-semibold ring-1 <?= $i === 0
                    ? 'bg-violet-600 text-white ring-violet-600' : 'bg-white text-encre-500 ring-encre-900/10' ?>"
                <?= $i === 0 ? 'aria-current="step"' : '' ?>>
                <?= $i + 1 ?>. <?= eAgent($libelle) ?>
            </li>
        <?php endforeach; ?>
    </ol>

    <div class="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_300px]">
        <div class="grid min-w-0 gap-6">

            <!-- Étape 1 : le texte source -->
            <form id="form-source-ia" class="carte-agent grid gap-4" novalidate>
                <div>
                    <label for="source-ia" class="text-sm font-semibold text-encre-800">Texte source <span class="text-red-600">*</span></label>
                    <textarea id="source-ia" rows="10" maxlength="8000" required class="champ-agent mt-1 w-full resize-y text-sm"
                              aria-describedby="aide-source-ia compteur-source-ia"
                              placeholder="Le passage Pommeraye est une galerie marchande couverte, inaugurée en 1843…"></textarea>
                    <div class="mt-1 flex flex-wrap justify-between gap-2 text-xs text-encre-500">
                        <p id="aide-source-ia">Un passage sur un seul lieu ou sujet, riche en faits précis (dates, noms, lieux). L’IA ne pose des questions que sur ce qu’il contient.</p>
                        <p id="compteur-source-ia" aria-live="polite">0 / 8000</p>
                    </div>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="niveau-ia" class="text-sm font-semibold text-encre-800">Niveau</label>
                        <select id="niveau-ia" class="champ-agent mt-1 w-full">
                            <option value="">Mélangé (facile, moyen, difficile)</option>
                            <?php foreach (NIVEAUX_ENIGME as $cle => $libelle): ?>
                                <option value="<?= $cle ?>"><?= eAgent($libelle) ?> (<?= POINTS_PAR_NIVEAU[$cle] ?> pts)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="nombre-ia" class="text-sm font-semibold text-encre-800">Nombre de propositions</label>
                        <select id="nombre-ia" class="champ-agent mt-1 w-full">
                            <option value="5">5</option>
                            <option value="3">3</option>
                            <option value="1">1</option>
                        </select>
                    </div>
                </div>
                <label class="flex items-start gap-2 text-sm text-encre-800">
                    <input type="checkbox" id="source-fiable-ia" required class="mt-0.5 size-4 accent-violet-600">
                    <span>Ce texte vient d’une source fiable (archives, office de tourisme, ouvrage, panneau officiel). <span class="text-red-600">*</span></span>
                </label>
                <p id="erreur-source-ia" class="text-sm font-medium text-red-700" role="alert" hidden></p>
                <div class="flex flex-wrap items-center gap-3">
                    <button type="submit" id="bouton-proposer-ia"
                            class="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-violet-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-violet-700 disabled:opacity-60">
                        Proposer les questions
                    </button>
                    <p class="text-xs text-encre-500">Les e-mails et numéros de téléphone sont masqués avant l’envoi à l’IA.</p>
                </div>
            </form>

            <!-- Étape 2 et 3 : les propositions -->
            <section id="propositions-ia" class="grid gap-4" aria-live="polite" aria-label="Propositions de l’IA"></section>
        </div>

        <aside class="flex flex-col gap-4 lg:sticky lg:top-8">
            <div class="carte-agent text-sm text-encre-600">
                <h2 class="titre-carte"><?= icone('bouclier') ?> Ce que vérifie le site</h2>
                <ul class="mt-2 grid list-disc gap-1.5 pl-4 text-xs">
                    <li>La phrase citée est bien dans votre texte, et la réponse aussi : sinon la proposition est écartée.</li>
                    <li>Le format du jeu : 4 propositions différentes, une vraie année…</li>
                    <li>Les doublons avec les questions déjà dans le jeu.</li>
                    <li>Un titre ou une question qui donnerait la réponse.</li>
                </ul>
            </div>
            <div class="carte-agent text-sm text-encre-600">
                <h2 class="titre-carte"><?= icone('trophee') ?> À vous de vérifier</h2>
                <ul class="mt-2 grid list-disc gap-1.5 pl-4 text-xs">
                    <li>Les mauvaises propositions sont bien fausses et crédibles.</li>
                    <li>La question est claire et n’a qu’une bonne réponse.</li>
                    <li>Le niveau vous paraît juste.</li>
                </ul>
            </div>
        </aside>
    </div>
</main>

<?= finPageAgent() ?>
<script src="assets/js/generateur_enigmes.js?v=<?= @filemtime(__DIR__ . '/assets/js/generateur_enigmes.js') ?>" defer></script>
</body>
</html>

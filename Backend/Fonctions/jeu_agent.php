<?php
/* =========================================================
   JEU DU PATRIMOINE — gestion des questions (portail agent)
   ---------------------------------------------------------
   Utilisé par :
       Agent-prenium/gestion_jeu.php       (liste, ordre, taux de réussite)
       Agent-prenium/enigme_agent.php      (formulaire)
       Agent-prenium/traitement_enigme.php (enregistrement, POST)
   Droit : gerer_jeu (administrateur, direction, communication).

   Trois formes de question, toutes gérées par les règles du jeu
   (jeu_enigmes.php) :
     - qcm   : 4 propositions (la bonne + 3 mauvaises), colonne choix ;
     - texte : réponse à écrire (petite faute tolérée), autres
               réponses acceptées possibles ;
     - date  : une année, « plus ancien / plus récent ».
   Photos : images_envoyees.php (vérifiées, réencodées), dans
   Frontend/uploads/jeu/ ; crédit obligatoire (droit d'auteur).
   ========================================================= */

require_once __DIR__ . '/jeu_enigmes.php';      // normaliserReponse(), POINTS_PAR_NIVEAU
require_once __DIR__ . '/images_envoyees.php';

const DOSSIER_IMAGES_JEU = 'Frontend/uploads/jeu';

const FORMES_ENIGME = [
    'qcm'   => 'Choix multiples (4 propositions)',
    'texte' => 'Réponse à écrire',
    'date'  => 'Année à trouver',
];
const NIVEAUX_ENIGME = ['facile' => 'Facile', 'moyen' => 'Moyen', 'difficile' => 'Difficile'];

const LIMITES_ENIGME = [
    'titre' => 120, 'lieu' => 120, 'question' => 1000, 'reponse' => 150, 'proposition' => 150,
    'autres_reponses' => 450, 'indice' => 255, 'explication' => 1000, 'credit_image' => 255,
];

/** Forme d'une question enregistrée. */
function formeEnigme(array $e): string
{
    if ($e['type'] === 'date') {
        return 'date';
    }
    return estQcm($e) ? 'qcm' : 'texte';
}

/**
 * Adresse d'une photo du jeu, ou null. Deux emplacements :
 *   - photos envoyées par les agents : Frontend/uploads/jeu/<32 caractères>.webp|jpg ;
 *   - photos d'origine du jeu        : Frontend/assets/images/jeu/<nom>.
 * $prefixe : chemin de la page vers le dossier Frontend ('' depuis Frontend/, '../Frontend/' depuis Agent-prenium/).
 */
function urlImageEnigme(?string $nom, string $prefixe = ''): ?string
{
    if (!$nom) {
        return null;
    }
    if (preg_match(MOTIF_NOM_IMAGE_ENVOYEE, $nom) && is_file(__DIR__ . '/../../' . DOSSIER_IMAGES_JEU . '/' . $nom)) {
        return $prefixe . 'uploads/jeu/' . $nom;
    }
    if (preg_match('/^[a-zA-Z0-9._-]+\.(svg|png|jpe?g|webp)$/i', $nom) && is_file(__DIR__ . '/../../Frontend/assets/images/jeu/' . $nom)) {
        return $prefixe . 'assets/images/jeu/' . $nom;
    }
    return null;
}

function enigmeParId(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare("SELECT * FROM enigmes WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Les 3 mauvaises propositions d'un QCM (la bonne réponse retirée de la liste). */
function mauvaisesPropositions(array $e): array
{
    $bonne = normaliserReponse((string) $e['reponse']);
    return array_values(array_filter(propositions($e), fn ($p) => normaliserReponse($p) !== $bonne));
}

/**
 * Lit et vérifie le formulaire. Retourne [données propres, saisie brute, erreur ou ''].
 */
function lireFormulaireEnigme(array $post): array
{
    $champs = ['titre', 'forme', 'niveau', 'lieu', 'question', 'reponse', 'faux1', 'faux2', 'faux3',
               'autres_reponses', 'indice', 'explication', 'credit_image'];
    $saisie = [];
    foreach ($champs as $champ) {
        $valeur = $post[$champ] ?? '';
        $saisie[$champ] = is_string($valeur) ? trim(str_replace("\r\n", "\n", $valeur)) : '';
    }
    $saisie['actif'] = !empty($post['actif']) ? '1' : '';

    $libelles = ['titre' => 'Titre', 'lieu' => 'Lieu', 'question' => 'Question', 'reponse' => 'Bonne réponse',
                 'autres_reponses' => 'Autres réponses acceptées', 'indice' => 'Indice', 'explication' => 'Explication',
                 'credit_image' => 'Crédit photo'];
    foreach ($libelles as $champ => $libelle) {
        if (mb_strlen($saisie[$champ], 'UTF-8') > LIMITES_ENIGME[$champ]) {
            return [null, $saisie, "Le champ « $libelle » dépasse " . LIMITES_ENIGME[$champ] . ' caractères.'];
        }
    }
    foreach (['titre' => 'Le titre', 'question' => 'La question', 'reponse' => 'La bonne réponse'] as $champ => $nom) {
        if ($saisie[$champ] === '') {
            return [null, $saisie, "$nom est obligatoire."];
        }
    }
    if (!isset(FORMES_ENIGME[$saisie['forme']])) {
        return [null, $saisie, 'Choisissez la forme de la question.'];
    }
    if (!isset(NIVEAUX_ENIGME[$saisie['niveau']])) {
        return [null, $saisie, 'Choisissez le niveau de difficulté.'];
    }

    $choix = null;
    $autres = '';
    if ($saisie['forme'] === 'date') {
        if (!preg_match('/^\d{1,4}$/', $saisie['reponse']) || (int) $saisie['reponse'] > (int) date('Y')) {
            return [null, $saisie, 'Pour une année à trouver, la bonne réponse doit être une année (ex. 1598).'];
        }
        $saisie['reponse'] = (string) (int) $saisie['reponse'];
    } elseif ($saisie['forme'] === 'qcm') {
        $propositions = [$saisie['reponse'], $saisie['faux1'], $saisie['faux2'], $saisie['faux3']];
        foreach ($propositions as $p) {
            if ($p === '') {
                return [null, $saisie, 'Écrivez les 3 mauvaises propositions.'];
            }
            if (mb_strlen($p, 'UTF-8') > LIMITES_ENIGME['proposition']) {
                return [null, $saisie, 'Une proposition dépasse ' . LIMITES_ENIGME['proposition'] . ' caractères.'];
            }
        }
        // Quatre propositions vraiment différentes (après mise en forme : « Le Moulin » = « moulin »)
        if (count(array_unique(array_map('normaliserReponse', $propositions))) !== 4) {
            return [null, $saisie, 'Les 4 propositions doivent être différentes (une mauvaise proposition ressemble trop à la bonne réponse ou à une autre).'];
        }
        $choix = json_encode($propositions, JSON_UNESCAPED_UNICODE);
    } else {
        // Réponse à écrire : d'autres façons de répondre (une par ligne)
        $lignes = array_values(array_filter(array_map('trim', explode("\n", $saisie['autres_reponses'])), fn ($l) => $l !== ''));
        foreach ($lignes as $l) {
            if (str_contains($l, '|') || mb_strlen($l, 'UTF-8') > REPONSE_LONGUEUR_MAX) {
                return [null, $saisie, 'Une autre réponse acceptée n’est pas valide (pas de « | », ' . REPONSE_LONGUEUR_MAX . ' caractères au plus).'];
            }
        }
        $autres = implode('|', $lignes);
    }

    $vide = fn (string $t) => $t === '' ? null : $t;
    return [[
        'titre'              => $saisie['titre'],
        'forme'              => $saisie['forme'],
        'niveau'             => $saisie['niveau'],
        'lieu'               => $vide($saisie['lieu']),
        'question'           => $saisie['question'],
        'reponse'            => $saisie['reponse'],
        'reponses_acceptees' => $autres,
        'choix'              => $choix,
        'indice'             => $vide($saisie['indice']),
        'explication'        => $vide($saisie['explication']),
        'credit_image'       => $vide($saisie['credit_image']),
        'actif'              => $saisie['actif'] === '1' ? 1 : 0,
    ], $saisie, ''];
}

/**
 * Crée ou modifie une question ; retourne son identifiant.
 * $image : false = ne pas toucher, null = retirer, chaîne = nouvelle photo.
 * Type en base : date, sinon « photo » s'il y a une photo, sinon « texte ».
 */
function enregistrerEnigme(PDO $pdo, ?int $id, array $d, string|false|null $image, ?string $imageActuelle): int
{
    $imageFinale = $image === false ? $imageActuelle : $image;
    $type = $d['forme'] === 'date' ? 'date' : ($imageFinale ? 'photo' : 'texte');
    $valeurs = [$d['titre'], $type, $d['lieu'], $d['question'], $imageFinale, $imageFinale ? $d['credit_image'] : null,
                $d['reponse'], $d['reponses_acceptees'], $d['choix'], $d['indice'], $d['explication'], $d['niveau'], $d['actif']];
    if ($id) {
        $pdo->prepare("UPDATE enigmes SET titre = ?, type = ?, lieu = ?, question = ?, image = ?, credit_image = ?,
                              reponse = ?, reponses_acceptees = ?, choix = ?, indice = ?, explication = ?, niveau = ?, actif = ?
                       WHERE id = ?")->execute([...$valeurs, $id]);
        return $id;
    }
    // Nouvelle question : à la fin du parcours
    $ordre = (int) $pdo->query("SELECT COALESCE(MAX(ordre), 0) + 1 FROM enigmes")->fetchColumn();
    $pdo->prepare("INSERT INTO enigmes (titre, type, lieu, question, image, credit_image, reponse, reponses_acceptees,
                                        choix, indice, explication, niveau, actif, ordre)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")->execute([...$valeurs, $ordre]);
    return (int) $pdo->lastInsertId();
}

/** Monte ou descend une question d'un cran dans le parcours (échange avec sa voisine). */
function deplacerEnigme(PDO $pdo, int $id, string $sens): bool
{
    $liste = $pdo->query("SELECT id FROM enigmes ORDER BY ordre, id")->fetchAll(PDO::FETCH_COLUMN);
    $position = array_search($id, array_map('intval', $liste), true);
    $voisine = $position === false ? null : ($sens === 'haut' ? $position - 1 : $position + 1);
    if ($voisine === null || !isset($liste[$voisine])) {
        return false;
    }
    [$liste[$position], $liste[$voisine]] = [$liste[$voisine], $liste[$position]];
    // Ordre renuméroté 1, 2, 3… : plus jamais deux questions au même rang
    $maj = $pdo->prepare("UPDATE enigmes SET ordre = ? WHERE id = ?");
    foreach ($liste as $rang => $enigmeId) {
        $maj->execute([$rang + 1, $enigmeId]);
    }
    return true;
}

/** Joueurs ayant terminé chaque question et combien l'ont trouvée : [id => ['joueurs' => n, 'trouvees' => n]]. */
function statistiquesEnigmes(PDO $pdo): array
{
    $stats = [];
    foreach ($pdo->query("SELECT enigme_id, COUNT(*) AS joueurs, SUM(statut = 'resolue') AS trouvees
                          FROM enigme_scores WHERE statut IN ('resolue', 'revelee') GROUP BY enigme_id") as $l) {
        $stats[(int) $l['enigme_id']] = ['joueurs' => (int) $l['joueurs'], 'trouvees' => (int) $l['trouvees']];
    }
    return $stats;
}

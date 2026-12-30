<?php
/* =========================================================
   Signalement déjà connu : « Moi aussi »
   ---------------------------------------------------------
   Avant l'envoi, on cherche si le même problème (même sujet, même rue)
   est déjà signalé et pas encore réglé. Recherche faite par le SERVEUR,
   sans IA : rien ne part à l'extérieur.
   - Le citoyen ne voit jamais le texte, l'auteur ni le numéro de la
     demande d'un autre : seulement le sujet, la rue QU'IL A ÉCRITE,
     la période et l'étape.
   - Seuls les problèmes de l'espace public sont concernés : ni bruit ni
     stationnement (un voisin pourrait être visé), ni démarche.
   - « Moi aussi » crée SA demande, rattachée au groupe existant
     (regroupement_demandes.php). L'agent peut la détacher.
   ========================================================= */

require_once __DIR__ . '/demande_citoyen.php';
require_once __DIR__ . '/regroupement_demandes.php';   // REGROUPEMENT_MAX, journaliserAction()

const SIGNALEMENT_CONNU_JOURS = 30;
/** Deux numéros de la même rue plus éloignés que cela : ce n'est pas le même endroit. */
const SIGNALEMENT_ECART_NUMEROS = 20;
/** Action de l'historique, relue par gestion_demande.php. */
const ACTION_MOI_AUSSI = 'Même problème, indiqué par le citoyen';

const TYPES_LIEU = [
    'rue' => 'rue', 'r' => 'rue', 'avenue' => 'avenue', 'av' => 'avenue', 'ave' => 'avenue',
    'boulevard' => 'boulevard', 'bd' => 'boulevard', 'bld' => 'boulevard', 'boul' => 'boulevard',
    'place' => 'place', 'pl' => 'place', 'quai' => 'quai', 'allee' => 'allee', 'allees' => 'allee',
    'chemin' => 'chemin', 'impasse' => 'impasse', 'passage' => 'passage', 'cours' => 'cours', 'route' => 'route',
    'square' => 'square', 'parc' => 'parc', 'jardin' => 'jardin', 'pont' => 'pont', 'arret' => 'arret',
    'station' => 'station', 'gare' => 'gare', 'stade' => 'stade', 'ecole' => 'ecole', 'rond-point' => 'rond-point',
];
/** Petits mots ignorés dans un nom de rue. */
const MOTS_LIAISON = ['de', 'du', 'des', 'la', 'le', 'les', 'l', 'd'];
/** Mots qui terminent un nom de rue dans une phrase. */
const MOTS_FIN_LIEU = [
    'a', 'au', 'aux', 'en', 'et', 'est', 'sont', 'il', 'elle', 'y', 'ne', 'n', 'qui', 'que', 'depuis', 'devant', 'derriere',
    'face', 'pres', 'proche', 'cote', 'angle', 'coin', 'vers', 'niveau', 'entre', 'dans', 'sur', 'sous', 'par', 'pour', 'avec',
    'sans', 'ce', 'cette', 'c', 'un', 'une', 'mon', 'ma', 'notre', 'je', 'j', 'on', 'nous', 'plus', 'tres', 'pas', 'bis', 'ter',
    'nantes', 'casse', 'cassee', 'eteint', 'eteinte', 'clignote', 'bloque', 'bloquee', 'abime', 'abimee', 'hier', 'aujourd',
    'entree', 'sortie', 'centre', 'pieton', 'pietons', 'parking', 'stationnement', 'handicape', 'handicapes', 'bus', 'tram',
];

/** Minuscules sans accents (comparaison seulement). */
function simplifierTexte(string $t): string
{
    return strtr(mb_strtolower(str_replace('’', "'", $t), 'UTF-8'), [
        'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u',
        'ñ' => 'n', 'ÿ' => 'y', 'œ' => 'oe', 'æ' => 'ae',
    ]);
}

/** Ce sujet peut-il être comparé aux signalements des autres habitants ? */
function sujetPartageable(array $sujet): bool
{
    return ($sujet['type_code'] ?? '') === 'signalement' && (int) ($sujet['avec_lieu'] ?? 0) === 1
        && !preg_match('/bruit|nuisance|tranquill|stationnement|vehicule/', simplifierTexte((string) $sujet['libelle']));
}

/** Lieux cités dans un texte : [['type' => 'rue', 'nom' => ['crebillon'], 'numero' => 12|null, 'textes' => ['rue Crébillon']], ...]. */
function lieuxCites(string $texte): array
{
    preg_match_all('/rond-point|[\p{L}\p{N}]+|[^\p{L}\p{N}\s]/iu', $texte, $m, PREG_OFFSET_CAPTURE);
    $mots = array_map(fn ($x) => ['brut' => $x[0], 'mot' => simplifierTexte($x[0]), 'debut' => $x[1]], $m[0]);
    $lieux = [];
    foreach ($mots as $i => $depart) {
        $type = TYPES_LIEU[$depart['mot']] ?? null;
        if ($type === null) {
            continue;
        }
        $nom = [];
        $textes = [];   // texte affiché après chaque mot du nom
        for ($j = $i + 1; $j < count($mots) && count($nom) < 4; $j++) {
            $mot = $mots[$j]['mot'];
            if (in_array($mot, MOTS_LIAISON, true) || $mot === "'" || $mot === '’' || $mot === '-') {
                continue;
            }
            // Ponctuation, mot de phrase, autre rue ou numéro isolé : le nom est fini (« rue du 8 mai » est gardé)
            if (!preg_match('/^[\p{L}\p{N}]/u', $mot) || in_array($mot, MOTS_FIN_LIEU, true) || isset(TYPES_LIEU[$mot])
                || (ctype_digit($mot) && ($nom || !preg_match('/^\p{L}/u', $mots[$j + 1]['mot'] ?? '')))) {
                break;
            }
            $nom[] = $mot;
            $textes[] = substr($texte, $depart['debut'], $mots[$j]['debut'] + strlen($mots[$j]['brut']) - $depart['debut']);
        }
        if (!$nom || strlen(implode('', $nom)) < 3) {
            continue;
        }
        // Numéro juste avant (« 12 bis, rue X »)
        $numero = null;
        for ($j = $i - 1; $j >= max(0, $i - 3); $j--) {
            if (ctype_digit($mots[$j]['mot'])) {
                $numero = (int) $mots[$j]['mot'];
                break;
            }
            if (!in_array($mots[$j]['mot'], ['bis', 'ter', 'b', ','], true)) {
                break;
            }
        }
        $lieux[] = ['type' => $type, 'nom' => $nom, 'numero' => $numero, 'textes' => $textes];
    }
    return $lieux;
}

/** Deux mots identiques, à une faute de frappe près pour les mots longs. */
function motsProches(string $a, string $b): bool
{
    return $a === $b || (min(strlen($a), strlen($b)) >= 7 && levenshtein($a, $b) <= 1);
}

/** Même lieu ? « rue Bellamy » = « rue Paul Bellamy » ; « rue Jean Jaurès » ≠ « rue Jean Moulin ». */
function memeLieu(array $a, array $b): bool
{
    if ($a['type'] !== $b['type']
        || ($a['numero'] !== null && $b['numero'] !== null && abs($a['numero'] - $b['numero']) > SIGNALEMENT_ECART_NUMEROS)) {
        return false;
    }
    [$court, $long] = count($a['nom']) <= count($b['nom']) ? [$a['nom'], $b['nom']] : [$b['nom'], $a['nom']];
    $egaux = function (array $partie) use ($court): bool {
        foreach ($court as $i => $mot) {
            if (!motsProches($mot, $partie[$i])) {
                return false;
            }
        }
        return true;
    };
    return $egaux(array_slice($long, 0, count($court))) || $egaux(array_slice($long, -count($court)));
}

/** Lieu à afficher : les mots du citoyen, limités au nom commun (« rue X has been off » → « rue X »). */
function texteLieuCommun(array $mien, array $autre): string
{
    $n = count($autre['nom']);
    $prefixe = $n < count($mien['nom']) && motsProches($mien['nom'][0], $autre['nom'][0]);
    return $prefixe ? $mien['textes'][$n - 1] : end($mien['textes']);
}

/** Mots-clés du sujet présents dans un texte (libellés publics de sujets_demandes). */
function motsClesPresents(array $sujet, string $texte): array
{
    $texte = ' ' . preg_replace('/[^a-z0-9]+/', ' ', simplifierTexte($texte)) . ' ';
    return array_values(array_filter(array_map('trim', explode(',', (string) $sujet['mots_cles'])),
        fn ($mot) => $mot !== '' && preg_match('/ ' . preg_quote(trim(preg_replace('/[^a-z0-9]+/', ' ', simplifierTexte($mot))), '/') . '(s|x)? /', $texte)));
}

/**
 * Signalements ouverts qui ressemblent à celui du citoyen, le plus probable d'abord.
 * Usage INTERNE (contient des numéros de demandes) : au navigateur, seulement carteSignalementConnu().
 */
function signalementsConnus(PDO $pdo, array $sujet, string $lieu, string $message, int $citoyenId): array
{
    $lieux = lieuxCites($lieu);
    if (!sujetPartageable($sujet) || !$lieux) {
        return [];
    }
    // p : demande principale (la demande elle-même si elle est seule)
    $stmt = $pdo->prepare("SELECT d.id, d.citoyen_id, d.message, d.sujet_id, td.code AS type_code,
                                  p.id AS principale, p.statut, p.created_at
                           FROM demandes d
                           JOIN demandes p ON p.id = COALESCE(d.demande_principale_id, d.id)
                           LEFT JOIN types_demandes td ON td.id = d.type_id
                           WHERE d.service_id = ? AND p.service_id = d.service_id
                             AND d.statut NOT IN ('resolue', 'cloturee') AND p.statut NOT IN ('resolue', 'cloturee')
                             AND d.created_at >= NOW() - INTERVAL " . SIGNALEMENT_CONNU_JOURS . " DAY
                             AND (d.sujet_id = ? OR (d.sujet_id IS NULL AND td.code = 'signalement'))
                           ORDER BY p.created_at, p.id, d.id LIMIT 500");
    $stmt->execute([(int) $sujet['service_id'], (int) $sujet['id']]);

    $mesMots = motsClesPresents($sujet, $message);
    $trouves = [];
    foreach ($stmt as $d) {
        $texte = (string) $d['message'];
        $mots = motsClesPresents($sujet, $texte);
        // Demande préparée par l'assistant : pas de sujet enregistré, ses mots doivent correspondre
        if ($d['sujet_id'] === null && !$mots) {
            continue;
        }
        // Formulaire : le lieu est sur la première ligne ; assistant : dans le texte
        $source = preg_match('/^Lieu : (.+)$/mu', $texte, $m) ? $m[1] : $texte;
        $commun = null;
        foreach (lieuxCites($source) as $autre) {
            foreach ($lieux as $mien) {
                if ($commun === null && memeLieu($mien, $autre)) {
                    $commun = texteLieuCommun($mien, $autre);
                }
            }
        }
        if ($commun === null) {
            continue;
        }
        $id = (int) $d['principale'];
        $motsCommuns = array_values(array_intersect($mesMots, $mots));
        $trouves[$id] ??= ['principale' => $id, 'ma_demande' => null, 'lieu' => $commun, 'mot' => null,
                           'statut' => $d['statut'], 'created_at' => $d['created_at']];
        $trouves[$id]['mot'] ??= $motsCommuns[0] ?? null;
        if ((int) $d['citoyen_id'] === $citoyenId) {
            $trouves[$id]['ma_demande'] = (int) $d['id'];
        }
    }
    // Déjà signalé par ce citoyen, puis même mot (« nid-de-poule »), puis le plus ancien
    $trouves = array_values($trouves);
    usort($trouves, fn ($a, $b) => [$a['ma_demande'] === null, $a['mot'] === null, $a['created_at'], $a['principale']]
                               <=> [$b['ma_demande'] === null, $b['mot'] === null, $b['created_at'], $b['principale']]);
    return $trouves;
}

/** Ce que le navigateur reçoit : aucune donnée d'un autre habitant, aucun numéro de demande (sauf la sienne). */
function carteSignalementConnu(array $connu, array $sujet): array
{
    $recent = strtotime($connu['created_at']) >= strtotime('-7 days');
    return [
        'probleme'   => $connu['mot'] ?? $sujet['libelle'],
        'lieu'       => $connu['lieu'],
        'service'    => $sujet['nom_service'],
        'quand'      => $recent ? 'cette semaine' : 'ces dernières semaines',
        'recent'     => $recent,
        'en_charge'  => in_array($connu['statut'], ['en_cours', 'en_attente'], true),
        'ma_demande' => $connu['ma_demande'],
    ];
}

/** Sujet d'un signalement préparé par l'assistant : celui du service dont les mots-clés reviennent le plus. */
function sujetDuBrouillon(PDO $pdo, array $brouillon): ?array
{
    if (($brouillon['type'] ?? '') !== 'signalement' || empty($brouillon['service_id'])) {
        return null;
    }
    $meilleur = null;
    $score = 0;
    foreach (sujetsDemande($pdo) as $sujet) {
        $n = (int) $sujet['service_id'] === (int) $brouillon['service_id'] && $sujet['type_code'] === 'signalement'
            ? count(motsClesPresents($sujet, ($brouillon['titre'] ?? '') . ' ' . $brouillon['description'])) : 0;
        if ($n > $score) {
            [$meilleur, $score] = [$sujet, $n];
        }
    }
    return $meilleur;
}

/**
 * « Moi aussi » : rattache la demande que le citoyen vient de créer au signalement connu.
 * $principaleId vient de la session (jamais du navigateur) et doit figurer dans $connus, recalculé à l'envoi.
 * Retourne false si le lien n'est plus possible : la demande reste alors une demande normale.
 */
function rattacherMoiAussi(PDO $pdo, int $demandeId, int $principaleId, array $connus): bool
{
    if ($principaleId <= 0 || $principaleId === $demandeId || !in_array($principaleId, array_column($connus, 'principale'), true)) {
        return false;
    }
    try {
        if (1 + count(demandesRegroupees($pdo, $principaleId)) >= REGROUPEMENT_MAX) {
            journaliserAction($pdo, $demandeId, 0, ACTION_MOI_AUSSI, "Même problème que DEM-{$principaleId}, dont le groupe est complet : demande laissée seule.");
            return false;
        }
        // L'agent de la principale suit aussi cette demande (comme pour un regroupement fait par un agent)
        $pdo->prepare("UPDATE demandes d JOIN demandes p ON p.id = ?
                       SET d.demande_principale_id = p.id, d.agent_id = p.agent_id
                       WHERE d.id = ? AND p.demande_principale_id IS NULL")->execute([$principaleId, $demandeId]);
        journaliserAction($pdo, $demandeId, 0, ACTION_MOI_AUSSI, "Rattachée à DEM-{$principaleId} (bouton « Moi aussi »). À détacher si ce n’est pas le même problème.");
        journaliserAction($pdo, $principaleId, 0, 'Un autre citoyen signale le même problème', "DEM-{$demandeId} a rejoint le groupe (bouton « Moi aussi »).");
        return true;
    } catch (PDOException $e) {
        error_log('rattacherMoiAussi : rattachement impossible');   // la demande du citoyen est déjà créée
        return false;
    }
}

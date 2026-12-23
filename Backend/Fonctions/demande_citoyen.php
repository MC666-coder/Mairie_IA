<?php
/* =========================================================
   Création d'une demande par un citoyen
   ---------------------------------------------------------
   Valeurs partagées entre le formulaire (Frontend/nouvelle_demande.php)
   et son traitement (Frontend/traitement_nouvelle_demande.php) :
   une seule liste, donc pas de décalage entre ce qui est proposé et ce qui est accepté.
   ========================================================= */

/** Types proposés au citoyen (codes de la table types_demandes). */
const TYPES_DEMANDE = [
    'plainte'    => ['libelle' => 'Plainte',    'icone' => 'alerte',   'aide' => 'Un problème à signaler'],
    'question'   => ['libelle' => 'Question',   'icone' => 'aide',     'aide' => 'Besoin d’une information'],
    'suggestion' => ['libelle' => 'Suggestion', 'icone' => 'ampoule',  'aide' => 'Une idée pour la commune'],
];

/**
 * Priorités possibles pour un citoyen ('urgente', en rouge, est réservée aux agents).
 * Couleurs : gris (basse), bleu du site (normale), orange (haute, comme la pastille
 * COULEURS_PRIORITE du tableau de bord). Le rouge reste pour les erreurs et l'urgence.
 * Classes Tailwind écrites en entier pour que la compilation les trouve.
 */
const PRIORITES_DEMANDE = [
    'basse' => [
        'libelle' => 'Basse',
        'aide'    => 'Ça peut attendre',
        'point'   => 'text-slate-400',
        'choisi'  => 'has-[:checked]:bg-slate-100 has-[:checked]:ring-slate-500 has-[:checked]:text-slate-800',
    ],
    'normale' => [
        'libelle' => 'Normale',
        'aide'    => 'Le cas le plus courant',
        'point'   => 'text-[#003b8e]',
        'choisi'  => 'has-[:checked]:bg-[#e6eef9] has-[:checked]:ring-[#003b8e] has-[:checked]:text-[#003b8e]',
    ],
    'haute' => [
        'libelle' => 'Haute',
        'aide'    => 'Gêne importante ou risque',
        'point'   => 'text-orange-500',
        'choisi'  => 'has-[:checked]:bg-orange-50 has-[:checked]:ring-orange-500 has-[:checked]:text-orange-700',
    ],
];

/** Longueur du message (en caractères). */
const MESSAGE_MIN = 10;
const MESSAGE_MAX = 2000;

/** Icône d'un service, d'après son nom (icône « mairie » si aucun mot ne correspond). */
function iconeService(string $nom): string
{
    $correspondances = [
        'social'        => 'coeur',
        'cimeti'        => 'pousse',
        'communication' => 'megaphone',
        'culture'       => 'musique',
        'environnement' => 'feuille',
        'civil'         => 'carte-identite',
        'nement'        => 'calendrier', // Événementiel
        'finance'       => 'euro',
        'police'        => 'bouclier',
        'humaines'      => 'groupe',
        'scolaire'      => 'ecole',
        'transport'     => 'bus',
        'urbanisme'     => 'maison',
        'voirie'        => 'cone',
    ];
    $nom = mb_strtolower($nom, 'UTF-8');
    foreach ($correspondances as $mot => $icone) {
        if (str_contains($nom, $mot)) {
            return $icone;
        }
    }
    return 'mairie';
}

/* ---------------------------------------------------------
   Formulaire par nature de demande (migration 031)
   Le citoyen décrit sa demande, l'IA propose nature + sujet
   (Backend/chatbot/proposer_sujet.php), il valide ou choisit
   dans les tuiles. Le SUJET décide du service et de la nature.
--------------------------------------------------------- */

/** Natures proposées (codes de types_demandes), dans l'ordre d'affichage. */
const NATURES_DEMANDE = [
    'signalement' => ['libelle' => 'Signaler un problème',  'icone' => 'alerte',       'aide' => 'Éclairage, voirie, propreté…'],
    'question'    => ['libelle' => 'Poser une question',    'icone' => 'aide',         'aide' => 'Besoin d’une information'],
    'demarche'    => ['libelle' => 'Faire une démarche',    'icone' => 'carte-identite', 'aide' => 'Acte, inscription, réservation…'],
    'plainte'     => ['libelle' => 'Faire une réclamation', 'icone' => 'conversation', 'aide' => 'Un service qui ne va pas'],
    'suggestion'  => ['libelle' => 'Proposer une idée',     'icone' => 'ampoule',      'aide' => 'Pour améliorer la commune'],
    'autre'       => ['libelle' => 'Autre demande',         'icone' => 'mairie',       'aide' => 'Rien ne correspond'],
];

/** Longueur du lieu (adresse ou endroit précis). */
const LIEU_MIN = 3;
const LIEU_MAX = 150;

/** Sujets actifs avec leur service, triés par nature puis par ordre. */
function sujetsDemande(PDO $pdo): array
{
    try {
        return $pdo->query("SELECT sj.id, sj.type_code, sj.libelle, sj.mots_cles, sj.avec_lieu, sj.service_id, s.nom_service
                            FROM sujets_demandes sj JOIN services s ON s.id = sj.service_id
                            WHERE sj.actif = 1 ORDER BY sj.type_code, sj.ordre, sj.libelle")->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('sujetsDemande : table sujets_demandes absente (migration 031 ?)');
        return [];
    }
}

/** Un sujet actif par son id (null s'il n'existe pas ou n'est plus proposé). */
function sujetDemande(PDO $pdo, int $id): ?array
{
    foreach (sujetsDemande($pdo) as $sujet) {
        if ((int) $sujet['id'] === $id && isset(NATURES_DEMANDE[$sujet['type_code']])) {
            return $sujet;
        }
    }
    return null;
}

/** Lieu saisi : une ligne, espaces resserrés, sans balise. */
function lieuDemande(mixed $v): string
{
    $v = is_string($v) ? strip_tags($v) : '';
    return trim(mb_substr(preg_replace('/\s+/u', ' ', $v) ?? '', 0, LIEU_MAX, 'UTF-8'));
}

<?php
/* =========================================================
   Public visé par un événement (colonnes public_vise, age_min,
   age_max — migration 012). Partagé par :
       Frontend/evenement.php            (badge et bande de couleur)
       Backend/Fonctions/evenements_agent.php (formulaire agent)

   clé => [libellé, icône (icones.php), badge, bande de couleur]
   La couleur est TOUJOURS accompagnée de l'icône et du texte
   (accessibilité : ne pas compter sur la couleur seule).
   Classes Tailwind écrites en entier : le compilateur ne repère pas
   les classes construites par morceaux.
   ========================================================= */

const PUBLICS_EVENEMENT = [
    'tout_public' => ['Tout public', 'groupe',      'bg-blue-50 text-blue-900 ring-blue-700/20',       'bg-[#003b8e]'],
    'enfants'     => ['Enfants',     'ecole',       'bg-amber-50 text-amber-900 ring-amber-600/30',    'bg-amber-500'],
    'jeunes'      => ['Jeunes',      'trophee',     'bg-violet-50 text-violet-900 ring-violet-600/25', 'bg-violet-500'],
    'familles'    => ['Familles',    'maison',      'bg-teal-50 text-teal-900 ring-teal-600/25',       'bg-teal-500'],
    'adultes'     => ['Adultes',     'utilisateur', 'bg-sky-50 text-sky-900 ring-sky-600/25',          'bg-sky-500'],
    'seniors'     => ['Seniors',     'coeur',       'bg-rose-50 text-rose-900 ring-rose-600/25',       'bg-rose-500'],
];

/** Adresse de recherche Google Maps (préfixe commun à PHP et au JavaScript du formulaire agent). */
const URL_CARTE = 'https://www.google.com/maps/search/?api=1&query=';

/**
 * Lien Google Maps d'un événement : l'adresse (numéro et rue) si elle est connue,
 * sinon le nom du lieu, toujours suivi de la commune. '' si les deux sont vides.
 */
function lienCarteEvenement(?string $lieu, ?string $adresse, string $commune): string
{
    $recherche = trim((string) $adresse) !== '' ? trim((string) $adresse) : trim((string) $lieu);
    return $recherche === '' ? '' : URL_CARTE . rawurlencode($recherche . ', ' . $commune);
}

/** Âge maximal accepté dans le formulaire. */
const AGE_MAX_EVENEMENT = 120;

/** « 8-14 ans », « dès 70 ans », « jusqu'à 10 ans » ou '' si aucun âge. */
function texteAges(?int $min, ?int $max): string
{
    if ($min !== null && $max !== null) {
        return $min === $max ? "$min ans" : "$min-$max ans";
    }
    if ($min !== null) {
        return "dès $min ans";
    }
    return $max !== null ? "jusqu’à $max ans" : '';
}

/** Libellé complet du public : « Jeunes · 8-14 ans » ('' si rien n'est précisé). */
function textePublic(array $evenement): string
{
    $libelle = PUBLICS_EVENEMENT[(string) ($evenement['public_vise'] ?? '')][0] ?? '';
    $ages = texteAges(
        isset($evenement['age_min']) ? (int) $evenement['age_min'] : null,
        isset($evenement['age_max']) ? (int) $evenement['age_max'] : null
    );
    return trim($libelle . ($libelle !== '' && $ages !== '' ? ' · ' : '') . $ages);
}

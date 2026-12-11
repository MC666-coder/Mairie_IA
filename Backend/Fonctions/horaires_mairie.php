<?php
/* =========================================================
   Horaires d'ouverture de la mairie
   ---------------------------------------------------------
   Une seule source pour les pages « La mairie » et « Contacts » :
   - les jours et créneaux d'ouverture
   - etatOuverture() : « Ouvert maintenant · Ferme à 12h00 »
     ou « Fermé · Ouvre lundi à 8h30 », à l'heure de Paris
   - les 11 jours fériés français (Pâques calculé) : la mairie est
     fermée ces jours-là, même en semaine
   ========================================================= */

const JOURS_OUVERTS = [1, 2, 3, 4, 5]; // 1 = lundi … 7 = dimanche
// Heures au format « HH:MM » : comparer deux chaînes de ce format revient à comparer les heures
const CRENEAUX = [['08:30', '12:00'], ['13:30', '17:00']];

/** "08:30" → "8h30" */
function heureLisible(string $heure): string
{
    return ltrim(str_replace(':', 'h', $heure), '0');
}

/** « du lundi au vendredi, de 8h30 à 12h00 et de 13h30 à 17h00 » */
function horairesLisibles(): string
{
    $noms = [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];
    $jours = JOURS_OUVERTS;
    $suite = $jours === range(min($jours), max($jours));
    $texteJours = $suite ? 'du ' . $noms[min($jours)] . ' au ' . $noms[max($jours)]
                         : implode(', ', array_map(fn ($j) => $noms[$j], $jours));
    $creneaux = array_map(fn ($c) => 'de ' . heureLisible($c[0]) . ' à ' . heureLisible($c[1]), CRENEAUX);
    return $texteJours . ', ' . implode(' et ', $creneaux);
}

/** Date du dimanche de Pâques (algorithme de Meeus, calendrier grégorien). */
function datePaques(int $annee): DateTimeImmutable
{
    $a = $annee % 19; $b = intdiv($annee, 100); $c = $annee % 100;
    $d = intdiv($b, 4); $e = $b % 4; $f = intdiv($b + 8, 25); $g = intdiv($b - $f + 1, 3);
    $h = (19 * $a + $b - $d - $g + 15) % 30;
    $i = intdiv($c, 4); $k = $c % 4;
    $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
    $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $mois = intdiv($h + $l - 7 * $m + 114, 31);
    $jour = (($h + $l - 7 * $m + 114) % 31) + 1;
    return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $annee, $mois, $jour), new DateTimeZone('Europe/Paris'));
}

/**
 * Jours fériés en France métropolitaine (hors Alsace-Moselle).
 * @return array<string, string> 'Y-m-d' => nom
 */
function joursFeries(int $annee): array
{
    $paques = datePaques($annee);
    $feries = [
        "$annee-01-01" => 'Jour de l’An',
        $paques->modify('+1 day')->format('Y-m-d')  => 'Lundi de Pâques',
        "$annee-05-01" => 'Fête du Travail',
        "$annee-05-08" => 'Victoire 1945',
        $paques->modify('+39 days')->format('Y-m-d') => 'Ascension',
        $paques->modify('+50 days')->format('Y-m-d') => 'Lundi de Pentecôte',
        "$annee-07-14" => 'Fête nationale',
        "$annee-08-15" => 'Assomption',
        "$annee-11-01" => 'Toussaint',
        "$annee-11-11" => 'Armistice 1918',
        "$annee-12-25" => 'Noël',
    ];
    ksort($feries);
    return $feries;
}

/** Nom du jour férié, ou null si c'est un jour normal. */
function jourFerie(DateTimeImmutable $jour): ?string
{
    return joursFeries((int) $jour->format('Y'))[$jour->format('Y-m-d')] ?? null;
}

/** La mairie ouvre-t-elle ce jour-là (jour de semaine prévu et pas férié) ? */
function jourOuvert(DateTimeImmutable $jour): bool
{
    return in_array((int) $jour->format('N'), JOURS_OUVERTS, true) && jourFerie($jour) === null;
}

/**
 * Prochains jours fériés tombant un jour d'ouverture (mairie fermée).
 * @return list<array{date: DateTimeImmutable, nom: string}>
 */
function prochainesFermeturesFeriees(DateTimeImmutable $depuis, int $jours = 60): array
{
    $liste = [];
    $fin = $depuis->modify("+$jours days")->format('Y-m-d');
    foreach ([(int) $depuis->format('Y'), (int) $depuis->format('Y') + 1] as $annee) {
        foreach (joursFeries($annee) as $date => $nom) {
            $d = new DateTimeImmutable($date, new DateTimeZone('Europe/Paris'));
            if ($date >= $depuis->format('Y-m-d') && $date <= $fin && in_array((int) $d->format('N'), JOURS_OUVERTS, true)) {
                $liste[] = ['date' => $d, 'nom' => $nom];
            }
        }
    }
    return $liste;
}

/**
 * Indique si la mairie est ouverte maintenant, et sinon quand elle rouvre.
 * L'heure est prise à Paris : le serveur peut être réglé sur un autre fuseau (ex. UTC).
 *
 * @return array{ouvert: bool, texte: string, detail: string}
 */
function etatOuverture(?DateTimeImmutable $maintenant = null): array
{
    $maintenant ??= new DateTimeImmutable('now', new DateTimeZone('Europe/Paris'));
    $jour  = (int) $maintenant->format('N');
    $heure = $maintenant->format('H:i');

    $ferie = jourFerie($maintenant);

    if (jourOuvert($maintenant)) {
        foreach (CRENEAUX as [$debut, $fin]) {
            if ($heure >= $debut && $heure < $fin) {
                return ['ouvert' => true, 'texte' => 'Ouvert maintenant', 'detail' => 'Ferme à ' . heureLisible($fin)];
            }
            if ($heure < $debut) {
                return ['ouvert' => false, 'texte' => 'Fermé', 'detail' => 'Ouvre à ' . heureLisible($debut)];
            }
        }
    }

    // Après la fermeture ou le week-end : prochain jour ouvert
    $noms = [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];
    $suivant = $maintenant;
    do {
        $suivant = $suivant->modify('+1 day');
    } while (!jourOuvert($suivant));
    $quand = $suivant->format('Y-m-d') === $maintenant->modify('+1 day')->format('Y-m-d')
        ? 'demain'
        : $noms[(int) $suivant->format('N')];

    if ($quand !== 'demain' && $suivant->diff($maintenant)->days >= 6) {
        $quand .= ' ' . $suivant->format('j') . '/' . $suivant->format('m');   // plus d'une semaine : on précise la date
    }

    return ['ouvert' => false, 'texte' => $ferie ? 'Fermé (' . $ferie . ')' : 'Fermé',
            'detail' => 'Ouvre ' . $quand . ' à ' . heureLisible(CRENEAUX[0][0])];
}

/** Pastille HTML « Ouvert maintenant » (verte) ou « Fermé » (grise), suivie du détail. */
function pastilleOuverture(array $etat): string
{
    $couleurs = $etat['ouvert']
        ? ['bg-green-50 text-green-700 ring-green-600/20', 'bg-green-500']
        : ['bg-slate-100 text-slate-700 ring-slate-500/20', 'bg-slate-400'];
    return '<span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-semibold ring-1 ' . $couleurs[0] . '">'
        . '<span class="size-2 rounded-full ' . $couleurs[1] . '"></span> ' . htmlspecialchars($etat['texte'], ENT_QUOTES, 'UTF-8') . '</span>'
        . ' <span class="text-sm text-slate-500">' . htmlspecialchars($etat['detail'], ENT_QUOTES, 'UTF-8') . '</span>';
}

<?php
/* =========================================================
   « Ajouter à mon agenda » : fichier .ics d'un événement public
   ---------------------------------------------------------
   GET, lecture seule, sans connexion. Même règle que la page de
   l'événement : seuls les événements publiés ET visibles sont servis.
   Le fichier s'ouvre dans l'agenda du téléphone ou de l'ordinateur.
   ========================================================= */
require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Config/app.php'; // APP_URL, NOM_COMMUNE
require_once __DIR__ . '/../Backend/Fonctions/evenements_publics.php';

header('X-Content-Type-Options: nosniff');

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$evenement = null;
if ($id) {
    try {
        $evenement = evenementPublic($pdo, $id);
    } catch (PDOException $e) {
        error_log("evenement_ics : lecture impossible");
    }
}
if (!$evenement) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Cet événement n'existe pas ou n'est plus publié.";
    exit;
}

/** Texte iCalendar : antislash, point-virgule, virgule et retours à la ligne échappés (RFC 5545). */
function texteIcs(string $texte): string
{
    $texte = str_replace(["\r\n", "\r"], "\n", $texte);
    return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\;', '\,', '\n'], $texte);
}

/** Lignes de 75 octets maximum, suite précédée d'un espace (sans couper un caractère UTF-8). */
function plierLigneIcs(string $ligne): string
{
    $resultat = '';
    $courante = '';
    foreach (mb_str_split($ligne, 1, 'UTF-8') as $car) {
        if (strlen($courante) + strlen($car) > 74) {
            $resultat .= $courante . "\r\n ";
            $courante = '';
        }
        $courante .= $car;
    }
    return $resultat . $courante;
}

/** Date de la base (heure de Paris) → UTC au format iCalendar. */
function dateIcs(string $date): string
{
    return (new DateTimeImmutable($date, new DateTimeZone('Europe/Paris')))
        ->setTimezone(new DateTimeZone('UTC'))
        ->format('Ymd\THis\Z');
}

$hote = parse_url(APP_URL, PHP_URL_HOST) ?: 'mairie.local';
$lien = url_app('Frontend/evenement.php?id=' . (int) $evenement['id']);
$description = ($evenement['version_courte'] ?: $evenement['description']) . "\n\n" . $lien;

$lignes = [
    'BEGIN:VCALENDAR',
    'VERSION:2.0',
    'PRODID:-//' . texteIcs(NOM_COMMUNE) . '//Agenda municipal//FR',
    'CALSCALE:GREGORIAN',
    'METHOD:PUBLISH',
    'BEGIN:VEVENT',
    'UID:evenement-' . (int) $evenement['id'] . '@' . $hote,
    'DTSTAMP:' . gmdate('Ymd\THis\Z'),
    'DTSTART:' . dateIcs($evenement['date_debut']),
    'DTEND:' . dateIcs($evenement['date_fin']),
    'SUMMARY:' . texteIcs($evenement['titre']),
    'DESCRIPTION:' . texteIcs($description),
    'URL:' . $lien,
];
// Lieu complet : « Salle des fêtes, 12 rue de la Plage, Commune » (parties connues seulement)
$morceaux = array_filter([trim((string) ($evenement['lieu'] ?? '')), trim((string) ($evenement['adresse'] ?? ''))],
    fn ($m) => $m !== '');
if ($morceaux) {
    $lignes[] = 'LOCATION:' . texteIcs(implode(', ', $morceaux) . ', ' . NOM_COMMUNE);
}
$lignes[] = 'END:VEVENT';
$lignes[] = 'END:VCALENDAR';

header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: attachment; filename="evenement-' . (int) $evenement['id'] . '.ics"');
header('Cache-Control: no-store');
echo implode("\r\n", array_map('plierLigneIcs', $lignes)) . "\r\n";

<?php
/* =========================================================
   BANDEAU « EN BREF » DE L'ACCUEIL (Frontend/index.php)
   ---------------------------------------------------------
   Messages courts qui défilent sous les cartes de l'accueil,
   tous tirés des vraies données du site :
     - la mairie : ouverte ou fermée maintenant (horaires_mairie.php)
     - les chantiers en cours et à venir (travaux_publics.php)
     - les événements des 14 prochains jours (evenements_publics.php)
     - les actualités publiées depuis moins de 30 jours (table news)
   Chaque message est un lien vers la page qui le détaille.
   ========================================================= */

require_once __DIR__ . '/icones.php';
require_once __DIR__ . '/horaires_mairie.php';
require_once __DIR__ . '/travaux_publics.php';
require_once __DIR__ . '/evenements_publics.php';
require_once __DIR__ . '/actualites.php';

const BANDEAU_CHANTIERS_MAX   = 4;
const BANDEAU_EVENEMENTS_MAX  = 3;
const BANDEAU_EVENEMENTS_JOURS = 14;
const BANDEAU_ACTUS_MAX       = 2;
const BANDEAU_ACTUS_JOURS     = 30;

/** « 16 janv. » */
function dateCourte(string $date): string
{
    $mois = ['', 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    $t = strtotime($date);
    return date('j', $t) . ' ' . $mois[(int) date('n', $t)];
}

/** « jusqu’au 16 janv. » (chantier en cours) ou « du 2 févr. au 20 mars. » (à venir), toujours terminé par un point. */
function periodeChantier(array $chantier): string
{
    $periode = $chantier['statut'] === 'en_cours'
        ? 'jusqu’au ' . dateCourte($chantier['date_fin'])
        : 'du ' . dateCourte($chantier['date_debut']) . ' au ' . dateCourte($chantier['date_fin']);
    return $periode . (str_ends_with($periode, '.') ? '' : '.'); // « 16 janv. » finit déjà par un point
}

/** « Sam. 6 déc. à 14h » ; l'heure est omise pour un événement qui commence à minuit (journée entière). */
function dateEvenementCourte(string $date): string
{
    $jours = ['Dim.', 'Lun.', 'Mar.', 'Mer.', 'Jeu.', 'Ven.', 'Sam.'];
    $t = strtotime($date);
    $heure = date('H:i', $t) === '00:00' ? '' : ' à ' . (date('i', $t) === '00' ? date('G\h', $t) : date('G\hi', $t));
    return $jours[(int) date('w', $t)] . ' ' . dateCourte($date) . $heure;
}

/**
 * Messages du bandeau, dans l'ordre d'affichage.
 *
 * @param array $chantiers résultat de travauxPublics() (déjà lu par l'accueil)
 * @return list<array{type: string, etiquette: string, texte: string, lien: string}>
 */
function messagesBandeau(PDO $pdo, array $chantiers, ?DateTimeImmutable $maintenant = null): array
{
    $maintenant ??= new DateTimeImmutable('now', new DateTimeZone('Europe/Paris'));
    $messages = [];

    // 1) La mairie, ouverte ou fermée en ce moment
    $etat = etatOuverture($maintenant);
    $messages[] = [
        'type'      => 'mairie',
        'etiquette' => 'Mairie',
        'texte'     => ($etat['ouvert'] ? 'La mairie est ouverte' : 'La mairie est fermée') . ' · ' . lcfirst($etat['detail']),
        'lien'      => 'Contacts.php',
    ];

    // 2) Les chantiers (déjà triés : en cours d'abord)
    foreach (array_slice($chantiers, 0, BANDEAU_CHANTIERS_MAX) as $c) {
        $messages[] = [
            'type'      => 'travaux',
            'etiquette' => $c['statut'] === 'en_cours' ? 'Travaux' : 'Travaux à venir',
            'texte'     => $c['rue'] . ' : ' . resumeChantier($c) . ' ' . periodeChantier($c),
            'lien'      => 'travaux.php?chantier=' . (int) $c['id'],
        ];
    }

    // 3) Les événements des prochains jours (ou en cours)
    try {
        $limite = $maintenant->modify('+' . BANDEAU_EVENEMENTS_JOURS . ' days')->format('Y-m-d H:i:s');
        foreach (evenementsPublics($pdo, ['a_venir' => true], 20) as $e) {
            if ($e['date_debut'] > $limite || count(array_filter($messages, fn ($m) => $m['type'] === 'evenement')) >= BANDEAU_EVENEMENTS_MAX) {
                break; // triés par date de début
            }
            $enCours = strtotime($e['date_debut']) <= $maintenant->getTimestamp();
            $messages[] = [
                'type'      => 'evenement',
                'etiquette' => 'Agenda',
                'texte'     => ($enCours ? 'En ce moment' : dateEvenementCourte($e['date_debut']))
                             . ' : ' . $e['titre'] . (!empty($e['lieu']) ? ' · ' . $e['lieu'] : ''),
                'lien'      => 'evenement.php?id=' . (int) $e['id'],
            ];
        }
    } catch (PDOException $e) {
        error_log('bandeau : événements illisibles');
    }

    // 4) Les dernières actualités publiées
    try {
        $stmt = $pdo->prepare("SELECT id, titre FROM news
                               WHERE " . CONDITION_ACTUALITE_PUBLIQUE . "
                                 AND date_publication >= NOW() - INTERVAL ? DAY
                               ORDER BY date_publication DESC LIMIT " . BANDEAU_ACTUS_MAX);
        $stmt->execute([BANDEAU_ACTUS_JOURS]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $n) {
            $messages[] = [
                'type'      => 'actualite',
                'etiquette' => 'Actualité',
                'texte'     => $n['titre'],
                'lien'      => 'actualite_details.php?id=' . (int) $n['id'],
            ];
        }
    } catch (PDOException $e) {
        error_log('bandeau : actualités illisibles');
    }

    return $messages;
}

/** Une liste de messages ; $copie = la 2e liste qui sert à boucler le défilement (cachée aux lecteurs d'écran). */
function listeBandeau(array $messages, bool $copie = false): string
{
    $html = '<ul class="bandeau-liste"' . ($copie ? ' aria-hidden="true"' : '') . '>';
    foreach ($messages as $m) {
        $html .= '<li><a href="' . htmlspecialchars($m['lien'], ENT_QUOTES, 'UTF-8') . '"' . ($copie ? ' tabindex="-1"' : '')
               . ' class="bandeau-message bandeau-' . htmlspecialchars($m['type'], ENT_QUOTES, 'UTF-8') . '">'
               . '<span class="bandeau-etiquette">' . htmlspecialchars($m['etiquette'], ENT_QUOTES, 'UTF-8') . '</span> '
               . htmlspecialchars($m['texte'], ENT_QUOTES, 'UTF-8') . '</a></li>';
    }
    return $html . '</ul>';
}

/**
 * Bandeau complet. Vide s'il n'y a aucun message.
 * Plus d'un message : il défile (pause au survol, au clavier et par le bouton ;
 * immobile si le visiteur a demandé moins d'animations).
 */
function bandeauAccueil(array $messages): string
{
    if (!$messages) {
        return '';
    }
    $defile = count($messages) > 1;
    $duree  = max(25, 9 * count($messages)); // secondes pour un tour : vitesse de lecture constante

    $html = '<section class="bandeau-infos' . ($defile ? '' : ' bandeau-fixe') . '" aria-label="En bref">'
          . '<span class="bandeau-titre">En bref</span>'
          . '<div class="bandeau-fenetre">'
          . '<div class="bandeau-piste" style="--duree-bandeau: ' . $duree . 's">'
          . listeBandeau($messages)
          . ($defile ? listeBandeau($messages, true) : '')
          . '</div></div>';
    if ($defile) {
        $html .= '<button type="button" class="bandeau-pause" aria-pressed="false" aria-label="Mettre le défilement en pause">'
               . icone('pause', 'bandeau-icone-pause') . icone('lecture', 'bandeau-icone-lecture') . '</button>';
    }
    return $html . '</section>';
}

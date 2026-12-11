<?php
/* =========================================================
   Connaissances de la commune pour l'IA citoyen (accueil 24 h/24)
   ---------------------------------------------------------
   Ce que l'IA sait, du plus sûr au plus général :
     1. MAINTENANT : date, heure, mairie ouverte ou fermée ;
     2. LA MAIRIE : coordonnées et horaires, LUS AU MÊME ENDROIT que
        la page Contacts (app.php, horaires_mairie.php) : l'IA et le
        site ne peuvent plus se contredire ;
     3. PAGES DU SITE : les liens qu'elle peut proposer ;
     4. fiches de la mairie (ia_conn_ville), services, travaux (avec
        les bus touchés), événements, actualités ;
     5. DÉMARCHES COURANTES EN FRANCE (demarches_nationales.php).
   Aucune donnée personnelle n'est lue ici. Chaque section porte un
   identifiant [SOURCE: ...] pour que l'IA sache d'où vient une information.
   ========================================================= */

require_once __DIR__ . '/app.php';                                // NOM_COMMUNE, coordonnées (.env)
require_once __DIR__ . '/demarches_nationales.php';
require_once __DIR__ . '/../Fonctions/horaires_mairie.php';      // JOURS_OUVERTS, CRENEAUX, etatOuverture()
require_once __DIR__ . '/../Fonctions/publics_evenement.php';    // textePublic()

/** Taille maximale du texte envoyé à l'IA (maîtrise du coût et du délai). */
const CONNAISSANCES_MAX_CARACTERES = 32000;

/** Pages du site que l'IA peut proposer en lien : fichier => à quoi elle sert. */
const PAGES_SITE_IA = [
    'Contacts.php'                  => 'adresse, téléphone, e-mail et horaires de la mairie',
    'mairie.php'                    => 'présentation de la mairie et de ses services',
    'Services.php'                  => 'liste des services municipaux, avec recherche',
    'agenda.php'                    => 'agenda des événements de la commune',
    'travaux.php'                   => 'carte des chantiers, bus déviés et arrêts non desservis',
    'Actualites.php'                => 'actualités de la mairie',
    'Newsletter.php'                => 'inscription à la newsletter (confirmation par e-mail)',
    'Portail_citoyen.php'           => 'tableau de bord du citoyen : ses demandes et ses notifications (cloche)',
    'nouvelle_demande.php'          => 'créer une demande soi-même (compte nécessaire)',
    'connexion_citoyen.php'         => 'se connecter à son espace citoyen',
    'choix_inscription.php'         => 'créer un compte citoyen (gratuit)',
    'Jeu-enigme.php'                => 'jeu du patrimoine (quiz)',
    'mes_donnees.php'               => 'mes données personnelles : télécharger ou demander l’effacement (RGPD)',
    'politique-confidentialite.php' => 'politique de confidentialité',
    'mentions-legales.php'          => 'mentions légales',
    'accessibilite.php'             => 'déclaration d’accessibilité',
];

/** « lundi 14 décembre 2026 à 9h05 » (heure de Paris). */
function dateHeureLisible(DateTimeImmutable $d): string
{
    $jours = ['', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
    $mois  = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août',
              'septembre', 'octobre', 'novembre', 'décembre'];
    return $jours[(int) $d->format('N')] . ' ' . $d->format('j') . ' ' . $mois[(int) $d->format('n')] . ' '
         . $d->format('Y') . ' à ' . $d->format('G\hi');
}

/**
 * Les 8 prochains jours, déjà calculés (jour de la semaine, date avec l'année,
 * mairie ouverte ou non) : l'IA n'a aucun calcul de date à faire, source
 * habituelle d'erreurs (mauvais jour de la semaine, mauvaise année).
 * « Calendrier : aujourd'hui samedi 12/12/2026 (mairie fermée) ; demain dimanche 13/12/2026 (fermée) ; lundi 14/12/2026 (ouverte) ; ... »
 */
function calendrierSemaine(DateTimeImmutable $maintenant): string
{
    $jours = ['', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
    $liste = [];
    for ($i = 0; $i < 8; $i++) {
        $d = $maintenant->modify("+$i day");
        $ferie = jourFerie($d);
        $liste[] = ($i === 0 ? 'aujourd’hui ' : ($i === 1 ? 'demain ' : '')) . $jours[(int) $d->format('N')] . ' ' . $d->format('d/m/Y')
                 . ' (mairie ' . (jourOuvert($d) ? 'ouverte' : 'fermée' . ($ferie ? ', ' . $ferie : '')) . ')';
    }
    return 'Calendrier des prochains jours : ' . implode(' ; ', $liste) . '.';
}

/** « - Prochains jours fériés (mairie fermée) : vendredi 25/12/2026 (Noël), ... » */
function texteFermeturesFeriees(DateTimeImmutable $maintenant): string
{
    $jours = ['', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
    $liste = array_map(fn ($f) => $jours[(int) $f['date']->format('N')] . ' ' . $f['date']->format('d/m/Y') . ' (' . $f['nom'] . ')',
                       prochainesFermeturesFeriees($maintenant));
    return $liste ? '- Prochains jours fériés (mairie fermée) : ' . implode(', ', $liste) . "\n" : '';
}

/**
 * Construit le texte des connaissances, section par section.
 * Une table vide ou absente est simplement ignorée.
 */
function connaissancesCommune(PDO $pdo, ?DateTimeImmutable $maintenant = null): string
{
    $maintenant ??= new DateTimeImmutable('now', new DateTimeZone('Europe/Paris'));
    $sections = [];
    $lire = function (string $sql, array $params = []) use ($pdo): array {
        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("connaissancesCommune : lecture impossible");
            return [];
        }
    };
    $date = fn (?string $d) => $d ? date('d/m/Y', strtotime($d)) : '';

    // 1. Maintenant
    $etat = etatOuverture($maintenant);
    $sections[] = "[SOURCE: maintenant]\nNous sommes le " . dateHeureLisible($maintenant) . " (heure de Paris). "
        . 'La mairie est en ce moment ' . ($etat['ouvert'] ? 'OUVERTE' : 'FERMÉE') . ' (' . lcfirst($etat['detail']) . ').'
        . "\nAnnée en cours : " . $maintenant->format('Y') . '.'
        . "\n" . calendrierSemaine($maintenant);

    // 2. La mairie (mêmes valeurs que la page Contacts)
    $sections[] = "[SOURCE: Contacts.php]\nLA MAIRIE DE " . mb_strtoupper(NOM_COMMUNE, 'UTF-8') . " (ces informations priment sur toute autre)\n"
        . '- Adresse : ' . MAIRIE_ADRESSE . "\n"
        . '- Téléphone de l’accueil : ' . MAIRIE_TELEPHONE . "\n"
        . '- E-mail : ' . MAIRIE_EMAIL . "\n"
        . '- Horaires d’ouverture : ' . horairesLisibles() . " ; fermée les week-ends et jours fériés.\n"
        . texteFermeturesFeriees($maintenant)
        . '- Délégué à la protection des données (RGPD) : ' . DPO_EMAIL . "\n"
        . "- Ce site est un SITE DE DÉMONSTRATION, NON OFFICIEL : les coordonnées ci-dessus sont fictives.";

    // 3. Pages du site
    $pages = "[SOURCE: pages]\nPAGES DU SITE (liens que tu peux proposer)\n";
    foreach (PAGES_SITE_IA as $fichier => $role) {
        $pages .= "- $fichier : $role\n";
    }
    $sections[] = rtrim($pages);

    // 4a. Fiches de la mairie
    $fiches = $lire("SELECT categorie, titre, contenu, updated_at FROM ia_conn_ville ORDER BY categorie, titre");
    if ($fiches) {
        $texte = "[SOURCE: fiches]\nFICHES DE LA MAIRIE (informations locales)\n";
        foreach ($fiches as $f) {
            $texte .= '- [' . ($f['categorie'] ?? 'mairie') . '] ' . trim($f['titre']) . ' : ' . trim($f['contenu'])
                    . ($f['updated_at'] ? ' (fiche mise à jour le ' . $date($f['updated_at']) . ')' : '') . "\n";
        }
        $sections[] = rtrim($texte);
    }

    // 4b. Services municipaux
    $services = $lire("SELECT nom_service, description_service, delai_moyen FROM services WHERE actif = 1 ORDER BY nom_service");
    if ($services) {
        $texte = "[SOURCE: Services.php]\nSERVICES MUNICIPAUX (utilise ces noms exacts)\n";
        foreach ($services as $s) {
            $delai = $s['delai_moyen'] ? " (délai moyen de traitement d’une demande : {$s['delai_moyen']} jours)" : '';
            $texte .= "- {$s['nom_service']} : {$s['description_service']}{$delai}\n";
        }
        $sections[] = rtrim($texte);
    }

    // 4c. Travaux en cours ou à venir, avec les bus touchés
    $travaux = $lire("SELECT id, titre, rue, date_debut, date_fin, impact, statut, arrets_fermes FROM travaux
                      WHERE statut <> 'termine' AND date_fin >= CURDATE() ORDER BY statut = 'en_cours' DESC, date_debut LIMIT 30");
    if ($travaux) {
        $lignes = [];
        foreach ($lire("SELECT travaux_id, ligne, effet, message, minutes_en_plus FROM travaux_lignes") as $l) {
            $lignes[(int) $l['travaux_id']][] = $l;
        }
        $effets = ['deviee' => 'déviée', 'interrompue' => 'interrompue', 'conseillee' => 'conseillée à la place'];
        $texte = "[SOURCE: travaux.php]\nTRAVAUX EN COURS OU À VENIR (lien d’un chantier : travaux.php?chantier=ID)\n";
        foreach ($travaux as $t) {
            $texte .= "- ID {$t['id']} : {$t['titre']}, {$t['rue']}, du " . $date($t['date_debut']) . ' au ' . $date($t['date_fin'])
                    . ' (' . ($t['statut'] === 'en_cours' ? 'en cours' : 'à venir') . ") : {$t['impact']}";
            foreach ($lignes[(int) $t['id']] ?? [] as $l) {
                $texte .= " | Bus {$l['ligne']} " . ($effets[$l['effet']] ?? $l['effet'])
                        . ($l['minutes_en_plus'] ? " (+{$l['minutes_en_plus']} min)" : '')
                        . ($l['message'] ? " : {$l['message']}" : '');
            }
            $arrets = json_decode((string) ($t['arrets_fermes'] ?? ''), true);
            if (is_array($arrets) && $arrets) {
                $texte .= ' | Arrêts non desservis : ' . implode(', ', array_map('strval', $arrets));
            }
            $texte .= "\n";
        }
        $sections[] = rtrim($texte) . "\nHoraires des bus en temps réel : site du réseau de transport (naolib.fr à Nantes).";
    }

    // 4d. Événements publiés et visibles, avec lieu et public visé
    $evenements = $lire("SELECT e.id, e.titre, COALESCE(e.version_courte, e.description) AS texte, e.date_debut, e.date_fin,
                                e.lieu, e.adresse, e.public_vise, e.age_min, e.age_max
                         FROM evenements e
                         WHERE e.statut = 'publie' AND e.visible_citoyens = 1 AND e.date_fin >= NOW()
                         ORDER BY e.date_debut LIMIT 25");
    if ($evenements) {
        $texte = "[SOURCE: agenda.php]\nÉVÉNEMENTS À VENIR (lien d’un événement : evenement.php?id=ID)\n";
        foreach ($evenements as $e) {
            $public = textePublic($e);
            $texte .= "- ID {$e['id']} : {$e['titre']}, le " . date('d/m/Y à H\hi', strtotime($e['date_debut']))
                    . ($e['lieu'] ? ", {$e['lieu']}" : '') . ($e['adresse'] ? " ({$e['adresse']})" : '')
                    . ($public !== '' ? " — public : $public" : '')
                    . ' : ' . mb_substr(trim((string) $e['texte']), 0, 300) . "\n";
        }
        $sections[] = rtrim($texte);
    }

    // 4e. Dernières actualités (publiées ET date passée : une actualité programmée reste cachée)
    $news = $lire("SELECT id, titre, resume, date_publication FROM news
                   WHERE statut = 'publie' AND date_publication <= NOW() ORDER BY date_publication DESC LIMIT 6");
    if ($news) {
        $texte = "[SOURCE: Actualites.php]\nDERNIÈRES ACTUALITÉS (lien d’une actualité : actualite_details.php?id=ID)\n";
        foreach ($news as $n) {
            $texte .= "- ID {$n['id']}, publiée le " . $date($n['date_publication']) . " : {$n['titre']}. {$n['resume']}\n";
        }
        $sections[] = rtrim($texte);
    }

    // 5. Démarches nationales (après le local, qui passe avant)
    $sections[] = "[SOURCE: demarches]\n" . rtrim(texteDemarchesNationales());

    $resultat = implode("\n\n", $sections);
    if (mb_strlen($resultat) > CONNAISSANCES_MAX_CARACTERES) {
        $resultat = mb_substr($resultat, 0, CONNAISSANCES_MAX_CARACTERES) . "\n[...]";
    }
    return $resultat;
}

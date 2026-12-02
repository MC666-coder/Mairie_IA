<?php
/* =========================================================
   CHANTIERS DE LA CARTE DES TRAVAUX — côté portail agent
   ---------------------------------------------------------
   Lecture, vérification et enregistrement des chantiers (table
   travaux) et des lignes touchées (travaux_lignes, migration 020).
   Droit : peutGererTravaux() (permissions.php) — administrateur,
   direction, responsables et agents du service « Voirie et travaux ».
   Utilisé par : Agent-prenium/gestion_travaux.php, travaux_agent.php,
                 traitement_travaux.php
   ========================================================= */

require_once __DIR__ . '/travaux_publics.php'; // traceValide(), arretsFermes(), STATUTS_TRAVAUX, EFFETS_LIGNE

const LIMITES_TRAVAUX = ['titre' => 255, 'rue' => 255, 'impact' => 255, 'description' => 5000];
const LIGNES_PAR_CHANTIER_MAX = 10;
const ARRETS_FERMES_MAX = 30;
const POINTS_DEVIATION_MAX = 300;

/** Statut d'un chantier d'après ses dates (plus besoin de le changer à la main). */
function statutSelonDates(string $debut, string $fin, ?string $aujourdhui = null): string
{
    $aujourdhui ??= date('Y-m-d');
    if ($fin < $aujourdhui) {
        return 'termine';
    }
    return $debut > $aujourdhui ? 'a_venir' : 'en_cours';
}

/** Lignes Naolib connues (fichier importé) : numéro => [couleur, couleur du texte, nom]. */
function lignesNaolib(): array
{
    static $lignes = null;
    if ($lignes === null) {
        $lignes = [];
        $fichier = __DIR__ . '/../../Frontend/assets/data/naolib-lignes.geojson';
        if (is_file($fichier)) {
            foreach (json_decode(file_get_contents($fichier), true)['features'] ?? [] as $f) {
                $p = $f['properties'];
                $lignes[$p['ligne']] = [$p['couleur'], $p['couleur_texte'], $p['nom']];
            }
        }
    }
    return $lignes;
}

/** Un chantier avec ses lignes touchées, ou null. */
function chantierParId(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare("SELECT * FROM travaux WHERE id = ?");
    $stmt->execute([$id]);
    $chantier = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$chantier) {
        return null;
    }
    $stmt = $pdo->prepare("SELECT ligne, effet, message, trace_deviation, minutes_en_plus
                           FROM travaux_lignes WHERE travaux_id = ? ORDER BY id");
    $stmt->execute([$id]);
    $chantier['lignes'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    return $chantier;
}

/** Date « AAAA-MM-JJ » valide (2026-02-31 refusé), sinon null. */
function dateValideTravaux(string $valeur): ?string
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $valeur);
    return ($d && $d->format('Y-m-d') === $valeur) ? $valeur : null;
}

/**
 * Lit et vérifie le formulaire.
 * @return array{0: ?array, 1: array, 2: string} [données propres, saisie brute, erreur ou '']
 */
function lireFormulaireTravaux(array $post): array
{
    $texte = fn (string $champ) => is_string($post[$champ] ?? null) ? trim(str_replace("\r\n", "\n", $post[$champ])) : '';
    $saisie = [];
    foreach (['titre', 'rue', 'description', 'impact', 'date_debut', 'date_fin', 'latitude', 'longitude', 'rayon_m'] as $champ) {
        $saisie[$champ] = $texte($champ);
    }
    $saisie['arrets_fermes'] = array_values(array_filter((array) ($post['arrets_fermes'] ?? []), 'is_string'));
    $saisie['lignes'] = [];
    foreach (array_slice((array) ($post['lignes'] ?? []), 0, LIGNES_PAR_CHANTIER_MAX + 1) as $ligne) {
        if (is_array($ligne)) {
            $saisie['lignes'][] = array_map(fn ($v) => is_string($v) ? trim($v) : '', array_intersect_key(
                $ligne + ['ligne' => '', 'effet' => '', 'message' => '', 'minutes' => '', 'trace' => ''],
                array_flip(['ligne', 'effet', 'message', 'minutes', 'trace'])));
        }
    }

    // Textes obligatoires et longueurs
    $libelles = ['titre' => 'Titre', 'rue' => 'Rue ou lieu', 'impact' => 'Impact', 'description' => 'Description'];
    foreach (LIMITES_TRAVAUX as $champ => $max) {
        if ($saisie[$champ] === '') {
            return [null, $saisie, "Le champ « {$libelles[$champ]} » est obligatoire."];
        }
        if (mb_strlen($saisie[$champ], 'UTF-8') > $max) {
            return [null, $saisie, "Le champ « {$libelles[$champ]} » dépasse $max caractères."];
        }
    }

    // Dates
    $debut = dateValideTravaux($saisie['date_debut']);
    $fin   = dateValideTravaux($saisie['date_fin']);
    if (!$debut || !$fin) {
        return [null, $saisie, 'Indiquez des dates de début et de fin valides.'];
    }
    if ($fin < $debut) {
        return [null, $saisie, 'La date de fin doit être après la date de début.'];
    }

    // Position sur la carte et taille de la zone
    if (!is_numeric($saisie['latitude']) || !is_numeric($saisie['longitude'])) {
        return [null, $saisie, 'Placez le chantier sur la carte (cliquez à son emplacement).'];
    }
    $lat = (float) $saisie['latitude'];
    $lon = (float) $saisie['longitude'];
    if ($lat < -90 || $lat > 90 || $lon < -180 || $lon > 180) {
        return [null, $saisie, 'La position du chantier n’est pas valide.'];
    }
    $rayon = ctype_digit($saisie['rayon_m']) ? (int) $saisie['rayon_m'] : 60;
    $rayon = max(20, min(500, $rayon));

    // Arrêts non desservis
    $arrets = [];
    foreach ($saisie['arrets_fermes'] as $nom) {
        $nom = trim($nom);
        if ($nom !== '' && mb_strlen($nom, 'UTF-8') <= 120) {
            $arrets[$nom] = true;
        }
    }
    if (count($arrets) > ARRETS_FERMES_MAX) {
        return [null, $saisie, 'Trop d’arrêts fermés (' . ARRETS_FERMES_MAX . ' au plus).'];
    }

    // Lignes touchées
    $lignes = [];
    foreach ($saisie['lignes'] as $i => $l) {
        if ($l['ligne'] === '') {
            continue; // ligne vide : ignorée
        }
        $n = $i + 1;
        if (!preg_match('/^[A-Za-z0-9]{1,10}$/', $l['ligne'])) {
            return [null, $saisie, "Ligne n° $n : numéro de ligne non valide."];
        }
        if (!isset(EFFETS_LIGNE[$l['effet']])) {
            return [null, $saisie, "Ligne {$l['ligne']} : choisissez l’effet (déviée, interrompue ou conseillée)."];
        }
        if (mb_strlen($l['message'], 'UTF-8') > 255) {
            return [null, $saisie, "Ligne {$l['ligne']} : le message dépasse 255 caractères."];
        }
        $minutes = null;
        if ($l['minutes'] !== '') {
            if (!ctype_digit($l['minutes']) || (int) $l['minutes'] > 240) {
                return [null, $saisie, "Ligne {$l['ligne']} : temps perdu entre 0 et 240 minutes."];
            }
            $minutes = (int) $l['minutes'];
        }
        $trace = null;
        if ($l['effet'] === 'deviee' && $l['trace'] !== '') {
            $points = traceValide($l['trace']);
            if ($points === null || count($points) > POINTS_DEVIATION_MAX) {
                return [null, $saisie, "Ligne {$l['ligne']} : le tracé de la déviation n’est pas valide."];
            }
            $trace = json_encode($points);
        }
        $lignes[] = ['ligne' => strtoupper($l['ligne']), 'effet' => $l['effet'], 'message' => $l['message'] ?: null,
                     'minutes' => $minutes, 'trace' => $trace];
    }
    if (count($lignes) > LIGNES_PAR_CHANTIER_MAX) {
        return [null, $saisie, 'Trop de lignes (' . LIGNES_PAR_CHANTIER_MAX . ' au plus).'];
    }

    return [[
        'titre'         => $saisie['titre'],
        'rue'           => $saisie['rue'],
        'description'   => $saisie['description'],
        'impact'        => $saisie['impact'],
        'date_debut'    => $debut,
        'date_fin'      => $fin,
        'statut'        => statutSelonDates($debut, $fin),
        'latitude'      => round($lat, 7),
        'longitude'     => round($lon, 7),
        'rayon_m'       => $rayon,
        'arrets_fermes' => $arrets ? json_encode(array_keys($arrets), JSON_UNESCAPED_UNICODE) : null,
        'lignes'        => $lignes,
    ], $saisie, ''];
}

/** Crée ou met à jour un chantier et remplace ses lignes touchées ; renvoie son identifiant. */
function enregistrerChantier(PDO $pdo, ?int $id, array $d): int
{
    $valeurs = [$d['titre'], $d['description'], $d['rue'], $d['date_debut'], $d['date_fin'], $d['impact'],
                $d['latitude'], $d['longitude'], $d['rayon_m'], $d['arrets_fermes'], $d['statut']];
    $pdo->beginTransaction();
    try {
        if ($id) {
            $pdo->prepare("UPDATE travaux SET titre = ?, description = ?, rue = ?, date_debut = ?, date_fin = ?, impact = ?,
                                  latitude = ?, longitude = ?, rayon_m = ?, arrets_fermes = ?, statut = ?
                           WHERE id = ?")->execute([...$valeurs, $id]);
            $pdo->prepare("DELETE FROM travaux_lignes WHERE travaux_id = ?")->execute([$id]);
        } else {
            $pdo->prepare("INSERT INTO travaux (titre, description, rue, date_debut, date_fin, impact,
                                                latitude, longitude, rayon_m, arrets_fermes, statut)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")->execute($valeurs);
            $id = (int) $pdo->lastInsertId();
        }
        $ajout = $pdo->prepare("INSERT INTO travaux_lignes (travaux_id, ligne, effet, message, trace_deviation, minutes_en_plus)
                                VALUES (?, ?, ?, ?, ?, ?)");
        foreach ($d['lignes'] as $l) {
            $ajout->execute([$id, $l['ligne'], $l['effet'], $l['message'], $l['trace'], $l['minutes']]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $id;
}

/** Supprime un chantier et ses lignes touchées. */
function supprimerChantier(PDO $pdo, int $id): void
{
    $pdo->prepare("DELETE FROM travaux_lignes WHERE travaux_id = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM travaux WHERE id = ?")->execute([$id]);
}

/** Met à jour le statut de tous les chantiers d'après leurs dates (affichage toujours juste). */
function actualiserStatutsTravaux(PDO $pdo): void
{
    $pdo->exec("UPDATE travaux SET statut = CASE
                    WHEN date_fin < CURDATE() THEN 'termine'
                    WHEN date_debut > CURDATE() THEN 'a_venir'
                    ELSE 'en_cours' END");
}

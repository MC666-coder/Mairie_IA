<?php
/* =========================================================
   IMPORT DU RÉSEAU NAOLIB (données ouvertes de Nantes Métropole)
   ---------------------------------------------------------
   Lit le fichier GTFS de Naolib et produit deux petits fichiers pour
   la carte des travaux (Frontend/travaux.php) :
     Frontend/assets/data/naolib-lignes.geojson  tracés + couleurs officielles
     Frontend/assets/data/naolib-arrets.geojson  arrêts (stations)
   Source : data.nantesmetropole.fr, jeu
     « Arrêts, horaires et circuits des transports en commun Naolib
       de Nantes Métropole au format GTFS » (licence ODbL).

   Usage (en ligne de commande uniquement, jamais depuis le web :
   le dossier scripts/ est interdit par le .htaccess racine) :
       php scripts/importer_naolib.php chemin/vers/gtfs.zip

   À relancer quand Naolib publie un nouveau fichier (changement d'horaires).
   ========================================================= */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Script réservé à la ligne de commande.');
}
$zipChemin = $argv[1] ?? '';
$zip = new ZipArchive();
if ($zipChemin === '' || $zip->open($zipChemin) !== true) {
    fwrite(STDERR, "Fichier GTFS introuvable ou illisible : $zipChemin\n");
    exit(1);
}

/** Lit un fichier CSV du GTFS ligne par ligne (en-têtes => valeurs). */
function lireCsv(ZipArchive $zip, string $nom): Generator
{
    $flux = $zip->getStream($nom);
    if (!$flux) {
        throw new RuntimeException("$nom absent du GTFS");
    }
    $entetes = fgetcsv($flux, 0, ',', '"', '');
    $entetes[0] = preg_replace('/^\xEF\xBB\xBF/', '', $entetes[0]); // BOM éventuel
    while (($ligne = fgetcsv($flux, 0, ',', '"', '')) !== false) {
        if (count($ligne) === count($entetes)) {
            yield array_combine($entetes, $ligne);
        }
    }
    fclose($flux);
}

/** Type de ligne GTFS -> libellé (0 tramway, 3 bus, 4 bateau). */
const TYPES_LIGNE = [0 => 'tram', 3 => 'bus', 4 => 'navibus'];

// 1) Lignes : numéro, nom, couleurs officielles
$lignes = [];
foreach (lireCsv($zip, 'routes.txt') as $r) {
    $lignes[$r['route_id']] = [
        'ligne'        => $r['route_short_name'],
        'nom'          => $r['route_long_name'],
        'type'         => TYPES_LIGNE[(int) $r['route_type']] ?? 'bus',
        'couleur'      => '#' . strtolower($r['route_color'] ?: '555555'),
        'couleur_texte' => '#' . strtolower($r['route_text_color'] ?: 'ffffff'),
        'ordre'        => (int) $r['route_sort_order'],
    ];
}

// 2) Pour chaque ligne et chaque sens, le tracé le plus utilisé (le parcours « normal »)
$utilisation = []; // [route_id][direction][shape_id] => nombre de courses
foreach (lireCsv($zip, 'trips.txt') as $t) {
    if ($t['shape_id'] === '' || !isset($lignes[$t['route_id']])) {
        continue;
    }
    $utilisation[$t['route_id']][(int) $t['direction_id']][$t['shape_id']] =
        ($utilisation[$t['route_id']][(int) $t['direction_id']][$t['shape_id']] ?? 0) + 1;
}
$tracesVoulus = [];
foreach ($utilisation as $routeId => $sens) {
    foreach ($sens as $parShape) {
        arsort($parShape);
        $tracesVoulus[array_key_first($parShape)] = $routeId;
    }
}

// 3) Points des tracés retenus
$points = [];
foreach (lireCsv($zip, 'shapes.txt') as $p) {
    if (isset($tracesVoulus[$p['shape_id']])) {
        $points[$p['shape_id']][(int) $p['shape_pt_sequence']] =
            [round((float) $p['shape_pt_lon'], 6), round((float) $p['shape_pt_lat'], 6)];
    }
}
$parLigne = [];
foreach ($points as $shapeId => $pts) {
    ksort($pts);
    if (count($pts) >= 2) {
        $parLigne[$tracesVoulus[$shapeId]][] = array_values($pts);
    }
}

$featuresLignes = [];
foreach ($parLigne as $routeId => $traces) {
    $featuresLignes[] = [
        'type'       => 'Feature',
        'properties' => $lignes[$routeId],
        'geometry'   => ['type' => 'MultiLineString', 'coordinates' => $traces],
    ];
}
usort($featuresLignes, fn ($a, $b) => $a['properties']['ordre'] <=> $b['properties']['ordre']);

// 4) Arrêts : les stations (location_type = 1), sans les quais en double
$featuresArrets = [];
foreach (lireCsv($zip, 'stops.txt') as $s) {
    if ($s['location_type'] !== '1') {
        continue;
    }
    $featuresArrets[] = [
        'type'       => 'Feature',
        'properties' => ['nom' => $s['stop_name'], 'accessible' => $s['wheelchair_boarding'] === '1'],
        'geometry'   => ['type' => 'Point', 'coordinates' => [round((float) $s['stop_lon'], 6), round((float) $s['stop_lat'], 6)]],
    ];
}

// 5) Écriture
$dossier = __DIR__ . '/../Frontend/assets/data';
if (!is_dir($dossier)) {
    mkdir($dossier, 0755, true);
}
$source = 'Données Naolib — Nantes Métropole (data.nantesmetropole.fr), licence ODbL. Import du ' . date('d/m/Y') . '.';
$json = fn (array $f) => json_encode(['type' => 'FeatureCollection', 'source' => $source, 'features' => $f],
                                     JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
file_put_contents("$dossier/naolib-lignes.geojson", $json($featuresLignes));
file_put_contents("$dossier/naolib-arrets.geojson", $json($featuresArrets));

printf("%d lignes, %d arrêts écrits dans %s\n", count($featuresLignes), count($featuresArrets), realpath($dossier));

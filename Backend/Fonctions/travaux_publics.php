<?php
/* =========================================================
   Travaux en cours et à venir (page publique Frontend/travaux.php)
   ---------------------------------------------------------
   Chantiers non terminés, avec les lignes de transport touchées
   (table travaux_lignes, migration 020). Aucune donnée personnelle.
   Les champs JSON (arrêts fermés, tracé de déviation) sont vérifiés :
   seuls des tableaux de coordonnées ou de noms valides sont renvoyés.
   ========================================================= */

const STATUTS_TRAVAUX = ['en_cours' => 'En cours', 'a_venir' => 'À venir', 'termine' => 'Terminé'];
const EFFETS_LIGNE    = ['deviee' => 'Déviée', 'interrompue' => 'Interrompue', 'conseillee' => 'Conseillée'];

/** Tracé de déviation valide : liste de [longitude, latitude] autour de Nantes, sinon null. */
function traceValide(?string $json): ?array
{
    $points = json_decode((string) $json, true);
    if (!is_array($points) || count($points) < 2) {
        return null;
    }
    $propres = [];
    foreach ($points as $p) {
        if (!is_array($p) || count($p) !== 2 || !is_numeric($p[0]) || !is_numeric($p[1])) {
            return null;
        }
        [$lon, $lat] = [(float) $p[0], (float) $p[1]];
        if ($lon < -180 || $lon > 180 || $lat < -90 || $lat > 90) {
            return null;
        }
        $propres[] = [round($lon, 6), round($lat, 6)];
    }
    return $propres;
}

/** Liste de noms d'arrêts (JSON), nettoyée. */
function arretsFermes(?string $json): array
{
    $noms = json_decode((string) $json, true);
    return is_array($noms)
        ? array_values(array_filter(array_map(fn ($n) => mb_substr(trim((string) $n), 0, 120), $noms), fn ($n) => $n !== ''))
        : [];
}

/** Chantiers en cours et à venir, du plus proche au plus lointain. */
function travauxPublics(PDO $pdo): array
{
    $chantiers = $pdo->query("
        SELECT id, titre, description, rue, date_debut, date_fin, impact, latitude, longitude,
               rayon_m, arrets_fermes, statut
        FROM travaux
        WHERE statut <> 'termine' AND date_fin >= CURDATE()
              AND latitude IS NOT NULL AND longitude IS NOT NULL
        ORDER BY statut = 'en_cours' DESC, date_debut
    ")->fetchAll(PDO::FETCH_ASSOC);
    if (!$chantiers) {
        return [];
    }

    $ids = array_column($chantiers, 'id');
    $stmt = $pdo->prepare("SELECT travaux_id, ligne, effet, message, trace_deviation, minutes_en_plus
                           FROM travaux_lignes
                           WHERE travaux_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")
                           ORDER BY FIELD(effet, 'deviee', 'interrompue', 'conseillee'), ligne");
    $stmt->execute($ids);
    $lignes = [];
    foreach ($stmt as $l) {
        $lignes[(int) $l['travaux_id']][] = [
            'ligne'           => $l['ligne'],
            'effet'           => $l['effet'],
            'message'         => $l['message'],
            'trace'           => traceValide($l['trace_deviation']),
            'minutes_en_plus' => $l['minutes_en_plus'] !== null ? (int) $l['minutes_en_plus'] : null,
        ];
    }

    return array_map(fn ($c) => [
        'id'            => (int) $c['id'],
        'titre'         => $c['titre'],
        'description'   => $c['description'],
        'rue'           => $c['rue'],
        'date_debut'    => $c['date_debut'],
        'date_fin'      => $c['date_fin'],
        'impact'        => $c['impact'],
        'statut'        => $c['statut'],
        'position'      => [round((float) $c['longitude'], 6), round((float) $c['latitude'], 6)],
        'rayon_m'       => max(20, min(500, (int) $c['rayon_m'])),
        'arrets_fermes' => arretsFermes($c['arrets_fermes']),
        'lignes'        => $lignes[(int) $c['id']] ?? [],
    ], $chantiers);
}

/**
 * Chantier à mettre en avant sur l'accueil : le plus gênant AUJOURD'HUI
 *   1. en cours ET touchant les transports (ligne déviée ou interrompue),
 *   2. sinon en cours,
 *   3. sinon le prochain à venir.
 */
function chantierALaUne(array $chantiers): ?array
{
    $touchePasLesBus = fn (array $c) => !array_filter($c['lignes'], fn ($l) => $l['effet'] !== 'conseillee');
    foreach ($chantiers as $c) {
        if ($c['statut'] === 'en_cours' && !$touchePasLesBus($c)) {
            return $c;
        }
    }
    foreach ($chantiers as $c) {
        if ($c['statut'] === 'en_cours') {
            return $c;
        }
    }
    return $chantiers[0] ?? null; // triés : en cours d'abord, puis par date de début
}

/** Résumé court d'un chantier : « bus C6 dévié » ou, sans bus touché, l'impact (abrégé). */
function resumeChantier(array $chantier): string
{
    $bus = [];
    foreach ($chantier['lignes'] as $l) {
        if ($l['effet'] === 'deviee') {
            $bus[] = 'bus ' . $l['ligne'] . ' dévié';
        } elseif ($l['effet'] === 'interrompue') {
            $bus[] = 'bus ' . $l['ligne'] . ' interrompu';
        }
    }
    if ($bus) {
        return implode(', ', $bus);
    }
    $impact = trim((string) $chantier['impact']);
    return mb_strlen($impact, 'UTF-8') > 90 ? rtrim(mb_substr($impact, 0, 89, 'UTF-8')) . '…' : $impact;
}

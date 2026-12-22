<?php
/* =========================================================
   Tendances des demandes (page Tendances + résumé de l'IA)
   ---------------------------------------------------------
   Tout est calculé ici, en SQL, à partir des données existantes :
   - périodes de 7 jours glissants (la plus récente se termine
     aujourd'hui), pour comparer « 7 derniers jours » et « 7 jours
     d'avant » sans semaine à moitié commencée ;
   - reçues = date de réception ; traitées = première fois que la
     demande passe en « Résolue » ou « Clôturée » (historique) ;
   - en retard à une date = échéance (réception + délai du service)
     dépassée et demande pas encore traitée à cette date ;
   - délai de première réponse = réception → premier message d'un agent.
   Seulement des NOMBRES : aucune donnée personnelle (l'IA ne reçoit
   que ce résumé chiffré).
   ========================================================= */

require_once __DIR__ . '/delais_demandes.php';   // DELAI_SERVICE_MIN/MAX, STATUTS_TERMINES

const TENDANCES_PERIODES = 8;

/** Date où la demande a été traitée la première fois (NULL si jamais). */
function sqlFinDemande(): string
{
    return "COALESCE(
        (SELECT MIN(h.created_at) FROM historique_demandes h
          WHERE h.demande_id = d.id AND h.action = 'Changement de statut'
            AND (h.details LIKE 'Nouveau statut : resolue%' OR h.details LIKE 'Nouveau statut : cloturee%')),
        CASE WHEN d.statut IN ('" . implode("','", STATUTS_TERMINES) . "') THEN d.date_mise_a_jour END)";
}

/**
 * Périmètre de l'agent connecté : toute la mairie (statistiques_globales,
 * avec un filtre de service facultatif) ou son service.
 * @return array{0: string, 1: array, 2: ?int} condition SQL (alias d), paramètres, service retenu
 */
function perimetreTendances(?int $serviceDemande): array
{
    if (peut('statistiques_globales')) {
        return $serviceDemande ? ['d.service_id = ?', [$serviceDemande], $serviceDemande] : ['1 = 1', [], null];
    }
    return ['d.service_id = ?', [serviceAgent()], serviceAgent()];
}

/** Nombre de demandes en retard à une date (voir l'en-tête), par service si $parService. */
function retardsALaDate(PDO $pdo, string $condition, array $params, string $date, bool $parService = false): array|int
{
    $sql = "SELECT " . ($parService ? 's.nom_service, ' : '') . "COUNT(*) AS n
            FROM demandes d JOIN services s ON s.id = d.service_id
            WHERE $condition
              AND s.delai_moyen BETWEEN " . DELAI_SERVICE_MIN . " AND " . DELAI_SERVICE_MAX . "
              AND DATE_ADD(DATE(d.created_at), INTERVAL s.delai_moyen DAY) < ?
              AND (" . sqlFinDemande() . " IS NULL OR DATE(" . sqlFinDemande() . ") > ?)"
        . ($parService ? " GROUP BY s.id, s.nom_service" : '');
    $stmt = $pdo->prepare($sql);
    $stmt->execute([...$params, $date, $date]);
    if ($parService) {
        return array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'n', 'nom_service');
    }
    return (int) $stmt->fetchColumn();
}

/**
 * Toutes les tendances pour un périmètre.
 * @return array{periodes: list<array>, kpi: array, services: list<array>, types: list<array>, groupes: int}
 */
function tendancesDemandes(PDO $pdo, string $condition, array $params, ?DateTimeImmutable $aujourdhui = null): array
{
    $jour = ($aujourdhui ?? new DateTimeImmutable('today'))->setTime(0, 0);
    $j = $jour->format('Y-m-d');
    $debutTout = $jour->modify('-' . (7 * TENDANCES_PERIODES - 1) . ' days')->format('Y-m-d');
    $finPrec = $jour->modify('-7 days')->format('Y-m-d');
    $debutPrec = $jour->modify('-13 days')->format('Y-m-d');
    $debutCour = $jour->modify('-6 days')->format('Y-m-d');

    // Périodes (0 = 7 derniers jours)
    $periodes = [];
    for ($k = TENDANCES_PERIODES - 1; $k >= 0; $k--) {
        $periodes[$k] = [
            'debut'    => $jour->modify('-' . (7 * $k + 6) . ' days'),
            'fin'      => $jour->modify('-' . (7 * $k) . ' days'),
            'recues'   => 0,
            'traitees' => 0,
        ];
    }
    $stmt = $pdo->prepare("SELECT FLOOR(DATEDIFF(?, DATE(d.created_at)) / 7) AS k, COUNT(*) AS n
                           FROM demandes d WHERE $condition AND DATE(d.created_at) BETWEEN ? AND ? GROUP BY k");
    $stmt->execute([$j, ...$params, $debutTout, $j]);
    foreach ($stmt as $l) {
        $periodes[(int) $l['k']]['recues'] = (int) $l['n'];
    }
    $fin = sqlFinDemande();
    $stmt = $pdo->prepare("SELECT FLOOR(DATEDIFF(?, DATE(t.fin)) / 7) AS k, COUNT(*) AS n
                           FROM (SELECT $fin AS fin FROM demandes d WHERE $condition) t
                           WHERE DATE(t.fin) BETWEEN ? AND ? GROUP BY k");
    $stmt->execute([$j, ...$params, $debutTout, $j]);
    foreach ($stmt as $l) {
        $periodes[(int) $l['k']]['traitees'] = (int) $l['n'];
    }

    // Délai moyen de première réponse (en jours), pour les réponses envoyées dans la période
    $delai = function (string $debut, string $finP) use ($pdo, $condition, $params): ?float {
        $stmt = $pdo->prepare("SELECT AVG(TIMESTAMPDIFF(HOUR, t.created_at, t.premiere) / 24) FROM (
                                   SELECT d.created_at, (SELECT MIN(m.created_at) FROM messages_demandes m
                                                          WHERE m.demande_id = d.id AND m.auteur_type = 'agent') AS premiere
                                   FROM demandes d WHERE $condition) t
                               WHERE DATE(t.premiere) BETWEEN ? AND ?");
        $stmt->execute([...$params, $debut, $finP]);
        $v = $stmt->fetchColumn();
        return $v === null ? null : round((float) $v, 1);
    };

    $kpi = [
        'recues'   => [$periodes[0]['recues'], $periodes[1]['recues']],
        'traitees' => [$periodes[0]['traitees'], $periodes[1]['traitees']],
        'retards'  => [retardsALaDate($pdo, $condition, $params, $j), retardsALaDate($pdo, $condition, $params, $finPrec)],
        'delai'    => [$delai($debutCour, $j), $delai($debutPrec, $finPrec)],
    ];

    // Par service : reçues (7 derniers jours / 7 jours d'avant) et retards aujourd'hui
    $stmt = $pdo->prepare("SELECT COALESCE(s.nom_service, 'Sans service') AS nom,
                                  SUM(DATE(d.created_at) BETWEEN ? AND ?) AS cour,
                                  SUM(DATE(d.created_at) BETWEEN ? AND ?) AS prec
                           FROM demandes d LEFT JOIN services s ON s.id = d.service_id
                           WHERE $condition AND DATE(d.created_at) BETWEEN ? AND ?
                           GROUP BY s.id, s.nom_service");
    $stmt->execute([$debutCour, $j, $debutPrec, $finPrec, ...$params, $debutPrec, $j]);
    $retardsService = retardsALaDate($pdo, $condition, $params, $j, true);
    $services = [];
    foreach ($stmt as $l) {
        $services[$l['nom']] = ['nom' => $l['nom'], 'cour' => (int) $l['cour'], 'prec' => (int) $l['prec'], 'retards' => 0];
    }
    foreach ($retardsService as $nom => $n) {
        $services[$nom] ??= ['nom' => $nom, 'cour' => 0, 'prec' => 0, 'retards' => 0];
        $services[$nom]['retards'] = (int) $n;
    }
    $services = array_values($services);
    usort($services, fn ($a, $b) => [abs($b['cour'] - $b['prec']), $b['cour']] <=> [abs($a['cour'] - $a['prec']), $a['cour']]);

    // Types de demandes en hausse (au moins 2 cette semaine)
    $stmt = $pdo->prepare("SELECT COALESCE(td.libelle, 'Type non renseigné') AS libelle,
                                  SUM(DATE(d.created_at) BETWEEN ? AND ?) AS cour,
                                  SUM(DATE(d.created_at) BETWEEN ? AND ?) AS prec
                           FROM demandes d LEFT JOIN types_demandes td ON td.id = d.type_id
                           WHERE $condition AND DATE(d.created_at) BETWEEN ? AND ?
                           GROUP BY td.id, td.libelle HAVING cour >= 2 AND cour > prec
                           ORDER BY cour - prec DESC, cour DESC LIMIT 3");
    $stmt->execute([$debutCour, $j, $debutPrec, $finPrec, ...$params, $debutPrec, $j]);
    $types = array_map(fn ($l) => ['libelle' => $l['libelle'], 'cour' => (int) $l['cour'], 'prec' => (int) $l['prec']],
                       $stmt->fetchAll(PDO::FETCH_ASSOC));

    // Groupes de signalements créés dans les 7 derniers jours
    $stmt = $pdo->prepare("SELECT COUNT(DISTINCT h.demande_id) FROM historique_demandes h JOIN demandes d ON d.id = h.demande_id
                           WHERE $condition AND h.action = 'Signalements regroupés' AND DATE(h.created_at) BETWEEN ? AND ?");
    $stmt->execute([...$params, $debutCour, $j]);

    return [
        'periodes' => array_values($periodes),   // de la plus ancienne à la plus récente (ordre d'insertion)
        'kpi'      => $kpi,
        'services' => $services,
        'types'    => $types,
        'groupes'  => (int) $stmt->fetchColumn(),
    ];
}

/** Résumé chiffré (texte) envoyé à l'IA : aucun nom, aucun texte de citoyen. */
function texteTendancesPourIA(array $t, string $perimetre): string
{
    $evol = fn (array $v) => $v[0] . ' (7 jours d’avant : ' . $v[1] . ')';
    $lignes = ["Périmètre : {$perimetre}", 'Sur les 7 derniers jours :',
        '- demandes reçues : ' . $evol($t['kpi']['recues']),
        '- demandes traitées (résolues ou clôturées) : ' . $evol($t['kpi']['traitees']),
        '- demandes en retard aujourd’hui : ' . $evol($t['kpi']['retards']),
        '- délai moyen de première réponse : ' . ($t['kpi']['delai'][0] === null ? 'aucune réponse' : $t['kpi']['delai'][0] . ' jour(s)')
            . ' (7 jours d’avant : ' . ($t['kpi']['delai'][1] === null ? 'aucune réponse' : $t['kpi']['delai'][1] . ' jour(s)') . ')',
        '- groupes de signalements du même problème créés : ' . $t['groupes'],
        'Par service (reçues 7 derniers jours / 7 jours d’avant / en retard aujourd’hui) :'];
    foreach (array_slice($t['services'], 0, 8) as $s) {
        $lignes[] = "- {$s['nom']} : {$s['cour']} / {$s['prec']} / {$s['retards']}";
    }
    if ($t['types']) {
        $lignes[] = 'Types de demandes en hausse (7 derniers jours / 7 jours d’avant) :';
        foreach ($t['types'] as $ty) {
            $lignes[] = "- {$ty['libelle']} : {$ty['cour']} / {$ty['prec']}";
        }
    }
    $lignes[] = 'Reçues par période de 7 jours (de la plus ancienne à la plus récente) : '
        . implode(', ', array_column($t['periodes'], 'recues'));
    return implode("\n", $lignes);
}

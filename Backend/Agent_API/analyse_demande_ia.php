<?php
/* =========================================================
   Analyse IA d'une demande (bouton « Analyser cette demande »)
   ---------------------------------------------------------
   Bibliothèque utilisée par analyser_demande.php (le serveur appelle
   l'IA) et par gestion_demande.php (affichage de la fiche gardée).

   Principe : c'est le SERVEUR qui choisit ce qui part à l'IA, jamais
   l'agent par copier-coller :
     - le message du citoyen, les notes internes et les derniers échanges,
       tous pseudonymisés (sanitize.php) ;
     - jamais le nom, l'e-mail ou le téléphone du compte citoyen ;
     - les signalements similaires (même rue, 14 derniers jours) que
       l'agent a DÉJÀ le droit de voir : numéro, statut, début du texte masqué.
   L'IA renvoie une fiche JSON ; le serveur la vérifie (service connu,
   priorité permise, listes courtes, texte repassé dans le filtre) avant
   de la garder (migration 029). L'IA propose, l'agent décide.
   ========================================================= */

require_once __DIR__ . '/sanitize.php';
require_once __DIR__ . '/../Fonctions/acces_demandes.php';

const ANALYSE_IA_LISTE_MAX = 4;      // éléments par liste de la fiche
const ANALYSE_IA_TEXTE_MAX = 300;    // caractères par élément
const SIMILAIRES_JOURS = 14;         // fenêtre de recherche des signalements similaires
const PRIORITES_IA = ['haute', 'normale', 'basse'];

/** Analyser = voir la demande ET pouvoir la traiter ou l'orienter (pas l'élu en lecture seule). */
function peutAnalyserDemande(array $demande): bool
{
    return peutVoirDemande($demande) && (peutTraiterDemande($demande) || peutReorienterDemande($demande));
}

/** Noms de voies cités dans un texte : « rue Kervégan », « place du Bouffay »... */
function voiesCitees(string $texte): array
{
    preg_match_all(
        "/\\b(?:rue|avenue|boulevard|bd|place|quai|allée|impasse|chemin|route|cours|passage|square|pont)\\s+(?:(?:de\\s+la|de\\s+l['’]|du|des|de|d['’])\\s*)?\\p{Lu}[\\p{L}'’\\-]+(?:\\s+\\p{Lu}[\\p{L}'’\\-]+)?/iu",
        $texte,
        $m
    );
    $voies = [];
    foreach ($m[0] as $v) {
        $v = preg_replace('/\s+/u', ' ', trim($v));
        if (mb_strlen($v) >= 8) {
            $voies[mb_strtolower($v)] = $v;
        }
    }
    return array_slice(array_values($voies), 0, 3);
}

/**
 * Signalements similaires : même voie citée, 14 derniers jours, visibles
 * par l'agent connecté (mêmes droits que la liste des demandes).
 * @return list<array{id:int, statut:string, type:string, date:string, extrait:string}>
 */
function similairesDemande(PDO $pdo, array $demande): array
{
    $voies = voiesCitees((string) $demande['message']);
    if (!$voies) {
        return [];
    }
    [$visible, $params] = conditionDemandesVisibles();
    $ou = [];
    foreach ($voies as $voie) {
        $ou[] = 'd.message LIKE ?';
        $params[] = '%' . addcslashes($voie, '%_\\') . '%';
    }
    $params[] = (int) $demande['id'];
    $stmt = $pdo->prepare("
        SELECT d.id, d.statut, d.message, d.created_at, td.libelle AS type
        FROM demandes d
        LEFT JOIN types_demandes td ON td.id = d.type_id
        WHERE {$visible} AND (" . implode(' OR ', $ou) . ")
          AND d.id <> ? AND d.statut <> 'cloturee'
          AND d.created_at > NOW() - INTERVAL " . SIMILAIRES_JOURS . " DAY
        ORDER BY d.created_at DESC
        LIMIT 5
    ");
    $stmt->execute($params);
    $liste = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $s) {
        $liste[] = [
            'id' => (int) $s['id'],
            'statut' => (string) $s['statut'],
            'type' => (string) ($s['type'] ?? 'Demande'),
            'date' => date('d/m/Y', strtotime((string) $s['created_at'])),
            'extrait' => mb_substr(sanitizeAgentMessage((string) $s['message']), 0, 140),
        ];
    }
    return $liste;
}

/** Texte du dossier envoyé à l'IA : uniquement des données pseudonymisées. */
function dossierPourIA(PDO $pdo, array $demande, array $similaires): string
{
    $id = (int) $demande['id'];
    $t = "DOSSIER DEM-{$id} (fourni par le portail)\n";
    $t .= "Type : " . ($demande['type_libelle'] ?? 'non renseigné') . "\n";
    $t .= "Service actuel : " . ($demande['nom_service'] ?? 'non attribué') . "\n";
    $t .= "Statut : " . ($demande['statut'] ?? '') . " · Priorité actuelle : " . ($demande['priorite'] ?? '') . "\n";
    $t .= "Reçue le : " . date('d/m/Y à H\hi', strtotime((string) $demande['created_at'])) . "\n";
    $t .= "\nMessage du citoyen :\n" . sanitizeAgentMessage((string) $demande['message']) . "\n";

    $notes = $pdo->prepare("SELECT note FROM notes_demandes WHERE demande_id = ? ORDER BY created_at DESC LIMIT 5");
    $notes->execute([$id]);
    $notes = $notes->fetchAll(PDO::FETCH_COLUMN);
    if ($notes) {
        $t .= "\nNotes internes des agents (les plus récentes) :\n";
        foreach ($notes as $n) {
            $t .= "- " . mb_substr(sanitizeAgentMessage((string) $n), 0, 400) . "\n";
        }
    }

    $msgs = $pdo->prepare("SELECT auteur_type, message FROM messages_demandes WHERE demande_id = ? ORDER BY created_at DESC LIMIT 4");
    $msgs->execute([$id]);
    $msgs = array_reverse($msgs->fetchAll(PDO::FETCH_ASSOC));
    if ($msgs) {
        $t .= "\nDerniers échanges avec le citoyen :\n";
        foreach ($msgs as $m) {
            $qui = $m['auteur_type'] === 'agent' ? 'Mairie' : 'Citoyen';
            $t .= "- {$qui} : " . mb_substr(sanitizeAgentMessage((string) $m['message']), 0, 400) . "\n";
        }
    }

    $t .= "\nSignalements similaires (même voie, " . SIMILAIRES_JOURS . " derniers jours, déjà visibles par l'agent) :\n";
    if ($similaires) {
        foreach ($similaires as $s) {
            $t .= "- DEM-{$s['id']} ({$s['type']}, {$s['statut']}, reçue le {$s['date']}) : {$s['extrait']}\n";
        }
    } else {
        $t .= "- aucun\n";
    }
    return $t;
}

/** Nettoie un texte de la fiche : filtre des données personnelles, une ligne, longueur bornée. */
function texteFicheIA(mixed $v): string
{
    $v = is_scalar($v) ? (string) $v : '';
    $v = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $v) ?? '';
    $v = str_replace(['**', '`'], '', $v);
    return mb_substr(trim(sanitizeAgentMessage($v)), 0, ANALYSE_IA_TEXTE_MAX);
}

/**
 * Lit et VÉRIFIE la réponse de l'IA. Renvoie null si elle n'est pas exploitable.
 * @param list<string> $services    noms des services actifs (le service proposé doit en faire partie)
 * @param list<int>    $similaires  numéros des demandes similaires réellement fournies
 */
function lireFicheIA(string $reponse, array $services, array $similaires): ?array
{
    $debut = strpos($reponse, '{');
    $fin = strrpos($reponse, '}');
    if ($debut === false || $fin === false || $fin <= $debut) {
        return null;
    }
    $brut = json_decode(substr($reponse, $debut, $fin - $debut + 1), true);
    if (!is_array($brut)) {
        return null;
    }
    $liste = function (mixed $v): array {
        $sortie = [];
        foreach (is_array($v) ? $v : [] as $e) {
            $e = texteFicheIA($e);
            if ($e !== '') {
                $sortie[] = $e;
            }
        }
        return array_slice($sortie, 0, ANALYSE_IA_LISTE_MAX);
    };
    $service = texteFicheIA($brut['service'] ?? '');
    $priorite = mb_strtolower(texteFicheIA($brut['priorite'] ?? ''));
    $resume = texteFicheIA($brut['resume'] ?? '');
    if ($resume === '' || !in_array($priorite, PRIORITES_IA, true)) {
        return null;
    }
    $ids = [];
    foreach (is_array($brut['similaires'] ?? null) ? $brut['similaires'] : [] as $s) {
        $n = (int) preg_replace('/\D/', '', (string) $s);
        if (in_array($n, $similaires, true)) {
            $ids[] = $n;     // seulement des numéros réellement fournis par le portail
        }
    }
    return [
        'resume' => $resume,
        'service' => in_array($service, $services, true) ? $service : null,
        'service_actuel_correct' => (bool) ($brut['service_actuel_correct'] ?? false),
        'priorite' => $priorite,
        'raison_priorite' => texteFicheIA($brut['raison_priorite'] ?? ''),
        'informations_manquantes' => $liste($brut['informations_manquantes'] ?? []),
        'vigilance' => $liste($brut['vigilance'] ?? []),
        'actions' => $liste($brut['actions'] ?? []),
        'similaires' => array_values(array_unique($ids)),
        'confiance' => max(0, min(100, (int) ($brut['confiance'] ?? 0))),
    ];
}

/** Une ligne courte pour les listes (tableau de bord) : « priorité haute proposée · 1 signalement similaire ». */
function resumeCourtAnalyseIA(?string $json): ?string
{
    $f = $json ? json_decode($json, true) : null;
    if (!is_array($f) || empty($f['priorite'])) {
        return null;
    }
    $morceaux = ['priorité ' . $f['priorite'] . ' proposée'];
    if (!empty($f['service']) && empty($f['service_actuel_correct'])) {
        $morceaux[] = 'vers ' . $f['service'];
    }
    $n = count($f['similaires'] ?? []);
    if ($n > 0) {
        $morceaux[] = $n . ' signalement' . ($n > 1 ? 's' : '') . ' similaire' . ($n > 1 ? 's' : '');
    }
    return implode(' · ', $morceaux);
}

/**
 * Bloc HTML de la fiche (page d'une demande). Tout est échappé ici :
 * le même rendu sert à l'affichage de la page et à la réponse du bouton.
 */
function htmlAnalyseIA(array $fiche, string $le, string $par, bool $peutRelancer): string
{
    $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $h = '<div class="mt-4 rounded-xl bg-violet-50 p-4 ring-1 ring-violet-600/10 text-sm text-violet-950" id="analyse-ia">';
    $h .= '<p class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-violet-700">Analyse de l’IA <span class="font-semibold normal-case tracking-normal text-violet-600">— proposition à vérifier</span></p>';
    $h .= '<p class="mt-2">' . $e($fiche['resume']) . '</p>';
    $h .= '<dl class="mt-3 grid gap-x-4 gap-y-1.5 sm:grid-cols-[auto_1fr]">';
    $service = $fiche['service'] ?? null;
    if ($service) {
        $h .= '<dt class="font-semibold text-violet-800">Service</dt><dd>' . $e($service)
            . ($fiche['service_actuel_correct'] ? ' <span class="text-violet-600">(déjà le bon)</span>' : ' <span class="font-semibold text-violet-700">(à réorienter)</span>') . '</dd>';
    }
    $h .= '<dt class="font-semibold text-violet-800">Priorité proposée</dt><dd><strong>' . $e($fiche['priorite']) . '</strong>'
        . ($fiche['raison_priorite'] !== '' ? ' : ' . $e($fiche['raison_priorite']) : '') . '</dd>';
    $listes = [
        'informations_manquantes' => 'Informations manquantes',
        'vigilance' => 'Points de vigilance',
        'actions' => 'Actions proposées',
    ];
    foreach ($listes as $cle => $titre) {
        if (!empty($fiche[$cle])) {
            $h .= '<dt class="font-semibold text-violet-800">' . $titre . '</dt><dd><ul class="list-disc pl-4">';
            foreach ($fiche[$cle] as $ligne) {
                $h .= '<li>' . $e($ligne) . '</li>';
            }
            $h .= '</ul></dd>';
        }
    }
    if (!empty($fiche['similaires'])) {
        $h .= '<dt class="font-semibold text-violet-800">Signalements similaires</dt><dd>';
        $liens = [];
        foreach ($fiche['similaires'] as $id) {
            $liens[] = '<a class="font-semibold underline" href="gestion_demande.php?id=' . (int) $id . '">DEM-' . (int) $id . '</a>';
        }
        $h .= implode(', ', $liens) . '</dd>';
    }
    $h .= '</dl>';
    $h .= '<p class="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs text-violet-700"><span>Analyse demandée par ' . $e($par) . ' le ' . $e($le)
        . ' · confiance ' . (int) $fiche['confiance'] . ' %</span>';
    if ($peutRelancer) {
        $h .= '<button type="button" class="font-semibold underline" data-analyser-demande>Relancer l’analyse</button>';
    }
    $h .= '</p></div>';
    return $h;
}

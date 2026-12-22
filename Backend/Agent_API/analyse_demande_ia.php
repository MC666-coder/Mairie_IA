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
require_once __DIR__ . '/../Fonctions/historique_demande.php'; // mentionOrigineIATexte()
require_once __DIR__ . '/../Fonctions/gabarit_agent.php';   // STATUTS_AGENT (libellés « En cours »…)

const ANALYSE_IA_LISTE_MAX = 4;      // éléments par liste de la fiche
const ANALYSE_IA_TEXTE_MAX = 300;    // caractères par élément
const SIMILAIRES_JOURS = 14;         // fenêtre de recherche des signalements similaires
const PRIORITES_IA = ['haute', 'normale', 'basse'];
const STATUTS_PROPOSES_IA = ['en_cours', 'en_attente'];  // l'IA ne propose jamais de clôturer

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

/**
 * Nom et prénom connus du citoyen (compte et demande) : le filtre automatique ne
 * reconnaît pas un nom écrit sans civilité (« Jean Martin » en signature), on
 * remplace donc AUSSI ceux-là par [nom] avant tout envoi à l'IA.
 * @return list<string>
 */
function nomsCitoyenDemande(PDO $pdo, array $demande): array
{
    $stmt = $pdo->prepare("SELECT c.prenom_citoyen, c.nom_citoyen, d.nom_citoyen AS nom_demande
                           FROM demandes d LEFT JOIN citoyens c ON c.id = d.citoyen_id WHERE d.id = ?");
    $stmt->execute([(int) $demande['id']]);
    $mots = [];
    foreach ($stmt->fetch(PDO::FETCH_ASSOC) ?: [] as $valeur) {
        foreach (preg_split('/[\s,;]+/u', (string) $valeur) as $mot) {
            if (mb_strlen($mot) >= 3) {
                $mots[mb_strtolower($mot)] = $mot;
            }
        }
    }
    return array_values($mots);
}

/** Masque les noms du citoyen dans un texte (mots entiers, sans tenir compte des majuscules). */
function masquerNomsCitoyen(string $texte, array $noms): string
{
    foreach ($noms as $nom) {
        $texte = preg_replace('/(?<![\p{L}])' . preg_quote($nom, '/') . '(?![\p{L}])/iu', '[nom]', $texte) ?? $texte;
    }
    return $texte;
}

/** Texte du dossier envoyé à l'IA : uniquement des données pseudonymisées. */
function dossierPourIA(PDO $pdo, array $demande, array $similaires): string
{
    $id = (int) $demande['id'];
    // Textes écrits par les personnes : filtre automatique PUIS noms connus du citoyen
    $noms = nomsCitoyenDemande($pdo, $demande);
    $propre = fn (string $texte): string => masquerNomsCitoyen(sanitizeAgentMessage($texte), $noms);
    $t = "DOSSIER DEM-{$id} (fourni par le portail)\n";
    $t .= "Type : " . ($demande['type_libelle'] ?? 'non renseigné') . "\n";
    $t .= "Service actuel : " . ($demande['nom_service'] ?? 'non attribué') . "\n";
    $t .= "Statut : " . ($demande['statut'] ?? '') . " · Priorité actuelle : " . ($demande['priorite'] ?? '') . "\n";
    $t .= "Reçue le : " . date('d/m/Y à H\hi', strtotime((string) $demande['created_at'])) . "\n";
    $t .= "\nMessage du citoyen :\n" . $propre((string) $demande['message']) . "\n";

    $notes = $pdo->prepare("SELECT note FROM notes_demandes WHERE demande_id = ? ORDER BY created_at DESC LIMIT 5");
    $notes->execute([$id]);
    $notes = $notes->fetchAll(PDO::FETCH_COLUMN);
    if ($notes) {
        $t .= "\nNotes internes des agents (les plus récentes) :\n";
        foreach ($notes as $n) {
            $t .= "- " . mb_substr($propre((string) $n), 0, 400) . "\n";
        }
    }

    $msgs = $pdo->prepare("SELECT auteur_type, message FROM messages_demandes WHERE demande_id = ? ORDER BY created_at DESC LIMIT 4");
    $msgs->execute([$id]);
    $msgs = array_reverse($msgs->fetchAll(PDO::FETCH_ASSOC));
    if ($msgs) {
        $t .= "\nDerniers échanges avec le citoyen :\n";
        foreach ($msgs as $m) {
            $qui = $m['auteur_type'] === 'agent' ? 'Mairie' : 'Citoyen';
            $t .= "- {$qui} : " . mb_substr($propre((string) $m['message']), 0, 400) . "\n";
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
        'statut_propose' => in_array($brut['statut_propose'] ?? null, STATUTS_PROPOSES_IA, true) ? $brut['statut_propose'] : null,
        'message_propose' => messageFicheIA($brut['message_propose'] ?? ''),
        'confiance' => max(0, min(100, (int) ($brut['confiance'] ?? 0))),
    ];
}

/** Projet de message au citoyen : filtre des données personnelles, retours à la ligne gardés, longueur bornée. */
function messageFicheIA(mixed $v): string
{
    $v = is_scalar($v) ? (string) $v : '';
    $v = preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/u', ' ', $v) ?? '';
    $lignes = array_map(fn ($l) => trim(sanitizeAgentMessage(str_replace(['**', '`'], '', $l))), explode("\n", $v));
    return mb_substr(trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lignes)) ?? ''), 0, 1200);
}

/** Texte de la note interne proposée (le même texte sert à savoir si elle a déjà été ajoutée). */
function noteAnalyseIA(array $fiche): string
{
    return 'Analyse IA (proposition validée par l’agent) : ' . $fiche['resume'];
}

/**
 * Actions applicables en un clic sous la fiche (modèle 1 : un bouton par
 * ligne, confirmation qui montre « avant → après »). Seulement ce que le
 * profil de l'agent permet, et seulement ce qui changerait vraiment quelque
 * chose. Chaque action passe par le traitement HABITUEL du portail
 * (droits, jeton CSRF, historique, notification au citoyen) avec
 * origine=ia : l'historique note « proposé par l'IA, validé par l'agent ».
 *
 * @param array $demande  id, statut, priorite, service_id, agent_id, nom_service
 * @return list<array{cle:string, libelle:string, detail:string, avertissement:string, url:string, champs:array, type:string}>
 */
function actionsAnalyseIA(PDO $pdo, array $fiche, array $demande): array
{
    $id = (int) $demande['id'];
    $libelleStatut = fn (string $s) => STATUTS_AGENT[$s][0] ?? $s;
    $actions = [];
    $traiter = peutTraiterDemande($demande);

    // 1. Statut (update_statut.php) : jamais pour rouvrir ou clôturer
    $statut = $fiche['statut_propose'] ?? null;
    if ($statut && $traiter && $statut !== $demande['statut']
        && in_array($demande['statut'], ['nouvelle', 'analyse_ia', 'en_cours', 'en_attente'], true)) {
        $actions[] = [
            'cle' => 'statut',
            'libelle' => 'Passer en « ' . $libelleStatut($statut) . ' »',
            'detail' => 'Statut : ' . $libelleStatut((string) $demande['statut']) . ' → ' . $libelleStatut($statut),
            'avertissement' => 'Le citoyen sera prévenu automatiquement.',
            'url' => '../Backend/ajax/update_statut.php?id=' . $id,
            'champs' => ['statut' => $statut],
            'type' => 'appliquer',
        ];
    }

    // 2. Priorité (Modifier_priorite.php). Monter la priorité : toujours proposé.
    //    La baisser : seulement si aucun agent ne l'a déjà choisie (choix humain prioritaire).
    $rang = ['basse' => 0, 'normale' => 1, 'haute' => 2, 'urgente' => 3];
    $baisse = ($rang[$fiche['priorite']] ?? 1) < ($rang[$demande['priorite']] ?? 1);
    if ($baisse) {
        $choisie = $pdo->prepare("SELECT COUNT(*) FROM historique_demandes WHERE demande_id = ? AND action = 'Changement de priorité'");
        $choisie->execute([$id]);
        $baisse = (int) $choisie->fetchColumn() > 0;  // vrai = un agent a choisi : on ne propose pas de baisser
    }
    if ($traiter && $fiche['priorite'] !== $demande['priorite'] && !$baisse) {
        $actions[] = [
            'cle' => 'priorite',
            'libelle' => 'Priorité ' . $fiche['priorite'],
            'detail' => 'Priorité : ' . $demande['priorite'] . ' → ' . $fiche['priorite'],
            'avertissement' => 'Visible des agents seulement ; le citoyen n’est pas prévenu.',
            'url' => '../Backend/ajax/Modifier_priorite.php',
            'champs' => ['demande_id' => $id, 'priorite' => $fiche['priorite']],
            'type' => 'appliquer',
        ];
    }

    // 3. Réorientation (Reorienter_demande.php)
    if (!empty($fiche['service']) && empty($fiche['service_actuel_correct']) && peutReorienterDemande($demande)) {
        $stmt = $pdo->prepare("SELECT id FROM services WHERE nom_service = ? AND actif = 1");
        $stmt->execute([$fiche['service']]);
        $serviceId = (int) $stmt->fetchColumn();
        if ($serviceId > 0 && $serviceId !== (int) $demande['service_id']) {
            $actions[] = [
                'cle' => 'reorienter',
                'libelle' => 'Réorienter vers ' . $fiche['service'],
                'detail' => 'Service : ' . ($demande['nom_service'] ?? 'aucun') . ' → ' . $fiche['service'],
                'avertissement' => 'La demande quitte l’agent assigné ; le citoyen sera prévenu automatiquement.',
                'url' => '../Backend/ajax/Reorienter_demande.php',
                'champs' => ['demande_id' => $id, 'service_id' => $serviceId],
                'type' => 'appliquer',
            ];
        }
    }

    // 4. Note interne avec le résumé (Ajouter_note.php), modifiable par l'agent avant l'ajout ;
    //    plus proposée une fois qu'une note venant de cette analyse a été ajoutée
    //    (repérée dans l'historique par la mention « proposé par l'IA », le texte ayant pu être modifié)
    $note = noteAnalyseIA($fiche);
    $deja = $pdo->prepare("SELECT COUNT(*) FROM historique_demandes h JOIN demandes d ON d.id = h.demande_id
                           WHERE h.demande_id = ? AND h.action = 'Ajout d''une note interne'
                             AND h.details LIKE ? AND h.created_at >= COALESCE(d.analyse_ia_le, '1970-01-01')");
    $deja->execute([$id, '%' . trim(mentionOrigineIATexte())]);
    if ($traiter && (int) $deja->fetchColumn() === 0) {
        $actions[] = [
            'cle' => 'note',
            'libelle' => 'Ajouter le résumé en note interne',
            'detail' => $note,
            'modifiable' => 'note',  // champ envoyé avec le texte corrigé par l'agent
            'avertissement' => 'Visible des agents seulement. Vous pouvez modifier le texte avant de l’ajouter.',
            'url' => '../Backend/ajax/Ajouter_note.php?id=' . $id,
            'champs' => ['note' => $note],
            'type' => 'appliquer',
        ];
    }

    // 5. Message au citoyen : seulement REMPLIR la zone de texte (rien n'est envoyé) ;
    //    seul l'agent assigné peut écrire au citoyen
    if (($fiche['message_propose'] ?? '') !== '' && demandeAMoi($demande)) {
        $actions[] = [
            'cle' => 'message',
            'libelle' => 'Insérer le message proposé',
            'detail' => $fiche['message_propose'],
            'avertissement' => 'Le message est seulement placé dans « Votre message au citoyen » : relisez-le et envoyez-le vous-même.',
            'url' => '',
            'champs' => [],
            'type' => 'inserer',
        ];
    }
    return $actions;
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
function htmlAnalyseIA(array $fiche, string $le, string $par, bool $peutRelancer, string $blocActions = ''): string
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
    $h .= $blocActions;
    $h .= '<p class="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs text-violet-700"><span>Analyse demandée par ' . $e($par) . ' le ' . $e($le)
        . ' · confiance ' . (int) $fiche['confiance'] . ' %</span>';
    if ($peutRelancer) {
        $h .= '<button type="button" class="font-semibold underline" data-analyser-demande>Relancer l’analyse</button>';
    }
    $h .= '</p></div>';
    return $h;
}

/** Modèle 1 : un bouton par action, confirmation « avant → après » juste en dessous. */
function htmlActionsIA(array $actions, string $avertissement = ''): string
{
    // Conteneur toujours présent : analyse_ia.js le remplace en direct (actions_analyse_ia.php)
    if (!$actions) {
        return '<div id="actions-ia">' . $avertissement . '</div>';
    }
    $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $h = '<div id="actions-ia" class="mt-4 border-t border-violet-600/15 pt-3">' . $avertissement . '<p class="text-xs font-bold uppercase tracking-wider text-violet-700">À appliquer en un clic</p><ul class="mt-1">';
    foreach ($actions as $a) {
        $inserer = $a['type'] === 'inserer';
        $h .= '<li class="border-b border-violet-600/10 py-2 last:border-0" data-action-ia="' . $e($a['cle']) . '" data-url="' . $e($a['url']) . '" data-champs="' . $e(json_encode($a['champs'], JSON_UNESCAPED_UNICODE)) . '">';
        $h .= '<div class="flex items-center justify-between gap-3"><span>' . $e($a['libelle']) . '</span>';
        $h .= '<button type="button" data-ouvrir-action class="shrink-0 rounded-lg px-3 py-1 text-xs font-semibold '
            . ($inserer ? 'bg-white text-violet-700 ring-1 ring-violet-600/30 hover:bg-violet-100' : 'bg-violet-600 text-white hover:bg-violet-700')
            . '">' . ($inserer ? 'Insérer' : 'Appliquer') . '</button></div>';
        // Confirmation : ce qui va changer, avant de l'appliquer
        $h .= '<div data-confirmation hidden class="mt-2 rounded-lg bg-white p-3 text-encre-800 ring-1 ring-violet-600/20">';
        if (!empty($a['modifiable'])) {
            // Texte préparé par l'IA, modifiable : c'est le texte du champ qui sera envoyé
            $h .= '<label class="text-xs font-semibold text-violet-800" for="ia-' . $e($a['cle']) . '">Texte (modifiable)</label>'
                . '<textarea id="ia-' . $e($a['cle']) . '" rows="4" maxlength="2000" class="champ-agent mt-1 w-full resize-y text-sm" data-texte-modifiable="' . $e($a['modifiable']) . '">' . $e($a['detail']) . '</textarea>';
        } else {
            $h .= '<p class="' . ($inserer ? 'whitespace-pre-line' : 'font-semibold') . '" data-texte-action>' . $e($a['detail']) . '</p>';
        }
        $h .= '<p class="mt-1 text-xs text-encre-500">' . $e($a['avertissement']) . ' Noté dans l’historique : proposé par l’IA, validé par vous.</p>';
        $h .= '<div class="mt-2 flex gap-2"><button type="button" data-confirmer-action class="rounded-lg bg-violet-600 px-3 py-1 text-xs font-semibold text-white hover:bg-violet-700 disabled:opacity-60">'
            . ($inserer ? 'Insérer dans le message' : 'Confirmer') . '</button>'
            . '<button type="button" data-annuler-action class="rounded-lg px-3 py-1 text-xs font-semibold text-encre-600 ring-1 ring-encre-900/10 hover:bg-encre-50">Annuler</button></div>';
        $h .= '<p data-resultat-action class="mt-2 text-xs" aria-live="polite"></p></div></li>';
    }
    return $h . '</ul></div>';
}

/**
 * Fiche périmée : le citoyen a écrit depuis l'analyse. Les propositions
 * reposent alors sur un dossier incomplet : on le signale (en direct,
 * avec la liste des boutons) et on invite à relancer l'analyse.
 */
function avertissementFicheIA(PDO $pdo, array $demande): string
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM messages_demandes m JOIN demandes d ON d.id = m.demande_id
                           WHERE m.demande_id = ? AND m.auteur_type = 'citoyen' AND m.created_at > d.analyse_ia_le");
    $stmt->execute([(int) $demande['id']]);
    $n = (int) $stmt->fetchColumn();
    if ($n === 0) {
        return '';
    }
    $texte = $n === 1 ? 'Le citoyen a écrit 1 nouveau message' : "Le citoyen a écrit $n nouveaux messages";
    return '<p class="mb-3 rounded-lg bg-amber-50 p-2.5 text-xs font-semibold text-amber-800 ring-1 ring-amber-600/20" data-fiche-perimee>'
        . $texte . ' depuis cette analyse : les propositions peuvent ne plus être à jour.'
        . (peutAnalyserDemande($demande) ? ' <button type="button" class="underline" data-analyser-demande>Relancer l’analyse</button>' : '')
        . '</p>';
}

/** Bloc complet « À appliquer en un clic » : avertissement de fiche périmée + boutons permis. */
function htmlBlocActionsIA(PDO $pdo, array $fiche, array $demande): string
{
    return htmlActionsIA(actionsAnalyseIA($pdo, $fiche, $demande), avertissementFicheIA($pdo, $demande));
}

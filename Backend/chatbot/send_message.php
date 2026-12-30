<?php
/* =========================================================
   Chatbot citoyen : envoi d'un message à l'IA d'accueil
   ---------------------------------------------------------
   - Ouvert à tous (assistant sur toutes les pages publiques) :
       visiteur non connecté → questions seulement, jamais de brouillon ;
       citoyen connecté      → peut aussi préparer une demande.
     Le serveur décide du mode (session), jamais le navigateur.
   - Anti-abus : par session ET par adresse IP (table assistant_messages_ip,
     empreinte SHA-256, effacée après 24 h).
   - Aucune donnée n'est écrite en base : le fil de discussion vit
     dans la session (supprimé à la déconnexion ou après inactivité).
   - Si l'IA prépare une demande, le brouillon est vérifié puis gardé
     en session ; seule la confirmation du citoyen la crée
     (confirmer_demande.php).
   ========================================================= */
session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../Config/api_mairie.php';
require_once __DIR__ . '/../Config/db.php';
require_once __DIR__ . '/../Config/connaissances_commune.php';
require_once __DIR__ . '/../Middleware/auth.php';

const HISTORIQUE_MAX = 6;              // échanges gardés pour le contexte
const MESSAGES_PAR_HEURE_MAX = 60;     // protection contre les abus (coût API), par session
const MESSAGES_IP_VISITEUR_MAX = 30;   // par heure et par adresse IP, visiteurs non connectés
const MESSAGES_IP_MAX = 120;
const REPONSES_GARDEES = 6;            // réponses que le bouton « Plus simple » peut reformuler           // par heure et par adresse IP, tout le monde (plusieurs personnes derrière une même box)

/**
 * L'IA ne répond pas : message clair et boutons de repli dans la fenêtre
 * (chatbot.js : demande avec ce message, appeler l'accueil, réessayer).
 * « pause » : secondes avant le prochain essai si l'IA est en pause (pause_ia.php).
 */
function repondreIndisponible(): never
{
    $pause = secondesPauseIA();
    repondre([
        'response'     => $pause > 0
            ? "L'assistant est en pause quelques minutes. La mairie reste joignable : votre message est gardé, choisissez une autre façon de la contacter."
            : "L'assistant ne répond pas pour le moment. Votre message est gardé : choisissez une autre façon de joindre la mairie.",
        'indisponible' => true,
        'pause'        => $pause,
        'telephone'    => MAIRIE_TELEPHONE,
    ]);
}

function repondre(array $donnees, int $code = 200): never
{
    http_response_code($code);
    echo json_encode($donnees, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Garde uniquement les libellés attendus, en texte court, sans les
 * guillemets que l'IA recopie parfois des consignes (« Annuler » -> Annuler).
 * Ils sont affichés avec textContent : aucun HTML n'est interprété.
 */
function libellesIA(mixed $source, array $cles): array
{
    $libelles = [];
    foreach ($cles as $cle) {
        $valeur = is_array($source) ? ($source[$cle] ?? null) : null;
        if (is_string($valeur) && trim($valeur) !== '' && mb_strlen($valeur) <= 300) {
            $libelles[$cle] = trim(preg_replace('/^[\s«»"“”„]+|[\s«»"“”„]+$/u', '', $valeur));
        }
    }
    return $libelles;
}

/* 1. POST + jeton CSRF ; connecté ou visiteur */
require_once __DIR__ . '/../Fonctions/session_citoyen.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    repondre(['response' => 'Méthode non autorisée.'], 405);
}
verifier_csrf();
// Compte supprimé ou anonymisé (RGPD) : traité comme un visiteur
$connecte = isset($_SESSION['citoyen_id']) && compteCitoyenToujoursActif();

// Changement de mode (connexion, déconnexion, autre compte) : nouvelle conversation,
// rien de ce qui a été écrit avant n'est rattaché au compte
$mode = $connecte ? 'citoyen-' . (int) $_SESSION['citoyen_id'] : 'visiteur';
if (($_SESSION['chat_ia_mode'] ?? null) !== $mode) {
    unset($_SESSION['chat_ia_historique'], $_SESSION['brouillon_demande'], $_SESSION['chat_ia_reponses']);
    $_SESSION['chat_ia_mode'] = $mode;
}

/* IA en pause après plusieurs pannes : réponse immédiate, sans consommer le quota du citoyen */
if (secondesPauseIA() > 0) {
    repondreIndisponible();
}

/* 2. Anti-abus : 1 message toutes les 2 secondes, 60 par heure */
$maintenant = time();
$_SESSION['chat_ia_horodatages'] = array_values(array_filter(
    $_SESSION['chat_ia_horodatages'] ?? [],
    fn($t) => $t > $maintenant - 3600
));
$dernier = end($_SESSION['chat_ia_horodatages']) ?: 0;
if ($maintenant - $dernier < 2) {
    repondre(['response' => "Merci de patienter un instant avant d'envoyer un nouveau message."], 429);
}
if (count($_SESSION['chat_ia_horodatages']) >= MESSAGES_PAR_HEURE_MAX) {
    repondre(['response' => "Vous avez envoyé beaucoup de messages. Merci de réessayer un peu plus tard ou de contacter l'accueil de la mairie."], 429);
}

// Par adresse IP (une nouvelle session ne remet pas le compteur à zéro)
$cleIp = hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? 'inconnue'));
try {
    if (random_int(1, 50) === 1) {
        $pdo->exec("DELETE FROM assistant_messages_ip WHERE cree_le < NOW() - INTERVAL 24 HOUR");
    }
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM assistant_messages_ip WHERE cle_ip = ? AND cree_le > NOW() - INTERVAL 1 HOUR");
    $stmt->execute([$cleIp]);
    if ((int) $stmt->fetchColumn() >= ($connecte ? MESSAGES_IP_MAX : MESSAGES_IP_VISITEUR_MAX)) {
        repondre(['response' => $connecte
            ? "Beaucoup de messages ont été envoyés depuis votre connexion. Merci de réessayer un peu plus tard ou de contacter l'accueil de la mairie."
            : "Beaucoup de messages ont été envoyés depuis votre connexion. Merci de réessayer plus tard, de vous connecter à votre espace citoyen ou de contacter l'accueil de la mairie."], 429);
    }
    $pdo->prepare("INSERT INTO assistant_messages_ip (cle_ip) VALUES (?)")->execute([$cleIp]);
} catch (PDOException $e) {
    error_log('send_message : limite par IP indisponible (migration 028 ?)');
}
$_SESSION['chat_ia_horodatages'][] = $maintenant;

/* 3. Message */
$data = json_decode(file_get_contents('php://input'), true);

/* 3 bis. Bouton « Plus simple » : reformule une réponse déjà donnée, relue dans
   la session par son numéro (le navigateur n'envoie aucun texte) */
if (is_array($data) && isset($data['simplifier'])) {
    $numero = is_int($data['simplifier']) ? $data['simplifier'] : -1;
    $origine = $_SESSION['chat_ia_reponses'][$numero] ?? null;
    if ($origine === null) {
        repondre(['response' => "Cette réponse n'est plus disponible. Posez à nouveau votre question.", 'simple_echec' => true], 404);
    }
    $simple = simplifierReponseIA($origine['texte'], $origine['langue']);
    if ($simple === null) {
        if (secondesPauseIA() > 0) {
            repondreIndisponible();
        }
        repondre(['response' => "La version simple n'est pas disponible pour cette réponse. Vous pouvez réessayer.", 'simple_echec' => true]);
    }
    repondre(['response' => $simple, 'simple' => true, 'langue' => $origine['langue']]);
}

// Interrupteur « Simple » de la fenêtre : réponses en Facile à lire et à comprendre
$modeSimple = is_array($data) && ($data['simple'] ?? false) === true;
$message = trim(is_array($data) ? (string) ($data['message'] ?? '') : '');
if ($message === '') {
    repondre(['response' => 'Votre message est vide.'], 400);
}
$message = mb_substr($message, 0, 1000);

/* 4. Appel de l'IA avec le fil de discussion et les connaissances de la commune */
$historique = $_SESSION['chat_ia_historique'] ?? [];
$IA = callMairieAPI($message, $historique, connaissancesCommune($pdo), $connecte, $modeSimple);

if ($IA === null) {
    repondreIndisponible();
}

// Le fil garde la version pseudonymisée du message (jamais en base)
$historique[] = ['citoyen' => sanitizeAgentMessage($message, true), 'assistant' => $IA['reponse']];
$_SESSION['chat_ia_historique'] = array_slice($historique, -HISTORIQUE_MAX);

// Réponse gardée pour le bouton « Plus simple » (session seulement, 6 dernières)
$numeroReponse = (int) ($_SESSION['chat_ia_compteur'] ?? 0) + 1;
$_SESSION['chat_ia_compteur'] = $numeroReponse;
$_SESSION['chat_ia_reponses'] = array_slice(
    ($_SESSION['chat_ia_reponses'] ?? []) + [$numeroReponse => ['texte' => $IA['reponse'], 'langue' => $IA['langue']]],
    -REPONSES_GARDEES, null, true);

/* 5. Brouillon de demande : vérifié côté serveur, jamais créé ici ;
      jamais pour un visiteur, même si l'IA en produit un */
if (!$connecte) {
    $IA['brouillon'] = null;
    $IA['choix'] = null;
}
$brouillon = null;
if ($IA['brouillon'] !== null) {
    $b = $IA['brouillon'];
    $serviceId = null;
    $serviceNom = trim((string) ($b['service'] ?? ''));
    if ($serviceNom !== '') {
        $stmt = $pdo->prepare("SELECT id, nom_service FROM services WHERE actif = 1 AND nom_service = ?");
        $stmt->execute([$serviceNom]);
        if ($ligne = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $serviceId = (int) $ligne['id'];
        }
    }
    $description = trim((string) ($b['description'] ?? ''));

    // Libellés de la carte traduits par l'IA
    $interface = libellesIA($b['interface'] ?? null,
        ['entete', 'service', 'priorite', 'aide', 'confirmer', 'annuler', 'envoyee', 'annulee']);
    if (isset($interface['envoyee']) && !str_contains($interface['envoyee'], '{numero}')) {
        unset($interface['envoyee']);   // sans le numéro, on garde le message français
    }

    if ($description !== '') {
        $brouillon = [
            'langue'      => $IA['langue'],
            'interface'   => $interface,
            'type'        => in_array($b['type'] ?? '', TYPES_DEMANDE_CITOYEN, true) ? $b['type'] : 'autre',
            'priorite'    => in_array($b['priorite'] ?? '', PRIORITES_CITOYEN, true) ? $b['priorite'] : 'normale',
            'service_id'  => $serviceId,            // null : un agent l'orientera
            'service'     => $serviceId ? $serviceNom : "À déterminer par la mairie",
            'titre'       => mb_substr(trim((string) ($b['titre'] ?? 'Demande')), 0, 120),
            'description' => mb_substr($description, 0, 2000),
        ];
        // Même problème déjà signalé au même endroit ? (recherche du serveur, sans IA)
        require_once __DIR__ . '/../Fonctions/signalement_connu.php';
        $sujetConnu = sujetDuBrouillon($pdo, $brouillon);
        $connu = $sujetConnu
            ? (signalementsConnus($pdo, $sujetConnu, $brouillon['description'], $brouillon['description'], (int) $_SESSION['citoyen_id'])[0] ?? null)
            : null;
        // Le numéro de la demande retrouvée reste en session
        $_SESSION['brouillon_demande'] = $brouillon + ['connu_principale' => $connu && $connu['ma_demande'] === null ? $connu['principale'] : 0];
        if ($connu) {
            $brouillon['connu'] = carteSignalementConnu($connu, $sujetConnu);
        }
    }
}

/* Garde-fou langue : si le citoyen n'écrit pas en français mais que la
   réponse accompagnant un brouillon est revenue en français, on affiche
   plutôt les libellés de la carte, déjà traduits dans sa langue. */
if ($brouillon !== null && $IA['langue'] !== 'fr'
    // mots propres au français (pas « la » ni « le », qui existent en espagnol ou en italien)
    && preg_match_all('/(?<!\p{L})(vous|votre|vos|pour|puis|cliquez|cliquer|vérifiez|vérifier|texte|cette|avec|transmettre|signalement|demande|envoi)(?!\p{L})/iu', $IA['reponse']) >= 3
    && isset($brouillon['interface']['entete'], $brouillon['interface']['aide'])) {
    $IA['reponse'] = $brouillon['interface']['entete'] . "\n" . $brouillon['interface']['aide'];
}

/* 6. Réponse (le navigateur reçoit le brouillon pour l'afficher et le modifier) */
$reponse = ['response' => $IA['reponse'], 'intention' => $IA['intention'], 'langue' => $IA['langue'],
            'reponse_id' => $numeroReponse, 'simple' => $modeSimple];
// Liens proposés : déjà filtrés par liensReponseIA() (pages du site et sites officiels seulement)
if ($IA['liens']) {
    $reponse['liens'] = $IA['liens'];
}

// Choix proposé au citoyen : faire sa demande lui-même ou la faire préparer.
// (pas de choix en même temps qu'un brouillon : il a déjà choisi)
if ($brouillon === null && $IA['choix'] !== null) {
    $choix = libellesIA($IA['choix'], ['assistant', 'moi_meme', 'ou_aller', 'lien']);
    if (isset($choix['assistant'], $choix['moi_meme'])) {
        $reponse['choix'] = $choix;
    }
}
if ($brouillon !== null) {
    unset($brouillon['service_id']);
    $reponse['brouillon'] = $brouillon;
}
repondre($reponse);

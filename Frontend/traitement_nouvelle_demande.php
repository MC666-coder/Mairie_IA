<?php
/* ---------------------------------------
   Sécurisation session
---------------------------------------- */

session_set_cookie_params([
    'httponly' => true,
    'secure'   => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
    'samesite' => 'Strict'
]);
session_start();
require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Fonctions/demande_citoyen.php'; // natures, sujets, longueurs
require_once __DIR__ . '/../Backend/Fonctions/signalement_connu.php'; // « Moi aussi »



// Vérification connexion citoyen
// Session expirée pendant la saisie : retour à la connexion, puis au formulaire
require_once __DIR__ . '/../Backend/Fonctions/session_citoyen.php';
exigerCitoyen('nouvelle_demande.php');

$citoyenId = (int) $_SESSION['citoyen_id'];

/* ---------------------------------------
   En cas d'erreur : retour au formulaire avec un message rouge
   et la saisie conservée (au lieu d'une page blanche)
---------------------------------------- */

function retourFormulaire(string $erreur, array $saisie = []): never
{
    $_SESSION['erreur_demande'] = $erreur;
    $_SESSION['saisie_demande'] = $saisie;
    header('Location: nouvelle_demande.php');
    exit();
}

/* ---------------------------------------
   Vérification méthode POST
---------------------------------------- */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: nouvelle_demande.php');
    exit();
}

/* ---------------------------------------
   Nettoyage des données
---------------------------------------- */

// Le SUJET décide de la nature (type) et du service : le navigateur n'envoie
// ni service ni type, et la priorité est fixée par la mairie (« normale » au départ)
$sujet_id = trim((string) ($_POST['sujet_id'] ?? ''));
$message  = trim((string) ($_POST['message'] ?? ''));
$lieu     = lieuDemande($_POST['lieu'] ?? '');

// Saisie renvoyée au formulaire en cas d'erreur (message tronqué à la longueur maximale)
$saisie = [
    'sujet_id' => $sujet_id,
    'lieu'     => $lieu,
    'message'  => mb_substr($message, 0, MESSAGE_MAX, 'UTF-8'),
];

/* ---------------------------------------
   Vérification CSRF
   (jeton absent ou faux : formulaire trop ancien ou envoyé depuis un autre site)
---------------------------------------- */

if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], (string) $_POST['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); // nouveau jeton
    retourFormulaire('Le formulaire a expiré. Vérifiez vos informations puis renvoyez la demande.', $saisie);
}

/* ---------------------------------------
   Validation des champs
---------------------------------------- */

$sujet = ctype_digit($sujet_id) ? sujetDemande($pdo, (int) $sujet_id) : null;
if ($sujet === null) {
    $saisie['sujet_id'] = '';
    retourFormulaire('Choisissez le sujet de votre demande dans la liste.', $saisie);
}

$longueur = mb_strlen($message, 'UTF-8');
if ($longueur < MESSAGE_MIN) {
    retourFormulaire('Votre message est trop court : écrivez au moins ' . MESSAGE_MIN . ' caractères.', $saisie);
}
if ($longueur > MESSAGE_MAX) {
    retourFormulaire('Votre message est trop long : ' . MESSAGE_MAX . ' caractères au maximum.', $saisie);
}

// Lieu : obligatoire pour les sujets qui en demandent un, ignoré pour les autres
if ((int) $sujet['avec_lieu'] === 1) {
    if (mb_strlen($lieu, 'UTF-8') < LIEU_MIN) {
        retourFormulaire('Indiquez où se trouve le problème (adresse ou endroit précis).', $saisie);
    }
    // Gardé en tête du message : visible par l'agent, dans l'historique et pour l'IA agent
    $description = $message;
    $message = 'Lieu : ' . $lieu . "\n\n" . $message;
}

/* ---------------------------------------
   Anti-spam simple : 1 demande / 5 sec
   (après la validation : une erreur de saisie ne bloque pas le nouvel essai)
---------------------------------------- */

if (time() - (int) ($_SESSION['last_demande_submit'] ?? 0) < 5) {
    retourFormulaire('Vous venez d’envoyer une demande. Patientez quelques secondes avant d’en envoyer une autre.', $saisie);
}
$_SESSION['last_demande_submit'] = time();

/* ---------------------------------------
   « Moi aussi » : le signalement connu montré au citoyen est en session ;
   on revérifie qu'il correspond toujours au sujet et au lieu envoyés
---------------------------------------- */

$principaleId = (int) ($_SESSION['signalement_connu'] ?? 0);
unset($_SESSION['signalement_connu']);
$connus = ($_POST['moi_aussi'] ?? '') === '1' && $principaleId > 0
    ? signalementsConnus($pdo, $sujet, $lieu, $description ?? $message, $citoyenId)
    : [];

/* ---------------------------------------
   Insertion sécurisée dans `demandes`
   (table commune aux portails citoyen ET agent :
    la demande apparaît immédiatement chez les agents)
---------------------------------------- */

$insert = $pdo->prepare("
    INSERT INTO demandes (citoyen_id, service_id, type_id, sujet_id, message, priorite, statut, canal, created_at)
    VALUES (?, ?, (SELECT id FROM types_demandes WHERE code = ?), ?, ?, 'normale', 'nouvelle', 'formulaire', NOW())
");

$insert->execute([
    $citoyenId,
    (int) $sujet['service_id'],
    $sujet['type_code'],
    (int) $sujet['id'],
    $message,
]);

/* ---------------------------------------
   Redirection propre
---------------------------------------- */

$rattachee = $connus && rattacherMoiAussi($pdo, (int) $pdo->lastInsertId(), $principaleId, $connus);

header('Location: Portail_citoyen.php?demande=' . ($rattachee ? 'moi-aussi' : 'success'));
exit();

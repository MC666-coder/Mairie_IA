<?php
/* =========================================================
   Enregistrement des événements de l'agenda (POST uniquement)
   ---------------------------------------------------------
   action = enregistrer  → création ou modification (formulaire evenement_agent.php)
            suite = brouillon | soumettre | publier | garder
   action = publier | depublier | refuser → selon le profil (son service pour un responsable)
   Toujours : agent connecté + jeton CSRF + requêtes préparées.
   ========================================================= */
require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Middleware/permissions.php';
require_once __DIR__ . '/../Backend/Config/app.php'; // journal_securite()

header("X-Content-Type-Options: nosniff");

$agent_id = exiger_agent();
exiger_permission('proposer_evenement'); // l'accueil n'a pas accès à l'agenda
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    refuser_acces(405, 'Méthode non autorisée.');
}
verifier_csrf();

require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Fonctions/evenements_agent.php';

/** Retour à une page avec un message (affiché une seule fois). */
function retourEvenement(string $page, string $message, string $type = 'succes'): never
{
    $_SESSION['evenement_message'] = ['type' => $type, 'texte' => $message];
    header('Location: ' . $page);
    exit;
}

$action = (string) ($_POST['action'] ?? '');
$id     = ctype_digit((string) ($_POST['id'] ?? '')) ? (int) $_POST['id'] : 0;

$evenement = null;
if ($id > 0) {
    $evenement = evenementParId($pdo, $id);
    if (!$evenement) {
        retourEvenement('gestion_evenements.php', 'Cet événement est introuvable.', 'erreur');
    }
}

/* ---------------------------------------------------------
   1) Publication / dépublication / refus
      (tous les événements, ou ceux de son service pour un responsable)
--------------------------------------------------------- */
if (in_array($action, ['publier', 'depublier', 'refuser'], true)) {
    if (!$evenement) {
        retourEvenement('gestion_evenements.php', 'Cet événement est introuvable.', 'erreur');
    }
    if (!peutPublierEvenement($evenement)) {
        refuser_acces(403, 'Accès refusé : vous ne pouvez pas publier les événements de ce service.');
    }

    publicationEvenement($pdo, $id, $action, $agent_id);
    journal_securite('evenements.log', "Agent #$agent_id : $action l'événement #$id");

    $messages = [
        'publier'   => 'L’événement est publié : il apparaît dans l’agenda des citoyens.',
        'depublier' => 'L’événement est retiré de l’agenda public.',
        'refuser'   => 'L’événement est refusé.',
    ];
    // Retour à la page d'où vient l'action (liste filtrée ou formulaire)
    $retour = ($_POST['retour'] ?? '') === 'fiche' ? 'evenement_agent.php?id=' . $id : 'gestion_evenements.php';
    retourEvenement($retour, $messages[$action]);
}

/* ---------------------------------------------------------
   2) Création ou modification
--------------------------------------------------------- */
if ($action !== 'enregistrer') {
    refuser_acces(400, 'Action inconnue.');
}

$suite = (string) ($_POST['suite'] ?? 'brouillon');
$suitesPermises = peutPublierEvenements() ? ['brouillon', 'soumettre', 'publier', 'garder'] : ['brouillon', 'soumettre'];
if (!in_array($suite, $suitesPermises, true)) {
    refuser_acces(403, 'Accès refusé : droits insuffisants.');
}

if ($evenement && !peutModifierEvenement($evenement, $agent_id)) {
    retourEvenement('gestion_evenements.php',
        'Vous ne pouvez pas modifier cet événement (déjà validé, ou créé par un autre agent).', 'erreur');
}

[$donnees, $saisie, $erreur] = lireFormulaireEvenement($pdo, $_POST);
$pageFormulaire = 'evenement_agent.php' . ($id ? '?id=' . $id : '');
if ($erreur !== '') {
    $_SESSION['evenement_saisie'] = $saisie; // le formulaire est re-rempli
    retourEvenement($pageFormulaire, $erreur, 'erreur');
}

// Publier, ou garder publié, un événement du service choisi : un responsable
// ne publie que pour son service (il ne peut pas « déplacer » un événement publié ailleurs)
$resteraPublie = $suite === 'publier' || ($suite === 'garder' && $evenement && $evenement['statut'] === 'publie');
if ($resteraPublie && !peutPublierDansService($donnees['service_id'])) {
    $_SESSION['evenement_saisie'] = $saisie;
    retourEvenement($pageFormulaire, 'Vous ne pouvez publier que les événements de votre service.', 'erreur');
}

try {
    if ($evenement) {
        modifierEvenement($pdo, $id, $donnees);
    } else {
        $id = creerEvenement($pdo, $donnees, $agent_id, $suite === 'soumettre' ? 'en_attente' : 'brouillon');
    }

    // Statut après l'enregistrement
    if ($suite === 'publier') {
        publicationEvenement($pdo, $id, 'publier', $agent_id);
        journal_securite('evenements.log', "Agent #$agent_id : publier l'événement #$id");
        $message = 'Événement enregistré et publié dans l’agenda des citoyens.';
    } elseif ($suite === 'garder' && $evenement) {
        $message = 'Modifications enregistrées.';
    } else {
        changerStatutEvenement($pdo, $id, $suite === 'soumettre' ? 'en_attente' : 'brouillon');
        $message = $suite === 'soumettre'
            ? 'Événement envoyé pour validation : votre responsable de service peut maintenant le publier.'
            : 'Brouillon enregistré.';
    }
} catch (PDOException $e) {
    error_log('traitement_evenement : ' . $e->getMessage());
    $_SESSION['evenement_saisie'] = $saisie;
    retourEvenement($pageFormulaire, 'L’événement n’a pas pu être enregistré. Réessayez.', 'erreur');
}

retourEvenement('evenement_agent.php?id=' . $id, $message);

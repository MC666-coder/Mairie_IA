<?php
/* =========================================================
   Enregistrement des chantiers (POST uniquement)
   action = enregistrer (création ou modification) | supprimer
   Droit : peutGererTravaux() ; jeton CSRF ; requêtes préparées ;
   journal Agent-prenium/logs/travaux.log.
   ========================================================= */
require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Middleware/permissions.php';
require_once __DIR__ . '/../Backend/Config/app.php'; // journal_securite()

header("X-Content-Type-Options: nosniff");

$agent_id = exiger_agent();
if (!peutGererTravaux()) {
    refuser_acces(403, 'Accès refusé : la carte des travaux est gérée par le service Voirie et travaux.');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    refuser_acces(405, 'Méthode non autorisée.');
}
verifier_csrf();

require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Fonctions/travaux_agent.php';

function retourTravaux(string $page, string $texte, string $type = 'succes'): never
{
    $_SESSION['travaux_message'] = ['type' => $type, 'texte' => $texte];
    header('Location: ' . $page);
    exit;
}

$action = (string) ($_POST['action'] ?? '');
$id = ctype_digit((string) ($_POST['id'] ?? '')) ? (int) $_POST['id'] : 0;
if ($id && !chantierParId($pdo, $id)) {
    retourTravaux('gestion_travaux.php', 'Ce chantier est introuvable.', 'erreur');
}

if ($action === 'supprimer') {
    if (!$id || empty($_POST['confirmation'])) {
        retourTravaux('travaux_agent.php?id=' . $id, 'Cochez la case de confirmation pour supprimer le chantier.', 'erreur');
    }
    supprimerChantier($pdo, $id);
    journal_securite('travaux.log', "Chantier #$id supprimé par l'agent #$agent_id");
    retourTravaux('gestion_travaux.php', 'Chantier supprimé : il n’apparaît plus sur la carte.');
}

if ($action !== 'enregistrer') {
    refuser_acces(400, 'Action inconnue.');
}

[$donnees, $saisie, $erreur] = lireFormulaireTravaux($_POST);
$page = 'travaux_agent.php' . ($id ? '?id=' . $id : '');
if ($erreur !== '') {
    $_SESSION['travaux_saisie'] = $saisie; // le formulaire est re-rempli
    retourTravaux($page, $erreur, 'erreur');
}

try {
    $id = enregistrerChantier($pdo, $id ?: null, $donnees);
} catch (Throwable $e) {
    error_log('traitement_travaux : ' . $e->getMessage());
    $_SESSION['travaux_saisie'] = $saisie;
    retourTravaux($page, 'Le chantier n’a pas pu être enregistré. Réessayez.', 'erreur');
}
journal_securite('travaux.log', "Chantier #$id enregistré par l'agent #$agent_id ({$donnees['statut']}, "
    . count($donnees['lignes']) . ' ligne(s))');

$texte = $donnees['statut'] === 'termine'
    ? 'Chantier enregistré. Ses dates sont passées : il n’apparaît plus sur la carte publique.'
    : 'Chantier enregistré : il apparaît sur la carte publique des travaux.';
retourTravaux('travaux_agent.php?id=' . $id, $texte);

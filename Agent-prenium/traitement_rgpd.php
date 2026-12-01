<?php
/* =========================================================
   Actions du référent RGPD (POST uniquement, permission « rgpd »)
   ---------------------------------------------------------
   rechercher  : e-mail exact -> fiche du citoyen (l'e-mail ne passe
                 jamais dans l'adresse de la page ni dans les journaux)
   exporter    : fichier JSON des données (inscrit au registre)
   anonymiser  : effacement par anonymisation (inscrit au registre)
   refuser     : refus motivé d'une demande d'effacement en attente
   ========================================================= */
require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Middleware/permissions.php';
require_once __DIR__ . '/../Backend/Config/app.php'; // journal_securite(), NOM_COMMUNE

header("X-Content-Type-Options: nosniff");

$agent_id = exiger_agent();
exiger_permission('rgpd');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    refuser_acces(405, 'Méthode non autorisée.');
}
verifier_csrf();

require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Fonctions/rgpd.php';

function retourRgpd(string $texte, string $type = 'succes', int $citoyenId = 0): never
{
    $_SESSION['rgpd_message'] = ['type' => $type, 'texte' => $texte];
    header('Location: donnees_personnelles.php' . ($citoyenId ? '?citoyen=' . $citoyenId . '#fiche' : ''));
    exit;
}

$action    = (string) ($_POST['action'] ?? '');
$citoyenId = ctype_digit((string) ($_POST['citoyen_id'] ?? '')) ? (int) $_POST['citoyen_id'] : 0;

if ($action === 'rechercher') {
    $email = trim((string) ($_POST['email'] ?? ''));
    $id = filter_var($email, FILTER_VALIDATE_EMAIL) ? citoyenParEmail($pdo, $email) : null;
    if ($id === null) {
        retourRgpd('Aucun compte citoyen avec cette adresse e-mail exacte.', 'erreur');
    }
    retourRgpd('Citoyen trouvé.', 'succes', $id);
}

if (!compteCitoyen($pdo, $citoyenId)) {
    retourRgpd('Citoyen introuvable.', 'erreur');
}

switch ($action) {
    case 'exporter':
        // Une demande d'accès en attente du citoyen est close par cet export
        $attente = demandeRgpdEnAttente($pdo, $citoyenId, 'acces');
        if ($attente) {
            cloreDemandeRgpd($pdo, (int) $attente['id'], 'traitee', $agent_id);
        } else {
            inscrireRegistre($pdo, $citoyenId, 'acces', 'mairie', 'traitee', $agent_id);
        }
        journal_securite('rgpd.log', "Export des données du citoyen #$citoyenId par l'agent #$agent_id");
        envoyerExport(donneesCitoyen($pdo, $citoyenId), NOM_COMMUNE);

    case 'anonymiser':
        if (empty($_POST['confirmation'])) {
            retourRgpd('Cochez la case de confirmation pour anonymiser le compte.', 'erreur', $citoyenId);
        }
        $refus = anonymiserCitoyen($pdo, $citoyenId);
        if ($refus !== '') {
            retourRgpd($refus, 'erreur', $citoyenId);
        }
        $attente = demandeRgpdEnAttente($pdo, $citoyenId, 'effacement');
        if ($attente) {
            cloreDemandeRgpd($pdo, (int) $attente['id'], 'traitee', $agent_id);
        } else {
            inscrireRegistre($pdo, $citoyenId, 'effacement', 'mairie', 'traitee', $agent_id);
        }
        journal_securite('rgpd.log', "Anonymisation du citoyen #$citoyenId par l'agent #$agent_id");
        retourRgpd('Le compte est anonymisé. Les demandes sont conservées sans identité.', 'succes', $citoyenId);

    case 'refuser':
        $registreId = ctype_digit((string) ($_POST['registre_id'] ?? '')) ? (int) $_POST['registre_id'] : 0;
        $motif = trim((string) ($_POST['motif'] ?? ''));
        if ($motif === '' || mb_strlen($motif, 'UTF-8') > 500) {
            retourRgpd('Indiquez le motif du refus (500 caractères au plus).', 'erreur', $citoyenId);
        }
        $attente = demandeRgpdEnAttente($pdo, $citoyenId, 'effacement');
        if (!$attente || (int) $attente['id'] !== $registreId) {
            retourRgpd('Cette demande n’est plus en attente.', 'erreur', $citoyenId);
        }
        cloreDemandeRgpd($pdo, $registreId, 'refusee', $agent_id, $motif);
        journal_securite('rgpd.log', "Refus de la demande RGPD-$registreId (citoyen #$citoyenId) par l'agent #$agent_id");
        retourRgpd('Demande refusée et motif inscrit au registre. Pensez à en informer le citoyen.', 'succes', $citoyenId);

    default:
        refuser_acces(400, 'Action inconnue.');
}

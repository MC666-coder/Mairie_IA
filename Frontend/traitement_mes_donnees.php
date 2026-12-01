<?php
/* =========================================================
   Droits RGPD du citoyen (POST + jeton CSRF, citoyen connecté)
   exporter   : télécharge SES données (inscrit au registre)
   effacement : envoie une demande au référent RGPD (registre)
   ========================================================= */
session_set_cookie_params([
    'httponly' => true,
    'secure'   => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
    'samesite' => 'Strict'
]);
session_start();

require_once __DIR__ . '/../Backend/Fonctions/session_citoyen.php';
$citoyenId = exigerCitoyen();

require_once __DIR__ . '/../Backend/Middleware/auth.php'; // verifier_csrf()
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    refuser_acces(405, 'Méthode non autorisée.');
}
verifier_csrf();

require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Config/app.php'; // journal_securite(), NOM_COMMUNE
require_once __DIR__ . '/../Backend/Fonctions/rgpd.php';

function retourMesDonnees(string $texte, string $type = 'succes'): never
{
    $_SESSION['mes_donnees_message'] = ['type' => $type, 'texte' => $texte];
    header('Location: mes_donnees.php');
    exit;
}

$compte = compteCitoyen($pdo, $citoyenId);
if (!$compte || $compte['anonymise_le'] !== null) {
    retourMesDonnees('Ce compte n’existe plus.', 'erreur');
}

$action = (string) ($_POST['action'] ?? '');

if ($action === 'exporter') {
    inscrireRegistre($pdo, $citoyenId, 'acces', 'citoyen', 'traitee');
    journal_securite('rgpd.log', "Export de ses données par le citoyen #$citoyenId");
    envoyerExport(donneesCitoyen($pdo, $citoyenId), NOM_COMMUNE);
}

if ($action === 'effacement') {
    if (empty($_POST['confirmation'])) {
        retourMesDonnees('Cochez la case de confirmation pour envoyer votre demande.', 'erreur');
    }
    if (demandeRgpdEnAttente($pdo, $citoyenId, 'effacement')) {
        retourMesDonnees('Vous avez déjà une demande d’effacement en cours d’examen.', 'erreur');
    }
    $id = inscrireRegistre($pdo, $citoyenId, 'effacement', 'citoyen', 'en_attente');
    journal_securite('rgpd.log', "Demande d'effacement RGPD-$id reçue du citoyen #$citoyenId");
    retourMesDonnees('Votre demande d’effacement est envoyée. La mairie vous répondra dans un délai d’un mois.');
}

refuser_acces(400, 'Action inconnue.');

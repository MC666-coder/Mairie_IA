<?php
/* =========================================================
   Enregistrement d'un agent modifié (agent_droits.php) — POST
   ---------------------------------------------------------
   Administrateur uniquement + jeton CSRF. Garde-fous :
     - personne ne change son propre profil ni ne se désactive ;
     - il reste toujours au moins un administrateur actif ;
     - un compte en attente d'activation ne peut pas être « activé » ici
       (l'agent doit d'abord choisir son mot de passe) ;
     - chaque changement est écrit dans le journal de sécurité.
   ========================================================= */
require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Middleware/permissions.php';
require_once __DIR__ . '/../Backend/Config/app.php'; // journal_securite()

header("X-Content-Type-Options: nosniff");

$admin_id = exiger_agent();
exiger_permission('gerer_agents');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    refuser_acces(405, 'Méthode non autorisée.');
}
verifier_csrf();

require_once __DIR__ . '/../Backend/Config/db.php';

function retourAgent(string $page, string $texte, string $type = 'succes'): never
{
    $_SESSION['agents_message'] = ['type' => $type, 'texte' => $texte];
    header('Location: ' . $page);
    exit;
}

$id = ctype_digit((string) ($_POST['id'] ?? '')) ? (int) $_POST['id'] : 0;
$stmt = $pdo->prepare("SELECT id, email, role, niveau_acces, service_id, statut, doit_definir_mot_de_passe FROM agents WHERE id = ?");
$stmt->execute([$id]);
$cible = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$cible) {
    retourAgent('gestion_agents.php', 'Cet agent est introuvable.', 'erreur');
}
$page = 'agent_droits.php?id=' . $id;
$moi  = $id === $admin_id;

/* ---------------------------------------------------------
   1) Lecture et listes blanches
--------------------------------------------------------- */
$fonction = trim((string) ($_POST['role'] ?? ''));
// Fonction de la liste, ou fonction actuelle conservée telle quelle
if (!isset(FONCTIONS_AGENT[$fonction]) && $fonction !== $cible['role']) {
    retourAgent($page, 'Choisissez une fonction dans la liste.', 'erreur');
}

$serviceId = ctype_digit((string) ($_POST['service_id'] ?? '')) ? (int) $_POST['service_id'] : 0;
$stmt = $pdo->prepare("SELECT COUNT(*) FROM services WHERE id = ?");
$stmt->execute([$serviceId]);
if (!$stmt->fetchColumn()) {
    retourAgent($page, 'Choisissez un service dans la liste.', 'erreur');
}

// Son propre compte : profil et état inchangés (les champs sont d'ailleurs désactivés)
$profil = $moi ? $cible['niveau_acces'] : (string) ($_POST['niveau_acces'] ?? '');
if (!isset(PROFILS_AGENT[$profil])) {
    retourAgent($page, 'Choisissez un profil d’accès.', 'erreur');
}

$enAttente = (int) $cible['doit_definir_mot_de_passe'] === 1;
$statut = ($moi || $enAttente) ? $cible['statut'] : (isset($_POST['actif']) ? 'actif' : 'inactif');

/* ---------------------------------------------------------
   2) Toujours au moins un administrateur actif
--------------------------------------------------------- */
$perdAdmin = $cible['niveau_acces'] === 'administrateur' && $cible['statut'] === 'actif'
    && ($profil !== 'administrateur' || $statut !== 'actif');
if ($perdAdmin) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM agents
                           WHERE niveau_acces = 'administrateur' AND statut = 'actif' AND id <> ?");
    $stmt->execute([$id]);
    if ((int) $stmt->fetchColumn() === 0) {
        retourAgent($page, 'Impossible : il doit toujours rester au moins un administrateur actif.', 'erreur');
    }
}

/* ---------------------------------------------------------
   3) Enregistrement + journal
--------------------------------------------------------- */
$stmt = $pdo->prepare("UPDATE agents SET role = ?, niveau_acces = ?, service_id = ?, statut = ? WHERE id = ?");
$stmt->execute([$fonction, $profil, $serviceId, $statut, $id]);

$changements = [];
if ($fonction !== $cible['role'])                   { $changements[] = 'fonction'; }
if ($profil !== $cible['niveau_acces'])             { $changements[] = "profil {$cible['niveau_acces']} -> $profil"; }
if ($serviceId !== (int) $cible['service_id'])      { $changements[] = 'service'; }
if ($statut !== $cible['statut'])                   { $changements[] = "compte $statut"; }
/* ---------------------------------------------------------
   4) Agent désactivé : ses demandes en cours redeviennent « non assignées »
      (elles ne restent pas bloquées au nom d'un agent qui est parti) ;
      son responsable de service les réattribue. Trace dans l'historique.
--------------------------------------------------------- */
$liberees = 0;
if ($statut === 'inactif' && $cible['statut'] === 'actif') {
    require_once __DIR__ . '/../Backend/Fonctions/historique_demande.php'; // journaliserAction()
    $stmt = $pdo->prepare("SELECT id FROM demandes WHERE agent_id = ? AND statut NOT IN ('resolue', 'cloturee')");
    $stmt->execute([$id]);
    $enCours = $stmt->fetchAll(PDO::FETCH_COLUMN);
    if ($enCours) {
        $marques = implode(',', array_fill(0, count($enCours), '?'));
        $pdo->prepare("UPDATE demandes SET agent_id = NULL, date_mise_a_jour = NOW() WHERE id IN ($marques)")
            ->execute(array_map('intval', $enCours));
        foreach ($enCours as $demandeId) {
            journaliserAction($pdo, (int) $demandeId, $admin_id, 'Désassignation',
                'L’agent assigné a été désactivé : demande à réattribuer.');
        }
        $liberees = count($enCours);
        $changements[] = "$liberees demande(s) désassignée(s)";
    }
}

if ($changements) {
    journal_securite('droits_agents.log',
        "Agent #$id modifié par l'agent #$admin_id : " . implode(', ', $changements));
}

$texte = $changements ? 'Agent mis à jour.' : 'Aucun changement.';
if ($liberees > 0) {
    $texte .= " $liberees demande(s) en cours sont repassées « non assignées » : son responsable de service doit les réattribuer.";
}
retourAgent('gestion_agents.php', $texte);

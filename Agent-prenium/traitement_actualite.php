<?php
/* =========================================================
   Enregistrement des actualités (POST uniquement)
   ---------------------------------------------------------
   action = enregistrer → création ou modification (actualite_agent.php)
            suite = brouillon | publier
   action = retirer     → repasse en brouillon (plus visible des citoyens)
   action = supprimer   → effacée avec sa photo (case de confirmation)
   Droit publier_actualites ; jeton CSRF ; requêtes préparées ;
   journal Agent-prenium/logs/actualites.log.
   ========================================================= */
require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Middleware/permissions.php';
require_once __DIR__ . '/../Backend/Config/app.php'; // journal_securite()

header("X-Content-Type-Options: nosniff");

$agent_id = exiger_agent();
exiger_permission('publier_actualites');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    refuser_acces(405, 'Méthode non autorisée.');
}
// Photo trop lourde pour le serveur (post_max_size) : PHP vide $_POST, jeton compris
if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $_SESSION['actualite_message'] = ['type' => 'erreur', 'texte' => 'La photo est trop lourde (5 Mo au maximum).'];
    header('Location: gestion_actualites.php');
    exit;
}
verifier_csrf();

require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Fonctions/actualites_agent.php';

function retourActualite(string $page, string $texte, string $type = 'succes'): never
{
    $_SESSION['actualite_message'] = ['type' => $type, 'texte' => $texte];
    header('Location: ' . $page);
    exit;
}

$action = (string) ($_POST['action'] ?? '');
$id = ctype_digit((string) ($_POST['id'] ?? '')) ? (int) $_POST['id'] : 0;
$actu = $id ? actualiteParId($pdo, $id) : null;
if ($id && !$actu) {
    retourActualite('gestion_actualites.php', 'Cette actualité est introuvable.', 'erreur');
}

/* ---------- Retirer du site ---------- */
if ($action === 'retirer') {
    if (!$actu) {
        retourActualite('gestion_actualites.php', 'Cette actualité est introuvable.', 'erreur');
    }
    $pdo->prepare("UPDATE news SET statut = 'brouillon', a_la_une = 0, modifie_le = NOW(), modifie_par = ? WHERE id = ?")
        ->execute([$agent_id, $id]);
    journal_securite('actualites.log', "Actualité #$id retirée du site par l'agent #$agent_id");
    retourActualite('actualite_agent.php?id=' . $id, 'L’actualité est retirée du site : elle redevient un brouillon.');
}

/* ---------- Supprimer ---------- */
if ($action === 'supprimer') {
    if (!$actu || empty($_POST['confirmation'])) {
        retourActualite('actualite_agent.php?id=' . $id, 'Cochez la case de confirmation pour supprimer l’actualité.', 'erreur');
    }
    $pdo->prepare("DELETE FROM news WHERE id = ?")->execute([$id]);
    supprimerImageActualite($actu['image']);
    journal_securite('actualites.log', "Actualité #$id supprimée par l'agent #$agent_id");
    retourActualite('gestion_actualites.php', 'Actualité supprimée.');
}

/* ---------- Créer ou modifier ---------- */
if ($action !== 'enregistrer') {
    refuser_acces(400, 'Action inconnue.');
}
$suite = (string) ($_POST['suite'] ?? 'brouillon');
if (!in_array($suite, ['brouillon', 'publier'], true)) {
    refuser_acces(400, 'Action inconnue.');
}

[$donnees, $saisie, $erreur] = lireFormulaireActualite($_POST);
$page = 'actualite_agent.php' . ($id ? '?id=' . $id : '');
if ($erreur !== '') {
    $_SESSION['actualite_saisie'] = $saisie;
    retourActualite($page, $erreur, 'erreur');
}

// Photo : nouvelle, retirée, ou inchangée
[$nouvelleImage, $erreurImage] = enregistrerImageActualite($_FILES['image'] ?? null);
if ($erreurImage !== '') {
    $_SESSION['actualite_saisie'] = $saisie;
    retourActualite($page, $erreurImage, 'erreur');
}
$image = false;
if ($nouvelleImage !== null) {
    $image = $nouvelleImage;
} elseif (!empty($_POST['retirer_image'])) {
    $image = null;
}
$imageFinale = $image === false ? ($actu['image'] ?? null) : $image;
if ($imageFinale && $donnees['image_alt'] === null) {
    supprimerImageActualite($nouvelleImage); // rien n'est gardé si le formulaire est refusé
    $_SESSION['actualite_saisie'] = $saisie;
    retourActualite($page, 'Décrivez la photo en quelques mots (pour les personnes aveugles ou malvoyantes).', 'erreur');
}
// Seule une actualité publiée peut être « À la une »
if ($suite !== 'publier') {
    $donnees['a_la_une'] = 0;
}

// « publier » publie, ou garde publiée une actualité déjà en ligne ; « brouillon » la garde hors du site
$statut = $suite === 'publier' ? 'publie' : 'brouillon';

try {
    $id = enregistrerActualite($pdo, $id ?: null, $donnees, $statut, $image, $agent_id);
} catch (PDOException $e) {
    error_log('traitement_actualite : ' . $e->getMessage());
    supprimerImageActualite($nouvelleImage);
    $_SESSION['actualite_saisie'] = $saisie;
    retourActualite($page, 'L’actualité n’a pas pu être enregistrée. Réessayez.', 'erreur');
}
// L'ancienne photo n'est plus utilisée
if ($image !== false && $actu && $actu['image'] && $actu['image'] !== $image) {
    supprimerImageActualite($actu['image']);
}
journal_securite('actualites.log', "Actualité #$id enregistrée ($statut) par l'agent #$agent_id");

$enregistree = actualiteParId($pdo, $id);
$texte = match (etatActualite($enregistree)) {
    'publiee'    => 'Actualité publiée : elle est visible sur le site.',
    'programmee' => 'Actualité programmée : elle apparaîtra le ' . dateActualite($enregistree['date_publication'])
                    . ' à ' . date('H\hi', strtotime($enregistree['date_publication'])) . '.',
    default      => 'Brouillon enregistré : il n’est pas visible des citoyens.',
};
retourActualite('actualite_agent.php?id=' . $id, $texte);

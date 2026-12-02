<?php
/* =========================================================
   Pages réservées aux citoyens connectés
   ---------------------------------------------------------
   Session absente ou expirée : au lieu d'une page blanche, retour à la
   connexion avec le message « Votre session a expiré » ; après la
   reconnexion, le citoyen revient sur la page qu'il voulait voir.
   Usage, en haut d'une page (après session_start()) :
       $citoyenId = exigerCitoyen();
   ========================================================= */

/**
 * Un agent est-il connecté dans ce navigateur ? (la session est partagée
 * entre le portail agent et le site public). Même limite d'inactivité que
 * Backend/Config/session_init.php : une session agent abandonnée ne compte plus.
 */
function agentConnecte(): bool
{
    return !empty($_SESSION['agent_id'])
        && time() - (int) ($_SESSION['LAST_ACTIVITY'] ?? 0) <= 1200;
}

/**
 * Un agent connecté n'a rien à faire dans la connexion, l'inscription ou
 * l'espace citoyen : il est renvoyé vers son portail (JSON 403 pour l'AJAX).
 */
function interdireAuxAgents(): void
{
    if (!agentConnecte()) {
        return;
    }
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest'
        || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Espace réservé aux citoyens : vous êtes connecté en tant qu’agent.']);
        exit;
    }
    require_once __DIR__ . '/../Config/app.php';
    header('Location: ' . chemin_app('Agent-prenium/dashboard_agent.php'));
    exit;
}

/** Page de retour acceptée : un fichier .php du dossier Frontend (jamais une adresse extérieure).
 *  Nom de fichier : lettres, « _ » et « - » (ex. Jeu-enigme.php) ; jamais de « / », « : » ou « .. ». */
function retourCitoyenValide(?string $retour): ?string
{
    if ($retour === null || !preg_match('/^[A-Za-z_-]+\.php(\?[A-Za-z0-9_=&%-]*)?$/', $retour)) {
        return null;
    }
    $fichier = strtok($retour, '?');
    return is_file(__DIR__ . '/../../Frontend/' . $fichier) ? $retour : null;
}

/** Adresse de la page de connexion avec le message « session expirée » et la page de retour. */
function urlReconnexionCitoyen(string $retour = ''): string
{
    $url = 'connexion_citoyen.php?session=expiree';
    if (retourCitoyenValide($retour) !== null) {
        $url .= '&retour=' . rawurlencode($retour);
    }
    return $url;
}

/**
 * Le compte de la session existe-t-il toujours, et n'est-il pas anonymisé (RGPD) ?
 * Relu dans la base une fois par requête : un compte effacé est déconnecté
 * aussitôt, sur toutes les pages de l'espace citoyen.
 */
function compteCitoyenToujoursActif(): bool
{
    static $resultat = null;
    if ($resultat !== null) {
        return $resultat;
    }
    global $pdo;
    require_once __DIR__ . '/../Config/db.php'; // $pdo global (déclaré ci-dessus)
    try {
        $stmt = $pdo->prepare("SELECT anonymise_le FROM citoyens WHERE id = ?");
        $stmt->execute([(int) $_SESSION['citoyen_id']]);
        $compte = $stmt->fetch(PDO::FETCH_ASSOC);
        $resultat = $compte !== false && $compte['anonymise_le'] === null;
    } catch (PDOException $e) {
        // Base sans la migration 017 : on se contente de vérifier que le compte existe
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM citoyens WHERE id = ?");
        $stmt->execute([(int) $_SESSION['citoyen_id']]);
        $resultat = (int) $stmt->fetchColumn() === 1;
    }
    if (!$resultat) {
        // Compte supprimé ou anonymisé : on ferme sa session
        unset($_SESSION['citoyen_id'], $_SESSION['email_citoyen']);
    }
    return $resultat;
}

/** Vérifie la connexion du citoyen ; sinon, redirige vers la connexion (ou JSON 401 pour un appel AJAX). */
function exigerCitoyen(?string $retour = null): int
{
    interdireAuxAgents(); // un agent connecté n'entre pas dans l'espace citoyen

    if (!empty($_SESSION['citoyen_id']) && !empty($_SESSION['email_citoyen']) && compteCitoyenToujoursActif()) {
        return (int) $_SESSION['citoyen_id'];
    }

    $ajax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest'
        || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
    if ($ajax) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Votre session a expiré. Reconnectez-vous.']);
        exit;
    }

    // Par défaut : revenir sur la page demandée (pour une requête GET uniquement)
    if ($retour === null && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $retour = basename(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '')
            . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');
        $retour = rawurldecode($retour);
    }
    header('Location: ' . urlReconnexionCitoyen((string) $retour));
    exit;
}

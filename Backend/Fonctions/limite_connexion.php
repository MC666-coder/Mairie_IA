<?php
/* =========================================================
   LIMITE DES TENTATIVES DE CONNEXION (agents et citoyens)
   ---------------------------------------------------------
   Les échecs sont comptés EN BASE (table tentatives_connexion,
   migration 021), et non plus dans la session : un robot qui
   recommence avec une nouvelle session à chaque essai repartait
   de zéro.

   Deux compteurs sur les 15 dernières minutes :
     - par adresse e-mail visée : protège un compte précis ;
     - par adresse IP : freine un robot qui essaie beaucoup
       d'adresses différentes.
   Ils comptent les échecs que l'adresse ait un compte ou non :
   être bloqué ne révèle donc pas si un compte existe.

   RGPD : l'adresse e-mail n'est jamais enregistrée en clair
   (empreinte SHA-256 seulement) ; les lignes sont effacées
   après 24 heures.
   ========================================================= */

const LIMITE_FENETRE_MINUTES = 15;
const LIMITE_ECHECS_ADRESSE  = 8;   // pour une même adresse e-mail
const LIMITE_ECHECS_IP       = 30;  // depuis une même adresse IP
const LIMITE_CONSERVATION_H  = 24;
const MESSAGE_TROP_DE_TENTATIVES = "Trop de tentatives. Réessayez dans quelques minutes.";

/** Empreinte de l'adresse e-mail (jamais stockée en clair), insensible à la casse. */
function cleConnexion(string $email): string
{
    return hash('sha256', mb_strtolower(trim($email), 'UTF-8'));
}

/**
 * Adresse IP du visiteur. On ne lit PAS X-Forwarded-For : n'importe qui peut
 * l'écrire. Derrière un proxy de confiance, l'adapter ici (et seulement ici).
 */
function ipConnexion(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'inconnue'), 0, 45);
}

/** Vrai si l'adresse e-mail ou l'adresse IP a trop d'échecs récents. */
function connexionBloquee(PDO $pdo, string $espace, string $email): bool
{
    try {
        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(cle = ?), 0) AS par_adresse, COALESCE(SUM(ip = ?), 0) AS par_ip
            FROM tentatives_connexion
            WHERE espace = ? AND (cle = ? OR ip = ?)
              AND cree_le >= NOW() - INTERVAL " . LIMITE_FENETRE_MINUTES . " MINUTE
        ");
        $cle = cleConnexion($email);
        $ip  = ipConnexion();
        $stmt->execute([$cle, $ip, $espace, $cle, $ip]);
        $n = $stmt->fetch(PDO::FETCH_ASSOC);
        return (int) $n['par_adresse'] >= LIMITE_ECHECS_ADRESSE || (int) $n['par_ip'] >= LIMITE_ECHECS_IP;
    } catch (PDOException $e) {
        // Table absente (migration 021 non lancée) : on n'empêche pas tout le monde de se connecter
        error_log('limite_connexion : lecture impossible (migration 021 lancée ?)');
        return false;
    }
}

/** Note un échec (mauvais mot de passe ou adresse inconnue) et efface les lignes de plus de 24 h. */
function noterEchecConnexion(PDO $pdo, string $espace, string $email): void
{
    try {
        $pdo->prepare("INSERT INTO tentatives_connexion (espace, cle, ip) VALUES (?, ?, ?)")
            ->execute([$espace, cleConnexion($email), ipConnexion()]);
        $pdo->exec("DELETE FROM tentatives_connexion WHERE cree_le < NOW() - INTERVAL " . LIMITE_CONSERVATION_H . " HOUR");
    } catch (PDOException $e) {
        error_log('limite_connexion : écriture impossible (migration 021 lancée ?)');
    }
}

/** Connexion réussie : les échecs de cette adresse sont oubliés (ceux de l'IP restent). */
function effacerEchecsConnexion(PDO $pdo, string $espace, string $email): void
{
    try {
        $pdo->prepare("DELETE FROM tentatives_connexion WHERE espace = ? AND cle = ?")
            ->execute([$espace, cleConnexion($email)]);
    } catch (PDOException $e) {
        error_log('limite_connexion : effacement impossible');
    }
}

<?php
/* =========================================================
   EN-TÊTES DE SÉCURITÉ HTTP, envoyés à chaque page
   ---------------------------------------------------------
   Inclus par db.php, app.php et session_init.php : toute page ou
   tout point d'entrée du site passe par au moins l'un d'eux.
   Ils sont aussi dans le .htaccess racine pour les serveurs où le
   module d'en-têtes d'Apache (mod_headers) est actif ; ici, ils
   marchent même sans lui (WampServer l'a désactivé par défaut).

   - X-Content-Type-Options : le navigateur ne « devine » pas le type
     d'un fichier (un texte ne devient pas un script) ;
   - frame-ancestors / X-Frame-Options : le site ne peut pas être
     affiché dans le cadre d'un autre site (anti-clickjacking).
     frame-ancestors n'a d'effet QUE dans un en-tête HTTP : dans une
     balise <meta>, le navigateur l'ignore ;
   - Referrer-Policy : les adresses complètes (avec un jeton, par ex.)
     ne partent pas vers les autres sites ;
   - Permissions-Policy : caméra, micro, position et paiement coupés.
   La Content-Security-Policy principale (scripts, images…) reste
   dans chaque page, car elle dépend de la page (carte, jeu, nonce).
   ========================================================= */

function envoyerEntetesSecurite(): void
{
    static $envoyes = false;
    if ($envoyes || headers_sent() || PHP_SAPI === 'cli') {
        return;
    }
    $envoyes = true;
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: frame-ancestors 'none'", false); // s'ajoute à la CSP de la page
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
}

envoyerEntetesSecurite();

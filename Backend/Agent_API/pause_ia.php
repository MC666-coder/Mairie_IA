<?php
/* =========================================================
   Pause automatique de l'IA citoyen quand le fournisseur est en panne
   ---------------------------------------------------------
   Après PAUSE_IA_ECHECS pannes en PAUSE_IA_FENETRE secondes, le serveur
   n'appelle plus l'IA citoyen pendant PAUSE_IA_DUREE secondes : chaque
   citoyen voit tout de suite « Assistant en pause » et les raccourcis
   (demande, horaires, démarches) au lieu d'attendre une réponse qui
   n'arrivera pas. L'IA est réessayée toute seule à la fin de la pause.
   - Seules les PANNES comptent (clé absente ou refusée, réseau, délai
     dépassé, erreur du fournisseur) : un message refusé par l'IA ou une
     réponse vide n'en sont pas, sinon 3 messages piégés suffiraient à
     couper l'assistant pour tout le monde.
   - L'IA agent n'est jamais mise en pause (un agent préfère réessayer).
   - État dans un petit fichier JSON du dossier temporaire du serveur
     (hors du site, verrouillé pendant l'écriture) : aucune donnée
     personnelle, seulement des horodatages.
   ========================================================= */

const PAUSE_IA_ECHECS  = 3;
const PAUSE_IA_FENETRE = 300;  // secondes
const PAUSE_IA_DUREE   = 300;  // secondes

/** Fichier d'état propre à cette installation du site. */
function fichierPauseIA(): string
{
    return rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR
        . 'mairie_ia_pause_' . substr(hash('sha256', dirname(__DIR__, 2)), 0, 16) . '.json';
}

/** Lit puis modifie l'état sous verrou ; $modifier reçoit l'état et renvoie le nouveau (ou null pour ne rien écrire). */
function etatPauseIA(?callable $modifier = null): array
{
    $vide = ['echecs' => [], 'pause_jusqua' => 0];
    $f = @fopen(fichierPauseIA(), 'c+');
    if ($f === false) {
        return $vide;   // dossier temporaire inaccessible : pas de pause, l'assistant marche comme avant
    }
    flock($f, $modifier ? LOCK_EX : LOCK_SH);
    $etat = json_decode((string) stream_get_contents($f), true);
    $etat = is_array($etat) ? array_merge($vide, $etat) : $vide;
    if ($modifier && ($nouveau = $modifier($etat)) !== null) {
        ftruncate($f, 0);
        rewind($f);
        fwrite($f, json_encode($nouveau));
        fflush($f);
        $etat = $nouveau;
    }
    flock($f, LOCK_UN);
    fclose($f);
    return $etat;
}

/** Secondes de pause restantes (0 = l'IA citoyen est appelée normalement). */
function secondesPauseIA(): int
{
    return max(0, (int) etatPauseIA()['pause_jusqua'] - time());
}

/** Note le résultat d'un appel à l'IA citoyen (true = réponse reçue, false = panne). */
function noterAppelIA(bool $reussi): void
{
    $maintenant = time();
    etatPauseIA(function (array $etat) use ($reussi, $maintenant): ?array {
        if ($reussi) {
            return $etat['echecs'] ? ['echecs' => [], 'pause_jusqua' => 0] : null;
        }
        $echecs = array_values(array_filter($etat['echecs'], fn ($t) => $t > $maintenant - PAUSE_IA_FENETRE));
        $echecs[] = $maintenant;
        if (count($echecs) >= PAUSE_IA_ECHECS) {
            error_log('[IA citoyen] ' . count($echecs) . ' pannes en ' . (PAUSE_IA_FENETRE / 60) . ' min : pause de ' . (PAUSE_IA_DUREE / 60) . ' min');
            return ['echecs' => [], 'pause_jusqua' => $maintenant + PAUSE_IA_DUREE];
        }
        return ['echecs' => $echecs, 'pause_jusqua' => $etat['pause_jusqua']];
    });
}

/**
 * Drapeau « le dernier appel a échoué à cause d'une panne » : levé par les
 * fournisseurs (fournisseurs_ia.php), lu par envoyerPromptIA.
 */
function pannePendantAppelIA(?bool $valeur = null): bool
{
    static $panne = false;
    if ($valeur !== null) {
        $panne = $valeur;
    }
    return $panne;
}

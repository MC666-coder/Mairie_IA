<?php
/* =========================================================
   PHOTOS ENVOYÉES PAR LES AGENTS (actualités, jeu du patrimoine)
   ---------------------------------------------------------
   Une photo n'est JAMAIS enregistrée telle quelle :
     - type réel vérifié (finfo + getimagesize) : JPEG, PNG ou WebP ;
     - taille limitée (5 Mo) et dimensions raisonnables ;
     - redimensionnée puis réencodée par le serveur (GD) : les données
       cachées (position GPS de l'appareil, script glissé dans le
       fichier…) disparaissent ;
     - nom aléatoire (32 caractères), dans un dossier protégé par un
       .htaccess qui ne sert que ces images.
   ========================================================= */

const IMAGE_ENVOYEE_MAX_OCTETS = 5 * 1024 * 1024; // 5 Mo envoyés
const IMAGE_ENVOYEE_PIXELS_MAX = 40_000_000;      // refuse les images géantes (mémoire)
const MOTIF_NOM_IMAGE_ENVOYEE  = '/^[a-f0-9]{32}\.(jpg|webp)$/';

/**
 * Photo envoyée ($_FILES[...]) → [nom du fichier enregistré | null si aucun envoi, erreur ou ''].
 * $dossierRelatif : depuis la racine du projet (ex. 'Frontend/uploads/jeu').
 */
function enregistrerImageEnvoyee(?array $fichier, string $dossierRelatif, int $largeurMax = 1600): array
{
    if (!$fichier || ($fichier['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [null, ''];
    }
    if ($fichier['error'] === UPLOAD_ERR_INI_SIZE || $fichier['error'] === UPLOAD_ERR_FORM_SIZE
        || (int) $fichier['size'] > IMAGE_ENVOYEE_MAX_OCTETS) {
        return [null, 'La photo est trop lourde (5 Mo au maximum).'];
    }
    if ($fichier['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($fichier['tmp_name'])) {
        return [null, 'La photo n’a pas pu être envoyée. Réessayez.'];
    }

    // Type RÉEL du contenu (pas l'extension ni ce que dit le navigateur)
    $type = (new finfo(FILEINFO_MIME_TYPE))->file($fichier['tmp_name']);
    $infos = @getimagesize($fichier['tmp_name']);
    if (!in_array($type, ['image/jpeg', 'image/png', 'image/webp'], true) || !$infos || $infos['mime'] !== $type) {
        return [null, 'La photo doit être une image JPEG, PNG ou WebP.'];
    }
    [$largeur, $hauteur] = $infos;
    if ($largeur < 1 || $hauteur < 1 || $largeur * $hauteur > IMAGE_ENVOYEE_PIXELS_MAX) {
        return [null, 'Les dimensions de la photo ne sont pas acceptées.'];
    }

    $source = match ($type) {
        'image/jpeg' => @imagecreatefromjpeg($fichier['tmp_name']),
        'image/png'  => @imagecreatefrompng($fichier['tmp_name']),
        'image/webp' => @imagecreatefromwebp($fichier['tmp_name']),
    };
    if (!$source) {
        return [null, 'La photo est illisible.'];
    }

    // Redimensionnement (jamais agrandie) puis réencodage
    $nouvelleLargeur = min($largeur, $largeurMax);
    $nouvelleHauteur = (int) round($hauteur * $nouvelleLargeur / $largeur);
    $image = imagecreatetruecolor($nouvelleLargeur, $nouvelleHauteur);
    imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255)); // fond blanc pour les PNG transparents
    imagecopyresampled($image, $source, 0, 0, 0, 0, $nouvelleLargeur, $nouvelleHauteur, $largeur, $hauteur);
    imagedestroy($source);

    $dossier = __DIR__ . '/../../' . $dossierRelatif;
    if (!is_dir($dossier) && !mkdir($dossier, 0755, true)) {
        imagedestroy($image);
        return [null, 'Le dossier des photos est introuvable.'];
    }
    $webp = function_exists('imagewebp');
    $nom = bin2hex(random_bytes(16)) . ($webp ? '.webp' : '.jpg');
    $ok = $webp ? imagewebp($image, "$dossier/$nom", 82) : imagejpeg($image, "$dossier/$nom", 85);
    imagedestroy($image);

    return $ok ? [$nom, ''] : [null, 'La photo n’a pas pu être enregistrée.'];
}

/** Supprime le fichier d'une photo envoyée (nom vérifié : jamais un autre fichier). */
function supprimerImageEnvoyee(?string $nom, string $dossierRelatif): void
{
    if ($nom && preg_match(MOTIF_NOM_IMAGE_ENVOYEE, $nom)) {
        @unlink(__DIR__ . '/../../' . $dossierRelatif . '/' . $nom);
    }
}

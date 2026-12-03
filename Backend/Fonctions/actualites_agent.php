<?php
/* =========================================================
   ACTUALITÉS — côté portail agent
   ---------------------------------------------------------
   Utilisé par :
       Agent-prenium/gestion_actualites.php   (liste)
       Agent-prenium/actualite_agent.php      (formulaire)
       Agent-prenium/traitement_actualite.php (enregistrement, POST)
   Droit : publier_actualites (administrateur, direction, communication).

   Photos : jamais enregistrées telles quelles. Le serveur vérifie
   que c'est une vraie image (JPEG, PNG ou WebP), la redimensionne
   et la réencode : les données cachées (position GPS de l'appareil,
   script glissé dans le fichier…) disparaissent. Nom aléatoire.
   ========================================================= */

require_once __DIR__ . '/actualites.php';

/** Longueurs maximales des champs texte. */
const LIMITES_ACTUALITE = [
    'titre' => 150, 'resume' => 300, 'contenu' => 20000, 'image_alt' => 255, 'credit_image' => 255,
];

const IMAGE_ACTUALITE_MAX_OCTETS = 5 * 1024 * 1024; // 5 Mo envoyés
const IMAGE_ACTUALITE_LARGEUR    = 1600;            // largeur maximale enregistrée
const IMAGE_ACTUALITE_PIXELS_MAX = 40_000_000;      // refuse les images géantes (mémoire)

/** État affiché : publiée, programmée (publiée mais date future) ou brouillon. */
function etatActualite(array $actu): string
{
    if ($actu['statut'] !== 'publie') {
        return 'brouillon';
    }
    return strtotime($actu['date_publication']) > time() ? 'programmee' : 'publiee';
}

const ETATS_ACTUALITE = [
    'publiee'    => ['Publiée',    'bg-marque-50 text-marque-700 ring-marque-600/20'],
    'programmee' => ['Programmée', 'bg-sky-50 text-sky-700 ring-sky-600/20'],
    'brouillon'  => ['Brouillon',  'bg-encre-100 text-encre-600 ring-encre-500/20'],
];

function pastilleActualite(array $actu): string
{
    [$texte, $couleurs] = ETATS_ACTUALITE[etatActualite($actu)];
    return '<span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap ring-1 '
        . $couleurs . '">' . htmlspecialchars($texte, ENT_QUOTES, 'UTF-8') . '</span>';
}

function actualiteParId(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare("SELECT * FROM news WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Lit et vérifie le formulaire. Retourne [données propres, saisie brute, erreur ou ''].
 * Date vide = maintenant.
 */
function lireFormulaireActualite(array $post): array
{
    $saisie = [];
    foreach (['titre', 'resume', 'contenu', 'image_alt', 'credit_image', 'date_publication'] as $champ) {
        $valeur = $post[$champ] ?? '';
        $saisie[$champ] = is_string($valeur) ? trim(str_replace("\r\n", "\n", $valeur)) : '';
    }
    $saisie['a_la_une'] = !empty($post['a_la_une']) ? '1' : '';

    $libelles = ['titre' => 'Titre', 'resume' => 'Résumé', 'contenu' => 'Texte', 'image_alt' => 'Description de la photo',
                 'credit_image' => 'Crédit photo'];
    foreach (LIMITES_ACTUALITE as $champ => $max) {
        if (mb_strlen($saisie[$champ], 'UTF-8') > $max) {
            return [null, $saisie, "Le champ « {$libelles[$champ]} » dépasse $max caractères."];
        }
    }
    foreach (['titre' => 'Le titre', 'resume' => 'Le résumé', 'contenu' => 'Le texte'] as $champ => $nom) {
        if ($saisie[$champ] === '') {
            return [null, $saisie, "$nom est obligatoire."];
        }
    }

    if ($saisie['date_publication'] === '') {
        $date = new DateTimeImmutable('now');
    } else {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $saisie['date_publication']);
        if (!$date || $date->format('Y-m-d\TH:i') !== $saisie['date_publication']) {
            return [null, $saisie, 'La date de publication n’est pas valide.'];
        }
    }

    $vide = fn (string $texte) => $texte === '' ? null : $texte;
    return [[
        'titre'            => $saisie['titre'],
        'resume'           => $saisie['resume'],
        'contenu'          => $saisie['contenu'],
        'image_alt'        => $vide($saisie['image_alt']),
        'credit_image'     => $vide($saisie['credit_image']),
        'a_la_une'         => $saisie['a_la_une'] === '1' ? 1 : 0,
        'date_publication' => $date->format('Y-m-d H:i:s'),
    ], $saisie, ''];
}

/**
 * Photo envoyée ($_FILES['image']) → [nom du fichier enregistré | null si aucun envoi, erreur ou ''].
 */
function enregistrerImageActualite(?array $fichier): array
{
    if (!$fichier || ($fichier['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [null, ''];
    }
    if ($fichier['error'] === UPLOAD_ERR_INI_SIZE || $fichier['error'] === UPLOAD_ERR_FORM_SIZE
        || (int) $fichier['size'] > IMAGE_ACTUALITE_MAX_OCTETS) {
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
    if ($largeur < 1 || $hauteur < 1 || $largeur * $hauteur > IMAGE_ACTUALITE_PIXELS_MAX) {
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
    $nouvelleLargeur = min($largeur, IMAGE_ACTUALITE_LARGEUR);
    $nouvelleHauteur = (int) round($hauteur * $nouvelleLargeur / $largeur);
    $image = imagecreatetruecolor($nouvelleLargeur, $nouvelleHauteur);
    imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255)); // fond blanc pour les PNG transparents
    imagecopyresampled($image, $source, 0, 0, 0, 0, $nouvelleLargeur, $nouvelleHauteur, $largeur, $hauteur);
    imagedestroy($source);

    $dossier = __DIR__ . '/../../' . DOSSIER_IMAGES_ACTUALITES;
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

/** Supprime le fichier d'une photo (nom vérifié). */
function supprimerImageActualite(?string $nom): void
{
    if ($nom && preg_match('/^[a-f0-9]{32}\.(jpg|webp)$/', $nom)) {
        @unlink(__DIR__ . '/../../' . DOSSIER_IMAGES_ACTUALITES . '/' . $nom);
    }
}

/**
 * Crée ou modifie une actualité ; retourne son identifiant.
 * $image : false = ne pas toucher à la photo, null = la retirer, chaîne = nouvelle photo.
 */
function enregistrerActualite(PDO $pdo, ?int $id, array $d, string $statut, string|false|null $image, int $agentId): int
{
    if ($id) {
        $sql = "UPDATE news SET titre = ?, resume = ?, contenu = ?, image_alt = ?, credit_image = ?,
                                a_la_une = ?, date_publication = ?, statut = ?, modifie_le = NOW(), modifie_par = ?"
             . ($image !== false ? ', image = ?' : '') . " WHERE id = ?";
        $valeurs = [$d['titre'], $d['resume'], $d['contenu'], $d['image_alt'], $d['credit_image'],
                    $d['a_la_une'], $d['date_publication'], $statut, $agentId];
        if ($image !== false) {
            $valeurs[] = $image;
        }
        $valeurs[] = $id;
        $pdo->prepare($sql)->execute($valeurs);
    } else {
        $pdo->prepare("INSERT INTO news (titre, resume, contenu, image, image_alt, credit_image, a_la_une,
                                         date_publication, statut, agents_id)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$d['titre'], $d['resume'], $d['contenu'], $image ?: null, $d['image_alt'], $d['credit_image'],
                       $d['a_la_une'], $d['date_publication'], $statut, $agentId]);
        $id = (int) $pdo->lastInsertId();
    }
    // Une seule actualité « À la une »
    if ($d['a_la_une']) {
        $pdo->prepare("UPDATE news SET a_la_une = 0 WHERE id <> ?")->execute([$id]);
    }
    return $id;
}

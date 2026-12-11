<?php
/* =========================================================
   ACTUALITÉS — règles communes (site public et portail agent)
   ---------------------------------------------------------
   Une actualité est visible des citoyens si elle est publiée ET
   que sa date de publication est passée : une date dans le futur
   la PROGRAMME (elle apparaît seule à cette date).
   Photos : Frontend/uploads/actualites/ (nom aléatoire, réencodées
   par le serveur, voir actualites_agent.php).
   Utilisé par : Frontend/Actualites.php, Frontend/actualite_details.php,
   Frontend/index.php (bandeau), Agent-prenium/*actualite*.php
   ========================================================= */

/** Condition SQL d'une actualité visible des citoyens (table news, sans alias). */
const CONDITION_ACTUALITE_PUBLIQUE = "statut = 'publie' AND date_publication <= NOW()";

/** Dossier des photos, depuis la racine du projet. */
const DOSSIER_IMAGES_ACTUALITES = 'Frontend/uploads/actualites';

/**
 * Adresse de la photo d'une actualité, ou null si elle n'existe pas.
 * $prefixe : chemin de la page vers la racine du projet ('../' depuis Frontend/ ou Agent-prenium/).
 * Nom vérifié par liste blanche : pas de « ../ » possible.
 */
function imageActualite(?string $nom, string $prefixe = '../'): ?string
{
    if (!$nom || !preg_match('/^[a-f0-9]{32}\.(jpg|webp)$/', $nom)) {
        return null;
    }
    $fichier = __DIR__ . '/../../' . DOSSIER_IMAGES_ACTUALITES . '/' . $nom;
    return is_file($fichier) ? $prefixe . DOSSIER_IMAGES_ACTUALITES . '/' . $nom : null;
}

/** « 20 novembre 2026 » */
function dateActualite(?string $date): string
{
    if (!$date) {
        return '';
    }
    $mois = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet',
             'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    $t = strtotime($date);
    return date('j', $t) . ' ' . $mois[(int) date('n', $t)] . ' ' . date('Y', $t);
}

/** Texte saisi par l'agent → paragraphes HTML échappés (une ligne vide = nouveau paragraphe). */
function paragraphesActualite(string $texte, string $classe = ''): string
{
    $html = '';
    foreach (preg_split('/\n\s*\n/', str_replace("\r\n", "\n", trim($texte))) as $bloc) {
        if (trim($bloc) !== '') {
            $html .= '<p' . ($classe !== '' ? ' class="' . $classe . '"' : '') . '>'
                   . nl2br(htmlspecialchars(trim($bloc), ENT_QUOTES, 'UTF-8')) . '</p>';
        }
    }
    return $html;
}

/**
 * Actualités visibles, « À la une » d'abord quand $uneDAbord, puis de la plus récente à la plus ancienne.
 */
function actualitesPubliques(PDO $pdo, int $limite, int $decalage = 0, bool $uneDAbord = false): array
{
    $stmt = $pdo->prepare("SELECT id, titre, resume, image, image_alt, a_la_une, date_publication
                           FROM news
                           WHERE " . CONDITION_ACTUALITE_PUBLIQUE . "
                           ORDER BY " . ($uneDAbord ? 'a_la_une DESC, ' : '') . "date_publication DESC, id DESC
                           LIMIT ? OFFSET ?");
    $stmt->bindValue(1, $limite, PDO::PARAM_INT);
    $stmt->bindValue(2, $decalage, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

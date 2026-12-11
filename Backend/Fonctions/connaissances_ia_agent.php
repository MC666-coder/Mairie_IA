<?php
/* =========================================================
   « Ce que sait l'IA » : les fiches de l'assistant des citoyens
   ---------------------------------------------------------
   Les agents écrivent ici les informations locales que l'IA doit
   connaître (tarifs, horaires d'un service, règles de la commune...).
   Table ia_conn_ville, lue par connaissances_commune.php.
   Droit : gerer_connaissances_ia (administrateur, direction,
   communication, accueil).
   Ces fiches sont envoyées à l'IA : jamais de donnée personnelle.
   ========================================================= */

/** Catégories de la table (enum) => libellé affiché. */
const CATEGORIES_FICHE_IA = [
    'mairie'        => 'Mairie et démarches',
    'ville'         => 'Vie de la commune',
    'securite'      => 'Sécurité et urgences',
    'finance'       => 'Tarifs et finances',
    'commerce'      => 'Commerces et marchés',
    'agglomeration' => 'Métropole et intercommunalité',
];

const LIMITES_FICHE_IA = ['titre' => 150, 'contenu' => 2000];

/** Au-delà, le texte envoyé à l'IA serait coupé (CONNAISSANCES_MAX_CARACTERES). */
const FICHES_IA_MAX = 150;

/**
 * Lit et contrôle le formulaire.
 * @return array{0: array, 1: array, 2: string} [données propres, saisie à réafficher, erreur ('' si OK)]
 */
function lireFormulaireFicheIA(array $post): array
{
    $saisie = [
        'categorie' => (string) ($post['categorie'] ?? ''),
        'titre'     => trim(preg_replace('/\s+/u', ' ', (string) ($post['titre'] ?? ''))),
        'contenu'   => trim(str_replace("\r\n", "\n", (string) ($post['contenu'] ?? ''))),
    ];
    $erreur = '';
    if (!isset(CATEGORIES_FICHE_IA[$saisie['categorie']])) {
        $erreur = 'Choisissez une catégorie.';
    } elseif (mb_strlen($saisie['titre']) < 3 || mb_strlen($saisie['titre']) > LIMITES_FICHE_IA['titre']) {
        $erreur = 'Le titre doit faire entre 3 et ' . LIMITES_FICHE_IA['titre'] . ' caractères.';
    } elseif (mb_strlen($saisie['contenu']) < 10 || mb_strlen($saisie['contenu']) > LIMITES_FICHE_IA['contenu']) {
        $erreur = 'Le contenu doit faire entre 10 et ' . LIMITES_FICHE_IA['contenu'] . ' caractères.';
    } elseif (preg_match('/[\x00-\x08\x0B-\x1F\x7F]/u', $saisie['titre'] . $saisie['contenu'])) {
        $erreur = 'Le texte contient des caractères invisibles non autorisés.';
    } elseif (preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $saisie['contenu'])
              && !preg_match('/@(mairie|ville)[a-z0-9.-]*\./i', $saisie['contenu'])) {
        // Garde-fou RGPD : une adresse e-mail qui n'est pas celle d'un service de la mairie
        $erreur = 'Le contenu contient une adresse e-mail personnelle : les fiches de l’IA ne doivent contenir aucune donnée personnelle.';
    }
    return [$saisie, $saisie, $erreur];
}

function ficheIAParId(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare("SELECT id, categorie, titre, contenu, updated_at FROM ia_conn_ville WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Crée ou modifie une fiche ; renvoie son id. La date de mise à jour est celle que voit l'IA. */
function enregistrerFicheIA(PDO $pdo, ?int $id, array $d): int
{
    if ($id) {
        $pdo->prepare("UPDATE ia_conn_ville SET categorie = ?, titre = ?, contenu = ?, updated_at = NOW() WHERE id = ?")
            ->execute([$d['categorie'], $d['titre'], $d['contenu'], $id]);
        return $id;
    }
    $pdo->prepare("INSERT INTO ia_conn_ville (categorie, titre, contenu, updated_at) VALUES (?, ?, ?, NOW())")
        ->execute([$d['categorie'], $d['titre'], $d['contenu']]);
    return (int) $pdo->lastInsertId();
}

<?php
/* =========================================================
   ÉVÉNEMENTS DE L'AGENDA — côté portail agent
   ---------------------------------------------------------
   Règles de gestion (création, modification, publication) des
   événements de la table `evenements`. Utilisé par :
       Agent-prenium/gestion_evenements.php   (liste)
       Agent-prenium/evenement_agent.php      (formulaire)
       Agent-prenium/traitement_evenement.php (enregistrement, POST)

   Qui peut faire quoi (permissions.php) :
     - proposer_evenement : crée un événement (brouillon ou « à valider »)
       et modifie ceux qu'il a créés ou dont il est responsable, tant
       qu'ils ne sont pas encore validés ni publiés ;
     - publier_evenements_service (responsable) : modifie, publie, dépublie
       ou refuse les événements de SON service ;
     - publier_tous_evenements / modifier_tous_evenements (administrateur,
       direction, communication) : tous les événements.

   La règle de visibilité PUBLIQUE (publié ET visible des citoyens) reste
   dans evenements_publics.php : publier = remplir ces deux conditions.
   ========================================================= */

require_once __DIR__ . '/publics_evenement.php'; // PUBLICS_EVENEMENT, texteAges()
require_once __DIR__ . '/../Middleware/permissions.php'; // peut(), serviceAgent()

/** Statuts : libellé et couleurs de la pastille. */
const STATUTS_EVENEMENT = [
    'brouillon'  => ['Brouillon',  'bg-encre-100 text-encre-600 ring-encre-500/20'],
    'en_attente' => ['À valider',  'bg-amber-50 text-amber-700 ring-amber-600/20'],
    'valide'     => ['Non publié', 'bg-sky-50 text-sky-700 ring-sky-600/20'],
    'publie'     => ['Publié',     'bg-marque-50 text-marque-700 ring-marque-600/20'],
    'refuse'     => ['Refusé',     'bg-red-50 text-red-700 ring-red-600/20'],
];

/** Statuts qu'un agent (non responsable) peut encore modifier. */
const STATUTS_MODIFIABLES_AGENT = ['brouillon', 'en_attente', 'refuse'];

/** Longueurs maximales des champs texte. */
const LIMITES_EVENEMENT = [
    'titre' => 255, 'lieu' => 255, 'adresse' => 255, 'description' => 5000,
    'version_courte' => 300, 'version_longue' => 20000,
];

/** Le profil permet-il de publier des événements (au moins ceux de son service) ? */
function peutPublierEvenements(): bool
{
    return peutUnDe(['publier_tous_evenements', 'publier_evenements_service']);
}

/** Peut publier un événement de ce service ? */
function peutPublierDansService(int $serviceId): bool
{
    return peut('publier_tous_evenements')
        || (peut('publier_evenements_service') && $serviceId > 0 && $serviceId === serviceAgent());
}

/** Peut publier, dépublier ou refuser CET événement ? */
function peutPublierEvenement(array $evenement): bool
{
    return peutPublierDansService((int) ($evenement['service_id'] ?? 0));
}

/** L'agent connecté peut-il modifier cet événement ? */
function peutModifierEvenement(array $evenement, int $agentId): bool
{
    if (peut('modifier_tous_evenements') || peutPublierEvenement($evenement)) {
        return true;
    }
    if (!peut('proposer_evenement')) {
        return false;
    }
    $sonEvenement = (int) $evenement['agent_createur_id'] === $agentId
        || (int) ($evenement['agent_responsable_id'] ?? 0) === $agentId;
    return $sonEvenement && in_array($evenement['statut'], STATUTS_MODIFIABLES_AGENT, true);
}

/** Visible dans l'agenda public ? (même règle que evenements_publics.php) */
function estPublicEvenement(array $evenement): bool
{
    return $evenement['statut'] === 'publie' && (int) $evenement['visible_citoyens'] === 1;
}

/** Pastille de statut (« Publié », « À valider »…). */
function pastilleEvenement(array $evenement): string
{
    $statut = (string) $evenement['statut'];
    [$texte, $couleurs] = STATUTS_EVENEMENT[$statut] ?? [ucfirst($statut), STATUTS_EVENEMENT['brouillon'][1]];
    if ($statut === 'publie' && !estPublicEvenement($evenement)) {
        $texte = 'Publié · réservé aux agents';
    }
    return '<span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap ring-1 '
        . $couleurs . '">' . htmlspecialchars($texte, ENT_QUOTES, 'UTF-8') . '</span>';
}

/** Un événement (toutes colonnes) ou null. */
function evenementParId(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare("SELECT * FROM evenements WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** « 2026-12-05 10:00:00 » → « 2026-12-05T10:00 » (valeur d'un champ datetime-local). */
function dateVersChamp(?string $date): string
{
    return $date ? date('Y-m-d\TH:i', strtotime($date)) : '';
}

/** « 2026-12-05T10:00 » → DateTimeImmutable, ou null si la date est invalide. */
function champVersDate(string $valeur): ?DateTimeImmutable
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $valeur);
    // createFromFormat accepte « 2026-02-31 » (débordement) : on le refuse
    return ($date && $date->format('Y-m-d\TH:i') === $valeur) ? $date : null;
}

/**
 * Lit et vérifie le formulaire. Retourne [données propres, saisie brute, erreur ou ''].
 * La saisie brute sert à re-remplir le formulaire en cas d'erreur.
 */
function lireFormulaireEvenement(PDO $pdo, array $post): array
{
    $saisie = [];
    foreach (['titre', 'lieu', 'adresse', 'description', 'version_courte', 'version_longue',
              'date_debut', 'date_fin', 'service_id', 'agent_responsable_id',
              'public_vise', 'age_min', 'age_max'] as $champ) {
        $valeur = $post[$champ] ?? '';
        $saisie[$champ] = is_string($valeur) ? trim(str_replace("\r\n", "\n", $valeur)) : '';
    }

    foreach (LIMITES_EVENEMENT as $champ => $max) {
        if (mb_strlen($saisie[$champ], 'UTF-8') > $max) {
            return [null, $saisie, "Le champ « " . libelleChampEvenement($champ) . " » dépasse $max caractères."];
        }
    }
    if ($saisie['titre'] === '') {
        return [null, $saisie, 'Le titre est obligatoire.'];
    }
    if ($saisie['description'] === '') {
        return [null, $saisie, 'La description est obligatoire.'];
    }

    $debut = champVersDate($saisie['date_debut']);
    $fin   = champVersDate($saisie['date_fin']);
    if (!$debut || !$fin) {
        return [null, $saisie, 'Indiquez une date et une heure de début et de fin valides.'];
    }
    if ($fin < $debut) {
        return [null, $saisie, 'La fin de l’événement doit être après son début.'];
    }

    // Service et responsable : identifiants qui existent vraiment en base
    $serviceId = ctype_digit($saisie['service_id']) ? (int) $saisie['service_id'] : 0;
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM services WHERE id = ?");
    $stmt->execute([$serviceId]);
    if (!$stmt->fetchColumn()) {
        return [null, $saisie, 'Choisissez le service organisateur.'];
    }

    $responsableId = null;
    if ($saisie['agent_responsable_id'] !== '') {
        $responsableId = ctype_digit($saisie['agent_responsable_id']) ? (int) $saisie['agent_responsable_id'] : 0;
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM agents WHERE id = ?");
        $stmt->execute([$responsableId]);
        if (!$stmt->fetchColumn()) {
            return [null, $saisie, 'L’agent responsable choisi n’existe pas.'];
        }
    }

    // Public visé (liste blanche) et tranche d'âge facultative
    if ($saisie['public_vise'] !== '' && !isset(PUBLICS_EVENEMENT[$saisie['public_vise']])) {
        return [null, $saisie, 'Choisissez un public dans la liste.'];
    }
    $ages = [];
    foreach (['age_min' => 'minimum', 'age_max' => 'maximum'] as $champ => $libelle) {
        if ($saisie[$champ] === '') {
            $ages[$champ] = null;
        } elseif (ctype_digit($saisie[$champ]) && (int) $saisie[$champ] <= AGE_MAX_EVENEMENT) {
            $ages[$champ] = (int) $saisie[$champ];
        } else {
            return [null, $saisie, "L’âge $libelle doit être un nombre entre 0 et " . AGE_MAX_EVENEMENT . '.'];
        }
    }
    if ($ages['age_min'] !== null && $ages['age_max'] !== null && $ages['age_min'] > $ages['age_max']) {
        return [null, $saisie, 'L’âge minimum doit être inférieur ou égal à l’âge maximum.'];
    }

    $vide = fn (string $texte) => $texte === '' ? null : $texte;
    return [[
        'titre'                => $saisie['titre'],
        'description'          => $saisie['description'],
        'version_courte'       => $vide($saisie['version_courte']),
        'version_longue'       => $vide($saisie['version_longue']),
        'date_debut'           => $debut->format('Y-m-d H:i:s'),
        'date_fin'             => $fin->format('Y-m-d H:i:s'),
        'lieu'                 => $vide($saisie['lieu']),
        'adresse'              => $vide($saisie['adresse']),
        'public_vise'          => $vide($saisie['public_vise']),
        'age_min'              => $ages['age_min'],
        'age_max'              => $ages['age_max'],
        'service_id'           => $serviceId,
        'agent_responsable_id' => $responsableId,
    ], $saisie, ''];
}

function libelleChampEvenement(string $champ): string
{
    return [
        'titre' => 'Titre', 'lieu' => 'Nom du lieu', 'adresse' => 'Adresse', 'description' => 'Description',
        'version_courte' => 'Résumé', 'version_longue' => 'Texte détaillé',
    ][$champ] ?? $champ;
}

/** Crée un événement ; retourne son identifiant. */
function creerEvenement(PDO $pdo, array $donnees, int $agentId, string $statut): int
{
    $stmt = $pdo->prepare("
        INSERT INTO evenements
            (titre, description, version_courte, version_longue, date_debut, date_fin, lieu, adresse,
             public_vise, age_min, age_max,
             service_id, agent_createur_id, agent_responsable_id, statut, visible_citoyens)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)
    ");
    $stmt->execute([
        $donnees['titre'], $donnees['description'], $donnees['version_courte'], $donnees['version_longue'],
        $donnees['date_debut'], $donnees['date_fin'], $donnees['lieu'], $donnees['adresse'],
        $donnees['public_vise'], $donnees['age_min'], $donnees['age_max'],
        $donnees['service_id'], $agentId, $donnees['agent_responsable_id'], $statut,
    ]);
    return (int) $pdo->lastInsertId();
}

/** Modifie le contenu d'un événement (sans toucher à sa publication). */
function modifierEvenement(PDO $pdo, int $id, array $donnees): void
{
    $stmt = $pdo->prepare("
        UPDATE evenements
        SET titre = ?, description = ?, version_courte = ?, version_longue = ?,
            date_debut = ?, date_fin = ?, lieu = ?, adresse = ?, public_vise = ?, age_min = ?, age_max = ?,
            service_id = ?, agent_responsable_id = ?
        WHERE id = ?
    ");
    $stmt->execute([
        $donnees['titre'], $donnees['description'], $donnees['version_courte'], $donnees['version_longue'],
        $donnees['date_debut'], $donnees['date_fin'], $donnees['lieu'], $donnees['adresse'],
        $donnees['public_vise'], $donnees['age_min'], $donnees['age_max'],
        $donnees['service_id'], $donnees['agent_responsable_id'], $id,
    ]);
}

/** Change le statut d'un événement brouillon / à valider (agent). */
function changerStatutEvenement(PDO $pdo, int $id, string $statut): void
{
    $stmt = $pdo->prepare("UPDATE evenements SET statut = ?, visible_citoyens = 0 WHERE id = ?");
    $stmt->execute([$statut, $id]);
}

/**
 * Publication (droit vérifié par peutPublierEvenement) :
 *   publier    → statut « publie » + visible des citoyens (apparaît dans l'agenda)
 *   depublier  → statut « valide » + invisible (retiré de l'agenda, peut être republié)
 *   refuser    → statut « refuse » + invisible
 */
function publicationEvenement(PDO $pdo, int $id, string $action, int $managerId): void
{
    $valeurs = [
        'publier'   => ['publie', 1],
        'depublier' => ['valide', 0],
        'refuser'   => ['refuse', 0],
    ];
    if (!isset($valeurs[$action])) {
        throw new InvalidArgumentException('Action de publication inconnue.');
    }
    [$statut, $visible] = $valeurs[$action];
    $stmt = $pdo->prepare("
        UPDATE evenements
        SET statut = ?, visible_citoyens = ?, valide_par = ?, date_validation = NOW()
        WHERE id = ?
    ");
    $stmt->execute([$statut, $visible, $managerId, $id]);
}

<?php
/* =========================================================
   PROFILS, FONCTIONS ET PERMISSIONS DES AGENTS
   ---------------------------------------------------------
   UNE seule source de vérité : « qui a le droit de faire quoi ».
   Pensé pour une PETITE commune : l'administrateur peut tout faire.
   Pour une grande mairie, il suffit de modifier les tableaux
   ci-dessous (ex. retirer 'voir_toutes_demandes' à l'administrateur).

   Deux notions distinctes :
     - la FONCTION (colonne agents.role) : le vrai poste de l'agent
       dans la mairie (« Secrétaire de mairie », « Agent d'accueil »…).
       Elle est affichée et propose un profil par défaut.
     - le PROFIL (colonne agents.niveau_acces) : ce que l'agent a le
       droit de faire dans le portail. C'est LUI qui donne les droits.

   Usage :
       require_once __DIR__ . '/../Backend/Middleware/permissions.php';
       if (peut('attribuer_demande')) { … }
       exiger_permission('gerer_agents');   // sinon 403
   Les droits sont TOUJOURS vérifiés côté serveur : cacher un bouton
   ne suffit pas.
   ========================================================= */

require_once __DIR__ . '/auth.php';

/** Profils d'accès : clé => [libellé, description, icône (icones.php)]. */
const PROFILS_AGENT = [
    'administrateur' => ['Administrateur',         'Tous les droits : comptes des agents, toutes les demandes, agenda.',            'bouclier'],
    'direction'      => ['Direction',              'Voit et traite toutes les demandes, les répartit et publie l’agenda.',          'mairie'],
    'responsable'    => ['Responsable de service', 'Pilote son service : voit ses demandes, les attribue à ses agents, publie ses événements.', 'groupe'],
    'agent'          => ['Agent',                  'Traite les demandes de son service qui lui sont attribuées.',                   'utilisateur'],
    'accueil'        => ['Accueil',                'Reçoit les nouvelles demandes et les oriente vers le bon service.',              'boite-reception'],
    'communication'  => ['Communication',          'Gère l’agenda de la commune. N’a pas accès aux demandes des citoyens.',          'megaphone'],
    'elu'            => ['Élu (lecture seule)',    'Suit l’activité de la mairie (chiffres par service), sans rien modifier ni voir les données des citoyens.', 'tableau'],
];

/**
 * Fonctions réelles d'une petite commune : libellé => profil proposé par défaut.
 * (Le profil reste modifiable à la création et dans la gestion des agents.)
 */
const FONCTIONS_AGENT = [
    // Administration générale
    'Secrétaire de mairie'                  => 'administrateur',
    'Référent informatique'                 => 'administrateur',
    'Délégué à la protection des données (DPO)' => 'administrateur',
    'Directeur général des services'        => 'direction',
    // Élus (le maire peut aussi recevoir le profil Direction)
    'Maire'                                 => 'elu',
    'Adjoint au maire'                      => 'elu',
    'Conseiller municipal'                  => 'elu',
    // Responsables
    'Responsable de service'                => 'responsable',
    'Directeur des services techniques'     => 'responsable',
    'Responsable des services techniques'   => 'responsable',
    'Directeur du CCAS'                     => 'responsable',
    // Accueil du public
    'Agent d’accueil'                       => 'accueil',
    'Agent de l’agence postale communale'   => 'accueil',
    'Conseiller numérique'                  => 'accueil',
    // Agents des services
    'Agent administratif polyvalent'        => 'agent',
    'Agent d’état civil'                    => 'agent',
    'Agent d’urbanisme'                     => 'agent',
    'Agent comptable'                       => 'agent',
    'Gestionnaire RH et paie'               => 'agent',
    'Agent du CCAS'                         => 'agent',
    'Travailleur social'                    => 'agent',
    'Agent technique'                       => 'agent',
    'Agent de voirie'                       => 'agent',
    'Agent des espaces verts'               => 'agent',
    'Gardien de cimetière'                  => 'agent',
    'Policier municipal'                    => 'agent',
    'Agent de surveillance de la voie publique (ASVP)' => 'agent',
    'Garde champêtre'                       => 'agent',
    // Vie locale et communication
    'Chargé de communication'               => 'communication',
    'Animateur vie locale'                  => 'communication',
    'Responsable vie associative et sportive' => 'communication',
    'Bibliothécaire'                        => 'communication',
];

/**
 * Permissions de chaque profil.
 * Les permissions « _service » limitent l'action au service de l'agent
 * (vérifié par les fonctions de Backend/Fonctions/acces_demandes.php).
 */
const PERMISSIONS_PROFILS = [
    'administrateur' => [
        'gerer_agents', 'rgpd',
        'voir_toutes_demandes', 'traiter_toutes_demandes', 'attribuer_toutes_demandes', 'reorienter_demande',
        'cloturer_toutes_demandes',
        'proposer_evenement', 'publier_tous_evenements', 'modifier_tous_evenements',
        'publier_actualites', 'envoyer_newsletter', 'gerer_jeu', 'gerer_connaissances_ia',
        'gerer_travaux', 'gerer_delais',
        'statistiques_globales',
    ],
    'direction' => [
        'voir_toutes_demandes', 'traiter_toutes_demandes', 'attribuer_toutes_demandes', 'reorienter_demande',
        'cloturer_toutes_demandes',
        'proposer_evenement', 'publier_tous_evenements', 'modifier_tous_evenements',
        'publier_actualites', 'envoyer_newsletter', 'gerer_jeu', 'gerer_connaissances_ia',
        'gerer_travaux', 'gerer_delais',
        'statistiques_globales',
    ],
    'responsable' => [
        'voir_demandes_service', 'traiter_demandes_service', 'attribuer_demandes_service', 'reorienter_demande',
        'cloturer_demandes_service',
        'proposer_evenement', 'publier_evenements_service',
        'gerer_travaux_voirie',
    ],
    'agent' => [
        'voir_demandes_service', 'traiter_ses_demandes', 'prendre_en_charge',
        'proposer_evenement',
        'gerer_travaux_voirie',
    ],
    'accueil' => [
        'voir_demandes_a_orienter', 'reorienter_demande',
        'gerer_connaissances_ia',
    ],
    'communication' => [
        'proposer_evenement', 'publier_tous_evenements', 'modifier_tous_evenements',
        'publier_actualites', 'envoyer_newsletter', 'gerer_jeu', 'gerer_connaissances_ia',
    ],
    // Lecture seule : des chiffres, jamais le détail des demandes (données personnelles)
    'elu' => [
        'statistiques_globales',
    ],
];

/**
 * Tableau « qui a le droit de faire quoi » affiché dans la page Agents et droits :
 * ligne => [permission pour TOUT, permission limitée (son service / ses demandes), texte de la limite].
 */
const TABLEAU_DROITS = [
    'Créer, modifier, désactiver un agent'  => ['gerer_agents', null, ''],
    'Voir les demandes'                     => ['voir_toutes_demandes', 'voir_demandes_service', 'son service'],
    'Voir les nouvelles demandes à orienter' => ['voir_toutes_demandes', 'voir_demandes_a_orienter', 'à orienter'],
    'Réorienter vers un autre service'      => ['reorienter_demande', null, ''],
    'Attribuer une demande à un agent'      => ['attribuer_toutes_demandes', 'attribuer_demandes_service', 'son service'],
    'Prendre en charge une demande libre'   => ['attribuer_toutes_demandes', 'prendre_en_charge', 'son service'],
    'Traiter (statut, documents, notes)'    => ['traiter_toutes_demandes', 'traiter_demandes_service', 'son service'],
    'Clôturer ou rouvrir une demande'       => ['cloturer_toutes_demandes', 'cloturer_demandes_service', 'son service'],
    'Délais de traitement des services'     => ['gerer_delais', null, ''],
    'Proposer un événement'                 => ['proposer_evenement', null, ''],
    'Publier un événement'                  => ['publier_tous_evenements', 'publier_evenements_service', 'son service'],
    'Écrire et publier les actualités'      => ['publier_actualites', null, ''],
    'Écrire et envoyer la newsletter'       => ['envoyer_newsletter', null, ''],
    'Questions du jeu du patrimoine'        => ['gerer_jeu', null, ''],
    'Fiches de l’assistant IA des citoyens' => ['gerer_connaissances_ia', null, ''],
    'Statistiques de toute la mairie'       => ['statistiques_globales', null, ''],
    'Chantiers sur la carte des travaux'    => ['gerer_travaux', 'gerer_travaux_voirie', 'service Voirie'],
    'RGPD : données des citoyens, journaux' => ['rgpd', null, ''],
];

/** Case du tableau des droits pour un profil : 'tout', le texte de la limite, ou '' (aucun droit). */
function droitProfil(string $profil, string $ligne): string
{
    [$tout, $limite, $texte] = TABLEAU_DROITS[$ligne];
    $permissions = PERMISSIONS_PROFILS[$profil] ?? [];
    if (in_array($tout, $permissions, true)) {
        // La réorientation de l'accueil et du responsable est limitée (vérifié dans acces_demandes.php)
        if ($tout === 'reorienter_demande' && !in_array('voir_toutes_demandes', $permissions, true)) {
            return in_array('voir_demandes_a_orienter', $permissions, true) ? 'à orienter' : 'son service';
        }
        return 'tout';
    }
    if ($limite !== null && in_array($limite, $permissions, true)) {
        return $texte;
    }
    // L'agent traite seulement les demandes qui lui sont attribuées
    if ($tout === 'traiter_toutes_demandes' && in_array('traiter_ses_demandes', $permissions, true)) {
        return 'ses demandes';
    }
    return '';
}

/** Profil de l'agent connecté ('' si aucun). */
function profilAgent(): string
{
    $profil = (string) ($_SESSION['niveau_acces'] ?? '');
    return isset(PROFILS_AGENT[$profil]) ? $profil : '';
}

/** Libellé d'un profil (« Responsable de service »). */
function libelleProfil(?string $profil): string
{
    return PROFILS_AGENT[(string) $profil][0] ?? 'Agent';
}

/** L'agent connecté a-t-il cette permission ? */
function peut(string $permission): bool
{
    return in_array($permission, PERMISSIONS_PROFILS[profilAgent()] ?? [], true);
}

/** L'agent connecté a-t-il AU MOINS une de ces permissions ? */
function peutUnDe(array $permissions): bool
{
    foreach ($permissions as $permission) {
        if (peut($permission)) {
            return true;
        }
    }
    return false;
}

/** Exige une des permissions (agent connecté obligatoire) ; sinon 403. */
function exiger_permission(string ...$permissions): void
{
    exiger_agent();
    if (!peutUnDe($permissions)) {
        refuser_acces(403, 'Accès refusé : votre profil ne permet pas cette action.');
    }
}

/** Service chargé des chantiers : ses responsables et agents gèrent la carte des travaux. */
const SERVICE_TRAVAUX = 'Voirie et travaux';

/**
 * Peut créer, modifier ou supprimer les chantiers de la carte des travaux ?
 * Administrateur et direction : toujours. Responsable et agent : seulement
 * s'ils sont dans le service « Voirie et travaux ».
 */
function peutGererTravaux(): bool
{
    if (peut('gerer_travaux')) {
        return true;
    }
    if (!peut('gerer_travaux_voirie') || serviceAgent() === 0) {
        return false;
    }
    static $dansVoirie = null;
    if ($dansVoirie === null) {
        global $pdo;
        require_once __DIR__ . '/../Config/db.php';
        $stmt = $pdo->prepare("SELECT nom_service FROM services WHERE id = ?");
        $stmt->execute([serviceAgent()]);
        $dansVoirie = $stmt->fetchColumn() === SERVICE_TRAVAUX;
    }
    return $dansVoirie;
}

/** Service de l'agent connecté (0 si aucun). */
function serviceAgent(): int
{
    return (int) ($_SESSION['service_id'] ?? 0);
}

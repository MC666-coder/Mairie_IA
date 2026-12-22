<?php
/* =========================================================
   ACCÈS AUX DEMANDES DES CITOYENS (portail agent)
   ---------------------------------------------------------
   Applique les permissions de Backend/Middleware/permissions.php à
   UNE demande ou à une LISTE de demandes :
     - administrateur, direction : toutes les demandes ;
     - responsable, agent        : les demandes de leur service
                                   (et celles qui leur sont attribuées) ;
     - accueil                   : les demandes pas encore prises en charge
                                   (statut « nouvelle » ou « analysée IA »),
                                   pour les orienter ;
     - communication             : aucune demande.
   Utilisé par les pages Agent-prenium et TOUS les endpoints Backend/ajax.
   ========================================================= */

require_once __DIR__ . '/../Middleware/permissions.php';

/** Statuts d'une demande que personne n'a encore prise en charge (file de l'accueil). */
const STATUTS_A_ORIENTER = ['nouvelle', 'analyse_ia'];

/**
 * Condition SQL des demandes visibles par l'agent connecté (alias de table « d »).
 * @return array{0: string, 1: array} [condition, paramètres]
 */
function conditionDemandesVisibles(): array
{
    $agentId = (int) ($_SESSION['agent_id'] ?? 0);

    if (peut('voir_toutes_demandes')) {
        return ['1 = 1', []];
    }
    $conditions = [];
    $params = [];
    if (peut('voir_demandes_service')) {
        $conditions[] = '(d.service_id = ? OR d.agent_id = ?)';
        array_push($params, serviceAgent(), $agentId);
    }
    if (peut('voir_demandes_a_orienter')) {
        $conditions[] = "d.statut IN ('" . implode("','", STATUTS_A_ORIENTER) . "')";
    }
    return $conditions ? ['(' . implode(' OR ', $conditions) . ')', $params] : ['1 = 0', []];
}

/** Lit les champs d'une demande utiles aux droits (null si elle n'existe pas). */
function demandePourDroits(PDO $pdo, int $demandeId): ?array
{
    $stmt = $pdo->prepare("SELECT id, service_id, agent_id, statut, demande_principale_id FROM demandes WHERE id = ?");
    $stmt->execute([$demandeId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** La demande est-elle dans le service de l'agent connecté ? */
function demandeDeMonService(array $demande): bool
{
    return serviceAgent() > 0 && (int) ($demande['service_id'] ?? 0) === serviceAgent();
}

/** La demande est-elle attribuée à l'agent connecté ? */
function demandeAMoi(array $demande): bool
{
    return (int) ($demande['agent_id'] ?? 0) === (int) ($_SESSION['agent_id'] ?? -1);
}

function peutVoirDemande(array $demande): bool
{
    return peut('voir_toutes_demandes')
        || (peut('voir_demandes_service') && (demandeDeMonService($demande) || demandeAMoi($demande)))
        || (peut('voir_demandes_a_orienter') && in_array($demande['statut'], STATUTS_A_ORIENTER, true));
}

/** Traiter = changer le statut, ajouter des documents, écrire des notes. */
function peutTraiterDemande(array $demande): bool
{
    return peut('traiter_toutes_demandes')
        || (peut('traiter_demandes_service') && demandeDeMonService($demande))
        || (peut('traiter_ses_demandes') && demandeAMoi($demande));
}

/**
 * Clôturer (ou rouvrir une demande clôturée) : validation finale réservée
 * à la direction et au responsable du service. L'agent s'arrête à « Résolue ».
 */
function peutCloturerDemande(array $demande): bool
{
    return peut('cloturer_toutes_demandes')
        || (peut('cloturer_demandes_service') && demandeDeMonService($demande));
}

/** Attribuer la demande à n'importe quel agent (ou à un agent du service pour un responsable). */
function peutAttribuerDemande(array $demande): bool
{
    return peut('attribuer_toutes_demandes')
        || (peut('attribuer_demandes_service') && demandeDeMonService($demande));
}

/** Un agent peut se l'attribuer : demande de son service que personne n'a encore prise. */
function peutPrendreEnCharge(array $demande): bool
{
    return peut('prendre_en_charge') && demandeDeMonService($demande) && empty($demande['agent_id']);
}

/** Réorienter la demande vers un autre service. */
function peutReorienterDemande(array $demande): bool
{
    if (!peut('reorienter_demande')) {
        return false;
    }
    if (peut('voir_toutes_demandes')) {
        return true;
    }
    if (peut('voir_demandes_a_orienter')) {
        return in_array($demande['statut'], STATUTS_A_ORIENTER, true);
    }
    return demandeDeMonService($demande); // responsable : une demande arrivée chez lui par erreur
}

/**
 * Pour les endpoints : charge la demande et vérifie un droit, sinon arrête
 * (404 si elle n'existe pas ou n'est pas visible : on ne révèle pas son existence).
 *
 * @param callable(array): bool $droit ex. 'peutTraiterDemande'
 */
function exigerDroitDemande(PDO $pdo, int $demandeId, callable $droit): array
{
    $demande = $demandeId > 0 ? demandePourDroits($pdo, $demandeId) : null;
    if (!$demande || !peutVoirDemande($demande)) {
        refuser_acces(404, 'Demande introuvable.');
    }
    if (!$droit($demande)) {
        refuser_acces(403, 'Accès refusé : votre profil ne permet pas cette action sur cette demande.');
    }
    return $demande;
}

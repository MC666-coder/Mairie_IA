<?php
/* =========================================================
   Contexte de l'IA agent pour l'agent CONNECTÉ
   ---------------------------------------------------------
   Utilisé par chat_agent.php (fenêtre de l'assistant) et
   analyser_demande.php (bouton « Analyser cette demande »).
   Tout est lu côté serveur à partir de la session : profil, droits
   réels (permissions.php), pages du menu, service, informations de
   la commune. Rien ne vient du navigateur, qui pourrait l'usurper.
   ========================================================= */

require_once __DIR__ . '/../Config/connaissances_commune.php';
require_once __DIR__ . '/../Fonctions/gabarit_agent.php';   // MENU_AGENT, permissions
require_once __DIR__ . '/liens_agent_ia.php';                // pagesAgentAccessibles()

/** Appels à l'IA par agent et par heure (fenêtre de l'assistant + bouton « Analyser »), pour maîtriser le coût. */
const MESSAGES_AGENT_PAR_HEURE = 100;

/** @return array{agent: array, droits: string, pages: string, connaissances: string, services: array<string,string>} */
function contexteAgentConnecte(PDO $pdo): array
{
    $serviceAgent = null;
    $services = [];
    try {
        $stmt = $pdo->query("SELECT id, nom_service, description_service FROM services WHERE actif = 1 ORDER BY nom_service");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $s) {
            $services[$s['nom_service']] = $s['description_service'];
            if ((int) $s['id'] === (int) ($_SESSION['service_id'] ?? 0)) {
                $serviceAgent = $s['nom_service'];
            }
        }
    } catch (PDOException $e) {
        error_log('contexte agent : lecture des services impossible');
    }

    // Profil et droits RÉELS : l'IA ne propose que ce que l'agent peut faire
    $profil = profilAgent();
    $droits = '';
    foreach (array_keys(TABLEAU_DROITS) as $ligne) {
        $case = droitProfil($profil, $ligne);
        $droits .= "- {$ligne} : " . ($case === '' ? 'non' : $case) . "\n";
    }
    // Pages du portail que l'agent voit dans son menu (les mêmes que les boutons sous les réponses)
    $pages = '';
    foreach (pagesAgentAccessibles() as $libelle) {
        $pages .= "- « {$libelle} »\n";
    }

    return [
        'agent' => [
            'role'    => $_SESSION['agent_role'] ?? 'agent',
            'profil'  => libelleProfil($profil),
            'service' => $serviceAgent ?? 'non renseigné',
        ],
        'droits'        => $droits,
        'pages'         => $pages,
        'connaissances' => connaissancesCommune($pdo),
        'services'      => $services,   // liste officielle, pour le routage
    ];
}

/**
 * Limite d'usage de l'IA par agent, comptée EN BASE (table
 * assistant_messages_ip, migration 028 ; clé = empreinte de l'identifiant).
 * Renvoie false si la limite de l'heure est atteinte ; sinon compte l'appel.
 */
function compterAppelIAAgent(PDO $pdo, int $agentId, int $maxParHeure): bool
{
    $cle = hash('sha256', 'agent-' . $agentId);
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM assistant_messages_ip WHERE cle_ip = ? AND cree_le > NOW() - INTERVAL 1 HOUR");
        $stmt->execute([$cle]);
        if ((int) $stmt->fetchColumn() >= $maxParHeure) {
            return false;
        }
        $pdo->prepare("INSERT INTO assistant_messages_ip (cle_ip) VALUES (?)")->execute([$cle]);
    } catch (PDOException $e) {
        error_log('IA agent : limite en base indisponible (migration 028 ?)');
    }
    return true;
}

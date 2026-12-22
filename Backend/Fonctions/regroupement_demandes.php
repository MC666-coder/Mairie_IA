<?php
/* =========================================================
   Signalements regroupés (migration 030)
   ---------------------------------------------------------
   Plusieurs citoyens signalent le même problème : un agent qui peut
   TRAITER ces demandes les rattache à une demande principale
   (demandes.demande_principale_id). L'IA ne fait que proposer
   (Agent_API/proposer_regroupements.php).
   Règles communes aux endpoints :
   - même service, demandes non clôturées ;
   - une demande regroupée ne peut pas devenir principale d'un autre
     groupe (un seul niveau) ;
   - chaque citoyen reste dans SA demande : il ne voit jamais les autres.
   ========================================================= */

require_once __DIR__ . '/historique_demande.php';   // journaliserAction()

/** Nombre maximal de demandes dans un groupe (principale comprise). */
const REGROUPEMENT_MAX = 10;

/** Demandes rattachées à une principale (les plus anciennes d'abord). */
function demandesRegroupees(PDO $pdo, int $principaleId): array
{
    $stmt = $pdo->prepare("SELECT id, service_id, agent_id, statut, citoyen_id, created_at, demande_principale_id
                           FROM demandes WHERE demande_principale_id = ? ORDER BY created_at, id");
    $stmt->execute([$principaleId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Clé d'une paire de demandes, indépendante de l'ordre. */
function clePaire(int $a, int $b): string
{
    return min($a, $b) . '-' . max($a, $b);
}

/** Paires déjà refusées parmi ces demandes : ['3-8' => true, ...]. */
function pairesRefusees(PDO $pdo, array $ids): array
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (count($ids) < 2) {
        return [];
    }
    $marques = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT demande_a, demande_b FROM regroupements_refuses
                           WHERE demande_a IN ($marques) AND demande_b IN ($marques)");
    $stmt->execute([...$ids, ...$ids]);
    $paires = [];
    foreach ($stmt as $l) {
        $paires[clePaire((int) $l['demande_a'], (int) $l['demande_b'])] = true;
    }
    return $paires;
}

/** « Ce n'est pas le même problème » : toutes les paires du groupe sont mémorisées. */
function enregistrerRefus(PDO $pdo, array $ids, int $agentId): void
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    $stmt = $pdo->prepare("INSERT IGNORE INTO regroupements_refuses (demande_a, demande_b, agent_id, created_at)
                           VALUES (?, ?, ?, NOW())");
    foreach ($ids as $i => $a) {
        foreach (array_slice($ids, $i + 1) as $b) {
            $stmt->execute([min($a, $b), max($a, $b), $agentId]);
        }
    }
}

/** Liste « DEM-3, DEM-8 » pour l'historique et les messages. */
function listeNumeros(array $ids): string
{
    return implode(', ', array_map(fn ($id) => 'DEM-' . (int) $id, $ids));
}

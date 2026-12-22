<?php
/* =========================================================
   VÉRIFICATION AVANT CLÔTURE D'UNE DEMANDE
   ---------------------------------------------------------
   Contrôles faits PAR LE SERVEUR au moment de la clôture
   (Backend/ajax/update_statut.php), sans IA, donc toujours fiables :
     1. l'agent a posé le statut « Résolue » ;
     2. une réponse a été envoyée au citoyen ;
     3. le citoyen n'a pas réécrit après la dernière réponse ;
     4. il n'a pas déposé de document après la dernière réponse.
   Un point en rouge n'empêche pas de clôturer, mais oblige à écrire
   pourquoi : la raison est gardée en note interne et dans l'historique.
   Le contrôle par l'IA (verifier_cloture_ia.php) reste facultatif.
   ========================================================= */

require_once __DIR__ . '/gabarit_agent.php';   // STATUTS_AGENT (libellés)

const JUSTIFICATION_CLOTURE_MIN = 10;
const JUSTIFICATION_CLOTURE_MAX = 500;

/**
 * @return list<array{cle: string, ok: bool, texte: string}>
 */
function controlesCloture(PDO $pdo, array $demande): array
{
    $id = (int) $demande['id'];

    $derniere = $pdo->prepare("SELECT MAX(created_at) FROM messages_demandes WHERE demande_id = ? AND auteur_type = ?");
    $derniere->execute([$id, 'agent']);
    $derniereReponse = $derniere->fetchColumn() ?: null;
    $derniere->execute([$id, 'citoyen']);
    $dernierCitoyen = $derniere->fetchColumn() ?: null;

    $docs = $pdo->prepare("SELECT MAX(date_upload) FROM fichiers_demandes WHERE demande_id = ? AND agent_id IS NULL");
    $docs->execute([$id]);
    $dernierDoc = $docs->fetchColumn() ?: null;

    $date = fn (?string $d) => $d ? date('d/m', strtotime($d)) : '';

    $controles = [];
    $controles[] = ($demande['statut'] ?? '') === 'resolue'
        ? ['cle' => 'resolue', 'ok' => true, 'texte' => 'Statut « Résolue » posé par l’agent']
        : ['cle' => 'resolue', 'ok' => false, 'texte' => 'La demande n’est pas passée en « Résolue » (statut actuel : ' . (STATUTS_AGENT[$demande['statut']][0] ?? $demande['statut']) . ')'];
    $controles[] = $derniereReponse
        ? ['cle' => 'reponse', 'ok' => true, 'texte' => 'Une réponse a été envoyée au citoyen (dernière le ' . $date($derniereReponse) . ')']
        : ['cle' => 'reponse', 'ok' => false, 'texte' => 'Aucune réponse n’a été envoyée au citoyen'];
    if ($dernierCitoyen && (!$derniereReponse || $dernierCitoyen > $derniereReponse)) {
        $controles[] = ['cle' => 'message', 'ok' => false, 'texte' => 'Le citoyen a écrit après la dernière réponse (le ' . $date($dernierCitoyen) . ')'];
    } else {
        $controles[] = ['cle' => 'message', 'ok' => true, 'texte' => 'Aucun message du citoyen sans réponse'];
    }
    if ($dernierDoc && (!$derniereReponse || $dernierDoc > $derniereReponse)) {
        $controles[] = ['cle' => 'document', 'ok' => false, 'texte' => 'Le citoyen a déposé un document après la dernière réponse (le ' . $date($dernierDoc) . ')'];
    }
    return $controles;
}

/** Les points en rouge (ceux qui obligent à justifier la clôture). */
function problemesCloture(array $controles): array
{
    return array_values(array_filter($controles, fn ($c) => !$c['ok']));
}

/** Justification saisie : texte simple, une ligne, longueur bornée ('' si trop courte). */
function justificationCloture(mixed $v): string
{
    $v = is_string($v) ? trim(preg_replace('/\s+/u', ' ', $v) ?? '') : '';
    return mb_strlen($v) >= JUSTIFICATION_CLOTURE_MIN ? mb_substr($v, 0, JUSTIFICATION_CLOTURE_MAX) : '';
}

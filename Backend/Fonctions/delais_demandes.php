<?php
/* =========================================================
   DÉLAIS DE TRAITEMENT DES DEMANDES
   ---------------------------------------------------------
   Chaque service a un délai habituel en jours (services.delai_moyen),
   réglé par l'administrateur ou la direction (delais_services.php).
   L'échéance d'une demande = date de réception + délai de son service
   (jours calendaires, comme le citoyen les compte). C'est le SERVEUR
   qui la calcule : l'IA ne fait que reprendre ces chiffres.
   Utilisé par gestion_demande.php (bandeau), reponse_citoyen_ia.php
   (projet de réponse) et delais_services.php (réglage).
   ========================================================= */

const DELAI_SERVICE_MIN = 1;
const DELAI_SERVICE_MAX = 365;
/** Statuts pour lesquels on ne parle plus d'échéance (traitement terminé). */
const STATUTS_TERMINES = ['resolue', 'cloturee'];

/**
 * Échéance d'une demande.
 * @param array $demande champs created_at, statut, delai_moyen (du service ; null si inconnu)
 * @return array{delai: ?int, recue: DateTimeImmutable, echeance: ?DateTimeImmutable, retard: int, terminee: bool}
 *         retard = jours de dépassement (0 si dans les temps, terminée ou délai inconnu)
 */
function echeanceDemande(array $demande, ?DateTimeImmutable $aujourdhui = null): array
{
    $recue = new DateTimeImmutable((string) $demande['created_at']);
    $delai = (int) ($demande['delai_moyen'] ?? 0);
    $delai = $delai >= DELAI_SERVICE_MIN && $delai <= DELAI_SERVICE_MAX ? $delai : null;
    $terminee = in_array($demande['statut'] ?? '', STATUTS_TERMINES, true);

    $echeance = $delai === null ? null : $recue->setTime(0, 0)->modify("+{$delai} days");
    $retard = 0;
    if ($echeance !== null && !$terminee) {
        $jour = ($aujourdhui ?? new DateTimeImmutable('today'))->setTime(0, 0);
        if ($jour > $echeance) {
            $retard = (int) $echeance->diff($jour)->days;
        }
    }
    return ['delai' => $delai, 'recue' => $recue, 'echeance' => $echeance, 'retard' => $retard, 'terminee' => $terminee];
}

/** « 27/12 » (année ajoutée si ce n'est pas l'année en cours). */
function dateCourteDelai(DateTimeImmutable $date): string
{
    return $date->format($date->format('Y') === date('Y') ? 'd/m' : 'd/m/Y');
}

/** « 5 jours », « 1 jour ». */
function texteJours(int $n): string
{
    return $n . ($n > 1 ? ' jours' : ' jour');
}

/** Types de réponse au citoyen proposés par l'IA (boutons de la page ; consignes dans reponse_citoyen_ia.php). */
const LIBELLES_TONS_REPONSE = [
    'prise_en_charge' => 'Prise en charge',
    'precision'       => 'Demander une précision',
    'finale'          => 'Réponse finale',
];

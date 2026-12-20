<?php
/* =========================================================
   Liens sous les réponses de l'IA agent (bibliothèque)
   ---------------------------------------------------------
   L'IA n'écrit JAMAIS d'adresse : c'est le serveur qui fabrique
   les liens, à partir de ce qu'il sait déjà, et seulement vers ce
   que l'agent connecté a le droit d'ouvrir.
   1. Pages : une page du menu de l'agent dont l'IA a écrit le nom
      entre guillemets (« Agents et droits ») ou après « page »
      → bouton « Ouvrir « … » » (3 au plus).
   2. Demandes : un numéro cité par l'agent ou par l'IA (DEM-42,
      « demande 42 ») → carte lue EN BASE (numéro, service, statut
      réel), seulement si l'agent peut voir cette demande ; sinon
      rien n'est affiché (on ne révèle pas qu'elle existe). 2 au plus.
   Utilisé par chat_agent.php ; fermé au navigateur (.htaccess).
   ========================================================= */

require_once __DIR__ . '/../Fonctions/gabarit_agent.php';    // MENU_AGENT, STATUTS_AGENT
require_once __DIR__ . '/../Fonctions/acces_demandes.php';   // peutVoirDemande()

const LIENS_PAGES_IA_MAX = 3;
const CARTES_DEMANDES_IA_MAX = 2;

/**
 * Pages du menu que l'agent connecté voit (même règle que le menu du portail).
 * @return array<string, string> [fichier => libellé]
 */
function pagesAgentAccessibles(): array
{
    $pages = [];
    foreach (MENU_AGENT as $cle => [$fichier, $libelle, , $permissions]) {
        if ($permissions && !peutUnDe($permissions)) {
            continue;
        }
        if ($cle === 'travaux' && !peutGererTravaux()) {
            continue;
        }
        $pages[$fichier] = $libelle;
    }
    return $pages;
}

/** Apostrophes et espaces unifiés, pour retrouver « Ce que sait l’IA » écrit « Ce que sait l'IA ». */
function texteLiensComparable(string $texte): string
{
    return preg_replace('/\s+/u', ' ', str_replace(['’', 'ʼ', '‘'], "'", $texte));
}

/**
 * Boutons vers les pages que la réponse de l'IA nomme, dans l'ordre où elle les nomme.
 * @return list<array{titre: string, url: string}>
 */
function liensPagesReponseIA(string $reponse): array
{
    $texte = texteLiensComparable($reponse);
    $trouves = [];
    foreach (pagesAgentAccessibles() as $fichier => $libelle) {
        $nom = preg_quote(texteLiensComparable($libelle), '/');
        // Entre guillemets, ou juste après « page » / « rubrique » / « menu » (le nom seul dans
        // une phrase, comme « les actualités », ne compte pas)
        $motif = '/«\s*' . $nom . '\s*»|"' . $nom . '"|\b(?:page|rubrique|menu)\s+(?:«\s*)?' . $nom . '\b/iu';
        if (preg_match($motif, $texte, $m, PREG_OFFSET_CAPTURE)) {
            $trouves[$m[0][1]] = ['titre' => $libelle, 'url' => $fichier];
        }
    }
    ksort($trouves);
    return array_slice(array_values($trouves), 0, LIENS_PAGES_IA_MAX);
}

/**
 * Numéros de demande cités : « DEM-42 » (agent ou IA), « demande 42 », « demande n° 42 » (agent).
 * @return list<int>
 */
function numerosDemandesCites(string $messageAgent, string $reponse): array
{
    $numeros = [];
    $motifDem = '/\bDEM[-\s]?0*(\d{1,9})\b/iu';
    foreach ([$messageAgent, $reponse] as $texte) {
        preg_match_all($motifDem, $texte, $m);
        array_push($numeros, ...$m[1]);
    }
    preg_match_all('/\bdemandes?\s+(?:n\s?[°o]\.?\s*|numéro\s+|#)?0*(\d{1,9})\b/iu', $messageAgent, $m);
    array_push($numeros, ...$m[1]);

    $propres = [];
    foreach ($numeros as $n) {
        $n = (int) $n;
        if ($n > 0 && !in_array($n, $propres, true)) {
            $propres[] = $n;
        }
    }
    return $propres;
}

/**
 * Cartes des demandes citées que l'agent a le droit de voir (lues en base).
 * @return list<array{numero: string, url: string, service: string, statut: string, classes: string}>
 */
function cartesDemandesIA(PDO $pdo, string $messageAgent, string $reponse): array
{
    $cartes = [];
    $stmt = $pdo->prepare("SELECT d.id, d.service_id, d.agent_id, d.statut, s.nom_service
                           FROM demandes d LEFT JOIN services s ON s.id = d.service_id WHERE d.id = ?");
    foreach (numerosDemandesCites($messageAgent, $reponse) as $id) {
        $stmt->execute([$id]);
        $demande = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$demande || !peutVoirDemande($demande)) {
            continue; // inexistante ou hors de ses droits : rien, pas même un « refusé »
        }
        [$statut, $classes] = STATUTS_AGENT[$demande['statut']] ?? [(string) $demande['statut'], 'bg-encre-100 text-encre-600 ring-encre-500/20'];
        $cartes[] = [
            'numero'  => 'DEM-' . $id,
            'url'     => 'gestion_demande.php?id=' . $id,
            'service' => (string) ($demande['nom_service'] ?? 'Service non attribué'),
            'statut'  => $statut,
            'classes' => $classes,
        ];
        if (count($cartes) >= CARTES_DEMANDES_IA_MAX) {
            break;
        }
    }
    return $cartes;
}

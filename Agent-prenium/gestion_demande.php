<?php
/* session_init.php : initialisation de la session pour les agents */
require_once __DIR__ . '/../Backend/Config/session_init.php';
require_once __DIR__ . '/../Backend/Fonctions/gabarit_agent.php'; // barre latérale, pastilles, assistant IA, agent.css
require_once __DIR__ . '/../Backend/Middleware/auth.php';

/* ---------------------------------------------------------
   1) Sécurité session
--------------------------------------------------------- */
$agent_id = exiger_agent();

require_once __DIR__ . '/../Backend/Config/db.php';
require_once __DIR__ . '/../Backend/Fonctions/icones.php';
require_once __DIR__ . '/../Backend/Fonctions/acces_demandes.php'; // droits selon le profil
require_once __DIR__ . '/../Backend/Agent_API/analyse_demande_ia.php'; // bouton « Analyser cette demande »
require_once __DIR__ . '/../Backend/Fonctions/delais_demandes.php';     // échéance (délai du service)

$erreur = null;
$success = null;

/* ---------------------------------------------------------
   2) Récupération des infos agent
--------------------------------------------------------- */
try {
    $sql = $pdo->prepare("
        SELECT 
            a.nom AS nom_agent,
            a.prenom AS prenom_agent,
            a.role,
            a.niveau_acces,
            a.identifiant_agent,
            s.nom_service AS nom_service
        FROM agents a
        LEFT JOIN services s ON a.service_id = s.id
        WHERE a.id = ?
    ");
    $sql->execute([$agent_id]);
    $agent = $sql->fetch();

    if (!$agent) {
        session_destroy();
        header("Location: connexion_agent.php");
        exit;
    }
} catch (Exception $e) {
    $erreur = "Erreur interne lors du chargement de votre session.";
}

/* ---------------------------------------------------------
   3) Vérification de l'ID de la demande
--------------------------------------------------------- */
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    $erreur = "ID de demande invalide.";
} else {
    $demande_id = intval($_GET['id']);
}

/* ---------------------------------------------------------
   4) Fonction utilitaire : enregistrer une action
--------------------------------------------------------- */
function logAction($pdo, $demande_id, $agent_id, $action, $details = null) {
    $sql = $pdo->prepare("
        INSERT INTO historique_demandes (demande_id, agent_id, action, details)
        VALUES (?, ?, ?, ?)
    ");
    $sql->execute([$demande_id, $agent_id, $action, $details]);
}

/* ---------------------------------------------------------
   5) Récupération de la demande
--------------------------------------------------------- */
if (!$erreur) {
    try {
        $sql = $pdo->prepare("
            SELECT 
                d.*,
                td.libelle AS type_libelle,
                sj.libelle AS sujet_libelle,
                s.nom_service,
                s.delai_moyen,
                c.prenom_citoyen,
                c.nom_citoyen,
                c.email_citoyen,
                c.telephone_citoyen,
                a.prenom AS agent_prenom,
                a.nom AS agent_nom,
                CONCAT(ana.prenom, ' ', ana.nom) AS analyse_ia_auteur
            FROM demandes d
            LEFT JOIN types_demandes td ON d.type_id = td.id
            LEFT JOIN sujets_demandes sj ON d.sujet_id = sj.id
            LEFT JOIN services s ON d.service_id = s.id
            LEFT JOIN citoyens c ON d.citoyen_id = c.id
            LEFT JOIN agents a ON d.agent_id = a.id
            LEFT JOIN agents ana ON d.analyse_ia_par = ana.id
            WHERE d.id = ?
        ");
        $sql->execute([$demande_id]);
        $demande = $sql->fetch(PDO::FETCH_ASSOC);

        // Inconnue OU hors du périmètre du profil : même réponse (on ne révèle pas son existence)
        if (!$demande || !peutVoirDemande($demande)) {
            $erreur = "La demande est introuvable.";
        }

    } catch (Exception $e) {
        $erreur = "Impossible de charger la demande.";
    }
}

/* ---------------------------------------------------------
   STOP SI ERREUR
--------------------------------------------------------- */
if ($erreur) {
    // Pas de page blanche : retour à la liste avec un message rouge
    error_log('gestion_demande : ' . $erreur);
    header('Location: gestion_demandes.php?erreur=demande-introuvable');
    exit;
}

/* ---------------------------------------------------------
   5bis) Nombre de pièces jointes citoyennes
--------------------------------------------------------- */
$pjQuery = $pdo->prepare("
    SELECT COUNT(*) 
    FROM fichiers_demandes 
    WHERE demande_id = ? AND agent_id IS NULL
");
$pjQuery->execute([$demande_id]);
$nb_pj_citoyen = $pjQuery->fetchColumn();




/* ---------------------------------------------------------
   6) Droits sur CETTE demande (acces_demandes.php) et agents
      à qui l'attribuer : comptes actifs qui traitent des demandes,
      du service de la demande (tous les services pour la direction)
--------------------------------------------------------- */
$peutTraiter    = peutTraiterDemande($demande);
$peutCloturer   = peutCloturerDemande($demande);
$peutAttribuer  = peutAttribuerDemande($demande);
$peutPrendre    = !$peutAttribuer && peutPrendreEnCharge($demande);
$peutReorienter = peutReorienterDemande($demande);
$peutAnalyser   = peutAnalyserDemande($demande);
$ficheIA        = !empty($demande['analyse_ia']) ? json_decode($demande['analyse_ia'], true) : null;

$listeAgents = [];
if ($peutAttribuer) {
    $sqlAgents = "SELECT a.id, a.prenom, a.nom, s.nom_service
                  FROM agents a LEFT JOIN services s ON s.id = a.service_id
                  WHERE a.statut = 'actif'
                    AND a.niveau_acces IN ('administrateur', 'direction', 'responsable', 'agent')";
    $paramsAgents = [];
    if (!peut('attribuer_toutes_demandes')) {
        $sqlAgents .= " AND a.service_id = ?";
        $paramsAgents[] = (int) $demande['service_id'];
    }
    $agentsService = $pdo->prepare($sqlAgents . " ORDER BY a.service_id = ? DESC, a.nom, a.prenom");
    $agentsService->execute(array_merge($paramsAgents, [(int) $demande['service_id']]));
    $listeAgents = $agentsService->fetchAll(PDO::FETCH_ASSOC);
}
$servicesReorientation = $peutReorienter
    ? $pdo->query("SELECT id, nom_service FROM services ORDER BY nom_service")->fetchAll(PDO::FETCH_ASSOC)
    : [];

/* ---------------------------------------------------------
   7-8) Notes internes et historique : TOUT est chargé ici.
   Le choix de ce qui est affiché (5 derniers par type, filtres,
   « Afficher tout ») est fait par historique_notes.js.
--------------------------------------------------------- */
require_once __DIR__ . '/../Backend/Fonctions/historique_demande.php';
if (!$erreur) {
    $notes      = notesDemande($pdo, $demande_id);
    $historique = historiqueDemande($pdo, $demande_id);
}


/* ---------------------------------------------------------
   9) Mise à jour du statut (avec AJAX)
--------------------------------------------------------- */


/* ---------------------------------------------------------
   10) Assignation d'un agent (avec AJAX)
--------------------------------------------------------- */


/* ---------------------------------------------------------
   11) Ajout d'une note interne (avec AJAX)
--------------------------------------------------------- */


/* ---------------------------------------------------------
   12) Upload de pièce jointe (agent) (avec AJAX)
--------------------------------------------------------- */


/* ---------------------------------------------------------
   13) Suppression d'une pièce jointe (avec AJAX)
--------------------------------------------------------- */


 
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Jeton CSRF lu par demande.js et envoyé avec chaque action (en-tête X-CSRF-Token) -->
    <meta name="csrf-token" content="<?= htmlspecialchars(jeton_csrf(), ENT_QUOTES, 'UTF-8') ?>">
    <title>DEM-<?= (int) $demande['id'] ?> - Espace agent</title>
    <?= feuillesAgent() ?>

    <meta http-equiv="Content-Security-Policy"
          content="default-src 'self';
                   img-src 'self' data:;
                   style-src 'self' 'unsafe-inline';
                   script-src 'self';
                   object-src 'none';
                   base-uri 'self';
                   connect-src 'self' https://generativelanguage.googleapis.com;">
</head>

<body>

<?= debutPageAgent('demandes', $agent) ?>

<?php
$estAssigne = (int) $demande['agent_id'] === (int) $agent_id;
// Signalements regroupés (regroupement_demandes.php) : demande rattachée, ou principale d'un groupe
require_once __DIR__ . '/../Backend/Fonctions/regroupement_demandes.php';
$principaleGroupe   = (int) ($demande['demande_principale_id'] ?? 0);
$groupeParCitoyen   = false;   // lien fait par le citoyen (« Moi aussi », signalement_connu.php)
if ($principaleGroupe) {
    $stmtLien = $pdo->prepare("SELECT COUNT(*) FROM historique_demandes WHERE demande_id = ? AND agent_id = 0 AND action = 'Même problème, indiqué par le citoyen'");
    $stmtLien->execute([$demande_id]);
    $groupeParCitoyen = (int) $stmtLien->fetchColumn() > 0;
}
$regroupees         = $principaleGroupe ? [] : demandesRegroupees($pdo, $demande_id);
$regroupeesOuvertes = count(array_filter($regroupees, fn ($r) => $r['statut'] !== 'cloturee'));
$peutRegrouper      = $peutTraiter && peutUnDe(['traiter_toutes_demandes', 'traiter_demandes_service']);
$citoyen    = trim(($demande['prenom_citoyen'] ?? '') . ' ' . ($demande['nom_citoyen'] ?? '')) ?: 'Citoyen inconnu';
$assigne    = $demande['agent_id'] ? trim(($demande['agent_prenom'] ?? '') . ' ' . ($demande['agent_nom'] ?? '')) : '';
// Échéance calculée par le serveur : date de réception + délai du service (delais_demandes.php)
$delai      = echeanceDemande($demande);
?>

<main class="page-detail-agent mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-10 lg:py-8">

    <!-- Retour à la liste -->
    <a href="gestion_demandes.php" class="inline-flex items-center gap-1.5 rounded-lg px-2 py-1 -ml-2 text-sm font-semibold text-encre-500 transition hover:bg-white hover:text-encre-900">
        <?= icone('fleche-gauche') ?> Gestion des demandes
    </a>

    <!-- EN-TÊTE DE LA DEMANDE -->
    <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div class="min-w-0">
            <p class="font-mono text-sm font-bold text-encre-500">DEM-<?= (int) $demande['id'] ?></p>
            <h1 class="mt-1 text-2xl font-extrabold tracking-tight text-encre-900 sm:text-3xl">
                <?= eAgent($demande['type_libelle'] ?? 'Demande') ?>
                <span class="font-semibold text-encre-400">·</span>
                <span class="font-semibold text-encre-600"><?= eAgent($demande['nom_service'] ?? 'Service non attribué') ?></span>
            </h1>
            <?php if (!empty($demande['sujet_libelle'])): ?>
                <!-- Sujet choisi (ou validé) par le citoyen dans le formulaire -->
                <p class="mt-1 text-sm text-encre-500">Sujet choisi par le citoyen : <span class="font-semibold text-encre-700"><?= eAgent($demande['sujet_libelle']) ?></span></p>
            <?php endif; ?>
            <p class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-encre-500">
                <span class="inline-flex items-center gap-1.5"><?= icone('horloge') ?> Reçue le <?= eAgent(dateAgent($demande['created_at'])) ?></span>
                <?php if ($delai['echeance'] && !$delai['terminee']): ?>
                    <span class="inline-flex items-center gap-1.5 <?= $delai['retard'] ? 'font-semibold text-amber-700' : '' ?>"><?= icone('calendrier') ?>
                        Échéance le <?= eAgent(dateCourteDelai($delai['echeance'])) ?> (délai <?= eAgent(texteJours($delai['delai'])) ?>)<?= $delai['retard'] ? ' · dépassée de ' . eAgent(texteJours($delai['retard'])) : '' ?></span>
                <?php endif; ?>
                <span class="inline-flex items-center gap-1.5"><?= icone('stylo') ?> Mise à jour : <span id="date-mise-a-jour"><?= eAgent($demande['date_mise_a_jour'] ? dateAgent($demande['date_mise_a_jour']) : '—') ?></span></span>
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <!-- .statut : mise à jour par demande.js après un changement de statut -->
            <span class="statut statut-<?= eAgent($demande['statut']) ?>"><?= eAgent(STATUTS_AGENT[$demande['statut']][0] ?? $demande['statut']) ?></span>
            <!-- #badge-priorite : mis à jour par demande.js après un changement de priorité -->
            <span id="badge-priorite" class="rounded-full bg-white px-3 py-1 text-sm ring-1 ring-encre-900/5"><?= textePriorite($demande['priorite']) ?></span>
        </div>
    </div>

    <!-- Messages de réussite / d'erreur des actions (demande.js) -->
    <div id="alert-container" class="notification-agent" aria-live="polite"></div>

    <?php if ($principaleGroupe): ?>
        <!-- Demande rattachée à un groupe : on répond et on clôture depuis la principale -->
        <div class="mt-4 flex flex-col gap-3 rounded-2xl bg-sky-50 px-4 py-3 text-sm text-sky-900 ring-1 ring-sky-600/20 sm:flex-row sm:items-center sm:justify-between">
            <p class="flex items-start gap-2"><?= icone('groupe', 'mt-0.5 shrink-0') ?>
                <span>Même problème que <a href="gestion_demande.php?id=<?= $principaleGroupe ?>" class="font-mono font-bold underline">DEM-<?= $principaleGroupe ?></a> (demande principale). La réponse commune et la clôture se font depuis la demande principale.<?php if ($groupeParCitoyen): ?> <strong>Lien indiqué par le citoyen (« Moi aussi »)</strong> : détachez la demande si ce n’est pas le même problème.<?php endif; ?></span>
            </p>
            <?php if ($peutRegrouper): ?>
                <button type="button" data-detacher="<?= (int) $demande_id ?>" class="shrink-0 cursor-pointer rounded-xl bg-white px-3 py-1.5 text-sm font-semibold text-sky-900 ring-1 ring-sky-600/30 hover:bg-sky-100">Détacher du groupe</button>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="mt-6 grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_380px]">

        <!-- ============ COLONNE PRINCIPALE : le dossier ============ -->
        <div class="flex min-w-0 flex-col gap-6">

            <!-- Message du citoyen et résumé IA -->
            <section class="carte-agent" aria-labelledby="titre-message">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="titre-message" class="titre-carte"><?= icone('conversation') ?> Message du citoyen</h2>
                    <?php if ($peutAnalyser && !$ficheIA): ?>
                        <!-- L'IA reçoit la demande MASQUÉE, préparée par le serveur (analyser_demande.php) -->
                        <button type="button" data-analyser-demande class="inline-flex items-center gap-1.5 rounded-lg bg-violet-600 px-3 py-1.5 text-sm font-semibold text-white shadow-sm transition hover:bg-violet-700 disabled:opacity-60">
                            <?= icone('assistant') ?> <span>Analyser cette demande</span>
                        </button>
                    <?php endif; ?>
                </div>
                <p class="mt-3 text-sm leading-relaxed whitespace-pre-line text-encre-800"><?= eAgent($demande['message']) ?></p>
                <!-- Fiche d'analyse de l'IA (gardée : les collègues la voient sans relancer l'IA) -->
                <div id="zone-analyse-ia" data-demande-id="<?= (int) $demande_id ?>" aria-live="polite">
                    <?php if (is_array($ficheIA)):
                        echo htmlAnalyseIA($ficheIA, dateAgent($demande['analyse_ia_le']), (string) ($demande['analyse_ia_auteur'] ?? 'un agent'), $peutAnalyser, htmlBlocActionsIA($pdo, $ficheIA, $demande));
                    endif; ?>
                </div>
                <?php if (!empty($demande['resume_ia']) && !is_array($ficheIA)): ?>
                    <div class="mt-4 rounded-xl bg-violet-50 p-4 ring-1 ring-violet-600/10">
                        <p class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-violet-700"><?= icone('assistant') ?> Résumé de l’IA</p>
                        <p class="mt-1.5 text-sm whitespace-pre-line text-violet-950"><?= eAgent($demande['resume_ia']) ?></p>
                    </div>
                <?php endif; ?>
            </section>

            <?php if ($regroupees): ?>
            <!-- SIGNALEMENTS REGROUPÉS (assets/js/groupe_demande.js → ajax/repondre_groupe.php, regrouper_demandes.php) -->
            <section class="carte-agent ring-sky-600/20" aria-labelledby="titre-groupe">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="titre-groupe" class="titre-carte"><?= icone('groupe') ?> Signalements regroupés</h2>
                    <span class="rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-800 ring-1 ring-sky-600/20">Demande principale · +<?= count($regroupees) ?></span>
                </div>
                <ul class="mt-3 divide-y divide-encre-100">
                    <?php foreach ($regroupees as $r): ?>
                        <li class="flex items-center justify-between gap-3 py-2 text-sm">
                            <span class="flex flex-wrap items-center gap-2">
                                <a href="gestion_demande.php?id=<?= (int) $r['id'] ?>" class="font-mono font-bold text-encre-900 hover:text-marque-700 hover:underline">DEM-<?= (int) $r['id'] ?></a>
                                <span class="text-xs text-encre-500">reçue le <?= eAgent(date('d/m/Y', strtotime($r['created_at']))) ?></span>
                                <?= pastilleStatut($r['statut']) ?>
                            </span>
                            <?php if ($peutRegrouper): ?>
                                <button type="button" data-detacher="<?= (int) $r['id'] ?>" class="cursor-pointer rounded-lg px-2 py-1 text-xs font-semibold text-encre-500 hover:bg-encre-100 hover:text-encre-800">Détacher</button>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($regroupeesOuvertes > 0 && $demande['statut'] !== 'cloturee'): ?>
                    <?php if ($estAssigne): ?>
                        <form id="form-reponse-groupe" class="mt-4" data-demande-id="<?= (int) $demande_id ?>">
                            <label for="message-groupe" class="etiquette-agent">Répondre aux <?= 1 + $regroupeesOuvertes ?> citoyens</label>
                            <textarea id="message-groupe" rows="3" maxlength="5000" required class="champ-agent mt-1 w-full resize-y"
                                      placeholder="Bonjour, le problème que vous avez signalé a été pris en charge…"></textarea>
                            <p class="mt-1 text-xs text-encre-500">Chaque citoyen reçoit ce message dans sa propre demande (avec l’e-mail habituel). Il ne voit ni les autres demandes ni les autres citoyens.</p>
                            <p id="erreur-groupe" class="mt-1 text-sm font-medium text-red-700" role="alert"></p>
                            <div class="mt-2 flex justify-end">
                                <button type="submit" class="cursor-pointer rounded-xl bg-marque-600 px-4 py-2 text-sm font-semibold text-white hover:bg-marque-700 disabled:cursor-wait disabled:opacity-60">Envoyer aux <?= 1 + $regroupeesOuvertes ?> citoyens</button>
                            </div>
                        </form>
                    <?php else: ?>
                        <p class="mt-3 text-sm text-encre-500">Seul l’agent assigné à cette demande peut répondre à tout le groupe.</p>
                    <?php endif; ?>
                    <?php if ($peutCloturer): ?>
                        <p class="mt-2 text-xs text-encre-500">Pour clôturer tout le groupe, choisissez « Clôturée » dans le statut : la vérification porte sur chaque demande.</p>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <!-- CONVERSATION (dans la page : demande.js charge et envoie les messages) -->
            <section id="conversation" class="carte-agent conversation-agent" aria-labelledby="titre-conversation">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="titre-conversation" class="titre-carte"><?= icone('courrier') ?> Conversation avec le citoyen</h2>
                    <!-- Badge « N nouveau(x) » (demande.js) -->
                    <div class="demande-card" data-demande-id="<?= (int) $demande['id'] ?>">
                        <h3 class="sr-only">Nouveaux messages</h3>
                        <span class="badge-nouveaux" id="badge-nouveaux-<?= (int) $demande['id'] ?>"></span>
                    </div>
                </div>

                <!-- Filtres + recherche -->
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <div class="flex gap-1 rounded-xl bg-encre-100 p-1">
                        <button type="button" class="filter-btn active" data-filter="all">Tous</button>
                        <button type="button" class="filter-btn" data-filter="citoyen">Citoyen</button>
                        <button type="button" class="filter-btn" data-filter="agent">Agent</button>
                    </div>
                    <label for="messages-search-input" class="sr-only">Rechercher dans la conversation</label>
                    <input type="search" id="messages-search-input" class="champ-agent min-w-0 flex-1" placeholder="Rechercher dans la conversation…">
                </div>

                <!-- Fil des messages -->
                <div id="messages-timeline" class="messages-timeline mt-3" data-demande-id="<?= (int) $demande_id ?>" role="log" aria-label="Messages"></div>

                <!-- Bouton caché : demande.js « ouvre » la conversation par lui (messages lus, document à envoyer…) -->
                <button type="button" id="open-conversation" data-demande-id="<?= (int) $demande['id'] ?>" hidden>Conversation</button>

                <!-- Envoi d'un message -->
                <form id="form-message-agent" class="mt-3" data-demande-id="<?= (int) $demande_id ?>">
                    <div id="reply-preview" class="reply-preview" style="display:none;">
                        <div class="reply-preview-text"></div>
                        <button type="button" id="cancel-reply" class="cancel-reply-btn" aria-label="Annuler la réponse"><?= icone('fermer') ?></button>
                    </div>

                    <?php if (!$estAssigne): ?>
                        <!-- Règle de la mairie : seul l'agent assigné écrit au citoyen -->
                        <p class="flex items-start gap-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-900 ring-1 ring-amber-600/20">
                            <?= icone('cadenas', 'mt-0.5 shrink-0') ?>
                            <span>Seul l’agent assigné à cette demande peut écrire au citoyen.<?= ($peutAttribuer || $peutPrendre)
                                ? ' Prenez la demande en charge (colonne de droite) pour lui envoyer un message ou un document.'
                                : ' Son responsable de service l’attribuera.' ?></span>
                        </p>
                    <?php else: ?>
                        <!-- Projet de réponse par l'IA, avec les vrais délais (assets/js/reponse_citoyen_ia.js →
                             Backend/Agent_API/proposer_reponse_citoyen.php) : il remplit la zone, rien n'est envoyé -->
                        <div id="reponse-ia" class="mb-2 rounded-2xl bg-violet-50/60 p-3 ring-1 ring-violet-600/15"
                             data-demande-id="<?= (int) $demande['id'] ?>" data-csrf="<?= eAgent(jeton_csrf()) ?>">
                            <?php if ($delai['retard']): ?>
                                <p class="mb-2 flex items-start gap-2 rounded-xl bg-amber-50 p-2.5 text-sm text-amber-900 ring-1 ring-amber-600/25">
                                    <?= icone('alerte', 'mt-0.5 shrink-0') ?>
                                    <span>Échéance dépassée de <?= eAgent(texteJours($delai['retard'])) ?> (le <?= eAgent(dateCourteDelai($delai['echeance'])) ?>) : la réponse proposée présentera des excuses, sans nouvelle date.</span>
                                </p>
                            <?php endif; ?>
                            <fieldset class="flex flex-wrap items-center gap-1.5">
                                <legend class="sr-only">Type de réponse</legend>
                                <?php foreach (LIBELLES_TONS_REPONSE as $cle => $libelle): ?>
                                    <label class="ton-reponse-ia">
                                        <input type="radio" name="ton-reponse-ia" value="<?= eAgent($cle) ?>" class="sr-only" <?= $cle === ($demande['statut'] === 'resolue' ? 'finale' : 'prise_en_charge') ? 'checked' : '' ?>>
                                        <span><?= eAgent($libelle) ?></span>
                                    </label>
                                <?php endforeach; ?>
                                <button type="button" id="bouton-reponse-ia" class="ml-auto inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-white px-3 py-1.5 text-sm font-semibold text-violet-800 ring-1 ring-violet-600/30 transition hover:bg-violet-100 disabled:cursor-wait disabled:opacity-60">
                                    <?= icone('assistant') ?> <span>Proposer une réponse</span>
                                </button>
                            </fieldset>
                            <p class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-encre-500">
                                <span>Reçue le <?= eAgent(dateCourteDelai($delai['recue'])) ?></span>
                                <?php if ($delai['delai']): ?>
                                    <span>· délai <?= eAgent($demande['nom_service'] ?? '') ?> <?= eAgent(texteJours($delai['delai'])) ?></span>
                                    <span>· échéance <?= eAgent(dateCourteDelai($delai['echeance'])) ?></span>
                                <?php else: ?>
                                    <span>· aucun délai fixé pour ce service : la réponse n’en annoncera pas</span>
                                <?php endif; ?>
                            </p>
                            <div id="resultat-reponse-ia" class="mt-2 text-sm" aria-live="polite"></div>
                        </div>
                        <div class="rounded-2xl border border-encre-200 bg-white transition focus-within:border-marque-500 focus-within:ring-4 focus-within:ring-marque-500/15">
                            <label for="message-agent" class="sr-only">Votre message au citoyen</label>
                            <textarea id="message-agent" name="message" rows="3" required
                                      placeholder="Écrire au citoyen (ex. merci de fournir un justificatif de domicile)…"
                                      class="block w-full resize-y rounded-t-2xl border-0 bg-transparent px-4 py-3 text-sm outline-none"></textarea>

                            <!-- Document du dossier prêt à partir (bouton « Envoyer au citoyen » d'un document interne) -->
                            <input type="hidden" name="fichier_id" id="fichier-dossier-id" value="">
                            <div class="mx-3 mb-2 flex items-center justify-between gap-2 rounded-lg bg-marque-50 px-3 py-2 text-sm text-marque-800" id="document-dossier-pret" hidden>
                                <span class="inline-flex min-w-0 items-center gap-1.5"><?= icone('trombone') ?> <span id="document-dossier-nom" class="truncate"></span></span>
                                <button type="button" id="annuler-document-dossier" class="grid size-7 place-items-center rounded-full hover:bg-marque-100" aria-label="Ne pas joindre ce document"><?= icone('fermer') ?></button>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-encre-100 px-3 py-2">
                                <!-- Document envoyé au citoyen (attestation...), visible dans sa conversation -->
                                <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-2 py-1.5 text-sm font-medium text-encre-600 hover:bg-encre-100" id="joindre-nouveau-fichier">
                                    <?= icone('trombone') ?> <span>Joindre un document</span>
                                    <input type="file" name="fichier" id="fichier-pour-citoyen" accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx" class="max-w-40 text-xs file:hidden">
                                </label>
                                <button type="submit" class="send-btn inline-flex cursor-pointer items-center gap-2 rounded-xl bg-marque-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-marque-700">
                                    <?= icone('envoyer') ?> <span>Envoyer au citoyen</span>
                                </button>
                            </div>
                        </div>
                    <?php endif; ?>
                </form>
            </section>

            <!-- DOCUMENTS DU DOSSIER : trois cases (remplies par demande.js via get_pj.php) -->
            <section class="carte-agent pieces-jointes" aria-labelledby="titre-documents">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="titre-documents" class="titre-carte"><?= icone('trombone') ?> Documents du dossier <span id="pj-count" class="pj-count-badge">0</span></h2>
                    <label for="pj-search" class="sr-only">Rechercher un document</label>
                    <input type="search" id="pj-search" placeholder="Rechercher un document…" class="champ-agent w-full sm:w-56">
                </div>

                <div class="liste-pj documents-dossier mt-4 grid gap-3 lg:grid-cols-3" id="liste-pj" data-demande-id="<?= (int) $demande['id'] ?>">
                    <div class="case-dossier">
                        <h3 class="case-dossier-titre"><?= icone('boite-reception') ?> Reçus du citoyen <span class="pj-count-badge" id="pj-count-recus">0</span></h3>
                        <ul class="liste-dossier" id="pj-recus"><li class="dossier-vide">Chargement…</li></ul>
                    </div>
                    <div class="case-dossier">
                        <h3 class="case-dossier-titre"><?= icone('envoyer') ?> Envoyés au citoyen <span class="pj-count-badge" id="pj-count-envoyes">0</span></h3>
                        <ul class="liste-dossier" id="pj-envoyes"><li class="dossier-vide">Chargement…</li></ul>
                    </div>
                    <div class="case-dossier case-interne">
                        <h3 class="case-dossier-titre"><?= icone('cadenas') ?> Internes à la mairie <span class="pj-count-badge" id="pj-count-internes">0</span></h3>
                        <ul class="liste-dossier" id="pj-internes"><li class="dossier-vide">Chargement…</li></ul>
                    </div>
                </div>

                <?php if ($peutTraiter): ?>
                <!-- Ajout d'un document INTERNE (AJAX, upload_pj.php) -->
                <form enctype="multipart/form-data" class="form-upload mt-4 flex flex-col gap-2 rounded-xl border border-dashed border-encre-300 bg-encre-50 p-3 sm:flex-row sm:items-center" data-demande-id="<?= (int) $demande['id'] ?>">
                    <label for="fichier" class="flex items-center gap-1.5 text-sm font-medium text-encre-700"><?= icone('cadenas') ?> Document interne :</label>
                    <input type="file" name="fichier" id="fichier" accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx" required
                           class="min-w-0 flex-1 text-sm text-encre-600 file:mr-3 file:cursor-pointer file:rounded-lg file:border-0 file:bg-white file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-encre-700 file:ring-1 file:ring-encre-200">
                    <button type="submit" class="cursor-pointer rounded-xl bg-encre-900 px-4 py-2 text-sm font-semibold text-white hover:bg-encre-800">Ajouter au dossier</button>
                </form>
                <?php endif; ?>
                <p class="mt-2 text-xs text-encre-500">
                    Un document interne n’est jamais visible par le citoyen. Pour lui envoyer un document (attestation…), passez par la conversation.
                </p>
            </section>
        </div>

        <!-- ============ COLONNE DE DROITE : traitement ============ -->
        <aside class="flex min-w-0 flex-col gap-6" aria-label="Traitement de la demande">

            <!-- Statut et assignation -->
            <section class="carte-agent" aria-labelledby="titre-traitement">
                <h2 id="titre-traitement" class="titre-carte"><?= icone('valide') ?> Traitement</h2>

                <?php if ($peutTraiter && ($demande['statut'] !== 'cloturee' || $peutCloturer)): ?>
                    <form id="form-statut" class="mt-4" data-demande-id="<?= (int) $demande_id ?>">
                        <label for="statut" class="etiquette-agent">Statut</label>
                        <div class="mt-1 flex gap-2">
                            <select name="statut" id="statut" required class="champ-agent min-w-0 flex-1">
                                <?php foreach (STATUTS_AGENT as $cle => [$libelle]):
                                    if ($cle === 'cloturee' && !$peutCloturer) continue; // clôture : responsable ou direction ?>
                                    <option value="<?= $cle ?>" <?= $demande['statut'] === $cle ? 'selected' : '' ?>><?= eAgent($libelle) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" id="btn-update-statut" class="bouton-agent">Mettre à jour</button>
                        </div>
                        <?php if (!$peutCloturer): ?>
                            <p class="mt-1.5 text-xs text-encre-500">Une fois la demande « Résolue », votre responsable la clôture.</p>
                        <?php endif; ?>
                    </form>

                    <?php if ($peutCloturer): ?>
                        <!-- Vérification avant clôture (assets/js/cloture_demande.js) : la liste vient du SERVEUR
                             (update_statut.php, cloture_demande.php) ; l'avis de l'IA est facultatif -->
                        <dialog id="dialog-cloture" aria-labelledby="titre-cloture" data-demande-id="<?= (int) $demande_id ?>"
                                class="m-auto w-[min(92vw,30rem)] rounded-3xl p-0 shadow-2xl ring-1 ring-encre-900/10 backdrop:bg-encre-900/40">
                            <div class="p-5">
                                <h2 id="titre-cloture" class="text-lg font-bold text-encre-900">Avant de clôturer DEM-<?= (int) $demande_id ?></h2>
                                <!-- Demande principale d'un groupe : clôturer aussi les signalements regroupés -->
                                <label id="zone-groupe-cloture" class="mt-3 flex cursor-pointer items-start gap-2 rounded-xl bg-sky-50 p-2.5 text-sm text-sky-900 ring-1 ring-sky-600/20" hidden>
                                    <input type="checkbox" id="groupe-cloture" class="mt-0.5 size-4 accent-sky-700" checked>
                                    <span>Clôturer aussi les demandes regroupées : <strong id="liste-groupe-cloture"></strong></span>
                                </label>
                                <ul id="controles-cloture" class="mt-3 space-y-1.5 text-sm"></ul>
                                <button type="button" id="bouton-ia-cloture" class="mt-3 inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-white px-3 py-1.5 text-sm font-semibold text-violet-800 ring-1 ring-violet-600/30 transition hover:bg-violet-50 disabled:cursor-wait disabled:opacity-60">
                                    <?= icone('assistant') ?> <span>Vérifier aussi avec l’IA (facultatif)</span>
                                </button>
                                <div id="resultat-ia-cloture" class="mt-2 text-sm" aria-live="polite"></div>
                                <div id="zone-justification-cloture" class="mt-3" hidden>
                                    <label for="justification-cloture" class="etiquette-agent">Pourquoi clôturer quand même ? <span class="font-normal text-encre-500">(gardé en note interne)</span></label>
                                    <textarea id="justification-cloture" rows="2" maxlength="500" class="champ-agent mt-1 w-full resize-y"
                                              placeholder="Ex. le citoyen a eu sa réponse par téléphone le 20/12."></textarea>
                                </div>
                                <p id="erreur-cloture" class="mt-2 text-sm font-medium text-red-700" role="alert"></p>
                                <div class="mt-4 flex flex-wrap justify-end gap-2">
                                    <button type="button" id="annuler-cloture" class="cursor-pointer rounded-xl px-4 py-2 text-sm font-semibold text-encre-600 ring-1 ring-encre-200 hover:bg-encre-50">Revenir au dossier</button>
                                    <button type="button" id="confirmer-cloture" class="cursor-pointer rounded-xl bg-marque-600 px-4 py-2 text-sm font-semibold text-white hover:bg-marque-700">Clôturer</button>
                                </div>
                            </div>
                        </dialog>
                    <?php endif; ?>

                    <!-- Priorité (Modifier_priorite.php) : interne à la mairie, le citoyen n'est pas prévenu -->
                    <form id="form-priorite" class="mt-4" data-demande-id="<?= (int) $demande_id ?>">
                        <label for="priorite" class="etiquette-agent">Priorité</label>
                        <div class="mt-1 flex gap-2">
                            <select name="priorite" id="priorite" required class="champ-agent min-w-0 flex-1">
                                <?php foreach (PRIORITES_AGENT as $cle => [$libelle, $couleur]): ?>
                                    <option value="<?= $cle ?>" data-classe="<?= eAgent($couleur) ?>" <?= $demande['priorite'] === $cle ? 'selected' : '' ?>><?= eAgent($libelle) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="bouton-agent">Modifier</button>
                        </div>
                    </form>
                <?php elseif ($peutTraiter): ?>
                    <p class="mt-3 flex items-start gap-2 text-xs text-encre-500"><?= icone('cadenas', 'mt-0.5 shrink-0') ?> Demande clôturée : seul le responsable du service (ou la direction) peut la rouvrir.</p>
                <?php else: ?>
                    <p class="mt-3 flex items-start gap-2 text-xs text-encre-500"><?= icone('cadenas', 'mt-0.5 shrink-0') ?> Le statut est changé par l’agent qui traite la demande ou par son responsable.</p>
                <?php endif; ?>

                <div class="mt-5 border-t border-encre-100 pt-4">
                    <p class="etiquette-agent">Agent assigné</p>
                    <p class="mt-1 flex items-center gap-2 text-sm font-medium text-encre-900">
                        <?= icone('utilisateur', 'text-encre-400') ?>
                        <span id="agent-actuel"><?= $assigne !== '' ? eAgent($assigne) : '<em class="font-normal text-encre-400">Aucun agent assigné</em>' ?></span>
                    </p>
                    <?php if ($peutAttribuer): ?>
                        <!-- Attribuer : direction (tous les agents) ou responsable (agents de son service) -->
                        <form id="form-assignation" class="mt-3" data-demande-id="<?= (int) $demande_id ?>" data-moi="<?= (int) $agent_id ?>">
                            <label for="agent_id" class="sr-only">Assigner à</label>
                            <div class="flex gap-2">
                                <select name="agent_id" id="agent_id" required class="champ-agent min-w-0 flex-1">
                                    <option value="">Choisir un agent…</option>
                                    <?php foreach ($listeAgents as $ag):
                                        $nomAg = $ag['prenom'] . ' ' . $ag['nom']
                                            . ((int) $ag['id'] !== (int) $agent_id && peut('attribuer_toutes_demandes') ? ' · ' . ($ag['nom_service'] ?? '') : ''); ?>
                                        <option value="<?= (int) $ag['id'] ?>"><?= (int) $ag['id'] === (int) $agent_id ? 'Moi (' . eAgent($ag['prenom'] . ' ' . $ag['nom']) . ')' : eAgent($nomAg) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" name="assigner_agent" class="bouton-agent">Assigner</button>
                            </div>
                        </form>
                    <?php elseif ($peutPrendre): ?>
                        <!-- Agent : il prend lui-même une demande libre de son service -->
                        <form id="form-assignation" class="mt-3" data-demande-id="<?= (int) $demande_id ?>" data-moi="<?= (int) $agent_id ?>">
                            <input type="hidden" name="agent_id" value="<?= (int) $agent_id ?>">
                            <button type="submit" name="assigner_agent" class="bouton-agent w-full"><?= icone('utilisateur') ?> Prendre en charge</button>
                        </form>
                    <?php endif; ?>
                </div>

                <?php if ($peutReorienter): ?>
                    <!-- Réorienter vers un autre service (accueil, responsable, direction) -->
                    <form method="POST" action="../Backend/ajax/Reorienter_demande.php" class="mt-5 border-t border-encre-100 pt-4">
                        <input type="hidden" name="csrf_token" value="<?= eAgent(jeton_csrf()) ?>">
                        <input type="hidden" name="demande_id" value="<?= (int) $demande_id ?>">
                        <label for="service_reorientation" class="etiquette-agent">Réorienter vers un service</label>
                        <div class="mt-1 flex gap-2">
                            <select name="service_id" id="service_reorientation" required class="champ-agent min-w-0 flex-1">
                                <option value="">Choisir un service…</option>
                                <?php foreach ($servicesReorientation as $s): if ((int) $s['id'] === (int) $demande['service_id']) continue; ?>
                                    <option value="<?= (int) $s['id'] ?>"><?= eAgent($s['nom_service']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="cursor-pointer rounded-xl bg-encre-900 px-4 py-2 text-sm font-semibold text-white hover:bg-encre-800">Transmettre</button>
                        </div>
                        <p class="mt-1 text-xs text-encre-500">La demande quitte l’agent assigné : le nouveau service la répartira.</p>
                    </form>
                <?php endif; ?>
            </section>

            <!-- Citoyen -->
            <section class="carte-agent" aria-labelledby="titre-citoyen">
                <h2 id="titre-citoyen" class="titre-carte"><?= icone('utilisateur') ?> Citoyen</h2>
                <p class="mt-3 text-sm font-semibold text-encre-900"><?= eAgent($citoyen) ?></p>
                <ul class="mt-2 grid gap-1.5 text-sm text-encre-600">
                    <?php if (!empty($demande['email_citoyen'])): ?>
                        <li><a href="mailto:<?= eAgent($demande['email_citoyen']) ?>" class="inline-flex items-center gap-1.5 break-all text-marque-700 hover:underline"><?= icone('courrier') ?> <?= eAgent($demande['email_citoyen']) ?></a></li>
                    <?php endif; ?>
                    <?php if (!empty($demande['telephone_citoyen'])): ?>
                        <li class="inline-flex items-center gap-1.5"><?= icone('telephone') ?> <?= eAgent($demande['telephone_citoyen']) ?></li>
                    <?php endif; ?>
                    <li class="inline-flex items-center gap-1.5"><?= icone('trombone') ?> Pièces jointes envoyées : <span class="pj-count-badge" id="pj-citoyen-count"><?= (int) $nb_pj_citoyen ?></span></li>
                </ul>
            </section>

            <!-- Notes internes (historique_notes.js) -->
            <section class="carte-agent notes-internes" aria-labelledby="titre-notes">
                <h2 id="titre-notes" class="titre-carte"><?= icone('stylo') ?> Notes internes</h2>

                <form class="form-note mt-3" id="form-note" data-demande-id="<?= (int) $demande_id ?>">
                    <label for="note" class="sr-only">Ajouter une note</label>
                    <textarea name="note" id="note" rows="3" required placeholder="Ajouter une note pour les agents…" class="champ-agent w-full resize-y"></textarea>
                    <button type="submit" name="ajouter_note" class="bouton-agent mt-2 w-full">Ajouter la note</button>
                </form>

                <div class="notes-toolbar mt-4 grid gap-2">
                    <div class="notes-filters filtres-pilules">
                        <button type="button" class="notes-filter-btn active" data-filter="all">Tous</button>
                        <button type="button" class="notes-filter-btn" data-filter="month">Mois</button>
                        <button type="button" class="notes-filter-btn" data-filter="24h">24h</button>
                        <button type="button" class="notes-filter-btn" data-filter="week">Semaine</button>
                    </div>
                    <label for="notes-search-input" class="sr-only">Rechercher une note</label>
                    <input type="search" id="notes-search-input" placeholder="Rechercher une note…" class="champ-agent w-full">
                </div>

                <div class="notes-mois filtres-pilules mt-2" id="notes-mois" role="group" aria-label="Choisir le mois des notes" hidden></div>
                <p class="liste-compteur" id="notes-compteur" aria-live="polite"></p>
                <button type="button" class="btn-reduire" id="reduire-notes-haut" hidden><?= icone('chevron-haut') ?> Réduire les notes</button>

                <div class="notes-timeline" id="liste-notes" data-demande-id="<?= (int) $demande_id ?>">
                    <?= htmlNotes($notes ?? []) ?>
                </div>
                <button type="button" id="show-full-notes" class="history-expand-btn"></button>
            </section>

            <!-- Historique des actions (historique_notes.js) -->
            <section class="carte-agent historique-actions" aria-labelledby="titre-historique">
                <h2 id="titre-historique" class="titre-carte"><?= icone('horloge') ?> Historique</h2>

                <div class="history-toolbar mt-3 grid gap-2">
                    <div class="history-filters filtres-pilules">
                        <button type="button" class="history-filter-btn active" data-filter="all">Toutes</button>
                        <button type="button" class="history-filter-btn" data-filter="status">Statuts</button>
                        <button type="button" class="history-filter-btn" data-filter="assignation">Assignations</button>
                        <button type="button" class="history-filter-btn" data-filter="notes">Notes</button>
                    </div>
                    <label for="history-search-input" class="sr-only">Rechercher une action</label>
                    <input type="search" id="history-search-input" placeholder="Rechercher une action…" class="champ-agent w-full">
                </div>

                <p class="liste-compteur" id="history-compteur" aria-live="polite"></p>
                <button type="button" class="btn-reduire" id="reduire-historique-haut" hidden><?= icone('chevron-haut') ?> Réduire l’historique</button>

                <div class="history-timeline" id="history-timeline" data-demande-id="<?= (int) $demande_id ?>">
                    <?= htmlHistorique($historique ?? []) ?>
                </div>
                <button type="button" id="show-full-history" class="history-expand-btn"></button>
            </section>
        </aside>
    </div>
</main>

<?= finPageAgent() ?>

<script src="../Frontend/assets/js/historique_notes.js?v=<?= @filemtime(__DIR__ . '/../Frontend/assets/js/historique_notes.js') ?>" defer></script>
<script src="../Frontend/assets/js/demande.js?v=<?= @filemtime(__DIR__ . '/../Frontend/assets/js/demande.js') ?>" defer></script>
<script src="assets/js/detail_demande.js?v=<?= @filemtime(__DIR__ . '/assets/js/detail_demande.js') ?>" defer></script>
<?php if ($peutCloturer): ?><script src="assets/js/cloture_demande.js?v=<?= @filemtime(__DIR__ . '/assets/js/cloture_demande.js') ?>" defer></script><?php endif; ?>
<?php if ($estAssigne): ?><script src="assets/js/reponse_citoyen_ia.js?v=<?= @filemtime(__DIR__ . '/assets/js/reponse_citoyen_ia.js') ?>" defer></script><?php endif; ?>
<?php if ($regroupees || $principaleGroupe): ?><script src="assets/js/groupe_demande.js?v=<?= @filemtime(__DIR__ . '/assets/js/groupe_demande.js') ?>" defer></script><?php endif; ?>
<script src="assets/js/analyse_ia.js?v=<?= @filemtime(__DIR__ . '/assets/js/analyse_ia.js') ?>" defer></script>

</body>
</html>

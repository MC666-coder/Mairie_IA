<?php
/* =========================================================
   RGPD : droits des citoyens sur leurs données personnelles
   ---------------------------------------------------------
   - Droit d'accès et de portabilité : donneesCitoyen() / envoyerExport()
     rassemblent TOUT ce que la mairie détient sur un citoyen (fichier JSON).
   - Droit à l'effacement : anonymiserCitoyen(). Une mairie ne supprime pas
     ses dossiers administratifs (art. 17.3 du RGPD : mission d'intérêt
     public, archives) : on efface l'identité et les données annexes, et
     on garde les demandes, devenues anonymes, pour l'historique et les
     statistiques. Refusé tant qu'une demande est encore en cours.
   - Registre des demandes (table registre_rgpd, migration 017) : sans
     aucune donnée personnelle, seulement des identifiants et des dates.
   Utilisé par : Agent-prenium/donnees_personnelles.php (référent RGPD)
                 Frontend/mes_donnees.php (le citoyen lui-même).
   ========================================================= */

/** Statuts d'une demande considérée comme terminée. */
const STATUTS_TERMINES = ['resolue', 'cloturee'];

/** Libellés du registre. */
const TYPES_RGPD   = ['acces' => 'Accès / copie des données', 'effacement' => 'Effacement'];
const ETATS_RGPD   = ['en_attente' => 'En attente', 'traitee' => 'Traitée', 'refusee' => 'Refusée'];
const ORIGINES_RGPD = ['citoyen' => 'Le citoyen (en ligne)', 'mairie' => 'La mairie'];

/** Compte du citoyen sans ses secrets (mot de passe, jetons). */
function compteCitoyen(PDO $pdo, int $citoyenId): ?array
{
    $stmt = $pdo->prepare("SELECT id, nom_citoyen, prenom_citoyen, email_citoyen, telephone_citoyen,
                                  pseudo_jeu, email_verifie, created_at, anonymise_le
                           FROM citoyens WHERE id = ?");
    $stmt->execute([$citoyenId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Recherche exacte par adresse e-mail (le référent RGPD ne parcourt pas la liste des citoyens). */
function citoyenParEmail(PDO $pdo, string $email): ?int
{
    $stmt = $pdo->prepare("SELECT id FROM citoyens WHERE email_citoyen = ?");
    $stmt->execute([trim($email)]);
    $id = $stmt->fetchColumn();
    return $id === false ? null : (int) $id;
}

/** Nombre de demandes encore en cours de traitement. */
function demandesNonTerminees(PDO $pdo, int $citoyenId): int
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM demandes
                           WHERE citoyen_id = ? AND statut NOT IN ('" . implode("','", STATUTS_TERMINES) . "')");
    $stmt->execute([$citoyenId]);
    return (int) $stmt->fetchColumn();
}

/** Les adresses e-mail de newsletter rattachées au citoyen (même adresse que son compte). */
function newsletterCitoyen(PDO $pdo, ?string $email): array
{
    if (!$email) {
        return [];
    }
    $stmt = $pdo->prepare("SELECT nom_complet, email, created_at FROM newsletter_subscribers WHERE email = ?");
    $stmt->execute([$email]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Toutes les données personnelles d'un citoyen (droit d'accès et de portabilité).
 * Les notes internes et documents internes de la mairie n'en font pas partie
 * (travail interne des agents) ; les échanges et documents partagés, si.
 */
function donneesCitoyen(PDO $pdo, int $citoyenId): array
{
    $compte = compteCitoyen($pdo, $citoyenId) ?? [];

    $stmt = $pdo->prepare("
        SELECT d.id, td.libelle AS type, s.nom_service AS service, d.message, d.statut, d.priorite,
               d.canal, d.created_at, d.date_mise_a_jour, d.date_cloture
        FROM demandes d
        LEFT JOIN types_demandes td ON td.id = d.type_id
        LEFT JOIN services s ON s.id = d.service_id
        WHERE d.citoyen_id = ?
        ORDER BY d.created_at
    ");
    $stmt->execute([$citoyenId]);
    $demandes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare("
        SELECT m.demande_id, IF(m.auteur_type = 'citoyen', 'vous', 'la mairie') AS auteur, m.message, m.created_at
        FROM messages_demandes m
        JOIN demandes d ON d.id = m.demande_id
        WHERE d.citoyen_id = ?
        ORDER BY m.created_at
    ");
    $stmt->execute([$citoyenId]);
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Documents envoyés par le citoyen ou envoyés au citoyen (pas les documents internes)
    $stmt = $pdo->prepare("
        SELECT f.demande_id, f.nom_fichier, f.type, f.taille, f.date_upload,
               IF(f.agent_id IS NULL, 'envoyé par vous', 'envoyé par la mairie') AS origine
        FROM fichiers_demandes f
        JOIN demandes d ON d.id = f.demande_id
        WHERE d.citoyen_id = ? AND (f.agent_id IS NULL OR f.visible_citoyen = 1)
        ORDER BY f.date_upload
    ");
    $stmt->execute([$citoyenId]);
    $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare("SELECT demande_id, type, contenu, lu, created_at FROM notifications WHERE citoyen_id = ? ORDER BY created_at");
    $stmt->execute([$citoyenId]);
    $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare("SELECT enigme_id, score, created_at FROM enigme_scores WHERE citoyens_id = ? ORDER BY created_at");
    $stmt->execute([$citoyenId]);
    $jeu = $stmt->fetchAll(PDO::FETCH_ASSOC);

    return [
        'compte'        => $compte,
        'demandes'      => $demandes,
        'messages'      => $messages,
        'documents'     => $documents,
        'notifications' => $notifications,
        'jeu_enigmes'   => $jeu,
        'newsletter'    => newsletterCitoyen($pdo, $compte['email_citoyen'] ?? null),
    ];
}

/** Résumé chiffré (affiché avant d'exporter ou d'effacer). */
function resumeDonnees(array $donnees): array
{
    return [
        'Demandes'          => count($donnees['demandes']),
        'Messages échangés' => count($donnees['messages']),
        'Documents'         => count($donnees['documents']),
        'Notifications'     => count($donnees['notifications']),
        'Scores au jeu'     => count($donnees['jeu_enigmes']),
        'Newsletter'        => count($donnees['newsletter']),
    ];
}

/** Envoie le fichier JSON des données (téléchargement) puis arrête le script. */
function envoyerExport(array $donnees, string $commune): never
{
    $fichier = [
        'mairie'      => $commune,
        'genere_le'   => date('c'),
        'explication' => 'Copie de vos données personnelles détenues par la mairie (articles 15 et 20 du RGPD).',
        'donnees'     => $donnees,
    ];
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="mes-donnees-mairie-' . date('Y-m-d') . '.json"');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($fichier, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Droit à l'effacement, version mairie : anonymisation.
 * Supprime l'identité, les identifiants de connexion et les données annexes ;
 * garde les demandes (dossiers administratifs) devenues anonymes.
 * @return string '' si c'est fait, sinon la raison du refus.
 */
function anonymiserCitoyen(PDO $pdo, int $citoyenId): string
{
    $compte = compteCitoyen($pdo, $citoyenId);
    if (!$compte) {
        return 'Citoyen introuvable.';
    }
    if ($compte['anonymise_le'] !== null) {
        return 'Ce compte est déjà anonymisé.';
    }
    $enCours = demandesNonTerminees($pdo, $citoyenId);
    if ($enCours > 0) {
        return "Effacement impossible pour l’instant : $enCours demande(s) encore en cours de traitement. "
             . 'Il sera possible une fois les demandes résolues ou clôturées.';
    }

    $pdo->beginTransaction();
    try {
        if (!empty($compte['email_citoyen'])) {
            $pdo->prepare("DELETE FROM newsletter_subscribers WHERE email = ?")->execute([$compte['email_citoyen']]);
        }
        $pdo->prepare("DELETE FROM notifications WHERE citoyen_id = ?")->execute([$citoyenId]);
        $pdo->prepare("DELETE FROM enigme_scores WHERE citoyens_id = ?")->execute([$citoyenId]);

        // Copies des coordonnées dans les demandes
        $pdo->prepare("UPDATE demandes SET nom_citoyen = NULL, email_citoyen = NULL, telephone_citoyen = NULL
                       WHERE citoyen_id = ?")->execute([$citoyenId]);

        // Compte vidé (la ligne reste pour que les demandes gardent leur lien)
        $pdo->prepare("
            UPDATE citoyens
            SET nom_citoyen = 'anonymisé', prenom_citoyen = 'Citoyen', email_citoyen = NULL,
                telephone_citoyen = NULL, password = NULL, pseudo_jeu = NULL,
                token_verification = NULL, verification_expiration = NULL,
                token_reset = NULL, reset_expiration = NULL, anonymise_le = NOW()
            WHERE id = ?
        ")->execute([$citoyenId]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('anonymiserCitoyen : ' . $e->getMessage());
        return 'L’anonymisation a échoué. Rien n’a été modifié.';
    }
    return '';
}

/* ---------------------------------------------------------
   Registre des demandes RGPD
--------------------------------------------------------- */

/** Demande en attente du citoyen pour ce type (ou null). */
function demandeRgpdEnAttente(PDO $pdo, int $citoyenId, string $type): ?array
{
    $stmt = $pdo->prepare("SELECT * FROM registre_rgpd WHERE citoyen_id = ? AND type = ? AND statut = 'en_attente' ORDER BY id DESC LIMIT 1");
    $stmt->execute([$citoyenId, $type]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Ajoute une ligne au registre ; retourne son identifiant. */
function inscrireRegistre(PDO $pdo, int $citoyenId, string $type, string $origine, string $statut,
                         ?int $agentId = null, ?string $motif = null): int
{
    $stmt = $pdo->prepare("INSERT INTO registre_rgpd (citoyen_id, type, origine, statut, agent_id, motif, traitee_le)
                           VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$citoyenId, $type, $origine, $statut, $agentId, $motif,
                    $statut === 'en_attente' ? null : date('Y-m-d H:i:s')]);
    return (int) $pdo->lastInsertId();
}

/** Clôt une demande en attente (traitée ou refusée). */
function cloreDemandeRgpd(PDO $pdo, int $registreId, string $statut, int $agentId, ?string $motif = null): void
{
    $pdo->prepare("UPDATE registre_rgpd SET statut = ?, agent_id = ?, motif = ?, traitee_le = NOW()
                   WHERE id = ? AND statut = 'en_attente'")
        ->execute([$statut, $agentId, $motif, $registreId]);
}

/** Les dernières lignes du registre (avec le nom de l'agent qui a traité). */
function registreRgpd(PDO $pdo, string $filtre = '', int $limite = 100): array
{
    $sql = "SELECT r.*, a.prenom AS agent_prenom, a.nom AS agent_nom
            FROM registre_rgpd r LEFT JOIN agents a ON a.id = r.agent_id";
    $params = [];
    if (isset(ETATS_RGPD[$filtre])) {
        $sql .= " WHERE r.statut = ?";
        $params[] = $filtre;
    }
    $stmt = $pdo->prepare($sql . " ORDER BY r.statut = 'en_attente' DESC, r.id DESC LIMIT " . max(1, min($limite, 500)));
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

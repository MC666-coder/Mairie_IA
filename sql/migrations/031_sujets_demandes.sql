-- =========================================================
-- Migration 031 : formulaire citoyen par nature de demande
-- ---------------------------------------------------------
-- Le citoyen décrit sa demande ; l'IA propose une NATURE (signaler,
-- demander, faire une démarche, réclamer, proposer) et un SUJET ; le
-- sujet décide du service. Le citoyen valide, ou choisit lui-même
-- dans les tuiles (même liste).
--   types_demandes : ajout de la nature « Démarche »
--   sujets_demandes : sujets proposés (nature, service, mots-clés,
--     lieu demandé ou non). La mairie peut en ajouter ou en désactiver.
--   demandes.sujet_id : sujet choisi (NULL pour les anciennes demandes
--     et celles créées par l'assistant).
-- Services retrouvés par leur nom (sans accent dans le motif) ; un
-- service absent laisse simplement le sujet de côté.
-- Rien n'est supprimé ; relançable sans risque.
-- =========================================================

INSERT INTO types_demandes (code, libelle)
SELECT 'demarche', 'Démarche' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM types_demandes WHERE code = 'demarche');

CREATE TABLE IF NOT EXISTS sujets_demandes (
    id         INT NOT NULL AUTO_INCREMENT,
    type_code  VARCHAR(30)  NOT NULL COMMENT 'Nature : code de types_demandes',
    libelle    VARCHAR(80)  NOT NULL,
    service_id INT          NOT NULL COMMENT 'Service qui traite ce sujet',
    mots_cles  VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'Aide l''IA à reconnaître le sujet',
    avec_lieu  TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '1 = on demande l''adresse ou le lieu',
    ordre      INT          NOT NULL DEFAULT 0,
    actif      TINYINT(1)   NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_sujet (type_code, libelle)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
  COMMENT='Sujets du formulaire citoyen (nature + service)';

SET @existe := (SELECT COUNT(*) FROM information_schema.columns
                WHERE table_schema = DATABASE() AND table_name = 'demandes' AND column_name = 'sujet_id');
SET @sql := IF(@existe = 0,
    'ALTER TABLE demandes ADD COLUMN sujet_id INT NULL COMMENT ''Sujet choisi dans le formulaire citoyen'' AFTER type_id',
    'SELECT ''colonne sujet_id déjà présente'' AS info');
PREPARE etape FROM @sql;
EXECUTE etape;
DEALLOCATE PREPARE etape;

-- ---------- Sujets de départ ----------
-- (type_code, libelle, motif du service, mots-clés, avec_lieu, ordre)
INSERT IGNORE INTO sujets_demandes (type_code, libelle, service_id, mots_cles, avec_lieu, ordre)
SELECT v.type_code, v.libelle, s.id, v.mots_cles, v.avec_lieu, v.ordre
FROM (
    SELECT 'signalement' AS type_code, 'Éclairage public' AS libelle, 'Voirie%' AS motif, 'lampadaire, éclairage, lumière, réverbère, feu tricolore' AS mots_cles, 1 AS avec_lieu, 1 AS ordre
    UNION ALL SELECT 'signalement', 'Chaussée, trottoir', 'Voirie%', 'nid-de-poule, trou, route, trottoir, chaussée, pavé, panneau', 1, 2
    UNION ALL SELECT 'signalement', 'Propreté, dépôt sauvage', 'Environnement%', 'déchets, dépôt sauvage, poubelle, ordures, encombrants, tag, graffiti', 1, 3
    UNION ALL SELECT 'signalement', 'Arbre, espace vert', 'Environnement%', 'arbre, branche, parc, square, jardin, pelouse', 1, 4
    UNION ALL SELECT 'signalement', 'Stationnement, véhicule', 'Police%', 'voiture, stationnement gênant, épave, véhicule abandonné', 1, 5
    UNION ALL SELECT 'signalement', 'Bruit, tranquillité', 'Police%', 'bruit, nuisance, tapage, sécurité', 1, 6
    UNION ALL SELECT 'signalement', 'Arrêt de bus, piste cyclable', 'Transport%', 'bus, tram, arrêt, vélo, piste cyclable', 1, 7
    UNION ALL SELECT 'question', 'Travaux chez moi, urbanisme', 'Urbanisme%', 'permis, déclaration préalable, clôture, abri, extension, PLU', 0, 1
    UNION ALL SELECT 'question', 'École, cantine, périscolaire', 'Scolaire%', 'école, cantine, garderie, centre de loisirs, crèche', 0, 2
    UNION ALL SELECT 'question', 'Aide sociale, logement', 'CCAS%', 'aide, logement, personne âgée, handicap, RSA', 0, 3
    UNION ALL SELECT 'question', 'Taxes, factures', 'Finances%', 'taxe, facture, paiement, impôt local', 0, 4
    UNION ALL SELECT 'question', 'Sport, culture, associations', 'Culture%', 'sport, piscine, bibliothèque, médiathèque, association', 0, 5
    UNION ALL SELECT 'question', 'Fêtes et événements', '%nementiel', 'fête, marché, événement, festival', 0, 6
    UNION ALL SELECT 'question', 'Autre question', 'Communication%', 'information, horaires, renseignement', 0, 9
    UNION ALL SELECT 'demarche', 'Acte de naissance, mariage, décès', '%tat civil', 'acte, naissance, mariage, décès, PACS, livret de famille', 0, 1
    UNION ALL SELECT 'demarche', 'Carte d’identité, passeport', '%tat civil', 'carte d''identité, passeport, rendez-vous', 0, 2
    UNION ALL SELECT 'demarche', 'Inscription scolaire', 'Scolaire%', 'inscription, école, rentrée', 0, 3
    UNION ALL SELECT 'demarche', 'Permis de construire, déclaration de travaux', 'Urbanisme%', 'permis de construire, déclaration préalable, dossier', 1, 4
    UNION ALL SELECT 'demarche', 'Réserver une salle', '%nementiel', 'salle, réservation, location', 0, 5
    UNION ALL SELECT 'demarche', 'Concession au cimetière', '%imeti%', 'concession, cimetière, sépulture, tombe', 0, 6
    UNION ALL SELECT 'demarche', 'Demande d’aide au CCAS', 'CCAS%', 'aide, dossier, CCAS, secours', 0, 7
    UNION ALL SELECT 'plainte', 'Voirie, propreté', 'Voirie%', 'réclamation, travaux, propreté, intervention pas faite', 1, 1
    UNION ALL SELECT 'plainte', 'Nuisances', 'Police%', 'réclamation, bruit, voisinage, nuisance répétée', 1, 2
    UNION ALL SELECT 'plainte', 'Facture, taxe', 'Finances%', 'réclamation, erreur de facture, remboursement', 0, 3
    UNION ALL SELECT 'plainte', 'Accueil, délai de réponse', 'Communication%', 'réclamation, accueil, attente, pas de réponse', 0, 4
    UNION ALL SELECT 'suggestion', 'Aménagement de la ville', 'Urbanisme%', 'idée, aménagement, banc, place, quartier', 0, 1
    UNION ALL SELECT 'suggestion', 'Nature, environnement', 'Environnement%', 'idée, arbres, fleurs, compost, recyclage', 0, 2
    UNION ALL SELECT 'suggestion', 'Animations, culture, sport', 'Culture%', 'idée, animation, spectacle, sport', 0, 3
    UNION ALL SELECT 'suggestion', 'Déplacements', 'Transport%', 'idée, vélo, bus, circulation, piétons', 0, 4
    UNION ALL SELECT 'autre', 'Autre demande', 'Communication%', '', 0, 1
) v
JOIN services s ON s.nom_service LIKE v.motif;

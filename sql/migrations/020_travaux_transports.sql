-- =========================================================
-- Migration 020 : travaux et transports en commun (carte des travaux)
-- ---------------------------------------------------------
-- travaux.rayon_m       : taille de la zone du chantier sur la carte (mètres)
-- travaux.arrets_fermes : arrêts non desservis (JSON, noms des arrêts Naolib)
-- travaux_lignes        : lignes touchées par un chantier
--     effet  'deviee'     : la ligne fait un détour (trace_deviation = son trajet)
--            'interrompue': la ligne est coupée
--            'conseillee' : ligne à prendre à la place
--     trace_deviation : GeoJSON LineString [[longitude, latitude], ...]
--     minutes_en_plus : temps perdu estimé
-- + chantiers de DÉMONSTRATION (fictifs) dans le centre de Nantes.
-- Relançable sans risque.
-- =========================================================

SET @base = DATABASE();

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @base AND TABLE_NAME = 'travaux' AND COLUMN_NAME = 'rayon_m') = 0,
    'ALTER TABLE travaux ADD COLUMN rayon_m SMALLINT UNSIGNED NOT NULL DEFAULT 60 AFTER longitude',
    'DO 0');
PREPARE etape FROM @sql; EXECUTE etape; DEALLOCATE PREPARE etape;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @base AND TABLE_NAME = 'travaux' AND COLUMN_NAME = 'arrets_fermes') = 0,
    'ALTER TABLE travaux ADD COLUMN arrets_fermes TEXT NULL AFTER rayon_m',
    'DO 0');
PREPARE etape FROM @sql; EXECUTE etape; DEALLOCATE PREPARE etape;

CREATE TABLE IF NOT EXISTS travaux_lignes (
    id               INT NOT NULL AUTO_INCREMENT,
    travaux_id       INT NOT NULL,
    ligne            VARCHAR(10) NOT NULL,
    effet            ENUM('deviee', 'interrompue', 'conseillee') NOT NULL,
    message          VARCHAR(255) NULL DEFAULT NULL,
    trace_deviation  TEXT NULL,
    minutes_en_plus  SMALLINT UNSIGNED NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_travaux_lignes_travaux (travaux_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Chantiers de démonstration (fictifs), datés par rapport au jour de la migration
INSERT INTO travaux (titre, description, rue, date_debut, date_fin, impact, latitude, longitude, rayon_m, arrets_fermes, statut)
SELECT * FROM (
    SELECT '[Démo] Réseau de chaleur place Foch' AS titre,
           'Chantier FICTIF de démonstration : pose de canalisations du réseau de chaleur sous la place du Maréchal-Foch. Circulation des bus déviée par la rue de Strasbourg.' AS description,
           'Place du Maréchal-Foch' AS rue, CURDATE() - INTERVAL 3 DAY AS date_debut, CURDATE() + INTERVAL 45 DAY AS date_fin,
           'Bus C6 dévié, arrêts Foch - Cathédrale et St-Pierre non desservis par le C6' AS impact,
           47.2197100 AS latitude, -1.5505340 AS longitude, 70 AS rayon_m,
           '["Foch - Cathédrale", "St-Pierre"]' AS arrets_fermes, 'en_cours' AS statut
    UNION ALL SELECT '[Démo] Réfection de chaussée cours des 50-Otages',
           'Chantier FICTIF de démonstration : renouvellement de l’enrobé, une voie fermée de nuit (21 h – 6 h).',
           'Cours des 50-Otages', CURDATE() + INTERVAL 10 DAY, CURDATE() + INTERVAL 24 DAY,
           'Circulation réduite à une voie la nuit, pas d’impact sur les transports en commun',
           47.2160000, -1.5568000, 90, NULL, 'a_venir'
    UNION ALL SELECT '[Démo] Rénovation des quais du Bouffay',
           'Chantier FICTIF de démonstration : remplacement des pavés et du mobilier urbain autour de la place du Bouffay.',
           'Place du Bouffay', CURDATE() - INTERVAL 20 DAY, CURDATE() + INTERVAL 15 DAY,
           'Accès piéton maintenu, livraisons de 6 h à 10 h seulement',
           47.2142000, -1.5530000, 50, NULL, 'en_cours'
) AS demo
WHERE NOT EXISTS (SELECT 1 FROM travaux t WHERE t.titre = demo.titre);

-- Lignes touchées par le chantier de la place Foch
SET @foch = (SELECT id FROM travaux WHERE titre = '[Démo] Réseau de chaleur place Foch' LIMIT 1);
INSERT INTO travaux_lignes (travaux_id, ligne, effet, message, trace_deviation, minutes_en_plus)
SELECT * FROM (
    SELECT @foch AS travaux_id, 'C6' AS ligne, 'deviee' AS effet,
           'Dévié par la rue de Strasbourg jusqu’à l’arrêt Hôtel de Ville. Arrêts Foch - Cathédrale et St-Pierre non desservis.' AS message,
           '[[-1.552097,47.222576],[-1.553100,47.220800],[-1.553700,47.219200],[-1.554443,47.217827]]' AS trace_deviation,
           4 AS minutes_en_plus
    UNION ALL SELECT @foch, 'C1', 'conseillee',
           'Alternative : le C1 passe aussi près de la place Foch et n’est pas dévié.',
           NULL, NULL
) AS lignes
WHERE @foch IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM travaux_lignes l WHERE l.travaux_id = @foch);

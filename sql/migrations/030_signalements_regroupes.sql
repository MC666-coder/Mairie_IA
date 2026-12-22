-- =========================================================
-- Migration 030 : signalements regroupés
-- ---------------------------------------------------------
-- Plusieurs citoyens signalent le même problème (même lampadaire,
-- même dépôt sauvage) : l'IA PROPOSE des groupes, un agent les valide.
--   demandes.demande_principale_id : demande principale du groupe
--     (NULL = demande seule ou demande principale). On répond et on
--     clôture depuis la principale ; chaque citoyen reçoit le message
--     dans SA demande et ne voit jamais les autres.
--   regroupements_refuses : paires que l'agent a dites « pas le même
--     problème », pour que l'IA ne les propose plus.
-- Tables MyISAM (pas de clé étrangère) : le code tolère une demande
-- principale absente. Rien n'est supprimé ; relançable sans risque.
-- =========================================================

SET @existe := (SELECT COUNT(*) FROM information_schema.columns
                WHERE table_schema = DATABASE() AND table_name = 'demandes' AND column_name = 'demande_principale_id');
SET @sql := IF(@existe = 0,
    'ALTER TABLE demandes
        ADD COLUMN demande_principale_id INT NULL COMMENT ''Demande principale du groupe (signalements regroupés)'' AFTER type_id,
        ADD INDEX idx_demande_principale (demande_principale_id)',
    'SELECT ''colonne demande_principale_id déjà présente'' AS info');
PREPARE etape FROM @sql;
EXECUTE etape;
DEALLOCATE PREPARE etape;

CREATE TABLE IF NOT EXISTS regroupements_refuses (
    demande_a  INT NOT NULL COMMENT 'Plus petit numéro de la paire',
    demande_b  INT NOT NULL COMMENT 'Plus grand numéro de la paire',
    agent_id   INT NULL COMMENT 'Agent qui a refusé le regroupement',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (demande_a, demande_b)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
  COMMENT='Paires de demandes à ne plus proposer au regroupement';

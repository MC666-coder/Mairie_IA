-- =========================================================
-- Migration 017 : RGPD — registre des demandes et anonymisation
-- ---------------------------------------------------------
-- registre_rgpd : le registre des demandes d'exercice des droits
--   (accès / portabilité, effacement), tenu par le référent RGPD.
--   Il ne contient AUCUNE donnée personnelle : seulement l'identifiant
--   du citoyen, le type de demande, son état et les dates.
-- citoyens.anonymise_le : date à laquelle le compte a été anonymisé
--   (le compte est conservé vide pour que les demandes restent liées).
-- Relançable sans risque.
-- =========================================================

CREATE TABLE IF NOT EXISTS registre_rgpd (
    id           INT NOT NULL AUTO_INCREMENT,
    citoyen_id   INT NOT NULL,
    type         ENUM('acces', 'effacement') NOT NULL,
    origine      ENUM('citoyen', 'mairie') NOT NULL,
    statut       ENUM('en_attente', 'traitee', 'refusee') NOT NULL DEFAULT 'en_attente',
    motif        VARCHAR(500) NULL DEFAULT NULL,
    agent_id     INT NULL DEFAULT NULL,
    demandee_le  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    traitee_le   DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_registre_citoyen (citoyen_id),
    KEY idx_registre_statut (statut)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

SET @base = DATABASE();
SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @base AND TABLE_NAME = 'citoyens' AND COLUMN_NAME = 'anonymise_le') = 0,
    'ALTER TABLE citoyens ADD COLUMN anonymise_le DATETIME NULL DEFAULT NULL',
    'DO 0');
PREPARE etape FROM @sql; EXECUTE etape; DEALLOCATE PREPARE etape;

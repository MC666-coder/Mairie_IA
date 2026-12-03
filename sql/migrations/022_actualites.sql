-- =========================================================
-- Migration 022 : actualités gérées depuis le portail agent
-- ---------------------------------------------------------
-- a_la_une     : l'actualité mise en avant en grand en haut de la page
--                Actualités (une seule à la fois ; sinon la plus récente)
-- image_alt    : description de la photo pour les lecteurs d'écran (RGAA)
-- credit_image : auteur ou source de la photo (droit d'auteur)
-- modifie_le / modifie_par : dernière modification (agent)
-- Une actualité « publiée » dont la date de publication est dans le
-- futur est PROGRAMMÉE : elle n'apparaît qu'à cette date.
-- Relançable sans risque (colonnes ajoutées seulement si absentes).
-- =========================================================

SET @base = DATABASE();

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @base AND TABLE_NAME = 'news' AND COLUMN_NAME = 'a_la_une') = 0,
    'ALTER TABLE news ADD COLUMN a_la_une TINYINT(1) NOT NULL DEFAULT 0 AFTER statut',
    'DO 0');
PREPARE etape FROM @sql; EXECUTE etape; DEALLOCATE PREPARE etape;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @base AND TABLE_NAME = 'news' AND COLUMN_NAME = 'image_alt') = 0,
    'ALTER TABLE news ADD COLUMN image_alt VARCHAR(255) NULL DEFAULT NULL AFTER image',
    'DO 0');
PREPARE etape FROM @sql; EXECUTE etape; DEALLOCATE PREPARE etape;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @base AND TABLE_NAME = 'news' AND COLUMN_NAME = 'credit_image') = 0,
    'ALTER TABLE news ADD COLUMN credit_image VARCHAR(255) NULL DEFAULT NULL AFTER image_alt',
    'DO 0');
PREPARE etape FROM @sql; EXECUTE etape; DEALLOCATE PREPARE etape;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @base AND TABLE_NAME = 'news' AND COLUMN_NAME = 'modifie_le') = 0,
    'ALTER TABLE news ADD COLUMN modifie_le DATETIME NULL DEFAULT NULL, ADD COLUMN modifie_par INT NULL DEFAULT NULL',
    'DO 0');
PREPARE etape FROM @sql; EXECUTE etape; DEALLOCATE PREPARE etape;

-- =========================================================
-- Migration 012 : public visé et âges des événements de l'agenda
-- ---------------------------------------------------------
-- public_vise : à qui s'adresse l'événement (badge de couleur sur la
--               page de l'événement). NULL = non précisé.
-- age_min / age_max : tranche d'âge facultative (« 8-14 ans »).
-- Relançable sans risque (colonnes ajoutées seulement si absentes).
-- Les événements « [Démo] » reçoivent un public d'exemple.
-- =========================================================

SET @base = DATABASE();

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @base AND TABLE_NAME = 'evenements' AND COLUMN_NAME = 'public_vise') = 0,
    "ALTER TABLE evenements ADD COLUMN public_vise ENUM('tout_public','enfants','jeunes','familles','adultes','seniors') NULL DEFAULT NULL AFTER lieu",
    'DO 0');
PREPARE etape FROM @sql; EXECUTE etape; DEALLOCATE PREPARE etape;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @base AND TABLE_NAME = 'evenements' AND COLUMN_NAME = 'age_min') = 0,
    'ALTER TABLE evenements ADD COLUMN age_min TINYINT UNSIGNED NULL DEFAULT NULL AFTER public_vise',
    'DO 0');
PREPARE etape FROM @sql; EXECUTE etape; DEALLOCATE PREPARE etape;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @base AND TABLE_NAME = 'evenements' AND COLUMN_NAME = 'age_max') = 0,
    'ALTER TABLE evenements ADD COLUMN age_max TINYINT UNSIGNED NULL DEFAULT NULL AFTER age_min',
    'DO 0');
PREPARE etape FROM @sql; EXECUTE etape; DEALLOCATE PREPARE etape;

-- Exemples sur les événements de démonstration (migration 006)
UPDATE evenements SET public_vise = 'tout_public'                          WHERE titre = '[Démo] Marché de Noël';
UPDATE evenements SET public_vise = 'familles'                             WHERE titre = '[Démo] Concert de l''école de musique';
UPDATE evenements SET public_vise = 'adultes'                              WHERE titre = '[Démo] Atelier compostage';
UPDATE evenements SET public_vise = 'seniors', age_min = 70                WHERE titre = '[Démo] Repas des aînés';
UPDATE evenements SET public_vise = 'jeunes',  age_min = 8, age_max = 14   WHERE titre = '[Démo] Tournoi de football des jeunes';

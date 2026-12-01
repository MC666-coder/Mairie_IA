-- =========================================================
-- Migration 013 : adresse des événements de l'agenda
-- ---------------------------------------------------------
-- lieu    : nom du lieu affiché aux citoyens (« Salle des fêtes »)
-- adresse : numéro et rue, utilisés pour le bouton « Itinéraire »
--           et le fichier « Ajouter à mon agenda » (« 12 rue de la Plage »).
-- Sans adresse, l'itinéraire cherche le nom du lieu (comme avant).
-- Relançable sans risque (colonne ajoutée seulement si absente).
-- =========================================================

SET @base = DATABASE();

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @base AND TABLE_NAME = 'evenements' AND COLUMN_NAME = 'adresse') = 0,
    'ALTER TABLE evenements ADD COLUMN adresse VARCHAR(255) NULL DEFAULT NULL AFTER lieu',
    'DO 0');
PREPARE etape FROM @sql; EXECUTE etape; DEALLOCATE PREPARE etape;

-- =========================================================
-- Migration 023 : notifications au citoyen
-- ---------------------------------------------------------
-- Nouveau type « service » : la demande a été transmise à un autre
-- service. Index pour compter vite les notifications non lues.
-- Créées par Backend/Fonctions/notifications_citoyen.php ;
-- effacées avec le compte (RGPD, rgpd.php) et après 6 mois.
-- Relançable sans risque.
-- =========================================================

ALTER TABLE notifications
    MODIFY COLUMN `type` ENUM('statut', 'message', 'document', 'service') NOT NULL;

SET @base = DATABASE();
SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = @base AND TABLE_NAME = 'notifications' AND INDEX_NAME = 'idx_notifications_lues') = 0,
    'ALTER TABLE notifications ADD INDEX idx_notifications_lues (citoyen_id, lu, created_at)',
    'DO 0');
PREPARE etape FROM @sql; EXECUTE etape; DEALLOCATE PREPARE etape;

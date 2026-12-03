-- =========================================================
-- Migration 024 : envoi de la newsletter par les agents
-- ---------------------------------------------------------
-- newsletter_subscribers :
--   jeton       : clé secrète de l'abonné (lien de confirmation et lien
--                 « Se désinscrire » de chaque lettre) ; créée par le site
--   confirme_le : date à laquelle l'abonné a confirmé son adresse
--                 (double confirmation : seules ces adresses reçoivent
--                 les lettres). Les abonnés déjà inscrits sont considérés
--                 comme confirmés à leur date d'inscription.
-- newsletter_lettres : les lettres rédigées dans le portail agent.
-- Relançable sans risque.
-- =========================================================

SET @base = DATABASE();

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @base AND TABLE_NAME = 'newsletter_subscribers' AND COLUMN_NAME = 'jeton') = 0,
    'ALTER TABLE newsletter_subscribers ADD COLUMN jeton CHAR(64) NULL DEFAULT NULL, ADD UNIQUE KEY uniq_newsletter_jeton (jeton)',
    'DO 0');
PREPARE etape FROM @sql; EXECUTE etape; DEALLOCATE PREPARE etape;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @base AND TABLE_NAME = 'newsletter_subscribers' AND COLUMN_NAME = 'confirme_le') = 0,
    'ALTER TABLE newsletter_subscribers ADD COLUMN confirme_le DATETIME NULL DEFAULT NULL',
    'DO 0');
PREPARE etape FROM @sql; EXECUTE etape; DEALLOCATE PREPARE etape;

-- Inscrits avant la double confirmation : gardés, considérés comme confirmés
-- (une seule fois : la colonne vient d'être créée, aucune adresse n'est encore « à confirmer »)
UPDATE newsletter_subscribers SET confirme_le = COALESCE(created_at, NOW())
WHERE confirme_le IS NULL AND jeton IS NULL;

CREATE TABLE IF NOT EXISTS `newsletter_lettres` (
  `id` int NOT NULL AUTO_INCREMENT,
  `sujet` varchar(150) NOT NULL,
  `contenu` text NOT NULL,
  `statut` enum('brouillon','envoi','envoyee') NOT NULL DEFAULT 'brouillon',
  `cree_par` int NOT NULL,
  `cree_le` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `modifie_le` datetime NULL DEFAULT NULL,
  `envoyee_par` int NULL DEFAULT NULL,
  `envoyee_le` datetime NULL DEFAULT NULL,
  `nb_destinataires` int NULL DEFAULT NULL,
  `nb_echecs` int NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_lettres_statut` (`statut`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

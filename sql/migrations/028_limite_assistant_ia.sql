-- =========================================================
-- Migration 028 : limite de messages de l'assistant IA par adresse IP
-- ---------------------------------------------------------
-- L'assistant est maintenant ouvert aux visiteurs non connectés, sur
-- toutes les pages publiques. La limite gardée dans la session ne suffit
-- plus (un robot recommence avec une nouvelle session à chaque message) :
-- chaque message est compté ici, par empreinte de l'adresse IP.
-- RGPD : l'IP n'est jamais enregistrée en clair (SHA-256), aucun contenu
-- de message n'est gardé, les lignes sont effacées après 24 heures.
-- Relançable sans risque.
-- =========================================================

CREATE TABLE IF NOT EXISTS assistant_messages_ip (
    id       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    cle_ip   CHAR(64) NOT NULL COMMENT 'SHA-256 de l''adresse IP',
    cree_le  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_assistant_ip (cle_ip, cree_le),
    KEY idx_assistant_date (cree_le)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

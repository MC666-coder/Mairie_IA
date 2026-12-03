-- =========================================================
-- 021 : tentatives de connexion comptées en base
-- ---------------------------------------------------------
-- Avant : le nombre d'échecs était gardé dans la session ; un robot
-- qui recommençait avec une nouvelle session repartait de zéro.
-- Maintenant : Backend/Fonctions/limite_connexion.php compte les
-- échecs par adresse e-mail (empreinte SHA-256, jamais en clair)
-- et par adresse IP, sur 15 minutes. Lignes effacées après 24 h.
-- Rejouable sans risque (IF NOT EXISTS).
-- =========================================================

CREATE TABLE IF NOT EXISTS `tentatives_connexion` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `espace` enum('agent','citoyen') NOT NULL,
  `cle` char(64) NOT NULL COMMENT 'SHA-256 de l''adresse e-mail en minuscules',
  `ip` varchar(45) NOT NULL,
  `cree_le` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tentatives_cle` (`espace`, `cle`, `cree_le`),
  KEY `idx_tentatives_ip` (`espace`, `ip`, `cree_le`),
  KEY `idx_tentatives_date` (`cree_le`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- =========================================================
-- Migration 029 : analyse IA d'une demande (bouton « Analyser cette demande »)
-- ---------------------------------------------------------
-- L'agent clique sur « Analyser cette demande » : le serveur envoie à l'IA
-- la demande MASQUÉE (aucun nom, e-mail, téléphone) et garde ici la fiche
-- proposée (résumé, service, priorité, vigilance, actions), pour que les
-- collègues la voient sans relancer l'IA.
--   analyse_ia     : la fiche, en JSON (texte déjà pseudonymisé)
--   analyse_ia_le  : date de l'analyse
--   analyse_ia_par : agent qui a demandé l'analyse (l'IA propose, l'agent décide)
-- Les colonnes déjà existantes urgence_detectee_ia (priorité haute proposée)
-- et score_confiance_ia (confiance 0-100) sont aussi remplies.
-- Rien n'est supprimé ; relançable sans risque.
-- =========================================================

SET @existe := (SELECT COUNT(*) FROM information_schema.columns
                WHERE table_schema = DATABASE() AND table_name = 'demandes' AND column_name = 'analyse_ia');
SET @sql := IF(@existe = 0,
    'ALTER TABLE demandes
        ADD COLUMN analyse_ia JSON NULL COMMENT ''Fiche d''''analyse proposée par l''''IA (pseudonymisée)'' AFTER score_confiance_ia,
        ADD COLUMN analyse_ia_le DATETIME NULL AFTER analyse_ia,
        ADD COLUMN analyse_ia_par INT NULL COMMENT ''Agent qui a demandé l''''analyse'' AFTER analyse_ia_le',
    'SELECT ''colonnes analyse_ia déjà présentes'' AS info');
PREPARE etape FROM @sql;
EXECUTE etape;
DEALLOCATE PREPARE etape;

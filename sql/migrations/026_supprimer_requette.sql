-- =========================================================
-- Migration 026 : suppression de l'ancienne table `requette`
-- ---------------------------------------------------------
-- Depuis la migration 001, toutes les demandes sont dans `demandes`
-- et plus aucun fichier du site ne lit ni n'écrit `requette`.
--
-- PRUDENCE : la table n'est supprimée QUE si chacune de ses lignes a
-- bien sa copie dans `demandes` (même citoyen, même message, même
-- date). S'il en manque une seule, rien n'est supprimé et la
-- migration l'indique. Relançable sans risque.
-- Les colonnes requette_id de ai_decisions et historique_recherche
-- (anciens liens) sont gardées : elles ne gênent rien.
-- =========================================================

SET @base = DATABASE();
SET @table_existe = (SELECT COUNT(*) FROM information_schema.TABLES
                     WHERE TABLE_SCHEMA = @base AND TABLE_NAME = 'requette');

SET @sql = IF(@table_existe = 0,
    'SELECT ''table requette déjà supprimée'' AS info',
    'SELECT COUNT(*) INTO @non_copiees FROM requette r
     WHERE NOT EXISTS (SELECT 1 FROM demandes d
                       WHERE d.citoyen_id <=> r.citoyens_id
                         AND d.message = COALESCE(r.message, '''')
                         AND d.created_at = r.created_at)');
PREPARE etape FROM @sql; EXECUTE etape; DEALLOCATE PREPARE etape;

SET @sql = IF(@table_existe = 0, 'DO 0',
           IF(COALESCE(@non_copiees, 1) = 0,
              'DROP TABLE requette',
              'SELECT CONCAT(@non_copiees, '' ligne(s) de requette sans copie dans demandes : rien n''''est supprimé'') AS attention'));
PREPARE etape FROM @sql; EXECUTE etape; DEALLOCATE PREPARE etape;

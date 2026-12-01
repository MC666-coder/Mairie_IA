-- =========================================================
-- Migration 014 : profils d'accès et fonctions réelles des agents
-- ---------------------------------------------------------
-- agents.niveau_acces devient le PROFIL d'accès (droits dans le portail) :
--   administrateur, direction, responsable, agent, accueil, communication
-- (voir Backend/Middleware/permissions.php).
-- Conversion des anciens niveaux :
--   admin   -> administrateur
--   manager -> responsable
--   agent   -> agent
-- agents.role devient la FONCTION réelle (« Secrétaire de mairie »…) ;
-- les anciennes valeurs « agent » / « responsable » sont remplacées.
-- Relançable sans risque.
-- =========================================================

-- 1) Liste élargie (anciennes + nouvelles valeurs) le temps de convertir
ALTER TABLE agents MODIFY niveau_acces
    ENUM('agent','manager','admin','administrateur','direction','responsable','accueil','communication','elu')
    NOT NULL DEFAULT 'agent';

UPDATE agents SET niveau_acces = 'administrateur' WHERE niveau_acces = 'admin';
UPDATE agents SET niveau_acces = 'responsable'    WHERE niveau_acces = 'manager';

-- 2) Seules les nouvelles valeurs restent autorisées
--    (« elu » vient de la migration 016 : listé ici pour que relancer 014 ne l'efface pas)
ALTER TABLE agents MODIFY niveau_acces
    ENUM('administrateur','direction','responsable','agent','accueil','communication','elu')
    NOT NULL DEFAULT 'agent';

-- 3) Fonctions : anciennes valeurs génériques -> fonction réelle selon le profil
UPDATE agents SET role = CASE niveau_acces
        WHEN 'administrateur' THEN 'Secrétaire de mairie'
        WHEN 'direction'      THEN 'Directeur général des services'
        WHEN 'responsable'    THEN 'Responsable de service'
        WHEN 'accueil'        THEN 'Agent d’accueil'
        WHEN 'communication'  THEN 'Chargé de communication'
        ELSE 'Agent administratif polyvalent'
    END
WHERE role IN ('agent', 'responsable', 'manager', 'admin', '');

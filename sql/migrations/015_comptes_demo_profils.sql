-- =========================================================
-- Migration 015 : un compte de DÉMONSTRATION par profil (fictifs)
-- ---------------------------------------------------------
-- Pour présenter et tester les droits de chaque profil
-- (à lancer APRÈS la migration 014). Mot de passe : DemoAgent2026!
--   demo.direction@exemple.fr      Direction               (DGS)
--   demo.responsable@exemple.fr    Responsable de service  (Urbanisme)
--   demo.instructeur@exemple.fr    Agent                   (Urbanisme)
--   demo.accueil@exemple.fr        Accueil
--   demo.communication@exemple.fr  Communication
-- Le compte administrateur reste demo.agent@exemple.fr (migration 009).
-- Idempotente : crée les comptes qui manquent, sans toucher aux autres.
-- =========================================================

SET @hash = '$2y$10$n06O1591x/DqdWOMeD4HGur2SwFwXJdXj3SYFpq2yu6w1GCsuLKBu';
SET @defaut = (SELECT MIN(id) FROM services);
SET @urbanisme = COALESCE((SELECT id FROM services WHERE nom_service = 'Urbanisme' LIMIT 1), @defaut);
SET @etat_civil = COALESCE((SELECT id FROM services WHERE nom_service = 'État civil' LIMIT 1), @defaut);
SET @communication = COALESCE((SELECT id FROM services WHERE nom_service = 'Communication' LIMIT 1), @defaut);
SET @rh = COALESCE((SELECT id FROM services WHERE nom_service = 'Ressources humaines' LIMIT 1), @defaut);

INSERT INTO agents (nom, prenom, email, mot_de_passe, doit_definir_mot_de_passe,
                    service_id, role, niveau_acces, statut, identifiant_agent)
SELECT * FROM (
    SELECT 'Démo' AS nom, 'Direction' AS prenom, 'demo.direction@exemple.fr' AS email, @hash AS mdp, 0 AS doit,
           @rh AS service, 'Directeur général des services' AS role, 'direction' AS niveau, 'actif' AS statut, 'AGT-DEMO-000002' AS ident
    UNION ALL SELECT 'Démo', 'Responsable', 'demo.responsable@exemple.fr', @hash, 0,
           @urbanisme, 'Responsable de service', 'responsable', 'actif', 'AGT-DEMO-000003'
    UNION ALL SELECT 'Démo', 'Instructeur', 'demo.instructeur@exemple.fr', @hash, 0,
           @urbanisme, 'Agent d’urbanisme', 'agent', 'actif', 'AGT-DEMO-000004'
    UNION ALL SELECT 'Démo', 'Accueil', 'demo.accueil@exemple.fr', @hash, 0,
           @etat_civil, 'Agent d’accueil', 'accueil', 'actif', 'AGT-DEMO-000005'
    UNION ALL SELECT 'Démo', 'Communication', 'demo.communication@exemple.fr', @hash, 0,
           @communication, 'Chargé de communication', 'communication', 'actif', 'AGT-DEMO-000006'
) AS comptes
WHERE NOT EXISTS (SELECT 1 FROM agents a WHERE a.email = comptes.email);

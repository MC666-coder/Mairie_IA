-- =========================================================
-- Migration 016 : profil « Élu (lecture seule) »
-- ---------------------------------------------------------
-- Le maire, les adjoints et les conseillers municipaux suivent
-- l'activité de la mairie (chiffres par service) sans rien modifier
-- ni voir les données des citoyens (voir Backend/Middleware/permissions.php).
-- Ajoute la valeur « elu » au profil et un compte de DÉMONSTRATION :
--   demo.elu@exemple.fr / DemoAgent2026!   (fonction : Maire)
-- À lancer APRÈS la migration 014. Relançable sans risque.
-- =========================================================

ALTER TABLE agents MODIFY niveau_acces
    ENUM('administrateur','direction','responsable','agent','accueil','communication','elu')
    NOT NULL DEFAULT 'agent';

SET @hash = '$2y$10$n06O1591x/DqdWOMeD4HGur2SwFwXJdXj3SYFpq2yu6w1GCsuLKBu';
SET @service = COALESCE((SELECT id FROM services WHERE nom_service = 'Communication' LIMIT 1),
                        (SELECT MIN(id) FROM services));

INSERT INTO agents (nom, prenom, email, mot_de_passe, doit_definir_mot_de_passe,
                    service_id, role, niveau_acces, statut, identifiant_agent)
SELECT 'Démo', 'Élu', 'demo.elu@exemple.fr', @hash, 0,
       @service, 'Maire', 'elu', 'actif', 'AGT-DEMO-000007'
WHERE NOT EXISTS (SELECT 1 FROM agents WHERE email = 'demo.elu@exemple.fr');

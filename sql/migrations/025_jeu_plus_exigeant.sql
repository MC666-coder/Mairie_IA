-- =========================================================
-- Migration 025 : un jeu du patrimoine plus exigeant
-- ---------------------------------------------------------
-- 1. Questions réécrites :
--    - mauvaises réponses crédibles ET nantaises (on ne peut plus
--      éliminer « le château d'Angers » quand on sait qu'on est à Nantes) ;
--    - titres qui ne donnent plus la réponse (« La forteresse des ducs »,
--      « La tour aux biscuits »...) ;
--    - 5 questions sans propositions : réponse à écrire (Jules Verne,
--      passage Pommeraye, Carrier) ou année à trouver (1532, 1598) ;
--    - niveaux recalibrés et parcours du plus facile au plus difficile.
-- 2. enigme_scores.affichee_le : moment où la question a été montrée
--    au joueur, pour le bonus de rapidité calculé par le SERVEUR
--    (Backend/Fonctions/jeu_enigmes.php).
-- Les points déjà gagnés par les joueurs sont gardés.
-- Relançable sans risque (on retrouve chaque question par son titre
-- ancien OU nouveau ; la colonne n'est ajoutée que si elle manque).
-- =========================================================

SET @base = DATABASE();
SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @base AND TABLE_NAME = 'enigme_scores' AND COLUMN_NAME = 'affichee_le') = 0,
    'ALTER TABLE enigme_scores ADD COLUMN affichee_le DATETIME NULL DEFAULT NULL',
    'DO 0');
PREPARE etape FROM @sql; EXECUTE etape; DEALLOCATE PREPARE etape;

-- ---------- Niveau facile : choix multiples, 2 chances ----------
UPDATE enigmes SET titre = 'Un monument du centre historique', ordre = 1, niveau = 'facile',
       question = 'Quel est ce monument du centre historique de Nantes ?',
       choix = '["Le château des ducs de Bretagne", "Le palais Dobrée", "Le manoir de la Touche", "Le château de la Gaudinière"]'
WHERE titre IN ('La forteresse des ducs', 'Un monument du centre historique');

UPDATE enigmes SET ordre = 2, niveau = 'facile',
       choix = '["Les Namnètes", "Les Vénètes", "Les Redones", "Les Andécaves"]'
WHERE titre = 'Les premiers Nantais';

UPDATE enigmes SET ordre = 3, niveau = 'facile',
       choix = '["Le Grand Éléphant", "Le Grand Héron", "L’Araignée géante", "Le Calmar géant"]'
WHERE titre = 'Le géant de l’île';

UPDATE enigmes SET ordre = 4, niveau = 'facile',
       choix = '["Les chantiers navals", "Les conserveries", "Les raffineries de sucre", "Les biscuiteries"]'
WHERE titre = 'L’île aux bateaux';

-- ---------- Niveau moyen ----------
UPDATE enigmes SET ordre = 5, niveau = 'moyen'
WHERE titre = 'Cinq siècles de construction';

UPDATE enigmes SET titre = 'La tour à coupole', ordre = 6, niveau = 'moyen',
       question = 'Cette tour à coupole se dresse près de la gare de Nantes. De quel ancien site est-elle le vestige ?',
       reponse = 'L’usine LU (Lefèvre-Utile)', reponses_acceptees = '',
       choix = '["L’usine LU (Lefèvre-Utile)", "La Biscuiterie nantaise (BN)", "La manufacture des tabacs", "La gare maritime"]'
WHERE titre IN ('La tour aux biscuits', 'La tour à coupole');

-- Réponse à écrire (plus de propositions)
UPDATE enigmes SET ordre = 7, niveau = 'moyen', type = 'texte', choix = NULL,
       question = 'Quel écrivain nantais a imaginé le capitaine Nemo et son sous-marin, le Nautilus ? Écrivez son nom.',
       reponse = 'Jules Verne', reponses_acceptees = 'Verne',
       indice = 'Il est né en 1828 sur l’île Feydeau.'
WHERE titre = 'Le grand écrivain voyageur';

UPDATE enigmes SET ordre = 8, niveau = 'moyen',
       choix = '["La traite des esclaves africains", "Le commerce du sucre des Antilles", "Le commerce des épices", "La pêche à la morue"]'
WHERE titre = 'Un commerce sombre';

UPDATE enigmes SET ordre = 9, niveau = 'moyen',
       choix = '["Des otages fusillés par l’occupant en 1941", "Des résistants déportés en 1943", "Les victimes du bombardement de septembre 1943", "Des marins disparus en mer"]'
WHERE titre = 'Le cours des 50-Otages';

UPDATE enigmes SET ordre = 10, niveau = 'moyen',
       choix = '["Ils ont été comblés pour créer des rues", "Ils ont été couverts par des voies ferrées", "Ils ont été transformés en bassins à flot", "Ils ont été détournés vers la Sèvre"]'
WHERE titre = 'Quand la Loire recule';

-- Année à trouver (« plus ancien / plus récent », 6 essais)
UPDATE enigmes SET ordre = 11, niveau = 'moyen', type = 'date', choix = NULL
WHERE titre = 'L’édit du roi';

-- ---------- Niveau difficile : une seule chance en choix multiples ----------
UPDATE enigmes SET ordre = 12, niveau = 'difficile', type = 'date', choix = NULL
WHERE titre = 'La Bretagne devient française';

UPDATE enigmes SET ordre = 13, niveau = 'difficile', type = 'texte', choix = NULL,
       question = 'Quelle galerie marchande couverte, ouverte en 1843 et bâtie sur trois niveaux, relie la rue Crébillon à la rue de la Fosse ? Écrivez son nom.',
       reponse = 'Le passage Pommeraye', reponses_acceptees = 'Pommeraye|passage Pommeraye'
WHERE titre = 'Une galerie sur trois étages';

UPDATE enigmes SET titre = 'Un bâtiment à colonnes', ordre = 14, niveau = 'difficile',
       choix = '["Le théâtre Graslin", "Le palais de la Bourse", "L’ancien palais de justice", "Le musée d’arts de Nantes"]'
WHERE titre IN ('Le théâtre de la place', 'Un bâtiment à colonnes');

UPDATE enigmes SET ordre = 15, niveau = 'difficile', type = 'texte', choix = NULL,
       question = 'Pendant la Révolution, les « noyades de Nantes » (1793-1794) ont été ordonnées par un représentant en mission. Écrivez son nom.',
       reponse = 'Jean-Baptiste Carrier', reponses_acceptees = 'Carrier'
WHERE titre = 'La Terreur à Nantes';

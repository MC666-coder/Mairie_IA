-- =========================================================
-- Migration 018 : jeu du patrimoine de Nantes en quiz à choix multiples
-- ---------------------------------------------------------
-- 1) enigmes.choix        : les propositions (JSON, 4 réponses dont la bonne).
--                           Rempli = quiz : on clique sur une proposition,
--                           2 essais, la 2e chance vaut la moitié des points.
--    enigmes.credit_image : auteur et licence de la photo (licences libres
--                           Wikimedia Commons : citer l'auteur est obligatoire).
-- 2) Les 8 énigmes « village de Vendée » de la migration 011 (et les scores
--    qui vont avec) sont remplacées par 8 questions sur Nantes.
-- Photos (dossier Frontend/assets/images/jeu/) : voir credit_image.
-- Relançable sans risque.
-- =========================================================

SET @base = DATABASE();

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @base AND TABLE_NAME = 'enigmes' AND COLUMN_NAME = 'choix') = 0,
    'ALTER TABLE enigmes ADD COLUMN choix TEXT NULL AFTER reponses_acceptees',
    'DO 0');
PREPARE etape FROM @sql; EXECUTE etape; DEALLOCATE PREPARE etape;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @base AND TABLE_NAME = 'enigmes' AND COLUMN_NAME = 'credit_image') = 0,
    'ALTER TABLE enigmes ADD COLUMN credit_image VARCHAR(255) NULL DEFAULT NULL AFTER image',
    'DO 0');
PREPARE etape FROM @sql; EXECUTE etape; DEALLOCATE PREPARE etape;

-- Anciennes énigmes (village de Vendée) et leurs scores
DELETE FROM enigme_scores WHERE enigme_id IN (
    SELECT id FROM (SELECT id FROM enigmes WHERE titre IN (
        'Le géant au bord du chemin', 'Quel est ce monument ?', 'Une date à retrouver', 'Le gardien du village',
        'L’eau et le linge', 'La loi de séparation', 'Le symbole de la République', 'La fin de la Grande Guerre')) AS anciennes);
DELETE FROM enigmes WHERE titre IN (
    'Le géant au bord du chemin', 'Quel est ce monument ?', 'Une date à retrouver', 'Le gardien du village',
    'L’eau et le linge', 'La loi de séparation', 'Le symbole de la République', 'La fin de la Grande Guerre');

-- Les 8 questions sur Nantes (ajoutées seulement si elles n'existent pas encore)
INSERT INTO enigmes (titre, type, lieu, question, image, credit_image, reponse, reponses_acceptees, choix,
                     indice, explication, niveau, ordre, actif)
SELECT * FROM (
    SELECT 'La forteresse des ducs' AS titre, 'photo' AS type, 'Centre historique' AS lieu,
           'Quel est ce monument, au cœur de la ville ?' AS question,
           'nantes-chateau.jpg' AS image, 'Selbymay, CC BY-SA 4.0, via Wikimedia Commons' AS credit_image,
           'Le château des ducs de Bretagne' AS reponse, '' AS reponses_acceptees,
           '["Le château des ducs de Bretagne", "Le château d’Angers", "Le château de Vitré", "Le château de Brest"]' AS choix,
           'Anne de Bretagne y est née en 1477.' AS indice,
           'Le château des ducs de Bretagne a été reconstruit à partir de 1466 par François II, dernier duc de Bretagne, puis par sa fille Anne. Il abrite aujourd’hui le musée d’histoire de Nantes.' AS explication,
           'facile' AS niveau, 1 AS ordre, 1 AS actif
    UNION ALL SELECT 'Le grand écrivain voyageur', 'texte', 'Butte Sainte-Anne',
           'Quel écrivain, auteur de « Vingt mille lieues sous les mers », est né à Nantes en 1828 ?',
           NULL, NULL, 'Jules Verne', '',
           '["Jules Verne", "Victor Hugo", "Alexandre Dumas", "Gustave Flaubert"]',
           'Il a imaginé un sous-marin, le Nautilus.',
           'Jules Verne est né sur l’île Feydeau en 1828. Un musée lui est consacré sur la butte Sainte-Anne, face à la Loire.',
           'facile', 2, 1
    UNION ALL SELECT 'Cinq siècles de construction', 'photo', 'Place Saint-Pierre',
           'Quel édifice reconnaissez-vous sur cette photo ?',
           'nantes-cathedrale.jpg', 'Eusebius, domaine public, via Wikimedia Commons',
           'La cathédrale Saint-Pierre-et-Saint-Paul', '',
           '["La cathédrale Saint-Pierre-et-Saint-Paul", "La basilique Saint-Nicolas", "L’église Sainte-Croix", "L’église Notre-Dame-de-Bon-Port"]',
           'On y trouve le tombeau de François II, le père d’Anne de Bretagne.',
           'Commencée en 1434 et achevée en 1891, la cathédrale a mis plus de 450 ans à être construite. Elle abrite le tombeau de François II et de son épouse.',
           'moyen', 3, 1
    UNION ALL SELECT 'L’édit du roi', 'date', 'Château des ducs de Bretagne',
           'En quelle année le roi Henri IV a-t-il signé l’édit de Nantes ?',
           NULL, NULL, '1598', '',
           '["1598", "1572", "1610", "1685"]',
           'C’est à la toute fin du XVIe siècle.',
           'Signé en 1598, l’édit de Nantes accordait la liberté de culte aux protestants. Louis XIV l’a révoqué en 1685.',
           'moyen', 4, 1
    UNION ALL SELECT 'La tour aux biscuits', 'photo', 'Quai Ferdinand-Favre',
           'Cette tour à coupole, vestige d’une célèbre usine nantaise, se dresse près de la gare. Laquelle est-ce ?',
           'nantes-tour-lu.jpg', 'Patricia Ripnel, CC BY-SA 3.0, via Wikimedia Commons',
           'La tour LU', '',
           '["La tour LU", "La tour de Bretagne", "La tour Pey-Berland", "La tour Solidor"]',
           'Pensez au célèbre « Petit Beurre ».',
           'La tour LU faisait partie de la biscuiterie Lefèvre-Utile, au début du XXe siècle. Restaurée, elle se dresse aujourd’hui à côté du Lieu unique, un centre culturel.',
           'moyen', 5, 1
    UNION ALL SELECT 'Une galerie sur trois étages', 'texte', 'Entre la rue Crébillon et la rue de la Fosse',
           'Quelle galerie marchande couverte, ouverte en 1843 et bâtie sur trois niveaux, est un joyau de Nantes ?',
           NULL, NULL, 'Le passage Pommeraye', '',
           '["Le passage Pommeraye", "La galerie Vivienne", "Le passage des Panoramas", "La galerie Colbert"]',
           'Elle porte le nom du notaire qui l’a fait construire.',
           'Le passage Pommeraye, inauguré en 1843, doit son nom au notaire Louis Pommeraye. Ses escaliers, statues et verrières sont classés monument historique.',
           'moyen', 6, 1
    UNION ALL SELECT 'Le théâtre de la place', 'photo', 'Place Graslin',
           'Quel est ce bâtiment à colonnes, inauguré en 1788 ?',
           'nantes-graslin.jpg', 'Eusebius (recadrage Albertus teolog), CC BY 3.0, via Wikimedia Commons',
           'Le théâtre Graslin', '',
           '["Le théâtre Graslin", "Le Grand-Théâtre de Bordeaux", "L’opéra de Rennes", "Le théâtre du Capitole"]',
           'Il porte le nom du financier qui a aménagé tout le quartier.',
           'Inauguré en 1788, le théâtre Graslin doit son nom à Jean-Joseph-Louis Graslin, qui a fait bâtir le quartier. C’est aujourd’hui l’opéra de Nantes.',
           'difficile', 7, 1
    UNION ALL SELECT 'Le géant de l’île', 'texte', 'Parc des Chantiers, île de Nantes',
           'Quel animal mécanique géant, haut de 12 mètres, promène des passagers sur l’île de Nantes ?',
           NULL, NULL, 'Le Grand Éléphant', '',
           '["Le Grand Éléphant", "La Girafe", "Le Dragon", "La Baleine"]',
           'Il a une trompe qui arrose les passants.',
           'Le Grand Éléphant des Machines de l’île, conçu par François Delarozière et Pierre Orefice, se promène depuis 2007 avec une cinquantaine de passagers.',
           'difficile', 8, 1
) AS nantes
WHERE NOT EXISTS (SELECT 1 FROM enigmes e WHERE e.titre = nantes.titre);

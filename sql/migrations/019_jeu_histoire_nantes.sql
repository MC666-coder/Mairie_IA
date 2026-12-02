-- =========================================================
-- Migration 019 : questions sur l'histoire de Nantes (quiz)
-- ---------------------------------------------------------
-- Ajoute 7 questions d'histoire (des Gaulois aux chantiers navals)
-- aux 8 questions de la migration 018, puis réordonne le parcours
-- pour alterner monuments, personnages et grandes dates.
-- Toutes en quiz à 4 propositions (colonne choix, migration 018).
-- Relançable sans risque (ajout seulement si absentes).
-- =========================================================

INSERT INTO enigmes (titre, type, lieu, question, image, credit_image, reponse, reponses_acceptees, choix,
                     indice, explication, niveau, ordre, actif)
SELECT * FROM (
    SELECT 'Les premiers Nantais' AS titre, 'texte' AS type, 'Histoire : l’Antiquité' AS lieu,
           'Quel peuple gaulois a donné son nom à Nantes ?' AS question,
           NULL AS image, NULL AS credit_image, 'Les Namnètes' AS reponse, '' AS reponses_acceptees,
           '["Les Namnètes", "Les Vénètes", "Les Pictons", "Les Redones"]' AS choix,
           'Leur nom ressemble beaucoup à celui de la ville.' AS indice,
           'Les Namnètes vivaient au bord de la Loire. À l’époque romaine, la ville s’appelait Condevicnum, puis Portus Namnetum : le « port des Namnètes », qui a donné « Nantes ».' AS explication,
           'facile' AS niveau, 0 AS ordre, 1 AS actif
    UNION ALL SELECT 'La Bretagne devient française', 'date', 'Histoire : la Renaissance',
           'En quelle année la Bretagne, et donc Nantes, a-t-elle été unie au royaume de France ?',
           NULL, NULL, '1532', '',
           '["1532", "1491", "1453", "1598"]',
           'C’est sous le règne de François Ier.',
           'En 1532, les États de Bretagne acceptent l’union au royaume de France voulue par François Ier, après les mariages d’Anne de Bretagne avec les rois Charles VIII puis Louis XII.',
           'moyen', 0, 1
    UNION ALL SELECT 'Un commerce sombre', 'texte', 'Histoire : le XVIIIe siècle',
           'Au XVIIIe siècle, Nantes a été le premier port de France pour un commerce aujourd’hui reconnu comme un crime contre l’humanité. Lequel ?',
           NULL, NULL, 'La traite des esclaves africains', '',
           '["La traite des esclaves africains", "Le commerce des épices", "La pêche à la morue", "Le commerce de la soie"]',
           'On l’appelle aussi le « commerce triangulaire ».',
           'Plus de 1 700 expéditions négrières sont parties de Nantes. Le Mémorial de l’abolition de l’esclavage, inauguré en 2012 quai de la Fosse, rend hommage aux victimes de la traite.',
           'moyen', 0, 1
    UNION ALL SELECT 'La Terreur à Nantes', 'texte', 'Histoire : la Révolution',
           'Pendant la Révolution, les « noyades de Nantes » (1793-1794) ont été ordonnées par quel représentant en mission ?',
           NULL, NULL, 'Jean-Baptiste Carrier', '',
           '["Jean-Baptiste Carrier", "Maximilien de Robespierre", "Georges Danton", "Joseph Fouché"]',
           'Il a été rappelé à Paris puis guillotiné en décembre 1794.',
           'Sous la Terreur, Jean-Baptiste Carrier fit noyer des milliers de prisonniers dans la Loire. Jugé pour ces crimes, il fut guillotiné en 1794.',
           'difficile', 0, 1
    UNION ALL SELECT 'Quand la Loire recule', 'texte', 'Histoire : le XXe siècle',
           'Entre 1926 et 1946, plusieurs bras de la Loire et de l’Erdre ont disparu du centre-ville. Qu’en a-t-on fait ?',
           NULL, NULL, 'Ils ont été comblés pour créer des rues', '',
           '["Ils ont été comblés pour créer des rues", "Ils ont été transformés en canaux", "Ils ont été asséchés pour cultiver", "Ils ont été couverts de ponts"]',
           'L’île Feydeau, où est né Jules Verne, n’est plus une île depuis.',
           'Pour assainir la ville et faire passer la circulation, les bras de la Loire et le cours de l’Erdre ont été comblés : le cours des 50-Otages et les rues autour de l’île Feydeau ont pris leur place.',
           'moyen', 0, 1
    UNION ALL SELECT 'Le cours des 50-Otages', 'texte', 'Histoire : la Seconde Guerre mondiale',
           'Que rappelle le nom du cours des 50-Otages, grande avenue du centre de Nantes ?',
           NULL, NULL, 'Des otages fusillés par l’occupant en 1941', '',
           '["Des otages fusillés par l’occupant en 1941", "Une grève ouvrière de 1955", "Un naufrage sur la Loire", "Une épidémie de peste"]',
           'C’était pendant l’Occupation allemande.',
           'En octobre 1941, après l’attentat contre le commandant allemand de Nantes, l’occupant fit fusiller 48 otages à Nantes, Châteaubriant et Paris. L’avenue porte leur nom en mémoire.',
           'moyen', 0, 1
    UNION ALL SELECT 'L’île aux bateaux', 'texte', 'Histoire : le XXe siècle',
           'Quelle activité a fait vivre l’ouest de l’île de Nantes jusqu’en 1987 ?',
           NULL, NULL, 'Les chantiers navals', '',
           '["Les chantiers navals", "Les mines de charbon", "Les filatures de coton", "Les vignobles"]',
           'Les grandes nefs des Machines de l’île sont des bâtiments de cette époque.',
           'Les chantiers navals ont construit des navires à Nantes pendant des siècles. Les derniers, les chantiers Dubigeon, ont fermé en 1987 ; leurs nefs accueillent aujourd’hui les Machines de l’île.',
           'facile', 0, 1
) AS histoire
WHERE NOT EXISTS (SELECT 1 FROM enigmes e WHERE e.titre = histoire.titre);

-- Parcours : monuments, personnages et grandes dates en alternance
UPDATE enigmes SET ordre = CASE titre
        WHEN 'La forteresse des ducs'          THEN 1
        WHEN 'Les premiers Nantais'            THEN 2
        WHEN 'Le grand écrivain voyageur'      THEN 3
        WHEN 'Cinq siècles de construction'    THEN 4
        WHEN 'La Bretagne devient française'   THEN 5
        WHEN 'L’édit du roi'                   THEN 6
        WHEN 'La tour aux biscuits'            THEN 7
        WHEN 'Un commerce sombre'              THEN 8
        WHEN 'Une galerie sur trois étages'    THEN 9
        WHEN 'La Terreur à Nantes'             THEN 10
        WHEN 'Quand la Loire recule'           THEN 11
        WHEN 'Le théâtre de la place'          THEN 12
        WHEN 'Le cours des 50-Otages'          THEN 13
        WHEN 'L’île aux bateaux'               THEN 14
        WHEN 'Le géant de l’île'               THEN 15
        ELSE ordre
    END;

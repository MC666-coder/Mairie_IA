-- =========================================================
-- Migration 027 : fiches de l'IA d'accueil cohérentes avec le site
-- ---------------------------------------------------------
-- Deux fiches de démonstration (migration 003) donnaient d'autres
-- horaires et d'autres numéros que la page Contacts : l'IA citoyen
-- pouvait donc répondre « ouvert le samedi » ou « 01 23 45 67 89 ».
-- Les coordonnées et horaires viennent maintenant d'un seul endroit
-- (Backend/Config/app.php et horaires_mairie.php, lus par la page
-- Contacts ET par l'IA) : les fiches n'en contiennent plus.
-- Relançable sans risque.
-- =========================================================

UPDATE ia_conn_ville
SET contenu = 'La mairie est fermée les jours fériés. Elle est accessible aux personnes à mobilité réduite (entrée de plain-pied). L’adresse, le téléphone et les horaires sont ceux de la page Contacts.'
WHERE titre = '[Démo] Horaires et accès de la mairie';

UPDATE ia_conn_ville
SET contenu = 'La Police municipale gère le stationnement, la tranquillité publique et les objets trouvés. Pour la joindre, appeler l’accueil de la mairie aux heures d’ouverture. En dehors de ces horaires ou en cas d’urgence, composer le 17.'
WHERE titre = '[Démo] Police municipale';

<?php
/* =========================================================
   GUIDE DES DÉMARCHES COURANTES EN MAIRIE (règles nationales)
   ---------------------------------------------------------
   Deuxième source de l'IA d'accueil, après les informations de la
   commune : les règles qui valent dans TOUTES les mairies de France
   (papiers d'identité, état civil, élections, urbanisme…).
   Rédigé à partir de service-public.fr. Les montants et délais sont
   indicatifs : l'IA invite toujours à vérifier sur service-public.fr,
   et les informations de la commune passent avant ce guide.
   À relire une fois par an (réformes, montants des timbres fiscaux).
   ========================================================= */

const DEMARCHES_NATIONALES_MISE_A_JOUR = 'décembre 2026';

const DEMARCHES_NATIONALES = [
    // ---------- Identité ----------
    'Carte d’identité et passeport' =>
        "1) Faire une pré-demande en ligne sur ants.gouv.fr (noter le numéro). 2) Prendre rendez-vous dans une mairie équipée d’une station de recueil : n’importe laquelle, pas forcément celle de son domicile. "
        . "3) Venir en personne avec la pré-demande, une photo d’identité récente aux normes, un justificatif de domicile de moins d’un an et l’ancien titre. Le demandeur revient le chercher en personne. "
        . "Carte d’identité : gratuite (timbre fiscal de 25 € en cas de perte ou de vol). Passeport : timbre fiscal d’environ 86 € pour un adulte, 42 € de 15 à 17 ans, 17 € avant 15 ans. Un mineur vient avec un parent. Délais variables selon les mairies : s’y prendre tôt avant un voyage.",
    'Permis de conduire et carte grise' =>
        "Ces démarches ne se font plus en mairie : uniquement en ligne sur ants.gouv.fr (ou avec l’aide d’un point numérique en préfecture).",

    // ---------- État civil ----------
    'Acte de naissance, de mariage ou de décès' =>
        "Gratuit. Se demande à la mairie où l’événement a eu lieu (naissance, mariage) ; pour un décès, à la mairie du lieu du décès ou du dernier domicile. Demande en ligne possible sur service-public.fr. "
        . "Personne née à l’étranger : Service central d’état civil du ministère des Affaires étrangères (basé à Nantes), demande en ligne sur service-public.fr.",
    'Déclarer une naissance' =>
        "Obligatoire dans les 5 jours qui suivent l’accouchement, à la mairie du lieu de naissance (souvent possible à la maternité). Le livret de famille est remis ou complété à cette occasion. Une reconnaissance avant la naissance peut se faire dans n’importe quelle mairie.",
    'Déclarer un décès' =>
        "Dans les 24 heures (hors week-end et jours fériés) à la mairie du lieu du décès, avec le certificat de décès et une pièce d’identité du défunt. Les pompes funèbres s’en chargent souvent.",
    'Se marier' =>
        "Dossier à déposer à la mairie du domicile ou de la résidence de l’un des futurs époux (ou de l’un de leurs parents). Publication des bans au moins 10 jours avant la cérémonie. 2 à 4 témoins majeurs. La liste des pièces est donnée par la mairie.",
    'PACS' =>
        "Enregistré par l’officier d’état civil de la mairie de la résidence commune, ou par un notaire. Les partenaires viennent ensemble, avec la convention de PACS et les pièces demandées. La dissolution se fait au même endroit.",
    'Changer de prénom' =>
        "Demande à la mairie du lieu de résidence ou du lieu de naissance. L’officier d’état civil peut demander des justificatifs de l’usage du prénom ; il peut saisir le procureur s’il estime la demande contraire à l’intérêt de la personne.",

    // ---------- Citoyenneté ----------
    'Recensement citoyen (16 ans)' =>
        "Obligatoire dans les 3 mois qui suivent les 16 ans, à la mairie du domicile ou en ligne sur service-public.fr. Une attestation est remise : elle est demandée pour les examens et le permis jusqu’à 25 ans. Le recensement inscrit aussi automatiquement sur les listes électorales à 18 ans.",
    'S’inscrire sur les listes électorales' =>
        "En ligne sur service-public.fr ou à la mairie, avec une pièce d’identité et un justificatif de domicile, au plus tard le 6e vendredi avant un scrutin. On peut vérifier son inscription et son bureau de vote en ligne sur service-public.fr.",
    'Voter par procuration' =>
        "Faire la demande sur maprocuration.gouv.fr, puis la faire valider dans un commissariat ou une gendarmerie (ou directement en ligne avec l’identité numérique France Identité). La personne qui vote à votre place peut être inscrite dans une autre commune.",
    'Légaliser une signature' =>
        "À la mairie du domicile, en personne, avec une pièce d’identité et le document à signer devant l’agent. Gratuit. (Les « copies conformes » ne sont plus faites pour les démarches en France.)",
    'Attestation d’accueil (héberger un étranger)' =>
        "Demande à la mairie du lieu d’hébergement, par la personne qui accueille, avec ses justificatifs (identité, domicile, logement). Timbre fiscal d’environ 30 €.",

    // ---------- Urbanisme et logement ----------
    'Travaux : déclaration préalable ou permis de construire' =>
        "Déclaration préalable pour les petits travaux (de 5 à 20 m² créés en général, jusqu’à 40 m² en zone urbaine couverte par un PLU), une clôture, un ravalement, un changement de fenêtres ou de façade selon les règles locales. "
        . "Permis de construire au-delà. Dossier déposé en mairie ou en ligne (guichet numérique de la commune). Délai d’instruction : en général 1 mois pour une déclaration préalable, 2 mois pour un permis de maison individuelle. "
        . "L’autorisation s’affiche sur le terrain pendant toute la durée des travaux. Le plan local d’urbanisme (PLU) fixe les règles de la commune.",
    'Demande de logement social' =>
        "En ligne sur demande-logement-social.gouv.fr ou auprès d’un guichet d’enregistrement (mairie, bailleur). Un numéro unique est attribué ; la demande est à renouveler chaque année.",

    // ---------- Famille, social, vie quotidienne ----------
    'Inscription à l’école (maternelle, élémentaire publique)' =>
        "D’abord à la mairie du domicile (livret de famille ou acte de naissance, justificatif de domicile, carnet de vaccinations), qui indique l’école ; puis admission auprès du directeur de l’école. L’instruction est obligatoire dès 3 ans.",
    'Aides sociales' =>
        "Le centre communal d’action sociale (CCAS) de la mairie accompagne les personnes en difficulté (aides d’urgence, énergie, logement, personnes âgées). Le RSA et les allocations familiales relèvent de la CAF ; la demande de RSA se fait en ligne sur caf.fr.",
    'Concession au cimetière' =>
        "S’achète auprès de la mairie. Durées (temporaire, 15, 30 ou 50 ans, parfois perpétuelle) et tarifs fixés par chaque commune.",
    'Chien dangereux (catégorie 1 ou 2)' =>
        "Le propriétaire doit obtenir un permis de détention auprès de la mairie de son domicile (évaluation comportementale, assurance, attestation d’aptitude).",
    'Objet trouvé ou perdu' =>
        "Se renseigner à la mairie ou à la police municipale. Une pièce d’identité perdue se déclare au moment de la refaire (pré-demande ANTS) ; un vol se déclare à la police ou à la gendarmerie.",
    'Bruit et troubles de voisinage' =>
        "Essayer d’abord le dialogue ou un conciliateur de justice (gratuit). La mairie ou la police municipale peut intervenir ; la nuit ou en cas de danger, appeler le 17.",
    'Occuper la voie publique (déménagement, benne, échafaudage, terrasse)' =>
        "Autorisation à demander à la mairie (ou à la métropole selon les voies) plusieurs jours à l’avance. Les délais et tarifs dépendent de la commune.",
    'Emménager dans la commune' =>
        "Déclarer son changement d’adresse en ligne sur service-public.fr (une seule démarche pour plusieurs organismes), s’inscrire sur les listes électorales, et inscrire les enfants à l’école ou à la cantine.",

    // ---------- Ce qui ne relève pas de la mairie ----------
    'Ce qui ne se fait pas en mairie' =>
        "Impôts : impots.gouv.fr. Allocations familiales, RSA, aides au logement : caf.fr. Emploi : francetravail.fr. Titre de séjour : préfecture, en ligne sur administration-etrangers-en-france.interieur.gouv.fr. Assurance maladie : ameli.fr. Retraite : info-retraite.fr. Justice : tribunal judiciaire ou justice.fr.",
];

/** Le guide en texte, pour le prompt de l'IA. */
function texteDemarchesNationales(): string
{
    $texte = "DÉMARCHES COURANTES EN FRANCE (règles nationales, valables dans toutes les mairies ; montants et délais indicatifs, "
           . "à vérifier sur service-public.fr ; mis à jour : " . DEMARCHES_NATIONALES_MISE_A_JOUR . ")\n";
    foreach (DEMARCHES_NATIONALES as $titre => $contenu) {
        $texte .= "- $titre : $contenu\n";
    }
    return $texte;
}

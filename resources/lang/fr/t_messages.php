<?php

return [
    // ------------------------
    'welcome_message' => [
        'from' => 'OGameX',
        'subject' => 'Bienvenue sur OGameX !',
        'body' => 'Salutations Empereur :player !

Félicitations pour le début de votre illustre carrière. Je serai là pour vous guider lors de vos premiers pas.

Sur la gauche, vous pouvez voir le menu qui vous permet de superviser et de gouverner votre empire galactique.

Vous avez déjà vu la Vue générale. Les ressources et les installations vous permettent de construire des bâtiments pour vous aider à développer votre empire. Commencez par construire une centrale solaire pour récolter de l\'énergie pour vos mines.

Étendez ensuite votre mine de métal et votre mine de cristal pour produire des ressources vitales. Sinon, jetez simplement un coup d\'œil par vous-même. Vous vous sentirez bientôt chez vous, j\'en suis sûr.

Vous trouverez plus d\'aide, de conseils et de tactiques ici :

Chat Discord : Serveur Discord
Forum : Forum OGameX
Support : Support du jeu

Vous ne trouverez les annonces actuelles et les modifications apportées au jeu que sur les forums.

Vous êtes maintenant prêt pour l\'avenir. Bonne chance !

Ce message sera supprimé dans 7 jours.',
    ],

    // ------------------------
    'return_of_fleet_with_resources' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Retour d\'une flotte',
        'body' => 'Votre flotte revient de :from sur :to et a livré ses marchandises :

Métal : :metal
Cristal : :crystal
Deutérium : :deuterium',
    ],

    // ------------------------
    'return_of_fleet' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Retour d\'une flotte',
        'body' => 'Votre flotte revient de :from sur :to.

La flotte ne transporte pas de marchandises.',
    ],

    // ------------------------
    'fleet_deployment_with_resources' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Stationnement d\'une flotte',
        'body' => 'Une de vos flottes venant de :from a atteint :to et a livré ses marchandises :

Métal : :metal
Cristal : :crystal
Deutérium : :deuterium',
    ],

    // ------------------------
    'fleet_deployment' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Stationnement d\'une flotte',
        'body' => 'Une de vos flottes venant de :from a atteint :to. La flotte ne transporte pas de marchandises.',
        ],

    // ------------------------
    'transport_arrived' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Arrivée sur une planète',
        'body' => 'Votre flotte venant de :from atteint :to et livre ses marchandises :
Métal : :metal Cristal : :crystal Deutérium : :deuterium',
        ],

    // ------------------------
    'transport_received' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Flotte entrante',
        'body' => 'Une flotte entrante venant de :from a atteint votre planète :to et a livré ses marchandises :
Métal : :metal Cristal : :crystal Deutérium : :deuterium',
    ],

    // ------------------------
    'acs_defend_arrival_host' => [
        'from' => 'Surveillance spatiale',
        'subject' => 'La flotte fait escale',
        'body' => 'Une flotte est arrivée à :to.',
    ],

    // ------------------------
    'acs_defend_arrival_sender' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'La flotte fait escale',
        'body' => 'Une flotte est arrivée à :to.',
    ],

    // ------------------------
    'colony_established' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Rapport de colonisation',
        'body' => 'La flotte est arrivée aux coordonnées assignées :coordinates, a trouvé une nouvelle planète et commence à la développer immédiatement.',
    ],

    // ------------------------
    'colony_establish_fail_astrophysics' => [
        'from' => 'Colons',
        'subject' => 'Rapport de colonisation',
        'body' => 'La flotte est arrivée aux coordonnées assignées :coordinates et a constaté que la planète est viable pour la colonisation. Peu de temps après avoir commencé à développer la planète, les colons réalisent que leurs connaissances en astrophysique ne sont pas suffisantes pour achever la colonisation.',
    ],

    // ------------------------
    'espionage_report' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Rapport d\'espionnage de :planet',
    ],

    // ------------------------
    'espionage_detected' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Rapport d\'espionnage de la planète :planet',
        'body' => "Une flotte étrangère venant de la planète :planet (:attacker_name) a été aperçue près de votre planète\n:defender\nChances de contre-espionnage : :chance%",
    ],

    // ------------------------
    'battle_report' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Rapport de combat :planet',
    ],

      // ------------------------
    'fleet_lost_contact' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Le contact avec la flotte attaquante a été perdu. :coordinates',
        'body' => '(Cela signifie qu\'elle a été détruite dès le premier tour.)',
    ],

    // ------------------------
    'debris_field_harvest' => [
        'from' => 'Flotte',
        'subject' => 'Rapport d\'exploitation du CDR en :coordinates',
        'body' => 'Vos :ship_name (:ship_amount vaisseaux) ont une capacité totale de :storage_capacity. Aux coordonnées cibles :to, :metal Métal, :crystal Cristal et :deuterium Deutérium flottent dans l\'espace. Vous avez récolté :harvested_metal Métal, :harvested_crystal Cristal et :harvested_deuterium Deutérium.',
    ],

    // ------------------------
    // Expedition generic message parts
    'expedition_resources_captured' => ':resource_type :resource_amount ont été capturés.',
    'expedition_dark_matter_captured' => '(:dark_matter_amount Matière Noire)',
    'expedition_units_captured' => 'Les vaisseaux suivants font désormais partie de la flotte :',

    'expedition_unexplored_statement' => 'Extrait du journal de bord des officiers de communication : il semble que cette partie de l\'univers n\'ait pas encore été explorée.',

    'expedition_depletion' => [
        'logbook_level_0_1' => 'Extrait du journal de bord d\'un officier de communication : Cette partie de l\'univers n\'a apparemment encore jamais été explorée.',
        'logbook_level_0_2' => 'Extrait du journal de bord d\'un officier de communication : C\'est un sentiment assez unique de se savoir le premier à explorer ce coin perdu de la galaxie.',
        'logbook_level_1_1' => 'Extrait du journal de bord d\'un officier de communication : Nous avons découvert de très vieilles traces d\'autres vaisseaux, nous ne sommes donc pas les premiers à venir ici.',
        'logbook_level_1_2' => 'Extrait du journal de bord d\'un officier de communication : Il semble qu\'aucun être humain ne soit venu dans cette partie de la galaxie auparavant.',
        'logbook_level_2_1' => 'Extrait du journal de bord d\'un officier de communication : Nous avons établi un contact radio amical avec d\'autres flottes d\'expédition dans ce secteur.',
        'logbook_level_2_2' => 'Extrait du journal de bord d\'un officier de communication : Nous avons failli entrer en collision avec une autre flotte d\'expédition. Je ne pensais pas qu\'il y avait d\'autres expéditions qui traînaient par ici.',
        'logbook_level_3_1' => 'Extrait du journal de bord d\'un officier de communication : Nous avons trouvé des preuves indiquant la présence de multiples flottes d\'expédition dans la zone. Nous rentrons à la maison.',
    ],

    // Expedition Failed
    'expedition_failed' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Résultat de l\'expédition',
        'body' => [
            '1' => 'En raison d\'une panne dans les ordinateurs centraux du vaisseau amiral, la mission d\'expédition a dû être abandonnée. En raison de ce dysfonctionnement informatique, la flotte rentre les mains vides.',
            '2' => 'Votre expédition a failli s\'écrase dans le champ gravitationnel d\'une étoile à neutrons et a mis du temps à s\'en extirper. Beaucoup de deutérium a été consommé et la flotte rentre sans aucun résultat.',
            '3' => 'Pour des raisons inconnues, le saut de l\'expédition a complètement échoué. Elle a failli atterrir au cœur d\'un soleil. Heureusement, elle a émergé dans un système connu, mais le saut de retour va prendre plus de temps que prévu.',
            '4' => 'Une défaillance du cœur du réacteur du vaisseau amiral a failli détruire toute la flotte d\'expédition. Heureusement, les techniciens ont évité le pire. Les réparations ont pris du temps et ont forcé l\'expédition à rentrer sans avoir atteint son objectif.',
            '5' => 'Un être composé d\'énergie pure est venu à bord et a plongé l\'équipage dans une étrange transe. Lorsqu\'ils sont enfin sortis de cet état hypnotique, l\'expédition a dû être annulée faute de deutérium.',
            '6' => 'Le nouveau module de navigation est encore instable. Le saut a envoyé la flotte dans la mauvaise direction et a consommé tout le carburant. La flotte revient sans propulsion à impulsion, le trajet de retour sera plus long.',
            '7' => 'Votre expédition a fait l\'expérience du vide intersidéral. Il n\'y avait pas le moindre astéroïde ni la moindre particule pour rendre cette expédition intéressante.',
            '8' => 'Nous savons désormais que les anomalies rouges de classe 5 génèrent de massives hallucinations chez l\'équipage. L\'expédition n\'a rien rapporté.',
            '9' => 'Votre expédition a pris de magnifiques photos d\'une supernova. Rien de nouveau n\'a été obtenu, mais il y a de bonnes chances de gagner le concours de la meilleure photo du mois.',
            '10' => 'Votre flotte a suivi de curieux signaux pendant un certain temps. Il s\'agissait en fait d\'une ancienne sonde envoyée il y a des générations. La sonde a été récupérée.',
            '11' => 'Malgré les premiers scans très prometteurs de ce secteur, nous sommes malheureusement revenus les mains vides.',
            '12' => 'Hormis quelques petits animaux domestiques curieux provenant d\'une planète marécageuse inconnue, cette expédition ne rapporte rien de passionnant.',
            '13' => 'Le vaisseau amiral est entré en collision avec un vaisseau inconnu lors du saut. Le vaisseau étranger a explosé et les dégâts sont importants. La flotte doit faire demi-tour après réparations.',
            '14' => 'L\'équipe est tombée sur une étrange colonie abandonnée. Après l\'atterrissage, l\'équipage a souffert d\'une forte fièvre causée par un virus extraterrestre. La mission est annulée et la flotte rentre pour soigner les malades.',
            '15' => 'Un virus informatique a attaqué le système de navigation peu après le départ, faisant voler la flotte en boucle. L\'expédition n\'a pas été couronnée de succès.',
        ],
    ],

    // Gain Resources
    'expedition_gain_resources' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Résultat de l\'expédition',
        'body' => [
            '1' => 'Sur un planétoïde isolé, nous avons trouvé des gisements de ressources faciles d\'accès et en avons extrait avec succès.',
            '2' => 'Votre expédition a découvert un petit astéroïde dont certaines ressources ont pu être extraites.',
            '3' => 'Votre expédition a trouvé un ancien convoi de cargos abandonné et entièrement chargé. Une partie des ressources a pu être sauvée.',
            '4' => 'La flotte d\'expédition rapporte la découverte d\'une épave géante d\'un vaisseau extraterrestre. Ils ont pu le désosser pour en tirer des ressources utiles.',
            '5' => 'Sur une petite lune dotée de sa propre atmosphère, votre expédition a trouvé d\'immenses stocks de ressources brutes.',
            '6' => 'Des ceintures minérales autour d\'une planète inconnue contenaient d\'innombrables ressources. Vos soutes sont pleines !',
            '7' => 'Votre expédition est tombée sur des épaves de vaisseaux d\'une ancienne bataille. Certains composants ont pu être recyclés.',
            '8' => 'Nous avons rencontré un petit convoi de civils manquant désespérément de nourriture et de soins. En échange, nous avons obtenu d\'utiles ressources.',
            '9' => 'L\'expédition a trouvé un planétoïde radioactif. Grâce à des drones automatisés, nous avons pu récolter autant de ressources que possible.',
        ],
    ],

    // Gain Dark Matter
    'expedition_gain_dark_matter' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Résultat de l\'expédition',
        'body' => [
            '1' => 'L\'expédition a suivi d\'étranges signaux jusqu\'à un astéroïde. Dans son cœur, une petite quantité de Matière Noire a été trouvée.',
            '2' => 'L\'expédition a pu capturer et stocker de la Matière Noire.',
            '3' => 'Nous avons rencontré un extraterrestre singulier qui nous a donné un conteneur de Matière Noire en échange de simples calculs mathématiques.',
            '4' => 'Nous avons trouvé les restes d\'un vaisseau extraterrestre contenant un petit réservoir de Matière Noire.',
            '5' => 'Premier contact avec une espèce faite d\'énergie pure se nommant Legorian. Un conteneur de Matière Noire s\'est matérialisé sur le passerelle !',
            '6' => 'Notre expédition a arraisonné un vaisseau fantôme qui transportait une petite quantité de Matière Noire.',
            '7' => 'Expérience unique réussie : l\'équipage a récolté de la Matière Noire à partir d\'une étoile mourante.',
            '8' => 'Découverte d\'une station spatiale rouillée dérivante. De la Matière Noire a été extraite de son réacteur.',
            '9' => 'Phénomène spectaculaire : accumulation spontanée de Matière Noire dans les accumulateurs d\'énergie des boucliers.',
            '10' => 'Une déformation hyperénergétique spontanée a permis à votre expédition de récolter une grande quantité de Matière Noire !',
        ],
    ],

    // Gain Ships
    'expedition_gain_ships' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Résultat de l\'expédition',
        'body' => [
            '1' => 'Découverte d\'une planète dévastée par d\'anciennes guerres. Plusieurs vaisseaux flottant en orbite ont pu être réparés et intégrés à la flotte.',
            '2' => 'Nous avons trouvé une station pirate abandonnée. Des techniciens ont pu remettre en état certains vaisseaux trouvés dans le hangar.',
            '3' => 'Découverte des chantiers spatiaux d\'une colonie disparue. Des vaisseaux intacts ont été remis en service.',
            '4' => 'Nous sommes tombés sur les restes d\'une précédente expédition ! Nos techniciens ont réussi à faire fonctionner à nouveau certains vaisseaux.',
            '5' => 'Découverte d\'un chantier spatial automatique. Certains vaisseaux en cours de production ont été réactivés.',
            '6' => 'Découverte des restes d\'une armada. Nos techniciens se sont immédiatement attaqués aux vaisseaux presque intacts.',
            '7' => 'Sur la planète d\'une civilisation éteinte, une station géante en orbite abritait plusieurs vaisseaux réutilisables.',
            '8' => 'Découverte d\'un cimetière de vaisseaux spatial gigantesque. Plusieurs unités ont été remises en état de marche.',
        ],
    ],

    // Gain Item
    'expedition_gain_item' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Résultat de l\'expédition',
        'body' => [
            '1' => 'Une flotte en fuite a laissé un objet derrière elle pour faire diversion.',
        ],
    ],

    // Failed and Speedup
    'expedition_failed_and_speedup' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Résultat de l\'expédition',
        'body' => [
            '1' => 'Aucune anomalie à déclarer, mais des vents solaires ont accéléré le voyage de retour. La flotte rentre plus tôt que prévu.',
            '2' => 'Le commandant a emprunté un trou de ver instable pour raccourcir le trajet de retour !',
            '3' => 'Un couplage inattendu dans les moteurs a hâté le retour de l\'expédition.',
        ],
    ],

    // Failure and Delay
    'expedition_failed_and_delay' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Résultat de l\'expédition',
        'body' => [
            '1' => 'Traversée d\'un secteur de tempêtes de particules. Les systèmes ont disjoncté et le retour accusera un retard important.',
            '2' => 'Erreur de calcul du navigateur : le saut a manqué sa cible et le retour prendra beaucoup plus de temps.',
            '3' => 'Le vent solaire d\'une géante rouge a gâté le saut de retour. La flotte rentrera avec du retard.',
        ],
    ],

    // Battle
    'expedition_battle' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Résultat de l\'expédition',
        'body' => [
            '1' => 'Des barbares primitifs nous attaquent avec des vaisseaux rudimentaires. Nous répliquons !',
            '2' => 'Nous avons dû affronter quelques pirates peu nombreux.',
            '3' => 'Interception de transmissions de pirates ivres. Attaque imminente !',
            '4' => 'Attaque d\'un groupe de vaisseaux inconnus !',
            '5' => 'Des pirates de l\'espace désespérés ont tenté de capturer notre flotte.',
            '6' => 'Attaque sans sommation de vaisseaux au design exotique !',
            '7' => 'Premier contact hostile avec une espèce inconnue.',
        ],
    ],

    // Battle - Pirates
    'expedition_battle_pirates' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Résultat de l\'expédition',
        'body' => [
            '1' => 'Des barbares primitifs nous attaquent avec des vaisseaux rudimentaires.',
            '2' => 'Combat contre un groupe restreint de pirates.',
            '3' => 'Interception de transmissions de pirates ivres. Attaque imminente !',
            '4' => 'Attaque surprise par un petit groupe de pirates de l\'espace !',
            '5' => 'Des pirates désespérés tentent de capturer notre flotte.',
            '6' => 'Embuscade de pirates sans avertissement !',
            '7' => 'Une flotte disparate de pirates exige un tribut.',
        ],
    ],

    // Battle - Aliens
    'expedition_battle_aliens' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Résultat de l\'expédition',
        'body' => [
            '1' => 'Signaux étranges détectés : des vaisseaux inconnus et hostiles !',
            '2' => 'Une patrouille extraterrestre attaque immédiatement notre flotte !',
            '3' => 'Premier contact très hostile avec une espèce inconnue.',
            '4' => 'Vaisseaux exotiques attaquant sans sommation !',
            '5' => 'Une flotte de guerre extraterrestre a surgi de l\'hyperespace !',
            '6' => 'Rencontre avec une espèce extraterrestre très avancée et belliqueuse.',
            '7' => 'Signatures énergétiques inconnues détectées avant l\'assaut !',
        ],
    ],

    // Loss of Fleet
    'expedition_loss_of_fleet' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Résultat de l\'expédition',
        'body' => [
            '1' => 'La fusion du cœur du vaisseau amiral a provoqué une réaction en chaîne détruisant toute la flotte d\'expédition dans une explosion spectaculaire.',
        ],
    ],

    // Merchant Found
    'expedition_merchant_found' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Résultat de l\'expédition',
        'body' => [
            '1' => 'Contact établi avec une race extraterrestre amicale. Ils envoient un marchand vers vos mondes.',
            '2' => 'Un mystérieux navire marchand s\'est approché et propose ses services de commerce.',
            '3' => 'Rencontre avec un convoi marchand intergalactique. Un commerçant a accepté de visiter votre planète mère.',
        ],
    ],

    // ------------------------
    // Buddy Request Received
    'buddy_request_received' => [
        'from' => 'Amis',
        'subject' => 'Demande d\'ami',
        'body' => 'Vous avez reçu une nouvelle demande d\'ami de :sender_name.<span style="display:none;">:buddy_request_id</span>',
    ],

    // ------------------------
    // Buddy Request Accepted
    'buddy_request_accepted' => [
        'from' => 'Amis',
        'subject' => 'Demande d\'ami acceptée',
        'body' => 'Le joueur :accepter_name vous a ajouté à sa liste d\'amis.',
    ],

    // ------------------------
    // Buddy Removed
    'buddy_removed' => [
        'from' => 'Amis',
        'subject' => 'Suppression d\'une liste d\'amis',
        'body' => 'Le joueur :remover_name vous a retiré de sa liste d\'amis.',
    ],

    // ------------------------
    // Missile Attack Report (Attacker)
    'missile_attack_report' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Attaque de missiles sur :target_coords',
        'body' => 'Vos missiles interplanétaires depuis :origin_planet_name :origin_planet_coords (ID: :origin_planet_id) ont atteint leur cible à :target_planet_name :target_coords (ID: :target_planet_id, Type: :target_type).

Missiles lancés : :missiles_sent
Missiles interceptés : :missiles_intercepted
Missiles ayant touché : :missiles_hit

Défenses détruites : :defenses_destroyed',
    ],

    // ------------------------
    // Missile Defense Report (Defender)
    'missile_defense_report' => [
        'from' => 'Commandement de la défense',
        'subject' => 'Attaque de missiles sur :planet_coords',
        'body' => 'Votre planète :planet_name en :planet_coords (ID: :planet_id) a été attaquée par des missiles interplanétaires lancés par :attacker_name !

Missiles entrants : :missiles_incoming
Missiles interceptés : :missiles_intercepted
Missiles ayant touché : :missiles_hit

Défenses détruites : :defenses_destroyed',
    ],

    // ------------------------
    // Alliance Broadcast
    'alliance_broadcast' => [
        'from' => ':sender_name',
        'subject' => '[:alliance_tag] Message circulaire d\'alliance de :sender_name',
        'body' => ':message',
    ],

    // ------------------------
    // Alliance Application Received
    'alliance_application_received' => [
        'from' => 'Gestion de l\'alliance',
        'subject' => 'Nouvelle candidature d\'alliance',
        'body' => 'Le joueur :applicant_name a postulé dans votre alliance.

Message de candidature :
:application_message',
    ],

    // Planet relocation messages
    'planet_relocation_success' => [
        'from' => 'Gestion des colonies',
        'subject' => 'Le déménagement de :planet_name est un succès',
        'body' => 'La planète :planet_name a été déplacée avec succès des coordonnées [coordinates]:old_coordinates[/coordinates] vers [coordinates]:new_coordinates[/coordinates].',
    ],

    // Fleet union invite
    'fleet_union_invite' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Invitation à une attaque groupée (AGS)',
        'body' => ':sender_name vous a invité à la mission :union_name contre :target_player en [:target_coords], l\'arrivée de la flotte est fixée à :arrival_time.

ATTENTION : L\'heure d\'arrivée peut changer si d\'autres flottes rejoignent le groupe.',
    ],

    // Building upgrade messages
    'Shipyard is being upgraded.' => 'Le chantier spatial est en cours d\'extension.',
    'Nanite Factory is being upgraded.' => 'L\'usine de nanites est en cours d\'extension.',

    // ------------------------
    // Moon destruction messages (attacker)
    'moon_destruction_success' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'La lune :moon_name [:moon_coords] a été détruite !',
        'body' => 'La flotte a atteint la lune de la planète :moon_name [:moon_coords]. Les Étoiles de la Mort tirent avec leur canon à gravitons. De légers séismes secouent la lune. La lune se brise et ses morceaux se dispersent dans l\'espace. La lune est détruite !<br><br>Probabilité de destruction de la lune : :destruction_chance<br>Probabilité de destruction de la flotte : :loss_chance<br><br>Votre flotte retourne vers votre planète.',
    ],

    // ------------------------
    'moon_destruction_failure' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'La destruction de la lune en :moon_coords a échoué',
        'body' => 'La flotte a atteint la lune de la planète :moon_name [:moon_coords]. Les Étoiles de la Mort tirent avec leur canon à gravitons. De légers séismes secouent la lune. Le canon à gravitons ne parvient pas à briser la croûte lunaire. La lune a résisté.<br><br>Probabilité de destruction de la lune : :destruction_chance<br>Probabilité de destruction de la flotte : :loss_chance<br><br>Votre flotte retourne vers votre planète.',
    ],

    // ------------------------
    'moon_destruction_catastrophic' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Perte catastrophique lors de la destruction de la lune en :moon_coords',
        'body' => 'La flotte a atteint la lune de la planète :moon_name [:moon_coords]. Les Étoiles de la Mort tirent avec leur canon à gravitons. De légers séismes secouent la lune. Quelque chose ne va pas. Le canon à gravitons fait vibrer les Étoiles de la Mort. La surcharge détruit vos Étoiles de la Mort qui se brisent en millions de morceaux. Les ondes de choc détruisent l\'intégralité de votre flotte. La lune a résisté et votre flotte est entièrement détruite !<br><br>Probabilité de destruction de la lune : :destruction_chance<br>Probabilité de destruction de la flotte : :loss_chance',
    ],

    // ------------------------
    'moon_destruction_both_destroyed' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Double destruction : la lune :moon_name [:moon_coords] et votre flotte sont détruites !',
        'body' => 'La flotte a atteint la lune de la planète :moon_name [:moon_coords]. Les Étoiles de la Mort tirent avec leur canon à gravitons. De légers séismes secouent la lune. La lune se brise et ses morceaux se dispersent dans l\'espace. La lune est détruite ! Mais le contrecoup du graviton détruit également vos Étoiles de la Mort. Votre flotte est entièrement détruite !<br><br>Probabilité de destruction de la lune : :destruction_chance<br>Probabilité de destruction de la flotte : :loss_chance',
    ],

    // ------------------------
    'moon_destruction_mission_failed' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'La mission de destruction de lune en :coordinates a échoué',
        'body' => 'Aucune lune n\'a été trouvée aux coordonnées cibles :coordinates. La flotte fait demi-tour.',
    ],

    // ------------------------
    // Moon destruction messages (defender)
    'moon_destruction_repelled' => [
        'from' => 'Surveillance spatiale',
        'subject' => 'Tentative de destruction sur la lune :moon_name [:moon_coords] repoussée',
        'body' => ':attacker_name a attaqué votre lune :moon_name en :moon_coords. Votre lune a survécu à l\'attaque !',
    ],

    // ------------------------
    'moon_destroyed' => [
        'from' => 'Surveillance spatiale',
        'subject' => 'La lune :moon_name [:moon_coords] a été détruite !',
        'body' => 'Votre lune :moon_name en :moon_coords a été détruite par une flotte d\'Étoiles de la mort de :attacker_name !',
    ],

    // ------------------------
    // Wreck field repair completed
    'wreck_field_repair_completed' => [
        'from' => 'Message système',
        'subject' => 'Réparation terminée',
        'body' => 'Votre ordre de réparation sur la planète :planet est terminé.
:ship_count vaisseaux ont été remis en service.',
    ],

    // ------------------------
    // Lifeform Discovery Messages
    'lifeform_discovery_artifacts' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Rapport d\'exploration de formes de vie [:coordinates]',
        'body' => [
            1 => 'Vos éclaireurs ont fouillé la planète cible et découvert d\'antiques vestiges d\'une civilisation passée. Les artefacts récupérés ont été sécurisés et mis à disposition de votre empire.',
        ],
    ],
    'lifeform_discovery_artifacts_found' => 'Gain : Vous avez trouvé :amount artefacts.',

    'lifeform_discovery_species_unlocked' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Premier contact avec une forme de vie [:coordinates]',
        'body' => [
            1 => 'Vos explorateurs sont entrés en contact avec des représentants d\'une espèce inconnue. Les informations récoltées permettent désormais à votre empire d\'établir des relations diplomatiques et d\'installer cette forme de vie sur vos planètes.',
        ],
    ],
    'lifeform_discovery_species_unlocked_gain' => 'Espèce débloquée : :species.',

    'lifeform_discovery_xp_gain' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Rencontre d\'une colonie de formes de vie [:coordinates]',
        'body' => [
            1 => 'Vos émissaires ont rencontré une colonie d\'êtres conscients. Ces échanges culturels et technologiques approfondis permettent à vos spécialistes de mieux appréhender leur mode de vie.',
        ],
    ],
    'lifeform_discovery_xp_gain_amount' => 'Gain : +:xp points d\'expérience pour la forme de vie :species.',

    'lifeform_discovery_nothing' => [
        'from' => 'Commandement de la flotte',
        'subject' => 'Rapport d\'exploration de formes de vie [:coordinates]',
        'body' => [
            1 => 'La sonde a scanné méthodiquement la surface et l\'orbite des coordonnées indiquées, mais aucune trace de vie intelligente ni vestige technologique n\'a pu être localisé dans ce secteur. La mission s\'est achevée sans résultat.',
        ],
    ],

    // Alliance Diplomacy
    'alliance_diplomacy' => [
        'no_alliance' => 'Vous n\'avez pas d\'alliance.',
        'official_war_reason' => 'Déclaration de guerre officielle.',
        'war_declared_success' => 'Guerre déclarée avec succès !',
        'war_declared_error' => 'Impossible de déclarer la guerre.',
        'ceasefire_requested' => 'Demande de cessez-le-feu transmise.',
        'invalid_operation' => 'Opération invalide.',
        'pact_proposed_success' => 'Proposition de pacte transmise !',
        'pact_proposed_error' => 'Impossible de proposer ce pacte.',
        'pact_accepted_success' => 'Pacte accepté !',
        'beacon_deployed_success' => 'Balise de saut d\'alliance déployée !',
    ],

    // Alliance Notifications
    'alliance_application_accepted' => [
        'from' => 'Alliance',
        'subject' => 'Candidature acceptée',
        'body' => 'Votre candidature pour l\'alliance [:alliance_tag] :alliance_name a été acceptée. Bienvenue dans l\'alliance !',
    ],
    'alliance_application_rejected' => [
        'from' => 'Alliance',
        'subject' => 'Candidature rejetée',
        'body' => 'Votre candidature pour l\'alliance [:alliance_tag] :alliance_name a été rejetée.',
    ],
    'alliance_disbanded' => [
        'from' => 'Alliance',
        'subject' => 'Alliance dissoute',
        'body' => 'L\'alliance [:alliance_tag] :alliance_name a été dissoute par son fondateur.',
    ],
    'alliance_member_joined' => [
        'from' => 'Alliance',
        'subject' => 'Nouveau membre de l\'alliance',
        'body' => ':member_name a rejoint l\'alliance.',
    ],
    'alliance_member_kicked' => [
        'from' => 'Alliance',
        'subject' => 'Exclusion de l\'alliance',
        'body' => 'Vous avez été exclu de l\'alliance [:alliance_tag] :alliance_name.',
    ],
    'alliance_member_left' => [
        'from' => 'Alliance',
        'subject' => 'Départ d\'un membre de l\'alliance',
        'body' => ':member_name a quitté l\'alliance.',
    ],
    'alliance_rank_assigned' => [
        'from' => 'Alliance',
        'subject' => 'Nouveau rang assigné',
        'body' => 'Le rang suivant vous a été assigné : :rank_name.',
    ],
    'universe_broadcast' => [
        'from' => 'Administration (:sender_name)',
        'subject' => ':subject',
        'body' => ':message',
    ],
];

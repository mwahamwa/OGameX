<?php

return [
    'metal_mine' => [
        'title'            => 'Mine de métal',
        'description'      => 'Principale ressource dans la construction de bâtiments et de vaisseaux.',
        'description_long' => 'Principale ressource pour la construction de bâtiments et de vaisseaux. Le métal est la matière première la moins chère, mais c\'est la plus importante. La production du métal consomme moins d\'énergie que la production des autres ressources. Plus les mines sont développées, plus elles sont profondes. Les réserves minérales sont situées en profondeur sur la majorité des planètes. Les mines les plus profondes permettent d\'extraire plus de métal, ce qui augment leur rendement. Cependant, les mines les plus développées consomment aussi plus d\'énergie.',
    ],

    'crystal_mine' => [
        'title'            => 'Mine de cristal',
        'description'      => 'Principale ressource pour les installations électroniques et pour les alliages.',
        'description_long' => 'Le cristal est la principale ressource pour l\'électronique et pour les alliages et son exploitation consomme environ une fois et demi plus d\'énergie que celle du métal, le cristal est donc plus précieux. Tous les vaisseaux et bâtiments ont besoin de cristal. Malheureusement, la plupart des cristaux nécessaires pour la construction de vaisseaux sont très rares et se trouvent en grande profondeur, comme le métal. La production augmente avec le développement des mines car on atteint des gisement plus grands et plus purs.',
    ],

    'deuterium_synthesizer' => [
        'title'            => 'Synthétiseur de deutérium',
        'description'      => 'Extrait la petite quantité de deutérium de l\'eau d\'une planète.',
        'description_long' => 'Le deutérium est produit à partir d\'hydrogène lourd qu\'on trouve principalement sur les fonds marins. Le développement du bâtiment permet d\'accéder à des réserves de deutérium à de plus grandes profondeurs et de concentrer ce deutérium. Le deutérium sert de carburant pour les vaisseaux et il est nécessaire pour presque toutes les recherches. Il est également utilisé pour l\'observation de galaxies ou les scanners à l\'aide d\'une phalange de capteur.',
    ],

    'solar_plant' => [
        'title'            => 'Centrale électrique solaire',
        'description'      => 'Les centrales électriques solaires transforment les rayons de soleil en énergie. Presque tous les bâtiments ont besoin d\'énergie pour fonctionner.',
        'description_long' => 'Pour assurer l\'alimentation des mines et des synthétiseurs en énergie, des centrales électriques solaires géantes sont nécessaires. Plus ces installations sont développées, plus la surface de la planète est recouverte de cellules photovoltaïques qui transforment les rayons de soleil en énergie électrique. Les centrales électriques solaires sont la base de l\'alimentation énergétique d\'une planète.',
    ],

    'fusion_plant' => [
        'title'            => 'Centrale électrique de fusion',
        'description'      => 'La centrale électrique de fusion produit de l\'énergie en fusionnant 2 atomes d\'hydrogène en un atome d\'hélium',
        'description_long' => "Une centrale électrique de fusion (CEF) fonctionne suivant le principe de la fusion sous forte pression et à très haute température de 2 atomes d'hydrogène en un atome d'hélium. Ce procédé produit une quantité incroyable d'énergie en forme de rayonnement, avec 1 gramme d'hydrogène on peut produire 172 MWh d'énergie.\n\nPlus le réacteur est grand, plus les procédés chimiques liés à cette fusion peuvent être optimisés, et plus il produit d'énergie. Le rendement en énergie peut aussi être optimisé par une augmentation du niveau de la technologie énergétique.\n\nLa production en énergie d'une centrale peut être calculée en utilisant la formule suivante :\n\n30*[niveau CEF] * (1,05 + [niveau technologie énergétique] *0,01) ^ [Niveau CEF]",
    ],

    'metal_store' => [
        'title'            => 'Hangar de métal',
        'description'      => 'Hangar pour minerai avant le traitement.',
        'description_long' => "Un hangar géant permet le stockage du minerai extrait. Un hangar plus grand permet de stocker plus de minerai. Quand le hangar est plein, l'extraction de minerai s'arrête.\n\nLe hangar de minerai protège un pourcentage de la production du jour de la mine (max. 10 %).",
    ],

    'crystal_store' => [
        'title'            => 'Hangar de cristal',
        'description'      => 'Hangar pour cristal avant le traitement.',
        'description_long' => "Le cristal qui n'est pas encore traité est stocké dans ces hangars géants. Un hangar plus grand permet de stocker plus de cristaux. Lorsque les hangars sont pleins, l'extraction de cristal est stoppée.\n\nLe hangar de cristal protège un pourcentage de la production du jour de la mine (max. 10 %).",
    ],

    'deuterium_store' => [
        'title'            => 'Réservoir de deutérium',
        'description'      => 'Réservoirs géants pour le stockage de deutérium.',
        'description_long' => "Des réservoirs géants permettent le stockage de deutérium. Ces réservoirs sont généralement situés près d'un port spatial. Un réservoir plus grand permet de stocker plus de deutérium. Lorsque les réservoirs sont pleins, la production de deutérium est stoppée.\n\nLe réservoir de deutérium protège un pourcentage de la production du jour de la mine (max. 10 %).",
    ],

    // -------------------------------------------------------------------------
    // Station / Facilities objects
    // -------------------------------------------------------------------------

    'robot_factory' => [
        'title'            => 'Usine de robots',
        'description'      => 'Les usines de robots produisent des robots ouvriers qui servent à la construction de l\'infrastructure planétaire. Chaque niveau augmente la vitesse de construction des différents bâtiments.',
        'description_long' => 'Les usines de robots produisent des robots ouvriers qui servent à la construction de l\'infrastructure planétaire. Chaque niveau augmente la vitesse de construction des différents bâtiments.',
    ],

    'shipyard' => [
        'title'            => 'Chantier spatial',
        'description'      => 'Le chantier spatial permet de construire les vaisseaux et les installations de défense.',
        'description_long' => 'Le chantier spatial permet de construire les vaisseaux et les installations de défense. Plus le chantier est grand, plus la construction de vaisseaux et des installations de défense est rapide. La construction d\'une usine de nanites permet la production de robots minuscules qui aident les robots ouvriers à travailler plus rapidement.',
    ],

    'research_lab' => [
        'title'            => 'Laboratoire de recherche',
        'description'      => 'Le laboratoire de recherche est nécessaire pour développer de nouvelles technologies.',
        'description_long' => 'Le laboratoire de recherche est nécessaire pour développer de nouvelles technologies. Le niveau du laboratoire détermine la vitesse de la recherche. Pour accélérer la recherche, tous les chercheurs de votre empire sont rassemblés dans le laboratoire de la planète sur laquelle se fait la recherche. Ces chercheurs ne peuvent donc plus faire de recherches sur une autre planète. Dès qu\'une nouvelle technologie est développée, les chercheurs retournent à leurs planètes d\'origine et emmènent le savoir. Par conséquent, toutes les technologies recherchées peuvent être utilisées sur toutes les planètes.',
    ],

    'alliance_depot' => [
        'title'            => 'Dépôt de ravitaillement',
        'description'      => 'Le dépôt de ravitaillement permet le stationnement prolongé de flottes d\'autres membres de l\'alliance ou de flottes de membres de votre liste d\'amis pour augmenter la défense d\'une planète. Les flottes restent en orbite et reçoivent le carburant nécessaire depuis ce dépôt.

Le dépôt de ravitaillement augmente également le nombre maximal de membres du groupe pour... ... pour quoi exactement ?',
        'description_long' => 'Le dépôt de ravitaillement approvisionne en carburant les flottes d\'alliés en orbite qui participent à vos efforts de défense. Chaque niveau de développement du dépôt de ravitaillement permet de livrer une quantité horaire spécifique de deutérium aux vaisseaux en orbite.',
    ],

    'missile_silo' => [
        'title'            => 'Silo de missiles',
        'description'      => 'Les silos de missiles servent à stocker les missiles.',
        'description_long' => 'Les silos de missiles servent à stocker les missiles. Chaque niveau de développement permet le stockage de cinq missiles interplanétaires ou de dix missiles d\'interception. Un missile interplanétaire occupe la place de deux missiles d\'interception. Les types de missiles se combinent à souhait.',
    ],

    'nano_factory' => [
        'title'            => 'Usine de nanites',
        'description'      => 'C\'est le perfectionnement de la technologie de robots. Chaque niveau augmente la vitesse de construction des vaisseaux et des bâtiments.',
        'description_long' => "L'usine de nanites est la quintessence de la technologie robotique. Les nanites sont des unités mécaniques dont les dimensions ne dépassent pas le nanomètre, mais qui sont capables de se mettre en réseaux pour assembler des outils précis en quelques fractions de seconde.\nL'usine de nanites réduit de moitié les temps de construction des bâtiments, des vaisseaux et des installations de défense, à chaque niveau.",
    ],

    'terraformer' => [
        'title'            => 'Terraformeur',
        'description'      => 'Le terraformeur permet d\'agrandir la surface utile des planètes',
        'description_long' => 'Le développement constant des planètes a soulevé rapidement la question des limites de l\'espace vital. Les méthodes de constructions souterraines et en surface se sont avérées insuffisantes. Un petit groupe composé de physiciens et d\'ingénieurs a finalement trouvé la solution : la terraformation.Le terraformeur peut rendre habitable des contrées entières ou même des continents en utilisant de gigantesques quantités d\'énergie. Des nanites spécialement développées, assurant une qualité constante du sol, sont produites continuellement dans ce bâtiment.
Pour chaque niveau de terraformeur, 5 champs peuvent être exploités. Le terraformeur lui-même occupe une case par niveau. Vous obtenez 1 champ bonus pour 2 niveaux de terraformeur.Une fois construit, le terraformeur ne peut plus être détruit.',
    ],

    'space_dock' => [
        'title'            => 'Dock spatial',
        'description'      => 'Réparez les épaves dans le dock spatial.',
        'description_long' => "Le dock spatial permet de réparer les vaisseaux détruits qui ont laissé une épave après un combat. Le temps de réparation est de 12 heures maximum, mais il faut au moins 30 minutes avant que les vaisseaux puissent être remis en service.\n\nVous avez 3 jours après l'apparition d'une épave pour commencer les réparations. Une fois réparés, les vaisseaux doivent être remis en service. Tout type de vaisseau se remettra en service séparément après 3 jours.\nUne épave apparait uniquement suite à la destruction de plus de 150 000 unités.\n\nLe dock spatial étant en orbite, il ne nécessite aucune extension planétaire.",
    ],

    'ship_architect' => [
        'title'            => 'Architecte spatial',
        'description'      => 'L\'atelier de l\'architecte spatial permet de concevoir, personnaliser et fabriquer des prototypes de vaisseaux spatiaux sur mesure.',
        'description_long' => 'L\'Architecte spatial est une installation de pointe dédiée à l\'ingénierie et à l\'optimisation navale. Chaque niveau construit augmente le nombre de plans de conception stockables, alloue un budget technologique supérieur et permet d\'assembler des flottes personnalisées.',
    ],

    'interstellar_anomaly_scanner' => [
        'title'            => 'Scanner d\'anomalies interstellaire',
        'description'      => 'À chaque avancée, le scanner d\'anomalie augmente la production de lithium et le niveau maximum potentiel des anomalies.',
        'description_long' => 'Détecter des anomalies n\'a rien de simple, étant donné que la technologie du scanner a du mal à percevoir les anomalies à distance, mais que les recherches à (relativement) courte portée sont peu efficaces et dangereuses. Avec le scanner d\'anomalies, l\'élite de vos têtes pensantes travaille non seulement à améliorer l\'extraction de lithium, mais aussi à détecter des anomalies toujours plus puissantes.',
    ],

    'lunar_base' => [
        'title'            => 'Base lunaire',
        'description'      => 'La lune n\'ayant pas d\'atmosphère, une base lunaire est requise pour créer un espace habitable.',
        'description_long' => 'Une lune n\'ayant pas d\'atmosphère, une base lunaire est nécessaire pour pouvoir commencer la colonisation. Celle-ci crée une atmosphère, une gravité artificielle et maintient l\'air à une température supportable. Une base plus grande augmente la surface couverte par la biosphère. Pour chaque niveau de base lunaire, trois champs peuvent être exploités. La base elle-même occupe une case par niveau.Une fois construite, la base lunaire ne peut plus être détruite.',
    ],

    'sensor_phalanx' => [
        'title'            => 'Phalange de capteur',
        'description'      => 'Permet de scanner et d\'observer les mouvements de flottes d\'autres empires.',
        'description_long' => 'Des capteurs haute définition scannent le spectre complet des fréquences de tous les rayonnements qui atteignent la phalange. Des ordinateurs de haute performance combinent les données de ces minuscules oscillations énergétiques et de cette façon compilent des informations sur les mouvement de vaisseaux sur des planètes éloignées. Un tel scanner a besoin d\'énergie sous forme de deutérium (5.000 par scan). Pour faire un tel scan il faut se rendre dans le menu galaxie et cliquer sur sa lune puis cliquer sur une planète ennemie à portée = (niv. phalange)^2 - 1',
    ],

    'jump_gate' => [
        'title'            => 'Porte de saut spatial',
        'description'      => 'Émetteurs géants capables de téléporter instantanément des flottes vers une autre porte de saut.',
        'description_long' => 'Les portes de saut spatial sont d\'immenses émetteurs permettant de transporter même les plus grosses flottes à travers la galaxie sans perte de temps, et sans consommer de Deutérium. Cependant, l\'opération dégage énormément de chaleur. Les portes doivent donc refroidir pendant quelques minutes avant de pouvoir être réutilisées. De plus, il est impossible de les utiliser pour envoyer des ressources. Le temps de refroidissement de la porte de saut diminue à chaque niveau de construction, jusqu\'au niveau 9.',
    ],

    // -------------------------------------------------------------------------
    // Research objects
    // -------------------------------------------------------------------------

    'energy_technology' => [
        'title'            => 'Technologie énergétique',
        'description'      => 'Maîtriser les différents types d\'énergie est nécessaire pour de nombreuses technologies.',
        'description_long' => 'La technologie énergétique se concentre surtout sur le développement des réseaux et du stockage d\'énergie. Une telle technologie bien développée permet de stocker plus d\'énergie et de la transporter plus efficacement.',
    ],

    'laser_technology' => [
        'title'            => 'Technologie Laser',
        'description'      => 'La concentration de lumière crée un rayon qui inflige des dégâts importants lorsqu\'il touche un objet.',
        'description_long' => 'Le laser (amplification de la lumière par émission stimulée de radiations) crée un rayon intense et extrêmement énergétique de lumière cohérente. Ces installations servent dans beaucoup de domaines, par exemple pour les ordinateurs optiques ou les armes laser lourdes qui peuvent facilement détruire la protection d\'un vaisseau. La technologie laser est une base importante pour le développement d\'autres technologies d\'armes.',
    ],

    'ion_technology' => [
        'title'            => 'Technologie à ions',
        'description'      => 'En concentrant des ions, certaines pièces d\'artillerie peuvent provoquer des dégâts impressionnants. Celles-ci sont utilisées dans les travaux de démolition de bâtiments, permettant de diminuer leur coût de 4% par niveau.',
        'description_long' => 'Les ions peuvent être canalisés et accélérés, formant ainsi un rayon mortel capable d\'infliger des dégâts impressionnants. Nos scientifiques ont développé une technique permettant de l\'utiliser afin de réduire les coûts de destruction des bâtiments et installations. Pour chaque niveau de recherche, les coûts de démolition baissent de 4%.',
    ],

    'hyperspace_technology' => [
        'title'            => 'Technologie hyperespace',
        'description'      => 'L\'intégration de la 4eme et de la 5eme dimension permet le développement d\'un nouveau genre de propulsion plus puissant et efficace. L\'intégration de la 4e et 5e dimension permet de compacter l\'espace fret de vos vaisseaux pour économiser de la place.',
        'description_long' => 'L\'intégration de la 4eme et 5eme dimension permet le développement d\'un nouveau genre de propulsion plus puissant et efficace. L\'intégration de la 4e et 5e dimension permet de compacter l\'espace fret de vos vaisseaux pour économiser de la place.',
    ],

    'plasma_technology' => [
        'title'            => 'Technologie Plasma',
        'description'      => 'Le développement de la technologie à ions qui accélère du plasma hautement chargé en énergie pouvant faire de terribles dégâts, optimise également la production de métal, de cristal et de deutérium (1%/0,66%/0,33% par niveau).',
        'description_long' => "C'est une avancée dans la technologie à ions qui n'accélère pas d'ions mais du plasma hautement chargé en énergie pouvant être extrêmement dévastateur lorsqu'il touche un objet. Nos scientifiques ont également trouvé le moyen d'utiliser cette technique pour optimiser de façon cruciale la production de métal, de cristal et de deutérium.\n\nLa production de métal augmente de 1 %, la production de cristal de 0,66 % et la production de deutérium de 0,33 % par niveau de développement de la technologie plasma.",
    ],

    'combustion_drive' => [
        'title'            => 'Réacteur à combustion',
        'description'      => 'Le développement de ces réacteurs rend les vaisseaux utilisant cette technologie de propulsion plus rapides mais chaque niveau n\'augmente leur vitesse que de 10 % de la valeur de base.',
        'description_long' => 'Les réacteurs à combustion sont basés sur l\'antique technologie des moteurs à réaction. De la matière à température très élevée est expulsée et propulse le vaisseau dans la direction opposée. La portée de ces réacteurs est assez limitée, mais ils sont bon marché, fiables et n\'ont guère besoin de maintenance. En outre ils ont besoin de moins de place et se trouvent donc souvent sur des vaisseaux de petite taille. Le développement de ces réacteurs rend les vaisseaux utilisant cette technologie de propulsion plus rapides mais chaque niveau n\'augmente leur vitesse que de 10 % de la valeur de base. Les réacteurs à combustion étant la base de l\'astronautique, il est important de les développer le plus tôt possible.',
    ],

    'impulse_drive' => [
        'title'            => 'Réacteur à impulsion',
        'description'      => 'Le réacteur à impulsion est basé sur le principe de réaction. Chaque niveau augmente la vitesse des vaisseaux utilisant cette technologie de 20 % de la valeur de base.',
        'description_long' => "Le réacteur à impulsion se base sur le principe de réaction grâce auquel la masse rejetée n'est qu'un déchet de la fusion d'atomes qui sert à produire l'énergie utilisée par le vaisseau. De la masse supplémentaire peut toutefois être injectée. Le développement de ces réacteurs permet d'augmenter, de 20 % de la valeur de base par niveau, la vitesse des vaisseaux suivants : bombardiers, croiseurs, chasseurs lourds et vaisseaux de colonisation. De plus, le petit transporteur également est équipé de réacteurs à impulsion dès que la recherche atteint le niveau 5. Le recycleur sera équipé d'un réacteur à impulsion dès que le réacteur à impulsion aura atteint le niveau 17.\n\nChaque niveau augmente aussi la portée des missiles interplanétaires.",
    ],

    'hyperspace_drive' => [
        'title'            => 'Propulsion hyperespace',
        'description'      => 'La technologie hyperespace consiste à déformer l\'espace en y intégrant la quatrième et la cinquième dimension. Chaque niveau de cette technologie fera augmenter de 30% la vitesse de base de vos vaisseaux.',
        'description_long' => 'Une déformation de l\'espace autour du vaisseau lui permet de parcourir très rapidement de longues distances. Plus la propulsion hyperespace est développée, plus l\'espace est déformé, ce qui permet d\'augmenter de 30 % par niveau la vitesse des vaisseaux qui en sont équipés (traqueurs, vaisseaux de bataille, destructeurs, étoiles de la mort, éclaireur et faucheur). Dès que la recherche atteint le niveau 8, le bombardier aussi est équipé de la propulsion hyperespace. De plus, dès que la recherche atteint le niveau 15, le recycleur est également équipé de la propulsion hyperespace.',
    ],

    'espionage_technology' => [
        'title'            => 'Technologie Espionnage',
        'description'      => 'Cette technologie permet d\'obtenir des informations sur les autres planètes de l\'univers.',
        'description_long' => "La technique d'espionnage est principalement un développement poussé de la technologie des capteurs. Plus cette technique est développée, plus le joueur peut posséder d'informations sur ce qui ce passe dans son environnement.\nLa différence entre le propre niveau d'espionnage et celui de l'ennemi est l'aspect déterminant du succès d'une sonde. Chaque niveau supplémentaire de technique d'espionnage augmente les détails que vous verrez sur vos rapports et réduit les chances que l'ennemi remarquera votre espionnage. En envoyant une grande quantité de sondes par mission, on augmente non seulement les chances d'un rapport détaillé mais aussi les chances de découverte.\nLa technique d'espionnage améliore aussi la localisation des flottes ennemies. En ce qui concerne la localisation, seul votre niveau est déterminant. Dès le niveau 2, l'affichage d'une attaque comportera le nombre de vaisseaux attaquants. Au niveau 4 vous pourrez identifier les types des vaisseaux attaquants et le nombre total des vaisseaux, au niveau 8 le nombre de vaisseaux de chaque type.\nCette technologie est indispensable lorsque vous planifiez une attaque, car elle permet de voir si la cible a des flottes et/ou des défenses en place.\nCette technique devrait donc être développée très rapidement.",
    ],

    'computer_technology' => [
        'title'            => 'Technologie Ordinateur',
        'description'      => 'Avec l\'augmentation des capacités des ordinateurs, plus de flottes peuvent être commandées. Chaque niveau de technologie ordinateur augmente d\'un le nombre total de flottes commandables.',
        'description_long' => 'La technologie ordinateur permet de développer votre infrastructure informatique, les systèmes devenant plus efficaces et plus performants. La vitesse et la performance de calcul augmentent, permettant de commander plus de flottes à la fois. Chaque niveau de technologie ordinateur augmente d\'un le nombre total de flottes commandables. Un plus grand nombre de flottes vous permet de raider plus et donc de gagner plus de ressources. Naturellement cette technologie sert aussi aux marchands, ceux-ci pouvant gérer plus de flottes marchandes. C\'est pourquoi il est recommandé de continuer de développer cette technologie pendant tout le cours du jeu.',
    ],

    'astrophysics' => [
        'title'            => 'Astrophysique',
        'description'      => 'Les vaisseaux avec un module de recherche peuvent entreprendre des expéditions plus lointaines. Lorsque le niveau de cette technologie augmente de deux, vous pouvez coloniser une planète de plus.',
        'description_long' => 'Des études approfondies en astrophysique permettent la construction de laboratoires pouvant être installés sur vos vaisseaux. Ceux-ci vous permettront de mener des expéditions dans des endroits inexplorés de la galaxie. Les progrès en astrophysique vous permettent aussi de fonder plus de colonies. Chaque fois que vous augmenterez cette technologie de 2 niveaux, vous pourrez coloniser une planète de plus.',
    ],

    'intergalactic_research_network' => [
        'title'            => 'Réseau de recherche intergalactique',
        'description'      => 'Les chercheurs de plusieurs planètes utilisent ce réseau pour communiquer.',
        'description_long' => 'Les chercheurs de plusieurs planètes utilisent ce réseau pour communiquer.Un laboratoire est ajouté au réseau pour chaque niveau de cette technologie. Les laboratoires les plus développés seront connectés entre eux.Le laboratoire connecté doit lui-même posséder le niveau nécessaire pour effectuer cette recherche pour pouvoir participer au réseau. Dans le réseau, les niveaux de développement des laboratoires participants s\'additionnent.',
    ],

    'graviton_technology' => [
        'title'            => 'Technologie Graviton',
        'description'      => 'En propulsant une quantité concentrée de gravitons, il est possible de créer un champ artificiel de gravitation, fonctionnant comme un trou noir. Ce champ écrase tout ce qui se trouve dans son rayon d\'action, pouvant détruire des vaisseaux et même des lunes.',
        'description_long' => 'Un graviton est une particule qui n\'a ni masse ni charge. Elle détermine la force de gravitation. En propulsant une quantité concentrée de gravitons, il est possible de créer un champ artificiel de gravitation, fonctionnant comme un trou noir. Ce champ attire tous les objets environnants possédant une masse, il peut détruire des vaisseaux et même des lunes. Pour produire une quantité suffisante de gravitons, il faut une quantité incommensurable d\'énergie. Sans technologie graviton, il est impossible de construire une étoile de la mort destructive.',
    ],

    'weapon_technology' => [
        'title'            => 'Technologie Armes',
        'description'      => 'La technologie armes rend les systèmes d\'armes plus efficaces. Chaque niveau de technologie armes augmente la puissance des armes des unités par tranche de 10% de la valeur de base.',
        'description_long' => 'La technologie armes se concentre surtout sur la mise au point des systèmes d\'armes déjà existants. Le but principal est d\'approvisionner les systèmes avec plus d\'énergie et de concentrer celle-ci. Ceci rend les systèmes d\'armes plus efficaces et plus destructeurs. Chaque niveau de technologie armes augmente la puissance des armes des unités par tranche de 10% de la valeur de base. La technologie armes est importante pour tenir ses unités compétitives à long terme. Un développement permanent est recommandé.',
    ],

    'shielding_technology' => [
        'title'            => 'Technologie Bouclier',
        'description'      => 'Chaque niveau de la technologie bouclier augmente l\'efficacité des boucliers du vaisseau et des installations de défense de 10% de la valeur de base.',
        'description_long' => 'La technologie de bouclier se concentre surtout sur le développement de nouvelles possibilités d\'approvisionnement des boucliers en énergie et permet donc de les rendre plus efficaces et résistants. Chaque niveau augmente l\'efficacité des boucliers par tranche de 10%.',
    ],

    'armor_technology' => [
        'title'            => 'Technologie Protection des vaisseaux spatiaux',
        'description'      => 'Des alliages spéciaux rendent les vaisseaux spatiaux de plus en plus résistants. L\'efficacité des protections peut être augmentée de 10% par niveau.',
        'description_long' => 'Des alliages spéciaux rendent les vaisseaux spatiaux de plus en plus résistants. Une fois un alliage puissant développé, la structure moléculaire des vaisseaux est transformée par rayonnement et mise au niveau du meilleur alliage. L\'efficacité de la protection augmente de 10% par niveau atteint.',
    ],

    // ---- Civil Ships ----

    'small_cargo' => [
        'title'            => 'Petit transporteur',
        'description'      => 'Le petit transporteur est un vaisseau très maniable et capable de transporter des matières premières sur d\'autres planètes rapidement.',
        'description_long' => 'Les petits transporteurs ont à peu près la même taille que les chasseurs, mais n\'ont pas de propulsion puissante ou d\'armes de bord, leur permettant d\'obtenir plus de capacité de fret. Un transporteur ne devrait qu\'être envoyé en bataille s\'il est soutenu par des vaisseaux de combat. Dès que la recherche atteint le niveau 5, le transporteur est également équipé de réacteurs à impulsion et sa vitesse de base augmente.',
    ],

    'large_cargo' => [
        'title'            => 'Grand transporteur',
        'description'      => 'Le développement du transporteur augmente la capacité de fret et rend le vaisseau plus rapide que le petit transporteur.',
        'description_long' => 'Ce vaisseau n\'a guère d\'armes ou d\'autres technologies à bord. Il est donc préférable de lui fournir une escorte qui lui permet de profiter de toute sa capacité de fret. Avec son réacteur de combustion de haute performance, le grand transporteur sert pour transporter rapidement des ressources entre les planètes et bien sûr il accompagne les flottes durant leurs attaques sur d\'autres planètes pour pouvoir piller le maximum de ressources.',
    ],

    'colony_ship' => [
        'title'            => 'Vaisseau de colonisation',
        'description'      => 'Ce vaisseau vous permet de coloniser de nouvelles planètes.',
        'description_long' => 'Avec ce vaisseau, vous pouvez conquérir de nouvelles planètes - une nécessité pour tout empire en expansion. Lorsque le vaisseau atterri sur une planète inconnue, il se transforme en base. Il produit alors assez de ressources pour assurer le développement de la nouvelle colonie. Le nombre maximal de planètes pouvant être colonisées est déterminé par votre niveau en astrophysique. Par tranche de 2 niveaux dans cette technologie, il vous est possible de coloniser une planète supplémentaire.',
    ],

    'recycler' => [
        'title'            => 'Recycleur',
        'description'      => 'Le recycleur collecte des ressources dans les champs de débris.',
        'description_long' => 'L\'ampleur des batailles spatiales n\'a cessé de décupler. Des milliers de vaisseaux ont été détruits, mais les débris semblaient être perdus pour toujours dans les champs. Les transporteurs normaux ne pouvaient pas s\'approcher des champs sans prendre le risque de subir des dégâts considérables en se heurtant aux morceaux de carcasse.
Une innovation dans le domaine de la technologie des boucliers a permis de résoudre ce problème. Une nouvelle classe de vaisseau comparable aux grands transporteurs a vu le jour, les recycleurs. Grâce à eux, les ressources qui semblaient être perdues ont pu être récupérées et réutilisées. Grâce à leurs nouveaux boucliers, même les débris de petite taille ne sont pas une menace.

Dès que la recherche atteint le niveau 17, le recycleur est équipé du réacteur à impulsion. Dès que la recherche atteint le niveau 15, le recycleur est également équipé de la propulsion hyperespace.',
    ],

    'espionage_probe' => [
        'title'            => 'Sonde d\'espionnage',
        'description'      => 'Les sondes d\'espionnage sont des petits drones manœuvrables qui espionnent les planètes même à grande distance.',
        'description_long' => 'Les sondes d\'espionnage sont des petits drones manœuvrables qui espionnent les planètes même à grande distance. Leurs réacteurs de haute performance leur permettent de parcourir de longues distances en quelques secondes. Dès qu\'elles atteignent l\'orbite d\'une planète, elles s\'y installent et l\'espionnent. Pendant ce temps, l\'ennemi peut facilement les détecter et les attaquer. Étant donné qu\'elles ne disposent pas de blindage, de boucliers ou d\'armes, elles sont une proie facile pour les installations de défense planétaires.',
    ],

    'solar_satellite' => [
        'title'                  => 'Satellite solaire',
        'description'            => 'Les satellites solaires sont des plates-formes couvertes de cellules solaires, qui se trouvent dans une orbite très élevée et stationnaire. Ils collectent la lumière du soleil et la transmettent par laser à la station de base.',
        'description_long'       => 'Les satellites solaires sont positionnés dans une orbite géostationnaire autour d\'une planète. Ils collectent la lumière du soleil et la transmettent grâce à un système de miroirs à la station de base. L\'efficacité des satellites solaires dépend de la lumière du soleil. Naturellement, la quantité d\'énergie est plus grande quand l\'orbite est proche du soleil. Avec leur bon rapport qualité/prix, les satellites solaires sont la solution pour les problèmes d\'énergie de beaucoup de planètes. Attention: Les satellites solaires peuvent être détruits pendant une bataille.',
        'production_description' => 'Un satellite solaire produit :energy énergie sur cette planète.',
    ],

    'crawler' => [
        'title'            => 'Foreuse',
        'description'      => 'Les foreuses augmentent la production de métal, cristal et deutérium sur la planète où elles sont placées respectivement de 0,02 %, 0,02 % et 0,02 % par unité. En tant que collecteur, la production augmente encore plus. Le bonus total maximal dépend du niveau général de vos mines.',
        'description_long' => 'La foreuse est un véhicule de forage permettant d\'augmenter la production des mines et des synthétiseurs. Elle est plus maniable qu\'il n\'y parait mais n\'est pas particulièrement robuste. Chaque foreuse augmente la production de métal de 0,02 %, la production de cristal de 0,02 % et la production de deutérium de 0,02 %. En tant que collecteur, la production augmente encore plus. Le bonus total maximal dépend du niveau général de vos mines.',
    ],

    'pathfinder' => [
        'title'            => 'Éclaireur',
        'description'      => 'Les éclaireurs sont rapides, spacieux et peuvent recycler des champs de débris au cours des expéditions. Par ailleurs, le rendement total augmente également.',
        'description_long' => 'Les éclaireurs sont rapides et spacieux. Ils sont construits de façon à pouvoir accéder à des zones inconnues. Ils permettent de découvrir des champs de débris durant vos expéditions et de les recycler. De plus, ils peuvent trouver des objets au cours des expéditions. Par ailleurs, le rendement total augmente également.',
    ],

    // ---- Military Ships ----

    'light_fighter' => [
        'title'            => 'Chasseur léger',
        'description'      => 'Le chasseur léger est un vaisseau très manœuvrable qui est stationné sur presque toutes les planètes. Il ne coûte pas trop cher, mais la puissance de son bouclier et sa capacité de fret sont très limitées.',
        'description_long' => 'Le chasseur léger est un vaisseau très manœuvrable qui est stationné sur presque toutes les planètes. Il ne coûte pas trop cher, mais la puissance de son bouclier et sa capacité de fret sont très limitées.',
    ],

    'heavy_fighter' => [
        'title'            => 'Chasseur lourd',
        'description'      => 'Cette version améliorée du chasseur léger possède une meilleure protection et une force de frappe plus importante.',
        'description_long' => 'La propulsion conventionnelle n\'était plus suffisante pour les chasseurs lourds. Pour rendre les futurs vaisseaux plus rapides, les ingénieurs eurent recours au réacteur à impulsions. Celui-ci augmente certes les coûts de production, mais élargit les possibilités. L\'arrivée de cette propulsion permet d\'utiliser plus d\'énergie pour les armes et la protection, de plus ces vaisseaux sont produits avec des matériaux d\'une meilleure qualité. Ceci améliore l\'intégrité structurelle et la puissance de tir. Le Chasseur Lourd est donc un vaisseau beaucoup plus menaçant que son petit frère, le chasseur léger. Ces changements font du chasseur lourd la base technologique sur laquelle a été développé le croiseur.',
    ],

    'cruiser' => [
        'title'            => 'Croiseur',
        'description'      => 'Les croiseurs ont une protection presque trois fois plus importante que celle des chasseurs lourds et leur puissance de tir est plus de deux fois plus grande. De plus, ils sont très rapides.',
        'description_long' => 'Le développement des lasers lourds et des canons d\'ions sonnèrent le glas de l\'époque des chasseurs. Malgré de nombreuses modifications, la puissance des armes et de la protection ne purent être assez améliorées pour pouvoir s\'opposer à ces canons de défense. Il fut donc décidé de construire une nouvelle classe de vaisseaux avec plus de protection et une plus grande puissance de feu. Le croiseur était né. Les croiseurs ont une protection quasiment trois fois supérieure à celle des chasseurs lourds et leur puissance de feu est plus que deux fois supérieure. De plus, ils sont très rapides. Il n\'y a pas d\'arme plus puissante contre une défense moyenne. Les croiseurs ont dominé l\'espace pendant presque un siècle. L\'apparition de l\'artillerie électromagnétique et des lanceurs de plasma a mis fin à leur domination. Pourtant ils servent encore souvent dans les batailles contre les unités de chasseurs.',
    ],

    'battle_ship' => [
        'title'            => 'Vaisseau de bataille',
        'description'      => 'Les vaisseaux de bataille jouent un rôle central dans les flottes. Avec leur artillerie lourde, leur vitesse considérable et leur grande capacité de fret, ils sont des adversaires imposant le respect.',
        'description_long' => 'Les vaisseaux de bataille jouent un rôle central dans les flottes. Avec leur artillerie lourde, leur vitesse considérable et leur grande capacité de fret, ils sont des adversaires imposant le respect.',
    ],

    'battlecruiser' => [
        'title'            => 'Traqueur',
        'description'      => 'Le traqueur est spécialisé dans l\'interception de flottes ennemies.',
        'description_long' => 'Ce vaisseau a été conçu pour combattre les grandes flottes ennemies.
Ses armes laser nouvelle génération le rendent capable d\'affronter un grand nombre de vaisseaux en même temps.
À cause de son fuselage étroit et de son armement important, sa capacité de transport de ressources est limitée, mais la consommation de sa propulsion hyperespace est très faible.',
    ],

    'bomber' => [
        'title'            => 'Bombardier',
        'description'      => 'Le bombardier a été développé pour pouvoir détruire les installations de défense des planètes.',
        'description_long' => 'Le bombardier a été développé pour pouvoir détruire les installations de défense des planètes. Grâce à une lunette laser, il peut larguer des bombes de plasma avec une précision chirurgicale sur la surface des planètes et y causer d\'énormes dégâts.Le développement de la propulsion hyperespace au niveau 8 permet d\'équiper le bombardier avec ce type de propulseurs, améliorant alors sensiblement sa vitesse.',
    ],

    'destroyer' => [
        'title'            => 'Destructeur',
        'description'      => 'Le destructeur est le roi des vaisseaux de guerre.',
        'description_long' => 'Le destructeur est le roi des vaisseaux de guerre. Ses tours de guerre avec artillerie ion, plasma et électromagnétique peuvent, grâce à ses systèmes d\'acquisition de cible, toucher des chasseurs rapides avec presque 99% de certitude. Comme ils sont très grands, leur manœuvrabilité est très limitée. Pendant une bataille ils sont donc plus comparables à une station de guerre qu\'à un vaisseau de guerre. Leur consommation de deutérium est aussi grande que leur importance dans une bataille.',
    ],

    'deathstar' => [
        'title'            => 'Étoile de la mort',
        'description'      => 'La puissance de destruction de l\'étoile de la mort est imbattable.',
        'description_long' => 'L\'étoile de la mort est équipée d\'une artillerie géante de gravitons qui permet de détruire des vaisseaux de la taille des destructeurs ou même d\'une lune. Comme cela nécessite une quantité d\'énergie gigantesque, elle se compose presque entièrement de générateurs. Un vaisseau de cette taille et de cette puissance a besoin d\'une gigantesque quantité de ressources et d\'ouvriers qui ne peuvent être fournis que par des empires spatiaux puissants.',
    ],

    'reaper' => [
        'title'            => 'Faucheur',
        'description'      => 'Un vaisseau de la classe du faucheur est un instrument de destruction massive qui peut piller les champ de débris directement après la bataille.',
        'description_long' => 'Le faucheur est le roi des vaisseaux de guerre. Il combine puissance de frappe, boucliers à toute épreuve, rapidité et capacité avec une compétence unique : après une bataille, il recycle immédiatement une partie du champ de débris. Cependant, il ne parvient pas à s\'en charger après un combat contre des aliens ou des pirates.',
    ],

    // ---- Defense ----

    'rocket_launcher' => [
        'title'            => 'Lanceur de missiles',
        'description'      => 'Le lanceur de missiles est une façon simple et bon marché de se défendre.',
        'description_long' => 'Le lanceur de missiles est une façon simple et bon marché de se défendre. Comme il n\'est qu\'une évolution d\'armes balistiques conventionnelles, il n\'a pas besoin de recherche. Ses faibles frais de production permettent de s\'en servir pour la défense contre des petites flottes, par contre au fur et à mesure il perd de son importance. Après il ne sert qu\'à intercepter des missiles. Des rumeurs existent affirmant que les militaires sont en train de développer de nouveaux lanceurs. Les installations de défense sont désactivées dès qu\'elles sont trop endommagées. Après une bataille, jusqu\'à 70% des systèmes endommagés peuvent être réparés.',
    ],

    'light_laser' => [
        'title'            => 'Artillerie laser légère',
        'description'      => 'Le bombardement concentré de photons peut causer des dégâts nettement plus important que les armes balistiques habituelles.',
        'description_long' => 'Pour pouvoir rivaliser avec les développements énormes de la technologie Vaisseaux, les chercheurs ont dû développer un système de défense capable de battre des vaisseaux plus grands et mieux équipés. C\'est ainsi qu\'est né le laser léger. Le bombardement concentré de photons peut causer des dégâts nettement plus importants que les armes balistiques habituelles. De plus, on l\'a aussi équipé d\'un bouclier plus puissant pour pouvoir résister aux nouvelles classes de vaisseaux. Pour garder les frais de production raisonnables, la structure n\'a pas été renforcée. Le laser léger offre une performance importante par rapport à son faible coût et est donc est très intéressant, même pour des civilisations plus développées. Les installations de défense sont désactivées dès qu\'elles sont trop endommagées. Après une bataille, jusqu\'à 70% des systèmes endommagés peuvent être réparés.',
    ],

    'heavy_laser' => [
        'title'            => 'Artillerie laser lourde',
        'description'      => 'L\'artillerie lourde au laser est l\'évolution logique de l\'artillerie légère au laser.',
        'description_long' => 'L\'artillerie lourde au laser est l\'évolution logique de l\'artillerie légère au laser. La structure a été renforcée et améliorée avec de nouveaux matériaux. La structure est donc plus résistante. En même temps, le système d\'énergie et l\'ordinateur de cible ont été aussi améliorés, ce qui permet de concentrer plus d\'énergie sur un objet. Les installations de défense sont désactivées dès qu\'elles sont trop endommagées. Après une bataille jusqu\'à 70% des systèmes endommagés peuvent être réparés.',
    ],

    'gauss_cannon' => [
        'title'            => 'Canon de Gauss',
        'description'      => 'Le canon de Gauss (canon électromagnétique) accélère un projectile pesant des tonnes en consommant une gigantesque quantité d\'énergie.',
        'description_long' => 'À l\'heure de la fusion nucléaire, de la technologie énergétique, des boucliers toujours plus résistants et des avancées en matière de propulsion hyperespace, on a longtemps pensé que la technologie des armes à projectiles était obsolète. Jusqu\'à ce que justement la technologie énergétique, qui l\'avait autrefois supplantée, l\'aide à retrouver sa place. Un canon de Gauss est un grand accélérateur de particules. Il accélère magnétiquement, avec une dépense énergétique gigantesque, des projectiles pesant des tonnes. Leur vitesse initiale fait brûler les impuretés dans l\'air qu\'ils traversent. Le recul impressionnant du canon fait trembler le sol où il est placé. Même les blindages et les boucliers modernes résistent difficilement à ses projectiles, et il n\'est pas rare qu\'ils transpercent leur cible de bout en bout. Les installations de défense se désactivent dès qu\'elles sont trop endommagées. Après un combat, il y a 70 % de chances que les installations endommagées puissent être réparées.',
    ],

    'ion_cannon' => [
        'title'            => 'Artillerie à ions',
        'description'      => 'L\'artillerie à ions lance des vagues d\'ions sur une cible, déstabilisant les boucliers et endommageant l\'électronique.',
        'description_long' => 'Déjà au 20e siècle terrestre, on connaissait la technologie EMP (ElectroMagnetic Pulse), les impulsions électromagnétiques. Elles peuvent créer des tensions électriques de grande amplitude qui déclenchent dans les circuits avoisinants des dysfonctionnements, voir des courts-circuits. 
À l\'époque, les EMP étaient surtout logés dans des missiles ou des bombes, ou le résultat d\'une explosion atomique. Depuis, les EMP ont été améliorés pour rendre les vaisseaux incapables de manœuvrer et pouvoir ainsi en prendre possession. L\'artillerie à ions est la version la plus moderne des EMP. Elle lance une vague d\'ions (des particules chargées électriquement) sur sa cible, déstabilisant les boucliers et l\'électronique dont les systèmes de survie.
Les croiseurs et les destructeurs se servent eux aussi de la technologie ions. Cependant, ces armes ont un coût énergétique très élevé, et dans un combat, il est souvent de mise de détruire sa cible, et pas simplement de la paralyser. Les installations de défense se désactivent dès qu\'elles sont trop endommagées. Après une bataille, il y a jusqu\'à 70% de chance que les installations endommagées puissent être réparées.',
    ],

    'plasma_turret' => [
        'title'            => 'Lanceur de plasma',
        'description'      => 'Les lanceurs de plasma disposent de la puissance d\'une éruption solaire et peuvent donc être plus destructeurs que les destructeurs eux-mêmes.',
        'description_long' => 'Les technologies laser et ions ayant été portées à un niveau de perfection ne permettant plus d\'améliorations significatives, les scientifiques trouvèrent un moyen de rendre les défenses encore plus efficaces : en combinant ces deux technologies. Comme dans le cas de la fusion nucléaire, des particules (généralement de deutérium) sont portées à très hautes températures. La technologie des ions permet de charger électriquement ces particules, de les stabiliser, les confiner et les accélérer. La charge de particules devant être projetées est portée à haute température, ionisée, mise sous pression et catapultée dans l\'espace dans une superbe gerbe de flammes bleues.
Il est probable que l\'équipage du vaisseau ciblé ne soit pas heureux de pouvoir assister à un tel spectacle pyrotechnique.
Le lanceur de plasma est une des armes les plus menaçantes, mais cette technologie a son prix. 
Les installations de défense se désactivent dès qu\'elles sont trop endommagées. Après une bataille, il y a jusqu\'à 70% de chance que les installations endommagées puissent être réparées.',
    ],

    'small_shield_dome' => [
        'title'            => 'Petit bouclier',
        'description'      => 'Le petit bouclier couvre toute une planète avec un champ infranchissable qui peut absorber une quantité énorme d\'énergie.',
        'description_long' => 'Longtemps avant l\'installation des générateurs de bouclier sur des vaisseaux, existaient déjà des générateurs géants sur la surface des planètes. Ceux-ci permettaient de couvrir les planètes avec des champs de force infranchissables qui pouvaient absorber des dégâts énormes avant de s\'effondrer. Des petites flottes d\'attaques échouent souvent contre ces boucliers. Ces boucliers peuvent être améliorés. Après, on peut même construire un grand bouclier qui est encore plus puissant. Pour chaque planète on ne peut construire qu\'un seul bouclier.',
    ],

    'large_shield_dome' => [
        'title'            => 'Grand bouclier',
        'description'      => 'L\'amélioration du petit bouclier peut se servir de nettement plus d\'énergie pour se défendre.',
        'description_long' => 'L\'amélioration du petit bouclier. Il est basé sur la même technologie mais peut se servir de nettement plus d\'énergie pour se défendre.',
    ],

    'anti_ballistic_missile' => [
        'title'            => 'Missile d\'interception',
        'description'      => 'Les missiles d\'interception détruisent les missiles interplanétaires adverses.',
        'description_long' => 'Les missiles d\'interception protègent vos planètes contre les missiles interplanétaires entrant.',
    ],

    'interplanetary_missile' => [
        'title'             => 'Missile interplanétaire',
        'description'       => 'Les missiles interplanétaires détruisent la défense adverse.',
        'description_long'  => 'Les missiles interplanétaires détruisent la défense adverse, mais peuvent cependant être détruits par des missiles d\'interception. Les installations de défense détruites par des missiles interplanétaires ne peuvent pas être réparées.',
        'range_description' => 'Vos missiles interplanétaires ont une portée de :range systèmes.',
    ],

    // ---- Shop Booster Items ----

    'kraken' => [
        'title'       => 'KRAKEN',
        'description' => 'Réduit le temps de construction des bâtiments en cours de :duration.',
    ],

    'detroid' => [
        'title'       => 'DETROID',
        'description' => 'Réduit le temps de construction du chantier spatial en cours de :duration.',
    ],

    'newtron' => [
        'title'       => 'NEWTRON',
        'description' => 'Réduit le temps de recherche en cours de :duration.',
    ],

    'booster_metal' => [
        'title'       => 'Booster Métal',
        'description' => 'Augmente la production de métal de la planète de :percent% pendant :duration.',
    ],

    'booster_crystal' => [
        'title'       => 'Booster Cristal',
        'description' => 'Augmente la production de cristal de la planète de :percent% pendant :duration.',
    ],

    'booster_deuterium' => [
        'title'       => 'Booster Deutérium',
        'description' => 'Augmente la production de deutérium de la planète de :percent% pendant :duration.',
    ],

    'fields_planet' => [
        'title'       => 'Extension Planétaire',
        'description' => 'Ajoute définitivement :amount cases de terrain supplémentaires sur la planète.',
    ],

    'fields_moon' => [
        'title'       => 'Extension Lunaire',
        'description' => 'Ajoute définitivement :amount cases de terrain supplémentaires sur la lune.',
    ],

    'moons' => [
        'title'       => 'M.O.O.N.S.',
        'description' => 'Génère un champ de débris artificiel et tente une création de lune avec 20% de chances.',
    ],

    'pack_metal' => [
        'title'       => 'Pack Métal',
        'description' => 'Remplit instantanément vos hangars de stockage de métal au maximum.',
    ],

    'pack_crystal' => [
        'title'       => 'Pack Cristal',
        'description' => 'Remplit instantanément vos hangars de stockage de cristal au maximum.',
    ],

    'pack_deuterium' => [
        'title'       => 'Pack Deutérium',
        'description' => 'Remplit instantanément vos réservoirs de stockage de deutérium au maximum.',
    ],

    'relocate' => [
        'title'       => 'Déménagement de planète',
        'description' => 'Téléporte la planète vers de nouvelles coordonnées dans la galaxie.',
    ],

    'merchant_call' => [
        'title'       => 'Appel du Marchand',
        'description' => 'Invoque immédiatement le Marchand de ressources avec des taux de change actualisés.',
    ],
];

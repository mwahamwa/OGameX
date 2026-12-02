<?php

return [
    'name' => 'ShipArchitect',

    /*
    |--------------------------------------------------------------------------
    | Chassis Definitions
    |--------------------------------------------------------------------------
    */
    'chassis' => [
        'light' => [
            'name' => 'Châssis Léger (Intercepteur)',
            'description' => 'Coque légère et agile conçue pour les frappes rapides et l\'interception.',
            'base_cost' => ['metal' => 2000, 'crystal' => 1000, 'deuterium' => 0],
            'base_stats' => [
                'attack' => 60,
                'shield' => 20,
                'speed' => 12000,
                'capacity' => 50,
                'fuel_consumption' => 20,
            ],
            'engineering_cost' => 20,
            'image' => 'fighterLight',
        ],
        'medium' => [
            'name' => 'Châssis Moyen (Frégate Polyvalente)',
            'description' => 'Structure robuste offrant un compromis idéal entre armement, défense et manoeuvrabilité.',
            'base_cost' => ['metal' => 8000, 'crystal' => 4000, 'deuterium' => 1000],
            'base_stats' => [
                'attack' => 180,
                'shield' => 80,
                'speed' => 10000,
                'capacity' => 200,
                'fuel_consumption' => 60,
            ],
            'engineering_cost' => 30,
            'image' => 'fighterHeavy',
        ],
        'heavy' => [
            'name' => 'Châssis Lourd (Croiseur d\'Assaut)',
            'description' => 'Vaisseau de combat lourd conçu pour briser les lignes ennemies et encaisser de lourds dégâts.',
            'base_cost' => ['metal' => 25000, 'crystal' => 15000, 'deuterium' => 5000],
            'base_stats' => [
                'attack' => 600,
                'shield' => 300,
                'speed' => 8000,
                'capacity' => 800,
                'fuel_consumption' => 250,
            ],
            'engineering_cost' => 45,
            'image' => 'cruiser',
        ],
        'capital' => [
            'name' => 'Châssis Mastodonte (Cuirassé Amiral)',
            'description' => 'Forteresse spatiale mobile capable de déployer une puissance de feu dévastatrice.',
            'base_cost' => ['metal' => 60000, 'crystal' => 40000, 'deuterium' => 15000],
            'base_stats' => [
                'attack' => 1500,
                'shield' => 800,
                'speed' => 6000,
                'capacity' => 2000,
                'fuel_consumption' => 600,
            ],
            'engineering_cost' => 65,
            'image' => 'battleShip',
        ],
        'cargo' => [
            'name' => 'Châssis Fret (Super-Transporteur)',
            'description' => 'Structure optimisée pour le transport massif de cargaisons et le ravitaillement logistique.',
            'base_cost' => ['metal' => 10000, 'crystal' => 10000, 'deuterium' => 2000],
            'base_stats' => [
                'attack' => 10,
                'shield' => 40,
                'speed' => 7500,
                'capacity' => 40000,
                'fuel_consumption' => 80,
            ],
            'engineering_cost' => 25,
            'image' => 'transporterLarge',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Modular Components (Expanded Tech Catalog)
    |--------------------------------------------------------------------------
    */
    'modules' => [
        'hull' => [
            'standard' => [
                'name' => 'Coque Alliage Standard',
                'description' => 'Blindage standard sans modification particulière.',
                'cost' => ['metal' => 0, 'crystal' => 0, 'deuterium' => 0],
                'stat_modifiers' => ['shield' => 0, 'speed' => 0],
                'engineering_cost' => 0,
            ],
            'titanium' => [
                'name' => 'Blindage Titane Renforcé',
                'description' => 'Épaississement massif de la coque (+35% intégrité, bouclier +25, vitesse -300).',
                'cost' => ['metal' => 4000, 'crystal' => 1000, 'deuterium' => 0],
                'stat_modifiers' => ['shield' => 25, 'speed' => -300],
                'engineering_cost' => 15,
            ],
            'composite' => [
                'name' => 'Alliage Composite Réfractaire',
                'description' => 'Matériaux réfractaires absorbant les tirs d\'énergie (+60 bouclier, coût cristal).',
                'cost' => ['metal' => 2000, 'crystal' => 5000, 'deuterium' => 1000],
                'stat_modifiers' => ['shield' => 60, 'speed' => 0],
                'engineering_cost' => 25,
            ],
            'aerodynamic' => [
                'name' => 'Coque Légère Profileuse',
                'description' => 'Structure allégée pour une vitesse maximale (+1500 vitesse, bouclier -10).',
                'cost' => ['metal' => 1500, 'crystal' => 2000, 'deuterium' => 500],
                'stat_modifiers' => ['shield' => -10, 'speed' => 1500],
                'engineering_cost' => 10,
            ],
            'nanite_hull' => [
                'name' => 'Coque Auto-Régénérante aux Nanites',
                'description' => 'Micro-robots réparant la structure en continu (+80 bouclier, intégrité accrue).',
                'cost' => ['metal' => 6000, 'crystal' => 8000, 'deuterium' => 4000],
                'stat_modifiers' => ['shield' => 80, 'speed' => -200],
                'engineering_cost' => 35,
            ],
            'stealth_armor' => [
                'name' => 'Blindage Furtif Absorbant d\'Ondes',
                'description' => 'Revêtement noir absorbant les rayonnements radar (+800 vitesse, furtivité).',
                'cost' => ['metal' => 5000, 'crystal' => 6000, 'deuterium' => 3000],
                'stat_modifiers' => ['shield' => 20, 'speed' => 800],
                'engineering_cost' => 30,
            ],
            'energy_barrier' => [
                'name' => 'Barrière Déflective Polarisée',
                'description' => 'Dôme énergétique renforcé déviant les tirs lasers et projectiles (+120 bouclier).',
                'cost' => ['metal' => 8000, 'crystal' => 12000, 'deuterium' => 6000],
                'stat_modifiers' => ['shield' => 120, 'speed' => -400],
                'engineering_cost' => 40,
            ],
        ],

        'weapon' => [
            'laser' => [
                'name' => 'Canons Laser Haute Cadence',
                'description' => 'Armement laser équilibré et économique en carburant.',
                'cost' => ['metal' => 2000, 'crystal' => 1500, 'deuterium' => 200],
                'stat_modifiers' => ['attack' => 80],
                'engineering_cost' => 10,
            ],
            'gauss' => [
                'name' => 'Batteries Gauss Magnétiques',
                'description' => 'Projectiles électromagnétiques à haute vélocité perforant les blindages (+180 attaque).',
                'cost' => ['metal' => 6000, 'crystal' => 3000, 'deuterium' => 1000],
                'stat_modifiers' => ['attack' => 180],
                'engineering_cost' => 25,
            ],
            'ion' => [
                'name' => 'Faisceaux à Ions Disruptifs',
                'description' => 'Rayonnement ionisant déstabilisant les boucliers énergétiques et systèmes électroniques.',
                'cost' => ['metal' => 3500, 'crystal' => 6000, 'deuterium' => 2000],
                'stat_modifiers' => ['attack' => 140, 'shield' => 30],
                'engineering_cost' => 30,
            ],
            'plasma' => [
                'name' => 'Torches à Plasma Thermonucléaire',
                'description' => 'Armement lourd projetant du plasma à des millions de degrés (+350 attaque, conso deut accrue).',
                'cost' => ['metal' => 10000, 'crystal' => 8000, 'deuterium' => 4000],
                'stat_modifiers' => ['attack' => 350, 'fuel_consumption' => 80],
                'engineering_cost' => 45,
            ],
            'antimatter_lance' => [
                'name' => 'Lance à Antimatière Destructrice',
                'description' => 'Faisceau d\'antiparticules annihilant la matière au point d\'impact (+650 attaque).',
                'cost' => ['metal' => 20000, 'crystal' => 18000, 'deuterium' => 12000],
                'stat_modifiers' => ['attack' => 650, 'fuel_consumption' => 200],
                'engineering_cost' => 60,
            ],
            'flak_cannons' => [
                'name' => 'Batteries Flak Anti-Nuées',
                'description' => 'Mitraillage de zone saturant l\'espace contre les chasseurs légers (+120 attaque).',
                'cost' => ['metal' => 4000, 'crystal' => 2000, 'deuterium' => 500],
                'stat_modifiers' => ['attack' => 120],
                'engineering_cost' => 20,
            ],
            'emp_pulse' => [
                'name' => 'Émetteur d\'Impulsion IEM Paralysant',
                'description' => 'Onde électromagnétique déchargeant instantanément les boucliers (+100 attaque, +40 bouclier).',
                'cost' => ['metal' => 5000, 'crystal' => 7000, 'deuterium' => 3500],
                'stat_modifiers' => ['attack' => 100, 'shield' => 40],
                'engineering_cost' => 35,
            ],
            'neutron_torpedo' => [
                'name' => 'Torpilles Neutronique à Tête Lourde',
                'description' => 'Projectiles téléguidés à charge de neutrons denses pour le pilonnage lourd (+450 attaque).',
                'cost' => ['metal' => 14000, 'crystal' => 10000, 'deuterium' => 7000],
                'stat_modifiers' => ['attack' => 450, 'fuel_consumption' => 120],
                'engineering_cost' => 50,
            ],
        ],

        'engine' => [
            'combustion' => [
                'name' => 'Réacteurs Chimiques Optimisés (Combustion)',
                'description' => 'Propulsion fiable et économique en deutérium.',
                'cost' => ['metal' => 1000, 'crystal' => 500, 'deuterium' => 100],
                'stat_modifiers' => ['speed' => 500, 'fuel_consumption' => 10],
                'engineering_cost' => 5,
            ],
            'impulse' => [
                'name' => 'Propulseur à Impulsion Magnéto-Plasmique',
                'description' => 'Accélération puissante adaptée aux vaisseaux d\'interception et d\'assaut.',
                'cost' => ['metal' => 3000, 'crystal' => 3000, 'deuterium' => 1500],
                'stat_modifiers' => ['speed' => 2500, 'fuel_consumption' => 50],
                'engineering_cost' => 20,
            ],
            'hyperspace' => [
                'name' => 'Moteur Hyperespace Surcadencé',
                'description' => 'Générateur de saut dimensionnel permettant des vitesses interplanétaires exceptionnelles.',
                'cost' => ['metal' => 6000, 'crystal' => 8000, 'deuterium' => 5000],
                'stat_modifiers' => ['speed' => 6000, 'fuel_consumption' => 150],
                'engineering_cost' => 40,
            ],
            'tachyon_drive' => [
                'name' => 'Moteur à Tachyons Expérimental',
                'description' => 'Propulsion supraluminique poussant les réacteurs à leur limite absolue (+10000 vitesse).',
                'cost' => ['metal' => 12000, 'crystal' => 15000, 'deuterium' => 10000],
                'stat_modifiers' => ['speed' => 10000, 'fuel_consumption' => 300],
                'engineering_cost' => 55,
            ],
            'solar_sail' => [
                'name' => 'Voilure Solaire Silencieuse',
                'description' => 'Collecte photonique passive réduisant la consommation de carburant au minimum (-50 conso).',
                'cost' => ['metal' => 2000, 'crystal' => 4000, 'deuterium' => 500],
                'stat_modifiers' => ['speed' => 1200, 'fuel_consumption' => -50],
                'engineering_cost' => 15,
            ],
            'vectored_thrusters' => [
                'name' => 'Propulseurs Vectoriels Omnidirectionnels',
                'description' => 'Tuyères orientables sur 360° pour des manoeuvres d\'évitement tactiques (+3500 vitesse, +40 bouclier).',
                'cost' => ['metal' => 5000, 'crystal' => 5000, 'deuterium' => 3000],
                'stat_modifiers' => ['speed' => 3500, 'shield' => 40, 'fuel_consumption' => 70],
                'engineering_cost' => 30,
            ],
        ],

        'special' => [
            'none' => [
                'name' => 'Sans Module Spécialisé',
                'description' => 'Configuration standard épurée.',
                'cost' => ['metal' => 0, 'crystal' => 0, 'deuterium' => 0],
                'stat_modifiers' => [],
                'engineering_cost' => 0,
            ],
            'expanded_cargo' => [
                'name' => 'Soutes Compressées Haute Capacité',
                'description' => 'Optimisation du volume interne augmentant la capacité de fret (+1000).',
                'cost' => ['metal' => 2500, 'crystal' => 1500, 'deuterium' => 500],
                'stat_modifiers' => ['capacity' => 1000],
                'engineering_cost' => 15,
            ],
            'mega_cargo_bay' => [
                'name' => 'Baie de Fret Gigawatt',
                'description' => 'Compartiment cargo titanique décuplant la capacité de transport (+5000 fret).',
                'cost' => ['metal' => 8000, 'crystal' => 5000, 'deuterium' => 2000],
                'stat_modifiers' => ['capacity' => 5000, 'speed' => -500],
                'engineering_cost' => 30,
            ],
            'fuel_injectors' => [
                'name' => 'Injecteurs de Deutérium Économiques',
                'description' => 'Système de recirculation de carburant réduisant la consommation de vol (-40 conso).',
                'cost' => ['metal' => 1500, 'crystal' => 2500, 'deuterium' => 1500],
                'stat_modifiers' => ['fuel_consumption' => -40],
                'engineering_cost' => 15,
            ],
            'tactical_sensors' => [
                'name' => 'Matrice de Ciblage & Senseurs Avancés',
                'description' => 'Senseurs haute résolution améliorant la précision et la coordination au combat (+50 att, +20 bouc).',
                'cost' => ['metal' => 3000, 'crystal' => 4000, 'deuterium' => 3000],
                'stat_modifiers' => ['attack' => 50, 'shield' => 20],
                'engineering_cost' => 25,
            ],
            'harvesting_beam' => [
                'name' => 'Rayon de Moissonnage & Recyclage Intégré',
                'description' => 'Tracteur gravitationnel permettant de récolter des champs de débris (+2000 fret).',
                'cost' => ['metal' => 6000, 'crystal' => 7000, 'deuterium' => 4000],
                'stat_modifiers' => ['capacity' => 2000, 'attack' => 20],
                'engineering_cost' => 35,
            ],
            'ecm_jammer' => [
                'name' => 'Brouilleur Tactique de Contre-Mesures ECM',
                'description' => 'Émetteur d\'interférences déviant les tirs de riposte ennemis (+50 bouclier, +500 vitesse).',
                'cost' => ['metal' => 5000, 'crystal' => 6000, 'deuterium' => 5000],
                'stat_modifiers' => ['shield' => 50, 'speed' => 500],
                'engineering_cost' => 30,
            ],
            'fleet_shield_generator' => [
                'name' => 'Générateur de Dôme Énergétique de Flotte',
                'description' => 'Émetteur de champ déflectif lourd protégeant la structure (+100 bouclier).',
                'cost' => ['metal' => 10000, 'crystal' => 15000, 'deuterium' => 8000],
                'stat_modifiers' => ['shield' => 100],
                'engineering_cost' => 45,
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Universal Rapid Fire Targets (Ships & Defenses)
    |--------------------------------------------------------------------------
    */
    'rapidfire_targets' => [
        // Ships (17)
        'light_fighter' => ['name' => 'Chasseur léger', 'base_cost' => 4000, 'type' => 'ship'],
        'heavy_fighter' => ['name' => 'Chasseur lourd', 'base_cost' => 10000, 'type' => 'ship'],
        'cruiser' => ['name' => 'Croiseur', 'base_cost' => 27000, 'type' => 'ship'],
        'battle_ship' => ['name' => 'Vaisseau de bataille', 'base_cost' => 60000, 'type' => 'ship'],
        'battlecruiser' => ['name' => 'Traqueur', 'base_cost' => 70000, 'type' => 'ship'],
        'bomber' => ['name' => 'Bombardier', 'base_cost' => 75000, 'type' => 'ship'],
        'destroyer' => ['name' => 'Destructeur', 'base_cost' => 110000, 'type' => 'ship'],
        'deathstar' => ['name' => 'Étoile de la mort (RIP)', 'base_cost' => 9000000, 'type' => 'ship'],
        'reaper' => ['name' => 'Faucheur', 'base_cost' => 140000, 'type' => 'ship'],
        'pathfinder' => ['name' => 'Éclaireur', 'base_cost' => 23000, 'type' => 'ship'],
        'small_cargo' => ['name' => 'Petit transporteur', 'base_cost' => 4000, 'type' => 'ship'],
        'large_cargo' => ['name' => 'Grand transporteur', 'base_cost' => 12000, 'type' => 'ship'],
        'colony_ship' => ['name' => 'Vaisseau de colonisation', 'base_cost' => 30000, 'type' => 'ship'],
        'recycler' => ['name' => 'Recycleur', 'base_cost' => 16000, 'type' => 'ship'],
        'espionage_probe' => ['name' => 'Sonde d\'espionnage', 'base_cost' => 1000, 'type' => 'ship'],
        'solar_satellite' => ['name' => 'Satellite solaire', 'base_cost' => 2000, 'type' => 'ship'],
        'crawler' => ['name' => 'Foreuse (Crawler)', 'base_cost' => 4000, 'type' => 'ship'],

        // Defenses (8)
        'rocket_launcher' => ['name' => 'Lanceur de missiles', 'base_cost' => 2000, 'type' => 'defense'],
        'light_laser' => ['name' => 'Artillerie laser légère', 'base_cost' => 2000, 'type' => 'defense'],
        'heavy_laser' => ['name' => 'Artillerie laser lourde', 'base_cost' => 8000, 'type' => 'defense'],
        'gauss_cannon' => ['name' => 'Canon de Gauss', 'base_cost' => 35000, 'type' => 'defense'],
        'ion_cannon' => ['name' => 'Artillerie à ions', 'base_cost' => 8000, 'type' => 'defense'],
        'plasma_turret' => ['name' => 'Tourelle plasma', 'base_cost' => 100000, 'type' => 'defense'],
        'small_shield_dome' => ['name' => 'Petit bouclier', 'base_cost' => 20000, 'type' => 'defense'],
        'large_shield_dome' => ['name' => 'Grand bouclier', 'base_cost' => 100000, 'type' => 'defense'],
    ],
];

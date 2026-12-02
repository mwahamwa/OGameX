<?php

return [
    // Space Dock Building
    'space_dock' => [
        'name' => 'Docks spatiaux',
        'description' => 'Les épaves peuvent être réparées dans les docks spatiaux.',
        'description_long' => 'Les docks spatiaux offrent la possibilité de réparer les vaisseaux détruits au combat qui ont laissé des épaves. Le temps de réparation dure au maximum 12 heures, mais il faut au moins 30 minutes avant que les vaisseaux puissent être remis en service.

Puisque les docks spatiaux flottent en orbite, ils ne consomment aucun terrain sur la planète.',
        'requirements' => 'Requis : Chantier spatial niveau 2',
        'field_consumption' => 'Ne consomme pas de terrain (flotte en orbite)',

        // Space Dock Interface
        'wreck_field_section' => 'Champ d\'épaves',
        'no_wreck_field' => 'Aucun champ d\'épaves disponible à cet endroit.',
        'wreck_field_info' => 'Un champ d\'épaves est disponible et contient des vaisseaux pouvant être réparés.',
        'ships_available' => 'Vaisseaux disponibles pour réparation : {count}',
        'repair_capacity' => 'Capacité de réparation basée sur les docks spatiaux niveau {level}',

        // Repair Actions
        'start_repair' => 'Démarrer la réparation du champ d\'épaves',
        'repair_in_progress' => 'Réparations en cours',
        'repair_completed' => 'Réparations terminées',
        'deploy_ships' => 'Déployer les vaisseaux réparés',
        'burn_wreck_field' => 'Brûler le champ d\'épaves',

        // Repair Information
        'repair_time' => 'Temps de réparation estimé : {time}',
        'repair_progress' => 'Progression de la réparation : {progress}%',
        'completion_time' => 'Fin des réparations : {time}',
        'auto_deploy_warning' => 'Les vaisseaux seront automatiquement déployés {hours} heures après la fin des réparations si vous ne les déployez pas manuellement.',

        // Level Effects
        'level_effects' => [
            'repair_speed' => 'Vitesse de réparation augmentée de {bonus}%',
            'capacity_increase' => 'Nombre maximal de vaisseaux réparables augmenté',
        ],

        // Status Messages
        'status' => [
            'no_dock' => 'Docks spatiaux requis pour réparer les champs d\'épaves',
            'level_too_low' => 'Docks spatiaux niveau 1 requis pour réparer les champs d\'épaves',
            'no_wreck_field' => 'Aucun champ d\'épaves disponible',
            'repairing' => 'Réparation du champ d\'épaves en cours',
            'ready_to_deploy' => 'Réparations terminées, vaisseaux prêts au déploiement',
        ],
    ],

    'demolish' => 'Démolir',

    // General Facilities Messages
    'actions' => [
        'build' => 'Construire',
        'upgrade' => 'Améliorer au niveau {level}',
        'downgrade' => 'Rétrograder au niveau {level}',
        'demolish' => 'Démolir',
        'cancel' => 'Annuler',
    ],

    // Requirements
    'requirements' => [
        'met' => 'Conditions requises remplies',
        'not_met' => 'Conditions requises non remplies',
        'research' => 'Recherche : {requirement}',
        'building' => 'Bâtiment : {requirement} niveau {level}',
    ],

    // Resources
    'cost' => [
        'metal' => 'Métal : {amount}',
        'crystal' => 'Cristal : {amount}',
        'deuterium' => 'Deutérium : {amount}',
        'energy' => 'Énergie : {amount}',
        'dark_matter' => 'Matière Noire : {amount}',
        'total' => 'Coût total : {amount}',
    ],

    // Time
    'construction_time' => 'Temps de construction : {time}',
    'upgrade_time' => 'Temps d\'amélioration : {time}',
];

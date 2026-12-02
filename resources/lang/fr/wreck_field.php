<?php

return [
    // Wreck Field Information and Status
    'wreck_field' => 'Champ d\'épaves',
    'wreck_field_formed' => 'Un champ d\'épaves s\'est formé aux coordonnées {coordinates}',
    'wreck_field_expired' => 'Le champ d\'épaves a expiré',
    'wreck_field_burned' => 'Le champ d\'épaves a été brûlé',

    // Wreck Field Conditions
    'formation_conditions' => 'Un champ d\'épaves se forme lorsqu\'au moins {min_resources} ressources sont perdues et qu\'au moins {min_percentage}% de la flotte défensive est détruite.',
    'resources_lost' => 'Ressources perdues : {amount}',
    'fleet_percentage' => 'Flotte détruite : {percentage}%',

    // Repair Information
    'repair_time' => 'Temps de réparation',
    'repair_progress' => 'Progression de la réparation',
    'repair_completed' => 'Réparation terminée',
    'repairs_underway' => 'Réparations en cours',
    'repair_duration_min' => 'Temps de réparation minimum : {minutes} minutes',
    'repair_duration_max' => 'Temps de réparation maximum : {hours} heures',
    'repair_speed_bonus' => 'Les docks spatiaux niveau {level} offrent un bonus de vitesse de réparation de {bonus}%',

    // Ships in Wreck Field
    'ships_in_wreck_field' => 'Vaisseaux dans le champ d\'épaves',
    'ship_type' => 'Type de vaisseau',
    'quantity' => 'Quantité',
    'repairable' => 'Réparable',
    'total_ships' => 'Total des vaisseaux : {count}',

    // Actions
    'start_repairs' => 'Démarrer les réparations',
    'complete_repairs' => 'Terminer les réparations',
    'burn_wreck_field' => 'Brûler le champ d\'épaves',
    'cancel_repairs' => 'Annuler les réparations',

    // Action Messages
    'repair_started' => 'Les réparations ont commencé. Heure d\'achèvement : {time}',
    'repairs_completed' => 'Toutes les réparations sont terminées. Les vaisseaux sont prêts à être déployés.',
    'wreck_field_burned_success' => 'Le champ d\'épaves a été brûlé avec succès.',
    'cannot_repair' => 'Ce champ d\'épaves ne peut pas être réparé.',
    'cannot_burn' => 'Ce champ d\'épaves ne peut pas être brûlé pendant que des réparations sont en cours.',

    // Galaxy View
    'wreck_field_icon' => 'Épaves',
    'wreck_field_tooltip' => 'Champ d\'épaves ({time_remaining} restant)',
    'click_to_repair' => 'Cliquer pour aller aux docks spatiaux et réparer',
    'no_wreck_field' => 'Aucun champ d\'épaves',

    // Space Dock Integration
    'space_dock_required' => 'Les docks spatiaux niveau 1 sont requis pour réparer les champs d\'épaves.',
    'space_dock_level' => 'Niveau des docks spatiaux : {level}',
    'upgrade_space_dock' => 'Améliorer les docks spatiaux pour réparer plus de vaisseaux',
    'repair_capacity_reached' => 'Capacité maximale de réparation atteinte. Améliorez les docks spatiaux pour augmenter la capacité.',

    // Battle Reports
    'wreck_field_section' => 'Informations du champ d\'épaves',
    'ships_available_for_repair' => 'Vaisseaux disponibles pour réparation : {count}',
    'wreck_field_resources' => 'Le champ d\'épaves contient une valeur approximative de {value} ressources de vaisseaux.',

    // Admin Settings
    'settings_title' => 'Paramètres du champ d\'épaves',
    'enabled_description' => 'Les champs d\'épaves permettent de récupérer des vaisseaux détruits via le bâtiment des docks spatiaux. Les vaisseaux peuvent être réparés si la destruction répond à certains critères.',
    'percentage_setting' => 'Vaisseaux détruits dans le champ d\'épaves :',
    'min_resources_setting' => 'Destruction minimale pour former un champ d\'épaves :',
    'min_fleet_percentage_setting' => 'Pourcentage minimal de flotte détruite :',
    'lifetime_setting' => 'Durée de vie du champ d\'épaves (heures) :',
    'repair_max_time_setting' => 'Temps de réparation maximum (heures) :',
    'repair_min_time_setting' => 'Temps de réparation minimum (minutes) :',

    // Errors and Warnings
    'error_no_wreck_field' => 'Aucun champ d\'épaves trouvé à cet endroit.',
    'error_not_owner' => 'Vous n\'êtes pas le propriétaire de ce champ d\'épaves.',
    'error_already_repairing' => 'Des réparations sont déjà en cours.',
    'error_no_ships' => 'Aucun vaisseau disponible pour réparation.',
    'error_space_dock_required' => 'Les docks spatiaux niveau 1 sont requis pour réparer les champs d\'épaves.',
    'error_cannot_collect_late_added' => 'Les vaisseaux ajoutés pendant des réparations en cours ne peuvent pas être récupérés manuellement. Vous devez attendre que toutes les réparations soient automatiquement terminées.',
    'warning_auto_return' => 'Les vaisseaux réparés seront automatiquement remis en service {hours} heures après la fin de la réparation.',

    // Time Remaining
    'time_remaining' => '{hours}h {minutes}m restantes',
    'expires_soon' => 'Expire bientôt',
    'repair_time_remaining' => 'Achèvement de la réparation : {time}',

    // Status Messages
    'status_active' => 'Actif',
    'status_repairing' => 'En cours de réparation',
    'status_completed' => 'Terminé',
    'status_burned' => 'Brûlé',
    'status_expired' => 'Expiré',

    // Action Results
    'repairs_started' => 'Les réparations ont démarré avec succès',
    'all_ships_deployed' => 'Tous les vaisseaux ont été remis en service',
    'no_ships_ready' => 'Aucun vaisseau prêt à être récupéré',
    'repairs_not_started' => 'Les réparations n\'ont pas encore démarré',
    'no_ship_data' => 'Aucune donnée de vaisseau disponible',
    'no_wreckage_at_position' => 'Il n\'y a aucune épave à cette position.',
];

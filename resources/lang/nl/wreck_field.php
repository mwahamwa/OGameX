<?php

return [
    // Wreck Field Information and Status
    'wreck_field' => 'Wrakkenveld',
    'wreck_field_formed' => 'Er is een wrakkenveld ontstaan op coördinaten {coordinates}',
    'wreck_field_expired' => 'Het wrakkenveld is verlopen',
    'wreck_field_burned' => 'Het wrakkenveld is verbrand',

    // Wreck Field Conditions
    'formation_conditions' => 'Een wrakkenveld ontstaat wanneer ten minste {min_resources} grondstoffen verloren zijn gegaan en ten minste {min_percentage}% van de verdedigende vloot is vernietigd.',
    'resources_lost' => 'Verloren grondstoffen: {amount}',
    'fleet_percentage' => 'Vloot vernietigd: {percentage}%',

    // Repair Information
    'repair_time' => 'Reparatietijd',
    'repair_progress' => 'Reparatievoortgang',
    'repair_completed' => 'Reparatie voltooid',
    'repairs_underway' => 'Reparaties bezig',
    'repair_duration_min' => 'Minimale reparatietijd: {minutes} minuten',
    'repair_duration_max' => 'Maximale reparatietijd: {hours} uur',
    'repair_speed_bonus' => 'Ruimtedok niveau {level} geeft een reparatiesnelheidsbonus van {bonus}%',

    // Ships in Wreck Field
    'ships_in_wreck_field' => 'Schepen in het wrakkenveld',
    'ship_type' => 'Scheepstype',
    'quantity' => 'Aantal',
    'repairable' => 'Repareerbaar',
    'total_ships' => 'Totaal aantal schepen: {count}',

    // Actions
    'start_repairs' => 'Reparaties starten',
    'complete_repairs' => 'Reparaties voltooien',
    'burn_wreck_field' => 'Wrakkenveld verbranden',
    'cancel_repairs' => 'Reparaties annuleren',

    // Action Messages
    'repair_started' => 'Reparaties zijn gestart. Voltooiingstijd: {time}',
    'repairs_completed' => 'Alle reparaties zijn voltooid. Schepen zijn klaar voor inzet.',
    'wreck_field_burned_success' => 'Wrakkenveld is succesvol verbrand.',
    'cannot_repair' => 'Dit wrakkenveld kan niet worden gerepareerd.',
    'cannot_burn' => 'Dit wrakkenveld kan niet worden verbrand terwijl er reparaties bezig zijn.',

    // Galaxy View
    'wreck_field_icon' => 'WV',
    'wreck_field_tooltip' => 'Wrakkenveld ({time_remaining} resterend)',
    'click_to_repair' => 'Klik om naar het Ruimtedok te gaan voor reparaties',
    'no_wreck_field' => 'Geen wrakkenveld',

    // Space Dock Integration
    'space_dock_required' => 'Ruimtedok niveau 1 is vereist om wrakkenvelden te repareren.',
    'space_dock_level' => 'Ruimtedok niveau: {level}',
    'upgrade_space_dock' => 'Upgrade Ruimtedok om meer schepen te repareren',
    'repair_capacity_reached' => 'Maximale reparatiecapaciteit bereikt. Upgrade Ruimtedok om de capaciteit te vergroten.',

    // Battle Reports
    'wreck_field_section' => 'Wrakkenveld informatie',
    'ships_available_for_repair' => 'Schepen beschikbaar voor reparatie: {count}',
    'wreck_field_resources' => 'Het wrakkenveld bevat ongeveer {value} aan grondstofwaarde van schepen.',

    // Admin Settings
    'settings_title' => 'Wrakkenveld instellingen',
    'enabled_description' => 'Wrakkenvelden maken het mogelijk om vernietigde schepen te herstellen via het Ruimtedok. Schepen kunnen worden gerepareerd als de vernietiging aan bepaalde criteria voldoet.',
    'percentage_setting' => 'Vernietigde schepen in wrakkenveld:',
    'min_resources_setting' => 'Minimale vernietiging voor wrakkenvelden:',
    'min_fleet_percentage_setting' => 'Minimaal percentage vlootvernietiging:',
    'lifetime_setting' => 'Levensduur wrakkenveld (uren):',
    'repair_max_time_setting' => 'Maximale reparatietijd (uren):',
    'repair_min_time_setting' => 'Minimale reparatietijd (minuten):',

    // Errors and Warnings
    'error_no_wreck_field' => 'Geen wrakkenveld gevonden op deze locatie.',
    'error_not_owner' => 'Je bent niet de eigenaar van dit wrakkenveld.',
    'error_already_repairing' => 'Reparaties zijn al bezig.',
    'error_no_ships' => 'Geen schepen beschikbaar voor reparatie.',
    'error_space_dock_required' => 'Ruimtedok niveau 1 is vereist om wrakkenvelden te repareren.',
    'error_cannot_collect_late_added' => 'Schepen die tijdens lopende reparaties zijn toegevoegd, kunnen niet handmatig worden verzameld. Je moet wachten tot alle reparaties automatisch zijn voltooid.',
    'warning_auto_return' => 'Gerepareerde schepen keren {hours} uur na voltooiing van de reparatie automatisch terug in actieve dienst.',

    // Time Remaining
    'time_remaining' => '{hours}u {minutes}m resterend',
    'expires_soon' => 'Verloopt binnenkort',
    'repair_time_remaining' => 'Reparatie voltooiing: {time}',

    // Status Messages
    'status_active' => 'Actief',
    'status_repairing' => 'In reparatie',
    'status_completed' => 'Voltooid',
    'status_burned' => 'Verbrand',
    'status_expired' => 'Verlopen',

    // Action Results
    'repairs_started' => 'Reparaties succesvol gestart',
    'all_ships_deployed' => 'Alle schepen zijn weer in dienst gesteld',
    'no_ships_ready' => 'Geen schepen klaar voor ophalen',
    'repairs_not_started' => 'Reparaties zijn nog niet gestart',
    'no_ship_data' => 'Geen scheepsgegevens beschikbaar',
    'no_wreckage_at_position' => 'Er is geen wrak op deze positie.',
];

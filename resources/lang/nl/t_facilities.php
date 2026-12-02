<?php

return [
    // Space Dock Building
    'space_dock' => [
        'name' => 'Ruimtedok',
        'description' => 'Wrakken kunnen worden gerepareerd in het Ruimtedok.',
        'description_long' => 'Het Ruimtedok biedt de mogelijkheid om schepen die zijn vernietigd in een gevecht en wrakken hebben achtergelaten, te repareren. De reparatietijd neemt maximaal 12 uur in beslag, maar het duurt minimaal 30 minuten voordat de schepen weer in gebruik kunnen worden gesteld.

Omdat het Ruimtedok in een baan om de planeet zweeft, heeft het geen planetair veld nodig.',
        'requirements' => 'Vereist Scheepswerf niveau 2',
        'field_consumption' => 'Verbruikt geen planeetvelden (zweeft in een baan)',

        // Space Dock Interface
        'wreck_field_section' => 'Wrakkenveld',
        'no_wreck_field' => 'Geen wrakkenveld beschikbaar op deze locatie.',
        'wreck_field_info' => 'Er is een wrakkenveld beschikbaar met schepen die gerepareerd kunnen worden.',
        'ships_available' => 'Schepen beschikbaar voor reparatie: {count}',
        'repair_capacity' => 'Reparatiecapaciteit gebaseerd op Ruimtedok niveau {level}',

        // Repair Actions
        'start_repair' => 'Start reparatie wrakkenveld',
        'repair_in_progress' => 'Reparaties bezig',
        'repair_completed' => 'Reparaties voltooid',
        'deploy_ships' => 'Gerepareerde schepen inzetten',
        'burn_wreck_field' => 'Wrakkenveld verbranden',

        // Repair Information
        'repair_time' => 'Geschatte reparatietijd: {time}',
        'repair_progress' => 'Reparatievoortgang: {progress}%',
        'completion_time' => 'Voltooiing: {time}',
        'auto_deploy_warning' => 'Schepen worden automatisch {hours} uur na voltooiing van de reparatie ingezet als ze niet handmatig worden ingezet.',

        // Level Effects
        'level_effects' => [
            'repair_speed' => 'Reparatiesnelheid verhoogd met {bonus}%',
            'capacity_increase' => 'Maximaal aantal repareerbare schepen verhoogd',
        ],

        // Status Messages
        'status' => [
            'no_dock' => 'Ruimtedok vereist om wrakkenvelden te repareren',
            'level_too_low' => 'Ruimtedok niveau 1 vereist om wrakkenvelden te repareren',
            'no_wreck_field' => 'Geen wrakkenveld beschikbaar',
            'repairing' => 'Momenteel wrakkenveld aan het repareren',
            'ready_to_deploy' => 'Reparaties voltooid, schepen klaar voor inzet',
        ],
    ],

    'demolish' => 'Slopen',

    // General Facilities Messages
    'actions' => [
        'build' => 'Bouwen',
        'upgrade' => 'Upgraden naar niveau {level}',
        'downgrade' => 'Afbreken naar niveau {level}',
        'demolish' => 'Slopen',
        'cancel' => 'Annuleren',
    ],

    // Requirements
    'requirements' => [
        'met' => 'Aan voorwaarden voldaan',
        'not_met' => 'Niet aan voorwaarden voldaan',
        'research' => 'Onderzoek: {requirement}',
        'building' => 'Gebouw: {requirement} niveau {level}',
    ],

    // Resources
    'cost' => [
        'metal' => 'Metaal: {amount}',
        'crystal' => 'Kristal: {amount}',
        'deuterium' => 'Deuterium: {amount}',
        'energy' => 'Energie: {amount}',
        'dark_matter' => 'Donkere Materie: {amount}',
        'total' => 'Totale kosten: {amount}',
    ],

    // Time
    'construction_time' => 'Bouwtijd: {time}',
    'upgrade_time' => 'Upgradetijd: {time}',
];

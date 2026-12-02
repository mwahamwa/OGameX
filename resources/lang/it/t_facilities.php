<?php

return [
    // Space Dock Building
    'space_dock' => [
        'name' => 'Bacino di Carenaggio',
        'description' => 'I relitti possono essere riparati nel Bacino di Carenaggio.',
        'description_long' => 'Il Bacino di Carenaggio offre la possibilità di riparare le navi distrutte in battaglia che hanno lasciato dei relitti. Il tempo di riparazione è di massimo 12 ore, ma occorrono almeno 30 minuti prima che le navi possano essere rimesse in servizio.

Poiché il Bacino di Carenaggio orbita nello spazio, non richiede un campo planetario.',
        'requirements' => 'Richiede Cantiere Spaziale livello 2',
        'field_consumption' => 'Non consuma campi planetari (orbita nello spazio)',

        // Space Dock Interface
        'wreck_field_section' => 'Campo di rottami',
        'no_wreck_field' => 'Nessun campo di rottami disponibile in questa posizione.',
        'wreck_field_info' => 'È disponibile un campo di rottami contenente navi che possono essere riparate.',
        'ships_available' => 'Navi disponibili per la riparazione: {count}',
        'repair_capacity' => 'Capacità di riparazione basata sul livello del Bacino di Carenaggio {level}',

        // Repair Actions
        'start_repair' => 'Avvia riparazione campo di rottami',
        'repair_in_progress' => 'Riparazioni in corso',
        'repair_completed' => 'Riparazioni completate',
        'deploy_ships' => 'Rimetti in servizio le navi riparate',
        'burn_wreck_field' => 'Brucia campo di rottami',

        // Repair Information
        'repair_time' => 'Tempo di riparazione stimato: {time}',
        'repair_progress' => 'Avanzamento riparazione: {progress}%',
        'completion_time' => 'Completamento: {time}',
        'auto_deploy_warning' => 'Le navi verranno automaticamente rimesse in servizio {hours} ore dopo il completamento della riparazione se non schierate manualmente.',

        // Level Effects
        'level_effects' => [
            'repair_speed' => 'Velocità di riparazione aumentata del {bonus}%',
            'capacity_increase' => 'Numero massimo di navi riparabili aumentato',
        ],

        // Status Messages
        'status' => [
            'no_dock' => 'Bacino di Carenaggio richiesto per riparare i campi di rottami',
            'level_too_low' => 'Bacino di Carenaggio livello 1 richiesto per riparare i campi di rottami',
            'no_wreck_field' => 'Nessun campo di rottami disponibile',
            'repairing' => 'Riparazione del campo di rottami in corso',
            'ready_to_deploy' => 'Riparazioni completate, navi pronte per il servizio',
        ],
    ],

    'demolish' => 'Demolisci',

    // General Facilities Messages
    'actions' => [
        'build' => 'Costruisci',
        'upgrade' => 'Migliora al livello {level}',
        'downgrade' => 'Declassa al livello {level}',
        'demolish' => 'Demolisci',
        'cancel' => 'Annulla',
    ],

    // Requirements
    'requirements' => [
        'met' => 'Requisiti soddisfatti',
        'not_met' => 'Requisiti non soddisfatti',
        'research' => 'Ricerca: {requirement}',
        'building' => 'Edificio: {requirement} livello {level}',
    ],

    // Resources
    'cost' => [
        'metal' => 'Metallo: {amount}',
        'crystal' => 'Cristallo: {amount}',
        'deuterium' => 'Deuterio: {amount}',
        'energy' => 'Energia: {amount}',
        'dark_matter' => 'Materia Oscura: {amount}',
        'total' => 'Costo totale: {amount}',
    ],

    // Time
    'construction_time' => 'Tempo di costruzione: {time}',
    'upgrade_time' => 'Tempo di miglioramento: {time}',
];

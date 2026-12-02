<?php

return [
    // Wreck Field Information and Status
    'wreck_field' => 'Campo di rottami',
    'wreck_field_formed' => 'Un campo di rottami si è formato alle coordinate {coordinates}',
    'wreck_field_expired' => 'Il campo di rottami è scaduto',
    'wreck_field_burned' => 'Il campo di rottami è stato bruciato',

    // Wreck Field Conditions
    'formation_conditions' => 'Un campo di rottami si forma quando vengono perse almeno {min_resources} risorse e viene distrutto almeno il {min_percentage}% della flotta difensiva.',
    'resources_lost' => 'Risorse perse: {amount}',
    'fleet_percentage' => 'Flotta distrutta: {percentage}%',

    // Repair Information
    'repair_time' => 'Tempo di riparazione',
    'repair_progress' => 'Avanzamento riparazione',
    'repair_completed' => 'Riparazione completata',
    'repairs_underway' => 'Riparazioni in corso',
    'repair_duration_min' => 'Tempo minimo di riparazione: {minutes} minuti',
    'repair_duration_max' => 'Tempo massimo di riparazione: {hours} ore',
    'repair_speed_bonus' => 'Il Bacino di Carenaggio livello {level} fornisce un bonus di velocità di riparazione del {bonus}%',

    // Ships in Wreck Field
    'ships_in_wreck_field' => 'Navi nel campo di rottami',
    'ship_type' => 'Tipo di nave',
    'quantity' => 'Quantità',
    'repairable' => 'Riparabile',
    'total_ships' => 'Totale navi: {count}',

    // Actions
    'start_repairs' => 'Avvia riparazioni',
    'complete_repairs' => 'Completa riparazioni',
    'burn_wreck_field' => 'Brucia campo di rottami',
    'cancel_repairs' => 'Annulla riparazioni',

    // Action Messages
    'repair_started' => 'Le riparazioni sono iniziate. Orario di completamento: {time}',
    'repairs_completed' => 'Tutte le riparazioni sono state completate. Le navi sono pronte per il servizio.',
    'wreck_field_burned_success' => 'Il campo di rottami è stato bruciato con successo.',
    'cannot_repair' => 'Questo campo di rottami non può essere riparato.',
    'cannot_burn' => 'Questo campo di rottami non può essere bruciato mentre le riparazioni sono in corso.',

    // Galaxy View
    'wreck_field_icon' => 'CR',
    'wreck_field_tooltip' => 'Campo di rottami ({time_remaining} rimanenti)',
    'click_to_repair' => 'Clicca per andare al Bacino di Carenaggio e riparare',
    'no_wreck_field' => 'Nessun campo di rottami',

    // Space Dock Integration
    'space_dock_required' => 'È richiesto il Bacino di Carenaggio livello 1 per riparare i campi di rottami.',
    'space_dock_level' => 'Livello Bacino di Carenaggio: {level}',
    'upgrade_space_dock' => 'Migliora il Bacino di Carenaggio per riparare più navi',
    'repair_capacity_reached' => 'Capacità massima di riparazione raggiunta. Migliora il Bacino di Carenaggio per aumentare la capacità.',

    // Battle Reports
    'wreck_field_section' => 'Informazioni campo di rottami',
    'ships_available_for_repair' => 'Navi disponibili per la riparazione: {count}',
    'wreck_field_resources' => 'Il campo di rottami contiene un valore approssimativo di {value} risorse in navi.',

    // Admin Settings
    'settings_title' => 'Impostazioni campo di rottami',
    'enabled_description' => 'I campi di rottami consentono il recupero delle navi distrutte attraverso il Bacino di Carenaggio. Le navi possono essere riparate se la distruzione soddisfa determinati criteri.',
    'percentage_setting' => 'Navi distrutte nel campo di rottami:',
    'min_resources_setting' => 'Distruzione minima per campi di rottami:',
    'min_fleet_percentage_setting' => 'Percentuale minima distruzione flotta:',
    'lifetime_setting' => 'Durata campo di rottami (ore):',
    'repair_max_time_setting' => 'Tempo massimo di riparazione (ore):',
    'repair_min_time_setting' => 'Tempo minimo di riparazione (minuti):',

    // Errors and Warnings
    'error_no_wreck_field' => 'Nessun campo di rottami trovato in questa posizione.',
    'error_not_owner' => 'Non possiedi questo campo di rottami.',
    'error_already_repairing' => 'Le riparazioni sono già in corso.',
    'error_no_ships' => 'Nessuna nave disponibile per la riparazione.',
    'error_space_dock_required' => 'È richiesto il Bacino di Carenaggio livello 1 per riparare i campi di rottami.',
    'error_cannot_collect_late_added' => 'Le navi aggiunte durante le riparazioni in corso non possono essere raccolte manualmente. È necessario attendere che tutte le riparazioni siano completate automaticamente.',
    'warning_auto_return' => 'Le navi riparate torneranno automaticamente in servizio {hours} ore dopo il completamento della riparazione.',

    // Time Remaining
    'time_remaining' => '{hours}h {minutes}m rimanenti',
    'expires_soon' => 'Scade presto',
    'repair_time_remaining' => 'Completamento riparazione: {time}',

    // Status Messages
    'status_active' => 'Attivo',
    'status_repairing' => 'In riparazione',
    'status_completed' => 'Completato',
    'status_burned' => 'Bruciato',
    'status_expired' => 'Scaduto',

    // Action Results
    'repairs_started' => 'Riparazioni avviate con successo',
    'all_ships_deployed' => 'Tutte le navi sono state rimesse in servizio',
    'no_ships_ready' => 'Nessuna nave pronta per il ritiro',
    'repairs_not_started' => 'Le riparazioni non sono ancora state avviate',
    'no_ship_data' => 'Nessun dato sulle navi disponibile',
    'no_wreckage_at_position' => 'Non ci sono rottami in questa posizione.',
];

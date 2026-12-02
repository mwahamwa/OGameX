<?php

return [
    'title' => 'Eventi Galattici',
    'manage_events' => 'Gestione Eventi Galattici e Moltiplicatori',
    'lead_desc' => 'Attiva o disattiva eventi speciali validi per l\'intero universo. Bonus e moltiplicatori sono applicati in tempo reale.',
    'status_updated' => 'Stato dell\'evento galattico aggiornato!',
    'active' => 'ATTIVO',
    'inactive' => 'INATTIVO',
    'hours' => 'ore',
    'days' => 'giorni',
    'activate' => 'Attiva',
    'deactivate' => 'Disattiva',
    'activate_duration' => 'Attiva per (ore):',
    'activated_success' => 'Evento :name attivato per :hours ore.',
    'deactivated_success' => 'Evento :name disattivato.',
    'events' => [
        'debris_field_boost' => [
            'name' => 'Evento Detriti Galattici',
            'description' => 'Il 70% delle navi e difese distrutte viene convertito in campo detriti invece del solito 30%.',
            'bonus_text' => 'Detriti 70%',
        ],
        'expedition_dark_matter_multiplier' => [
            'name' => 'Corsa alla Materia Oscura',
            'description' => 'La Materia Oscura trovata nelle spedizioni è moltiplicata per 9!',
            'bonus_text' => 'MO x9',
        ],
        'research_speed_boost' => [
            'name' => 'Svolta Scientifica',
            'description' => 'Tutte le ricerche tecnologiche si completano il 25% più velocemente.',
            'bonus_text' => 'Ricerca +25%',
        ],
        'moonshot_boost' => [
            'name' => 'Allineamento Cosmico',
            'description' => 'La probabilità di creazione luna aumenta del +20% (fino a un massimo del 30%).',
            'bonus_text' => 'Luna +20%',
        ],
        'merchant_discount' => [
            'name' => 'Fiera del Mercante Intergalattico',
            'description' => 'Tutti i costi del mercante e di Import / Export sono scontati del 50% in Materia Oscura.',
            'bonus_text' => 'Mercante -50%',
        ],
    ],
];

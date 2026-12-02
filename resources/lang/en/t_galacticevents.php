<?php

return [
    'title' => 'Galactic Events',
    'manage_events' => 'Galactic Events & Multipliers Management',
    'lead_desc' => 'Activate or deactivate special universe-wide events. Bonuses and multipliers are applied in real time.',
    'status_updated' => 'Galactic event status updated!',
    'active' => 'ACTIVE',
    'inactive' => 'INACTIVE',
    'hours' => 'hours',
    'days' => 'days',
    'activate' => 'Activate',
    'deactivate' => 'Deactivate',
    'activate_duration' => 'Activate for (hours):',
    'activated_success' => 'Event :name activated for :hours hours.',
    'deactivated_success' => 'Event :name deactivated.',
    'events' => [
        'debris_field_boost' => [
            'name' => 'Galactic Debris Event',
            'description' => '70% of destroyed ships and defenses are converted into debris fields instead of the usual 30%.',
            'bonus_text' => 'Debris 70%',
        ],
        'expedition_dark_matter_multiplier' => [
            'name' => 'Dark Matter Rush',
            'description' => 'Dark Matter found on expeditions is multiplied by 9!',
            'bonus_text' => 'DM x9',
        ],
        'research_speed_boost' => [
            'name' => 'Scientific Breakthrough',
            'description' => 'All technology research completes 25% faster.',
            'bonus_text' => 'Research +25%',
        ],
        'moonshot_boost' => [
            'name' => 'Cosmic Alignment',
            'description' => 'Moon creation chance is boosted by +20% (up to 30% max).',
            'bonus_text' => 'Moon +20%',
        ],
        'merchant_discount' => [
            'name' => 'Intergalactic Merchant Fair',
            'description' => 'All merchant and import/export costs are discounted by 50% in Dark Matter.',
            'bonus_text' => 'Merchant -50%',
        ],
    ],
];

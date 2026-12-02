<?php

return [
    'title' => 'Événements Galactiques',
    'manage_events' => 'Gestion des Événements Spéciaux & Multiplicateurs',
    'lead_desc' => 'Activez ou désactivez les événements spéciaux sur tout l\'univers. Les bonus et multiplicateurs sont appliqués en temps réel.',
    'status_updated' => 'Statut de l\'événement galactique mis à jour !',
    'active' => 'ACTIF',
    'inactive' => 'INACTIF',
    'hours' => 'heures',
    'days' => 'jours',
    'activate' => 'Activer',
    'deactivate' => 'Désactiver',
    'activate_duration' => 'Activer pour (heures) :',
    'activated_success' => 'Événement :name activé pour :hours heures.',
    'deactivated_success' => 'Événement :name désactivé.',
    'events' => [
        'debris_field_boost' => [
            'name' => 'Événement Débris Galactiques',
            'description' => '70% des vaisseaux et défenses détruits sont transformés en champ de débris au lieu des 30% habituels.',
            'bonus_text' => 'CDR 70%',
        ],
        'expedition_dark_matter_multiplier' => [
            'name' => 'Ruée vers la Matière Noire',
            'description' => 'Les découvertes de Matière Noire lors des expéditions sont multipliées par 9 !',
            'bonus_text' => 'MN x9',
        ],
        'research_speed_boost' => [
            'name' => 'Percée Scientifique',
            'description' => 'Toutes les recherches technologiques s\'effectuent 25% plus vite.',
            'bonus_text' => 'Recherche +25%',
        ],
        'moonshot_boost' => [
            'name' => 'Alignement Cosmique',
            'description' => 'La probabilité d\'apparition d\'une lune est augmentée de +20% (jusqu\'à 30% max).',
            'bonus_text' => 'Lune +20%',
        ],
        'merchant_discount' => [
            'name' => 'Foire des Marchands Intergalactiques',
            'description' => 'Tous les services du marchand et de l\'import/export bénéficient d\'une réduction de 50% en Matière Noire.',
            'bonus_text' => 'Marchand -50%',
        ],
    ],
];

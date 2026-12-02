<?php

return [
    'name' => 'ProjectOrion',

    /*
     * Interstellar Anomaly Scanner (IAS) building constants.
     */
    'ias' => [
        'object_id' => 38,
        'machine_name' => 'interstellar_anomaly_scanner',
        'base_hourly_lithium' => 220,
        'hourly_growth_factor' => 1.1,
        'level_up_lithium_bonus_multiplier' => 100,
    ],

    /*
     * Official OGame resource -> Lithium conversion ratios (units of source resource per 1 Lithium).
     */
    'conversion_ratios' => [
        'deuterium' => 1,
        'crystal' => 2,
        'metal' => 3,
        'food' => 100,
    ],

    /*
     * Control Center (7 official unlockable buildings at Anomaly Levels 50..350 + 2 researches).
     */
    'control_center' => [
        'cost_factor' => 1.5,
        'buildings' => [
            'ship_reward_enhancer' => [
                'slot' => 1,
                'sprite_col' => 0,
                'category' => 'building',
                'unlock_anomaly_level' => 50,
                'official_key' => 'intergalactic_collection_center',
                'base_cost' => ['metal' => 37500, 'crystal' => 25000, 'deuterium' => 12500],
                'bonus_per_level' => 0.002,
                'max_bonus' => null,
                'max_level' => 100,
                'bonus_type' => 'percent_positive',
            ],
            'lithium_efficiency_matrix' => [
                'slot' => 2,
                'sprite_col' => 1,
                'category' => 'building',
                'unlock_anomaly_level' => 100,
                'official_key' => 'lithium_electrolysis_lab',
                'base_cost' => ['metal' => 52500, 'crystal' => 37500, 'deuterium' => 37500],
                'bonus_per_level' => 0.002,
                'max_bonus' => null,
                'max_level' => 100,
                'bonus_type' => 'percent_positive',
            ],
            'metal_yield_booster' => [
                'slot' => 3,
                'sprite_col' => 2,
                'category' => 'building',
                'unlock_anomaly_level' => 150,
                'official_key' => 'metal_recycling_station',
                'base_cost' => ['metal' => 112500, 'crystal' => 37500, 'deuterium' => 18750],
                'bonus_per_level' => 0.002,
                'max_bonus' => null,
                'max_level' => 100,
                'bonus_type' => 'percent_positive',
            ],
            'crystal_yield_booster' => [
                'slot' => 4,
                'sprite_col' => 3,
                'category' => 'building',
                'unlock_anomaly_level' => 200,
                'official_key' => 'crystal_processing',
                'base_cost' => ['metal' => 37500, 'crystal' => 67500, 'deuterium' => 27000],
                'bonus_per_level' => 0.002,
                'max_bonus' => null,
                'max_level' => 100,
                'bonus_type' => 'percent_positive',
            ],
            'lifeform_xp_amplifier' => [
                'slot' => 5,
                'sprite_col' => 4,
                'category' => 'building',
                'unlock_anomaly_level' => 250,
                'official_key' => 'anomaly_analysis_center',
                'base_cost' => ['metal' => 67500, 'crystal' => 37500, 'deuterium' => 22500],
                'bonus_per_level' => 0.002,
                'max_bonus' => null,
                'max_level' => 100,
                'bonus_type' => 'percent_positive',
            ],
            'deuterium_yield_booster' => [
                'slot' => 6,
                'sprite_col' => 5,
                'category' => 'building',
                'unlock_anomaly_level' => 300,
                'official_key' => 'high_pressure_deuterium_tank',
                'base_cost' => ['metal' => 30000, 'crystal' => 37500, 'deuterium' => 45000],
                'bonus_per_level' => 0.002,
                'max_bonus' => null,
                'max_level' => 100,
                'bonus_type' => 'percent_positive',
            ],
            'artifact_collector' => [
                'slot' => 7,
                'sprite_col' => 6,
                'category' => 'building',
                'unlock_anomaly_level' => 350,
                'official_key' => 'conversion_catalyst',
                'base_cost' => ['metal' => 127500, 'crystal' => 112500, 'deuterium' => 52500],
                'bonus_per_level' => 0.0005,
                'max_bonus' => 0.50,
                'max_level' => 100,
                'bonus_type' => 'cost_reduction',
            ],
            'scanner_range_enhancer' => [
                'slot' => 8,
                'sprite_col' => 7,
                'category' => 'research',
                'unlock_anomaly_level' => 1,
                'official_key' => 'max_scan_results',
                'base_value' => 3,
                'scan_results_per_level' => 1,
                'base_cost' => ['metal' => 25000, 'crystal' => 50000, 'deuterium' => 25000],
                'bonus_per_level' => 0.02,
                'max_bonus' => null,
                'max_level' => 100,
                'bonus_type' => 'research_count',
            ],
            'tactical_coordination_hub' => [
                'slot' => 9,
                'sprite_col' => 8,
                'category' => 'research',
                'unlock_anomaly_level' => 1,
                'official_key' => 'anomaly_discovery_limit',
                'base_value' => 3,
                'discovery_limit_per_level' => 1,
                'base_cost' => ['metal' => 50000, 'crystal' => 50000, 'deuterium' => 50000],
                'bonus_per_level' => 0.02,
                'max_bonus' => null,
                'max_level' => 100,
                'bonus_type' => 'research_count',
            ],
        ],
    ],

    /*
     * Wave-based & delivery anomaly encounters (Public PvE & 2x-Reward PvP).
     */
    'anomalies' => [
        'scan_base_lithium' => 50,
        'scan_per_level_lithium' => 25,
        'claim_base_lithium' => 30,
        'claim_per_level_lithium' => 15,
        'pvp_reward_multiplier' => 2.0,
        'galactic_event_synergy_bonus' => 0.15,
        'wave_travel_base_seconds' => 30,
        'wave_travel_min_seconds' => 5,
        'anomaly_ttl_hours' => 12,
        'max_active_discovered' => 5,
        'scan_range_tiers' => [10, 50, 150],
        'base_scan_results' => 3,
        'base_discovery_limit' => 3,
        'claim_window_seconds' => 3600,
        'artifact_cap' => 3600,
        'general_pve_bonus' => 0.50,
        'general_pvp_bonus' => 1.00,
        'mission_archetypes' => [
            'pirate_skirmish' => ['type' => 'combat', 'stars_min' => 1, 'stars_max' => 3],
            'rogue_armada' => ['type' => 'combat', 'stars_min' => 2, 'stars_max' => 4],
            'alien_dreadnought' => ['type' => 'combat', 'stars_min' => 3, 'stars_max' => 5],
            'supply_convoy' => ['type' => 'delivery', 'stars_min' => 1, 'stars_max' => 3],
            'deep_space_resupply' => ['type' => 'delivery', 'stars_min' => 2, 'stars_max' => 5],
            // Backward-compatible legacy archetype keys mapped cleanly
            'pirate_armada' => ['type' => 'combat', 'stars_min' => 1, 'stars_max' => 3],
            'void_corsairs' => ['type' => 'combat', 'stars_min' => 2, 'stars_max' => 4],
            'cargo_convoy' => ['type' => 'delivery', 'stars_min' => 1, 'stars_max' => 3],
            'citadel_bastion' => ['type' => 'combat', 'stars_min' => 3, 'stars_max' => 5],
        ],
    ],

    /*
     * Orion Groups (co-op squads via Alliance Depot, capped at 5 players).
     */
    'groups' => [
        'max_players' => 5,
    ],
];

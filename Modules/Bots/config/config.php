<?php

return [
    'name' => 'Bots',

    /*
     * Bot AI v3 inference mode:
     * - 'off': pure PHP heuristic engine (zero FFI overhead)
     * - 'shadow': runs Rust tract-onnx inference alongside PHP heuristics and logs disagreements
     * - 'active': blends Rust tract-onnx policy & raid scores into bot decisions (with PHP safety fallback)
     * - 'autonomous': ONNX neural policy selects legal OGame actions directly with physical action masking (no PHP strategy voting)
     */
    'ai_mode' => env('BOT_AI_MODE', 'shadow'),

    'ai_model_path' => env('BOT_AI_MODEL_PATH', __DIR__ . '/../resources/models/bot_brain.onnx'),

    'ai_lib_path' => env('BOT_AI_LIB_PATH', null),

    'ai_blend_weight' => (float) env('BOT_AI_BLEND_WEIGHT', 0.65),

    'ai_raid_blend_weight' => (float) env('BOT_AI_RAID_BLEND_WEIGHT', 0.25),

    'ai_shadow_log' => (bool) env('BOT_AI_SHADOW_LOG', true),

    /*
     * Bot scheduler cadence & batch size (preprod can run faster to feed real telemetry).
     */
    'run_every_minutes' => max(1, (int) env('BOT_RUN_EVERY_MINUTES', 5)),

    'run_every_seconds' => max(0, (int) env('BOT_RUN_EVERY_SECONDS', 0)),

    'run_batch_limit' => max(1, (int) env('BOT_RUN_BATCH_LIMIT', 14)),

    /*
     * Phase 21/22 burst limits & trajectory collection.
     * Defaults are intentionally lightweight for production; preprod overrides via .env.
     */
    'max_actions_per_turn' => max(1, (int) env('BOT_MAX_ACTIONS_PER_TURN', 18)),

    'max_turn_seconds' => max(2.0, (float) env('BOT_MAX_TURN_SECONDS', 6.0)),

    'max_build_queue_fill' => max(1, min(5, (int) env('BOT_MAX_BUILD_QUEUE_FILL', 1))),

    'max_spy_waves_per_planet' => max(1, (int) env('BOT_MAX_SPY_WAVES_PER_PLANET', 2)),

    'max_raids_per_planet' => max(1, (int) env('BOT_MAX_RAIDS_PER_PLANET', 1)),

    'raid_target_cooldown_seconds' => max(60, (int) env('BOT_RAID_TARGET_COOLDOWN_SECONDS', 900)),

    'max_raids_per_target_24h' => max(1, (int) env('BOT_MAX_RAIDS_PER_TARGET_24H', 6)),

    'max_lifeform_upgrades_per_planet' => max(1, (int) env('BOT_MAX_LIFEFORM_UPGRADES_PER_PLANET', 1)),

    'max_expeditions_per_turn' => max(1, (int) env('BOT_MAX_EXPEDITIONS_PER_TURN', 1)),

    'scan_system_range' => max(5, (int) env('BOT_SCAN_SYSTEM_RANGE', 15)),

    'trajectory_log_enabled' => (bool) env('BOT_AI_TRAJECTORY_LOG', false),

    'trajectory_log_path' => env('BOT_AI_TRAJECTORY_PATH', storage_path('app/bot_ai/trajectories.jsonl')),

    'trajectory_max_mb' => max(10, (int) env('BOT_AI_TRAJECTORY_MAX_MB', 500)),

    'trajectory_unit_sample_rate' => max(1, (int) env('BOT_AI_UNIT_SAMPLE_RATE', 8)),

    'trajectory_save_sample_rate' => max(1, (int) env('BOT_AI_SAVE_SAMPLE_RATE', 10)),

    'battle_retention_hours' => max(1, (int) env('BOT_BATTLE_RETENTION_HOURS', 24)),

    /*
     * Phase 5A: Deterministic Project Orion (IAS, Lithium conversion, Control Center & Orion anomalies).
     */
    'orion_enabled' => (bool) env('BOT_ORION_ENABLED', true),

    'orion_anomaly_cooldown_seconds' => max(60, (int) env('BOT_ORION_ANOMALY_COOLDOWN_SECONDS', 600)),

    /*
     * Admin Autopilot (keeps is_bot=0 human protections intact; strict non-attack whitelist;
     * no DM spending except renewing the 90d +40% resource booster every 89 days).
     */
    'admin_autopilot_enabled' => (bool) env('ADMIN_AUTOPILOT_ENABLED', false),

    'admin_autopilot_user_ids' => (string) env('ADMIN_AUTOPILOT_USER_IDS', '2'),

    'admin_autopilot_every_minutes' => max(1, (int) env('ADMIN_AUTOPILOT_EVERY_MINUTES', 5)),

    'admin_autopilot_max_actions' => max(10, (int) env('ADMIN_AUTOPILOT_MAX_ACTIONS', 80)),

    'admin_autopilot_max_actions_per_planet' => max(1, min(6, (int) env('ADMIN_AUTOPILOT_MAX_ACTIONS_PER_PLANET', 3))),

    'admin_autopilot_max_seconds' => max(5.0, (float) env('ADMIN_AUTOPILOT_MAX_SECONDS', 15.0)),
];

<?php

namespace OGame\GameObjects\Models;

use OGame\Enums\LifeformType;
use OGame\GameObjects\Models\Abstracts\GameObject;
use OGame\GameObjects\Models\Enums\GameObjectType;

class LifeformTechObject extends GameObject
{
    public GameObjectType $type = GameObjectType::LifeformTech;

    /**
     * Lifeform species this tech natively belongs to.
     */
    public LifeformType $lifeform_type;

    /**
     * Tier of the technology (1, 2, 3, or 4).
     */
    public int $tier;

    /**
     * Slot index of the technology (1 to 18).
     */
    public int $slot_index;

    /**
     * Type of bonus granted (e.g. 'metal_production', 'crystal_production', 'deuterium_production',
     * 'energy_production', 'fleet_speed', 'cargo_capacity', 'fuel_consumption',
     * 'weapon_power', 'shield_power', 'armor_power', 'expedition_resources', 'expedition_ships').
     */
    public string $bonus_type;

    /**
     * Bonus percentage per level (e.g. 0.005 for +0.5% per level).
     */
    public float $bonus_per_level = 0.0;

    /**
     * Base duration in seconds (used in lifeform research duration formula).
     */
    public int $duration_base = 0;

    /**
     * Duration growth factor per level.
     */
    public float $duration_factor = 1.0;

    /**
     * Scope of the bonus: 'planet' or 'empire'.
     */
    public string $bonus_scope = 'planet';
}

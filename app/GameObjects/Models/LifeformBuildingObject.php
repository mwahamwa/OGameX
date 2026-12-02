<?php

namespace OGame\GameObjects\Models;

use OGame\Enums\LifeformType;
use OGame\GameObjects\Models\Abstracts\GameObject;
use OGame\GameObjects\Models\Enums\GameObjectType;

class LifeformBuildingObject extends GameObject
{
    public GameObjectType $type = GameObjectType::LifeformBuilding;

    /**
     * Lifeform species this building belongs to.
     */
    public LifeformType $lifeform_type;

    /**
     * Slot index of the building (1-12).
     */
    public int $slot_index;

    /**
     * Population generated or supported by this building.
     *
     * @var callable|null
     */
    public $population_formula = null;

    /**
     * Food produced (positive) or consumed (negative) by this building.
     *
     * @var callable|null
     */
    public $food_formula = null;

    /**
     * Energy generated or consumed by this building.
     *
     * @var callable|null
     */
    public $energy_formula = null;

    /**
     * Bonus type (if any).
     */
    public string $bonus_type = '';

    /**
     * Base duration in seconds (used in lifeform building duration formula).
     */
    public int $duration_base = 0;

    /**
     * Duration growth factor per level (used in lifeform building duration formula).
     */
    public float $duration_factor = 1.0;

    /**
     * Base energy cost (used in linear energy formula: floor(level * energyBase * factor^level)).
     */
    public int $energy_base_cost = 0;

    /**
     * Bonus value per level (if any).
     */
    public float $bonus_per_level = 0.0;
}

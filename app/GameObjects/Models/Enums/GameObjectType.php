<?php

namespace OGame\GameObjects\Models\Enums;

/**
 * Enum that represents the type of game object.
 */
enum GameObjectType: string
{
    /**
     * Represents a building object (metal mine, crystal mine).
     */
    case Building = 'building';

    /**
     * Represents a station object (robotics factory, shipyard).
     */
    case Station = 'station';

    /**
     * Represents a ship (unit) object.
     */
    case Ship = 'ship';

    /**
     * Represents a defense (unit) object.
     */
    case Defense = 'defense';

    /**
     * Represents a research/technology object.
     */
    case Research = 'research';

    /**
     * Represents a lifeform building object.
     */
    case LifeformBuilding = 'lifeform_building';

    /**
     * Represents a lifeform tech/research object.
     */
    case LifeformTech = 'lifeform_tech';
}

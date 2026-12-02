<?php

namespace OGame\Enums;

enum CharacterClass: int
{
    case COLLECTOR = 1;
    case GENERAL = 2;
    case DISCOVERER = 3;

    /**
     * Get the display name of the character class.
     */
    public function getName(): string
    {
        return match($this) {
            self::COLLECTOR => (string) __('t_ingame.characterclass.collector'),
            self::GENERAL => (string) __('t_ingame.characterclass.general'),
            self::DISCOVERER => (string) __('t_ingame.characterclass.discoverer'),
        };
    }

    /**
     * Get the machine name (CSS class) of the character class.
     */
    public function getMachineName(): string
    {
        return match($this) {
            self::COLLECTOR => 'miner',
            self::GENERAL => 'warrior',
            self::DISCOVERER => 'explorer',
        };
    }

    /**
     * Get the class-specific ship ID.
     */
    public function getClassShipId(): int
    {
        return match($this) {
            self::COLLECTOR => 217, // Crawler
            self::GENERAL => 218, // Reaper
            self::DISCOVERER => 219, // Pathfinder
        };
    }

    /**
     * Get the class-specific ship name.
     */
    public function getClassShipName(): string
    {
        return match($this) {
            self::COLLECTOR => (string) __('t_ingame.characterclass.ship_crawler'),
            self::GENERAL => (string) __('t_ingame.characterclass.ship_reaper'),
            self::DISCOVERER => (string) __('t_ingame.characterclass.ship_pathfinder'),
        };
    }

    /**
     * Get the cost to change to this class (in Dark Matter).
     */
    public function getChangeCost(): int
    {
        return 500000;
    }

    /**
     * Get all character class bonuses as an array.
     *
     * @return array<int, string>
     */
    public function getBonuses(): array
    {
        return match($this) {
            self::COLLECTOR => (array) __('t_ingame.characterclass.collector_bonuses'),
            self::GENERAL => (array) __('t_ingame.characterclass.general_bonuses'),
            self::DISCOVERER => (array) __('t_ingame.characterclass.discoverer_bonuses'),
        };
    }

    /**
     * Get the ship description for this class.
     */
    public function getShipDescription(): string
    {
        return match($this) {
            self::COLLECTOR => (string) __('t_ingame.characterclass.crawler_desc'),
            self::GENERAL => (string) __('t_ingame.characterclass.reaper_desc'),
            self::DISCOVERER => (string) __('t_ingame.characterclass.pathfinder_desc'),
        };
    }
}

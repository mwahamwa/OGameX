<?php

namespace OGame\Enums;

enum AllianceClass: int
{
    case NONE = 0;
    case WARRIOR = 1;
    case TRADER = 2;
    case RESEARCHER = 3;

    /**
     * Get the human-readable display name of the alliance class.
     */
    public function getName(): string
    {
        return match($this) {
            self::NONE => (string) __('t_ingame.alliance.no_class'),
            self::WARRIOR => (string) __('t_ingame.alliance.class_warriors'),
            self::TRADER => (string) __('t_ingame.alliance.class_traders'),
            self::RESEARCHER => (string) __('t_ingame.alliance.class_researchers'),
        };
    }

    /**
     * Get the machine name / CSS selector class of the alliance class.
     */
    public function getCssClass(): string
    {
        return match($this) {
            self::NONE => 'neutral',
            self::WARRIOR => 'warrior',
            self::TRADER => 'trader',
            self::RESEARCHER => 'explorer',
        };
    }
}

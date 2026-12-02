<?php

namespace OGame\Enums;

use Illuminate\Support\Facades\Lang;

enum LifeformType: int
{
    case NONE = 0;
    case HUMANS = 1;
    case ROCKTAL = 2;
    case MECHAS = 3;
    case KAELESH = 4;

    /**
     * Get the display name of the lifeform.
     */
    public function getName(): string
    {
        $transKey = 't_lifeforms.species.' . $this->getMachineName();
        if (Lang::has($transKey)) {
            return (string) __($transKey);
        }

        return match($this) {
            self::NONE => 'None',
            self::HUMANS => 'Humans',
            self::ROCKTAL => "Rock'tal",
            self::MECHAS => 'Mechas',
            self::KAELESH => 'Kaelesh',
        };
    }

    /**
     * Get the machine name of the lifeform.
     */
    public function getMachineName(): string
    {
        return match($this) {
            self::NONE => 'none',
            self::HUMANS => 'humans',
            self::ROCKTAL => 'rocktal',
            self::MECHAS => 'mechas',
            self::KAELESH => 'kaelesh',
        };
    }

    /**
     * Get description for the lifeform.
     */
    public function getDescription(): string
    {
        $transKey = 't_lifeforms.species_descriptions.' . $this->getMachineName();
        if (Lang::has($transKey)) {
            return (string) __($transKey);
        }

        return match($this) {
            self::NONE => 'No lifeform established.',
            self::HUMANS => 'Versatile and adaptable, Humans excel in balanced development and civilian technologies.',
            self::ROCKTAL => 'Hardy subterranean dwellers, Rock\'tal maximize metal and crystal yields and natural defenses.',
            self::MECHAS => 'Cybernetic specialists, Mechas produce advanced fleets faster and with enhanced firepower.',
            self::KAELESH => 'Mystic explorers, Kaelesh master deuterium extraction and deep-space expeditions.',
        };
    }
}

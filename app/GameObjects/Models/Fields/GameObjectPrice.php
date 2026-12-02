<?php

namespace OGame\GameObjects\Models\Fields;

use OGame\Models\Resources;

class GameObjectPrice
{
    public Resources $resources;

    public function __construct(
        int $metal,
        int $crystal,
        int $deuterium,
        int $energy,
        public float $factor = 1,
        public bool $roundNearest100 = false,
        public float|null $metalFactor = null,
        public float|null $crystalFactor = null,
        public float|null $deuteriumFactor = null,
        public float|null $energyFactor = null,
        public bool $linearEnergy = false
    ) {
        $resources = new Resources($metal, $crystal, $deuterium, $energy);
        $this->resources = $resources;
    }
}

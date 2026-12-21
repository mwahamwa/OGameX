<?php

namespace Modules\Bots\Services;

use OGame\Services\PlayerService;

/**
 * Assigns varied, valid sci-fi names to planets still using generic default names
 * ("Planète mère", "Colonie", "Homeworld", "Colony", etc.) without ever overwriting custom names.
 */
class BotPlanetNamer
{
    /** @var array<int, string> */
    private const array GENERIC_NAMES = [
        'planète mère',
        'planete mere',
        'colonie',
        'homeworld',
        'colony',
        'pianeta madre',
        'colonia',
        'moederplaneet',
        'kolonie',
        '母星',
        '殖民地',
    ];

    /** @var array<int, string> */
    private const array HOMEWORLD_NAMES = [
        'Aurelia Prime',
        'Hyperion',
        'Solara Prime',
        'Vanguard',
        'Citadelle',
        'Helios',
        'Altair Prime',
        'Bastion',
        'Arkadia',
        'Kronos',
        'Polaris',
        'Orionis',
        'Valhalla',
        'Meridian',
        'Sovereign',
        'Horizon',
        'Astraea',
        'Erebus',
        'Rigel Prime',
        'Cygnus',
    ];

    /** @var array<int, string> */
    private const array COLONY_NAMES = [
        'Vespera',
        'Kyros',
        'Caelum',
        'Tarsis',
        'Kestrel',
        'Draconis',
        'Lyra',
        'Zephira',
        'Oakhaven',
        'Thalassa',
        'Borealis',
        'Kalypso',
        'Aether',
        'Obsidian',
        'Myrmidon',
        'Nebula',
        'Sable',
        'Valkyrie',
        'Caldera',
        'Cinder',
        'Duskfall',
        'Elara',
        'Fenrir',
        'Galahad',
        'Hesperia',
        'Icarus',
        'Juno',
        'Kaelen',
        'Lumen',
        'Mirage',
        'Nadir',
        'Opal',
        'Pallas',
        'Quasar',
        'Riven',
        'Siren',
        'Tempest',
        'Umbra',
        'Vesper',
        'Warden',
        'Xylar',
        'Yonder',
        'Zenith',
        'Corvus',
        'Dune',
        'Ember',
        'Frostveil',
        'Galatea',
        'Ignis',
        'Krypton',
        'Lazarus',
        'Nova',
        'Onyx',
        'Phoenix',
        'Talos',
        'Utopia',
        'Vortex',
        'Zephyr',
        'Nyx',
        'Veridia',
        'Draven',
        'Aegis',
        'Solstice',
        'Kora',
        'Tethys',
        'Vesta',
        'Ceres',
        'Elysium',
        'Arcturus',
        'Deneb',
        'Vega',
        'Capella',
        'Spica',
        'Antares',
        'Sirius',
        'Procyon',
        'Castor',
        'Pollux',
        'Regulus',
        'Bellatrix',
    ];

    /** @var array<int, string> */
    private const array SUFFIXES = ['II', 'III', 'IV', 'V', 'VI', 'VII', 'IX', 'X'];

    public function isGenericName(string $name): bool
    {
        return in_array(mb_strtolower(trim($name)), self::GENERIC_NAMES, true);
    }

    /**
     * Rename any planet belonging to $player that still carries a generic default name.
     * Never touches moons or planets with custom names.
     *
     * @param (callable(string): void)|null $logger
     */
    public function renameGenericPlanets(PlayerService $player, callable|null $logger = null, bool $dryRun = false): int
    {
        $planets = $player->planets->allPlanets();
        if ($planets === []) {
            return 0;
        }

        /** @var array<string, true> $used */
        $used = [];
        foreach ($planets as $planet) {
            $used[mb_strtolower(trim($planet->getPlanetName()))] = true;
        }

        $renamed = 0;
        foreach ($planets as $planet) {
            $currentName = $planet->getPlanetName();
            if (!$this->isGenericName($currentName)) {
                continue;
            }

            $isHomeworld = in_array(mb_strtolower(trim($currentName)), ['planète mère', 'planete mere', 'homeworld', 'pianeta madre', 'moederplaneet', '母星'], true);
            $pool = $isHomeworld ? self::HOMEWORLD_NAMES : self::COLONY_NAMES;
            $coords = $planet->getPlanetCoordinates();
            $seed = (int) sprintf('%u', crc32($player->getId() . ':' . $planet->getPlanetId() . ':' . $coords->asString()));

            $newName = $this->pickUniqueName($pool, $seed, $used);
            if ($newName === null || !$planet->isValidPlanetName($newName)) {
                continue;
            }

            $used[mb_strtolower($newName)] = true;
            $renamed++;

            if ($dryRun) {
                if ($logger) {
                    $logger("   [AUTOPILOT DRY-RUN] rename [{$coords->asString()}] {$currentName} -> {$newName}");
                }
                continue;
            }

            $planet->setPlanetName($newName, true);
            if ($logger) {
                $logger("   🌍 [Planète renommée] [{$coords->asString()}] {$currentName} -> {$newName}");
            }
        }

        return $renamed;
    }

    /**
     * @param array<int, string> $pool
     * @param array<string, true> $used
     */
    private function pickUniqueName(array $pool, int $seed, array $used): string|null
    {
        $count = count($pool);
        for ($i = 0; $i < $count; $i++) {
            $candidate = $pool[($seed + $i) % $count];
            if (!isset($used[mb_strtolower($candidate)])) {
                return $candidate;
            }
        }

        // Fallback with suffix if a player owns more planets than the base pool size
        for ($i = 0; $i < $count; $i++) {
            $base = $pool[($seed + $i) % $count];
            foreach (self::SUFFIXES as $suffix) {
                $candidate = "{$base} {$suffix}";
                if (strlen($candidate) <= 20 && !isset($used[mb_strtolower($candidate)])) {
                    return $candidate;
                }
            }
        }

        return null;
    }
}

<?php

namespace Modules\GalacticEvents\Services;

use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use Modules\GalacticEvents\Models\GalaxyAnomaly;
use OGame\Enums\DarkMatterTransactionType;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Services\DarkMatterService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;

class GalaxyAnomalyService
{
    /**
     * Request-level memoized active anomalies keyed by "galaxy:system".
     *
     * @var array<string, Collection<int, GalaxyAnomaly>>
     */
    private static array $systemAnomaliesCache = [];

    /**
     * Request-level memoized solar satellite energy multipliers keyed by "galaxy:system".
     *
     * @var array<string, float>
     */
    private static array $systemEnergyMultiplierCache = [];

    /**
     * Clear in-memory request-level anomaly caches.
     */
    public static function clearCache(): void
    {
        self::$systemAnomaliesCache = [];
        self::$systemEnergyMultiplierCache = [];
    }

    public function __construct(
        private SettingsService $settingsService,
        private DarkMatterService $darkMatterService
    ) {
    }

    /**
     * Spawn random dynamic space events and anomalies in the galaxy.
     *
     * @param int $count Number of anomalies to attempt spawning.
     * @param int $maxActiveCap Global cap on simultaneous active anomalies.
     * @return array<GalaxyAnomaly>
     */
    public function spawnRandomAnomalies(int $count = 3, int $maxActiveCap = 15): array
    {
        $currentActiveCount = GalaxyAnomaly::active()->notDepleted()->count();
        if ($currentActiveCount >= $maxActiveCap) {
            return [];
        }

        $allowedToSpawn = min($count, $maxActiveCap - $currentActiveCount);
        $spawned = [];

        $maxGalaxies = $this->settingsService->numberOfGalaxies();
        $maxSystems = 499;

        // Try to spawn near inhabited systems to ensure interaction
        $populatedSystems = Planet::where('planet_type', PlanetType::Planet->value)
            ->inRandomOrder()
            ->limit($allowedToSpawn * 3)
            ->get(['galaxy', 'system']);

        for ($i = 0; $i < $allowedToSpawn; $i++) {
            $chosen = $populatedSystems->isNotEmpty() ? $populatedSystems->pop() : null;
            if ($chosen !== null && mt_rand(1, 100) <= 75) {
                $galaxy = (int) $chosen->galaxy;
                // Place in adjacent or same system (+- 2 systems)
                $system = max(1, min($maxSystems, (int) $chosen->system + mt_rand(-2, 2)));
            } else {
                $galaxy = mt_rand(1, $maxGalaxies);
                $system = mt_rand(1, $maxSystems);
            }

            // Check if active anomaly already exists in this exact system
            $exists = GalaxyAnomaly::forSystem($galaxy, $system)
                ->active()
                ->notDepleted()
                ->exists();

            if ($exists) {
                continue;
            }

            // Weighted type selection:
            // 35% ancient_wreckage, 25% solar_flare, 20% ion_storm, 20% gravitational_rift
            $roll = mt_rand(1, 100);
            if ($roll <= 35) {
                $type = GalaxyAnomaly::TYPE_ANCIENT_WRECKAGE;
                $position = 16;
                $intensity = mt_rand(40, 100);
                $multiplier = $intensity / 50.0;

                $properties = [
                    'metal' => (int) round(mt_rand(50000, 300000) * $multiplier),
                    'crystal' => (int) round(mt_rand(30000, 180000) * $multiplier),
                    'deuterium' => (int) round(mt_rand(15000, 90000) * $multiplier),
                    'dark_matter' => (mt_rand(1, 100) <= 40) ? mt_rand(250, 1250) : 0,
                    'bonus_ship' => (mt_rand(1, 100) <= 30) ? 'cruiser' : null,
                    'bonus_ship_amount' => (mt_rand(1, 100) <= 30) ? mt_rand(1, 3) : 0,
                ];
                $durationHours = mt_rand(4, 12);
            } elseif ($roll <= 60) {
                $type = GalaxyAnomaly::TYPE_SOLAR_FLARE;
                $position = 16;
                $intensity = mt_rand(30, 90);
                $properties = [
                    'energy_bonus_percent' => 50, // +50% solar satellite energy
                ];
                $durationHours = mt_rand(3, 8);
            } elseif ($roll <= 80) {
                $type = GalaxyAnomaly::TYPE_ION_STORM;
                $position = 16;
                $intensity = mt_rand(40, 80);
                $properties = [
                    'speed_modifier_percent' => -15, // -15% speed in this system due to ion turbulence
                    'energy_discharge_deut' => mt_rand(5000, 25000),
                ];
                $durationHours = mt_rand(2, 6);
            } else {
                $type = GalaxyAnomaly::TYPE_GRAVITATIONAL_RIFT;
                $position = 16;
                $intensity = mt_rand(50, 100);
                $properties = [
                    'dark_matter' => mt_rand(500, 2500),
                    'hyperespace_shortcut' => true,
                ];
                $durationHours = mt_rand(2, 5);
            }

            $startsAt = Date::now();
            $expiresAt = Date::now()->addHours($durationHours);

            $anomaly = new GalaxyAnomaly();
            $anomaly->galaxy = $galaxy;
            $anomaly->system = $system;
            $anomaly->position = $position;
            $anomaly->type = $type;
            $anomaly->intensity = $intensity;
            $anomaly->properties = $properties;
            $anomaly->is_depleted = false;
            $anomaly->starts_at = $startsAt;
            $anomaly->expires_at = $expiresAt;
            $anomaly->save();

            $spawned[] = $anomaly;
        }

        if ($spawned !== []) {
            self::clearCache();
        }

        return $spawned;
    }

    /**
     * Clean up expired or long-depleted anomalies.
     *
     * @return int Number of deleted anomalies.
     */
    public function cleanupExpiredAnomalies(): int
    {
        $thresholdExpired = Date::now()->subHours(24);
        $thresholdDepleted = Date::now()->subHours(12);

        $deleted = GalaxyAnomaly::where('expires_at', '<', $thresholdExpired)
            ->orWhere(function ($query) use ($thresholdDepleted) {
                $query->where('is_depleted', true)
                    ->where('updated_at', '<', $thresholdDepleted);
            })
            ->delete();

        if ($deleted > 0) {
            self::clearCache();
        }

        return $deleted;
    }

    /**
     * Get active anomalies for a given solar system.
     *
     * @param int $galaxy
     * @param int $system
     * @return Collection<int, GalaxyAnomaly>
     */
    public function getAnomaliesForSystem(int $galaxy, int $system): Collection
    {
        $cacheKey = "{$galaxy}:{$system}";
        if (!isset(self::$systemAnomaliesCache[$cacheKey])) {
            self::$systemAnomaliesCache[$cacheKey] = GalaxyAnomaly::forSystem($galaxy, $system)
                ->active()
                ->notDepleted()
                ->get();
        }

        return self::$systemAnomaliesCache[$cacheKey];
    }

    /**
     * Find active, non-depleted anomaly at exact coordinates (galaxy, system, position).
     *
     * @param int $galaxy
     * @param int $system
     * @param int $position
     * @return GalaxyAnomaly|null
     */
    public function findActiveAnomalyForCoordinates(int $galaxy, int $system, int $position): GalaxyAnomaly|null
    {
        return GalaxyAnomaly::forCoordinates($galaxy, $system, $position)
            ->active()
            ->notDepleted()
            ->first();
    }

    /**
     * Get solar satellite energy multiplier for a given planet coordinates.
     * Returns 1.5 if a Solar Flare anomaly is currently active in the system, 1.0 otherwise.
     *
     * @param int $galaxy
     * @param int $system
     * @return float
     */
    public function getSystemEnergyMultiplier(int $galaxy, int $system): float
    {
        $cacheKey = "{$galaxy}:{$system}";
        if (!isset(self::$systemEnergyMultiplierCache[$cacheKey])) {
            $hasSolarFlare = $this->getAnomaliesForSystem($galaxy, $system)
                ->contains(static fn (GalaxyAnomaly $anomaly): bool => $anomaly->type === GalaxyAnomaly::TYPE_SOLAR_FLARE);

            self::$systemEnergyMultiplierCache[$cacheKey] = $hasSolarFlare ? 1.5 : 1.0;
        }

        return self::$systemEnergyMultiplierCache[$cacheKey];
    }

    /**
     * Resolve exploration of an anomaly during an expedition mission.
     *
     * @param FleetMission $mission
     * @param GalaxyAnomaly $anomaly
     * @param PlayerService $player
     * @return array{
     *     type: string,
     *     metal: int,
     *     crystal: int,
     *     deuterium: int,
     *     dark_matter: int,
     *     ships_gained: UnitCollection,
     *     message_subject: string,
     *     message_body: string
     * }
     */
    public function resolveExpeditionAnomaly(FleetMission $mission, GalaxyAnomaly $anomaly, PlayerService $player): array
    {
        $properties = $anomaly->properties ?? [];
        $shipsGained = new UnitCollection();

        $metal = (int) ($properties['metal'] ?? 0);
        $crystal = (int) ($properties['crystal'] ?? 0);
        $deuterium = (int) ($properties['deuterium'] ?? 0);
        $darkMatter = (int) ($properties['dark_matter'] ?? 0);

        // Load bonus ships if present
        if (!empty($properties['bonus_ship']) && !empty($properties['bonus_ship_amount'])) {
            try {
                $shipObj = ObjectService::getUnitObjectByMachineName((string) $properties['bonus_ship']);
                $shipsGained->addUnit($shipObj, (int) $properties['bonus_ship_amount']);
            } catch (Exception $e) {
                Log::warning("Could not add bonus ship from anomaly: " . $e->getMessage());
            }
        }

        // Add resources to the returning fleet
        $mission->metal += $metal;
        $mission->crystal += $crystal;
        $mission->deuterium += $deuterium;
        $mission->save();

        // Credit dark matter directly to player if awarded
        if ($darkMatter > 0) {
            $this->darkMatterService->credit(
                $player->getUser(),
                $darkMatter,
                DarkMatterTransactionType::EXPEDITION->value,
                'Exploration anomalie galactique #' . $anomaly->id
            );
        }

        // Mark anomaly as depleted
        $anomaly->markAsDepleted($player->getId());
        self::clearCache();

        $typeName = match ($anomaly->type) {
            GalaxyAnomaly::TYPE_ANCIENT_WRECKAGE => __('t_ingame.anomalies.type_ancient_wreckage'),
            GalaxyAnomaly::TYPE_GRAVITATIONAL_RIFT => __('t_ingame.anomalies.type_gravitational_rift'),
            GalaxyAnomaly::TYPE_ION_STORM => __('t_ingame.anomalies.type_ion_storm'),
            default => __('t_ingame.anomalies.type_solar_flare'),
        };

        $subject = __('t_ingame.anomalies.report_subject', ['type' => $typeName]);
        $body = __('t_ingame.anomalies.report_body', [
            'type' => $typeName,
            'coords' => "{$anomaly->galaxy}:{$anomaly->system}:{$anomaly->position}",
            'metal' => number_format($metal),
            'crystal' => number_format($crystal),
            'deut' => number_format($deuterium),
            'dm' => number_format($darkMatter),
        ]);

        return [
            'type' => $anomaly->type,
            'metal' => $metal,
            'crystal' => $crystal,
            'deuterium' => $deuterium,
            'dark_matter' => $darkMatter,
            'ships_gained' => $shipsGained,
            'message_subject' => $subject,
            'message_body' => $body,
        ];
    }
}

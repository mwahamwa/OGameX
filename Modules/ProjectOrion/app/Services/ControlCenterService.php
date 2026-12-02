<?php

namespace Modules\ProjectOrion\Services;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\ProjectOrion\Models\OrionControlBuilding;
use OGame\Models\Resources;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use RuntimeException;

class ControlCenterService
{
    /**
     * Per-request cache of Control Center buildings keyed by user ID.
     *
     * @var array<int, array<string, OrionControlBuilding>>
     */
    private static array $buildingsCache = [];

    public function __construct(
        private SettingsService $settingsService
    ) {
    }

    /**
     * Clear all per-request static caches (called by OctaneResetStateListener).
     */
    public static function clearCache(): void
    {
        self::$buildingsCache = [];
    }

    /**
     * Get the static configuration definitions for all 9 Control Center structures.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getBuildingsDefinition(): array
    {
        /** @var array<string, array<string, mixed>> $definitions */
        $definitions = config('projectorion.control_center.buildings', []);

        return $definitions;
    }

    /**
     * Get all Control Center building models for a user, processing any finished upgrades.
     *
     * @return array<string, OrionControlBuilding>
     */
    public function getUserBuildings(int $userId): array
    {
        if (isset(self::$buildingsCache[$userId])) {
            return self::$buildingsCache[$userId];
        }

        $definitions = $this->getBuildingsDefinition();
        $rows = OrionControlBuilding::where('user_id', $userId)->get()->keyBy('building_key');
        $nowTs = (int) Date::now()->timestamp;
        $result = [];

        foreach (array_keys($definitions) as $key) {
            /** @var OrionControlBuilding|null $record */
            $record = $rows->get($key);
            if ($record === null) {
                $record = new OrionControlBuilding([
                    'user_id' => $userId,
                    'building_key' => $key,
                    'level' => 0,
                ]);
            } elseif ($record->upgrade_ends_at !== null && $record->upgrade_ends_at <= $nowTs) {
                $record = $this->finalizeUpgrade($record);
            }

            $result[$key] = $record;
        }

        self::$buildingsCache[$userId] = $result;

        return $result;
    }

    /**
     * Get current level of a Control Center sub-building for a user.
     */
    public function getBuildingLevel(int $userId, string $buildingKey): int
    {
        $buildings = $this->getUserBuildings($userId);

        return isset($buildings[$buildingKey]) ? (int) $buildings[$buildingKey]->level : 0;
    }

    /**
     * Calculate the effective bonus value (decimal, e.g. 0.02 = +2%) for a Control Center sub-building.
     */
    public function getBuildingBonus(int $userId, string $buildingKey): float
    {
        $definitions = $this->getBuildingsDefinition();
        if (!isset($definitions[$buildingKey])) {
            return 0.0;
        }

        $def = $definitions[$buildingKey];
        $level = $this->getBuildingLevel($userId, $buildingKey);
        $rawBonus = $level * (float) ($def['bonus_per_level'] ?? 0.0);
        $maxBonus = $def['max_bonus'] ?? null;

        if ($maxBonus !== null) {
            return min((float) $maxBonus, $rawBonus);
        }

        return $rawBonus;
    }

    /**
     * Calculate the upgrade cost for a Control Center sub-building at a given target level.
     */
    public function getUpgradeCost(string $buildingKey, int $targetLevel): Resources
    {
        $definitions = $this->getBuildingsDefinition();
        if (!isset($definitions[$buildingKey]) || $targetLevel <= 0) {
            return new Resources(0, 0, 0, 0);
        }

        $baseCost = $definitions[$buildingKey]['base_cost'] ?? [];
        $factor = (float) config('projectorion.control_center.cost_factor', 1.5);
        $multiplier = $factor ** ($targetLevel - 1);

        $metal = (int) floor(((int) ($baseCost['metal'] ?? 0)) * $multiplier);
        $crystal = (int) floor(((int) ($baseCost['crystal'] ?? 0)) * $multiplier);
        $deuterium = (int) floor(((int) ($baseCost['deuterium'] ?? 0)) * $multiplier);

        return new Resources($metal, $crystal, $deuterium, 0);
    }

    /**
     * Calculate construction duration in seconds for upgrading a Control Center structure from a planet.
     */
    public function getUpgradeDuration(PlanetService $planet, Resources $cost): int
    {
        $roboticsLevel = $planet->getObjectLevel('robot_factory');
        $naniteLevel = $planet->getObjectLevel('nano_factory');
        $universeSpeed = max(1, $this->settingsService->economySpeed() * $this->settingsService->constructionSpeed());

        $totalResources = $cost->metal->get() + $cost->crystal->get();
        $hours = $totalResources / (2500 * (1 + $roboticsLevel) * $universeSpeed * (2 ** $naniteLevel));
        $seconds = (int) floor($hours * 3600);

        $minTime = $this->settingsService->minimumConstructionTimeOn() ? 1 : 0;

        return max($minTime, $seconds);
    }

    /**
     * Check whether the player has unlocked Orion (at least one planet with IAS >= 1).
     */
    public function hasUnlockedOrion(PlayerService $player): bool
    {
        foreach ($player->planets->allPlanets() as $planet) {
            if ($planet->getObjectLevel('interstellar_anomaly_scanner') >= 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get sum of IAS levels across all planets owned by the player (Official OGame Anomaly Level).
     */
    public function getTotalIasLevel(PlayerService $player): int
    {
        $total = 0;
        foreach ($player->planets->allPlanets() as $planet) {
            if (!$planet->isPlanet()) {
                continue;
            }
            $total += max(0, $planet->getObjectLevel('interstellar_anomaly_scanner'));
        }

        return $total;
    }

    /**
     * Get highest single-planet IAS level owned by the player.
     */
    public function getHighestSinglePlanetIasLevel(PlayerService $player): int
    {
        $max = 0;
        foreach ($player->planets->allPlanets() as $planet) {
            $lvl = $planet->getObjectLevel('interstellar_anomaly_scanner');
            if ($lvl > $max) {
                $max = $lvl;
            }
        }

        return $max;
    }

    /**
     * Get the total empire Anomaly Level = SUM(SAI) across all planets.
     */
    public function getMaxIasLevel(PlayerService $player): int
    {
        return $this->getTotalIasLevel($player);
    }

    /**
     * Get maximum candidate missions revealed per scan (Base 3 + scanner_range_enhancer level).
     */
    public function getMaxScanResults(int $userId): int
    {
        $base = (int) config('projectorion.control_center.buildings.scanner_range_enhancer.base_value', 3);
        $perLevel = (int) config('projectorion.control_center.buildings.scanner_range_enhancer.scan_results_per_level', 1);

        return max(1, $base + ($this->getBuildingLevel($userId, 'scanner_range_enhancer') * $perLevel));
    }

    /**
     * Get simultaneous active anomaly discovery limit (Base 3 + tactical_coordination_hub level).
     */
    public function getAnomalyDiscoveryLimit(int $userId): int
    {
        $base = (int) config('projectorion.control_center.buildings.tactical_coordination_hub.base_value', 3);
        $perLevel = (int) config('projectorion.control_center.buildings.tactical_coordination_hub.discovery_limit_per_level', 1);

        return max(1, $base + ($this->getBuildingLevel($userId, 'tactical_coordination_hub') * $perLevel));
    }

    /**
     * Build a structured overview of all 9 global Control Center bonuses for the UI.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getGlobalBonusesSummary(int $userId): array
    {
        $definitions = $this->getBuildingsDefinition();
        $records = $this->getUserBuildings($userId);
        $summary = [];

        foreach ($definitions as $key => $def) {
            $level = (int) ($records[$key]->level ?? 0);
            $bonusType = (string) ($def['bonus_type'] ?? 'percent_positive');
            $bonusDecimal = $this->getBuildingBonus($userId, $key);
            $bonusPercent = round($bonusDecimal * 100, 2);

            if ($key === 'scanner_range_enhancer') {
                $effectiveCount = $this->getMaxScanResults($userId);
                $valueLabel = (string) $effectiveCount . ' (' . ($bonusPercent > 0 ? '+' . $bonusPercent . '% SAI' : '+0% SAI') . ')';
            } elseif ($key === 'tactical_coordination_hub') {
                $effectiveCount = $this->getAnomalyDiscoveryLimit($userId);
                $valueLabel = (string) $effectiveCount . ' (+' . $bonusPercent . '%)';
            } elseif ($bonusType === 'cost_reduction') {
                $valueLabel = '-' . $bonusPercent . '%';
            } else {
                $valueLabel = '+' . $bonusPercent . '%';
            }

            $summary[] = [
                'key' => $key,
                'slot' => (int) ($def['slot'] ?? 0),
                'category' => (string) ($def['category'] ?? 'building'),
                'unlock_anomaly_level' => (int) ($def['unlock_anomaly_level'] ?? 1),
                'level' => $level,
                'bonus_type' => $bonusType,
                'bonus_percent' => $bonusPercent,
                'value_label' => $valueLabel,
            ];
        }

        return $summary;
    }

    /**
     * Build structured view data for all 9 Control Center buildings & researches for the UI.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getBuildingsViewData(PlayerService $player, PlanetService $currentPlanet): array
    {
        $userId = $player->getId();
        $totalIasLevel = $this->getTotalIasLevel($player);
        $definitions = $this->getBuildingsDefinition();
        $records = $this->getUserBuildings($userId);

        $activeKey = null;
        foreach ($records as $key => $record) {
            if ($record->upgrade_ends_at !== null) {
                $activeKey = $key;
                break;
            }
        }

        $items = [];
        foreach ($definitions as $key => $def) {
            $record = $records[$key];
            $level = (int) $record->level;
            $maxLevel = (int) ($def['max_level'] ?? 100);
            $nextLevel = $level + 1;
            $isMax = $level >= $maxLevel;
            $cost = $isMax ? new Resources(0, 0, 0, 0) : $this->getUpgradeCost($key, $nextLevel);
            $duration = $isMax ? 0 : $this->getUpgradeDuration($currentPlanet, $cost);
            $bonusPerLevel = (float) ($def['bonus_per_level'] ?? 0.0);
            $maxBonus = $def['max_bonus'] ?? null;

            $currentBonus = $level * $bonusPerLevel;
            $nextBonus = ($level + 1) * $bonusPerLevel;
            if ($maxBonus !== null) {
                $currentBonus = min((float) $maxBonus, $currentBonus);
                $nextBonus = min((float) $maxBonus, $nextBonus);
            }

            $unlockLevel = (int) ($def['unlock_anomaly_level'] ?? 1);
            $baseValue = (int) ($def['base_value'] ?? 0);

            $items[] = [
                'key' => $key,
                'slot' => (int) ($def['slot'] ?? 0),
                'sprite_col' => (int) ($def['sprite_col'] ?? 0),
                'category' => (string) ($def['category'] ?? 'building'),
                'official_key' => (string) ($def['official_key'] ?? $key),
                'unlock_anomaly_level' => $unlockLevel,
                'is_unlocked_by_level' => $totalIasLevel >= $unlockLevel,
                'base_value' => $baseValue,
                'effective_count' => $baseValue > 0 ? ($baseValue + $level) : 0,
                'level' => $level,
                'max_level' => $maxLevel,
                'is_max' => $isMax,
                'bonus_type' => (string) ($def['bonus_type'] ?? 'percent_positive'),
                'bonus_per_level_percent' => round($bonusPerLevel * 100, 2),
                'current_bonus_percent' => round($currentBonus * 100, 2),
                'next_bonus_percent' => round($nextBonus * 100, 2),
                'cost' => $cost,
                'duration' => $duration,
                'can_afford' => !$isMax && $currentPlanet->hasResources($cost),
                'is_upgrading' => $record->upgrade_ends_at !== null,
                'upgrade_ends_at' => $record->upgrade_ends_at,
                'another_upgrading' => $activeKey !== null && $activeKey !== $key,
                'techtree_rows' => $this->buildTechtreeRows($key, $def, 15),
            ];
        }

        return $items;
    }

    /**
     * Build progression table rows (% or count + cost) for the Control Center Techtree modal.
     *
     * @param array<string, mixed> $def
     * @return array<int, array<string, mixed>>
     */
    private function buildTechtreeRows(string $key, array $def, int $maxRows = 15): array
    {
        $rows = [];
        $bonusPerLevel = (float) ($def['bonus_per_level'] ?? 0.0);
        $maxBonus = $def['max_bonus'] ?? null;
        $bonusType = (string) ($def['bonus_type'] ?? 'percent_positive');
        $baseValue = (int) ($def['base_value'] ?? 0);

        for ($lvl = 1; $lvl <= $maxRows; $lvl++) {
            $raw = $lvl * $bonusPerLevel;
            if ($maxBonus !== null) {
                $raw = min((float) $maxBonus, $raw);
            }
            $pct = round($raw * 100, 2);
            $cost = $this->getUpgradeCost($key, $lvl);

            $rows[] = [
                'level' => $lvl,
                'value_display' => $baseValue > 0
                    ? (string) ($baseValue + $lvl) . ' (+' . $pct . '%)'
                    : (($bonusType === 'cost_reduction' ? '-' : '+') . $pct . '%'),
                'metal' => (int) $cost->metal->get(),
                'crystal' => (int) $cost->crystal->get(),
                'deuterium' => (int) $cost->deuterium->get(),
            ];
        }

        return $rows;
    }

    /**
     * Start upgrading a Control Center sub-building using resources from the active planet.
     *
     * @return array{success: bool, message: string, building_key: string, level: int, upgrade_ends_at: int|null}
     */
    public function startUpgrade(PlayerService $player, PlanetService $planet, string $buildingKey): array
    {
        $definitions = $this->getBuildingsDefinition();
        if (!isset($definitions[$buildingKey])) {
            throw new RuntimeException(__('projectorion::t_orion.errors.invalid_building'));
        }

        if (!$planet->isPlanet()) {
            throw new RuntimeException(__('projectorion::t_orion.errors.planet_only'));
        }

        if (!$this->hasUnlockedOrion($player)) {
            throw new RuntimeException(__('projectorion::t_orion.errors.ias_required'));
        }

        $userId = $player->getId();
        $def = $definitions[$buildingKey];
        $unlockLevel = (int) ($def['unlock_anomaly_level'] ?? 1);
        $totalIasLevel = $this->getTotalIasLevel($player);
        if ($totalIasLevel < $unlockLevel) {
            throw new RuntimeException(__('projectorion::t_orion.errors.anomaly_level_required', [
                'level' => $unlockLevel,
                'current' => $totalIasLevel,
            ]));
        }

        $maxLevel = (int) ($def['max_level'] ?? 100);
        $nowTs = (int) Date::now()->timestamp;

        // Flush existing buildings first so any completed upgrade settles before starting a new one.
        $this->getUserBuildings($userId);

        return DB::transaction(function () use ($userId, $planet, $buildingKey, $maxLevel, $nowTs): array {
            $activeUpgrade = OrionControlBuilding::where('user_id', $userId)
                ->whereNotNull('upgrade_ends_at')
                ->lockForUpdate()
                ->first();

            if ($activeUpgrade !== null) {
                throw new RuntimeException(__('projectorion::t_orion.errors.upgrade_in_progress'));
            }

            /** @var OrionControlBuilding|null $record */
            $record = OrionControlBuilding::where('user_id', $userId)
                ->where('building_key', $buildingKey)
                ->lockForUpdate()
                ->first();

            if ($record === null) {
                $record = OrionControlBuilding::create([
                    'user_id' => $userId,
                    'building_key' => $buildingKey,
                    'level' => 0,
                ]);
            }

            if ($record->level >= $maxLevel) {
                throw new RuntimeException(__('projectorion::t_orion.errors.max_level_reached'));
            }

            $nextLevel = $record->level + 1;
            $cost = $this->getUpgradeCost($buildingKey, $nextLevel);
            if (!$planet->hasResources($cost)) {
                throw new RuntimeException(__('projectorion::t_orion.errors.not_enough_resources'));
            }

            $duration = $this->getUpgradeDuration($planet, $cost);
            $planet->deductResources($cost, true);

            if ($duration <= 0) {
                $record->level = $nextLevel;
                $record->upgrading_planet_id = null;
                $record->upgrade_started_at = null;
                $record->upgrade_ends_at = null;
                $record->save();
            } else {
                $record->upgrading_planet_id = $planet->getPlanetId();
                $record->upgrade_started_at = $nowTs;
                $record->upgrade_ends_at = $nowTs + $duration;
                $record->save();
            }

            unset(self::$buildingsCache[$userId]);

            return [
                'success' => true,
                'message' => $duration <= 0
                    ? __('projectorion::t_orion.messages.upgrade_completed', ['level' => $nextLevel])
                    : __('projectorion::t_orion.messages.upgrade_started'),
                'building_key' => $buildingKey,
                'level' => (int) $record->level,
                'upgrade_ends_at' => $record->upgrade_ends_at,
            ];
        });
    }

    /**
     * Cancel an active Control Center upgrade and refund 100% of resources to the originating planet.
     *
     * @return array{success: bool, message: string}
     */
    public function cancelUpgrade(PlayerService $player, string $buildingKey): array
    {
        $userId = $player->getId();

        return DB::transaction(function () use ($userId, $player, $buildingKey): array {
            /** @var OrionControlBuilding|null $record */
            $record = OrionControlBuilding::where('user_id', $userId)
                ->where('building_key', $buildingKey)
                ->whereNotNull('upgrade_ends_at')
                ->lockForUpdate()
                ->first();

            if ($record === null) {
                throw new RuntimeException(__('projectorion::t_orion.errors.no_active_upgrade'));
            }

            $refundCost = $this->getUpgradeCost($buildingKey, $record->level + 1);
            $refundPlanet = null;
            if ($record->upgrading_planet_id !== null) {
                foreach ($player->planets->allPlanets() as $candidate) {
                    if ($candidate->getPlanetId() === $record->upgrading_planet_id) {
                        $refundPlanet = $candidate;
                        break;
                    }
                }
            }

            if ($refundPlanet === null) {
                $refundPlanet = $player->planets->current();
            }

            $refundPlanet->addResources($refundCost, true);

            $record->upgrading_planet_id = null;
            $record->upgrade_started_at = null;
            $record->upgrade_ends_at = null;
            $record->save();

            unset(self::$buildingsCache[$userId]);

            return [
                'success' => true,
                'message' => __('projectorion::t_orion.messages.upgrade_cancelled'),
            ];
        });
    }

    /**
     * Finalize a finished upgrade atomically.
     */
    private function finalizeUpgrade(OrionControlBuilding $record): OrionControlBuilding
    {
        return DB::transaction(function () use ($record): OrionControlBuilding {
            /** @var OrionControlBuilding|null $locked */
            $locked = OrionControlBuilding::where('id', $record->id)
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                return $record;
            }

            $nowTs = (int) Date::now()->timestamp;
            if ($locked->upgrade_ends_at !== null && $locked->upgrade_ends_at <= $nowTs) {
                $locked->level++;
                $locked->upgrading_planet_id = null;
                $locked->upgrade_started_at = null;
                $locked->upgrade_ends_at = null;
                $locked->save();
            }

            return $locked;
        });
    }
}

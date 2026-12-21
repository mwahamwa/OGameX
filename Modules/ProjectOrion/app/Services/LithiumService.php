<?php

namespace Modules\ProjectOrion\Services;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\ProjectOrion\Models\OrionPlanetConverter;
use Modules\ProjectOrion\Models\OrionProfile;
use OGame\Enums\LifeformType;
use OGame\Models\Resources;
use OGame\Services\LifeformService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use RuntimeException;

class LithiumService
{
    /**
     * Per-request cache of OrionProfile indexed by user_id.
     *
     * @var array<int, OrionProfile>
     */
    private static array $profileCache = [];

    /**
     * Per-request cache of OrionPlanetConverter indexed by planet_id.
     *
     * @var array<int, OrionPlanetConverter|null>
     */
    private static array $converterCache = [];

    /**
     * Per-request cache of all active converters indexed by user_id -> planet_id.
     *
     * @var array<int, array<int, OrionPlanetConverter>>
     */
    private static array $userConvertersCache = [];

    public function __construct(
        private ControlCenterService $controlCenterService,
        private LifeformService $lifeformService
    ) {
    }

    /**
     * Clear all per-request static caches (called by OctaneResetStateListener).
     */
    public static function clearCache(): void
    {
        self::$profileCache = [];
        self::$converterCache = [];
        self::$userConvertersCache = [];
    }

    /**
     * Retrieve (or initialize) the user's Orion profile.
     */
    public function getProfile(int $userId): OrionProfile
    {
        if (isset(self::$profileCache[$userId])) {
            return self::$profileCache[$userId];
        }

        /** @var OrionProfile $profile */
        $profile = OrionProfile::firstOrCreate(
            ['user_id' => $userId],
            [
                'lithium' => 0.0,
                'total_lithium_earned' => 0.0,
                'total_lithium_spent' => 0.0,
            ]
        );

        self::$profileCache[$userId] = $profile;

        return $profile;
    }

    /**
     * Get the user's current account-wide Lithium balance.
     */
    public function getLithiumBalance(int $userId): float
    {
        return (float) $this->getProfile($userId)->lithium;
    }

    /**
     * Atomically credit Lithium to a user's account-wide pool.
     */
    public function creditLithium(int $userId, float $amount): float
    {
        if ($amount <= 0) {
            return $this->getLithiumBalance($userId);
        }

        return DB::transaction(function () use ($userId, $amount): float {
            $profile = OrionProfile::where('user_id', $userId)->lockForUpdate()->first();
            if ($profile === null) {
                $profile = OrionProfile::create([
                    'user_id' => $userId,
                    'lithium' => $amount,
                    'total_lithium_earned' => $amount,
                    'total_lithium_spent' => 0.0,
                ]);
            } else {
                $profile->lithium = (float) $profile->lithium + $amount;
                $profile->total_lithium_earned = (float) $profile->total_lithium_earned + $amount;
                $profile->save();
            }

            self::$profileCache[$userId] = $profile;

            return (float) $profile->lithium;
        });
    }

    /**
     * Atomically spend Lithium from a user's account-wide pool.
     */
    public function spendLithium(int $userId, float $amount): bool
    {
        if ($amount <= 0) {
            return true;
        }

        return DB::transaction(function () use ($userId, $amount): bool {
            $profile = OrionProfile::where('user_id', $userId)->lockForUpdate()->first();
            if ($profile === null || (float) $profile->lithium < $amount) {
                return false;
            }

            $profile->lithium = max(0.0, (float) $profile->lithium - $amount);
            $profile->total_lithium_spent = (float) $profile->total_lithium_spent + $amount;
            $profile->save();

            self::$profileCache[$userId] = $profile;

            return true;
        });
    }

    /**
     * Grant the one-time Lithium reward when an IAS level completes.
     */
    public function grantIasLevelBonus(int $userId, int $newLevel): float
    {
        if ($newLevel <= 0) {
            return 0.0;
        }

        $multiplier = (int) config('projectorion.ias.level_up_lithium_bonus_multiplier', 100);
        $bonus = (float) ($newLevel * $multiplier);
        $this->creditLithium($userId, $bonus);

        return $bonus;
    }

    /**
     * Calculate hourly Lithium conversion capacity for a given IAS level.
     * Matches official OGame PTS values: 220/h at Lv.1, 12,531/h at Lv.15.
     */
    public function getHourlyLithiumRate(int $iasLevel, int $scannerRangeLevel = 0): int
    {
        if ($iasLevel <= 0) {
            return 0;
        }

        $base = (float) config('projectorion.ias.base_hourly_lithium', 220);
        $growth = (float) config('projectorion.ias.hourly_growth_factor', 1.1);
        $rangeBonus = 1.0 + ($scannerRangeLevel * (float) config('projectorion.control_center.buildings.scanner_range_enhancer.bonus_per_level', 0.02));

        return (int) floor($base * $iasLevel * ($growth ** ($iasLevel - 1)) * $rangeBonus);
    }

    /**
     * Get the source units required to produce 1 Lithium.
     */
    public function getConversionRatio(string $resource): int
    {
        $ratios = config('projectorion.conversion_ratios', [
            'deuterium' => 1,
            'crystal' => 2,
            'metal' => 3,
            'food' => 100,
        ]);

        if (!isset($ratios[$resource])) {
            throw new RuntimeException("Unsupported Lithium conversion resource: {$resource}");
        }

        return (int) $ratios[$resource];
    }

    /**
     * Get all supported conversion resources and their ratios.
     *
     * @return array<string, int>
     */
    public function getSupportedResources(): array
    {
        /** @var array<string, int> $ratios */
        $ratios = config('projectorion.conversion_ratios', [
            'deuterium' => 1,
            'crystal' => 2,
            'metal' => 3,
            'food' => 100,
        ]);

        return $ratios;
    }

    /**
     * Get the converter record for a planet (if configured).
     */
    /**
     * Batch-preload planet Lithium converters for multiple planets in a single SQL query.
     *
     * @param array<int, int> $planetIds
     */
    public static function preloadConvertersForPlanets(array $planetIds): void
    {
        $missing = [];
        foreach ($planetIds as $id) {
            if ($id > 0 && !array_key_exists($id, self::$converterCache)) {
                $missing[] = $id;
            }
        }
        if ($missing === []) {
            return;
        }

        foreach ($missing as $id) {
            self::$converterCache[$id] = null;
        }

        $rows = OrionPlanetConverter::whereIn('planet_id', $missing)->get();
        foreach ($rows as $row) {
            self::$converterCache[(int) $row->planet_id] = $row;
        }
    }

    public function getPlanetConverter(int $planetId): OrionPlanetConverter|null
    {
        if (array_key_exists($planetId, self::$converterCache)) {
            return self::$converterCache[$planetId];
        }

        /** @var OrionPlanetConverter|null $converter */
        $converter = OrionPlanetConverter::where('planet_id', $planetId)->first();
        self::$converterCache[$planetId] = $converter;

        return $converter;
    }

    /**
     * Configure or pause the active Lithium converter on a planet.
     */
    public function setPlanetConverter(PlanetService $planet, string|null $resource, int $ratePercent = 100): OrionPlanetConverter
    {
        if (!$planet->isPlanet()) {
            throw new RuntimeException(__('projectorion::t_orion.errors.planet_only'));
        }

        if ($planet->getObjectLevel('interstellar_anomaly_scanner') < 1) {
            throw new RuntimeException(__('projectorion::t_orion.errors.ias_required_planet'));
        }

        if ($resource !== null && $resource !== '' && $resource !== 'none' && !array_key_exists($resource, $this->getSupportedResources())) {
            throw new RuntimeException(__('projectorion::t_orion.errors.invalid_resource'));
        }

        $normalizedResource = ($resource === '' || $resource === 'none') ? null : $resource;
        if ($normalizedResource === 'food') {
            $lifeform = $this->lifeformService->getLifeform($planet->getPlanet());
            if ($lifeform->lifeform_type === LifeformType::NONE) {
                throw new RuntimeException(__('projectorion::t_orion.errors.lifeform_required_for_food'));
            }
        }

        $ratePercent = max(0, min(100, $ratePercent));

        // Flush pending resource updates & conversion at the previous rate before switching.
        $planet->updateResources(true);

        $player = $planet->getPlayer();
        if ($player === null) {
            throw new RuntimeException('Planet has no owner.');
        }

        $converter = OrionPlanetConverter::updateOrCreate(
            ['planet_id' => $planet->getPlanetId()],
            [
                'user_id' => $player->getId(),
                'conversion_resource' => $normalizedResource,
                'conversion_rate_percent' => $ratePercent,
                'last_converted_at' => (int) Date::now()->timestamp,
            ]
        );

        self::$converterCache[$planet->getPlanetId()] = $converter;
        unset(self::$userConvertersCache[$player->getId()]);

        return $converter;
    }

    /**
     * Convert planet resources into Lithium for an elapsed interval during PlanetService::updateResourcesUntil().
     * Never deducts below zero available resources. Caller saves planet when $save_planet is true.
     */
    public function processPlanetConversion(PlanetService $planet, int $secondsElapsed, int $untilTime): float
    {
        if ($secondsElapsed <= 0 || !$planet->isPlanet()) {
            return 0.0;
        }

        $iasLevel = $planet->getObjectLevel('interstellar_anomaly_scanner');
        if ($iasLevel <= 0) {
            return 0.0;
        }

        $converter = $this->getPlanetConverter($planet->getPlanetId());
        if ($converter === null || $converter->conversion_resource === null || $converter->conversion_rate_percent <= 0) {
            return 0.0;
        }

        $owner = $planet->getPlayer();
        if ($owner !== null && $owner->isInVacationMode()) {
            return 0.0;
        }

        $userId = $planet->getPlayer()?->getId();
        if ($userId !== null && $owner !== null) {
            $weeklyCap = $this->getWeeklyStorageCap($owner);
            if ($weeklyCap > 0 && $this->getLithiumBalance($userId) >= $weeklyCap) {
                return 0.0;
            }
        }

        $resource = $converter->conversion_resource;
        $ratio = $this->getConversionRatio($resource);
        $userId = (int) $converter->user_id;

        $scannerRangeLevel = $this->controlCenterService->getBuildingLevel($userId, 'scanner_range_enhancer');
        $conversionDiscount = min(0.50, $this->controlCenterService->getBuildingBonus($userId, 'artifact_collector'));
        $hourlyLithium = $this->getHourlyLithiumRate($iasLevel, $scannerRangeLevel) * ($converter->conversion_rate_percent / 100.0);
        if ($hourlyLithium <= 0) {
            return 0.0;
        }

        $desiredLithium = $hourlyLithium * ($secondsElapsed / 3600.0);
        $effectiveRatio = $ratio * max(0.50, 1.0 - $conversionDiscount);
        $requiredSource = $desiredLithium * $effectiveRatio;
        if ($requiredSource <= 0) {
            return 0.0;
        }

        $actualSourceUsed = 0.0;

        if ($resource === 'food') {
            $lifeform = $this->lifeformService->getLifeform($planet->getPlanet());
            $availableFood = (float) $lifeform->food;
            if ($availableFood > 0) {
                $actualSourceUsed = min($availableFood, $requiredSource);
                $consumedInt = (int) floor($actualSourceUsed);
                if ($consumedInt > 0) {
                    $actualSourceUsed = (float) $consumedInt;
                    $lifeform->food = max(0, (int) $lifeform->food - $consumedInt);
                    $lifeform->save();
                } else {
                    $actualSourceUsed = 0.0;
                }
            }
        } else {
            $available = match ($resource) {
                'metal' => $planet->metal()->get(),
                'crystal' => $planet->crystal()->get(),
                'deuterium' => $planet->deuterium()->get(),
                default => 0.0,
            };

            if ($available > 0) {
                $actualSourceUsed = min($available, $requiredSource);
                $deduct = match ($resource) {
                    'metal' => new Resources($actualSourceUsed, 0, 0, 0),
                    'crystal' => new Resources(0, $actualSourceUsed, 0, 0),
                    'deuterium' => new Resources(0, 0, $actualSourceUsed, 0),
                    default => new Resources(0, 0, 0, 0),
                };
                $planet->deductResources($deduct, false);
            }
        }

        $converter->last_converted_at = $untilTime;
        $converter->save();
        self::$converterCache[$planet->getPlanetId()] = $converter;

        if ($actualSourceUsed <= 0) {
            return 0.0;
        }

        $actualLithium = $actualSourceUsed / $effectiveRatio;
        $this->creditLithium($userId, $actualLithium);

        return $actualLithium;
    }

    /**
     * Calculate weekly Lithium storage capacity across all empire SAI buildings (sumMaxHourly * 24 * 7).
     */
    public function getWeeklyStorageCap(PlayerService $player): int
    {
        $userId = $player->getId();
        $scannerRangeLevel = $this->controlCenterService->getBuildingLevel($userId, 'scanner_range_enhancer');
        $totalMaxHourly = 0;

        foreach ($player->planets->allPlanets() as $planet) {
            if (!$planet->isPlanet()) {
                continue;
            }
            $iasLevel = $planet->getObjectLevel('interstellar_anomaly_scanner');
            if ($iasLevel > 0) {
                $totalMaxHourly += $this->getHourlyLithiumRate($iasLevel, $scannerRangeLevel);
            }
        }

        return $totalMaxHourly * 24 * 7;
    }

    /**
     * Bulk update or stop all SAI-equipped planet converters in a single empire action.
     */
    public function bulkUpdatePlanetConverter(PlayerService $player, string|null $resource, int $ratePercent = 100): int
    {
        if ($resource !== null && $resource !== '' && $resource !== 'none' && !array_key_exists($resource, $this->getSupportedResources())) {
            throw new RuntimeException(__('projectorion::t_orion.errors.invalid_resource'));
        }

        $updated = 0;
        foreach ($player->planets->allPlanets() as $planet) {
            if (!$planet->isPlanet() || $planet->getObjectLevel('interstellar_anomaly_scanner') < 1) {
                continue;
            }

            if ($resource === 'food') {
                $lifeform = $this->lifeformService->getLifeform($planet->getPlanet());
                if ($lifeform->lifeform_type === LifeformType::NONE) {
                    continue;
                }
            }

            $this->setPlanetConverter($planet, $resource, $ratePercent);
            $updated++;
        }

        return $updated;
    }

    /**
     * Get aggregated Lithium conversion telemetry across all planets of a user.
     *
     * @return array{balance: float, hourly_lithium: int, total_max_hourly: int, weekly_cap: int, storage_fill_percent: float, active_planets: int, planet_rates: array<int, array<string, mixed>>}
     */
    public function getUserConversionSummary(PlayerService $player): array
    {
        $userId = $player->getId();
        $balance = $this->getLithiumBalance($userId);

        if (!isset(self::$userConvertersCache[$userId])) {
            /** @var array<int, OrionPlanetConverter> $rows */
            $rows = OrionPlanetConverter::where('user_id', $userId)
                ->get()
                ->keyBy('planet_id')
                ->all();
            self::$userConvertersCache[$userId] = $rows;
        }

        $converters = self::$userConvertersCache[$userId];
        $scannerRangeLevel = $this->controlCenterService->getBuildingLevel($userId, 'scanner_range_enhancer');
        $conversionDiscount = min(0.50, $this->controlCenterService->getBuildingBonus($userId, 'artifact_collector'));

        $totalHourly = 0;
        $totalMaxHourly = 0;
        $activePlanets = 0;
        $planetRates = [];

        foreach ($player->planets->allPlanets() as $planet) {
            if (!$planet->isPlanet()) {
                continue;
            }

            $planetId = $planet->getPlanetId();
            $iasLevel = $planet->getObjectLevel('interstellar_anomaly_scanner');
            $maxHourly = $this->getHourlyLithiumRate($iasLevel, $scannerRangeLevel);
            $totalMaxHourly += $maxHourly;

            $converter = $converters[$planetId] ?? null;
            $activeResource = $converter?->conversion_resource;
            $ratePercent = $converter !== null ? $converter->conversion_rate_percent : 100;

            $effectiveHourly = ($iasLevel > 0 && $activeResource !== null && $ratePercent > 0)
                ? (int) floor($maxHourly * ($ratePercent / 100.0))
                : 0;

            $isActive = $iasLevel > 0 && $activeResource !== null && $ratePercent > 0;
            if ($effectiveHourly > 0) {
                $totalHourly += $effectiveHourly;
                $activePlanets++;
            }

            $planetRates[$planetId] = [
                'planet' => $planet,
                'ias_level' => $iasLevel,
                'max_hourly_lithium' => $maxHourly,
                'effective_hourly_lithium' => $effectiveHourly,
                'conversion_resource' => $activeResource,
                'conversion_rate_percent' => $ratePercent,
                'is_active' => $isActive,
                'source_per_hour' => ($activeResource !== null && $effectiveHourly > 0)
                    ? (int) ceil($effectiveHourly * $this->getConversionRatio($activeResource) * max(0.50, 1.0 - $conversionDiscount))
                    : 0,
            ];
        }

        $weeklyCap = $totalMaxHourly * 24 * 7;
        $fillPct = $weeklyCap > 0 ? min(100.0, round(($balance / $weeklyCap) * 100.0, 1)) : 0.0;

        return [
            'balance' => $balance,
            'hourly_lithium' => $totalHourly,
            'total_max_hourly' => $totalMaxHourly,
            'weekly_cap' => $weeklyCap,
            'storage_fill_percent' => $fillPct,
            'active_planets' => $activePlanets,
            'conversion_discount' => $conversionDiscount,
            'planet_rates' => $planetRates,
        ];
    }
}

<?php

namespace OGame\Services;

use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Enums\LifeformType;
use OGame\Facades\AppUtil;
use OGame\GameObjects\Models\LifeformBuildingObject;
use OGame\GameObjects\Models\LifeformTechObject;
use OGame\Models\Enums\PlanetType;
use OGame\Models\LifeformDiscoveryLog;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\PlanetLifeform;
use OGame\Models\Resources;
use OGame\Models\User;
use Throwable;

class LifeformService
{
    /**
     * Population thresholds required to unlock each tech slot (1 to 18).
     *
     * @var array<int, array{tier: int, req: int}>
     */
    /**
     * Population thresholds required to unlock each tech slot (1 to 18).
     * Source: lifeform/ogame_v13_definitive_100pct_master.json → mathematicalFormulas.demographics.populationThresholdsBySlot
     *
     * @var array<int, array{tier: int, req: int}>
     */
    public const TECH_SLOT_THRESHOLDS = [
        1  => ['tier' => 1, 'req' => 100],
        2  => ['tier' => 1, 'req' => 500],
        3  => ['tier' => 1, 'req' => 2_000],
        4  => ['tier' => 1, 'req' => 8_000],
        5  => ['tier' => 1, 'req' => 35_000],
        6  => ['tier' => 1, 'req' => 150_000],
        7  => ['tier' => 2, 'req' => 1_000],
        8  => ['tier' => 2, 'req' => 6_000],
        9  => ['tier' => 2, 'req' => 40_000],
        10 => ['tier' => 2, 'req' => 250_000],
        11 => ['tier' => 2, 'req' => 1_500_000],
        12 => ['tier' => 2, 'req' => 10_000_000],
        13 => ['tier' => 3, 'req' => 50_000],
        14 => ['tier' => 3, 'req' => 300_000],
        15 => ['tier' => 3, 'req' => 2_000_000],
        16 => ['tier' => 3, 'req' => 12_000_000],
        17 => ['tier' => 3, 'req' => 75_000_000],
        18 => ['tier' => 3, 'req' => 500_000_000],
    ];

    /**
     * In-memory cache of PlanetLifeform models keyed by planet_id.
     *
     * @var array<int, PlanetLifeform>
     */
    private static array $lifeformCache = [];

    /**
     * Runtime static cache for today's lifeform discovery count keyed by user ID.
     *
     * @var array<int, int>
     */
    private static array $discoveryCountTodayCache = [];

    /**
     * Runtime static cache for cumulative empire lifeform bonuses keyed by user ID.
     *
     * @var array<int, array<string, float>>
     */
    private static array $empireBonusesCache = [];

    /**
     * Flush the in-memory lifeform cache.
     *
     * @param int|null $planetId
     * @return void
     */
    public static function clearCache(int|null $planetId = null): void
    {
        // Always flush empire bonus cache when any planet's lifeform data changes.
        self::$empireBonusesCache = [];

        if ($planetId !== null) {
            unset(self::$lifeformCache[$planetId]);
        } else {
            self::$lifeformCache = [];
            self::$discoveryCountTodayCache = [];
        }
    }

    /**
     * Batch-preload existing PlanetLifeform records into request-level cache.
     *
     * @param array<int, Planet|PlanetService> $planets
     */
    public function preloadForPlanets(array $planets): void
    {
        $missingPlanetIds = [];
        foreach ($planets as $planet) {
            $planetId = $planet instanceof PlanetService ? $planet->getPlanetId() : $planet->id;
            if (!isset(self::$lifeformCache[$planetId])) {
                $missingPlanetIds[] = $planetId;
            }
        }

        $missingPlanetIds = array_values(array_unique($missingPlanetIds));
        if ($missingPlanetIds === []) {
            return;
        }

        $existing = PlanetLifeform::whereIn('planet_id', $missingPlanetIds)->get();
        foreach ($existing as $lifeform) {
            self::$lifeformCache[$lifeform->planet_id] = $lifeform;
        }
    }

    /**
     * Get or initialize the PlanetLifeform model for a planet.
     *
     * @param Planet $planet
     * @return PlanetLifeform
     */
    public function getLifeform(Planet $planet): PlanetLifeform
    {
        if (isset(self::$lifeformCache[$planet->id])) {
            return self::$lifeformCache[$planet->id];
        }

        $lifeform = PlanetLifeform::where('planet_id', $planet->id)->first();
        if ($lifeform === null) {
            $lifeform = new PlanetLifeform();
            $lifeform->planet_id = $planet->id;
            $lifeform->lifeform_type = LifeformType::NONE;
            $lifeform->population = 0;
            $lifeform->food = 0;
            $lifeform->experience_points = 0;
            $lifeform->buildings = [];
            $lifeform->techs = [];
            $lifeform->save();
        }

        self::$lifeformCache[$planet->id] = $lifeform;

        return $lifeform;
    }

    /**
     * Choose or change the lifeform species on a planet.
     *
     * @param Planet $planet
     * @param LifeformType $type
     * @return void
     */
    public function chooseSpecies(Planet $planet, LifeformType $type): void
    {
        $lifeform = $this->getLifeform($planet);
        $lifeform->lifeform_type = $type;
        $lifeform->buildings = [];
        $lifeform->techs = [];
        $lifeform->population = 0;
        $lifeform->food = 0;
        $lifeform->save();

        if ($planet->user !== null && $type !== LifeformType::NONE) {
            $this->discoverSpecies($planet->user, $type);
        }

        $this->updateLifeformState($planet);
    }

    /**
     * Get the level of a lifeform building on a planet.
     *
     * @param Planet $planet
     * @param int $buildingId
     * @return int
     */
    public function getBuildingLevel(Planet $planet, int $buildingId): int
    {
        $lifeform = $this->getLifeform($planet);
        $buildings = $lifeform->buildings ?? [];

        return $buildings[$buildingId] ?? 0;
    }

    /**
     * Get the level of a building by slot index (1 to 12).
     *
     * @param Planet $planet
     * @param int $slotIndex
     * @return int
     */
    public function getBuildingLevelBySlot(Planet $planet, int $slotIndex): int
    {
        $lifeform = $this->getLifeform($planet);
        if ($lifeform->lifeform_type === LifeformType::NONE) {
            return 0;
        }

        $buildings = ObjectService::getLifeformBuildingObjectsByType($lifeform->lifeform_type);
        foreach ($buildings as $b) {
            if ($b->slot_index === $slotIndex) {
                return $this->getBuildingLevel($planet, $b->id);
            }
        }

        return 0;
    }

    /**
     * Get the level of a lifeform technology on a planet.
     *
     * @param Planet $planet
     * @param int $techId
     * @return int
     */
    public function getTechLevel(Planet $planet, int $techId): int
    {
        $lifeform = $this->getLifeform($planet);
        $techs = $lifeform->techs ?? [];

        foreach ($techs as $slotData) {
            if (isset($slotData['tech_id']) && (int) $slotData['tech_id'] === $techId) {
                return (int) ($slotData['level'] ?? 0);
            }
        }

        return 0;
    }

    /**
     * Get detailed planetary demographics data (population, food, growth, tiers).
     *
     * @param Planet $planet
     * @return array<string, mixed>
     */
    public function getPlanetDemographics(Planet $planet): array
    {
        $lifeform = $this->getLifeform($planet);
        if ($lifeform->lifeform_type === LifeformType::NONE) {
            return [
                'has_lifeform' => false,
                'population' => 0,
                'population_formatted' => '0',
                'living_space' => 0,
                'living_space_formatted' => '0',
                'sustainable_pop' => 0,
                'sustainable_pop_formatted' => '0',
                'satisfied' => 0,
                'satisfied_formatted' => '0',
                'hungry' => 0,
                'hungry_formatted' => '0',
                'growth_hour' => 0,
                'growth_formatted' => '0',
                'bunker_space' => 0,
                'bunker_formatted' => '0',
                'food_amount' => 0,
                'food_amount_formatted' => '0',
                'food_storage' => 0,
                'food_storage_formatted' => '0',
                'food_production_hour' => 0,
                'food_production_hour_formatted' => '0',
                'food_consumption_hour' => 0,
                'food_consumption_hour_formatted' => '0',
                'food_balance_hour' => 0,
                'time_left_formatted' => '∞',
                'growth_second' => 0.0,
                'food_production_second' => 0.0,
                'food_consumption_second' => 0.0,
                'single_food_consumption' => 0.0,
                'food_ratio_hour' => 0.0,
                'time_left_seconds' => 0,
                'pop_t1' => 0,
                'pop_t2' => 0,
                'pop_t3' => 0,
                'pop_t4' => 0,
            ];
        }

        $lvlHousing1 = $this->getBuildingLevelBySlot($planet, 1);
        $lvlFoodFarm = $this->getBuildingLevelBySlot($planet, 2);
        $lvlSchool = $this->getBuildingLevelBySlot($planet, 4);
        $lvlFoodRed = $this->getBuildingLevelBySlot($planet, 5);
        $lvlFoodSilo = $this->getBuildingLevelBySlot($planet, 7);
        $lvlBunker = $this->getBuildingLevelBySlot($planet, 8);
        $lvlHousing2 = $this->getBuildingLevelBySlot($planet, 9);
        $lvlHighSchool = $this->getBuildingLevelBySlot($planet, 10);
        $lvlMetropolis = $this->getBuildingLevelBySlot($planet, 11);

        // Capacities
        $housing1 = $lvlHousing1 > 0 ? (int) (100_000 * $lvlHousing1 * (1.18 ** $lvlHousing1)) : 0;
        $housing2 = $lvlHousing2 > 0 ? (int) (500_000 * $lvlHousing2 * (1.20 ** $lvlHousing2)) : 0;
        $housingMetro = $lvlMetropolis > 0 ? (int) (2_000_000 * $lvlMetropolis * (1.22 ** $lvlMetropolis)) : 0;
        $totalLivingSpace = $housing1 + $housing2 + $housingMetro;

        $foodFarm = $lvlFoodFarm > 0 ? (int) (100 * $lvlFoodFarm * (1.19 ** $lvlFoodFarm)) : 0;
        $foodMetro = $lvlMetropolis > 0 ? (int) (2_000 * $lvlMetropolis * (1.22 ** $lvlMetropolis)) : 0;
        $totalFoodProdPerHour = $foodFarm + $foodMetro;

        $foodReductionPct = min(0.50, $lvlFoodRed * 0.01);
        $foodStorage = $lvlFoodSilo > 0 ? (int) (10_000 * $lvlFoodSilo * (1.20 ** $lvlFoodSilo)) : 10_000;
        $bunkerSpace = $lvlBunker > 0 ? (int) (50_000 * $lvlBunker * (1.15 ** $lvlBunker)) : 0;

        // Food consumption ratio per pop per hour from master.json
        $baseFoodRatio = match ($lifeform->lifeform_type) {
            LifeformType::HUMANS => 0.001,
            LifeformType::ROCKTAL => 0.0005,
            LifeformType::MECHAS => 0.0,
            default => 0.0008,
        };
        $foodRatioPerHour = $baseFoodRatio * (1.0 - $foodReductionPct);

        $sustainablePop = $foodRatioPerHour > 0 ? (int) floor($totalFoodProdPerHour / $foodRatioPerHour) : $totalLivingSpace;

        if ($totalFoodProdPerHour === 0 && $lifeform->lifeform_type !== LifeformType::MECHAS) {
            $currentPop = 0;
            $satisfiedPop = 0;
            $hungryPop = $totalLivingSpace;
        } else {
            $currentPop = (int) $lifeform->population;
            if ($currentPop === 0) {
                $currentPop = min($totalLivingSpace, $sustainablePop);
            } else {
                $currentPop = min($totalLivingSpace, $currentPop);
            }

            if ($lifeform->food > 0 || ($totalFoodProdPerHour >= (int) ceil($currentPop * $foodRatioPerHour))) {
                $satisfiedPop = $currentPop;
                $hungryPop = 0;
            } else {
                $satisfiedPop = min($currentPop, $sustainablePop);
                $hungryPop = max(0, $currentPop - $satisfiedPop);
            }
        }

        $foodConsumptionPerHour = (int) ceil($currentPop * $foodRatioPerHour);
        $foodBalance = $totalFoodProdPerHour - $foodConsumptionPerHour;

        $livingSpaceFactor = ($lvlHousing1 + 1) * (1.15 ** $lvlHousing1);
        $growthPerHour = match ($lifeform->lifeform_type) {
            LifeformType::HUMANS => (int) (1000 * $livingSpaceFactor),
            LifeformType::ROCKTAL => (int) (800 * $livingSpaceFactor),
            LifeformType::MECHAS => (int) (500 * $livingSpaceFactor),
            default => (int) (900 * $livingSpaceFactor),
        };

        if ($totalFoodProdPerHour === 0 && $lifeform->food == 0 && $lifeform->lifeform_type !== LifeformType::MECHAS) {
            $growthPerHour = 0;
        }

        // Cascade qualifications
        $popT1 = $satisfiedPop;
        $popT2 = (int) ($popT1 * ($lvlSchool * 0.01));
        $popT3 = (int) ($popT2 * ($lvlHighSchool * 0.01));
        $popT4 = $popT1 >= 1_000_000_000 ? $popT1 : 0;

        if ($foodBalance < 0) {
            $timeLeft = $lifeform->food > 0 ? AppUtil::formatSeconds(abs((int) ($lifeform->food * 3600 / max(1, abs($foodBalance))))) : '0s';
        } else {
            $timeLeft = '∞';
        }

        return [
            'has_lifeform' => true,
            'population' => $currentPop,
            'population_formatted' => AppUtil::formatNumber($currentPop),
            'living_space' => $totalLivingSpace,
            'living_space_formatted' => AppUtil::formatNumber($totalLivingSpace),
            'sustainable_pop' => $sustainablePop,
            'sustainable_pop_formatted' => AppUtil::formatNumber($sustainablePop),
            'satisfied' => $satisfiedPop,
            'satisfied_formatted' => AppUtil::formatNumber($satisfiedPop),
            'hungry' => $hungryPop,
            'hungry_formatted' => AppUtil::formatNumber($hungryPop),
            'growth_hour' => $growthPerHour,
            'growth_formatted' => AppUtil::formatNumber($growthPerHour),
            'growth_second' => (float) round($growthPerHour / 3600.0, 6),
            'bunker_space' => $bunkerSpace,
            'bunker_formatted' => AppUtil::formatNumber($bunkerSpace),
            'food_amount' => $lifeform->food,
            'food_amount_formatted' => AppUtil::formatNumber($lifeform->food),
            'food_storage' => $foodStorage,
            'food_storage_formatted' => AppUtil::formatNumber($foodStorage),
            'food_production_hour' => $totalFoodProdPerHour,
            'food_production_hour_formatted' => AppUtil::formatNumber($totalFoodProdPerHour),
            'food_production_second' => (float) round($totalFoodProdPerHour / 3600.0, 6),
            'food_consumption_hour' => $foodConsumptionPerHour,
            'food_consumption_hour_formatted' => AppUtil::formatNumber($foodConsumptionPerHour),
            'food_consumption_second' => (float) round($foodConsumptionPerHour / 3600.0, 6),
            'single_food_consumption' => (float) round($foodRatioPerHour / 3600.0, 8),
            'food_ratio_hour' => $foodRatioPerHour,
            'food_balance_hour' => $foodBalance,
            'time_left_formatted' => $timeLeft,
            'time_left_seconds' => ($foodBalance < 0 && $lifeform->food > 0) ? abs((int) ($lifeform->food * 3600 / max(1, abs($foodBalance)))) : 0,
            'pop_t1' => $popT1,
            'pop_t2' => $popT2,
            'pop_t3' => $popT3,
            'pop_t4' => $popT4,
        ];
    }

    /**
     * Get the tech ID and level assigned to a slot.
     *
     * @param Planet $planet
     * @param int $slotIndex
     * @return array{tech_id: int|null, level: int}
     */
    public function getTechSlotInfo(Planet $planet, int $slotIndex): array
    {
        $lifeform = $this->getLifeform($planet);
        $techs = $lifeform->techs ?? [];

        if (isset($techs[$slotIndex])) {
            $techId = $techs[$slotIndex]['tech_id'] ?? null;
            if ($techId !== null) {
                try {
                    ObjectService::getObjectById($techId);
                    return [
                        'tech_id' => $techId,
                        'level' => $techs[$slotIndex]['level'] ?? 0,
                    ];
                } catch (Throwable) {
                    // Invalid or stale tech ID, fall through to native tech fallback
                }
            }
        }

        // Default: native tech for this slot if species chosen
        if ($lifeform->lifeform_type !== LifeformType::NONE) {
            $nativeTech = ObjectService::getLifeformTechObjectBySlot($lifeform->lifeform_type, $slotIndex);
            if ($nativeTech !== null) {
                return [
                    'tech_id' => $nativeTech->id,
                    'level' => $techs[$slotIndex]['level'] ?? 0,
                ];
            }
        }

        return [
            'tech_id' => null,
            'level' => 0,
        ];
    }

    /**
     * Check if a technology slot is unlocked based on qualified population and building discounts.
     *
     * @param Planet $planet
     * @param int $slotIndex
     * @return bool
     */
    public function isSlotUnlocked(Planet $planet, int $slotIndex): bool
    {
        $lifeform = $this->getLifeform($planet);
        if ($lifeform->lifeform_type === LifeformType::NONE) {
            return false;
        }

        $thresholdData = self::TECH_SLOT_THRESHOLDS[$slotIndex] ?? null;
        if ($thresholdData === null) {
            return false;
        }

        $tier = $thresholdData['tier'];
        $baseReq = $thresholdData['req'];

        // Psionic modulator discount (Slot 12 building)
        $lvlModulator = $this->getBuildingLevelBySlot($planet, 12);
        $discount = min(0.25, $lvlModulator * 0.02);
        $effectiveReq = (int) ($baseReq * (1 - $discount));

        $demographics = $this->getPlanetDemographics($planet);

        return match ($tier) {
            1 => $demographics['pop_t1'] >= $effectiveReq,
            2 => $demographics['pop_t2'] >= $effectiveReq,
            default => $demographics['pop_t3'] >= $effectiveReq,
        };
    }

    /**
     * Calculate and update population and food balance on a planet.
     *
     * @param Planet $planet
     * @return void
     */
    public function updateLifeformState(Planet $planet): void
    {
        $lifeform = $this->getLifeform($planet);
        if ($lifeform->lifeform_type === LifeformType::NONE) {
            $lifeform->population = 0;
            $lifeform->food = 0;
            $lifeform->save();
            return;
        }

        $demographics = $this->getPlanetDemographics($planet);
        if ($demographics['food_production_hour'] === 0 && $lifeform->lifeform_type !== LifeformType::MECHAS) {
            $lifeform->population = 0;
            $lifeform->food = 0;
        } else {
            $maxSustained = min($demographics['living_space'], $demographics['sustainable_pop']);
            $lifeform->population = $maxSustained;
            $lifeform->food = min($demographics['food_storage'], max((int) $lifeform->food, $demographics['food_production_hour']));
        }
        $lifeform->save();
    }

    /**
     * Updates population and food dynamically over elapsed time.
     * Handles growth, consumption, storage limits, and famine/starvation decay.
     *
     * @param Planet $planet
     * @param int $secondsElapsed
     * @return void
     */
    public function updatePopulationAndFood(Planet $planet, int $secondsElapsed): void
    {
        if ($secondsElapsed <= 0) {
            return;
        }

        $lifeform = $this->getLifeform($planet);
        if ($lifeform->lifeform_type === LifeformType::NONE) {
            return;
        }

        $demographics = $this->getPlanetDemographics($planet);
        $totalLivingSpace = $demographics['living_space'];
        $totalFoodProdPerHour = $demographics['food_production_hour'];
        $foodStorage = $demographics['food_storage'];
        $growthPerHour = $demographics['growth_hour'];

        $lvlFoodRed = $this->getBuildingLevelBySlot($planet, 5);
        $foodReductionPct = min(0.50, $lvlFoodRed * 0.01);
        $baseFoodRatio = match ($lifeform->lifeform_type) {
            LifeformType::HUMANS => 0.001,
            LifeformType::ROCKTAL => 0.0005,
            LifeformType::MECHAS => 0.0,
            default => 0.0008,
        };
        $foodRatioPerHour = $baseFoodRatio * (1.0 - $foodReductionPct);

        $hours = $secondsElapsed / 3600.0;

        if ($lifeform->population == 0 && $totalLivingSpace > 0 && ($totalFoodProdPerHour > 0 || $lifeform->lifeform_type === LifeformType::MECHAS)) {
            $lifeform->population = 100;
        }

        $currentPop = (int) $lifeform->population;
        $currentHourlyConsumption = $currentPop * $foodRatioPerHour;
        $netFoodPerHour = $totalFoodProdPerHour - $currentHourlyConsumption;

        // Update Food
        $currentFood = (float) $lifeform->food;
        $newFood = $currentFood + ($netFoodPerHour * $hours);
        if ($newFood > $foodStorage) {
            $newFood = (float) $foodStorage;
        }
        if ($newFood < 0) {
            $newFood = 0.0;
        }
        $lifeform->food = (int) round($newFood);

        // Update Population
        $sustainablePop = $foodRatioPerHour > 0 ? (int) floor($totalFoodProdPerHour / $foodRatioPerHour) : $totalLivingSpace;
        $targetPop = min($totalLivingSpace, $sustainablePop);

        if ($newFood > 0 || $netFoodPerHour >= 0) {
            // Food is sufficient -> growth towards target population
            if ($currentPop < $targetPop) {
                $growth = $growthPerHour * $hours;
                $lifeform->population = min($targetPop, (int) round($currentPop + $growth));
            } elseif ($currentPop > $totalLivingSpace) {
                $decay = $growthPerHour * $hours;
                $lifeform->population = max($totalLivingSpace, (int) round($currentPop - $decay));
            }
        } else {
            // Famine -> starvation decay towards sustainable population
            if ($currentPop > $sustainablePop) {
                $starvationRate = max((float) $growthPerHour, $currentPop * 0.05);
                $starvationDecay = $starvationRate * $hours;
                $lifeform->population = max($sustainablePop, (int) round($currentPop - $starvationDecay));
            }
        }

        $lifeform->save();
    }

    /**
     * Calculate current energy cost of a lifeform building at its current level.
     *
     * @param Planet $planet
     * @param int $buildingId
     * @return int
     */
    public function getBuildingCurrentEnergyCost(Planet $planet, int $buildingId): int
    {
        /** @var LifeformBuildingObject $building */
        $building = ObjectService::getObjectById($buildingId);
        $level = $this->getBuildingLevel($planet, $buildingId);
        if ($level <= 0 || $building->energy_base_cost === 0) {
            return 0;
        }

        return (int) floor($level * $building->energy_base_cost * ($building->price->factor ** $level));
    }

    /**
     * Upgrade a lifeform building by 1 level.
     *
     * @param Planet $planet
     * @param int $buildingId
     * @return void
     */
    public function upgradeBuilding(Planet $planet, int $buildingId): void
    {
        $lifeform = $this->getLifeform($planet);
        $buildings = $lifeform->buildings ?? [];
        $currentLevel = $buildings[$buildingId] ?? 0;
        $buildings[$buildingId] = $currentLevel + 1;

        $lifeform->buildings = $buildings;
        $lifeform->save();

        $this->updateLifeformState($planet);
    }

    /**
     * Calculate lifeform building cost for a target level.
     * Formula: floor(BaseCost * CostFactor^(TargetLevel-1) * TargetLevel)
     * Source: lifeform/ogame_v13_definitive_100pct_master.json → mathematicalFormulas.costs.lifeformBuildingCostFormula
     *
     * @param Planet $planet
     * @param int $buildingId
     * @return Resources
     */
    public function getBuildingPrice(Planet $planet, int $buildingId): Resources
    {
        /** @var LifeformBuildingObject $building */
        $building = ObjectService::getObjectById($buildingId);
        $targetLevel = $this->getBuildingLevel($planet, $buildingId) + 1;
        $factor = $building->price->factor;

        $baseMetal = $building->price->resources->metal->get();
        $baseCrystal = $building->price->resources->crystal->get();
        $baseDeut = $building->price->resources->deuterium->get();

        $multiplier = ($factor ** ($targetLevel - 1)) * $targetLevel;

        $metal = (int) floor($baseMetal * $multiplier);
        $crystal = (int) floor($baseCrystal * $multiplier);
        $deuterium = (int) floor($baseDeut * $multiplier);

        return new Resources($metal, $crystal, $deuterium, 0);
    }

    /**
     * Calculate the energy cost for a lifeform building at target level.
     * Formula: floor(TargetLevel * EnergyBaseCost * CostFactor^TargetLevel)
     * Source: lifeform/ogame_v13_definitive_100pct_master.json → mathematicalFormulas.costs.lifeformEnergyFormula
     *
     * @param Planet $planet
     * @param int $buildingId
     * @return int Energy cost at next level
     */
    public function getBuildingEnergyCost(Planet $planet, int $buildingId): int
    {
        /** @var LifeformBuildingObject $building */
        $building = ObjectService::getObjectById($buildingId);
        $targetLevel = $this->getBuildingLevel($planet, $buildingId) + 1;

        if ($building->energy_base_cost === 0) {
            return 0;
        }

        return (int) floor($targetLevel * $building->energy_base_cost * ($building->price->factor ** $targetLevel));
    }

    /**
     * Calculate the construction duration for a lifeform building at target level.
     * Formula: floor(TargetLevel * DurationBase * DurationFactor^TargetLevel / UniverseSpeed)
     * Source: lifeform/ogame_v13_definitive_100pct_master.json → mathematicalFormulas.durations.lifeformBuildingDurationSeconds
     *
     * @param Planet $planet
     * @param int $buildingId
     * @param int $universeSpeed Universe speed multiplier (default 1)
     * @return int Duration in seconds
     */
    public function getBuildingDuration(Planet $planet, int $buildingId, int $universeSpeed = 1): int
    {
        /** @var LifeformBuildingObject $building */
        $building = ObjectService::getObjectById($buildingId);
        $targetLevel = $this->getBuildingLevel($planet, $buildingId) + 1;

        return (int) floor(
            $targetLevel * $building->duration_base * ($building->duration_factor ** $targetLevel) / max(1, $universeSpeed)
        );
    }

    /**
     * Calculate lifeform research cost for a target level.
     * Formula: floor(BaseCost * CostFactor^(TargetLevel-1) * TargetLevel)
     * Source: lifeform/ogame_v13_definitive_100pct_master.json → mathematicalFormulas.costs.lifeformResearchCostFormula
     *
     * @param Planet $planet
     * @param int $slotIndex
     * @return Resources
     */
    public function getTechPrice(Planet $planet, int $slotIndex): Resources
    {
        $info = $this->getTechSlotInfo($planet, $slotIndex);
        if ($info['tech_id'] === null) {
            return new Resources(0, 0, 0, 0);
        }

        try {
            /** @var LifeformTechObject $tech */
            $tech = ObjectService::getObjectById($info['tech_id']);
        } catch (Throwable) {
            return new Resources(0, 0, 0, 0);
        }
        $targetLevel = $info['level'] + 1;
        $factor = $tech->price->factor;

        $baseMetal = $tech->price->resources->metal->get();
        $baseCrystal = $tech->price->resources->crystal->get();
        $baseDeut = $tech->price->resources->deuterium->get();

        $multiplier = ($factor ** ($targetLevel - 1)) * $targetLevel;

        $metal = (int) floor($baseMetal * $multiplier);
        $crystal = (int) floor($baseCrystal * $multiplier);
        $deuterium = (int) floor($baseDeut * $multiplier);

        return new Resources($metal, $crystal, $deuterium, 0);
    }

    /**
     * Calculate the research duration for a lifeform tech at target level.
     * Formula: floor(TargetLevel * DurationBase * DurationFactor^TargetLevel / UniverseSpeed)
     * Source: lifeform/ogame_v13_definitive_100pct_master.json → mathematicalFormulas.durations.lifeformResearchDurationSeconds
     *
     * @param Planet $planet
     * @param int $slotIndex
     * @param int $universeSpeed Universe speed multiplier (default 1)
     * @return int Duration in seconds
     */
    public function getTechDuration(Planet $planet, int $slotIndex, int $universeSpeed = 1): int
    {
        $info = $this->getTechSlotInfo($planet, $slotIndex);
        if ($info['tech_id'] === null) {
            return 0;
        }

        try {
            /** @var LifeformTechObject $tech */
            $tech = ObjectService::getObjectById($info['tech_id']);
        } catch (Throwable) {
            return 0;
        }
        $targetLevel = $info['level'] + 1;

        return (int) floor(
            $targetLevel * $tech->duration_base * ($tech->duration_factor ** $targetLevel) / max(1, $universeSpeed)
        );
    }

    /**
     * Calculate cumulative resources spent on a lifeform building up to a given level.
     * Formula at each level L: floor(baseMetal * factor^(L-1) * L) + floor(baseCrystal * factor^(L-1) * L) + floor(baseDeut * factor^(L-1) * L)
     */
    public static function calculateCumulativeBuildingCost(int $buildingId, int $level): float
    {
        if ($level <= 0) {
            return 0.0;
        }

        $building = ObjectService::getObjectById($buildingId);
        if (!$building instanceof LifeformBuildingObject) {
            return 0.0;
        }

        $baseMetal = (float) $building->price->resources->metal->get();
        $baseCrystal = (float) $building->price->resources->crystal->get();
        $baseDeut = (float) $building->price->resources->deuterium->get();
        $factor = (float) $building->price->factor;

        $total = 0.0;
        for ($l = 1; $l <= $level; $l++) {
            $multiplier = ($factor ** ($l - 1)) * $l;
            $total += floor($baseMetal * $multiplier) + floor($baseCrystal * $multiplier) + floor($baseDeut * $multiplier);
        }

        return $total;
    }

    /**
     * Calculate cumulative resources spent on a lifeform technology up to a given level.
     * Formula at each level L: floor(baseMetal * factor^(L-1) * L) + floor(baseCrystal * factor^(L-1) * L) + floor(baseDeut * factor^(L-1) * L)
     */
    public static function calculateCumulativeTechCost(int $techId, int $level): float
    {
        if ($level <= 0) {
            return 0.0;
        }

        $tech = ObjectService::getObjectById($techId);
        if (!$tech instanceof LifeformTechObject) {
            return 0.0;
        }

        $baseMetal = (float) $tech->price->resources->metal->get();
        $baseCrystal = (float) $tech->price->resources->crystal->get();
        $baseDeut = (float) $tech->price->resources->deuterium->get();
        $factor = (float) $tech->price->factor;

        $total = 0.0;
        for ($l = 1; $l <= $level; $l++) {
            $multiplier = ($factor ** ($l - 1)) * $l;
            $total += floor($baseMetal * $multiplier) + floor($baseCrystal * $multiplier) + floor($baseDeut * $multiplier);
        }

        return $total;
    }

    /**
     * Calculate total lifeform highscore points across all player planets.
     * 1 point = 1,000 resources spent (divided by economySpeed).
     */
    public function getPlayerScoreLifeform(PlayerService $player): int
    {
        $economySpeed = max(1, resolve(SettingsService::class)->economySpeed());
        $divisor = 1000 * $economySpeed;

        $planetIds = Planet::where('user_id', $player->getId())->pluck('id')->all();
        if (empty($planetIds)) {
            return 0;
        }

        $lifeforms = PlanetLifeform::whereIn('planet_id', $planetIds)->get();
        $totalCost = 0.0;

        foreach ($lifeforms as $lifeform) {
            if ($lifeform->lifeform_type === LifeformType::NONE) {
                continue;
            }

            // Cumulative buildings cost
            if (!empty($lifeform->buildings)) {
                foreach ($lifeform->buildings as $bId => $lvl) {
                    if ($lvl > 0) {
                        $totalCost += self::calculateCumulativeBuildingCost((int) $bId, (int) $lvl);
                    }
                }
            }

            // Cumulative techs cost
            if (!empty($lifeform->techs)) {
                foreach ($lifeform->techs as $techData) {
                    $tId = $techData['tech_id'] ?? null;
                    $tLvl = (int) ($techData['level'] ?? 0);
                    if ($tId !== null && $tLvl > 0) {
                        $totalCost += self::calculateCumulativeTechCost((int) $tId, $tLvl);
                    }
                }
            }
        }

        $points = (int) floor($totalCost / $divisor);

        return min($points, PHP_INT_MAX);
    }

    /**
     * Upgrade a lifeform tech in a slot by 1 level.
     *
     * @param Planet $planet
     * @param int $slotIndex
     * @return void
     * @throws Exception
     */
    public function upgradeTech(Planet $planet, int $slotIndex): void
    {
        if (!$this->isSlotUnlocked($planet, $slotIndex)) {
            throw new Exception("Slot {$slotIndex} is locked. More qualified population required.");
        }

        $info = $this->getTechSlotInfo($planet, $slotIndex);
        if ($info['tech_id'] === null) {
            throw new Exception("No technology assigned to slot {$slotIndex}.");
        }

        $lifeform = $this->getLifeform($planet);
        $techs = $lifeform->techs ?? [];
        $currentLevel = $info['level'];

        $techs[$slotIndex] = [
            'tech_id' => $info['tech_id'],
            'level' => $currentLevel + 1,
        ];

        $lifeform->techs = $techs;
        $lifeform->save();
    }

    /**
     * Assign a specific technology to a slot.
     *
     * @param Planet $planet
     * @param int $slotIndex
     * @param int $techId
     * @return void
     */
    public function selectTechForSlot(Planet $planet, int $slotIndex, int $techId): void
    {
        $lifeform = $this->getLifeform($planet);
        $techs = $lifeform->techs ?? [];
        $currentLevel = $techs[$slotIndex]['level'] ?? 0;

        $techs[$slotIndex] = [
            'tech_id' => $techId,
            'level' => $currentLevel,
        ];

        $lifeform->techs = $techs;
        $lifeform->save();
    }

    /**
     * Reroll a slot technology randomly among all discovered lifeforms for that slot index.
     *
     * @param Planet $planet
     * @param int $slotIndex
     * @return int New tech ID
     * @throws Exception
     */
    public function rerollTechRandom(Planet $planet, int $slotIndex): int
    {
        if (!$this->isSlotUnlocked($planet, $slotIndex)) {
            throw new Exception("Slot {$slotIndex} is locked.");
        }

        $user = $planet->user;
        $discovered = $user !== null ? $this->getDiscoveredSpecies($user) : [1];
        if (empty($discovered)) {
            $discovered = [1];
        }

        $candidateTechs = [];
        foreach ($discovered as $typeId) {
            $type = LifeformType::tryFrom($typeId);
            if ($type !== null && $type !== LifeformType::NONE) {
                $tech = ObjectService::getLifeformTechObjectBySlot($type, $slotIndex);
                if ($tech !== null) {
                    $candidateTechs[] = $tech->id;
                }
            }
        }

        if (empty($candidateTechs)) {
            throw new Exception("No candidate technologies found for slot {$slotIndex}.");
        }

        $pickedTechId = $candidateTechs[array_rand($candidateTechs)];
        $this->selectTechForSlot($planet, $slotIndex, $pickedTechId);

        return $pickedTechId;
    }

    /**
     * Swap slot technology using Artifacts.
     * Cost: T1=200, T2=400, T3=600 artifacts.
     *
     * @param Planet $planet
     * @param int $slotIndex
     * @param int $targetTechId
     * @return void
     * @throws Exception
     */
    public function swapTechWithArtifacts(Planet $planet, int $slotIndex, int $targetTechId): void
    {
        if (!$this->isSlotUnlocked($planet, $slotIndex)) {
            throw new Exception("Slot {$slotIndex} is locked.");
        }

        $threshold = self::TECH_SLOT_THRESHOLDS[$slotIndex] ?? null;
        $tier = $threshold['tier'] ?? 1;

        $cost = match ($tier) {
            1 => 200,
            2 => 400,
            default => 600,
        };

        $user = $planet->user;
        if ($user === null || $user->artifacts < $cost) {
            throw new Exception("Not enough artifacts. Required: {$cost}.");
        }

        $user->artifacts -= $cost;
        $user->save();

        $this->selectTechForSlot($planet, $slotIndex, $targetTechId);
    }

    /**
     * Reset all lifeform tech levels in a specific tier (1, 2, or 3) to 0.
     * Tier 1 = slots 1..6, Tier 2 = slots 7..12, Tier 3 = slots 13..18.
     *
     * @param Planet $planet
     * @param int $tier
     * @return int Number of tech levels that were reset
     * @throws Exception
     */
    public function resetTier(Planet $planet, int $tier): int
    {
        if (!in_array($tier, [1, 2, 3], true)) {
            throw new Exception("Invalid tier: {$tier}");
        }

        $slotRanges = [
            1 => range(1, 6),
            2 => range(7, 12),
            3 => range(13, 18),
        ];

        $slots = $slotRanges[$tier];
        $lifeform = $this->getLifeform($planet);
        $techs = $lifeform->techs ?? [];
        $totalLevelsReset = 0;

        foreach ($slots as $slot) {
            if (isset($techs[$slot])) {
                $totalLevelsReset += (int) ($techs[$slot]['level'] ?? 0);
                $techs[$slot]['level'] = 0;
            }
        }

        if ($totalLevelsReset > 0) {
            $lifeform->techs = $techs;
            $lifeform->save();
            self::clearCache($planet->id);
        }

        return $totalLevelsReset;
    }

    // =========================================================================
    // DISCOVERY & GALAXY EXPLORATION (Bouton ADN)
    // =========================================================================

    /**
     * Check if a player has researched the Ambassador tech (Slot 1 tech on any planet).
     *
     * @param User $user
     * @return bool
     */
    public function hasAmbassadorTech(User $user): bool
    {
        $planetIds = null;
        if (app()->bound(PlayerService::class)) {
            $playerService = app(PlayerService::class);
            if ($playerService->getId() === $user->id) {
                $planetIds = $playerService->planets->allIds();
            }
        }

        if ($planetIds === null) {
            $planetIds = Planet::where('user_id', $user->id)->pluck('id')->all();
        }

        if (empty($planetIds)) {
            return false;
        }

        $missingPlanetIds = [];
        foreach ($planetIds as $planetId) {
            if (!isset(self::$lifeformCache[$planetId])) {
                $missingPlanetIds[] = $planetId;
            }
        }

        if (!empty($missingPlanetIds)) {
            $fetched = PlanetLifeform::whereIn('planet_id', $missingPlanetIds)->get();
            foreach ($fetched as $lifeform) {
                self::$lifeformCache[$lifeform->planet_id] = $lifeform;
            }
        }

        foreach ($planetIds as $planetId) {
            $lifeform = self::$lifeformCache[$planetId] ?? null;
            if ($lifeform !== null && $lifeform->lifeform_type !== LifeformType::NONE) {
                $techs = $lifeform->techs ?? [];
                if (isset($techs[1]) && ($techs[1]['level'] ?? 0) >= 1) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Get number of discovery missions run by the player today.
     *
     * @param User $user
     * @return int
     */
    public function getDiscoveryCountToday(User $user): int
    {
        if (isset(self::$discoveryCountTodayCache[$user->id])) {
            return self::$discoveryCountTodayCache[$user->id];
        }

        $count = LifeformDiscoveryLog::where('user_id', $user->id)
            ->where('created_at', '>=', Date::today())
            ->count();

        self::$discoveryCountTodayCache[$user->id] = $count;

        return $count;
    }

    /**
     * Check if a coordinate can be scanned for lifeforms.
     *
     * @param User $user
     * @param Coordinate $target
     * @return array{can: bool, reason: string}
     */
    public function canDiscover(User $user, Coordinate $target): array
    {
        if (!$this->hasAmbassadorTech($user)) {
            return [
                'can' => false,
                'reason' => __('t_ingame.galaxy.discovery_locked'),
            ];
        }

        if ($this->getDiscoveryCountToday($user) >= 50) {
            return [
                'can' => false,
                'reason' => __('t_ingame.galaxy.discovery_limit_reached'),
            ];
        }

        // Check 7-day cooldown on this coordinate
        $sevenDaysAgo = Date::now()->subDays(7);
        $recentScan = LifeformDiscoveryLog::where('user_id', $user->id)
            ->where('galaxy', $target->galaxy)
            ->where('system', $target->system)
            ->where('position', $target->position)
            ->where('created_at', '>=', $sevenDaysAgo)
            ->exists();

        if ($recentScan) {
            return [
                'can' => false,
                'reason' => __('t_ingame.galaxy.discovery_cooldown'),
            ];
        }

        return ['can' => true, 'reason' => ''];
    }

    /**
     * Execute lifeform discovery scan on a target coordinate.
     * Cost: 5,000 Metal, 1,000 Crystal, 500 Deuterium.
     *
     * @param Planet $currentPlanet
     * @param Coordinate $target
     * @return array{success: bool, result_type: string, message: string, amount: int, species: int|null}
     * @throws Exception
     */
    public function executeDiscovery(Planet $currentPlanet, Coordinate $target): array
    {
        $user = $currentPlanet->user;
        if ($user === null) {
            throw new Exception('User not found.');
        }

        $check = $this->canDiscover($user, $target);
        if (!$check['can']) {
            throw new Exception($check['reason']);
        }

        // Check & deduct resources
        $costMetal = 5_000;
        $costCrystal = 1_000;
        $costDeut = 500;

        if ($currentPlanet->metal < $costMetal || $currentPlanet->crystal < $costCrystal || $currentPlanet->deuterium < $costDeut) {
            throw new Exception(__('t_ingame.galaxy.discovery_no_resources'));
        }

        $currentPlanet->metal -= $costMetal;
        $currentPlanet->crystal -= $costCrystal;
        $currentPlanet->deuterium -= $costDeut;
        $currentPlanet->save();

        // Roll discovery outcome
        $discoveredSpeciesList = $this->getDiscoveredSpecies($user);
        $undiscovered = [];
        foreach ([LifeformType::HUMANS, LifeformType::ROCKTAL, LifeformType::MECHAS, LifeformType::KAELESH] as $race) {
            if (!in_array($race->value, $discoveredSpeciesList, true)) {
                $undiscovered[] = $race;
            }
        }

        $roll = rand(1, 100);
        $resultType = 'empty';
        $amount = 0;
        $speciesDiscovered = null;
        $message = '';

        if (!empty($undiscovered) && ($roll <= 20 || empty($discoveredSpeciesList))) {
            // New species discovered
            $pickedRace = $undiscovered[array_rand($undiscovered)];
            $this->discoverSpecies($user, $pickedRace);
            $resultType = 'species';
            $speciesDiscovered = $pickedRace->value;
            $message = "You have discovered a new lifeform species: {$pickedRace->getName()}!";
        } elseif ($roll <= 50) {
            // XP gain for a discovered race
            $racePool = $discoveredSpeciesList;
            $raceId = $racePool[array_rand($racePool)];
            $raceEnum = LifeformType::tryFrom($raceId) ?? LifeformType::HUMANS;
            $amount = rand(20, 100);
            $this->addRaceXp($user, $raceEnum, $amount);
            $resultType = 'xp';
            $speciesDiscovered = $raceId;
            $message = "Your scientists gained +{$amount} XP for {$raceEnum->getName()}.";
        } elseif ($roll <= 75) {
            // Artifacts find
            $amount = rand(5, 50);
            $user->artifacts = ($user->artifacts ?? 0) + $amount;
            $user->save();
            $resultType = 'artifacts';
            $message = "You recovered {$amount} Galactic Artifacts!";
        } else {
            // Empty
            $resultType = 'empty';
            $message = 'The scan completed without finding any sentient lifeforms or artifacts.';
        }

        // Log discovery
        $log = new LifeformDiscoveryLog();
        $log->user_id = $user->id;
        $log->galaxy = $target->galaxy;
        $log->system = $target->system;
        $log->position = $target->position;
        $log->result_type = $resultType;
        $log->amount = $amount;
        $log->discovered_species = $speciesDiscovered;
        $log->created_at = Date::now();
        $log->save();

        if (isset(self::$discoveryCountTodayCache[$currentPlanet->user_id])) {
            self::$discoveryCountTodayCache[$currentPlanet->user_id]++;
        }

        return [
            'success' => true,
            'result_type' => $resultType,
            'message' => $message,
            'amount' => $amount,
            'species' => $speciesDiscovered,
        ];
    }

    /**
     * Get list of discovered species IDs for a user.
     *
     * @param User $user
     * @return array<int>
     */
    public function getDiscoveredSpecies(User $user): array
    {
        $discoveries = $user->lifeform_discoveries;
        if (is_string($discoveries)) {
            $discoveries = json_decode($discoveries, true);
        }

        if (!is_array($discoveries) || empty($discoveries)) {
            return [LifeformType::HUMANS->value];
        }

        return array_map('intval', $discoveries);
    }

    /**
     * Mark a species as discovered for a user.
     *
     * @param User $user
     * @param LifeformType $type
     * @return void
     */
    public function discoverSpecies(User $user, LifeformType $type): void
    {
        if ($type === LifeformType::NONE) {
            return;
        }

        $list = $this->getDiscoveredSpecies($user);
        if (!in_array($type->value, $list, true)) {
            $list[] = $type->value;
            $user->lifeform_discoveries = $list;
            $user->save();
        }
    }

    // =========================================================================
    // RACE XP & LEVELING (0 to 100)
    // =========================================================================

    /**
     * Get cumulative XP for a specific race.
     *
     * @param User $user
     * @param LifeformType $type
     * @return int
     */
    public function getRaceXp(User $user, LifeformType $type): int
    {
        $xpData = $user->lifeform_xp;
        if (is_string($xpData)) {
            $xpData = json_decode($xpData, true);
        }

        return (int) ($xpData[$type->value] ?? 0);
    }

    /**
     * Calculate the XP threshold to REACH a given level.
     * Formula: 100 * ((Level - 1) ^ 3)
     * Level 1 = 0 XP, Level 2 = 100 XP, Level 3 = 800 XP, etc.
     *
     * @param int $level Target level (1+)
     * @return int XP required to have reached this level
     */
    public function getXpThresholdForLevel(int $level): int
    {
        if ($level <= 1) {
            return 0;
        }

        return (int) round(100 * (($level - 1) ** 3));
    }

    /**
     * Calculate current level for a race from cumulative XP.
     *
     * @param User $user
     * @param LifeformType $type
     * @return int
     */
    public function getRaceLevel(User $user, LifeformType $type): int
    {
        $xp = $this->getRaceXp($user, $type);
        if ($xp <= 0) {
            return 0;
        }

        $level = 0;
        for ($l = 1; $l <= 100; $l++) {
            if ($xp >= $this->getXpThresholdForLevel($l + 1)) {
                $level = $l;
            } else {
                break;
            }
        }

        return min(100, $level);
    }

    /**
     * Get XP required to advance from current level to next level.
     *
     * @param int $level Current level
     * @return int XP needed for next level
     */
    public function getXpForLevel(int $level): int
    {
        if ($level >= 100) {
            return 0;
        }

        return $this->getXpThresholdForLevel($level + 1) - $this->getXpThresholdForLevel($level);
    }

    /**
     * Get progress percentage towards the next level (0.0 to 100.0).
     *
     * @param User $user
     * @param LifeformType $type
     * @return float
     */
    public function getXpProgressPercentage(User $user, LifeformType $type): float
    {
        $xp = $this->getRaceXp($user, $type);
        $level = $this->getRaceLevel($user, $type);
        if ($level >= 100) {
            return 100.0;
        }

        $currentThreshold = $this->getXpThresholdForLevel($level);
        $nextThreshold = $this->getXpThresholdForLevel($level + 1);
        $neededForNext = $nextThreshold - $currentThreshold;

        if ($neededForNext <= 0) {
            return 100.0;
        }

        $currentLvlXp = max(0, $xp - $currentThreshold);

        return min(100.0, round(($currentLvlXp / $neededForNext) * 100, 1));
    }

    /**
     * Calculate flight distance between two coordinates for lifeform discovery.
     *
     * @param Coordinate $from
     * @param Coordinate $to
     * @return int
     */
    public function calculateDistance(Coordinate $from, Coordinate $to): int
    {
        if ($from->galaxy !== $to->galaxy) {
            return 20_000 * abs($from->galaxy - $to->galaxy);
        }

        if ($from->system !== $to->system) {
            return 2_700 + (95 * abs($from->system - $to->system));
        }

        return 1_000 + (5 * abs($from->position - $to->position));
    }

    /**
     * Calculate flight duration in seconds for a lifeform discovery mission.
     * Formula:
     * V = 10,000 * (1 + 0.20 * impulse_drive_level + 0.01 * ambassador_tech_level)
     * t = 10 + round((35000 / fleetSpeed) * sqrt((D * 10) / V))
     *
     * @param PlanetService $fromPlanet
     * @param Coordinate $target
     * @return int Duration in seconds
     */
    public function calculateFlightDuration(PlanetService $fromPlanet, Coordinate $target): int
    {
        $player = $fromPlanet->getPlayer();
        if ($player === null) {
            return 10;
        }

        $fromCoord = $fromPlanet->getPlanetCoordinates();
        $distance = $this->calculateDistance($fromCoord, $target);

        $impulseLevel = $player->getResearchLevel('impulse_drive');
        // Intergalactic Envoys (tech ID 11201) boosts lifeform discovery flight speed by +1% per level
        $envoysLevel = $this->getTechLevel($fromPlanet->getPlanet(), 11201);

        $baseSpeed = 10_000;
        $impulseBonus = 0.20 * $impulseLevel;
        $ambassadorBonus = 0.01 * $envoysLevel;

        $speed = $baseSpeed * (1 + $impulseBonus + $ambassadorBonus);
        $speed = max(1.0, $speed);

        $settingsService = resolve(SettingsService::class);
        $fleetSpeed = max(1, (int) $settingsService->fleetSpeed());

        $duration = 10 + (int) round((35000 / $fleetSpeed) * sqrt(($distance * 10) / $speed));

        return max(1, $duration);
    }

    /**
     * Add XP for a race to a user.
     *
     * @param User $user
     * @param LifeformType $type
     * @param int $amount
     * @return void
     */
    public function addRaceXp(User $user, LifeformType $type, int $amount): void
    {
        retry(3, function () use ($user, $type, $amount): void {
            DB::transaction(function () use ($user, $type, $amount): void {
                $lockedUser = User::where('id', $user->id)->lockForUpdate()->first();
                if ($lockedUser === null) {
                    return;
                }

                $xpData = $lockedUser->lifeform_xp;
                if (is_string($xpData)) {
                    $xpData = json_decode($xpData, true);
                }
                if (!is_array($xpData)) {
                    $xpData = [];
                }

                $currentXp = (int) ($xpData[$type->value] ?? 0);
                $xpData[$type->value] = $currentXp + $amount;
                $lockedUser->lifeform_xp = $xpData;
                $lockedUser->save();

                $user->lifeform_xp = $xpData;
            }, 3);
        }, 50, static fn (Throwable $e): bool => $e instanceof QueryException);
    }

    // =========================================================================
    // BONUSES AGGREGATION (WITH XP MULTIPLIER)
    // =========================================================================

    /**
     * Calculate all cumulative planetary bonuses on a specific planet.
     *
     * @param Planet $planet
     * @return array<string, float>
     */
    public function getPlanetBonuses(Planet $planet): array
    {
        $bonuses = [
            'metal_production'     => 0.0,
            'crystal_production'   => 0.0,
            'deuterium_production' => 0.0,
            'energy_production'    => 0.0,
            'energy_reduction'     => 0.0,
            'cargo_capacity'       => 0.0,
            'storage_capacity'     => 0.0,
            'shipyard_speed'       => 0.0,
            'all_production'       => 0.0,
            'all_mine_production'  => 0.0,
            'research_speed'       => 0.0,
            'planet_fields'        => 0.0,
            'debris_recovery'      => 0.0,
            'spy_boost'            => 0.0,
            'expedition_boost'     => 0.0,
            'fuel_reduction'       => 0.0,
            'expedition_speed'     => 0.0,
            'probe_speed'          => 0.0,
        ];

        $lifeform = $this->getLifeform($planet);
        if ($lifeform->lifeform_type === LifeformType::NONE) {
            return $bonuses;
        }

        // XP efficiency bonus: +0.1% per level
        $user = $planet->user;
        $xpLevel = $user !== null ? $this->getRaceLevel($user, $lifeform->lifeform_type) : 0;
        $xpMultiplier = 1.0 + ($xpLevel * 0.001);

        // 1. Building bonuses
        $buildings = ObjectService::getLifeformBuildingObjectsByType($lifeform->lifeform_type);
        foreach ($buildings as $b) {
            $level = $this->getBuildingLevel($planet, $b->id);
            if ($level > 0 && !empty($b->bonus_type) && array_key_exists($b->bonus_type, $bonuses)) {
                $bonuses[$b->bonus_type] += $b->bonus_per_level * $level;
            }
        }

        // 2. Tech bonuses (planet scope)
        $techs = $lifeform->techs ?? [];
        foreach ($techs as $data) {
            $techId = $data['tech_id'] ?? null;
            $level  = $data['level'] ?? 0;
            if ($techId === null || $level <= 0) {
                continue;
            }

            /** @var LifeformTechObject $tech */
            $tech = ObjectService::getObjectById($techId);
            if (!$tech instanceof LifeformTechObject || $tech->bonus_scope !== 'planet') {
                continue;
            }

            // Special integer bonus types: applied as raw value × level, no xpMultiplier
            if (in_array($tech->bonus_type, ['planet_fields', 'expedition_slots'], true)) {
                $bonuses[$tech->bonus_type] = ($bonuses[$tech->bonus_type] ?? 0.0) + ($tech->bonus_per_level * $level);
                continue;
            }

            if (array_key_exists($tech->bonus_type, $bonuses)) {
                $bonuses[$tech->bonus_type] += ($tech->bonus_per_level * $level) * $xpMultiplier;
            }
        }

        return $bonuses;
    }

    /**
     * Alias for getPlanetBonuses.
     *
     * @param Planet $planet
     * @return array<string, float>
     */
    public function getPlanetaryBonuses(Planet $planet): array
    {
        return $this->getPlanetBonuses($planet);
    }

    /**
     * Calculate all cumulative empire-wide bonuses for a player across all their colonies.
     *
     * @param User $user
     * @return array<string, float>
     */
    public function getEmpireBonuses(User $user): array
    {
        if (isset(self::$empireBonusesCache[$user->id])) {
            return self::$empireBonusesCache[$user->id];
        }

        $bonuses = [
            'fleet_speed'            => 0.0,
            'fuel_consumption'       => 0.0,
            'weapon_power'           => 0.0,
            'shield_power'           => 0.0,
            'armor_power'            => 0.0,
            'expedition_speed'       => 0.0,
            'expedition_resources'   => 0.0,
            'expedition_dark_matter' => 0.0,
            'expedition_ships'       => 0.0,
            'expedition_finds'       => 0.0,
            'expedition_all'         => 0.0,
            'research_speed'         => 0.0,
            'expedition_slots'       => 0.0,
            'class_bonus'            => 0.0,
            'debris_recovery'        => 0.0,
            // Ship-specific boosts (combat stats: +X% struct/shield/atk/cargo/speed)
            'light_fighter_boost'    => 0.0,
            'cruiser_boost'          => 0.0,
            'pathfinder_boost'       => 0.0,
            'heavy_fighter_boost'    => 0.0,
            'battleship_boost'       => 0.0,
            'bomber_boost'           => 0.0,
            'destroyer_boost'        => 0.0,
            'espionage_power'        => 0.0,
        ];

        // Read-only single JOIN over active non-destroyed planets with an assigned lifeform:
        // zero N+1 queries and zero accidental INSERTs on moons or empty planets.
        $planetLifeforms = PlanetLifeform::query()
            ->join('planets', 'planet_lifeforms.planet_id', '=', 'planets.id')
            ->where('planets.user_id', $user->id)
            ->where('planets.planet_type', PlanetType::Planet->value)
            ->where('planets.destroyed', 0)
            ->where('planet_lifeforms.lifeform_type', '!=', LifeformType::NONE->value)
            ->select('planet_lifeforms.*')
            ->get();

        foreach ($planetLifeforms as $lifeform) {
            self::$lifeformCache[$lifeform->planet_id] = $lifeform;

            $xpLevel = $this->getRaceLevel($user, $lifeform->lifeform_type);
            $xpMultiplier = 1.0 + ($xpLevel * 0.001);

            $techs = $lifeform->techs ?? [];
            foreach ($techs as $data) {
                $techId = $data['tech_id'] ?? null;
                $level  = $data['level'] ?? 0;
                if ($techId === null || $level <= 0) {
                    continue;
                }

                /** @var LifeformTechObject $tech */
                $tech = ObjectService::getObjectById($techId);
                if (!$tech instanceof LifeformTechObject || $tech->bonus_scope !== 'empire') {
                    continue;
                }

                // Special integer bonus types: expedition_slots and class_bonus are raw, no xpMultiplier
                if (in_array($tech->bonus_type, ['expedition_slots', 'class_bonus'], true)) {
                    $bonuses[$tech->bonus_type] += ($tech->bonus_per_level * $level);
                    continue;
                }

                if (array_key_exists($tech->bonus_type, $bonuses)) {
                    $bonuses[$tech->bonus_type] += ($tech->bonus_per_level * $level) * $xpMultiplier;
                }
            }
        }

        self::$empireBonusesCache[$user->id] = $bonuses;

        return $bonuses;
    }

    /**
     * Build structured data for the Lifeform Bonuses overview page (XP rings + resource/ship/misc breakdowns).
     *
     * @return array{
     *     races: array<int, array<string, mixed>>,
     *     planet_bonuses: array<string, float>,
     *     empire_bonuses: array<string, float>,
     *     planet_resource_items: array<string, array<int, array<string, mixed>>>,
     *     tech_resource_items: array<string, array<int, array<string, mixed>>>,
     *     ship_rows: array<int, array<string, mixed>>,
     *     misc_rows: array<int, array<string, mixed>>
     * }
     */
    public function getDetailedBonusesOverview(User $user, Planet $activePlanet): array
    {
        $planetBonuses = $this->getPlanetBonuses($activePlanet);
        $empireBonuses = $this->getEmpireBonuses($user);
        $discovered = $this->getDiscoveredSpecies($user);

        $races = [];
        foreach ([LifeformType::HUMANS, LifeformType::ROCKTAL, LifeformType::MECHAS, LifeformType::KAELESH] as $raceType) {
            $level = $this->getRaceLevel($user, $raceType);
            $xp = $this->getRaceXp($user, $raceType);
            $threshold = $this->getXpThresholdForLevel($level);
            $races[$raceType->value] = [
                'id'           => $raceType->value,
                'name'         => $raceType->getName(),
                'level'        => $level,
                'xp'           => $xp,
                'threshold'    => $threshold,
                'progress_pct' => $this->getXpProgressPercentage($user, $raceType),
                'bonus_pct'    => min(10.0, $level * 0.1),
                'discovered'   => in_array($raceType->value, $discovered, true),
            ];
        }

        $resourceBuckets = ['metal', 'crystal', 'deuterium', 'energy', 'storage'];
        $planetResourceItems = array_fill_keys($resourceBuckets, []);
        $techResourceItems = array_fill_keys($resourceBuckets, []);

        $activeLf = $this->getLifeform($activePlanet);
        $activeType = $activeLf->lifeform_type;
        if ($activeType !== LifeformType::NONE) {
            $buildingDefs = ObjectService::getLifeformBuildingObjectsByType($activeType);
            foreach (($activeLf->buildings ?? []) as $buildingId => $level) {
                $level = (int) $level;
                if ($level <= 0 || !isset($buildingDefs[(int) $buildingId])) {
                    continue;
                }
                $b = $buildingDefs[(int) $buildingId];
                $pct = $b->bonus_per_level * $level * 100.0;
                $targetBuckets = match ($b->bonus_type) {
                    'metal_production'     => ['metal'],
                    'crystal_production'   => ['crystal'],
                    'deuterium_production' => ['deuterium'],
                    'energy_production', 'energy_reduction' => ['energy'],
                    'all_production'       => ['metal', 'crystal', 'deuterium', 'energy'],
                    'all_mine_production'  => ['metal', 'crystal', 'deuterium'],
                    'storage_capacity'     => ['storage'],
                    default                => [],
                };
                foreach ($targetBuckets as $bucket) {
                    $planetResourceItems[$bucket][] = [
                        'id'    => (int) $buildingId,
                        'level' => $level,
                        'title' => $b->title,
                        'pct'   => $pct,
                    ];
                }
            }
        }

        $userPlanets = $user->planets()->where('planet_type', 1)->get();
        $planetCoordsById = [];
        foreach ($userPlanets as $p) {
            $planetCoordsById[$p->id] = $p->name . ' [' . $p->galaxy . ':' . $p->system . ':' . $p->planet . ']';
        }

        $allLfs = PlanetLifeform::whereIn('planet_id', $userPlanets->pluck('id'))->get();
        foreach ($allLfs as $lfRecord) {
            if ($lfRecord->lifeform_type === LifeformType::NONE) {
                continue;
            }
            $techDefs = ObjectService::getLifeformTechObjectsByType($lfRecord->lifeform_type);
            $xpMultiplier = 1.0 + (min(100, $this->getRaceLevel($user, $lfRecord->lifeform_type)) * 0.001);
            $isActivePlanet = $lfRecord->planet_id === $activePlanet->id;
            $planetLabel = $planetCoordsById[$lfRecord->planet_id] ?? ('#' . $lfRecord->planet_id);

            foreach (($lfRecord->techs ?? []) as $slot => $slotData) {
                $techId = (int) ($slotData['tech_id'] ?? 0);
                $level = (int) ($slotData['level'] ?? 0);
                if ($techId <= 0 || $level <= 0 || !isset($techDefs[$techId])) {
                    continue;
                }
                $tech = $techDefs[$techId];
                if ($tech->bonus_scope !== 'empire' && !$isActivePlanet) {
                    continue;
                }
                $pct = ($tech->bonus_per_level * $level) * $xpMultiplier * 100.0;
                $targetBuckets = match ($tech->bonus_type) {
                    'metal_production'     => ['metal'],
                    'crystal_production'   => ['crystal'],
                    'deuterium_production' => ['deuterium'],
                    'energy_production', 'energy_reduction' => ['energy'],
                    'all_production'       => ['metal', 'crystal', 'deuterium', 'energy'],
                    'all_mine_production'  => ['metal', 'crystal', 'deuterium'],
                    'storage_capacity'     => ['storage'],
                    default                => [],
                };
                foreach ($targetBuckets as $bucket) {
                    $techResourceItems[$bucket][$lfRecord->planet_id]['label'] = $planetLabel;
                    $techResourceItems[$bucket][$lfRecord->planet_id]['rows'][] = [
                        'slot'  => (int) $slot,
                        'level' => $level,
                        'id'    => $techId,
                        'title' => $tech->title,
                        'pct'   => $pct,
                    ];
                }
            }
        }

        $fleetSpeedPct = ($empireBonuses['fleet_speed'] ?? 0.0) * 100.0;
        $armorPct = ($empireBonuses['armor_power'] ?? 0.0) * 100.0;
        $shieldPct = ($empireBonuses['shield_power'] ?? 0.0) * 100.0;
        $weaponPct = ($empireBonuses['weapon_power'] ?? 0.0) * 100.0;
        $cargoPct = ($planetBonuses['cargo_capacity'] ?? 0.0) * 100.0;
        $fuelPct = (($empireBonuses['fuel_consumption'] ?? 0.0) + ($planetBonuses['fuel_reduction'] ?? 0.0)) * 100.0;

        $shipSpecs = [
            ['id' => 202, 'sprite' => 'transporterSmall', 'boost' => null],
            ['id' => 203, 'sprite' => 'transporterLarge', 'boost' => null],
            ['id' => 204, 'sprite' => 'fighterLight', 'boost' => 'light_fighter_boost'],
            ['id' => 205, 'sprite' => 'fighterHeavy', 'boost' => 'heavy_fighter_boost'],
            ['id' => 206, 'sprite' => 'cruiser', 'boost' => 'cruiser_boost'],
            ['id' => 207, 'sprite' => 'battleship', 'boost' => 'battleship_boost'],
            ['id' => 208, 'sprite' => 'colonyShip', 'boost' => null],
            ['id' => 209, 'sprite' => 'recycler', 'boost' => null],
            ['id' => 210, 'sprite' => 'espionageProbe', 'boost' => null],
            ['id' => 211, 'sprite' => 'bomber', 'boost' => 'bomber_boost'],
            ['id' => 213, 'sprite' => 'destroyer', 'boost' => 'destroyer_boost'],
            ['id' => 214, 'sprite' => 'deathstar', 'boost' => null],
            ['id' => 215, 'sprite' => 'interceptor', 'boost' => null],
            ['id' => 217, 'sprite' => 'resbuggy', 'boost' => null],
            ['id' => 218, 'sprite' => 'reaper', 'boost' => null],
            ['id' => 219, 'sprite' => 'explorer', 'boost' => 'pathfinder_boost'],
        ];

        $shipRows = [];
        foreach ($shipSpecs as $ship) {
            $specificBoost = $ship['boost'] !== null ? (($empireBonuses[$ship['boost']] ?? 0.0) * 100.0) : 0.0;
            $shipTitle = ObjectService::getObjectById($ship['id'])->title;
            $shipRows[] = [
                'id'     => $ship['id'],
                'sprite' => $ship['sprite'],
                'title'  => $shipTitle,
                'armor'  => $armorPct + $specificBoost,
                'shield' => $shieldPct + $specificBoost,
                'weapon' => $weaponPct + $specificBoost,
                'speed'  => $fleetSpeedPct + $specificBoost,
                'cargo'  => $cargoPct + $specificBoost,
                'fuel'   => $fuelPct,
            ];
        }

        $defenseSpecs = [
            ['id' => 401, 'sprite' => 'rocketLauncher'],
            ['id' => 402, 'sprite' => 'laserCannonLight'],
            ['id' => 403, 'sprite' => 'laserCannonHeavy'],
            ['id' => 404, 'sprite' => 'gaussCannon'],
            ['id' => 405, 'sprite' => 'ionCannon'],
            ['id' => 406, 'sprite' => 'plasmaCannon'],
            ['id' => 407, 'sprite' => 'shieldDomeSmall'],
            ['id' => 408, 'sprite' => 'shieldDomeLarge'],
        ];

        $defenseRows = [];
        foreach ($defenseSpecs as $def) {
            $defTitle = ObjectService::getObjectById($def['id'])->title;
            $defenseRows[] = [
                'id'     => $def['id'],
                'sprite' => $def['sprite'],
                'title'  => $defTitle,
                'armor'  => $armorPct,
                'shield' => $shieldPct,
                'weapon' => $weaponPct,
            ];
        }

        $miscRows = [
            ['key' => 'expedition_speed', 'val' => (($empireBonuses['expedition_speed'] ?? 0.0) + ($planetBonuses['expedition_speed'] ?? 0.0)) * 100.0, 'unit' => '%'],
            ['key' => 'expedition_resources', 'val' => (($empireBonuses['expedition_resources'] ?? 0.0) + ($empireBonuses['expedition_all'] ?? 0.0)) * 100.0, 'unit' => '%'],
            ['key' => 'expedition_ships', 'val' => (($empireBonuses['expedition_ships'] ?? 0.0) + ($empireBonuses['expedition_all'] ?? 0.0)) * 100.0, 'unit' => '%'],
            ['key' => 'expedition_dark_matter', 'val' => ($empireBonuses['expedition_dark_matter'] ?? 0.0) * 100.0, 'unit' => '%'],
            ['key' => 'expedition_finds', 'val' => (($empireBonuses['expedition_finds'] ?? 0.0) + ($planetBonuses['expedition_boost'] ?? 0.0)) * 100.0, 'unit' => '%'],
            ['key' => 'expedition_slots', 'val' => $empireBonuses['expedition_slots'] ?? 0.0, 'unit' => ''],
            ['key' => 'research_speed', 'val' => (($empireBonuses['research_speed'] ?? 0.0) + ($planetBonuses['research_speed'] ?? 0.0)) * 100.0, 'unit' => '%'],
            ['key' => 'shipyard_speed', 'val' => ($planetBonuses['shipyard_speed'] ?? 0.0) * 100.0, 'unit' => '%'],
            ['key' => 'class_bonus', 'val' => ($empireBonuses['class_bonus'] ?? 0.0) * 100.0, 'unit' => '%'],
            ['key' => 'debris_recovery', 'val' => (($empireBonuses['debris_recovery'] ?? 0.0) + ($planetBonuses['debris_recovery'] ?? 0.0)) * 100.0, 'unit' => '%'],
            ['key' => 'espionage_power', 'val' => (($empireBonuses['espionage_power'] ?? 0.0) + ($planetBonuses['spy_boost'] ?? 0.0)) * 100.0, 'unit' => '%'],
            ['key' => 'planet_fields', 'val' => $planetBonuses['planet_fields'] ?? 0.0, 'unit' => ''],
        ];

        return [
            'races'                 => $races,
            'planet_bonuses'        => $planetBonuses,
            'empire_bonuses'        => $empireBonuses,
            'planet_resource_items' => $planetResourceItems,
            'tech_resource_items'   => $techResourceItems,
            'ship_rows'             => $shipRows,
            'defense_rows'          => $defenseRows,
            'misc_rows'             => $miscRows,
        ];
    }
}

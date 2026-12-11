<?php

namespace Modules\Bots\Services;

use FFI;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use OGame\Enums\CharacterClass;
use OGame\Models\FleetMission;
use OGame\Services\BuildingQueueService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\UnitQueueService;
use Throwable;

/**
 * Pure-Rust tract-onnx FFI inference service for Bot AI v9 (168 action-aware features -> 48 actions + multi-head strategy).
 *
 * Uses process-wide OnceLock model caching inside libbot_ai_ffi.so and
 * gracefully degrades to deterministic PHP heuristics when the shared library
 * or ONNX model file is unavailable.
 */
class BotAiFfiService
{
    public const string MODEL_VERSION = 'v9';

    public const string DECISION_SOURCE_PREFIX = 'onnx_autonomous_';

    public const string DECISION_SOURCE = self::DECISION_SOURCE_PREFIX . self::MODEL_VERSION;

    public const string AUTONOMOUS_MODE_TAG = 'autonomous_' . self::MODEL_VERSION;

    /** @var array<string, string> */
    private static array $modelBuildVersionCache = [];

    public static function getModelBuildVersion(): string
    {
        $modelPath = (string) config('bots.ai_model_path', __DIR__ . '/../../resources/models/bot_brain.onnx');
        $mtime = is_file($modelPath) ? (int) @filemtime($modelPath) : 0;
        $cacheKey = $mtime . '|' . $modelPath;
        if (isset(self::$modelBuildVersionCache[$cacheKey])) {
            return self::$modelBuildVersionCache[$cacheKey];
        }

        if ($mtime > 0 && is_file($modelPath)) {
            $hash = @hash_file('sha256', $modelPath);
            if (is_string($hash) && strlen($hash) >= 8) {
                return self::$modelBuildVersionCache[$cacheKey] = self::MODEL_VERSION . '+' . substr($hash, 0, 8);
            }
        }

        return self::$modelBuildVersionCache[$cacheKey] = self::MODEL_VERSION;
    }

    public const int BASE_FEATURE_DIM = 72;

    public const int FEATURE_DIM = 168;

    public const int MACRO_ACTION_DIM = 48;

    public const int STRATEGY_DIM = 4;

    /** @var array<int, int> */
    private const array SAVE_TARGET_BUCKETS = [0, 1, 2, 4, 11, 13, 14, 15];

    /**
     * Canonical 48 action buckets matching BotBrainNetV4 ONNX macro_logits output head.
     *
     * @var array<int, string>
     */
    public const array MACRO_ACTIONS = [
        // 0..12: Buildings
        0 => 'build_building:metal_mine',
        1 => 'build_building:crystal_mine',
        2 => 'build_building:deuterium_synthesizer',
        3 => 'build_building:solar_plant',
        4 => 'build_building:fusion_plant',
        5 => 'build_building:metal_store',
        6 => 'build_building:crystal_store',
        7 => 'build_building:deuterium_store',
        8 => 'build_building:robot_factory',
        9 => 'build_building:shipyard',
        10 => 'build_building:research_lab',
        11 => 'build_building:nano_factory',
        12 => 'build_building:terraformer',
        // 13..27: Granular Researches
        13 => 'launch_research:astrophysics',
        14 => 'launch_research:energy_technology',
        15 => 'launch_research:plasma_technology',
        16 => 'launch_research:computer_technology',
        17 => 'launch_research:espionage_technology',
        18 => 'launch_research:weapon_technology',
        19 => 'launch_research:shielding_technology',
        20 => 'launch_research:armor_technology',
        21 => 'launch_research:combustion_drive',
        22 => 'launch_research:impulse_drive',
        23 => 'launch_research:hyperspace_drive',
        24 => 'launch_research:laser_technology',
        25 => 'launch_research:ion_technology',
        26 => 'launch_research:hyperspace_technology',
        27 => 'launch_research:intergalactic_research_network',
        // 28..46: Granular Ships & Defenses
        28 => 'build_unit:small_cargo',
        29 => 'build_unit:large_cargo',
        30 => 'build_unit:light_fighter',
        31 => 'build_unit:heavy_fighter',
        32 => 'build_unit:cruiser',
        33 => 'build_unit:battle_ship',
        34 => 'build_unit:battlecruiser',
        35 => 'build_unit:destroyer',
        36 => 'build_unit:bomber',
        37 => 'build_unit:recycler',
        38 => 'build_unit:espionage_probe',
        39 => 'build_unit:solar_satellite',
        40 => 'build_unit:pathfinder',
        41 => 'build_unit:rocket_launcher',
        42 => 'build_unit:light_laser',
        43 => 'build_unit:heavy_laser',
        44 => 'build_unit:gauss_cannon',
        45 => 'build_unit:plasma_turret',
        46 => 'build_unit:colony_ship',
        // 47: Explicit strategic wait/save resources
        47 => 'strategic:save_resources',
    ];

    /**
     * @var array<int, string>
     */
    private const array BUILDING_BUCKETS = [
        0 => 'metal_mine',
        1 => 'crystal_mine',
        2 => 'deuterium_synthesizer',
        3 => 'solar_plant',
        4 => 'fusion_plant',
        5 => 'metal_store',
        6 => 'crystal_store',
        7 => 'deuterium_store',
        8 => 'robot_factory',
        9 => 'shipyard',
        10 => 'research_lab',
        11 => 'nano_factory',
        12 => 'terraformer',
    ];

    /**
     * @var array<int, string>
     */
    private const array RESEARCH_BUCKETS = [
        13 => 'astrophysics',
        14 => 'energy_technology',
        15 => 'plasma_technology',
        16 => 'computer_technology',
        17 => 'espionage_technology',
        18 => 'weapon_technology',
        19 => 'shielding_technology',
        20 => 'armor_technology',
        21 => 'combustion_drive',
        22 => 'impulse_drive',
        23 => 'hyperspace_drive',
        24 => 'laser_technology',
        25 => 'ion_technology',
        26 => 'hyperspace_technology',
        27 => 'intergalactic_research_network',
    ];

    /**
     * @var array<int, string>
     */
    private const array UNIT_BUCKETS = [
        28 => 'small_cargo',
        29 => 'large_cargo',
        30 => 'light_fighter',
        31 => 'heavy_fighter',
        32 => 'cruiser',
        33 => 'battle_ship',
        34 => 'battlecruiser',
        35 => 'destroyer',
        36 => 'bomber',
        37 => 'recycler',
        38 => 'espionage_probe',
        39 => 'solar_satellite',
        40 => 'pathfinder',
        41 => 'rocket_launcher',
        42 => 'light_laser',
        43 => 'heavy_laser',
        44 => 'gauss_cannon',
        45 => 'plasma_turret',
        46 => 'colony_ship',
    ];

    private static FFI|null $sharedFfi = null;

    private static string|null $initializedModelPath = null;

    private static int $loadedInputDim = 0;

    private static bool $unavailableLogged = false;

    private static int $turnInferenceCount = 0;

    private static float $turnTotalLatencyUs = 0.0;

    /**
     * @var array{expedition_appetite: float, merchant_urgency: float, colonize_priority: float, fleet_aggression: float}
     */
    private static array $lastStrategy = [
        'expedition_appetite' => 0.5,
        'merchant_urgency' => 0.5,
        'colonize_priority' => 0.5,
        'fleet_aggression' => 0.5,
    ];

    /**
     * @var array{batch_scale: float, strategy: array{expedition_appetite: float, merchant_urgency: float, colonize_priority: float, fleet_aggression: float}}
     */
    private static array $lastAux = [
        'batch_scale' => 0.5,
        'strategy' => [
            'expedition_appetite' => 0.5,
            'merchant_urgency' => 0.5,
            'colonize_priority' => 0.5,
            'fleet_aggression' => 0.5,
        ],
    ];

    /**
     * @var array<int, array<string, int>>
     */
    private static array $inFlightUnitsCache = [];

    public static function clearCache(): void
    {
        self::$turnInferenceCount = 0;
        self::$turnTotalLatencyUs = 0.0;
        self::$inFlightUnitsCache = [];
        self::$lastStrategy = [
            'expedition_appetite' => 0.5,
            'merchant_urgency' => 0.5,
            'colonize_priority' => 0.5,
            'fleet_aggression' => 0.5,
        ];
        self::$lastAux = [
            'batch_scale' => 0.5,
            'strategy' => self::$lastStrategy,
        ];
    }

    public static function resetFfiForTests(): void
    {
        self::$sharedFfi = null;
        self::$initializedModelPath = null;
        self::$loadedInputDim = 0;
        self::$unavailableLogged = false;
        self::clearCache();
    }

    /**
     * @return array{expedition_appetite: float, merchant_urgency: float, colonize_priority: float, fleet_aggression: float}
     */
    public function getLastStrategy(): array
    {
        return self::$lastStrategy;
    }

    /**
     * @return array{batch_scale: float, strategy: array{expedition_appetite: float, merchant_urgency: float, colonize_priority: float, fleet_aggression: float}}
     */
    public function getLastAux(): array
    {
        return self::$lastAux;
    }

    /**
     * Preload active (in-flight / non-canceled / unprocessed) ship counts once per bot turn.
     *
     * @return array<string, int>
     */
    public function preloadInFlightUnits(PlayerService $player): array
    {
        $botId = $player->getId();
        if (isset(self::$inFlightUnitsCache[$botId])) {
            return self::$inFlightUnitsCache[$botId];
        }

        $shipCols = [
            'small_cargo',
            'large_cargo',
            'light_fighter',
            'heavy_fighter',
            'cruiser',
            'battle_ship',
            'battlecruiser',
            'destroyer',
            'bomber',
            'recycler',
            'espionage_probe',
            'pathfinder',
            'reaper',
            'colony_ship',
        ];
        $selectExpr = implode(', ', array_map(
            static fn (string $col): string => "COALESCE(SUM({$col}), 0) as {$col}",
            $shipCols
        ));

        /** @var object|null $row */
        $row = FleetMission::where('user_id', $botId)
            ->where('canceled', 0)
            ->where('processed', 0)
            ->selectRaw($selectExpr)
            ->first();

        $totals = [];
        foreach ($shipCols as $col) {
            $totals[$col] = $row !== null ? max(0, (int) ($row->{$col} ?? 0)) : 0;
        }

        self::$inFlightUnitsCache[$botId] = $totals;

        return $totals;
    }

    /**
     * Compute total empire ships across all planets, moons, active unit queues, and in-flight missions.
     *
     * @return array<string, int>
     */
    private function getEmpireUnitTotals(PlayerService $player): array
    {
        $totals = $this->preloadInFlightUnits($player);
        $unitQueueService = resolve(UnitQueueService::class);
        $trackedByObjectId = [];
        foreach (array_keys($totals) as $machineName) {
            try {
                $obj = ObjectService::getUnitObjectByMachineName($machineName);
                $trackedByObjectId[$obj->id] = $machineName;
            } catch (Throwable) {
                // Ignore unknown ship types
            }
        }

        foreach ($player->planets->all() as $body) {
            foreach (array_keys($totals) as $machineName) {
                $totals[$machineName] += $body->getObjectAmount($machineName);
            }
            foreach ($unitQueueService->retrieveQueueItems($body) as $qItem) {
                $objId = (int) $qItem->object_id;
                if (isset($trackedByObjectId[$objId])) {
                    $totals[$trackedByObjectId[$objId]] += (int) $qItem->object_amount;
                }
            }
        }

        return $totals;
    }

    public function getMode(): string
    {
        $mode = strtolower((string) config('bots.ai_mode', 'shadow'));

        return in_array($mode, ['off', 'shadow', 'active', 'autonomous'], true) ? $mode : 'off';
    }

    public function isEnabled(): bool
    {
        return $this->getMode() !== 'off';
    }

    public function getDefaultModelPath(): string
    {
        return (string) config('bots.ai_model_path', base_path('Modules/Bots/resources/models/bot_brain.onnx'));
    }

    public function getLibraryPath(): string
    {
        $configured = config('bots.ai_lib_path');
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        return base_path('storage/rust-libs/libbot_ai_ffi.so');
    }

    public function isAvailable(string|null $modelPathOverride = null): bool
    {
        if (!$this->isEnabled() && $modelPathOverride === null) {
            return false;
        }

        $modelPath = $modelPathOverride ?? $this->getDefaultModelPath();
        $libPath = $this->getLibraryPath();

        if (!is_file($libPath) || !is_file($modelPath)) {
            return false;
        }

        return $this->ensureInitialized($libPath, $modelPath);
    }

    /**
     * Extract the normalized 64-float empire + planet + tactical state vector for Bot AI v4 inference.
     *
     * @param array{
     *     incoming_threat?: bool,
     *     expected_loot?: float|int,
     *     expected_debris?: float|int,
     *     target_defense_units?: float|int,
     *     target_ship_units?: float|int,
     *     heavy_defense_units?: float|int,
     *     capital_ship_units?: float|int,
     *     fuel_cost?: float|int,
     *     is_inactive?: bool,
     *     is_war_target?: bool,
     *     distance?: int
     * } $raidContext
     * @return array<int, float>
     */
    private function extractBaseFeatures(BotContext $context, array $raidContext = []): array
    {
        $planet = $context->planetService;
        $player = $context->playerService;

        $metal = max(0.0, $context->getMetal());
        $crystal = max(0.0, $context->getCrystal());
        $deut = max(0.0, $context->getDeuterium());
        $totalRes = max(10000.0, $metal + $crystal + $deut);

        $metalMax = max(10000.0, $context->getMetalStorage());
        $crystalMax = max(10000.0, $context->getCrystalStorage());
        $deutMax = max(10000.0, $context->getDeuteriumStorage());

        $maxFields = max(1, $context->getMaxFields());
        $usedFields = max(0, $context->getUsedFields());

        $expectedLoot = max(0.0, (float) ($raidContext['expected_loot'] ?? 0.0));
        $expectedDebris = max(0.0, (float) ($raidContext['expected_debris'] ?? 0.0));
        $targetDefUnits = max(0.0, (float) ($raidContext['target_defense_units'] ?? 0.0));
        $targetShipUnits = max(0.0, (float) ($raidContext['target_ship_units'] ?? 0.0));
        $targetUnits = $targetDefUnits + $targetShipUnits;
        $heavyDefUnits = max(0.0, (float) ($raidContext['heavy_defense_units'] ?? 0.0));
        $capitalShipUnits = max(0.0, (float) ($raidContext['capital_ship_units'] ?? 0.0));
        $fuelCost = max(0.0, (float) ($raidContext['fuel_cost'] ?? 0.0));
        $isInactive = !empty($raidContext['is_inactive']);
        $isWarTarget = !empty($raidContext['is_war_target']);
        $distance = max(0, (int) ($raidContext['distance'] ?? 0));

        $raidPrioritySignal = 0.0;
        if ($expectedLoot > 0.0) {
            $raidPrioritySignal = $this->clamp(
                ($isInactive ? 0.45 : 0.15) + ($isWarTarget ? 0.35 : 0.0) - min(0.35, $distance / 20000.0),
                0.0,
                1.0
            );
        }

        $allPlanets = $player->planets->all();
        $planetCount = count($allPlanets);
        $maxPlanets = max(1, $player->getMaxPlanetAmount());
        $planetEcon = (
            $context->getBuildingLevel('metal_mine')
            + $context->getBuildingLevel('crystal_mine')
            + $context->getBuildingLevel('deuterium_synthesizer')
        ) / 3.0;
        $empireEconSum = 0.0;
        $econPlanetCount = 0;
        foreach ($allPlanets as $ep) {
            if ($ep->isMoon()) {
                continue;
            }
            $econPlanetCount++;
            if ($ep->getPlanetId() === $context->planetId) {
                $empireEconSum += $planetEcon;
            } else {
                $empireEconSum += (
                    $ep->getObjectLevel('metal_mine')
                    + $ep->getObjectLevel('crystal_mine')
                    + $ep->getObjectLevel('deuterium_synthesizer')
                ) / 3.0;
            }
        }
        $empireAvgEcon = $empireEconSum / max(1, $econPlanetCount);
        $fleetUsed = $player->getFleetSlotsInUse();
        $fleetMax = max(1, $player->getFleetSlotsMax());
        $expUsed = $player->getExpeditionSlotsInUse();
        $expMax = max(1, $player->getExpeditionSlotsMax());

        $driveSum = $context->getResearchLevel('combustion_drive')
            + $context->getResearchLevel('impulse_drive')
            + $context->getResearchLevel('hyperspace_drive');
        $combatSum = $context->getResearchLevel('weapon_technology')
            + $context->getResearchLevel('shielding_technology')
            + $context->getResearchLevel('armor_technology');

        $capitalShips = $planet->getObjectAmount('battle_ship')
            + $planet->getObjectAmount('battlecruiser')
            + $planet->getObjectAmount('destroyer')
            + $planet->getObjectAmount('bomber');
        $combatShips = $planet->getObjectAmount('light_fighter')
            + $planet->getObjectAmount('heavy_fighter')
            + $planet->getObjectAmount('cruiser')
            + $capitalShips
            + $planet->getObjectAmount('pathfinder');
        $defenses = $planet->getObjectAmount('rocket_launcher')
            + $planet->getObjectAmount('light_laser')
            + $planet->getObjectAmount('heavy_laser')
            + $planet->getObjectAmount('gauss_cannon')
            + $planet->getObjectAmount('ion_cannon')
            + $planet->getObjectAmount('plasma_turret');
        $cargos = $planet->getObjectAmount('small_cargo') + $planet->getObjectAmount('large_cargo');

        $metalH = max(0.0, $planet->getMetalProductionPerHour());
        $crystalH = max(0.0, $planet->getCrystalProductionPerHour());
        $deutH = max(0.0, $planet->getDeuteriumProductionPerHour());

        $buildingQueueFill = resolve(BuildingQueueService::class)->retrieveQueue($planet)->count();
        $unitQueueFill = resolve(UnitQueueService::class)->retrieveQueueItems($planet)->count();

        $energyMax = max(0.0, (float) $planet->energyProduction()->get());
        $energyUsed = max(1.0, (float) $planet->energyConsumption()->get());

        return [
            // 0..31: Core v3 features
            0 => $this->clamp(log1p($metal) / 20.0, 0.0, 1.5),
            1 => $this->clamp(log1p($crystal) / 20.0, 0.0, 1.5),
            2 => $this->clamp(log1p($deut) / 20.0, 0.0, 1.5),
            3 => $this->clamp($metal / $metalMax, 0.0, 2.0),
            4 => $this->clamp($crystal / $crystalMax, 0.0, 2.0),
            5 => $this->clamp($deut / $deutMax, 0.0, 2.0),
            6 => $this->clamp($context->getEnergy() / 5000.0, -1.0, 1.0),
            7 => $this->clamp($usedFields / $maxFields, 0.0, 1.5),
            8 => $this->clamp($context->getBuildingLevel('metal_mine') / 50.0, 0.0, 1.5),
            9 => $this->clamp($context->getBuildingLevel('crystal_mine') / 50.0, 0.0, 1.5),
            10 => $this->clamp($context->getBuildingLevel('deuterium_synthesizer') / 50.0, 0.0, 1.5),
            11 => $this->clamp($context->getBuildingLevel('solar_plant') / 40.0, 0.0, 1.5),
            12 => $this->clamp($context->getBuildingLevel('robot_factory') / 20.0, 0.0, 1.5),
            13 => $this->clamp($context->getBuildingLevel('shipyard') / 20.0, 0.0, 1.5),
            14 => $this->clamp($context->getBuildingLevel('research_lab') / 20.0, 0.0, 1.5),
            15 => $this->clamp($context->getBuildingLevel('nano_factory') / 15.0, 0.0, 1.5),
            16 => $this->clamp($context->getResearchLevel('astrophysics') / 25.0, 0.0, 1.5),
            17 => $this->clamp($context->getResearchLevel('plasma_technology') / 25.0, 0.0, 1.5),
            18 => $this->clamp($context->getResearchLevel('weapon_technology') / 25.0, 0.0, 1.5),
            19 => $context->hasCargoShips() ? 1.0 : 0.0,
            20 => $context->isResearchInProgress() ? 1.0 : 0.0,
            21 => $context->profile === BotTurnService::PROFILE_MINER ? 1.0 : 0.0,
            22 => $context->profile === BotTurnService::PROFILE_RAIDER ? 1.0 : 0.0,
            23 => $context->profile === BotTurnService::PROFILE_SCIENTIST ? 1.0 : 0.0,
            24 => $context->subType === BotTurnService::SUBTYPE_DEFENSIVE ? 1.0 : 0.0,
            25 => $context->subType === BotTurnService::SUBTYPE_BALANCED ? 1.0 : 0.0,
            26 => $context->subType === BotTurnService::SUBTYPE_OFFENSIVE ? 1.0 : 0.0,
            27 => !empty($raidContext['incoming_threat']) ? 1.0 : 0.0,
            28 => $this->clamp(log1p($expectedLoot) / 20.0, 0.0, 1.5),
            29 => $this->clamp(log1p($expectedDebris) / 20.0, 0.0, 1.5),
            30 => $this->clamp(log1p($targetUnits) / 15.0, 0.0, 1.5),
            31 => $raidPrioritySignal,
            // 32..63: Expanded Empire + Fleet + Queue + Class telemetry
            32 => $this->clamp($context->getBuildingLevel('fusion_plant') / 30.0, 0.0, 1.5),
            33 => $this->clamp($context->getBuildingLevel('metal_store') / 20.0, 0.0, 1.5),
            34 => $this->clamp($context->getBuildingLevel('crystal_store') / 20.0, 0.0, 1.5),
            35 => $this->clamp($context->getBuildingLevel('deuterium_store') / 20.0, 0.0, 1.5),
            36 => $this->clamp(($planet->getPlanetTempMax() + 140.0) / 300.0, 0.0, 1.5),
            37 => $this->clamp($planetCount / 15.0, 0.0, 1.5),
            38 => $this->clamp(($maxPlanets - $planetCount) / 5.0, -0.5, 1.5),
            39 => $this->clamp($fleetUsed / $fleetMax, 0.0, 1.5),
            40 => $this->clamp($expUsed / $expMax, 0.0, 1.5),
            41 => $this->clamp($context->getResearchLevel('energy_technology') / 25.0, 0.0, 1.5),
            42 => $this->clamp($context->getResearchLevel('computer_technology') / 25.0, 0.0, 1.5),
            43 => $this->clamp($driveSum / 45.0, 0.0, 1.5),
            44 => $this->clamp($combatSum / 60.0, 0.0, 1.5),
            45 => $this->clamp(log1p($combatShips) / 12.0, 0.0, 1.5),
            46 => $this->clamp(log1p($defenses) / 12.0, 0.0, 1.5),
            47 => $this->clamp(log1p($cargos) / 10.0, 0.0, 1.5),
            48 => $this->clamp(log1p($metalH) / 20.0, 0.0, 1.5),
            49 => $this->clamp(log1p($crystalH) / 20.0, 0.0, 1.5),
            50 => $this->clamp(log1p($deutH) / 20.0, 0.0, 1.5),
            51 => $this->clamp(log1p($planet->getObjectAmount('solar_satellite')) / 10.0, 0.0, 1.5),
            52 => $this->clamp(log1p($planet->getObjectAmount('crawler')) / 10.0, 0.0, 1.5),
            53 => $this->clamp(log1p($planet->getObjectAmount('recycler')) / 10.0, 0.0, 1.5),
            54 => $this->clamp(log1p($planet->getObjectAmount('espionage_probe')) / 10.0, 0.0, 1.5),
            55 => $this->clamp($buildingQueueFill / 5.0, 0.0, 1.5),
            56 => $this->clamp($unitQueueFill / 3.0, 0.0, 1.5),
            57 => $planet->isMoon() ? 1.0 : 0.0,
            58 => $context->characterClass === CharacterClass::COLLECTOR->value ? 1.0 : 0.0,
            59 => $context->characterClass === CharacterClass::GENERAL->value ? 1.0 : 0.0,
            60 => $context->characterClass === CharacterClass::DISCOVERER->value ? 1.0 : 0.0,
            61 => $this->clamp($energyMax / $energyUsed, 0.0, 2.0),
            62 => $this->clamp(($metal - (1.5 * $crystal)) / $totalRes, -1.0, 1.0),
            63 => $this->clamp($deut / $totalRes, 0.0, 1.0),
            // 64..71: Bot AI v6 Empire & Tactical Fleet-Comp Telemetry
            64 => $this->clamp(($planetEcon / max(1.0, $empireAvgEcon)) / 2.0, 0.0, 1.5),
            65 => $this->clamp(($context->getResearchLevel('intergalactic_research_network') + $context->getBuildingLevel('research_lab')) / 30.0, 0.0, 1.5),
            66 => $this->clamp(max(0, $maxPlanets - $planetCount) / $maxPlanets, 0.0, 1.0),
            67 => $combatShips > 0 ? $this->clamp($capitalShips / $combatShips, 0.0, 1.0) : 0.0,
            68 => $targetDefUnits > 0.0 ? $this->clamp($heavyDefUnits / $targetDefUnits, 0.0, 1.0) : 0.0,
            69 => $targetShipUnits > 0.0 ? $this->clamp($capitalShipUnits / $targetShipUnits, 0.0, 1.0) : 0.0,
            70 => $this->clamp(log1p($fuelCost) / 14.0, 0.0, 1.5),
            71 => $this->clamp($distance / 20000.0, 0.0, 1.5),
        ];
    }

    /**
     * Extract full 168-float v9 feature vector: [0..71] base telemetry + [72..119] legal_mask + [120..167] action_readiness.
     *
     * @param array<string, mixed> $raidContext
     * @return array<int, float>
     */
    public function extractFeatures(BotContext $context, array $raidContext = []): array
    {
        $base = $this->extractBaseFeatures($context, $raidContext);
        if ($raidContext !== []) {
            for ($i = 0; $i < self::MACRO_ACTION_DIM * 2; $i++) {
                $base[] = 0.0;
            }

            return $base;
        }

        $signals = $this->computeActionSignals($context);
        foreach ($signals['legal'] as $v) {
            $base[] = $v;
        }
        foreach ($signals['readiness'] as $v) {
            $base[] = $v;
        }

        return $base;
    }

    /**
     * Compute exact 48D live legality mask and 48D affordability readiness matching buildAutonomousActions() 1:1.
     *
     * @return array{legal: array<int, float>, readiness: array<int, float>}
     */
    public function computeActionSignals(BotContext $context): array
    {
        $planet = $context->planetService;
        $player = $context->playerService;
        $isMoon = $planet->isMoon();
        $energy = $context->getEnergy();
        $solarLevel = $context->getBuildingLevel('solar_plant');
        $fusionLevel = $context->getBuildingLevel('fusion_plant');
        $metalLevel = $context->getBuildingLevel('metal_mine');
        $crystalLevel = $context->getBuildingLevel('crystal_mine');
        $deutLevel = $context->getBuildingLevel('deuterium_synthesizer');
        $shipyardLevel = $context->getBuildingLevel('shipyard');
        $labLevel = $context->getBuildingLevel('research_lab');

        $hasEnergyEmergency = !$isMoon && ($energy < 0 || (($metalLevel + $crystalLevel + $deutLevel) >= 1 && $solarLevel === 0 && $fusionLevel === 0));
        $metalCap = max(10000.0, $context->getMetalStorage());
        $crystalCap = max(10000.0, $context->getCrystalStorage());
        $deutCap = max(10000.0, $context->getDeuteriumStorage());
        $metalAmt = max(0.0, $context->getMetal());
        $crystalAmt = max(0.0, $context->getCrystal());
        $deutAmt = max(0.0, $context->getDeuterium());
        $metalRatio = $metalAmt / $metalCap;
        $crystalRatio = $crystalAmt / $crystalCap;
        $deutRatio = $deutAmt / $deutCap;
        $freeFields = $context->getMaxFields() - $context->getUsedFields();

        $buildingQueueService = resolve(BuildingQueueService::class);
        $buildQueue = $buildingQueueService->retrieveQueue($planet);
        $maxQueueFill = max(1, min(5, (int) config('bots.max_build_queue_fill', 2)));
        $queuedCount = $buildQueue->count();
        $buildingQueueFull = $buildQueue->isQueueFull() || $queuedCount >= $maxQueueFill;
        /** @var array<int, bool> $queuedBuildingObjectIds */
        $queuedBuildingObjectIds = [];
        foreach ($buildQueue->queue as $qBuildingItem) {
            $queuedBuildingObjectIds[$qBuildingItem->object->id] = true;
        }
        $remainingFields = $planet->getPlanetFieldMax() - ($planet->getBuildingCount() + $queuedCount);

        $unitQueueFull = false;
        /** @var array<int, int> $queuedByObjectId */
        $queuedByObjectId = [];
        if ($shipyardLevel >= 1) {
            $unitQueueService = resolve(UnitQueueService::class);
            $unitQueueItems = $unitQueueService->retrieveQueueItems($planet);
            $lastQueueTimeEnd = $unitQueueService->retrieveQueueTimeEnd($planet);
            $unitQueueFull = $unitQueueItems->count() >= 3
                || ($lastQueueTimeEnd && ($lastQueueTimeEnd - time()) > 7200);
            foreach ($unitQueueItems as $qItem) {
                $objId = (int) $qItem->object_id;
                $queuedByObjectId[$objId] = ($queuedByObjectId[$objId] ?? 0) + (int) $qItem->object_amount;
            }
        }

        $econLvl = ($metalLevel + $crystalLevel + $deutLevel) / 3.0;
        $totalCombatShips = $planet->getObjectAmount('light_fighter')
            + $planet->getObjectAmount('heavy_fighter')
            + $planet->getObjectAmount('cruiser')
            + $planet->getObjectAmount('battle_ship')
            + $planet->getObjectAmount('battlecruiser')
            + $planet->getObjectAmount('destroyer')
            + $planet->getObjectAmount('bomber')
            + $planet->getObjectAmount('reaper')
            + ($queuedByObjectId[204] ?? 0)
            + ($queuedByObjectId[205] ?? 0)
            + ($queuedByObjectId[206] ?? 0)
            + ($queuedByObjectId[207] ?? 0)
            + ($queuedByObjectId[211] ?? 0)
            + ($queuedByObjectId[213] ?? 0)
            + ($queuedByObjectId[215] ?? 0)
            + ($queuedByObjectId[218] ?? 0);

        $fleetAggression = (float) (self::$lastStrategy['fleet_aggression'] ?? 0.5);
        if ($econLvl < 8.0) {
            $combatFleetCap = ($context->profile === BotTurnService::PROFILE_RAIDER || $context->subType === BotTurnService::SUBTYPE_OFFENSIVE) ? 15 : 0;
        } else {
            $baseFleetCap = 16.0 * pow(1.22, min(28.0, $econLvl - 8.0));
            $profMult = match ($context->profile) {
                BotTurnService::PROFILE_RAIDER => 1.8,
                BotTurnService::PROFILE_MINER => 0.7,
                default => 1.0,
            };
            $subMult = match ($context->subType) {
                BotTurnService::SUBTYPE_OFFENSIVE => 1.4,
                BotTurnService::SUBTYPE_DEFENSIVE => 0.55,
                default => 1.0,
            };
            $combatFleetCap = max(15, (int) round($baseFleetCap * $profMult * $subMult * (0.7 + (0.6 * $fleetAggression))));
        }

        $profileCargoCap = match ($context->profile) {
            BotTurnService::PROFILE_MINER => 4000,
            BotTurnService::PROFILE_RAIDER => 8000,
            default => 5000,
        };
        $cargoCap = min($profileCargoCap, max(120, (int) round(30.0 * pow(1.18, min(28.0, $econLvl)))));
        $currentCargos = $planet->getObjectAmount('small_cargo')
            + $planet->getObjectAmount('large_cargo')
            + ($queuedByObjectId[202] ?? 0)
            + ($queuedByObjectId[203] ?? 0);
        $probeCap = $context->profile === BotTurnService::PROFILE_RAIDER ? 120 : 75;
        $recyclerCap = max(30, min(2500, (int) ceil($totalCombatShips * 0.25) + 40));
        $pathfinderCap = min(300, max(20, $player->getExpeditionSlotsMax() * 30));

        $defenseCaps = match ($context->subType) {
            BotTurnService::SUBTYPE_DEFENSIVE => [
                'rocket_launcher' => 15000,
                'light_laser' => 8000,
                'heavy_laser' => 2000,
                'gauss_cannon' => 600,
                'plasma_turret' => 200,
            ],
            BotTurnService::SUBTYPE_OFFENSIVE => [
                'rocket_launcher' => 2500,
                'light_laser' => 1500,
                'heavy_laser' => 300,
                'gauss_cannon' => 100,
                'plasma_turret' => 40,
            ],
            default => [
                'rocket_launcher' => 6000,
                'light_laser' => 3500,
                'heavy_laser' => 800,
                'gauss_cannon' => 250,
                'plasma_turret' => 100,
            ],
        };

        $planetCount = max(1, $player->planets->planetCount());
        $maxPlanets = $player->getMaxPlanetAmount();
        $empireUnits = $this->getEmpireUnitTotals($player);
        $empireProbes = $empireUnits['espionage_probe'] ?? 0;
        $empireProbeCap = max(180, $probeCap * min(5, max(2, $planetCount)));
        $empireCargos = ($empireUnits['small_cargo'] ?? 0) + ($empireUnits['large_cargo'] ?? 0);
        $empireCargoCap = $cargoCap * max(2, $planetCount);
        $empireRecyclers = $empireUnits['recycler'] ?? 0;
        $empireRecyclerCap = $recyclerCap * min(4, max(2, $planetCount));
        $empirePathfinders = $empireUnits['pathfinder'] ?? 0;
        $empirePathfinderCap = $pathfinderCap * min(3, max(1, $planetCount));
        $empireCombatShips = ($empireUnits['light_fighter'] ?? 0)
            + ($empireUnits['heavy_fighter'] ?? 0)
            + ($empireUnits['cruiser'] ?? 0)
            + ($empireUnits['battle_ship'] ?? 0)
            + ($empireUnits['battlecruiser'] ?? 0)
            + ($empireUnits['destroyer'] ?? 0)
            + ($empireUnits['bomber'] ?? 0)
            + ($empireUnits['reaper'] ?? 0);
        $empireCombatCap = max(30, $combatFleetCap * min(5, max(2, $planetCount)));

        $legal = array_fill(0, self::MACRO_ACTION_DIM, 0.0);
        $readiness = array_fill(0, self::MACRO_ACTION_DIM, 0.0);
        $anyLegal = false;

        $computeReadiness = function (float $cm, float $cc, float $cd) use ($metalAmt, $crystalAmt, $deutAmt, $metalCap, $crystalCap, $deutCap): float {
            if ($cm > $metalCap || $cc > $crystalCap || $cd > $deutCap) {
                return 0.05;
            }
            $rm = $cm > 0.0 ? ($metalAmt / $cm) : 1.0;
            $rc = $cc > 0.0 ? ($crystalAmt / $cc) : 1.0;
            $rd = $cd > 0.0 ? ($deutAmt / $cd) : 1.0;

            return $this->clamp(min($rm, $rc, $rd), 0.0, 1.0);
        };

        // 0..12 Buildings
        if (!$buildingQueueFull) {
            foreach (self::BUILDING_BUCKETS as $bIdx => $machineName) {
                if (!$this->isBuildingCandidateAllowed(
                    $machineName,
                    $context,
                    $planet,
                    $freeFields,
                    $remainingFields,
                    $queuedCount,
                    $queuedBuildingObjectIds,
                    $hasEnergyEmergency,
                    $econLvl
                )) {
                    continue;
                }
                $isEnergyRescue = $hasEnergyEmergency && ($machineName === 'solar_plant' || $machineName === 'fusion_plant');
                $isStorageOverflow = ($machineName === 'metal_store' && $metalRatio >= 0.92)
                    || ($machineName === 'crystal_store' && $crystalRatio >= 0.92)
                    || ($machineName === 'deuterium_store' && $deutRatio >= 0.92);
                $isEmergency = $isEnergyRescue || $isStorageOverflow;

                $price = ObjectService::getObjectPrice($machineName, $planet);
                if ($isEmergency || $planet->hasResources($price)) {
                    $legal[$bIdx] = 1.0;
                    $readiness[$bIdx] = 1.0;
                    $anyLegal = true;
                } else {
                    $readiness[$bIdx] = $computeReadiness(
                        (float) $price->metal->get(),
                        (float) $price->crystal->get(),
                        (float) $price->deuterium->get()
                    );
                }
            }
        }

        // 13..27 Researches
        if (!$isMoon && $labLevel >= 1 && !$context->isResearchInProgress()) {
            foreach (self::RESEARCH_BUCKETS as $rIdx => $techName) {
                if ($techName === 'astrophysics' && $labLevel < 3) {
                    continue;
                }
                if (!ObjectService::objectRequirementsMet($techName, $planet)) {
                    continue;
                }
                $price = ObjectService::getObjectPrice($techName, $planet);
                if ($planet->hasResources($price)) {
                    $legal[$rIdx] = 1.0;
                    $readiness[$rIdx] = 1.0;
                    $anyLegal = true;
                } else {
                    $readiness[$rIdx] = $computeReadiness(
                        (float) $price->metal->get(),
                        (float) $price->crystal->get(),
                        (float) $price->deuterium->get()
                    );
                }
            }
        }

        // 28..46 Units & Defenses
        if ($shipyardLevel >= 1 && !$unitQueueFull) {
            foreach (self::UNIT_BUCKETS as $uIdx => $unitName) {
                if ($isMoon && $unitName === 'solar_satellite') {
                    continue;
                }
                if ($hasEnergyEmergency && $unitName !== 'solar_satellite') {
                    continue;
                }
                if ($unitName === 'solar_satellite' && !$hasEnergyEmergency && $energy >= 50) {
                    continue;
                }

                $unitObj = ObjectService::getUnitObjectByMachineName($unitName);
                $unitTotal = $planet->getObjectAmount($unitName) + ($queuedByObjectId[$unitObj->id] ?? 0);

                if ($unitName === 'colony_ship' && ($planetCount >= $maxPlanets || $unitTotal >= 1)) {
                    continue;
                }
                if ($unitName === 'espionage_probe' && ($unitTotal >= $probeCap || $empireProbes >= $empireProbeCap)) {
                    continue;
                }
                if ($unitName === 'recycler' && ($unitTotal >= $recyclerCap || $empireRecyclers >= $empireRecyclerCap)) {
                    continue;
                }
                if ($unitName === 'pathfinder' && ($unitTotal >= $pathfinderCap || $empirePathfinders >= $empirePathfinderCap)) {
                    continue;
                }
                if ($unitName === 'small_cargo' && $econLvl >= 12.0 && $unitTotal >= min(600, (int) ceil($cargoCap / 4))) {
                    continue;
                }
                if (in_array($unitName, ['small_cargo', 'large_cargo'], true) && ($currentCargos >= $cargoCap || $empireCargos >= $empireCargoCap)) {
                    continue;
                }
                if (isset($defenseCaps[$unitName]) && $unitTotal >= $defenseCaps[$unitName]) {
                    continue;
                }
                if (
                    in_array($unitName, ['light_fighter', 'heavy_fighter', 'cruiser', 'battle_ship', 'battlecruiser', 'destroyer', 'bomber'], true)
                    && ($totalCombatShips >= $combatFleetCap || $empireCombatShips >= $empireCombatCap)
                ) {
                    continue;
                }
                if (!ObjectService::objectRequirementsMet($unitName, $planet) || !ObjectService::objectCharacterClassMet($unitName, $planet)) {
                    continue;
                }

                $maxBuild = ObjectService::getObjectMaxBuildAmount($unitName, $planet, true);
                if ($maxBuild > 0) {
                    $legal[$uIdx] = 1.0;
                    $readiness[$uIdx] = 1.0;
                    $anyLegal = true;
                } else {
                    $price = ObjectService::getObjectPrice($unitName, $planet);
                    $readiness[$uIdx] = $computeReadiness(
                        (float) $price->metal->get(),
                        (float) $price->crystal->get(),
                        (float) $price->deuterium->get()
                    );
                }
            }
        }

        // 47: save_resources
        $metalStoreId = ObjectService::getObjectByMachineName('metal_store')->id;
        $crystalStoreId = ObjectService::getObjectByMachineName('crystal_store')->id;
        $deutStoreId = ObjectService::getObjectByMachineName('deuterium_store')->id;
        $overflowWithoutQueuedStore = ($metalRatio >= 0.88 && !isset($queuedBuildingObjectIds[$metalStoreId]))
            || ($crystalRatio >= 0.88 && !isset($queuedBuildingObjectIds[$crystalStoreId]))
            || ($deutRatio >= 0.88 && !isset($queuedBuildingObjectIds[$deutStoreId]));
        if ((!$hasEnergyEmergency && !$overflowWithoutQueuedStore) || !$anyLegal) {
            $legal[47] = 1.0;
        }

        $bestSaveProg = 0.0;
        foreach (self::SAVE_TARGET_BUCKETS as $targetIdx) {
            $rk = $readiness[$targetIdx] ?? 0.0;
            if ($rk >= 0.25 && $rk < 1.0 && $rk > $bestSaveProg) {
                $bestSaveProg = $rk;
            }
        }
        $readiness[47] = $bestSaveProg;

        return [
            'legal' => $legal,
            'readiness' => $readiness,
        ];
    }

    /**
     * Run ONNX v5/v4 inference via Rust FFI and return raw macro logits + softmax probs + raid_score + batch_scale + strategy heads.
     *
     * @param array<string, mixed> $raidContext
     * @return array{
     *     macro_probs: array<int, float>,
     *     macro_logits?: array<int, float>,
     *     raid_score: float,
     *     batch_scale: float,
     *     strategy: array{expedition_appetite: float, merchant_urgency: float, colonize_priority: float, fleet_aggression: float},
     *     top_bucket_index: int,
     *     top_bucket: string,
     *     top_prob: float,
     *     latency_us: float
     * }|null
     */
    public function predict(BotContext $context, array $raidContext = [], string|null $modelPathOverride = null): array|null
    {
        if (!$this->isAvailable($modelPathOverride)) {
            return null;
        }

        $ffi = self::$sharedFfi;
        if ($ffi === null) {
            return null;
        }

        $features = $this->extractFeatures($context, $raidContext);

        try {
            $startNs = hrtime(true);

            $effectiveDim = self::$loadedInputDim === self::BASE_FEATURE_DIM
                ? self::BASE_FEATURE_DIM
                : self::FEATURE_DIM;
            $inBuf = $ffi->new('float[' . $effectiveDim . ']');
            $outMacroBuf = $ffi->new('float[' . self::MACRO_ACTION_DIM . ']');
            $outRaidBuf = $ffi->new('float[1]');
            $outBatchBuf = $ffi->new('float[1]');
            $outStratBuf = $ffi->new('float[' . self::STRATEGY_DIM . ']');

            for ($i = 0; $i < $effectiveDim; $i++) {
                $inBuf[$i] = $features[$i] ?? 0.0;
            }

            // @phpstan-ignore-next-line
            $rc = (int) $ffi->bot_ai_predict_v5(
                $inBuf,
                $effectiveDim,
                $outMacroBuf,
                self::MACRO_ACTION_DIM,
                $outRaidBuf,
                $outBatchBuf,
                $outStratBuf,
                self::STRATEGY_DIM
            );
            if ($rc !== 0) {
                return null;
            }

            $latencyUs = (hrtime(true) - $startNs) / 1000.0;
            self::$turnInferenceCount++;
            self::$turnTotalLatencyUs += $latencyUs;

            $macroLogits = [];
            $maxLogit = -INF;
            for ($i = 0; $i < self::MACRO_ACTION_DIM; $i++) {
                $logit = (float) $outMacroBuf[$i];
                if (!is_finite($logit)) {
                    $logit = 0.0;
                }
                $macroLogits[$i] = $logit;
                if ($logit > $maxLogit) {
                    $maxLogit = $logit;
                }
            }

            $macroProbs = [];
            $sumExp = 0.0;
            for ($i = 0; $i < self::MACRO_ACTION_DIM; $i++) {
                $expVal = exp($macroLogits[$i] - $maxLogit);
                $macroProbs[$i] = $expVal;
                $sumExp += $expVal;
            }

            $topIndex = 0;
            $topProb = -1.0;
            for ($i = 0; $i < self::MACRO_ACTION_DIM; $i++) {
                $p = $sumExp > 0.0 ? ($macroProbs[$i] / $sumExp) : (1.0 / self::MACRO_ACTION_DIM);
                $macroProbs[$i] = $p;
                if ($p > $topProb) {
                    $topProb = $p;
                    $topIndex = $i;
                }
            }

            $strategy = [
                'expedition_appetite' => round($this->clamp((float) $outStratBuf[0], 0.0, 1.0), 4),
                'merchant_urgency' => round($this->clamp((float) $outStratBuf[1], 0.0, 1.0), 4),
                'colonize_priority' => round($this->clamp((float) $outStratBuf[2], 0.0, 1.0), 4),
                'fleet_aggression' => round($this->clamp((float) $outStratBuf[3], 0.0, 1.0), 4),
            ];
            $batchScaleVal = round($this->clamp((float) $outBatchBuf[0], 0.0, 1.0), 4);
            self::$lastStrategy = $strategy;
            self::$lastAux = [
                'batch_scale' => $batchScaleVal,
                'strategy' => $strategy,
            ];

            return [
                'macro_probs' => $macroProbs,
                'macro_logits' => $macroLogits,
                'raid_score' => (float) $outRaidBuf[0],
                'batch_scale' => $batchScaleVal,
                'strategy' => $strategy,
                'top_bucket_index' => $topIndex,
                'top_bucket' => self::MACRO_ACTIONS[$topIndex] ?? 'unknown',
                'top_prob' => $topProb,
                'latency_us' => round($latencyUs, 2),
            ];
        } catch (Throwable $e) {
            if (!self::$unavailableLogged) {
                self::$unavailableLogged = true;
                Log::channel('bots')->warning('BOT_AI_FFI_PREDICT_ERROR: ' . $e->getMessage());
            }

            return null;
        }
    }

    public function mapActionToBucket(BotAction $action): int|null
    {
        $key = $action->type . ':' . $action->target;
        $idx = array_search($key, self::MACRO_ACTIONS, true);

        return is_int($idx) ? $idx : null;
    }

    /**
     * Compute a bounded score bonus in active mode without overriding emergency safety scores (>= 1000).
     *
     * @param array{macro_probs: array<int, float>, raid_score: float, batch_scale: float, strategy: array<string, float>, top_bucket_index: int, top_bucket: string, top_prob: float, latency_us: float} $prediction
     */
    public function scoreActionBoost(BotAction $action, array $prediction, float|null $blendWeight = null): float
    {
        if ($action->score >= 1000.0) {
            return 0.0;
        }

        $bucket = $this->mapActionToBucket($action);
        if ($bucket === null) {
            return 0.0;
        }

        $prob = $prediction['macro_probs'][$bucket] ?? 0.0;
        $weight = $blendWeight ?? (float) config('bots.ai_blend_weight', 0.65);
        $uniform = 1.0 / self::MACRO_ACTION_DIM;
        $relativeAdvantage = ($prob - $uniform) / (1.0 - $uniform);

        return round($relativeAdvantage * 220.0 * $weight, 3);
    }

    /**
     * @param array{macro_probs: array<int, float>, raid_score: float, batch_scale: float, strategy: array<string, float>, top_bucket_index: int, top_bucket: string, top_prob: float, latency_us: float} $prediction
     */
    public function logShadowDecision(BotContext $context, BotAction $phpBestAction, array $prediction, BotAction|null $finalBestAction = null): void
    {
        if (!config('bots.ai_shadow_log', true)) {
            return;
        }

        $effectiveAction = $finalBestAction ?? $phpBestAction;
        $phpBucket = $this->mapActionToBucket($phpBestAction);
        $phpActionKey = $phpBestAction->type . ':' . $phpBestAction->target;
        $finalActionKey = $effectiveAction->type . ':' . $effectiveAction->target;
        $safetyLocked = $effectiveAction->score >= 1000.0;

        $json = json_encode([
            'timestamp' => Date::now()->format('Y-m-d H:i:s'),
            'event' => 'BOT_AI_SHADOW',
            'mode' => $this->getMode(),
            'bot' => $context->botName,
            'bot_id' => $context->botId,
            'planet' => $context->planetName,
            'planet_id' => $context->planetId,
            'profile' => $context->profile,
            'sub_type' => $context->subType,
            'php_action' => $phpActionKey,
            'php_bucket' => $phpBucket !== null ? (self::MACRO_ACTIONS[$phpBucket] ?? null) : null,
            'final_action' => $finalActionKey,
            'ai_top_bucket' => $prediction['top_bucket'],
            'ai_top_prob' => round($prediction['top_prob'], 4),
            'ai_agreed' => $phpBucket === $prediction['top_bucket_index'],
            'ai_overrode' => $finalActionKey !== $phpActionKey,
            'safety_locked' => $safetyLocked,
            'latency_us' => $prediction['latency_us'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($json !== false) {
            Log::channel('bots')->info($json);
        }
    }

    /**
     * Build legal, affordable OGame actions directly from all 48 ONNX outputs + neural batch_scale.
     *
     * @param array{macro_probs: array<int, float>, macro_logits?: array<int, float>, raid_score: float, batch_scale: float, strategy: array{expedition_appetite: float, merchant_urgency: float, colonize_priority: float, fleet_aggression: float}, top_bucket_index: int, top_bucket: string, top_prob: float, latency_us: float} $prediction
     * @return BotAction[]
     */
    public function buildAutonomousActions(BotContext $context, array $prediction): array
    {
        $probs = $prediction['macro_probs'];
        $batchScale = $this->clamp((float) ($prediction['batch_scale'] ?? 0.5), 0.0, 1.0);
        $orderedBuckets = range(0, self::MACRO_ACTION_DIM - 1);
        usort($orderedBuckets, static fn (int $a, int $b): int => ($probs[$b] ?? 0.0) <=> ($probs[$a] ?? 0.0));

        $planet = $context->planetService;
        $player = $context->playerService;
        $isMoon = $planet->isMoon();
        $energy = $context->getEnergy();
        $solarLevel = $context->getBuildingLevel('solar_plant');
        $fusionLevel = $context->getBuildingLevel('fusion_plant');
        $metalLevel = $context->getBuildingLevel('metal_mine');
        $crystalLevel = $context->getBuildingLevel('crystal_mine');
        $deutLevel = $context->getBuildingLevel('deuterium_synthesizer');
        $shipyardLevel = $context->getBuildingLevel('shipyard');
        $labLevel = $context->getBuildingLevel('research_lab');
        $robotLevel = $context->getBuildingLevel('robot_factory');
        $nanoLevel = $context->getBuildingLevel('nano_factory');

        $hasEnergyEmergency = !$isMoon && ($energy < 0 || (($metalLevel + $crystalLevel + $deutLevel) >= 1 && $solarLevel === 0 && $fusionLevel === 0));
        $metalRatio = $context->getMetal() / max(10000.0, $context->getMetalStorage());
        $crystalRatio = $context->getCrystal() / max(10000.0, $context->getCrystalStorage());
        $deutRatio = $context->getDeuterium() / max(10000.0, $context->getDeuteriumStorage());
        $freeFields = $context->getMaxFields() - $context->getUsedFields();

        $buildingQueueService = resolve(BuildingQueueService::class);
        $buildQueue = $buildingQueueService->retrieveQueue($planet);
        $maxQueueFill = max(1, min(5, (int) config('bots.max_build_queue_fill', 2)));
        $queuedCount = $buildQueue->count();
        $buildingQueueFull = $buildQueue->isQueueFull() || $queuedCount >= $maxQueueFill;
        /** @var array<int, bool> $queuedBuildingObjectIds */
        $queuedBuildingObjectIds = [];
        foreach ($buildQueue->queue as $qBuildingItem) {
            $queuedBuildingObjectIds[$qBuildingItem->object->id] = true;
        }

        $unitQueueFull = false;
        /** @var array<int, int> $queuedByObjectId */
        $queuedByObjectId = [];
        if ($shipyardLevel >= 1) {
            $unitQueueService = resolve(UnitQueueService::class);
            $unitQueueItems = $unitQueueService->retrieveQueueItems($planet);
            $lastQueueTimeEnd = $unitQueueService->retrieveQueueTimeEnd($planet);
            $unitQueueFull = $unitQueueItems->count() >= 3
                || ($lastQueueTimeEnd && ($lastQueueTimeEnd - time()) > 7200);
            foreach ($unitQueueItems as $qItem) {
                $objId = (int) $qItem->object_id;
                $queuedByObjectId[$objId] = ($queuedByObjectId[$objId] ?? 0) + (int) $qItem->object_amount;
            }
        }

        $econLvl = ($metalLevel + $crystalLevel + $deutLevel) / 3.0;
        $totalCombatShips = $planet->getObjectAmount('light_fighter')
            + $planet->getObjectAmount('heavy_fighter')
            + $planet->getObjectAmount('cruiser')
            + $planet->getObjectAmount('battle_ship')
            + $planet->getObjectAmount('battlecruiser')
            + $planet->getObjectAmount('destroyer')
            + $planet->getObjectAmount('bomber')
            + $planet->getObjectAmount('reaper')
            + ($queuedByObjectId[204] ?? 0)
            + ($queuedByObjectId[205] ?? 0)
            + ($queuedByObjectId[206] ?? 0)
            + ($queuedByObjectId[207] ?? 0)
            + ($queuedByObjectId[211] ?? 0)
            + ($queuedByObjectId[213] ?? 0)
            + ($queuedByObjectId[215] ?? 0)
            + ($queuedByObjectId[218] ?? 0);

        $fleetAggression = (float) ($prediction['strategy']['fleet_aggression'] ?? 0.5);
        if ($econLvl < 8.0) {
            $combatFleetCap = ($context->profile === BotTurnService::PROFILE_RAIDER || $context->subType === BotTurnService::SUBTYPE_OFFENSIVE) ? 15 : 0;
        } else {
            $baseFleetCap = 16.0 * pow(1.22, min(28.0, $econLvl - 8.0));
            $profMult = match ($context->profile) {
                BotTurnService::PROFILE_RAIDER => 1.8,
                BotTurnService::PROFILE_MINER => 0.7,
                default => 1.0,
            };
            $subMult = match ($context->subType) {
                BotTurnService::SUBTYPE_OFFENSIVE => 1.4,
                BotTurnService::SUBTYPE_DEFENSIVE => 0.55,
                default => 1.0,
            };
            $combatFleetCap = max(15, (int) round($baseFleetCap * $profMult * $subMult * (0.7 + (0.6 * $fleetAggression))));
        }

        $profileCargoCap = match ($context->profile) {
            BotTurnService::PROFILE_MINER => 4000,
            BotTurnService::PROFILE_RAIDER => 8000,
            default => 5000,
        };
        $cargoCap = min($profileCargoCap, max(120, (int) round(30.0 * pow(1.18, min(28.0, $econLvl)))));
        $currentCargos = $planet->getObjectAmount('small_cargo')
            + $planet->getObjectAmount('large_cargo')
            + ($queuedByObjectId[202] ?? 0)
            + ($queuedByObjectId[203] ?? 0);
        $probeCap = $context->profile === BotTurnService::PROFILE_RAIDER ? 120 : 75;
        $recyclerCap = max(30, min(2500, (int) ceil($totalCombatShips * 0.25) + 40));
        $pathfinderCap = min(300, max(20, $player->getExpeditionSlotsMax() * 30));

        $defenseCaps = match ($context->subType) {
            BotTurnService::SUBTYPE_DEFENSIVE => [
                'rocket_launcher' => 15000,
                'light_laser' => 8000,
                'heavy_laser' => 2000,
                'gauss_cannon' => 600,
                'plasma_turret' => 200,
            ],
            BotTurnService::SUBTYPE_OFFENSIVE => [
                'rocket_launcher' => 2500,
                'light_laser' => 1500,
                'heavy_laser' => 300,
                'gauss_cannon' => 100,
                'plasma_turret' => 40,
            ],
            default => [
                'rocket_launcher' => 6000,
                'light_laser' => 3500,
                'heavy_laser' => 800,
                'gauss_cannon' => 250,
                'plasma_turret' => 100,
            ],
        };

        $planetCount = max(1, $player->planets->planetCount());
        $maxPlanets = $player->getMaxPlanetAmount();
        $empireUnits = $this->getEmpireUnitTotals($player);
        $empireProbes = $empireUnits['espionage_probe'] ?? 0;
        $empireProbeCap = max(180, $probeCap * min(5, max(2, $planetCount)));
        $empireCargos = ($empireUnits['small_cargo'] ?? 0) + ($empireUnits['large_cargo'] ?? 0);
        $empireCargoCap = $cargoCap * max(2, $planetCount);
        $empireRecyclers = $empireUnits['recycler'] ?? 0;
        $empireRecyclerCap = $recyclerCap * min(4, max(2, $planetCount));
        $empirePathfinders = $empireUnits['pathfinder'] ?? 0;
        $empirePathfinderCap = $pathfinderCap * min(3, max(1, $planetCount));
        $empireCombatShips = ($empireUnits['light_fighter'] ?? 0)
            + ($empireUnits['heavy_fighter'] ?? 0)
            + ($empireUnits['cruiser'] ?? 0)
            + ($empireUnits['battle_ship'] ?? 0)
            + ($empireUnits['battlecruiser'] ?? 0)
            + ($empireUnits['destroyer'] ?? 0)
            + ($empireUnits['bomber'] ?? 0)
            + ($empireUnits['reaper'] ?? 0);
        $empireCombatCap = max(30, $combatFleetCap * min(5, max(2, $planetCount)));
        $remainingFields = $planet->getPlanetFieldMax() - ($planet->getBuildingCount() + $queuedCount);
        // Naturally returns false on v9 (168D) since unaffordable logits are masked to -1000 in-graph;
        // still guards legacy 72D blind models and unit tests against cheap filler unit drain.
        $savingForTopTarget = !$hasEnergyEmergency
            && $this->shouldSaveForTopTarget(
                $orderedBuckets,
                $probs,
                $planet,
                $context,
                $buildingQueueFull,
                $remainingFields,
                $queuedCount,
                $queuedBuildingObjectIds
            );

        $actions = [];
        foreach ($orderedBuckets as $bucketIdx) {
            $prob = (float) ($probs[$bucketIdx] ?? 0.0);
            $bucketName = self::MACRO_ACTIONS[$bucketIdx] ?? 'unknown';

            if (isset(self::BUILDING_BUCKETS[$bucketIdx])) {
                if ($buildingQueueFull) {
                    continue;
                }

                $machineName = self::BUILDING_BUCKETS[$bucketIdx];
                if (!$this->isBuildingCandidateAllowed(
                    $machineName,
                    $context,
                    $planet,
                    $freeFields,
                    $remainingFields,
                    $queuedCount,
                    $queuedBuildingObjectIds,
                    $hasEnergyEmergency,
                    $econLvl
                )) {
                    continue;
                }

                $isEnergyRescue = $hasEnergyEmergency && ($machineName === 'solar_plant' || $machineName === 'fusion_plant');
                $isStorageOverflow = ($machineName === 'metal_store' && $metalRatio >= 0.92)
                    || ($machineName === 'crystal_store' && $crystalRatio >= 0.92)
                    || ($machineName === 'deuterium_store' && $deutRatio >= 0.92);
                $isEmergency = $isEnergyRescue || $isStorageOverflow;

                $price = ObjectService::getObjectPrice($machineName, $planet);
                if (!$isEmergency && !$planet->hasResources($price)) {
                    continue;
                }

                $targetLevel = $context->getBuildingLevel($machineName) + 1;
                if ($prob <= 0.0001) {
                    $score = in_array($machineName, ['metal_mine', 'crystal_mine', 'deuterium_synthesizer'], true) ? 0.0005 : 0.0003;
                } else {
                    $score = round($prob * 1000.0, 4);
                }
                $payload = [
                    'source' => self::DECISION_SOURCE,
                    'ai_prob' => round($prob, 4),
                    'ai_bucket' => $bucketName,
                ];

                if ($isEnergyRescue) {
                    $score = 2000.0 + round($prob * 500.0, 4);
                    $payload['reason'] = 'ENERGY_DEFICIT_AUTONOMOUS';
                } elseif ($isStorageOverflow) {
                    $score = 1400.0 + round($prob * 200.0, 4);
                    $payload['reason'] = 'STORAGE_OVERFLOW_AUTONOMOUS';
                }

                $actions[] = new BotAction('build_building', $machineName, $targetLevel, $score, $payload);
            } elseif (isset(self::RESEARCH_BUCKETS[$bucketIdx])) {
                $techName = self::RESEARCH_BUCKETS[$bucketIdx];
                if ($isMoon || $labLevel < 1 || $context->isResearchInProgress()) {
                    continue;
                }
                if ($techName === 'astrophysics' && $labLevel < 3) {
                    continue;
                }
                if (
                    !ObjectService::objectRequirementsMet($techName, $planet)
                    || !$planet->hasResources(ObjectService::getObjectPrice($techName, $planet))
                ) {
                    continue;
                }

                $actions[] = new BotAction(
                    'launch_research',
                    $techName,
                    $context->getResearchLevel($techName) + 1,
                    $prob <= 0.0001 ? 0.0005 : round($prob * 1000.0, 4),
                    [
                        'source' => self::DECISION_SOURCE,
                        'ai_prob' => round($prob, 4),
                        'ai_bucket' => $bucketName,
                    ]
                );
            } elseif (isset(self::UNIT_BUCKETS[$bucketIdx])) {
                if ($shipyardLevel < 1 || $unitQueueFull) {
                    continue;
                }

                $unitName = self::UNIT_BUCKETS[$bucketIdx];
                if ($isMoon && $unitName === 'solar_satellite') {
                    continue;
                }
                if ($hasEnergyEmergency && $unitName !== 'solar_satellite') {
                    continue;
                }
                // Stop cheap units from draining accumulated resources when top building/tech target is close
                if ($savingForTopTarget && $unitName !== 'solar_satellite') {
                    continue;
                }

                $unitObj = ObjectService::getUnitObjectByMachineName($unitName);
                $unitQueued = $queuedByObjectId[$unitObj->id] ?? 0;
                $unitTotal = $planet->getObjectAmount($unitName) + $unitQueued;

                if ($unitName === 'colony_ship' && ($planetCount >= $maxPlanets || $unitTotal >= 1)) {
                    continue;
                }
                if ($unitName === 'espionage_probe' && ($unitTotal >= $probeCap || $empireProbes >= $empireProbeCap)) {
                    continue;
                }
                if ($unitName === 'recycler' && ($unitTotal >= $recyclerCap || $empireRecyclers >= $empireRecyclerCap)) {
                    continue;
                }
                if ($unitName === 'pathfinder' && ($unitTotal >= $pathfinderCap || $empirePathfinders >= $empirePathfinderCap)) {
                    continue;
                }
                if ($unitName === 'small_cargo' && $econLvl >= 12.0 && $unitTotal >= min(600, (int) ceil($cargoCap / 4))) {
                    continue;
                }
                if (in_array($unitName, ['small_cargo', 'large_cargo'], true) && ($currentCargos >= $cargoCap || $empireCargos >= $empireCargoCap)) {
                    continue;
                }
                if (isset($defenseCaps[$unitName]) && $unitTotal >= $defenseCaps[$unitName]) {
                    continue;
                }
                if (
                    in_array($unitName, ['light_fighter', 'heavy_fighter', 'cruiser', 'battle_ship', 'battlecruiser', 'destroyer', 'bomber'], true)
                    && ($totalCombatShips >= $combatFleetCap || $empireCombatShips >= $empireCombatCap)
                ) {
                    continue;
                }
                if (!ObjectService::objectRequirementsMet($unitName, $planet) || !ObjectService::objectCharacterClassMet($unitName, $planet)) {
                    continue;
                }

                $maxBuild = ObjectService::getObjectMaxBuildAmount($unitName, $planet, true);
                if ($maxBuild <= 0) {
                    continue;
                }

                $score = $prob <= 0.0001 ? 0.0002 : round($prob * 1000.0, 4);
                $extraPayload = [];

                if ($unitName === 'solar_satellite') {
                    if ($hasEnergyEmergency && $planet->getPlanetTempMax() > -40) {
                        $satEnergy = max(1, (int) floor(($planet->getPlanetTempMax() + 140) / 6));
                        $neededSats = min(2500, (int) ceil((max(20.0, abs($energy)) * 1.15) / $satEnergy));
                        $unitAmount = min($neededSats, $maxBuild);
                        $score = 2000.0 + round($prob * 500.0, 4);
                        $extraPayload['reason'] = 'ENERGY_DEFICIT_SOLAR_SATELLITES';
                    } elseif ($energy >= 50) {
                        // Avoid spamming satellites when energy is already comfortably positive
                        continue;
                    } else {
                        $unitAmount = min($maxBuild, max(1, (int) round(1 + ($batchScale * 4))));
                    }
                } elseif ($unitName === 'colony_ship') {
                    $unitAmount = 1;
                } else {
                    $tierScale = $econLvl >= 20.0 ? 2.5 : ($econLvl >= 12.0 ? 1.5 : 1.0);
                    $scaleCap = match ($unitName) {
                        'plasma_turret', 'gauss_cannon', 'battlecruiser', 'battle_ship', 'destroyer', 'bomber' => (int) round(8 * $tierScale),
                        'cruiser', 'heavy_laser', 'recycler', 'large_cargo', 'small_cargo', 'pathfinder' => (int) round(20 * $tierScale),
                        'espionage_probe' => 15,
                        default => (int) round(40 * $tierScale),
                    };
                    $unitAmount = max(1, min($maxBuild, (int) round(1.0 + ($batchScale * ($scaleCap - 1)))));
                    if ($unitName === 'espionage_probe') {
                        $unitAmount = min($unitAmount, max(1, $probeCap - $unitTotal));
                    } elseif ($unitName === 'recycler') {
                        $unitAmount = min($unitAmount, max(1, $recyclerCap - $unitTotal));
                    } elseif ($unitName === 'pathfinder') {
                        $unitAmount = min($unitAmount, max(1, $pathfinderCap - $unitTotal));
                    } elseif (isset($defenseCaps[$unitName])) {
                        $unitAmount = min($unitAmount, max(1, $defenseCaps[$unitName] - $unitTotal));
                    }
                }

                $actions[] = new BotAction(
                    'build_unit',
                    $unitName,
                    $unitAmount,
                    $score,
                    array_merge([
                        'source' => self::DECISION_SOURCE,
                        'ai_prob' => round($prob, 4),
                        'ai_bucket' => $bucketName,
                        'batch_scale' => $prediction['batch_scale'],
                    ], $extraPayload)
                );
            } elseif ($bucketIdx === 47) {
                $metalStoreId = ObjectService::getObjectByMachineName('metal_store')->id;
                $crystalStoreId = ObjectService::getObjectByMachineName('crystal_store')->id;
                $deutStoreId = ObjectService::getObjectByMachineName('deuterium_store')->id;
                $overflowWithoutQueuedStore = ($metalRatio >= 0.88 && !isset($queuedBuildingObjectIds[$metalStoreId]))
                    || ($crystalRatio >= 0.88 && !isset($queuedBuildingObjectIds[$crystalStoreId]))
                    || ($deutRatio >= 0.88 && !isset($queuedBuildingObjectIds[$deutStoreId]));
                if ($hasEnergyEmergency || ($overflowWithoutQueuedStore && !$savingForTopTarget)) {
                    continue;
                }

                $saveScore = $prob <= 0.0001 ? 0.0001 : round($prob * 1000.0, 4);
                $actions[] = new BotAction(
                    'strategic',
                    'save_resources',
                    0,
                    $savingForTopTarget ? max(1600.0, $saveScore) : $saveScore,
                    [
                        'source' => self::DECISION_SOURCE,
                        'ai_prob' => round($prob, 4),
                        'ai_bucket' => $bucketName,
                        'saving_for_top_target' => $savingForTopTarget,
                    ]
                );
            }
        }

        if ($actions !== []) {
            $logits = $prediction['macro_logits'] ?? null;
            if (is_array($logits) && count($logits) === self::MACRO_ACTION_DIM) {
                $legalLogits = [];
                $maxLegalLogit = -INF;
                foreach ($actions as $idx => $act) {
                    $bIdx = $this->mapActionToBucket($act);
                    $val = $bIdx !== null ? (float) ($logits[$bIdx] ?? -50.0) : -50.0;
                    $legalLogits[$idx] = $val;
                    if ($val > $maxLegalLogit) {
                        $maxLegalLogit = $val;
                    }
                }
                $sumLegalExp = 0.0;
                $expByIdx = [];
                foreach ($legalLogits as $idx => $val) {
                    $ev = exp($val - $maxLegalLogit);
                    $expByIdx[$idx] = $ev;
                    $sumLegalExp += $ev;
                }
                foreach ($actions as $idx => $act) {
                    $legalProb = $sumLegalExp > 0.0 ? ($expByIdx[$idx] / $sumLegalExp) : (1.0 / count($actions));
                    $act->payload['ai_prob'] = round($legalProb, 4);
                    if ($act->score >= 2000.0) {
                        $act->score = 2000.0 + round($legalProb * 500.0, 4);
                    } elseif ($savingForTopTarget && $act->type === 'strategic' && $act->target === 'save_resources') {
                        // Beat low-confidence filler actions without overriding high-prob legal buildings/research
                        $act->score = max(250.0, round($legalProb * 1000.0, 4));
                    } elseif ($act->score >= 1400.0) {
                        $act->score = 1400.0 + round($legalProb * 200.0, 4);
                    } elseif ($legalProb <= 0.0001) {
                        if ($act->type === 'launch_research' || in_array($act->target, ['metal_mine', 'crystal_mine', 'deuterium_synthesizer'], true)) {
                            $act->score = 0.0005;
                        } elseif ($act->type === 'build_building') {
                            $act->score = 0.0003;
                        } elseif ($act->type === 'build_unit') {
                            $act->score = 0.0002;
                        } else {
                            $act->score = 0.0001;
                        }
                    } else {
                        $act->score = round($legalProb * 1000.0, 4);
                    }
                }
            }
        }

        usort($actions, static fn (BotAction $a, BotAction $b): int => $b->score <=> $a->score);

        return $actions;
    }

    /**
     * @param array{macro_probs: array<int, float>, macro_logits?: array<int, float>, raid_score: float, batch_scale: float, strategy: array{expedition_appetite: float, merchant_urgency: float, colonize_priority: float, fleet_aggression: float}, top_bucket_index: int, top_bucket: string, top_prob: float, latency_us: float} $prediction
     */
    public function logAutonomousDecision(BotContext $context, BotAction $chosenAction, array $prediction, int $legalCandidates): void
    {
        if (!config('bots.ai_shadow_log', true)) {
            return;
        }

        $json = json_encode([
            'timestamp' => Date::now()->format('Y-m-d H:i:s'),
            'event' => 'BOT_AI_DECISION',
            'ai_version' => self::getModelBuildVersion(),
            'mode' => self::AUTONOMOUS_MODE_TAG,
            'bot' => $context->botName,
            'bot_id' => $context->botId,
            'planet' => $context->planetName,
            'planet_id' => $context->planetId,
            'profile' => $context->profile,
            'sub_type' => $context->subType,
            'action' => $chosenAction->type . ':' . $chosenAction->target,
            'target_level' => $chosenAction->targetLevel,
            'ai_prob' => (float) ($chosenAction->payload['ai_prob'] ?? round($prediction['top_prob'], 4)),
            'batch_scale' => $prediction['batch_scale'],
            'strategy' => $prediction['strategy'],
            'ai_top_bucket' => $prediction['top_bucket'],
            'ai_top_prob' => round($prediction['top_prob'], 4),
            'legal_candidates' => $legalCandidates,
            'latency_us' => $prediction['latency_us'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($json !== false) {
            Log::channel('bots')->info($json);
        }
    }

    /**
     * @return array{count: int, total_latency_us: float}
     */
    public function getTurnStats(): array
    {
        return [
            'count' => self::$turnInferenceCount,
            'total_latency_us' => round(self::$turnTotalLatencyUs, 2),
        ];
    }

    private function ensureInitialized(string $libPath, string $modelPath): bool
    {
        try {
            if (self::$sharedFfi === null) {
                self::$sharedFfi = FFI::cdef(
                    'uint32_t bot_ai_abi_version(void);
                    int32_t bot_ai_is_loaded(void);
                    size_t bot_ai_input_dim(void);
                    int32_t bot_ai_init(const char* model_path);
                    int32_t bot_ai_predict(const float* features, size_t features_len, float* out_macro, size_t macro_len, float* out_raid_score);
                    int32_t bot_ai_predict_v4(const float* features, size_t features_len, float* out_macro, size_t macro_len, float* out_raid_score, float* out_batch_scale, float* out_strategy, size_t strategy_len);
                    int32_t bot_ai_predict_v5(const float* features, size_t features_len, float* out_macro_logits, size_t macro_len, float* out_raid_score, float* out_batch_scale, float* out_strategy, size_t strategy_len);',
                    $libPath
                );
            }

            if (self::$initializedModelPath !== $modelPath) {
                // @phpstan-ignore-next-line
                $rc = (int) self::$sharedFfi->bot_ai_init($modelPath);
                if ($rc !== 0) {
                    return false;
                }
                self::$initializedModelPath = $modelPath;
                // @phpstan-ignore-next-line
                $detectedDim = (int) self::$sharedFfi->bot_ai_input_dim();
                self::$loadedInputDim = in_array($detectedDim, [self::BASE_FEATURE_DIM, self::FEATURE_DIM], true)
                    ? $detectedDim
                    : self::FEATURE_DIM;
            }

            return true;
        } catch (Throwable $e) {
            if (!self::$unavailableLogged) {
                self::$unavailableLogged = true;
                Log::channel('bots')->warning('BOT_AI_FFI_INIT_ERROR: ' . $e->getMessage());
            }

            return false;
        }
    }

    /**
     * Detect when a top-ranked legal building or research is close enough to save resources for,
     * so cheap shipyard/defense filler actions do not keep draining the stockpiles.
     *
     * @param int[] $orderedBuckets
     * @param array<int, float> $probs
     * @param array<int, bool> $queuedBuildingObjectIds
     */
    private function shouldSaveForTopTarget(
        array $orderedBuckets,
        array $probs,
        PlanetService $planet,
        BotContext $context,
        bool $buildingQueueFull,
        int $remainingFields,
        int $queuedCount,
        array $queuedBuildingObjectIds,
    ): bool {
        $isMoon = $planet->isMoon();
        $freeFields = $context->getMaxFields() - $context->getUsedFields();
        $labLevel = $context->getBuildingLevel('research_lab');
        $econLvl = (
            $context->getBuildingLevel('metal_mine')
            + $context->getBuildingLevel('crystal_mine')
            + $context->getBuildingLevel('deuterium_synthesizer')
        ) / 3.0;

        foreach (array_slice($orderedBuckets, 0, 2) as $rank => $bucketIdx) {
            $prob = (float) ($probs[$bucketIdx] ?? 0.0);
            if ($prob < 0.12) {
                break;
            }

            if (isset(self::UNIT_BUCKETS[$bucketIdx])) {
                // Respect deliberate high-confidence top-1 unit predictions (e.g. fleet/defense rebuild).
                if ($rank === 0 && $prob >= 0.25) {
                    return false;
                }
                continue;
            }

            $price = null;
            if (isset(self::BUILDING_BUCKETS[$bucketIdx])) {
                if ($buildingQueueFull || $freeFields <= 0) {
                    continue;
                }
                $machineName = self::BUILDING_BUCKETS[$bucketIdx];
                if (!$this->isBuildingCandidateAllowed(
                    $machineName,
                    $context,
                    $planet,
                    $freeFields,
                    $remainingFields,
                    $queuedCount,
                    $queuedBuildingObjectIds,
                    false,
                    $econLvl
                )) {
                    continue;
                }
                $price = ObjectService::getObjectPrice($machineName, $planet);
            } elseif (isset(self::RESEARCH_BUCKETS[$bucketIdx])) {
                if ($isMoon || $labLevel < 1 || $context->isResearchInProgress()) {
                    continue;
                }
                $techName = self::RESEARCH_BUCKETS[$bucketIdx];
                if (($techName === 'astrophysics' && $labLevel < 3) || !ObjectService::objectRequirementsMet($techName, $planet)) {
                    continue;
                }
                $price = ObjectService::getObjectPrice($techName, $planet);
            }

            if ($price === null) {
                continue;
            }
            if ($planet->hasResources($price)) {
                return false;
            }

            $priceMetal = (float) $price->metal->get();
            $priceCrystal = (float) $price->crystal->get();
            $priceDeut = (float) $price->deuterium->get();
            $fitsStorage = $priceMetal <= $context->getMetalStorage()
                && $priceCrystal <= $context->getCrystalStorage()
                && $priceDeut <= $context->getDeuteriumStorage();
            $hasProgress = ($priceMetal <= 0 || $context->getMetal() >= $priceMetal * 0.25)
                && ($priceCrystal <= 0 || $context->getCrystal() >= $priceCrystal * 0.25)
                && ($priceDeut <= 0 || $context->getDeuterium() >= $priceDeut * 0.25);

            if ($fitsStorage && $hasProgress) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validate structural, field, energy, and storage ceilings for an autonomous building candidate.
     *
     * @param array<int, bool> $queuedBuildingObjectIds
     */
    private function isBuildingCandidateAllowed(
        string $machineName,
        BotContext $context,
        PlanetService $planet,
        int $freeFields,
        int $remainingFields,
        int $queuedCount,
        array $queuedBuildingObjectIds,
        bool $hasEnergyEmergency,
        float $econLvl,
    ): bool {
        $isMoon = $planet->isMoon();
        if ($isMoon && !in_array($machineName, ['robot_factory', 'shipyard'], true)) {
            return false;
        }

        $object = ObjectService::getObjectByMachineName($machineName);
        // Always keep at least 1 field free on non-moons so terraformer stays queueable.
        $reserveOneForTerraformer = !$isMoon && $machineName !== 'terraformer' && $remainingFields <= 1;
        $hasFreeField = !$object->consumesPlanetField || (!$reserveOneForTerraformer && $remainingFields > 0);
        if ($freeFields <= 0 || !$hasFreeField) {
            return false;
        }

        $energy = $context->getEnergy();
        $deutLevel = $context->getBuildingLevel('deuterium_synthesizer');
        $robotLevel = $context->getBuildingLevel('robot_factory');
        $nanoLevel = $context->getBuildingLevel('nano_factory');
        $fusionLevel = $context->getBuildingLevel('fusion_plant');

        if (in_array($machineName, ['metal_mine', 'crystal_mine', 'deuterium_synthesizer'], true)) {
            if ($hasEnergyEmergency) {
                return false;
            }
            if ($queuedCount > 0 && $energy < 50) {
                return false;
            }
            $curLvl = $context->getBuildingLevel($machineName);
            $nextLvl = $curLvl + 1;
            $factor = $machineName === 'deuterium_synthesizer' ? 20.0 : 10.0;
            $deltaEnergy = (int) ceil($factor * $nextLvl * pow(1.1, $nextLvl))
                - ($curLvl > 0 ? (int) ceil($factor * $curLvl * pow(1.1, $curLvl)) : 0);
            if ($energy < max(1, $deltaEnergy)) {
                return false;
            }
        } elseif ($machineName === 'solar_plant') {
            if (!$hasEnergyEmergency && $fusionLevel >= 8 && ($energy >= 100 || $remainingFields <= 5)) {
                return false;
            }
        } elseif ($machineName === 'fusion_plant') {
            if ($deutLevel < 5 || $context->getResearchLevel('energy_technology') < 3) {
                return false;
            }
        } elseif (in_array($machineName, ['metal_store', 'crystal_store', 'deuterium_store'], true)) {
            if (isset($queuedBuildingObjectIds[$object->id])) {
                return false;
            }
            $curLvl = $context->getBuildingLevel($machineName);
            $ratio = match ($machineName) {
                'metal_store' => $context->getMetal() / max(10000.0, $context->getMetalStorage()),
                'crystal_store' => $context->getCrystal() / max(10000.0, $context->getCrystalStorage()),
                default => $context->getDeuterium() / max(10000.0, $context->getDeuteriumStorage()),
            };
            $storageCap = $econLvl >= 26.0 ? 15 : ($econLvl >= 18.0 ? 13 : 11);
            if ($curLvl >= $storageCap) {
                return false;
            }
            if ($curLvl >= 1 && $ratio < 0.72) {
                return false;
            }
            if (!$isMoon && $remainingFields <= 3 && $curLvl >= 10 && $ratio < 0.92) {
                return false;
            }
        } elseif ($machineName === 'nano_factory') {
            if ($robotLevel < 10 || $context->getResearchLevel('computer_technology') < 10) {
                return false;
            }
        } elseif ($machineName === 'terraformer') {
            if ($freeFields > 10 || $nanoLevel < 1 || $context->getResearchLevel('energy_technology') < 12) {
                return false;
            }
        }

        return ObjectService::objectRequirementsMet($machineName, $planet);
    }

    private function clamp(float $value, float $min, float $max): float
    {
        return max($min, min($max, $value));
    }
}

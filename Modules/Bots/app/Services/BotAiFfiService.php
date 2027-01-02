<?php

namespace Modules\Bots\Services;

use FFI;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\GalacticEvents\Services\GalacticEventService;
use Modules\ShipArchitect\Models\CustomShipBlueprint;
use OGame\Enums\AllianceClass;
use OGame\Enums\CharacterClass;
use OGame\GameConstants\UniverseConstants;
use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\Models\Alliance;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Services\BuildingQueueService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\ResearchQueueService;
use OGame\Services\UnitQueueService;
use Throwable;

/**
 * Pure-Rust tract-onnx FFI inference service for Bot AI v11/v12 (194D->55 / 204D->57 action-aware features + multi-head strategy).
 *
 * Uses process-wide OnceLock model caching inside libbot_ai_ffi.so and
 * gracefully degrades to deterministic PHP heuristics when the shared library
 * or ONNX model file is unavailable.
 */
class BotAiFfiService
{
    public const string MODEL_VERSION = 'v11';

    public const string DECISION_SOURCE_PREFIX = 'onnx_autonomous_';

    public const string DECISION_SOURCE = self::DECISION_SOURCE_PREFIX . self::MODEL_VERSION;

    public const string AUTONOMOUS_MODE_TAG = 'autonomous_' . self::MODEL_VERSION;

    /** @var array<string, string> */
    private static array $modelBuildVersionCache = [];

    public static function getModelBuildVersion(): string
    {
        $modelPath = (string) config('bots.ai_model_path', __DIR__ . '/../../resources/models/bot_brain.onnx');
        $mtime = is_file($modelPath) ? (int) @filemtime($modelPath) : 0;
        $verPrefix = self::$loadedActionDim >= self::MACRO_ACTION_DIM
            ? 'v14'
            : (self::$loadedActionDim >= self::V12_MACRO_ACTION_DIM ? 'v12' : self::MODEL_VERSION);
        $cacheKey = $verPrefix . '|' . $mtime . '|' . $modelPath;
        if (isset(self::$modelBuildVersionCache[$cacheKey])) {
            return self::$modelBuildVersionCache[$cacheKey];
        }

        if ($mtime > 0 && is_file($modelPath)) {
            $hash = @hash_file('sha256', $modelPath);
            if (is_string($hash) && strlen($hash) >= 8) {
                return self::$modelBuildVersionCache[$cacheKey] = $verPrefix . '+' . substr($hash, 0, 8);
            }
        }

        return self::$modelBuildVersionCache[$cacheKey] = $verPrefix;
    }

    public const int SCHEMA_VERSION = 14;

    public const int MIN_ABI_VERSION = 2;

    public const int BASE_FEATURE_DIM = 104;

    public const int FEATURE_DIM = 224;

    public const int MACRO_ACTION_DIM = 60;

    public const int V12_BASE_FEATURE_DIM = 90;

    public const int V12_FEATURE_DIM = 204;

    public const int V12_MACRO_ACTION_DIM = 57;

    public const int V11_BASE_FEATURE_DIM = 84;

    public const int V11_FEATURE_DIM = 194;

    public const int V11_MACRO_ACTION_DIM = 55;

    public const int LEGACY_BASE_FEATURE_DIM = 72;

    public const int LEGACY_FEATURE_DIM = 168;

    public const int LEGACY_MACRO_ACTION_DIM = 48;

    public const int V10_BASE_FEATURE_DIM = 80;

    public const int V10_FEATURE_DIM = 184;

    public const int V10_MACRO_ACTION_DIM = 52;

    public const int LEGACY_STRATEGY_DIM = 4;

    public const int STRATEGY_DIM = 6;

    /**
     * Single source of truth for per-planet defense caps shared by BotAiFfiService & BotTurnService.
     *
     * @return array<string, int>
     */
    public static function getDefenseCapsForSubType(string $subType): array
    {
        return match ($subType) {
            BotTurnService::SUBTYPE_DEFENSIVE => [
                'rocket_launcher' => 15000,
                'light_laser' => 8000,
                'heavy_laser' => 2000,
                'gauss_cannon' => 600,
                'ion_cannon' => 400,
                'plasma_turret' => 200,
                'small_shield_dome' => 1,
                'large_shield_dome' => 1,
            ],
            BotTurnService::SUBTYPE_OFFENSIVE => [
                'rocket_launcher' => 2500,
                'light_laser' => 1500,
                'heavy_laser' => 300,
                'gauss_cannon' => 100,
                'ion_cannon' => 100,
                'plasma_turret' => 40,
                'small_shield_dome' => 1,
                'large_shield_dome' => 1,
            ],
            default => [
                'rocket_launcher' => 6000,
                'light_laser' => 3500,
                'heavy_laser' => 800,
                'gauss_cannon' => 250,
                'ion_cannon' => 200,
                'plasma_turret' => 100,
                'small_shield_dome' => 1,
                'large_shield_dome' => 1,
            ],
        };
    }

    /** @var array<int, int> */
    private const array SAVE_TARGET_BUCKETS = [0, 1, 2, 4, 11, 13, 14, 15, 52];

    /**
     * Canonical 55 action buckets matching BotBrainNetV5 ONNX macro_logits output head.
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
        // 48..51: Lifeforms macro actions (v10/v11)
        48 => 'lifeform:unlock_pop',
        49 => 'lifeform:econ_building',
        50 => 'lifeform:tech_econ',
        51 => 'lifeform:tech_fleet',
        // 52..54: Moon facilities (v10/v11)
        52 => 'build_building:lunar_base',
        53 => 'build_building:sensor_phalanx',
        54 => 'build_building:jump_gate',
        // 55..56: Project Orion macro actions (v12)
        55 => 'orion:upgrade_ias',
        56 => 'orion:upgrade_control_center',
        // 57..59: War/ACS & ShipArchitect macro actions (v14)
        57 => 'acs:launch_or_join_attack',
        58 => 'acs:defend_ally',
        59 => 'ship_architect:build_custom_ship',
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
        52 => 'lunar_base',
        53 => 'sensor_phalanx',
        54 => 'jump_gate',
    ];

    /**
     * @var array<int, string>
     */
    private const array LIFEFORM_BUCKETS = [
        48 => 'unlock_pop',
        49 => 'econ_building',
        50 => 'tech_econ',
        51 => 'tech_fleet',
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

    private static int $initializedModelMtime = 0;

    private static int $initializedModelSize = 0;

    private static int $loadedInputDim = 0;

    private static int $loadedActionDim = self::V11_MACRO_ACTION_DIM;

    private static int $loadedStrategyDim = self::LEGACY_STRATEGY_DIM;

    private static int $loadedAbiVersion = 0;

    private static bool $hasActionDimSymbol = false;

    private static bool $hasStrategyDimSymbol = false;

    private static bool $unavailableLogged = false;

    private static int $turnInferenceCount = 0;

    private static float $turnTotalLatencyUs = 0.0;

    /**
     * @var array{expedition_appetite: float, merchant_urgency: float, colonize_priority: float, fleet_aggression: float, acs_appetite: float, war_posture: float}
     */
    private static array $lastStrategy = [
        'expedition_appetite' => 0.5,
        'merchant_urgency' => 0.5,
        'colonize_priority' => 0.5,
        'fleet_aggression' => 0.5,
        'acs_appetite' => 0.5,
        'war_posture' => 0.5,
    ];

    /**
     * @var array{batch_scale: float, strategy: array{expedition_appetite: float, merchant_urgency: float, colonize_priority: float, fleet_aggression: float, acs_appetite: float, war_posture: float}}
     */
    private static array $lastAux = [
        'batch_scale' => 0.5,
        'strategy' => [
            'expedition_appetite' => 0.5,
            'merchant_urgency' => 0.5,
            'colonize_priority' => 0.5,
            'fleet_aggression' => 0.5,
            'acs_appetite' => 0.5,
            'war_posture' => 0.5,
        ],
    ];

    /**
     * @var array<int, array<string, int>>
     */
    private static array $inFlightUnitsCache = [];

    /**
     * @var array<int, array<string, int>>
     */
    private static array $empireUnitTotalsCache = [];

    /**
     * @var array<int, array<int, array<string, int>>>
     */
    private static array $empireUnitByBodyCache = [];

    /**
     * @var array<int, float>
     */
    private static array $empireAvgEconCache = [];

    /**
     * @var array<int, array{fleet_used: int, fleet_max: int, exp_used: int, exp_max: int}>
     */
    private static array $playerSlotsCache = [];

    /**
     * @var array<int, string>|null
     */
    private static array|null $trackedUnitObjectIds = null;

    /**
     * @var array{metal: int, crystal: int, deut: int}|null
     */
    private static array|null $storeObjectIds = null;

    /**
     * @var array<string, int>|null
     */
    private static array|null $unitObjectIdByName = null;

    /**
     * Immutable compiled metadata for all 47 action objects (built once per process).
     *
     * @var array<string, array{
     *     id: int,
     *     consumesPlanetField: bool,
     *     isLevelScaled: bool,
     *     baseMetal: float,
     *     baseCrystal: float,
     *     baseDeut: float,
     *     baseEnergy: float,
     *     metalFactor: float,
     *     crystalFactor: float,
     *     deutFactor: float,
     *     energyFactor: float,
     *     linearEnergy: bool,
     *     roundNearest100: bool,
     *     requirements: array<int, array{name: string, isResearch: bool, level: int}>,
     *     hasDynamicReq: bool,
     * }>|null
     */
    private static array|null $actionMetaCache = null;

    /**
     * Immutable list of building/station machine names that consume planet fields.
     *
     * @var array<int, string>|null
     */
    private static array|null $fieldBuildingNames = null;

    /**
     * Single-pass per-planet action snapshot shared between extractFeatures() and buildAutonomousActions().
     *
     * @var array<string, mixed>|null
     */
    /**
     * Zero-SQL per-bot memoized Orion, alliance war/ACS, sector threat, and custom-module telemetry preloaded before inference loops.
     *
     * @var array<int, array{
     *     lithium: float,
     *     cc_avg_lvl: float,
     *     cc_busy: bool,
     *     anomalies_ready: int,
     *     in_active_war: bool,
     *     alliance_class: int,
     *     war_enemy_in_range: float,
     *     war_enemy_fleet_ratio: float,
     *     ally_under_attack: bool,
     *     open_acs_union_available: bool,
     *     war_damage_balance: float,
     *     sector_threat_density: float,
     *     event_research_speed: float,
     *     event_combat_debris_moon: float,
     *     event_expedition: float,
     *     pvp_orion_active: bool,
     *     custom_blueprint: array{id: int, metal: float, crystal: float, deut: float}|null,
     * }>
     */
    private static array $orionWarTelemetryCache = [];

    private static array|null $lastPlanetSnapshot = null;

    private static string|null $lastPlanetSnapshotKey = null;

    /** @var array<int, float>|null */
    private static array|null $lastFeatures = null;

    private static string|null $lastFeaturesKey = null;

    /** @var array<int, true> */
    private static array $botHasRealStrategy = [];

    public static function preloadOrionAndAllianceForPlayer(PlayerService $player): void
    {
        $userId = $player->getId();
        if ($userId <= 0 || isset(self::$orionWarTelemetryCache[$userId])) {
            return;
        }

        $lithium = 0.0;
        $ccAvgLvl = 0.0;
        $ccBusy = false;
        $anomaliesReady = 0;
        $pvpOrionActive = false;

        try {
            if (Schema::hasTable('orion_profiles')) {
                $lithium = (float) (DB::table('orion_profiles')->where('user_id', $userId)->value('lithium') ?? 0.0);
            }
            if (Schema::hasTable('orion_control_buildings')) {
                $ccRows = DB::table('orion_control_buildings')
                    ->where('user_id', $userId)
                    ->get(['level', 'upgrade_ends_at']);
                if ($ccRows->isNotEmpty()) {
                    $ccAvgLvl = (float) $ccRows->avg('level');
                    $nowTs = (int) Date::now()->timestamp;
                    $ccBusy = $ccRows->contains(static fn (object $r): bool => $r->upgrade_ends_at !== null && (int) $r->upgrade_ends_at > $nowTs);
                }
            }
            if (Schema::hasTable('orion_anomalies')) {
                $anomaliesReady = DB::table('orion_anomalies')
                    ->where('user_id', $userId)
                    ->whereIn('status', ['discovered', 'completed'])
                    ->count();
                $pvpOrionActive = DB::table('orion_anomalies')
                    ->where('type', 'pvp')
                    ->whereIn('status', ['discovered', 'in_progress'])
                    ->exists();
            }
        } catch (Throwable) {
            // Keep safe defaults when Orion tables are absent
        }

        $allianceId = $player->getUser()->alliance_id;
        $inActiveWar = false;
        $allianceClassVal = 0;
        $warEnemyInRange = 0.0;
        $warEnemyFleetRatio = 0.0;
        $allyUnderAttack = false;
        $openAcsUnionAvailable = false;
        $warDamageBalance = 0.0;
        $sectorThreatDensity = 0.0;
        $nowTs = (int) Date::now()->timestamp;

        if ($allianceId !== null) {
            $aid = (int) $allianceId;
            $enemyIds = resolve(BotCombatService::class)->getEnemyAllianceIds($aid);
            $inActiveWar = $enemyIds !== [];
            $rawCls = Alliance::where('id', $aid)->value('alliance_class');
            $allianceClassVal = $rawCls instanceof AllianceClass
                ? $rawCls->value
                : (is_numeric($rawCls) ? (int) $rawCls : 0);

            try {
                $allyUserIds = DB::table('users')
                    ->where('alliance_id', $aid)
                    ->where('id', '!=', $userId)
                    ->pluck('id')
                    ->all();

                if ($allyUserIds !== []) {
                    $allyPlanetIds = DB::table('planets')->whereIn('user_id', $allyUserIds)->pluck('id')->all();
                    if ($allyPlanetIds !== []) {
                        $allyUnderAttack = DB::table('fleet_missions')
                            ->whereIn('mission_type', [1, 2])
                            ->whereIn('planet_id_to', $allyPlanetIds)
                            ->where('processed', 0)
                            ->where('canceled', 0)
                            ->where('time_arrival', '>', $nowTs)
                            ->exists();
                    }
                    if (Schema::hasTable('fleet_unions')) {
                        $openAcsUnionAvailable = DB::table('fleet_unions')
                            ->whereIn('user_id', $allyUserIds)
                            ->where('time_arrival', '>', $nowTs + 30)
                            ->exists();
                    }
                }

                if ($inActiveWar && Schema::hasTable('alliance_wars')) {
                    $activeWar = DB::table('alliance_wars')
                        ->where('status', 'active')
                        ->where(static function ($q) use ($aid): void {
                            $q->where('attacker_alliance_id', $aid)->orWhere('defender_alliance_id', $aid);
                        })
                        ->orderByDesc('id')
                        ->first(['attacker_alliance_id', 'attacker_damage_points', 'defender_damage_points']);
                    if ($activeWar !== null) {
                        $isAtk = (int) $activeWar->attacker_alliance_id === $aid;
                        $ownDmg = (float) ($isAtk ? $activeWar->attacker_damage_points : $activeWar->defender_damage_points);
                        $eneDmg = (float) ($isAtk ? $activeWar->defender_damage_points : $activeWar->attacker_damage_points);
                        $denom = max(1.0, $ownDmg + $eneDmg);
                        $warDamageBalance = max(-1.0, min(1.0, ($ownDmg - $eneDmg) / $denom));
                    }

                    $botGalaxies = [];
                    foreach ($player->planets->all() as $bPlanet) {
                        $botGalaxies[$bPlanet->getPlanetCoordinates()->galaxy] = true;
                    }
                    $enemyUserIds = DB::table('users')->whereIn('alliance_id', $enemyIds)->pluck('id')->all();
                    if ($enemyUserIds !== [] && $botGalaxies !== []) {
                        $inRangeCount = DB::table('planets')
                            ->whereIn('user_id', $enemyUserIds)
                            ->whereIn('galaxy', array_keys($botGalaxies))
                            ->count();
                        $warEnemyInRange = $inRangeCount > 0 ? min(1.0, $inRangeCount / 6.0) : 0.0;

                        $ownMil = max(1.0, (float) (DB::table('highscores')->where('player_id', $userId)->value('military') ?? 1.0));
                        $enemyMilAvg = (float) (DB::table('highscores')->whereIn('player_id', $enemyUserIds)->avg('military') ?? 0.0);
                        if ($enemyMilAvg > 0.0) {
                            $warEnemyFleetRatio = max(0.0, min(1.5, log1p($enemyMilAvg / $ownMil) / 2.5));
                        }
                    }
                }
            } catch (Throwable) {
                // Keep safe defaults on missing tables or test fixtures
            }
        }

        try {
            $ownPlanetIds = [];
            foreach ($player->planets->all() as $ownBody) {
                $ownPlanetIds[] = $ownBody->getPlanetId();
            }
            if ($ownPlanetIds !== []) {
                $recentHostiles = DB::table('fleet_missions')
                    ->whereIn('mission_type', [1, 2, 6])
                    ->whereIn('planet_id_to', $ownPlanetIds)
                    ->where('user_id', '!=', $userId)
                    ->where('time_departure', '>=', $nowTs - 86400)
                    ->count();
                $sectorThreatDensity = min(1.0, $recentHostiles / 6.0);
            }
        } catch (Throwable) {
            // Keep 0.0
        }

        $eventResearchSpeed = 0.0;
        $eventCombatDebrisMoon = 0.0;
        $eventExpedition = 0.0;
        try {
            if (class_exists(GalacticEventService::class)) {
                $evSvc = resolve(GalacticEventService::class);
                $resMult = $evSvc->getResearchSpeedMultiplier();
                $eventResearchSpeed = max(0.0, min(1.5, max(0.0, $resMult - 1.0)));
                $moonBonus = $evSvc->getMoonChanceBonus();
                $debrisPct = $evSvc->getDebrisFieldPercentage();
                $eventCombatDebrisMoon = max(0.0, min(1.5, ($moonBonus > 0 ? 0.6 : 0.0) + ($debrisPct >= 50 ? 0.6 : 0.0)));
                $expMult = $evSvc->getExpeditionDarkMatterMultiplier();
                $eventExpedition = max(0.0, min(1.5, max(0.0, ($expMult - 1) * 0.25)));
            }
        } catch (Throwable) {
            // Keep 0.0 when GalacticEvents module is unbound
        }

        $customBlueprint = null;
        try {
            if (class_exists(CustomShipBlueprint::class) && Schema::hasTable('custom_ship_blueprints')) {
                $bp = DB::table('custom_ship_blueprints')
                    ->where('user_id', $userId)
                    ->orderByDesc('id')
                    ->first(['id', 'cost_metal', 'cost_crystal', 'cost_deuterium']);
                if ($bp !== null) {
                    $customBlueprint = [
                        'id' => (int) $bp->id,
                        'metal' => max(0.0, (float) ($bp->cost_metal ?? 0.0)),
                        'crystal' => max(0.0, (float) ($bp->cost_crystal ?? 0.0)),
                        'deut' => max(0.0, (float) ($bp->cost_deuterium ?? 0.0)),
                    ];
                }
            }
        } catch (Throwable) {
            // Keep null when ShipArchitect is absent
        }

        self::$orionWarTelemetryCache[$userId] = [
            'lithium' => max(0.0, $lithium),
            'cc_avg_lvl' => max(0.0, $ccAvgLvl),
            'cc_busy' => $ccBusy,
            'anomalies_ready' => max(0, $anomaliesReady),
            'in_active_war' => $inActiveWar,
            'alliance_class' => max(0, min(3, $allianceClassVal)),
            'war_enemy_in_range' => $warEnemyInRange,
            'war_enemy_fleet_ratio' => $warEnemyFleetRatio,
            'ally_under_attack' => $allyUnderAttack,
            'open_acs_union_available' => $openAcsUnionAvailable,
            'war_damage_balance' => $warDamageBalance,
            'sector_threat_density' => $sectorThreatDensity,
            'event_research_speed' => $eventResearchSpeed,
            'event_combat_debris_moon' => $eventCombatDebrisMoon,
            'event_expedition' => $eventExpedition,
            'pvp_orion_active' => $pvpOrionActive,
            'custom_blueprint' => $customBlueprint,
        ];
    }

    public static function clearCache(): void
    {
        self::$turnInferenceCount = 0;
        self::$turnTotalLatencyUs = 0.0;
        self::$inFlightUnitsCache = [];
        self::$empireUnitTotalsCache = [];
        self::$empireUnitByBodyCache = [];
        self::$empireAvgEconCache = [];
        self::$playerSlotsCache = [];
        self::$orionWarTelemetryCache = [];
        self::$lastPlanetSnapshot = null;
        self::$lastPlanetSnapshotKey = null;
        self::$lastFeatures = null;
        self::$lastFeaturesKey = null;
        self::$botHasRealStrategy = [];
        self::$lastStrategy = [
            'expedition_appetite' => 0.5,
            'merchant_urgency' => 0.5,
            'colonize_priority' => 0.5,
            'fleet_aggression' => 0.5,
            'acs_appetite' => 0.5,
            'war_posture' => 0.5,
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
        self::$initializedModelMtime = 0;
        self::$initializedModelSize = 0;
        self::$loadedInputDim = 0;
        self::$loadedActionDim = self::V11_MACRO_ACTION_DIM;
        self::$loadedStrategyDim = self::LEGACY_STRATEGY_DIM;
        self::$loadedAbiVersion = 0;
        self::$hasActionDimSymbol = false;
        self::$hasStrategyDimSymbol = false;
        self::$unavailableLogged = false;
        self::clearCache();
    }

    public function getLoadedInputDim(): int
    {
        return self::$loadedInputDim;
    }

    public function getLoadedActionDim(): int
    {
        return self::$loadedActionDim;
    }

    public function getLoadedStrategyDim(): int
    {
        return self::$loadedStrategyDim;
    }

    public function getLoadedAbiVersion(): int
    {
        return self::$loadedAbiVersion;
    }

    public function supportsLifeformsActions(): bool
    {
        return self::$loadedActionDim >= self::V10_MACRO_ACTION_DIM;
    }

    public function supportsMoonActions(): bool
    {
        return self::$loadedActionDim >= self::V11_MACRO_ACTION_DIM;
    }

    public function supportsOrionActions(): bool
    {
        return self::$loadedActionDim >= self::V12_MACRO_ACTION_DIM;
    }

    public function supportsV14Actions(): bool
    {
        return self::$loadedActionDim >= self::MACRO_ACTION_DIM;
    }

    /**
     * @return array{expedition_appetite: float, merchant_urgency: float, colonize_priority: float, fleet_aggression: float, acs_appetite: float, war_posture: float}
     */
    public function getLastStrategy(): array
    {
        return self::$lastStrategy;
    }

    /**
     * @return array{batch_scale: float, strategy: array{expedition_appetite: float, merchant_urgency: float, colonize_priority: float, fleet_aggression: float, acs_appetite: float, war_posture: float}}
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
     * Cached O(N) per bot turn with O(1) live refresh for the currently evaluated planet.
     *
     * @return array<string, int>
     */
    private function getEmpireUnitTotals(PlayerService $player, PlanetService|null $currentBody = null): array
    {
        $botId = $player->getId();
        $inFlight = $this->preloadInFlightUnits($player);
        $unitQueueService = resolve(UnitQueueService::class);

        if (self::$trackedUnitObjectIds === null) {
            self::$trackedUnitObjectIds = [];
            foreach (array_keys($inFlight) as $machineName) {
                try {
                    $obj = ObjectService::getUnitObjectByMachineName($machineName);
                    self::$trackedUnitObjectIds[$obj->id] = $machineName;
                } catch (Throwable) {
                    // Ignore unknown ship types
                }
            }
        }
        $trackedByObjectId = self::$trackedUnitObjectIds;
        $shipNames = array_keys($inFlight);

        $readBody = static function (PlanetService $body) use ($shipNames, $unitQueueService, $trackedByObjectId): array {
            $planetModel = $body->getPlanet();
            $counts = [];
            foreach ($shipNames as $machineName) {
                $counts[$machineName] = (int) ($planetModel->{$machineName} ?? 0);
            }
            foreach ($unitQueueService->retrieveQueueItems($body) as $qItem) {
                $objId = (int) $qItem->object_id;
                if (isset($trackedByObjectId[$objId])) {
                    $counts[$trackedByObjectId[$objId]] += (int) $qItem->object_amount;
                }
            }

            return $counts;
        };

        if (!isset(self::$empireUnitTotalsCache[$botId])) {
            $totals = $inFlight;
            $byBody = [];
            foreach ($player->planets->all() as $body) {
                $bodyId = $body->getPlanetId();
                $bodyCounts = $readBody($body);
                $byBody[$bodyId] = $bodyCounts;
                foreach ($shipNames as $machineName) {
                    $totals[$machineName] += $bodyCounts[$machineName];
                }
            }
            self::$empireUnitTotalsCache[$botId] = $totals;
            self::$empireUnitByBodyCache[$botId] = $byBody;

            return $totals;
        }

        if ($currentBody !== null) {
            $curId = $currentBody->getPlanetId();
            $freshCounts = $readBody($currentBody);
            $prevCounts = self::$empireUnitByBodyCache[$botId][$curId] ?? null;
            $totals = self::$empireUnitTotalsCache[$botId];
            foreach ($shipNames as $machineName) {
                $totals[$machineName] += $freshCounts[$machineName] - ($prevCounts[$machineName] ?? 0);
            }
            self::$empireUnitByBodyCache[$botId][$curId] = $freshCounts;
            self::$empireUnitTotalsCache[$botId] = $totals;

            return $totals;
        }

        return self::$empireUnitTotalsCache[$botId];
    }

    /**
     * @return array{metal: int, crystal: int, deut: int}
     */
    private function getStoreObjectIds(): array
    {
        if (self::$storeObjectIds === null) {
            self::$storeObjectIds = [
                'metal' => ObjectService::getObjectByMachineName('metal_store')->id,
                'crystal' => ObjectService::getObjectByMachineName('crystal_store')->id,
                'deut' => ObjectService::getObjectByMachineName('deuterium_store')->id,
            ];
        }

        return self::$storeObjectIds;
    }

    private function getUnitObjectId(string $unitName): int
    {
        if (self::$unitObjectIdByName === null) {
            self::$unitObjectIdByName = [];
            foreach (self::UNIT_BUCKETS as $uName) {
                self::$unitObjectIdByName[$uName] = ObjectService::getUnitObjectByMachineName($uName)->id;
            }
        }

        return self::$unitObjectIdByName[$unitName] ?? ObjectService::getUnitObjectByMachineName($unitName)->id;
    }

    /**
     * Compile immutable ObjectService definitions (requirements, prices, field flags) once per process.
     */
    private function ensureActionMetaLoaded(): void
    {
        if (self::$actionMetaCache === null) {
            $meta = [];
            $allNames = [
                ...array_values(self::BUILDING_BUCKETS),
                ...array_values(self::RESEARCH_BUCKETS),
                ...array_values(self::UNIT_BUCKETS),
            ];
            foreach ($allNames as $name) {
                $obj = ObjectService::getObjectByMachineName($name);
                $isLevelScaled = $obj->type === GameObjectType::Building
                    || $obj->type === GameObjectType::Station
                    || $obj->type === GameObjectType::Research;
                $bp = $obj->price;
                $reqs = [];
                $hasDynamicReq = false;
                foreach ($obj->requirements as $req) {
                    $reqObj = ObjectService::getObjectByMachineName($req->object_machine_name);
                    if ($reqObj->type === GameObjectType::LifeformBuilding || $reqObj->type === GameObjectType::LifeformTech) {
                        $hasDynamicReq = true;
                        break;
                    }
                    $reqs[] = [
                        'name' => $req->object_machine_name,
                        'isResearch' => $reqObj->type === GameObjectType::Research,
                        'level' => (int) $req->level,
                    ];
                }
                $meta[$name] = [
                    'id' => (int) $obj->id,
                    'consumesPlanetField' => (bool) $obj->consumesPlanetField,
                    'isLevelScaled' => $isLevelScaled,
                    'baseMetal' => (float) $bp->resources->metal->get(),
                    'baseCrystal' => (float) $bp->resources->crystal->get(),
                    'baseDeut' => (float) $bp->resources->deuterium->get(),
                    'baseEnergy' => (float) $bp->resources->energy->get(),
                    'metalFactor' => (float) ($bp->metalFactor ?? $bp->factor),
                    'crystalFactor' => (float) ($bp->crystalFactor ?? $bp->factor),
                    'deutFactor' => (float) ($bp->deuteriumFactor ?? $bp->factor),
                    'energyFactor' => (float) ($bp->energyFactor ?? $bp->factor),
                    'linearEnergy' => (bool) $bp->linearEnergy,
                    'roundNearest100' => !empty($bp->roundNearest100),
                    'requirements' => $reqs,
                    'hasDynamicReq' => $hasDynamicReq,
                ];
            }
            self::$actionMetaCache = $meta;
        }

        if (self::$fieldBuildingNames === null) {
            $names = [];
            foreach ([...ObjectService::getBuildingObjects(), ...ObjectService::getStationObjects()] as $obj) {
                if ($obj->consumesPlanetField) {
                    $names[] = $obj->machine_name;
                }
            }
            self::$fieldBuildingNames = $names;
        }
    }

    private function getUsedFieldsFast(Planet $planetModel): int
    {
        $this->ensureActionMetaLoaded();
        $count = 0;
        foreach (self::$fieldBuildingNames ?? [] as $name) {
            $lvl = (int) ($planetModel->{$name} ?? 0);
            if ($lvl > 0) {
                $count += $lvl;
            }
        }

        return $count;
    }

    private function areRequirementsMetFast(string $machineName, Planet $planetModel, BotContext $context, PlanetService $planet): bool
    {
        $meta = self::$actionMetaCache[$machineName] ?? null;
        if ($meta === null || $meta['hasDynamicReq']) {
            return ObjectService::objectRequirementsMet($machineName, $planet);
        }

        foreach ($meta['requirements'] as $req) {
            $current = $req['isResearch']
                ? $context->getResearchLevel($req['name'])
                : (int) ($planetModel->{$req['name']} ?? 0);
            if ($current < $req['level']) {
                return false;
            }
        }

        return true;
    }

    /**
     * Exact mirror of ObjectService::getObjectRawPrice() returning [metal, crystal, deut, energy] without allocations.
     *
     * @return array{0: float, 1: float, 2: float, 3: float}
     */
    private function computeActionPriceFast(string $machineName, int $level): array
    {
        $meta = self::$actionMetaCache[$machineName] ?? null;
        if ($meta === null) {
            $p = ObjectService::getObjectRawPrice($machineName, $level);

            return [(float) $p->metal->get(), (float) $p->crystal->get(), (float) $p->deuterium->get(), (float) $p->energy->get()];
        }

        if (!$meta['isLevelScaled']) {
            return [$meta['baseMetal'], $meta['baseCrystal'], $meta['baseDeut'], $meta['baseEnergy']];
        }

        if ($level <= 0) {
            return [0.0, 0.0, 0.0, 0.0];
        }

        $exp = $level - 1;
        $metal = floor($meta['baseMetal'] * ($meta['metalFactor'] ** $exp));
        $crystal = floor($meta['baseCrystal'] * ($meta['crystalFactor'] ** $exp));
        $deut = floor($meta['baseDeut'] * ($meta['deutFactor'] ** $exp));
        $energy = $meta['linearEnergy']
            ? floor($meta['baseEnergy'] * $level)
            : floor($meta['baseEnergy'] * ($meta['energyFactor'] ** $exp));

        if ($meta['roundNearest100']) {
            $metal = round($metal / 100.0) * 100.0;
            $crystal = round($crystal / 100.0) * 100.0;
            $deut = round($deut / 100.0) * 100.0;
        }

        return [$metal, $crystal, $deut, $energy];
    }

    private function hasResourcesFast(
        float $metalAmt,
        float $crystalAmt,
        float $deutAmt,
        float $energy,
        float $cm,
        float $cc,
        float $cd,
        float $ce,
    ): bool {
        if ($cm > 0.0 && ceil($metalAmt) < $cm) {
            return false;
        }
        if ($cc > 0.0 && ceil($crystalAmt) < $cc) {
            return false;
        }
        if ($cd > 0.0 && ceil($deutAmt) < $cd) {
            return false;
        }
        if ($ce > 0.0 && ceil($energy) < $ce) {
            return false;
        }

        return true;
    }

    private function computeUnitMaxBuildFast(
        string $unitName,
        float $metalAmt,
        float $crystalAmt,
        float $deutAmt,
        float $energy,
    ): int {
        $meta = self::$actionMetaCache[$unitName] ?? null;
        if ($meta === null) {
            return 0;
        }

        $max = PHP_INT_MAX;
        $hasCost = false;
        if ($meta['baseMetal'] > 0.0) {
            $hasCost = true;
            $max = min($max, (int) floor($metalAmt / $meta['baseMetal']));
        }
        if ($meta['baseCrystal'] > 0.0) {
            $hasCost = true;
            $max = min($max, (int) floor($crystalAmt / $meta['baseCrystal']));
        }
        if ($meta['baseDeut'] > 0.0) {
            $hasCost = true;
            $max = min($max, (int) floor($deutAmt / $meta['baseDeut']));
        }
        if ($meta['baseEnergy'] > 0.0) {
            $hasCost = true;
            $max = min($max, (int) floor($energy / $meta['baseEnergy']));
        }

        return $hasCost ? max(0, $max) : 0;
    }

    /**
     * @return array{fleet_used: int, fleet_max: int, exp_used: int, exp_max: int}
     */
    private function getPlayerSlotsCached(PlayerService $player): array
    {
        $botId = $player->getId();
        if (!isset(self::$playerSlotsCache[$botId])) {
            self::$playerSlotsCache[$botId] = [
                'fleet_used' => $player->getFleetSlotsInUse(),
                'fleet_max' => max(1, $player->getFleetSlotsMax()),
                'exp_used' => $player->getExpeditionSlotsInUse(),
                'exp_max' => max(1, $player->getExpeditionSlotsMax()),
            ];
        }

        return self::$playerSlotsCache[$botId];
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

    public function isActiveOrAutonomous(): bool
    {
        return in_array($this->getMode(), ['active', 'autonomous'], true);
    }

    /**
     * Determine whether $raidContext carries tactical combat target fields (vs macro-only flags like incoming_threat).
     *
     * @param array<string, mixed> $raidContext
     */
    private function isRaidContextQuery(array $raidContext): bool
    {
        foreach ([
            'expected_loot',
            'expected_debris',
            'target_defense_units',
            'target_ship_units',
            'target_units',
            'heavy_defense_units',
            'capital_ship_units',
            'fuel_cost',
            'distance',
            'is_inactive',
            'is_war_target',
        ] as $raidKey) {
            if (array_key_exists($raidKey, $raidContext)) {
                return true;
            }
        }

        return false;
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
     * Extract the normalized 72-float empire + planet + tactical state vector.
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
     * @param array<string, mixed>|null $snapshot
     * @return array<int, float>
     */
    private function extractBaseFeatures(BotContext $context, array $raidContext = [], array|null $snapshot = null): array
    {
        $planet = $context->planetService;
        $player = $context->playerService;
        $planetModel = $planet->getPlanet();

        if ($snapshot !== null) {
            $metal = (float) $snapshot['metal'];
            $crystal = (float) $snapshot['crystal'];
            $deut = (float) $snapshot['deut'];
            $energy = (float) $snapshot['energy'];
            $metalMax = (float) $snapshot['metalCap'];
            $crystalMax = (float) $snapshot['crystalCap'];
            $deutMax = (float) $snapshot['deutCap'];
            $maxFields = (int) $snapshot['maxFields'];
            $usedFields = (int) $snapshot['usedFields'];
            $buildingQueueFill = (int) $snapshot['queuedCount'];
            $unitQueueFill = (int) $snapshot['unitQueueCount'];
            $researchInProgress = (bool) $snapshot['researchInProgress'];
            $hasCargoShips = (bool) $snapshot['hasCargoShips'];
            $planetEcon = (float) $snapshot['econLvl'];
        } else {
            $metal = max(0.0, $context->getMetal());
            $crystal = max(0.0, $context->getCrystal());
            $deut = max(0.0, $context->getDeuterium());
            $energy = $context->getEnergy();
            $metalMax = max(10000.0, $context->getMetalStorage());
            $crystalMax = max(10000.0, $context->getCrystalStorage());
            $deutMax = max(10000.0, $context->getDeuteriumStorage());
            $maxFields = max(1, $context->getMaxFields());
            $usedFields = max(0, $this->getUsedFieldsFast($planetModel));
            $buildingQueueFill = resolve(BuildingQueueService::class)->retrieveQueueItems($planet)->count();
            $unitQueueFill = resolve(UnitQueueService::class)->retrieveQueueItems($planet)->count();
            $researchInProgress = $context->isResearchInProgress();
            $hasCargoShips = $context->hasCargoShips();
            $planetEcon = (
                (int) ($planetModel->metal_mine ?? 0)
                + (int) ($planetModel->crystal_mine ?? 0)
                + (int) ($planetModel->deuterium_synthesizer ?? 0)
            ) / 3.0;
        }
        $totalRes = max(10000.0, $metal + $crystal + $deut);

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
        $planetCount = max(1, $player->planets->planetCount());
        $moonCount = 0;
        foreach ($allPlanets as $bodyItem) {
            if ($bodyItem->isMoon()) {
                $moonCount++;
            }
        }
        $maxPlanets = max(1, $player->getMaxPlanetAmount());
        $botId = $player->getId();
        if (!isset(self::$empireAvgEconCache[$botId])) {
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
                    $epModel = $ep->getPlanet();
                    $empireEconSum += (
                        (int) ($epModel->metal_mine ?? 0)
                        + (int) ($epModel->crystal_mine ?? 0)
                        + (int) ($epModel->deuterium_synthesizer ?? 0)
                    ) / 3.0;
                }
            }
            self::$empireAvgEconCache[$botId] = $empireEconSum / max(1, $econPlanetCount);
        }
        $empireAvgEcon = self::$empireAvgEconCache[$botId];

        $slots = $this->getPlayerSlotsCached($player);
        $fleetUsed = $slots['fleet_used'];
        $fleetMax = $slots['fleet_max'];
        $expUsed = $slots['exp_used'];
        $expMax = $slots['exp_max'];

        $weaponTech = $context->getResearchLevel('weapon_technology');
        $driveSum = $context->getResearchLevel('combustion_drive')
            + $context->getResearchLevel('impulse_drive')
            + $context->getResearchLevel('hyperspace_drive');
        $combatSum = $weaponTech
            + $context->getResearchLevel('shielding_technology')
            + $context->getResearchLevel('armor_technology');

        $capitalShips = (int) ($planetModel->battle_ship ?? 0)
            + (int) ($planetModel->battlecruiser ?? 0)
            + (int) ($planetModel->destroyer ?? 0)
            + (int) ($planetModel->bomber ?? 0);
        $combatShips = (int) ($planetModel->light_fighter ?? 0)
            + (int) ($planetModel->heavy_fighter ?? 0)
            + (int) ($planetModel->cruiser ?? 0)
            + $capitalShips
            + (int) ($planetModel->pathfinder ?? 0);
        $defenses = (int) ($planetModel->rocket_launcher ?? 0)
            + (int) ($planetModel->light_laser ?? 0)
            + (int) ($planetModel->heavy_laser ?? 0)
            + (int) ($planetModel->gauss_cannon ?? 0)
            + (int) ($planetModel->ion_cannon ?? 0)
            + (int) ($planetModel->plasma_turret ?? 0);
        $cargos = (int) ($planetModel->small_cargo ?? 0) + (int) ($planetModel->large_cargo ?? 0);

        $metalH = max(0.0, $planet->getMetalProductionPerHour());
        $crystalH = max(0.0, $planet->getCrystalProductionPerHour());
        $deutH = max(0.0, $planet->getDeuteriumProductionPerHour());

        $energyMax = max(0.0, (float) $planet->energyProduction()->get());
        $energyUsed = max(1.0, (float) $planet->energyConsumption()->get());

        $labLevel = (int) ($planetModel->research_lab ?? 0);

        $lifeformState = $snapshot !== null && isset($snapshot['lifeform']) && is_array($snapshot['lifeform'])
            ? $snapshot['lifeform']
            : (!$planet->isMoon() ? resolve(BotLifeformService::class)->evaluateLifeformState($context) : null);
        $hasLifeform = !empty($lifeformState['has_lifeform']);
        $lfUnlockedSlots = (int) ($lifeformState['unlocked_slots'] ?? 0);
        $lfPopUnlock = is_array($lifeformState['pop_unlock'] ?? null) ? $lifeformState['pop_unlock'] : [];
        $lfPopBottleneck = !empty($lfPopUnlock['needs_unlock']);
        $lfBonuses = is_array($lifeformState['bonuses'] ?? null) ? $lifeformState['bonuses'] : [];
        $lfAllProd = (float) ($lfBonuses['all_production'] ?? 0.0) + (float) ($lfBonuses['all_mine_production'] ?? 0.0);
        $lfMetalBonus = (float) ($lfBonuses['metal_production'] ?? 0.0) + $lfAllProd;
        $lfCrystalBonus = (float) ($lfBonuses['crystal_production'] ?? 0.0) + $lfAllProd;
        $lfDeutBonus = (float) ($lfBonuses['deuterium_production'] ?? 0.0) + $lfAllProd;
        $lfCombatExpBonus = (float) ($lifeformState['combat_exp_bonus'] ?? 0.0);
        $lfBestRoiVsMine = (float) ($lifeformState['best_lf_roi_vs_mine'] ?? 0.0);
        $orionWar = self::$orionWarTelemetryCache[$context->botId] ?? [
            'lithium' => 0.0,
            'cc_avg_lvl' => 0.0,
            'cc_busy' => false,
            'anomalies_ready' => 0,
            'in_active_war' => false,
            'alliance_class' => 0,
            'war_enemy_in_range' => 0.0,
            'war_enemy_fleet_ratio' => 0.0,
            'ally_under_attack' => false,
            'open_acs_union_available' => false,
            'war_damage_balance' => 0.0,
            'sector_threat_density' => 0.0,
            'event_research_speed' => 0.0,
            'event_combat_debris_moon' => 0.0,
            'event_expedition' => 0.0,
            'pvp_orion_active' => false,
            'custom_blueprint' => null,
        ];

        $isYoungColony = !$planet->isMoon() && (
            (int) ($planetModel->metal_mine ?? 0) < 30
            || (int) ($planetModel->crystal_mine ?? 0) < 25
            || (int) ($planetModel->deuterium_synthesizer ?? 0) < 25
        );
        $slotPos = (int) $planet->getPlanetCoordinates()->position;
        $slotTempRole = $this->clamp((8.0 - $slotPos) / 7.0, -1.0, 1.0);
        $empireStockSum = 0.0;
        foreach ($player->planets->all() as $empBody) {
            if ($empBody->isMoon()) {
                continue;
            }
            $em = $empBody->getPlanet();
            $empireStockSum += max(0.0, (float) ($em->metal ?? 0.0)) + 1.5 * max(0.0, (float) ($em->crystal ?? 0.0));
        }
        $empireResourceSurplus = $this->clamp(log1p(max(0.0, $empireStockSum - $totalRes)) / 22.0, 0.0, 1.5);
        $targetIsWarEnemy = !empty($raidContext['is_war_target']) ? 1.0 : 0.0;
        $raidFleetRatio = $targetUnits > 0.0
            ? $this->clamp(log1p($targetUnits / max(1.0, (float) $combatShips)) / 3.0, 0.0, 1.5)
            : (float) $orionWar['war_enemy_fleet_ratio'];
        $customBpOrPvpOrion = ($orionWar['custom_blueprint'] !== null || !empty($orionWar['pvp_orion_active'])) ? 1.0 : 0.0;

        $effectiveEnergyFeature = $energy >= 0.0
            ? $energy + (float) BotTurnService::computePotentialFusionReserve($planet)
            : $energy;

        return [
            // 0..31: Core v3 features
            0 => $this->clamp(log1p($metal) / 20.0, 0.0, 1.5),
            1 => $this->clamp(log1p($crystal) / 20.0, 0.0, 1.5),
            2 => $this->clamp(log1p($deut) / 20.0, 0.0, 1.5),
            3 => $this->clamp($metal / $metalMax, 0.0, 2.0),
            4 => $this->clamp($crystal / $crystalMax, 0.0, 2.0),
            5 => $this->clamp($deut / $deutMax, 0.0, 2.0),
            6 => $this->clamp($effectiveEnergyFeature / 5000.0, -1.0, 1.0),
            7 => $this->clamp($usedFields / $maxFields, 0.0, 1.5),
            8 => $this->clamp((int) ($planetModel->metal_mine ?? 0) / 50.0, 0.0, 1.5),
            9 => $this->clamp((int) ($planetModel->crystal_mine ?? 0) / 50.0, 0.0, 1.5),
            10 => $this->clamp((int) ($planetModel->deuterium_synthesizer ?? 0) / 50.0, 0.0, 1.5),
            11 => $this->clamp((int) ($planetModel->solar_plant ?? 0) / 40.0, 0.0, 1.5),
            12 => $this->clamp((int) ($planetModel->robot_factory ?? 0) / 20.0, 0.0, 1.5),
            13 => $this->clamp((int) ($planetModel->shipyard ?? 0) / 20.0, 0.0, 1.5),
            14 => $this->clamp($labLevel / 20.0, 0.0, 1.5),
            15 => $this->clamp((int) ($planetModel->nano_factory ?? 0) / 15.0, 0.0, 1.5),
            16 => $this->clamp($context->getResearchLevel('astrophysics') / 25.0, 0.0, 1.5),
            17 => $this->clamp($context->getResearchLevel('plasma_technology') / 25.0, 0.0, 1.5),
            18 => $this->clamp($weaponTech / 25.0, 0.0, 1.5),
            19 => $hasCargoShips ? 1.0 : 0.0,
            20 => $researchInProgress ? 1.0 : 0.0,
            21 => $context->profile === BotTurnService::PROFILE_MINER ? 1.0 : 0.0,
            22 => $context->profile === BotTurnService::PROFILE_RAIDER ? 1.0 : 0.0,
            23 => $context->profile === BotTurnService::PROFILE_SCIENTIST ? 1.0 : 0.0,
            24 => $context->subType === BotTurnService::SUBTYPE_DEFENSIVE ? 1.0 : 0.0,
            25 => $context->subType === BotTurnService::SUBTYPE_BALANCED ? 1.0 : 0.0,
            26 => $context->subType === BotTurnService::SUBTYPE_OFFENSIVE ? 1.0 : 0.0,
            27 => ($context->incomingThreat || !empty($raidContext['incoming_threat'])) ? 1.0 : 0.0,
            28 => $this->clamp(log1p($expectedLoot) / 20.0, 0.0, 1.5),
            29 => $this->clamp(log1p($expectedDebris) / 20.0, 0.0, 1.5),
            30 => $this->clamp(log1p($targetUnits) / 15.0, 0.0, 1.5),
            31 => $raidPrioritySignal,
            // 32..63: Expanded Empire + Fleet + Queue + Class telemetry
            32 => $this->clamp((int) ($planetModel->fusion_plant ?? 0) / 30.0, 0.0, 1.5),
            33 => $this->clamp((int) ($planetModel->metal_store ?? 0) / 20.0, 0.0, 1.5),
            34 => $this->clamp((int) ($planetModel->crystal_store ?? 0) / 20.0, 0.0, 1.5),
            35 => $this->clamp((int) ($planetModel->deuterium_store ?? 0) / 20.0, 0.0, 1.5),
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
            51 => $this->clamp(log1p((int) ($planetModel->solar_satellite ?? 0)) / 10.0, 0.0, 1.5),
            52 => $this->clamp(log1p((int) ($planetModel->crawler ?? 0)) / 10.0, 0.0, 1.5),
            53 => $this->clamp(log1p((int) ($planetModel->recycler ?? 0)) / 10.0, 0.0, 1.5),
            54 => $this->clamp(log1p((int) ($planetModel->espionage_probe ?? 0)) / 10.0, 0.0, 1.5),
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
            65 => $this->clamp(($context->getResearchLevel('intergalactic_research_network') + $labLevel) / 30.0, 0.0, 1.5),
            66 => $this->clamp(max(0, $maxPlanets - $planetCount) / $maxPlanets, 0.0, 1.0),
            67 => $combatShips > 0 ? $this->clamp($capitalShips / $combatShips, 0.0, 1.0) : 0.0,
            68 => $targetDefUnits > 0.0 ? $this->clamp($heavyDefUnits / $targetDefUnits, 0.0, 1.0) : 0.0,
            69 => $targetShipUnits > 0.0 ? $this->clamp($capitalShipUnits / $targetShipUnits, 0.0, 1.0) : 0.0,
            70 => $this->clamp(log1p($fuelCost) / 14.0, 0.0, 1.5),
            71 => $this->clamp($distance / 20000.0, 0.0, 1.5),
            // 72..79: Lifeforms telemetry (v10/v11) — clamp [75..78] to trained sim domain [0, 0.5] so mature LF worlds stay in-distribution
            72 => $hasLifeform ? 1.0 : 0.0,
            73 => $this->clamp($lfUnlockedSlots / 18.0, 0.0, 1.0),
            74 => $lfPopBottleneck ? 1.0 : 0.0,
            75 => $this->clamp($lfMetalBonus, 0.0, 0.5),
            76 => $this->clamp($lfCrystalBonus, 0.0, 0.5),
            77 => $this->clamp($lfDeutBonus, 0.0, 0.5),
            78 => $this->clamp($lfCombatExpBonus, 0.0, 0.5),
            79 => $this->clamp($lfBestRoiVsMine / 2.0, 0.0, 1.0),
            // 80..83: Moons telemetry (v10/v11)
            80 => $this->clamp((int) ($planetModel->lunar_base ?? 0) / 15.0, 0.0, 1.5),
            81 => $this->clamp((int) ($planetModel->sensor_phalanx ?? 0) / 12.0, 0.0, 1.5),
            82 => $this->clamp((int) ($planetModel->jump_gate ?? 0) / 3.0, 0.0, 1.5),
            83 => $this->clamp($moonCount / 10.0, 0.0, 1.5),
            // 84..89: Project Orion + Alliance War/Class telemetry (v12)
            84 => $this->clamp((int) ($planetModel->interstellar_anomaly_scanner ?? 0) / 18.0, 0.0, 1.5),
            85 => $this->clamp(log1p($orionWar['lithium']) / 14.0, 0.0, 1.5),
            86 => $this->clamp($orionWar['cc_avg_lvl'] / 25.0, 0.0, 1.5),
            87 => $this->clamp($orionWar['anomalies_ready'] / 3.0, 0.0, 1.0),
            88 => $orionWar['in_active_war'] ? 1.0 : 0.0,
            89 => $this->clamp($orionWar['alliance_class'] / 3.0, 0.0, 1.0),
            // 90..95: War & ACS tactical telemetry (v14)
            90 => $this->clamp((float) $orionWar['war_enemy_in_range'], 0.0, 1.0),
            91 => $raidFleetRatio,
            92 => !empty($orionWar['ally_under_attack']) ? 1.0 : 0.0,
            93 => !empty($orionWar['open_acs_union_available']) ? 1.0 : 0.0,
            94 => $this->clamp((float) $orionWar['war_damage_balance'], -1.0, 1.0),
            95 => $targetIsWarEnemy,
            // 96..99: Empire vision & planet specialization (v14)
            96 => $isYoungColony ? 1.0 : 0.0,
            97 => $slotTempRole,
            98 => $empireResourceSurplus,
            99 => $this->clamp((float) $orionWar['sector_threat_density'], 0.0, 1.0),
            // 100..103: Custom modules & GalacticEvents (v14)
            100 => $this->clamp((float) $orionWar['event_research_speed'], 0.0, 1.5),
            101 => $this->clamp((float) $orionWar['event_combat_debris_moon'], 0.0, 1.5),
            102 => $this->clamp((float) $orionWar['event_expedition'], 0.0, 1.5),
            103 => $customBpOrPvpOrion,
        ];
    }

    /**
     * Extract full 204-float v12 feature vector: [0..89] base telemetry + [90..146] legal_mask + [147..203] action_readiness.
     *
     * @param array<string, mixed> $raidContext
     * @return array<int, float>
     */
    public function extractFeatures(BotContext $context, array $raidContext = []): array
    {
        if ($this->isRaidContextQuery($raidContext)) {
            $base = $this->extractBaseFeatures($context, $raidContext);
            for ($i = 0; $i < self::MACRO_ACTION_DIM * 2; $i++) {
                $base[] = 0.0;
            }

            return $base;
        }

        $snapshot = $this->evaluatePlanetActionState($context, 0.5);
        if (self::$lastFeatures !== null && self::$lastFeaturesKey !== null && self::$lastFeaturesKey === self::$lastPlanetSnapshotKey) {
            return self::$lastFeatures;
        }

        $base = $this->extractBaseFeatures($context, $raidContext, $snapshot);
        foreach ($snapshot['legal'] as $v) {
            $base[] = $v;
        }
        foreach ($snapshot['readiness'] as $v) {
            $base[] = $v;
        }

        self::$lastFeatures = $base;
        self::$lastFeaturesKey = self::$lastPlanetSnapshotKey;

        return $base;
    }

    /**
     * Compute exact 55D live legality mask and 55D affordability readiness matching buildAutonomousActions() 1:1.
     *
     * @return array{legal: array<int, float>, readiness: array<int, float>}
     */
    public function computeActionSignals(BotContext $context): array
    {
        $snapshot = $this->evaluatePlanetActionState($context, 0.5);

        return [
            'legal' => $snapshot['legal'],
            'readiness' => $snapshot['readiness'],
        ];
    }

    /**
     * Single-pass planet action & legality evaluation shared between extractFeatures() and buildAutonomousActions().
     *
     * @return array{
     *     legal: array<int, float>,
     *     readiness: array<int, float>,
     *     affordable: array<int, bool>,
     *     saveEligible: array<int, bool>,
     *     bestSaveProg: float,
     *     bestSaveIdx: int,
     *     unreachableTargets: int,
     *     buildings: array<int, array{name: string, targetLevel: int, isEnergyRescue: bool, isStorageOverflow: bool}>,
     *     researches: array<int, array{name: string, targetLevel: int}>,
     *     units: array<int, array{name: string, unitTotal: int, maxBuild: int, isCombat: bool}>,
     *     lifeforms: array<int, array{target: string, roi: float}>,
     *     orion: array<int, array{target: string}>,
     *     acs: array<int, array{target: string}>,
     *     shipArchitect: array{target: string, blueprint_id: int}|null,
     *     lifeform: array<string, mixed>,
     *     metal: float,
     *     crystal: float,
     *     deut: float,
     *     metalCap: float,
     *     crystalCap: float,
     *     deutCap: float,
     *     maxFields: int,
     *     usedFields: int,
     *     unitQueueCount: int,
     *     researchInProgress: bool,
     *     hasCargoShips: bool,
     *     hasEnergyEmergency: bool,
     *     energy: float,
     *     buildingQueueFull: bool,
     *     remainingFields: int,
     *     queuedCount: int,
     *     queuedBuildingObjectIds: array<int, bool>,
     *     econLvl: float,
     *     overflowWithoutQueuedStore: bool,
     *     probeCap: int,
     *     recyclerCap: int,
     *     pathfinderCap: int,
     *     defenseCaps: array<string, int>,
     *     totalCombatShips: int,
     *     empireCombatShips: int,
     *     planetCount: int,
     * }
     */
    private function evaluatePlanetActionState(BotContext $context, float $fleetAggression): array
    {
        $this->ensureActionMetaLoaded();

        $planet = $context->planetService;
        $player = $context->playerService;
        $planetModel = $planet->getPlanet();
        $isMoon = $planet->isMoon();
        $energy = $context->getEnergy();
        $solarLevel = (int) ($planetModel->solar_plant ?? 0);
        $fusionLevel = (int) ($planetModel->fusion_plant ?? 0);
        $metalLevel = (int) ($planetModel->metal_mine ?? 0);
        $crystalLevel = (int) ($planetModel->crystal_mine ?? 0);
        $deutLevel = (int) ($planetModel->deuterium_synthesizer ?? 0);
        $shipyardLevel = (int) ($planetModel->shipyard ?? 0);
        $labLevel = (int) ($planetModel->research_lab ?? 0);

        $metalAmt = max(0.0, $context->getMetal());
        $crystalAmt = max(0.0, $context->getCrystal());
        $deutAmt = max(0.0, $context->getDeuterium());
        $rawMaxFields = $context->getMaxFields();
        $usedFields = $this->getUsedFieldsFast($planetModel);
        $freeFields = $rawMaxFields - $usedFields;

        $buildingQueueItems = resolve(BuildingQueueService::class)->retrieveQueueItems($planet);
        $queuedCount = $buildingQueueItems->count();

        $unitQueueService = resolve(UnitQueueService::class);
        $unitQueueItems = $unitQueueService->retrieveQueueItems($planet);
        $unitQueueCount = $unitQueueItems->count();
        $unitQueueFull = false;
        /** @var array<int, int> $queuedByObjectId */
        $queuedByObjectId = [];
        if ($unitQueueCount > 0) {
            foreach ($unitQueueItems as $qItem) {
                $objId = (int) $qItem->object_id;
                $queuedByObjectId[$objId] = ($queuedByObjectId[$objId] ?? 0) + (int) $qItem->object_amount;
            }
            if ($shipyardLevel >= 1) {
                $lastQueueTimeEnd = $unitQueueService->retrieveQueueTimeEnd($planet);
                $unitQueueFull = $unitQueueCount >= 3
                    || ($lastQueueTimeEnd && ($lastQueueTimeEnd - time()) > 7200);
            }
        }

        $totalCombatShips = (int) ($planetModel->light_fighter ?? 0)
            + (int) ($planetModel->heavy_fighter ?? 0)
            + (int) ($planetModel->cruiser ?? 0)
            + (int) ($planetModel->battle_ship ?? 0)
            + (int) ($planetModel->battlecruiser ?? 0)
            + (int) ($planetModel->destroyer ?? 0)
            + (int) ($planetModel->bomber ?? 0)
            + (int) ($planetModel->reaper ?? 0)
            + ($queuedByObjectId[204] ?? 0)
            + ($queuedByObjectId[205] ?? 0)
            + ($queuedByObjectId[206] ?? 0)
            + ($queuedByObjectId[207] ?? 0)
            + ($queuedByObjectId[211] ?? 0)
            + ($queuedByObjectId[213] ?? 0)
            + ($queuedByObjectId[215] ?? 0)
            + ($queuedByObjectId[218] ?? 0);
        $currentCargos = (int) ($planetModel->small_cargo ?? 0)
            + (int) ($planetModel->large_cargo ?? 0)
            + ($queuedByObjectId[202] ?? 0)
            + ($queuedByObjectId[203] ?? 0);
        $researchInProgress = resolve(ResearchQueueService::class)->retrieveQueueItemsForPlayer($player)->isNotEmpty();
        $moonCount = 0;
        foreach ($player->planets->all() as $bodyItem) {
            if ($bodyItem->isMoon()) {
                $moonCount++;
            }
        }
        $snapshotKey = $context->planetId
            . '|' . round($metalAmt)
            . '|' . round($crystalAmt)
            . '|' . round($deutAmt)
            . '|' . $energy
            . '|' . $freeFields
            . '|' . $queuedCount
            . '|' . $unitQueueCount
            . '|' . ($researchInProgress ? '1' : '0')
            . '|' . $totalCombatShips
            . '|' . $currentCargos
            . '|' . (int) ($planetModel->espionage_probe ?? 0)
            . '|' . (int) ($planetModel->lunar_base ?? 0)
            . '|' . (int) ($planetModel->sensor_phalanx ?? 0)
            . '|' . (int) ($planetModel->jump_gate ?? 0)
            . '|' . $moonCount
            . '|' . (int) ($planetModel->fusion_plant_percent ?? 10)
            . '|' . (int) ($planetModel->time_last_update ?? 0)
            . '|' . $context->profile
            . '|' . $context->subType
            . '|' . sprintf('%.3f', $fleetAggression);

        if (self::$lastPlanetSnapshot !== null && self::$lastPlanetSnapshotKey === $snapshotKey) {
            /** @var array{legal: array<int, float>, readiness: array<int, float>, affordable: array<int, bool>, saveEligible: array<int, bool>, bestSaveProg: float, bestSaveIdx: int, unreachableTargets: int, buildings: array<int, array{name: string, targetLevel: int, isEnergyRescue: bool, isStorageOverflow: bool}>, researches: array<int, array{name: string, targetLevel: int}>, units: array<int, array{name: string, unitTotal: int, maxBuild: int, isCombat: bool}>, lifeforms: array<int, array{target: string, roi: float}>, orion: array<int, array{target: string}>, acs: array<int, array{target: string}>, shipArchitect: array{target: string, blueprint_id: int}|null, lifeform: array<string, mixed>, metal: float, crystal: float, deut: float, metalCap: float, crystalCap: float, deutCap: float, maxFields: int, usedFields: int, unitQueueCount: int, researchInProgress: bool, hasCargoShips: bool, hasEnergyEmergency: bool, energy: float, buildingQueueFull: bool, remainingFields: int, queuedCount: int, queuedBuildingObjectIds: array<int, bool>, econLvl: float, overflowWithoutQueuedStore: bool, probeCap: int, recyclerCap: int, pathfinderCap: int, defenseCaps: array<string, int>, totalCombatShips: int, empireCombatShips: int, planetCount: int} $cached */
            $cached = self::$lastPlanetSnapshot;

            return $cached;
        }

        // Compute lifeform state only on snapshot cache miss (saves ~25ms/planet across predict + buildAutonomousActions).
        $lifeformState = !$isMoon
            ? resolve(BotLifeformService::class)->evaluateLifeformState($context)
            : [
                'has_lifeform' => false,
                'species' => 0,
                'unlocked_slots' => 0,
                'pop_unlock' => ['needs_unlock' => false, 'bottleneck' => 'none'],
                'best_unlock_building' => null,
                'best_econ_building' => null,
                'best_tech_econ' => null,
                'best_tech_fleet' => null,
                'bonuses' => [],
                'combat_exp_bonus' => 0.0,
                'best_lf_roi_vs_mine' => 0.0,
            ];

        $potentialFusionReserve = !$isMoon && $fusionLevel > 0 && ((int) ($planetModel->fusion_plant_percent ?? 10)) < 10
            ? BotTurnService::computePotentialFusionReserve($planet)
            : 0;
        $effectiveEnergy = $energy + (float) $potentialFusionReserve;
        $hasEnergyEmergency = !$isMoon && ($effectiveEnergy < 0 || (($metalLevel + $crystalLevel + $deutLevel) >= 1 && $solarLevel === 0 && $fusionLevel === 0));
        $metalCap = max(10000.0, $context->getMetalStorage());
        $crystalCap = max(10000.0, $context->getCrystalStorage());
        $deutCap = max(10000.0, $context->getDeuteriumStorage());
        $metalRatio = $metalAmt / $metalCap;
        $crystalRatio = $crystalAmt / $crystalCap;
        $deutRatio = $deutAmt / $deutCap;

        $maxQueueFill = max(1, min(5, (int) config('bots.max_build_queue_fill', 2)));
        $buildingQueueFull = $queuedCount >= UniverseConstants::MAX_BUILD_QUEUE_TOTAL_ITEMS || $queuedCount >= $maxQueueFill;
        /** @var array<int, bool> $queuedBuildingObjectIds */
        $queuedBuildingObjectIds = [];
        foreach ($buildingQueueItems as $qBuildingItem) {
            $queuedBuildingObjectIds[(int) $qBuildingItem->object_id] = true;
        }
        $remainingFields = $freeFields - $queuedCount;

        $econLvl = ($metalLevel + $crystalLevel + $deutLevel) / 3.0;
        $combatFleetCap = $this->computeCombatFleetCap($context, $econLvl, $fleetAggression);

        $profileCargoCap = match ($context->profile) {
            BotTurnService::PROFILE_MINER => 4000,
            BotTurnService::PROFILE_RAIDER => 8000,
            default => 5000,
        };
        $cargoCap = min($profileCargoCap, max(120, (int) round(30.0 * pow(1.18, min(28.0, $econLvl)))));
        $probeCap = $context->profile === BotTurnService::PROFILE_RAIDER ? 120 : 75;
        $recyclerCap = max(30, min(2500, (int) ceil($totalCombatShips * 0.25) + 40));
        $slots = $this->getPlayerSlotsCached($player);
        $pathfinderCap = min(300, max(20, $slots['exp_max'] * 30));

        $defenseCaps = self::getDefenseCapsForSubType($context->subType);

        $planetCount = max(1, $player->planets->planetCount());
        $maxPlanets = $player->getMaxPlanetAmount();
        $empireUnits = $this->getEmpireUnitTotals($player, $planet);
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
        /** @var array<int, bool> $affordable */
        $affordable = [];
        /** @var array<int, bool> $saveEligible */
        $saveEligible = [];
        $buildings = [];
        $researches = [];
        $units = [];
        $lifeforms = [];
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

        // 0..12 & 52..54 Buildings (planets + moon facilities)
        if (!$buildingQueueFull) {
            foreach (self::BUILDING_BUCKETS as $bIdx => $machineName) {
                if (!$this->isBuildingCandidateAllowed(
                    $machineName,
                    $context,
                    $planet,
                    $planetModel,
                    $freeFields,
                    $remainingFields,
                    $queuedCount,
                    $queuedBuildingObjectIds,
                    $hasEnergyEmergency,
                    $econLvl,
                    $effectiveEnergy,
                    $metalRatio,
                    $crystalRatio,
                    $deutRatio,
                    $moonCount
                )) {
                    continue;
                }
                $isEnergyRescue = $hasEnergyEmergency && ($machineName === 'solar_plant' || $machineName === 'fusion_plant');
                $isStorageOverflow = ($machineName === 'metal_store' && $metalRatio >= 0.92)
                    || ($machineName === 'crystal_store' && $crystalRatio >= 0.92)
                    || ($machineName === 'deuterium_store' && $deutRatio >= 0.92);
                $isEmergency = $isEnergyRescue || $isStorageOverflow;

                $nextLevel = (int) ($planetModel->{$machineName} ?? 0) + 1;
                [$cm, $cc, $cd, $ce] = $this->computeActionPriceFast($machineName, $nextLevel);
                $energyForCheck = in_array($machineName, ['terraformer', 'space_dock'], true)
                    ? ((float) $planet->energyProduction()->get() + (float) $potentialFusionReserve)
                    : $energy;
                $hasRes = $this->hasResourcesFast($metalAmt, $crystalAmt, $deutAmt, $energyForCheck, $cm, $cc, $cd, $ce);
                if ($hasRes) {
                    $affordable[$bIdx] = true;
                }
                if ($isEmergency || $hasRes) {
                    $legal[$bIdx] = 1.0;
                    $readiness[$bIdx] = 1.0;
                    $anyLegal = true;
                    $buildings[$bIdx] = [
                        'name' => $machineName,
                        'targetLevel' => $nextLevel,
                        'isEnergyRescue' => $isEnergyRescue,
                        'isStorageOverflow' => $isStorageOverflow,
                    ];
                    if (!$hasRes && $computeReadiness($cm, $cc, $cd) >= 0.25) {
                        $saveEligible[$bIdx] = true;
                    }
                } else {
                    $r = $computeReadiness($cm, $cc, $cd);
                    $readiness[$bIdx] = $r;
                    if ($r >= 0.25) {
                        $saveEligible[$bIdx] = true;
                    }
                }
            }
        }

        // 13..27 Researches
        if (!$isMoon && $labLevel >= 1 && !$researchInProgress) {
            foreach (self::RESEARCH_BUCKETS as $rIdx => $techName) {
                if ($techName === 'astrophysics' && $labLevel < 3) {
                    continue;
                }
                if (!$this->areRequirementsMetFast($techName, $planetModel, $context, $planet)) {
                    continue;
                }
                $nextLevel = $context->getResearchLevel($techName) + 1;
                [$cm, $cc, $cd, $ce] = $this->computeActionPriceFast($techName, $nextLevel);
                if ($this->hasResourcesFast($metalAmt, $crystalAmt, $deutAmt, $energy, $cm, $cc, $cd, $ce)) {
                    $legal[$rIdx] = 1.0;
                    $readiness[$rIdx] = 1.0;
                    $affordable[$rIdx] = true;
                    $anyLegal = true;
                    $researches[$rIdx] = [
                        'name' => $techName,
                        'targetLevel' => $nextLevel,
                    ];
                } else {
                    $r = $computeReadiness($cm, $cc, $cd);
                    $readiness[$rIdx] = $r;
                    if ($r >= 0.25) {
                        $saveEligible[$rIdx] = true;
                    }
                }
            }
        }

        // 28..46 Units & Defenses
        $combatUnitNames = ['light_fighter', 'heavy_fighter', 'cruiser', 'battle_ship', 'battlecruiser', 'destroyer', 'bomber'];
        if ($shipyardLevel >= 1 && !$unitQueueFull) {
            foreach (self::UNIT_BUCKETS as $uIdx => $unitName) {
                if ($isMoon && $unitName === 'solar_satellite') {
                    continue;
                }
                if ($hasEnergyEmergency && $unitName !== 'solar_satellite') {
                    continue;
                }
                if ($unitName === 'solar_satellite' && !$hasEnergyEmergency && ($effectiveEnergy >= 50 || ($fusionLevel >= 8 && $effectiveEnergy >= 0))) {
                    continue;
                }

                $unitMeta = self::$actionMetaCache[$unitName] ?? null;
                $unitObjId = $unitMeta !== null ? $unitMeta['id'] : $this->getUnitObjectId($unitName);
                $unitTotal = (int) ($planetModel->{$unitName} ?? 0) + ($queuedByObjectId[$unitObjId] ?? 0);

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

                $isCombat = in_array($unitName, $combatUnitNames, true);
                $combatCappedNow = $isCombat && ($totalCombatShips >= $combatFleetCap || $empireCombatShips >= $empireCombatCap);

                if (!$this->areRequirementsMetFast($unitName, $planetModel, $context, $planet)) {
                    continue;
                }
                if ($unitName === 'pathfinder' && !ObjectService::objectCharacterClassMet($unitName, $planet)) {
                    continue;
                }

                $maxBuild = $this->computeUnitMaxBuildFast($unitName, $metalAmt, $crystalAmt, $deutAmt, $energy);
                if ($maxBuild > 0 && !$combatCappedNow) {
                    $units[$uIdx] = [
                        'name' => $unitName,
                        'unitTotal' => $unitTotal,
                        'maxBuild' => $maxBuild,
                        'isCombat' => $isCombat,
                    ];
                    $legal[$uIdx] = 1.0;
                    $readiness[$uIdx] = 1.0;
                    $anyLegal = true;
                } elseif (!$combatCappedNow) {
                    [$cm, $cc, $cd] = $this->computeActionPriceFast($unitName, 0);
                    $readiness[$uIdx] = $computeReadiness($cm, $cc, $cd);
                }
            }
        }

        // 48..51: Lifeforms macro actions (planets only, non-energy emergency)
        if (!$isMoon && !$hasEnergyEmergency && !empty($lifeformState['has_lifeform'])) {
            $lfCandidateByTarget = [
                'unlock_pop' => $lifeformState['best_unlock_building'] ?? null,
                'econ_building' => $lifeformState['best_econ_building'] ?? null,
                'tech_econ' => $lifeformState['best_tech_econ'] ?? null,
                'tech_fleet' => $lifeformState['best_tech_fleet'] ?? null,
            ];
            foreach (self::LIFEFORM_BUCKETS as $lfIdx => $lfTarget) {
                $cand = $lfCandidateByTarget[$lfTarget] ?? null;
                if (!is_array($cand)) {
                    continue;
                }
                $costObj = $cand['cost'] ?? null;
                $cm = $costObj !== null ? (float) $costObj->metal->get() : 0.0;
                $cc = $costObj !== null ? (float) $costObj->crystal->get() : 0.0;
                $cd = $costObj !== null ? (float) $costObj->deuterium->get() : 0.0;
                if (!empty($cand['affordable'])) {
                    $legal[$lfIdx] = 1.0;
                    $readiness[$lfIdx] = 1.0;
                    $affordable[$lfIdx] = true;
                    $anyLegal = true;
                    $lifeforms[$lfIdx] = [
                        'target' => $lfTarget,
                        'roi' => (float) ($cand['roi'] ?? 0.0),
                    ];
                } else {
                    $readiness[$lfIdx] = $computeReadiness($cm, $cc, $cd);
                }
            }
        }

        // 55..56: Project Orion macro actions (v12: planets only, non-energy emergency)
        $orion = [];
        $orionMeta = self::$orionWarTelemetryCache[$context->botId] ?? [
            'lithium' => 0.0,
            'cc_avg_lvl' => 0.0,
            'cc_busy' => false,
            'anomalies_ready' => 0,
            'in_active_war' => false,
            'alliance_class' => 0,
        ];
        $iasLvl = (int) ($planetModel->interstellar_anomaly_scanner ?? 0);
        if (!$isMoon && !$hasEnergyEmergency) {
            // 55: orion:upgrade_ias
            if (
                !$buildingQueueFull
                && $remainingFields >= 10
                && $iasLvl < 18
                && $context->getResearchLevel('astrophysics') >= 5
                && $shipyardLevel >= 5
                && $context->getResearchLevel('combustion_drive') >= 1
                && !isset($queuedBuildingObjectIds[38])
            ) {
                $multIas = pow(1.5, $iasLvl);
                $cm = 84.0 * $multIas;
                $cc = 42.0 * $multIas;
                $cd = 14.0 * $multIas;
                if ($this->hasResourcesFast($metalAmt, $crystalAmt, $deutAmt, $energy, $cm, $cc, $cd, 0.0)) {
                    $legal[55] = 1.0;
                    $readiness[55] = 1.0;
                    $affordable[55] = true;
                    $anyLegal = true;
                    $orion[55] = ['target' => 'upgrade_ias'];
                } else {
                    $readiness[55] = $computeReadiness($cm, $cc, $cd);
                }
            }

            // 56: orion:upgrade_control_center
            if ($iasLvl >= 1 && !$orionMeta['cc_busy'] && $orionMeta['cc_avg_lvl'] < 25.0) {
                $multCc = pow(1.5, min(25.0, $orionMeta['cc_avg_lvl']));
                $cm = 52500.0 * $multCc;
                $cc = 37500.0 * $multCc;
                $cd = 22500.0 * $multCc;
                if ($this->hasResourcesFast($metalAmt, $crystalAmt, $deutAmt, $energy, $cm, $cc, $cd, 0.0)) {
                    $legal[56] = 1.0;
                    $readiness[56] = 1.0;
                    $affordable[56] = true;
                    $anyLegal = true;
                    $orion[56] = ['target' => 'upgrade_control_center'];
                } else {
                    $readiness[56] = $computeReadiness($cm, $cc, $cd);
                }
            }
        }

        // 57..59: War/ACS & ShipArchitect macro actions (v14)
        $acsActions = [];
        $shipArchitectAction = null;
        $slots = $this->getPlayerSlotsCached($player);
        $freeFleetSlots = max(0, $slots['fleet_max'] - $slots['fleet_used']);
        if (!$isMoon && !$hasEnergyEmergency && $totalCombatShips >= 20 && $freeFleetSlots >= 2) {
            if (!empty($orionMeta['in_active_war']) || !empty($orionMeta['open_acs_union_available'])) {
                $legal[57] = 1.0;
                $readiness[57] = 1.0;
                $affordable[57] = true;
                $anyLegal = true;
                $acsActions[57] = ['target' => 'launch_or_join_attack'];
            }
            if (!empty($orionMeta['ally_under_attack'])) {
                $legal[58] = 1.0;
                $readiness[58] = 1.0;
                $affordable[58] = true;
                $anyLegal = true;
                $acsActions[58] = ['target' => 'defend_ally'];
            }
        }
        $bp = $orionMeta['custom_blueprint'] ?? null;
        if (!$isMoon && !$hasEnergyEmergency && $bp !== null && $shipyardLevel >= 6 && $unitQueueCount < 3) {
            $cm = (float) $bp['metal'];
            $cc = (float) $bp['crystal'];
            $cd = (float) $bp['deut'];
            if (($cm + $cc + $cd) > 0.0 && $this->hasResourcesFast($metalAmt, $crystalAmt, $deutAmt, $energy, $cm, $cc, $cd, 0.0)) {
                $legal[59] = 1.0;
                $readiness[59] = 1.0;
                $affordable[59] = true;
                $anyLegal = true;
                $shipArchitectAction = ['target' => 'build_custom_ship', 'blueprint_id' => (int) $bp['id']];
            } elseif (($cm + $cc + $cd) > 0.0) {
                $readiness[59] = $computeReadiness($cm, $cc, $cd);
            }
        }

        // 47: save_resources (block only when a real energy emergency or a legally buildable overflow store exists)
        $storeIds = $this->getStoreObjectIds();
        $overflowWithoutQueuedStore = !$isMoon && (
            ($metalRatio >= 0.88 && !isset($queuedBuildingObjectIds[$storeIds['metal']]) && ($legal[5] ?? 0.0) >= 0.5)
            || ($crystalRatio >= 0.88 && !isset($queuedBuildingObjectIds[$storeIds['crystal']]) && ($legal[6] ?? 0.0) >= 0.5)
            || ($deutRatio >= 0.88 && !isset($queuedBuildingObjectIds[$storeIds['deut']]) && ($legal[7] ?? 0.0) >= 0.5)
        );
        // Saving is pointless while metal AND crystal storages are already full (production is wasted): block it
        // whenever any other legal action exists. PHP-side guard for now; to be learned by the AI in v12.
        $saturatedStorage = (bool) config('bots.save_overflow_guard', true)
            && $metalRatio >= 0.95 && $crystalRatio >= 0.95;
        if ((!$hasEnergyEmergency && !$overflowWithoutQueuedStore && !$saturatedStorage) || !$anyLegal) {
            $legal[47] = 1.0;
        }

        $bestSaveProg = 0.0;
        $bestSaveIdx = -1;
        $unreachableTargets = 0;
        foreach (self::SAVE_TARGET_BUCKETS as $targetIdx) {
            $rk = $readiness[$targetIdx] ?? 0.0;
            if ($rk >= 0.25 && $rk < 1.0 && $rk > $bestSaveProg) {
                $bestSaveProg = $rk;
                $bestSaveIdx = $targetIdx;
            }
            if (abs($rk - 0.05) < 1e-9) {
                $unreachableTargets++; // cost exceeds storage capacity: can never be saved for
            }
        }
        $readiness[47] = $bestSaveProg;

        $snapshot = [
            'legal' => $legal,
            'readiness' => $readiness,
            'affordable' => $affordable,
            'saveEligible' => $saveEligible,
            'bestSaveProg' => $bestSaveProg,
            'bestSaveIdx' => $bestSaveIdx,
            'unreachableTargets' => $unreachableTargets,
            'buildings' => $buildings,
            'researches' => $researches,
            'units' => $units,
            'lifeforms' => $lifeforms,
            'orion' => $orion,
            'acs' => $acsActions,
            'shipArchitect' => $shipArchitectAction,
            'lifeform' => $lifeformState,
            'metal' => $metalAmt,
            'crystal' => $crystalAmt,
            'deut' => $deutAmt,
            'metalCap' => $metalCap,
            'crystalCap' => $crystalCap,
            'deutCap' => $deutCap,
            'maxFields' => max(1, $rawMaxFields),
            'usedFields' => max(0, $usedFields),
            'unitQueueCount' => $unitQueueCount,
            'researchInProgress' => $researchInProgress,
            'hasCargoShips' => $currentCargos > 0,
            'hasEnergyEmergency' => $hasEnergyEmergency,
            'energy' => $effectiveEnergy,
            'buildingQueueFull' => $buildingQueueFull,
            'remainingFields' => $remainingFields,
            'queuedCount' => $queuedCount,
            'queuedBuildingObjectIds' => $queuedBuildingObjectIds,
            'econLvl' => $econLvl,
            'overflowWithoutQueuedStore' => $overflowWithoutQueuedStore,
            'probeCap' => $probeCap,
            'recyclerCap' => $recyclerCap,
            'pathfinderCap' => $pathfinderCap,
            'defenseCaps' => $defenseCaps,
            'totalCombatShips' => $totalCombatShips,
            'empireCombatShips' => $empireCombatShips,
            'planetCount' => $planetCount,
        ];

        self::$lastPlanetSnapshot = $snapshot;
        self::$lastPlanetSnapshotKey = $snapshotKey;

        return $snapshot;
    }

    private function computeCombatFleetCap(BotContext $context, float $econLvl, float $fleetAggression): int
    {
        if ($econLvl < 8.0) {
            return ($context->profile === BotTurnService::PROFILE_RAIDER || $context->subType === BotTurnService::SUBTYPE_OFFENSIVE) ? 15 : 0;
        }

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

        return max(15, (int) round($baseFleetCap * $profMult * $subMult * (0.7 + (0.6 * $fleetAggression))));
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

        $isRaidQuery = $this->isRaidContextQuery($raidContext);
        if (!$isRaidQuery && ($context->planetService->isMoon() || isset(self::$botHasRealStrategy[$context->botId]))) {
            $fastStartNs = hrtime(true);
            $fastState = $this->evaluatePlanetActionState($context, 0.5);
            $legalCount = 0;
            $onlyLegalIdx = -1;
            foreach ($fastState['legal'] as $bIdx => $isLegal) {
                if ($isLegal >= 0.5) {
                    $legalCount++;
                    $onlyLegalIdx = (int) $bIdx;
                    if ($legalCount > 1) {
                        break;
                    }
                }
            }
            if ($legalCount === 1 && $onlyLegalIdx >= 0 && $onlyLegalIdx < self::MACRO_ACTION_DIM) {
                $macroLogits = array_fill(0, self::MACRO_ACTION_DIM, -1000.0);
                $macroProbs = array_fill(0, self::MACRO_ACTION_DIM, 0.0);
                $macroLogits[$onlyLegalIdx] = 20.0;
                $macroProbs[$onlyLegalIdx] = 1.0;
                $fastLatUs = round((hrtime(true) - $fastStartNs) / 1000.0, 2);
                self::$turnInferenceCount++;
                self::$turnTotalLatencyUs += $fastLatUs;

                return [
                    'macro_probs' => $macroProbs,
                    'macro_logits' => $macroLogits,
                    'raid_score' => 0.0,
                    'batch_scale' => 0.5,
                    'strategy' => self::$lastStrategy,
                    'top_bucket_index' => $onlyLegalIdx,
                    'top_bucket' => self::MACRO_ACTIONS[$onlyLegalIdx],
                    'top_prob' => 1.0,
                    'latency_us' => $fastLatUs,
                ];
            }
        }

        $features = $this->extractFeatures($context, $raidContext);

        try {
            $startNs = hrtime(true);

            $effectiveDim = self::$loadedInputDim > 0 ? self::$loadedInputDim : self::FEATURE_DIM;
            $effectiveActionDim = self::$loadedActionDim > 0 ? self::$loadedActionDim : self::MACRO_ACTION_DIM;
            $effectiveStrategyDim = self::$loadedStrategyDim > 0 ? self::$loadedStrategyDim : self::LEGACY_STRATEGY_DIM;
            $projected = $this->projectFeaturesForDim($features, $effectiveDim);

            $inBuf = $ffi->new('float[' . $effectiveDim . ']');
            $outMacroBuf = $ffi->new('float[' . $effectiveActionDim . ']');
            $outRaidBuf = $ffi->new('float[1]');
            $outBatchBuf = $ffi->new('float[1]');
            $outStratBuf = $ffi->new('float[' . $effectiveStrategyDim . ']');

            for ($i = 0; $i < $effectiveDim; $i++) {
                $inBuf[$i] = $projected[$i] ?? 0.0;
            }

            // @phpstan-ignore-next-line
            $rc = (int) $ffi->bot_ai_predict_v5(
                $inBuf,
                $effectiveDim,
                $outMacroBuf,
                $effectiveActionDim,
                $outRaidBuf,
                $outBatchBuf,
                $outStratBuf,
                $effectiveStrategyDim
            );
            if ($rc !== 0) {
                if (!self::$unavailableLogged) {
                    self::$unavailableLogged = true;
                    Log::channel('bots')->warning("BOT_AI_FFI_PREDICT_RC={$rc} (in_dim={$effectiveDim}, act_dim={$effectiveActionDim})");
                }

                return null;
            }

            $latencyUs = (hrtime(true) - $startNs) / 1000.0;
            self::$turnInferenceCount++;
            self::$turnTotalLatencyUs += $latencyUs;

            // Enforce hard PHP-side legal masking on live macro queries so out-of-distribution raw logits can never leak past -1000.
            $hasLiveLegalMask = false;
            if (!$isRaidQuery) {
                for ($i = 0; $i < self::MACRO_ACTION_DIM; $i++) {
                    if (($features[self::BASE_FEATURE_DIM + $i] ?? 0.0) >= 0.5) {
                        $hasLiveLegalMask = true;
                        break;
                    }
                }
            }

            $macroLogits = [];
            $maxLogit = -INF;
            for ($i = 0; $i < self::MACRO_ACTION_DIM; $i++) {
                $isActionLegal = !$hasLiveLegalMask || (($features[self::BASE_FEATURE_DIM + $i] ?? 0.0) >= 0.5);
                $logit = ($i < $effectiveActionDim && $isActionLegal) ? (float) $outMacroBuf[$i] : -1000.0;
                if (!is_finite($logit)) {
                    $logit = ($i < $effectiveActionDim && $isActionLegal) ? 0.0 : -1000.0;
                }
                $macroLogits[$i] = $logit;
                if ($isActionLegal && $logit > $maxLogit) {
                    $maxLogit = $logit;
                }
            }
            if (!is_finite($maxLogit)) {
                $maxLogit = 0.0;
            }

            $macroProbs = [];
            $sumExp = 0.0;
            for ($i = 0; $i < self::MACRO_ACTION_DIM; $i++) {
                $isActionLegal = !$hasLiveLegalMask || (($features[self::BASE_FEATURE_DIM + $i] ?? 0.0) >= 0.5);
                $expVal = $isActionLegal ? exp($macroLogits[$i] - $maxLogit) : 0.0;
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
                'acs_appetite' => $effectiveStrategyDim >= 6 ? round($this->clamp((float) $outStratBuf[4], 0.0, 1.0), 4) : 0.5,
                'war_posture' => $effectiveStrategyDim >= 6 ? round($this->clamp((float) $outStratBuf[5], 0.0, 1.0), 4) : 0.5,
            ];
            $batchScaleVal = round($this->clamp((float) $outBatchBuf[0], 0.0, 1.0), 4);
            // Only macro queries update process-wide strategy/aux cache (raid queries zero [72..167] and would poison macro strategy)
            if (!$isRaidQuery) {
                self::$lastStrategy = $strategy;
                self::$botHasRealStrategy[$context->botId] = true;
                self::$lastAux = [
                    'batch_scale' => $batchScaleVal,
                    'strategy' => $strategy,
                ];
            }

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
        // Keep exact 1:1 snapshot & combat cap parity with extractFeatures() (deterministic 0.5 baseline)
        $state = $this->evaluatePlanetActionState($context, 0.5);

        $hasEnergyEmergency = $state['hasEnergyEmergency'];
        $energy = $state['energy'];
        $econLvl = $state['econLvl'];
        $combatFleetCap = $this->computeCombatFleetCap($context, $econLvl, 0.5);
        $empireCombatCap = max(30, $combatFleetCap * min(5, max(2, $state['planetCount'])));
        $combatCapped = $state['totalCombatShips'] >= $combatFleetCap || $state['empireCombatShips'] >= $empireCombatCap;
        $probeCap = $state['probeCap'];
        $recyclerCap = $state['recyclerCap'];
        $pathfinderCap = $state['pathfinderCap'];
        $defenseCaps = $state['defenseCaps'];

        // Naturally returns false on v9 (168D) since unaffordable logits are masked to -1000 in-graph;
        // still guards legacy 72D blind models and unit tests against cheap filler unit drain.
        $savingForTopTarget = !$hasEnergyEmergency
            && $this->shouldSaveForTopTarget(
                $orderedBuckets,
                $probs,
                $state['affordable'],
                $state['saveEligible']
            );

        $actions = [];
        foreach ($orderedBuckets as $bucketIdx) {
            $prob = (float) ($probs[$bucketIdx] ?? 0.0);
            $bucketName = self::MACRO_ACTIONS[$bucketIdx] ?? 'unknown';

            if (isset($state['buildings'][$bucketIdx])) {
                $bld = $state['buildings'][$bucketIdx];
                $machineName = $bld['name'];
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

                if ($bld['isEnergyRescue']) {
                    $score = 2000.0 + round($prob * 500.0, 4);
                    $payload['reason'] = 'ENERGY_DEFICIT_AUTONOMOUS';
                } elseif ($bld['isStorageOverflow']) {
                    $score = 1400.0 + round($prob * 200.0, 4);
                    $payload['reason'] = 'STORAGE_OVERFLOW_AUTONOMOUS';
                }

                $actions[] = new BotAction('build_building', $machineName, $bld['targetLevel'], $score, $payload);
            } elseif (isset($state['researches'][$bucketIdx])) {
                $res = $state['researches'][$bucketIdx];
                $actions[] = new BotAction(
                    'launch_research',
                    $res['name'],
                    $res['targetLevel'],
                    $prob <= 0.0001 ? 0.0005 : round($prob * 1000.0, 4),
                    [
                        'source' => self::DECISION_SOURCE,
                        'ai_prob' => round($prob, 4),
                        'ai_bucket' => $bucketName,
                    ]
                );
            } elseif (isset($state['units'][$bucketIdx])) {
                $u = $state['units'][$bucketIdx];
                $unitName = $u['name'];
                if ($u['isCombat'] && $combatCapped) {
                    continue;
                }
                if ($savingForTopTarget && $unitName !== 'solar_satellite') {
                    continue;
                }

                $unitTotal = $u['unitTotal'];
                $maxBuild = $u['maxBuild'];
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
            } elseif (isset($state['lifeforms'][$bucketIdx])) {
                $lf = $state['lifeforms'][$bucketIdx];
                $actions[] = new BotAction(
                    'lifeform',
                    $lf['target'],
                    1,
                    $prob <= 0.0001 ? 0.0004 : round($prob * 1000.0, 4),
                    [
                        'source' => self::DECISION_SOURCE,
                        'ai_prob' => round($prob, 4),
                        'ai_bucket' => $bucketName,
                        'lf_roi' => round($lf['roi'], 4),
                    ]
                );
            } elseif (isset($state['orion'][$bucketIdx])) {
                $or = $state['orion'][$bucketIdx];
                $actions[] = new BotAction(
                    'orion',
                    $or['target'],
                    1,
                    $prob <= 0.0001 ? 0.0003 : round($prob * 1000.0, 4),
                    [
                        'source' => self::DECISION_SOURCE,
                        'ai_prob' => round($prob, 4),
                        'ai_bucket' => $bucketName,
                    ]
                );
            } elseif (isset($state['acs'][$bucketIdx])) {
                $acs = $state['acs'][$bucketIdx];
                $actions[] = new BotAction(
                    'acs',
                    $acs['target'],
                    1,
                    $prob <= 0.0001 ? 0.0003 : round($prob * 1000.0, 4),
                    [
                        'source' => self::DECISION_SOURCE,
                        'ai_prob' => round($prob, 4),
                        'ai_bucket' => $bucketName,
                    ]
                );
            } elseif ($bucketIdx === 59 && !empty($state['shipArchitect'])) {
                $sa = $state['shipArchitect'];
                $actions[] = new BotAction(
                    'ship_architect',
                    $sa['target'],
                    max(1, (int) round(1 + ($batchScale * 4))),
                    $prob <= 0.0001 ? 0.0003 : round($prob * 1000.0, 4),
                    [
                        'source' => self::DECISION_SOURCE,
                        'ai_prob' => round($prob, 4),
                        'ai_bucket' => $bucketName,
                        'blueprint_id' => (int) $sa['blueprint_id'],
                    ]
                );
            } elseif ($bucketIdx === 47) {
                if (($state['legal'][47] ?? 0.0) < 0.5) {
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
                        'save_target' => $state['bestSaveIdx'] >= 0 ? (int) $state['bestSaveIdx'] : null, // macro bucket index (ml/bot_ai_schema.json)
                        'save_progress' => round((float) $state['bestSaveProg'], 3),
                        'unreachable_targets' => (int) $state['unreachableTargets'],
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
            // Save-audit telemetry (Phase 5B prerequisite): is the "save" forced, waiting for a target, or idle with full stock?
            'is_moon' => $context->planetService->isMoon(),
            'saving_for_top_target' => (bool) ($chosenAction->payload['saving_for_top_target'] ?? false),
            // Best refused target while saving: macro bucket index, stock/cost progress (0.05 = cost above storage), unreachable count
            'save_target' => $chosenAction->payload['save_target'] ?? null,
            'save_progress' => $chosenAction->payload['save_progress'] ?? null,
            'unreachable_targets' => $chosenAction->payload['unreachable_targets'] ?? null,
            'fill' => [
                'm' => round($context->getMetal() / max(1.0, $context->getMetalStorage()), 3),
                'c' => round($context->getCrystal() / max(1.0, $context->getCrystalStorage()), 3),
                'd' => round($context->getDeuterium() / max(1.0, $context->getDeuteriumStorage()), 3),
            ],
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
                $baseCdef = 'uint32_t bot_ai_abi_version(void);
                    int32_t bot_ai_is_loaded(void);
                    size_t bot_ai_input_dim(void);
                    int32_t bot_ai_init(const char* model_path);
                    int32_t bot_ai_predict(const float* features, size_t features_len, float* out_macro, size_t macro_len, float* out_raid_score);
                    int32_t bot_ai_predict_v4(const float* features, size_t features_len, float* out_macro, size_t macro_len, float* out_raid_score, float* out_batch_scale, float* out_strategy, size_t strategy_len);
                    int32_t bot_ai_predict_v5(const float* features, size_t features_len, float* out_macro_logits, size_t macro_len, float* out_raid_score, float* out_batch_scale, float* out_strategy, size_t strategy_len);';
                try {
                    self::$sharedFfi = FFI::cdef("size_t bot_ai_action_dim(void);\nsize_t bot_ai_strategy_dim(void);\n" . $baseCdef, $libPath);
                    self::$hasActionDimSymbol = true;
                    self::$hasStrategyDimSymbol = true;
                } catch (Throwable) {
                    try {
                        self::$sharedFfi = FFI::cdef("size_t bot_ai_action_dim(void);\n" . $baseCdef, $libPath);
                        self::$hasActionDimSymbol = true;
                        self::$hasStrategyDimSymbol = false;
                    } catch (Throwable) {
                        self::$sharedFfi = FFI::cdef($baseCdef, $libPath);
                        self::$hasActionDimSymbol = false;
                        self::$hasStrategyDimSymbol = false;
                    }
                }

                // @phpstan-ignore-next-line
                self::$loadedAbiVersion = (int) self::$sharedFfi->bot_ai_abi_version();
                if (self::$loadedAbiVersion < self::MIN_ABI_VERSION) {
                    Log::channel('bots')->warning('BOT_AI_FFI_ABI_UNSUPPORTED: ' . self::$loadedAbiVersion);
                    self::$sharedFfi = null;

                    return false;
                }
            }

            $mtime = (int) (@filemtime($modelPath) ?: 0);
            $size = (int) (@filesize($modelPath) ?: 0);
            $needsInit = self::$initializedModelPath !== $modelPath
                || self::$initializedModelMtime !== $mtime
                || self::$initializedModelSize !== $size;

            if ($needsInit) {
                // @phpstan-ignore-next-line
                $rc = (int) self::$sharedFfi->bot_ai_init($modelPath);
                if ($rc !== 0) {
                    if (!self::$unavailableLogged) {
                        self::$unavailableLogged = true;
                        Log::channel('bots')->warning("BOT_AI_FFI_INIT_RC={$rc} path={$modelPath}");
                    }

                    return false;
                }
                // @phpstan-ignore-next-line
                $detectedDim = (int) self::$sharedFfi->bot_ai_input_dim();
                $detectedActionDim = self::$hasActionDimSymbol
                    // @phpstan-ignore-next-line
                    ? (int) self::$sharedFfi->bot_ai_action_dim()
                    : match ($detectedDim) {
                        self::LEGACY_BASE_FEATURE_DIM, self::LEGACY_FEATURE_DIM => self::LEGACY_MACRO_ACTION_DIM,
                        self::V10_FEATURE_DIM => self::V10_MACRO_ACTION_DIM,
                        self::V11_FEATURE_DIM => self::V11_MACRO_ACTION_DIM,
                        self::V12_FEATURE_DIM => self::V12_MACRO_ACTION_DIM,
                        default => self::MACRO_ACTION_DIM,
                    };
                $detectedStrategyDim = self::$hasStrategyDimSymbol
                    // @phpstan-ignore-next-line
                    ? (int) self::$sharedFfi->bot_ai_strategy_dim()
                    : ($detectedDim >= self::FEATURE_DIM ? self::STRATEGY_DIM : self::LEGACY_STRATEGY_DIM);
                if (!in_array($detectedStrategyDim, [self::LEGACY_STRATEGY_DIM, self::STRATEGY_DIM], true)) {
                    $detectedStrategyDim = self::LEGACY_STRATEGY_DIM;
                }

                $validLayouts = [
                    self::LEGACY_BASE_FEATURE_DIM => self::LEGACY_MACRO_ACTION_DIM,
                    self::LEGACY_FEATURE_DIM => self::LEGACY_MACRO_ACTION_DIM,
                    self::V10_FEATURE_DIM => self::V10_MACRO_ACTION_DIM,
                    self::V11_FEATURE_DIM => self::V11_MACRO_ACTION_DIM,
                    self::V12_FEATURE_DIM => self::V12_MACRO_ACTION_DIM,
                    self::FEATURE_DIM => self::MACRO_ACTION_DIM,
                ];
                if (!isset($validLayouts[$detectedDim]) || $validLayouts[$detectedDim] !== $detectedActionDim) {
                    if (!self::$unavailableLogged) {
                        self::$unavailableLogged = true;
                        Log::channel('bots')->warning("BOT_AI_FFI_LAYOUT_MISMATCH: in_dim={$detectedDim}, act_dim={$detectedActionDim}");
                    }

                    return false;
                }

                self::$initializedModelPath = $modelPath;
                self::$initializedModelMtime = $mtime;
                self::$initializedModelSize = $size;
                self::$loadedInputDim = $detectedDim;
                self::$loadedActionDim = $detectedActionDim;
                self::$loadedStrategyDim = $detectedStrategyDim;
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
     * @param array<int, bool> $affordable
     * @param array<int, bool> $saveEligible
     */
    private function shouldSaveForTopTarget(
        array $orderedBuckets,
        array $probs,
        array $affordable,
        array $saveEligible,
    ): bool {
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

            if (isset(self::BUILDING_BUCKETS[$bucketIdx]) || isset(self::RESEARCH_BUCKETS[$bucketIdx])) {
                if (!empty($affordable[$bucketIdx])) {
                    return false;
                }
                if (!empty($saveEligible[$bucketIdx])) {
                    return true;
                }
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
        Planet $planetModel,
        int $freeFields,
        int $remainingFields,
        int $queuedCount,
        array $queuedBuildingObjectIds,
        bool $hasEnergyEmergency,
        float $econLvl,
        float $energy,
        float $metalRatio,
        float $crystalRatio,
        float $deutRatio,
        int $moonCount = 0,
    ): bool {
        $isMoon = $planet->isMoon();
        $moonOnlyBuildings = ['lunar_base', 'sensor_phalanx', 'jump_gate'];
        if (!$isMoon && in_array($machineName, $moonOnlyBuildings, true)) {
            return false;
        }
        if ($isMoon) {
            if (!in_array($machineName, ['lunar_base', 'robot_factory', 'shipyard', 'sensor_phalanx', 'jump_gate'], true)) {
                return false;
            }
            // Hard Moon Anti-Deadlock Invariant: when <= 1 field remains, ONLY lunar_base (+2 net fields) is legal.
            if ($machineName !== 'lunar_base' && $remainingFields <= 1) {
                return false;
            }
            $curLvl = (int) ($planetModel->{$machineName} ?? 0);
            if ($machineName === 'lunar_base' && $curLvl >= 15) {
                return false;
            }
            if ($machineName === 'sensor_phalanx' && $curLvl >= 12) {
                return false;
            }
            if ($machineName === 'jump_gate' && ($moonCount < 2 || $curLvl >= 1)) {
                return false;
            }
            if (in_array($machineName, ['robot_factory', 'shipyard'], true) && $curLvl >= 12) {
                return false;
            }
        }

        $meta = self::$actionMetaCache[$machineName] ?? null;
        $consumesPlanetField = $meta !== null
            ? $meta['consumesPlanetField']
            : ObjectService::getObjectByMachineName($machineName)->consumesPlanetField;
        // Always keep at least 1 field free on non-moons so terraformer stays queueable.
        $reserveOneForTerraformer = !$isMoon && $machineName !== 'terraformer' && $remainingFields <= 1;
        $hasFreeField = !$consumesPlanetField || (!$reserveOneForTerraformer && $remainingFields > 0);
        if ($freeFields <= 0 || !$hasFreeField) {
            return false;
        }

        $deutLevel = (int) ($planetModel->deuterium_synthesizer ?? 0);
        $robotLevel = (int) ($planetModel->robot_factory ?? 0);
        $nanoLevel = (int) ($planetModel->nano_factory ?? 0);
        $fusionLevel = (int) ($planetModel->fusion_plant ?? 0);

        // Preventive anti-deadlock guard: never let a planet consume its final <= 4 fields
        // without unlocking nano_factory >= 1 (prerequisite for Terraformer).
        if (!$isMoon && $remainingFields <= 4 && $nanoLevel < 1) {
            $isNanoPrereq = ($machineName === 'robot_factory' && $robotLevel < 10)
                || $machineName === 'nano_factory'
                || $machineName === 'terraformer'
                || ($hasEnergyEmergency && in_array($machineName, ['solar_plant', 'fusion_plant'], true));
            if (!$isNanoPrereq) {
                return false;
            }
        }

        if (in_array($machineName, ['metal_mine', 'crystal_mine', 'deuterium_synthesizer'], true)) {
            if ($hasEnergyEmergency) {
                return false;
            }
            if ($queuedCount > 0 && $energy < 50) {
                return false;
            }
            $curLvl = (int) ($planetModel->{$machineName} ?? 0);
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
            $objectId = $meta !== null ? $meta['id'] : ObjectService::getObjectByMachineName($machineName)->id;
            if (isset($queuedBuildingObjectIds[$objectId])) {
                return false;
            }
            $curLvl = (int) ($planetModel->{$machineName} ?? 0);
            $ratio = match ($machineName) {
                'metal_store' => $metalRatio,
                'crystal_store' => $crystalRatio,
                default => $deutRatio,
            };
            $storageCap = self::getStorageLevelCap($econLvl);
            // Allow upgrading crystal/deuterium storage above normal cap/fill ratio when
            // the planet is near full and the next Terraformer exceeds current storage capacity.
            $neededForTerraformer = false;
            if (
                !$isMoon
                && $remainingFields >= 2
                && $freeFields <= 10
                && $nanoLevel >= 1
                && $context->getResearchLevel('energy_technology') >= 12
                && in_array($machineName, ['crystal_store', 'deuterium_store'], true)
                && $curLvl < 26
            ) {
                $nextTerraLvl = (int) ($planetModel->terraformer ?? 0) + 1;
                [, $terraC, $terraD] = $this->computeActionPriceFast('terraformer', $nextTerraLvl);
                $neededForTerraformer = ($machineName === 'crystal_store' && $terraC > $context->getCrystalStorage())
                    || ($machineName === 'deuterium_store' && $terraD > $context->getDeuteriumStorage());
            }
            if (!$neededForTerraformer) {
                if ($curLvl >= $storageCap) {
                    return false;
                }
                if ($curLvl >= 1 && $ratio < 0.72) {
                    return false;
                }
                if (!$isMoon && $remainingFields <= 3 && $curLvl >= 10 && $ratio < 0.92) {
                    return false;
                }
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

        return $this->areRequirementsMetFast($machineName, $planetModel, $context, $planet);
    }

    /**
     * Tiered storage level ceiling matched 1:1 with ml/ogame_sim.py and ml/ogame_vec_env.py.
     * Unlocks late-game mines (lvl 40-52) instead of deadlocking at store lvl 15 (110.9M).
     */
    public static function getStorageLevelCap(float $econLvl): int
    {
        return match (true) {
            $econLvl >= 42.0 => 26,
            $econLvl >= 34.0 => 22,
            $econLvl >= 26.0 => 18,
            $econLvl >= 18.0 => 14,
            default => 11,
        };
    }

    /**
     * Losslessly project a canonical 194D feature vector down to legacy/transitional ONNX input layouts (72/168/184/194).
     *
     * @param array<int, float> $features
     * @return array<int, float>
     */
    private function projectFeaturesForDim(array $features, int $targetDim): array
    {
        if ($targetDim === self::FEATURE_DIM) {
            return $features;
        }
        if ($targetDim === self::LEGACY_BASE_FEATURE_DIM) {
            return array_slice($features, 0, self::LEGACY_BASE_FEATURE_DIM);
        }
        if ($targetDim === self::LEGACY_FEATURE_DIM) {
            return [
                ...array_slice($features, 0, self::LEGACY_BASE_FEATURE_DIM),
                ...array_slice($features, self::BASE_FEATURE_DIM, self::LEGACY_MACRO_ACTION_DIM),
                ...array_slice($features, self::BASE_FEATURE_DIM + self::MACRO_ACTION_DIM, self::LEGACY_MACRO_ACTION_DIM),
            ];
        }
        if ($targetDim === self::V10_FEATURE_DIM) {
            return [
                ...array_slice($features, 0, self::V10_BASE_FEATURE_DIM),
                ...array_slice($features, self::BASE_FEATURE_DIM, self::V10_MACRO_ACTION_DIM),
                ...array_slice($features, self::BASE_FEATURE_DIM + self::MACRO_ACTION_DIM, self::V10_MACRO_ACTION_DIM),
            ];
        }
        if ($targetDim === self::V11_FEATURE_DIM) {
            return [
                ...array_slice($features, 0, self::V11_BASE_FEATURE_DIM),
                ...array_slice($features, self::BASE_FEATURE_DIM, self::V11_MACRO_ACTION_DIM),
                ...array_slice($features, self::BASE_FEATURE_DIM + self::MACRO_ACTION_DIM, self::V11_MACRO_ACTION_DIM),
            ];
        }
        if ($targetDim === self::V12_FEATURE_DIM) {
            return [
                ...array_slice($features, 0, self::V12_BASE_FEATURE_DIM),
                ...array_slice($features, self::BASE_FEATURE_DIM, self::V12_MACRO_ACTION_DIM),
                ...array_slice($features, self::BASE_FEATURE_DIM + self::MACRO_ACTION_DIM, self::V12_MACRO_ACTION_DIM),
            ];
        }

        return array_slice($features, 0, $targetDim);
    }

    private function clamp(float $value, float $min, float $max): float
    {
        return max($min, min($max, $value));
    }
}

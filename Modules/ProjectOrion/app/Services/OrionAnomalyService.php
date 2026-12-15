<?php

namespace Modules\ProjectOrion\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\GalacticEvents\Services\GalaxyAnomalyService;
use Modules\ProjectOrion\Models\OrionAnomaly;
use Modules\ProjectOrion\Models\OrionGroup;
use OGame\Enums\DarkMatterTransactionType;
use OGame\Enums\LifeformType;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameMissions\BattleEngine\Models\AttackerFleet;
use OGame\GameMissions\BattleEngine\Models\BattleResult;
use OGame\GameMissions\BattleEngine\Models\DefenderFleet;
use OGame\GameMissions\BattleEngine\PhpBattleEngine;
use OGame\GameMissions\BattleEngine\RustBattleEngine;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\CharacterClassService;
use OGame\Services\DarkMatterService;
use OGame\Services\LifeformService;
use OGame\Services\NPCPlanetService;
use OGame\Services\NPCPlayerService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use RuntimeException;
use Throwable;

class OrionAnomalyService
{
    /**
     * Per-request cache of Orion anomalies per galaxy/system.
     *
     * @var array<string, Collection<int, OrionAnomaly>>
     */
    private static array $systemAnomaliesCache = [];

    public function __construct(
        private LithiumService $lithiumService,
        private ControlCenterService $controlCenterService,
        private OrionGroupService $groupService,
        private SettingsService $settingsService,
        private PlayerServiceFactory $playerServiceFactory,
        private PlanetServiceFactory $planetServiceFactory,
        private DarkMatterService $darkMatterService,
        private LifeformService $lifeformService,
        private CharacterClassService $characterClassService
    ) {
    }

    /**
     * Clear per-request static caches (called by OctaneResetStateListener).
     */
    public static function clearCache(): void
    {
        self::$systemAnomaliesCache = [];
    }

    /**
     * Calculate Lithium scan cost for an anomaly level (reduced by Lithium Efficiency Matrix & Artifact Collector).
     */
    public function getScanLithiumCost(int $userId, int $level): int
    {
        $base = (int) config('projectorion.anomalies.scan_base_lithium', 50);
        $perLevel = (int) config('projectorion.anomalies.scan_per_level_lithium', 25);
        $raw = $base + ($perLevel * max(1, $level));
        $matrixReduction = $this->controlCenterService->getBuildingBonus($userId, 'lithium_efficiency_matrix');
        $scanReduction = $this->controlCenterService->getBuildingBonus($userId, 'artifact_collector');
        $totalReduction = min(0.65, $matrixReduction + $scanReduction);

        return max(1, (int) floor($raw * (1.0 - $totalReduction)));
    }

    /**
     * Calculate Lithium claim cost for an anomaly level (reduced by Lithium Efficiency Matrix).
     */
    public function getClaimLithiumCost(int $userId, int $level): int
    {
        $base = (int) config('projectorion.anomalies.claim_base_lithium', 30);
        $perLevel = (int) config('projectorion.anomalies.claim_per_level_lithium', 15);
        $raw = $base + ($perLevel * max(1, $level));
        $reduction = $this->controlCenterService->getBuildingBonus($userId, 'lithium_efficiency_matrix');

        return max(1, (int) floor($raw * (1.0 - $reduction)));
    }

    /**
     * Calculate wave engagement duration in seconds.
     */
    public function getWaveDurationSeconds(int $userId): int
    {
        $base = (int) config('projectorion.anomalies.wave_travel_base_seconds', 30);
        $min = (int) config('projectorion.anomalies.wave_travel_min_seconds', 5);
        $scannerRangeLevel = $this->controlCenterService->getBuildingLevel($userId, 'scanner_range_enhancer');

        return max($min, $base - min(20, $scannerRangeLevel));
    }

    /**
     * Determine difficulty star rating (1..5 stars) for an anomaly.
     */
    public function calculateStarRating(int $level, int $maxLevel, int $totalWaves): int
    {
        $ratio = $maxLevel > 0 ? ($level / $maxLevel) : 1.0;
        $score = (int) round(($ratio * 3.0) + ($totalWaves * 0.45));

        return max(1, min(5, $score));
    }

    /**
     * Determine whether an archetype is 'combat' or 'delivery'.
     */
    public function getMissionType(string $archetype): string
    {
        $map = config('projectorion.anomalies.mission_archetypes', []);
        if (isset($map[$archetype]['type'])) {
            return (string) $map[$archetype]['type'];
        }

        return in_array($archetype, ['supply_convoy', 'deep_space_resupply', 'cargo_convoy'], true)
            ? 'delivery'
            : 'combat';
    }

    /**
     * Scan deep space using Lithium to reveal a new wave-based PvE or 2x PvP anomaly.
     */
    public function scanAnomaly(
        PlayerService $player,
        PlanetService $planet,
        string $mode = OrionAnomaly::MODE_PVE,
        int|null $requestedLevel = null,
        int|null $rangeSystems = null,
        string|null $missionType = 'combat'
    ): OrionAnomaly {
        $maxIasLevel = $this->controlCenterService->getMaxIasLevel($player);
        if ($maxIasLevel < 1) {
            throw new RuntimeException(__('projectorion::t_orion.errors.ias_required'));
        }

        if ($mode === 'random') {
            $mode = random_int(0, 1) === 1 ? OrionAnomaly::MODE_PVP : OrionAnomaly::MODE_PVE;
        } elseif (!in_array($mode, [OrionAnomaly::MODE_PVE, OrionAnomaly::MODE_PVP], true)) {
            $mode = OrionAnomaly::MODE_PVE;
        }

        $userId = $player->getId();
        $level = $requestedLevel !== null ? max(1, min($maxIasLevel, $requestedLevel)) : $maxIasLevel;

        $activeCap = $this->controlCenterService->getAnomalyDiscoveryLimit($userId);
        $activeCount = OrionAnomaly::where('user_id', $userId)
            ->whereIn('status', [OrionAnomaly::STATUS_DISCOVERED, OrionAnomaly::STATUS_IN_PROGRESS, OrionAnomaly::STATUS_COMPLETED])
            ->where('expires_at', '>', Date::now())
            ->count();
        if ($activeCount >= $activeCap) {
            throw new RuntimeException(__('projectorion::t_orion.errors.anomaly_cap_reached'));
        }

        $scanCost = $this->getScanLithiumCost($userId, $level);
        if (!$this->lithiumService->spendLithium($userId, (float) $scanCost)) {
            throw new RuntimeException(__('projectorion::t_orion.errors.not_enough_lithium'));
        }

        return $this->createAnomalyRecord(
            $player,
            $planet,
            $mode,
            $level,
            $maxIasLevel,
            $scanCost,
            $rangeSystems,
            $missionType
        );
    }

    /**
     * Scan a batch of candidate anomalies (up to Max Scan Results) for one Lithium scan cost.
     *
     * @return Collection<int, OrionAnomaly>
     */
    public function scanAnomalyBatch(
        PlayerService $player,
        PlanetService $planet,
        string $mode = 'random',
        int|null $requestedLevel = null,
        int|null $rangeSystems = 50,
        string|null $missionType = 'any'
    ): Collection {
        $maxIasLevel = $this->controlCenterService->getMaxIasLevel($player);
        if ($maxIasLevel < 1) {
            throw new RuntimeException(__('projectorion::t_orion.errors.ias_required'));
        }

        $userId = $player->getId();
        $level = $requestedLevel !== null ? max(1, min($maxIasLevel, $requestedLevel)) : $maxIasLevel;

        $activeCap = $this->controlCenterService->getAnomalyDiscoveryLimit($userId);
        $activeCount = OrionAnomaly::where('user_id', $userId)
            ->whereIn('status', [OrionAnomaly::STATUS_IN_PROGRESS, OrionAnomaly::STATUS_COMPLETED])
            ->where('expires_at', '>', Date::now())
            ->count();
        if ($activeCount >= $activeCap) {
            throw new RuntimeException(__('projectorion::t_orion.errors.anomaly_cap_reached'));
        }

        $scanCost = $this->getScanLithiumCost($userId, $level);
        if (!$this->lithiumService->spendLithium($userId, (float) $scanCost)) {
            throw new RuntimeException(__('projectorion::t_orion.errors.not_enough_lithium'));
        }

        // Replace un-researched candidate scan results from earlier scans so Scanner stays tidy.
        OrionAnomaly::where('user_id', $userId)
            ->where('status', OrionAnomaly::STATUS_DISCOVERED)
            ->delete();

        $maxResults = $this->controlCenterService->getMaxScanResults($userId);
        $countToCreate = max(1, $maxResults);

        $created = new Collection();
        for ($i = 0; $i < $countToCreate; $i++) {
            $chosenMode = $mode;
            if ($chosenMode === 'random') {
                $chosenMode = ($i % 2 === 1) ? OrionAnomaly::MODE_PVP : OrionAnomaly::MODE_PVE;
            } elseif (!in_array($chosenMode, [OrionAnomaly::MODE_PVE, OrionAnomaly::MODE_PVP], true)) {
                $chosenMode = OrionAnomaly::MODE_PVE;
            }

            $chosenType = $missionType;
            if ($chosenType === 'any' || $chosenType === null) {
                $chosenType = ($i === 1) ? 'delivery' : 'combat';
            }

            $candidateLevel = max(1, min($maxIasLevel, $level - ($i === 0 ? 0 : random_int(0, min(2, $level - 1)))));
            $created->push($this->createAnomalyRecord(
                $player,
                $planet,
                $chosenMode,
                $candidateLevel,
                $maxIasLevel,
                $i === 0 ? $scanCost : 0,
                $rangeSystems,
                $chosenType
            ));
        }

        return $created;
    }

    /**
     * Persist a generated Orion anomaly record with coordinates in position 1..15.
     */
    private function createAnomalyRecord(
        PlayerService $player,
        PlanetService $planet,
        string $mode,
        int $level,
        int $maxIasLevel,
        int $scanCost,
        int|null $rangeSystems,
        string|null $missionType
    ): OrionAnomaly {
        $userId = $player->getId();
        $coords = $planet->getPlanetCoordinates();
        $allowedRanges = (array) config('projectorion.anomalies.scan_range_tiers', [10, 50, 150]);
        $effectiveRange = ($rangeSystems !== null && in_array($rangeSystems, $allowedRanges, true))
            ? $rangeSystems
            : (8 + min(25, $this->controlCenterService->getBuildingLevel($userId, 'scanner_range_enhancer')));

        $system = max(1, min(499, $coords->system + random_int(-$effectiveRange, $effectiveRange)));
        $galaxy = $coords->galaxy;
        $position = random_int(1, 15);

        // Check GalacticEvents synergy in the target system without affecting normal expeditions
        $synergyBonus = 0.0;
        if (app()->bound(GalaxyAnomalyService::class)) {
            $galacticAnomalies = app(GalaxyAnomalyService::class)->getAnomaliesForSystem($galaxy, $system);
            if ($galacticAnomalies->isNotEmpty()) {
                $synergyBonus = (float) config('projectorion.anomalies.galactic_event_synergy_bonus', 0.15);
            }
        }

        $archetype = $this->pickArchetype($missionType);
        $resolvedMissionType = $this->getMissionType($archetype);
        $waves = $this->generateWaves($level, $archetype);
        $stars = $this->calculateStarRating($level, $maxIasLevel, count($waves));
        $rewards = $this->generateRewards(
            $player,
            $level,
            $mode,
            $synergyBonus,
            count($waves),
            $resolvedMissionType,
            $stars
        );
        $claimCost = $this->getClaimLithiumCost($userId, $level);
        $ttlHours = (int) config('projectorion.anomalies.anomaly_ttl_hours', 12);

        $anomaly = OrionAnomaly::create([
            'user_id' => $userId,
            'group_id' => $this->groupService->getActiveGroupForUser($userId)?->id,
            'galaxy' => $galaxy,
            'system' => $system,
            'position' => $position,
            'level' => $level,
            'mode' => $mode,
            'mission_archetype' => $archetype,
            'total_waves' => count($waves),
            'current_wave' => 1,
            'status' => OrionAnomaly::STATUS_DISCOVERED,
            'waves_payload' => $waves,
            'rewards_payload' => $rewards,
            'scan_lithium_cost' => (float) $scanCost,
            'claim_lithium_cost' => (float) $claimCost,
            'expires_at' => Date::now()->addHours($ttlHours),
        ]);

        self::clearCache();

        return $anomaly;
    }

    /**
     * Pick an archetype matching 'combat', 'delivery', or 'any'.
     */
    private function pickArchetype(string|null $missionType): string
    {
        $combatPool = ['pirate_skirmish', 'rogue_armada', 'alien_dreadnought'];
        $deliveryPool = ['supply_convoy', 'deep_space_resupply'];

        if ($missionType === 'delivery') {
            return $deliveryPool[array_rand($deliveryPool)];
        }

        if ($missionType === 'any') {
            $pool = array_merge($combatPool, $deliveryPool);

            return $pool[array_rand($pool)];
        }

        return $combatPool[array_rand($combatPool)];
    }

    /**
     * Launch a fleet wave against an Orion anomaly (solo or with active Orion Group).
     *
     * @param array<string, mixed> $ships
     */
    public function launchWave(
        PlayerService $player,
        PlanetService $planet,
        int $anomalyId,
        array $ships,
        bool $useGroup = false
    ): OrionAnomaly {
        if (!$planet->isPlanet()) {
            throw new RuntimeException(__('projectorion::t_orion.errors.planet_only'));
        }

        $cleanShips = $this->groupService->normalizeShipMap($ships);
        if (empty($cleanShips)) {
            throw new RuntimeException(__('projectorion::t_orion.errors.no_ships_selected'));
        }

        $userId = $player->getId();
        $duration = $this->getWaveDurationSeconds($userId);

        return DB::transaction(function () use ($anomalyId, $userId, $planet, $cleanShips, $useGroup, $duration): OrionAnomaly {
            /** @var OrionAnomaly|null $anomaly */
            $anomaly = OrionAnomaly::where('id', $anomalyId)->lockForUpdate()->first();
            if ($anomaly === null) {
                throw new RuntimeException(__('projectorion::t_orion.errors.anomaly_not_found'));
            }

            if ($anomaly->expires_at->isPast()) {
                $anomaly->status = OrionAnomaly::STATUS_EXPIRED;
                $anomaly->save();
                throw new RuntimeException(__('projectorion::t_orion.errors.anomaly_expired'));
            }

            if (!$this->canUserAccessAnomaly($userId, $anomaly)) {
                throw new RuntimeException(__('projectorion::t_orion.errors.anomaly_not_owned'));
            }

            if (!in_array($anomaly->status, [OrionAnomaly::STATUS_DISCOVERED, OrionAnomaly::STATUS_IN_PROGRESS], true) || $anomaly->wave_resolves_at !== null) {
                throw new RuntimeException(__('projectorion::t_orion.errors.anomaly_not_ready'));
            }

            $isDelivery = $this->getMissionType($anomaly->mission_archetype) === 'delivery';
            if ($isDelivery) {
                $cargoCount = (int) ($cleanShips['small_cargo'] ?? 0) + (int) ($cleanShips['large_cargo'] ?? 0);
                if ($cargoCount <= 0) {
                    throw new RuntimeException(__('projectorion::t_orion.anomalies.delivery_cargo_hint'));
                }
            }

            foreach ($cleanShips as $machineName => $amount) {
                if ($planet->getObjectAmount($machineName) < $amount) {
                    throw new RuntimeException(__('projectorion::t_orion.errors.not_enough_ships'));
                }
            }

            foreach ($cleanShips as $machineName => $amount) {
                $planet->removeUnit($machineName, $amount, false);
            }
            $planet->save();

            if ($useGroup) {
                $activeGroup = $this->groupService->getActiveGroupForUser($userId);
                if ($activeGroup !== null) {
                    $anomaly->group_id = $activeGroup->id;
                }
            }

            $anomaly->active_fleet_ships = $cleanShips;
            $anomaly->active_planet_id = $planet->getPlanetId();
            $anomaly->active_user_id = $userId;
            $anomaly->status = OrionAnomaly::STATUS_IN_PROGRESS;
            $anomaly->wave_resolves_at = Date::now()->addSeconds($duration);
            $anomaly->save();

            self::clearCache();

            return $anomaly;
        });
    }

    /**
     * Contest/intercept an active public PvP anomaly wave using the dual PHP/Rust battle engine.
     *
     * @param array<string, mixed> $ships
     * @return array{winner: string, engine: string, rounds: int, anomaly: OrionAnomaly}
     */
    public function interceptPvpAnomaly(
        PlayerService $interceptor,
        PlanetService $planet,
        int $anomalyId,
        array $ships
    ): array {
        if ($this->controlCenterService->getMaxIasLevel($interceptor) < 1) {
            throw new RuntimeException(__('projectorion::t_orion.errors.ias_required'));
        }

        if (!$planet->isPlanet()) {
            throw new RuntimeException(__('projectorion::t_orion.errors.planet_only'));
        }

        $cleanShips = $this->groupService->normalizeShipMap($ships);
        if (empty($cleanShips)) {
            throw new RuntimeException(__('projectorion::t_orion.errors.no_ships_selected'));
        }

        $interceptorId = $interceptor->getId();
        $duration = $this->getWaveDurationSeconds($interceptorId);

        return DB::transaction(function () use ($anomalyId, $interceptor, $interceptorId, $planet, $cleanShips, $duration): array {
            /** @var OrionAnomaly|null $anomaly */
            $anomaly = OrionAnomaly::where('id', $anomalyId)->lockForUpdate()->first();
            if ($anomaly === null) {
                throw new RuntimeException(__('projectorion::t_orion.errors.anomaly_not_found'));
            }

            if ($anomaly->mode !== OrionAnomaly::MODE_PVP || $anomaly->status !== OrionAnomaly::STATUS_IN_PROGRESS || $anomaly->wave_resolves_at === null || $anomaly->wave_resolves_at->isPast()) {
                throw new RuntimeException(__('projectorion::t_orion.errors.pvp_not_contestable'));
            }

            if ($anomaly->active_user_id === null || $anomaly->active_user_id === $interceptorId || $this->canUserAccessAnomaly($interceptorId, $anomaly)) {
                throw new RuntimeException(__('projectorion::t_orion.errors.cannot_intercept_own'));
            }

            foreach ($cleanShips as $machineName => $amount) {
                if ($planet->getObjectAmount($machineName) < $amount) {
                    throw new RuntimeException(__('projectorion::t_orion.errors.not_enough_ships'));
                }
            }

            foreach ($cleanShips as $machineName => $amount) {
                $planet->removeUnit($machineName, $amount, false);
            }
            $planet->save();

            $holderPlayer = $this->playerServiceFactory->make($anomaly->active_user_id, true);
            $holderPlanet = $anomaly->active_planet_id !== null
                ? ($this->planetServiceFactory->make($anomaly->active_planet_id, true) ?? $planet)
                : $planet;

            $interceptorUnitCol = $this->arrayToUnitCollection($cleanShips);
            $holderUnitCol = $this->arrayToUnitCollection($anomaly->active_fleet_ships ?? []);

            $attFleet = new AttackerFleet();
            $attFleet->units = $interceptorUnitCol;
            $attFleet->player = $interceptor;
            $attFleet->fleetMissionId = 0;
            $attFleet->ownerId = $interceptorId;
            $attFleet->cargoResources = new Resources(0, 0, 0, 0);
            $attFleet->isInitiator = true;
            $attFleet->fleetMission = null;
            $attFleet->combatBonusMultiplier = 1.0 + $this->controlCenterService->getBuildingBonus($interceptorId, 'tactical_coordination_hub');

            $defFleet = new DefenderFleet();
            $defFleet->units = $holderUnitCol;
            $defFleet->player = $holderPlayer;
            $defFleet->fleetMissionId = 0;
            $defFleet->ownerId = $holderPlayer->getId();
            $defFleet->fleetMission = null;
            $defFleet->combatBonusMultiplier = 1.0 + $this->controlCenterService->getBuildingBonus($holderPlayer->getId(), 'tactical_coordination_hub');

            $virtualPlanet = new NPCPlanetService(
                $this->playerServiceFactory,
                $this->settingsService,
                new NPCPlayerService('pirate', 0, 0, 0),
                new UnitCollection(),
                $holderPlanet->getPlanetId()
            );
            // Wrap holder as defender player while keeping NPCPlanetService empty of planetary buildings/defenses
            $pvpOutcome = $this->executeBattleEngine([$attFleet], $virtualPlanet, [$defFleet]);
            $battleResult = $pvpOutcome['result'];

            $attSurviving = $battleResult->attackerUnitsResult->getAmount();
            $defSurviving = $battleResult->defenderUnitsResult->getAmount();
            $attSurvivingMap = $this->unitCollectionToArray($battleResult->attackerUnitsResult);
            $defSurvivingMap = $this->unitCollectionToArray($battleResult->defenderUnitsResult);

            if ($attSurviving > 0 && $defSurviving === 0) {
                // Interceptor wins PvP duel and takes control of the 2x anomaly
                if ($anomaly->group_id !== null) {
                    $this->refundAllGroupMemberShips($anomaly->group_id);
                }
                $anomaly->user_id = $interceptorId;
                $anomaly->group_id = null;
                $anomaly->active_user_id = $interceptorId;
                $anomaly->active_planet_id = $planet->getPlanetId();
                $anomaly->active_fleet_ships = $attSurvivingMap;
                $anomaly->wave_resolves_at = Date::now()->addSeconds($duration);
                $anomaly->save();
                $winner = 'interceptor';
            } else {
                // Holder holds (or draw): return interceptor survivors, update holder fleet
                $this->returnShipsToPlanet($planet, $attSurvivingMap);
                $anomaly->active_fleet_ships = $defSurvivingMap;
                $anomaly->save();
                $winner = $defSurviving > 0 ? 'holder' : 'draw';
            }

            self::clearCache();

            return [
                'winner' => $winner,
                'engine' => $pvpOutcome['engine'],
                'rounds' => count($battleResult->rounds),
                'anomaly' => $anomaly,
            ];
        });
    }

    /**
     * Resolve all due wave engagements for a given user (called on page load).
     */
    public function resolveDueWavesForUser(int $userId): int
    {
        $now = Date::now();

        // Mark expired untouched, idle in-progress, or unclaimed completed anomalies (never active in-flight waves)
        $this->expireStaleAnomalies($now, $userId);

        $dueIds = OrionAnomaly::where('status', OrionAnomaly::STATUS_IN_PROGRESS)
            ->whereNotNull('wave_resolves_at')
            ->where('wave_resolves_at', '<=', $now)
            ->where(function ($q) use ($userId): void {
                $q->where('user_id', $userId)
                    ->orWhere('active_user_id', $userId);
            })
            ->pluck('id')
            ->all();

        $resolved = 0;
        foreach ($dueIds as $id) {
            try {
                if ($this->resolveAnomalyWave((int) $id) !== null) {
                    $resolved++;
                }
            } catch (Throwable $e) {
                Log::error('Failed to resolve Orion anomaly wave.', [
                    'anomaly_id' => (int) $id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $resolved;
    }

    /**
     * Resolve all due wave engagements globally (called by scheduler command).
     */
    public function resolveAllDueWaves(): int
    {
        $now = Date::now();

        $this->expireStaleAnomalies($now);

        $dueIds = OrionAnomaly::where('status', OrionAnomaly::STATUS_IN_PROGRESS)
            ->whereNotNull('wave_resolves_at')
            ->where('wave_resolves_at', '<=', $now)
            ->limit(100)
            ->pluck('id')
            ->all();

        $resolved = 0;
        foreach ($dueIds as $id) {
            try {
                if ($this->resolveAnomalyWave((int) $id) !== null) {
                    $resolved++;
                }
            } catch (Throwable $e) {
                Log::error('Failed to resolve Orion anomaly wave.', [
                    'anomaly_id' => (int) $id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $resolved;
    }

    /**
     * Transition expired anomalies without an in-flight wave to STATUS_EXPIRED so stale rows never linger or lock groups.
     */
    private function expireStaleAnomalies(Carbon $now, int|null $userId = null): void
    {
        $query = OrionAnomaly::where('expires_at', '<=', $now)
            ->where(static function ($q): void {
                $q->whereIn('status', [OrionAnomaly::STATUS_DISCOVERED, OrionAnomaly::STATUS_COMPLETED])
                    ->orWhere(static function ($q2): void {
                        $q2->where('status', OrionAnomaly::STATUS_IN_PROGRESS)
                            ->whereNull('wave_resolves_at');
                    });
            });

        if ($userId !== null) {
            $query->where('user_id', $userId);
        }

        $query->update(['status' => OrionAnomaly::STATUS_EXPIRED]);
    }

    /**
     * Execute wave NPC combat using the configured PHP or Rust BattleEngine.
     */
    public function resolveAnomalyWave(int $anomalyId): OrionAnomaly|null
    {
        return DB::transaction(function () use ($anomalyId): OrionAnomaly|null {
            /** @var OrionAnomaly|null $anomaly */
            $anomaly = OrionAnomaly::where('id', $anomalyId)->lockForUpdate()->first();
            if (
                $anomaly === null
                || $anomaly->status !== OrionAnomaly::STATUS_IN_PROGRESS
                || $anomaly->wave_resolves_at === null
                || $anomaly->wave_resolves_at->isFuture()
            ) {
                return null;
            }

            $waveIndex = max(0, $anomaly->current_wave - 1);
            $waves = $anomaly->waves_payload;
            if (!isset($waves[$waveIndex])) {
                $anomaly->status = OrionAnomaly::STATUS_COMPLETED;
                $anomaly->wave_resolves_at = null;
                $anomaly->save();

                return $anomaly;
            }

            $wave = $waves[$waveIndex];
            $primaryUserId = $anomaly->active_user_id ?? $anomaly->user_id;

            $missingOwner = !User::whereKey($anomaly->user_id)->exists();
            $missingPrimaryUser = $primaryUserId !== $anomaly->user_id && !User::whereKey($primaryUserId)->exists();
            $missingActivePlanet = $anomaly->active_planet_id !== null && !Planet::whereKey($anomaly->active_planet_id)->exists();
            if ($missingOwner || $missingPrimaryUser || $missingActivePlanet) {
                return $this->expireOrphanedAnomaly($anomaly, $primaryUserId);
            }

            $primaryPlayer = $this->playerServiceFactory->make($primaryUserId, true);
            $primaryPlanet = null;
            if ($anomaly->active_planet_id !== null) {
                $primaryPlanet = $this->planetServiceFactory->make($anomaly->active_planet_id, true);
            } elseif ($primaryPlayer->planets->planetCount() > 0) {
                $primaryPlanet = $primaryPlayer->planets->current();
            }

            if ($primaryPlanet === null) {
                return $this->expireOrphanedAnomaly($anomaly, $primaryUserId);
            }

            $isDelivery = ($wave['delivery_only'] ?? false) || $this->getMissionType($anomaly->mission_archetype) === 'delivery';
            if ($isDelivery) {
                $sentShips = $anomaly->active_fleet_ships ?? [];
                $this->returnShipsToPlanet($primaryPlanet, $sentShips);

                $waves[$waveIndex]['last_engine'] = 'delivery';
                $waves[$waveIndex]['last_rounds'] = 0;
                $waves[$waveIndex]['cleared'] = true;
                $anomaly->waves_payload = $waves;
                $anomaly->active_fleet_ships = null;
                $anomaly->wave_resolves_at = null;

                if ($anomaly->current_wave >= $anomaly->total_waves) {
                    $anomaly->status = OrionAnomaly::STATUS_COMPLETED;
                    $rewards = $anomaly->rewards_payload;
                    $rewards['claim_expires_at'] = Date::now()->addSeconds((int) config('projectorion.anomalies.claim_window_seconds', 3600))->timestamp;
                    $anomaly->rewards_payload = $rewards;
                    if ($anomaly->group_id !== null) {
                        $this->refundAllGroupMemberShips($anomaly->group_id);
                    }
                } else {
                    $anomaly->current_wave++;
                }

                $anomaly->save();
                self::clearCache();

                return $anomaly;
            }

            $attackerFleets = [];
            $primaryFleet = new AttackerFleet();
            $primaryFleet->units = $this->arrayToUnitCollection($anomaly->active_fleet_ships ?? []);
            $primaryFleet->player = $primaryPlayer;
            $primaryFleet->fleetMissionId = $anomaly->id;
            $primaryFleet->ownerId = $primaryUserId;
            $primaryFleet->cargoResources = new Resources(0, 0, 0, 0);
            $primaryFleet->isInitiator = true;
            $primaryFleet->fleetMission = null;
            $primaryFleet->combatBonusMultiplier = 1.0 + $this->controlCenterService->getBuildingBonus($primaryUserId, 'tactical_coordination_hub');
            $attackerFleets[] = $primaryFleet;

            // Include allied Orion Group members' committed fleets (up to 5 players)
            $groupMemberMap = [];
            if ($anomaly->group_id !== null) {
                /** @var OrionGroup|null $group */
                $group = OrionGroup::where('id', $anomaly->group_id)
                    ->where('status', OrionGroup::STATUS_ACTIVE)
                    ->with('members')
                    ->first();

                if ($group !== null) {
                    foreach ($group->members as $idx => $member) {
                        $memberShips = $member->committed_ships ?? [];
                        if (
                            empty($memberShips)
                            || $member->planet_id === null
                            || !User::whereKey($member->user_id)->exists()
                            || !Planet::whereKey($member->planet_id)->exists()
                        ) {
                            continue;
                        }
                        $memberPlayer = $this->playerServiceFactory->make($member->user_id, true);
                        $syntheticFleetId = ($anomaly->id * 100) + $idx + 1;
                        $memberFleet = new AttackerFleet();
                        $memberFleet->units = $this->arrayToUnitCollection($memberShips);
                        $memberFleet->player = $memberPlayer;
                        $memberFleet->fleetMissionId = $syntheticFleetId;
                        $memberFleet->ownerId = $member->user_id;
                        $memberFleet->cargoResources = new Resources(0, 0, 0, 0);
                        $memberFleet->isInitiator = false;
                        $memberFleet->fleetMission = null;
                        $memberFleet->combatBonusMultiplier = 1.0 + $this->controlCenterService->getBuildingBonus($member->user_id, 'tactical_coordination_hub');

                        $attackerFleets[] = $memberFleet;
                        $groupMemberMap[$syntheticFleetId] = $member;
                    }
                }
            }

            $npcTech = (int) ($wave['npc_tech'] ?? 0);
            $npcType = ($anomaly->mission_archetype === 'alien_dreadnought') ? 'alien' : 'pirate';
            $npcPlayer = new NPCPlayerService($npcType, $npcTech, $npcTech, $npcTech);
            $npcUnits = $this->arrayToUnitCollection($wave['npc_ships'] ?? []);

            $npcPlanet = new NPCPlanetService(
                $this->playerServiceFactory,
                $this->settingsService,
                $npcPlayer,
                $npcUnits,
                $primaryPlanet->getPlanetId()
            );
            $defenders = [DefenderFleet::fromPlanet($npcPlanet)];

            $outcome = $this->executeBattleEngine($attackerFleets, $npcPlanet, $defenders);
            $battleResult = $outcome['result'];

            // Return primary fleet surviving ships to origin planet; update group member pools
            $primarySurviving = [];
            foreach ($battleResult->attackerFleetResults as $fleetRes) {
                $survivingMap = $this->unitCollectionToArray($fleetRes->unitsResult);
                if ($fleetRes->fleetMissionId === $anomaly->id && $fleetRes->playerId === $primaryUserId) {
                    $primarySurviving = $survivingMap;
                } elseif (isset($groupMemberMap[$fleetRes->fleetMissionId])) {
                    $member = $groupMemberMap[$fleetRes->fleetMissionId];
                    $member->committed_ships = $survivingMap;
                    $member->save();
                }
            }

            $this->returnShipsToPlanet($primaryPlanet, $primarySurviving);

            $attTotalSurviving = $battleResult->attackerUnitsResult->getAmount();
            $defTotalSurviving = $battleResult->defenderUnitsResult->getAmount();

            $waves[$waveIndex]['last_engine'] = $outcome['engine'];
            $waves[$waveIndex]['last_rounds'] = count($battleResult->rounds);
            $waves[$waveIndex]['cleared'] = ($defTotalSurviving === 0 && $attTotalSurviving > 0);
            $anomaly->waves_payload = $waves;
            $anomaly->active_fleet_ships = null;
            $anomaly->wave_resolves_at = null;

            if ($defTotalSurviving === 0 && $attTotalSurviving > 0) {
                if ($anomaly->current_wave >= $anomaly->total_waves) {
                    $anomaly->status = OrionAnomaly::STATUS_COMPLETED;
                    $rewards = $anomaly->rewards_payload;
                    $rewards['claim_expires_at'] = Date::now()->addSeconds((int) config('projectorion.anomalies.claim_window_seconds', 3600))->timestamp;
                    $anomaly->rewards_payload = $rewards;
                    if ($anomaly->group_id !== null) {
                        $this->refundAllGroupMemberShips($anomaly->group_id);
                    }
                } else {
                    $anomaly->current_wave++;
                }
            } elseif ($attTotalSurviving === 0) {
                $anomaly->status = OrionAnomaly::STATUS_FAILED;
            } else {
                // Draw: reduce surviving NPCs for next attempt
                $waves[$waveIndex]['npc_ships'] = $this->unitCollectionToArray($battleResult->defenderUnitsResult);
                $anomaly->waves_payload = $waves;
            }

            $anomaly->save();
            self::clearCache();

            return $anomaly;
        });
    }

    /**
     * Gather an espionage-style breakdown of an anomaly (all NPC waves, techs, fleets & rewards).
     *
     * @return array<string, mixed>
     */
    public function spyAnomaly(PlayerService $player, int $anomalyId): array
    {
        /** @var OrionAnomaly|null $anomaly */
        $anomaly = OrionAnomaly::with('activeUser')->find($anomalyId);
        if ($anomaly === null) {
            throw new RuntimeException(__('projectorion::t_orion.errors.anomaly_not_found'));
        }

        $userId = $player->getId();
        $isPublicPvp = $anomaly->mode === OrionAnomaly::MODE_PVP;
        if (!$isPublicPvp && !$this->canUserAccessAnomaly($userId, $anomaly)) {
            throw new RuntimeException(__('projectorion::t_orion.errors.anomaly_not_owned'));
        }

        $waves = $anomaly->waves_payload;
        $currentWaveIdx = max(0, $anomaly->current_wave - 1);
        $currentWave = $waves[$currentWaveIdx] ?? ($waves[0] ?? []);
        $npcTech = (int) ($currentWave['npc_tech'] ?? 0);

        return [
            'anomaly_id' => $anomaly->id,
            'coordinates' => '[' . $anomaly->galaxy . ':' . $anomaly->system . ':' . $anomaly->position . ']',
            'level' => $anomaly->level,
            'mode' => $anomaly->mode,
            'mission_type' => $this->getMissionType($anomaly->mission_archetype),
            'archetype' => $anomaly->mission_archetype,
            'stars' => (int) ($anomaly->rewards_payload['stars'] ?? $this->calculateStarRating($anomaly->level, max(1, $anomaly->level), $anomaly->total_waves)),
            'current_wave' => $anomaly->current_wave,
            'total_waves' => $anomaly->total_waves,
            'npc_tech' => [
                'weapons' => $npcTech,
                'shielding' => $npcTech,
                'armor' => $npcTech,
            ],
            'waves' => $waves,
            'holder_name' => $anomaly->activeUser?->username,
            'stationed_ships' => $anomaly->active_fleet_ships ?? [],
            'rewards' => $anomaly->rewards_payload,
        ];
    }

    /**
     * Claim previewed rewards from a completed anomaly (supports DM top-up & partial claim).
     *
     * @return array<string, mixed>
     */
    public function claimRewards(
        PlayerService $player,
        PlanetService $planet,
        int $anomalyId,
        bool $useDarkMatterTopup = false,
        bool $partialClaim = false
    ): array {
        if (!$planet->isPlanet()) {
            throw new RuntimeException(__('projectorion::t_orion.errors.planet_only'));
        }

        $userId = $player->getId();

        return DB::transaction(function () use ($anomalyId, $userId, $player, $planet, $useDarkMatterTopup, $partialClaim): array {
            /** @var OrionAnomaly|null $anomaly */
            $anomaly = OrionAnomaly::where('id', $anomalyId)->lockForUpdate()->first();
            if ($anomaly === null) {
                throw new RuntimeException(__('projectorion::t_orion.errors.anomaly_not_found'));
            }

            if (!$this->canUserAccessAnomaly($userId, $anomaly)) {
                throw new RuntimeException(__('projectorion::t_orion.errors.anomaly_not_owned'));
            }

            if ($anomaly->status !== OrionAnomaly::STATUS_COMPLETED) {
                throw new RuntimeException(__('projectorion::t_orion.errors.anomaly_not_completed'));
            }

            $rewards = $anomaly->rewards_payload;
            $claimDeadlineTs = isset($rewards['claim_expires_at']) ? (int) $rewards['claim_expires_at'] : null;
            if ($claimDeadlineTs !== null && Date::now()->timestamp > $claimDeadlineTs) {
                $anomaly->status = OrionAnomaly::STATUS_EXPIRED;
                $anomaly->save();
                throw new RuntimeException(__('projectorion::t_orion.errors.anomaly_expired'));
            }

            $claimCost = (float) $anomaly->claim_lithium_cost;
            $balance = $this->lithiumService->getLithiumBalance($userId);
            $rewardScale = 1.0;

            if ($balance >= $claimCost) {
                if (!$this->lithiumService->spendLithium($userId, $claimCost)) {
                    throw new RuntimeException(__('projectorion::t_orion.errors.not_enough_lithium'));
                }
            } elseif ($useDarkMatterTopup) {
                $missingLithium = max(0.0, $claimCost - $balance);
                $dmCost = max(10, (int) ceil($missingLithium * 2));
                $userModel = $player->getUser();
                if (!$this->darkMatterService->canAfford($userModel, $dmCost)) {
                    throw new RuntimeException(__('projectorion::t_orion.errors.not_enough_lithium'));
                }
                if ($balance > 0) {
                    $this->lithiumService->spendLithium($userId, $balance);
                }
                $this->darkMatterService->debit(
                    $userModel,
                    $dmCost,
                    DarkMatterTransactionType::EXPEDITION->value,
                    'Project Orion Claim Lithium Top-up #' . $anomaly->id
                );
                $rewards['dm_topup_spent'] = $dmCost;
            } elseif ($partialClaim && $balance >= 1.0 && $claimCost > 0) {
                $rewardScale = max(0.10, min(1.0, $balance / $claimCost));
                $this->lithiumService->spendLithium($userId, $balance);
                $rewards['partial_claim_percent'] = (int) round($rewardScale * 100);
            } else {
                throw new RuntimeException(__('projectorion::t_orion.errors.not_enough_lithium'));
            }

            $metal = (int) round(((int) ($rewards['metal'] ?? 0)) * $rewardScale);
            $crystal = (int) round(((int) ($rewards['crystal'] ?? 0)) * $rewardScale);
            $deuterium = (int) round(((int) ($rewards['deuterium'] ?? 0)) * $rewardScale);
            $darkMatter = (int) round(((int) ($rewards['dark_matter'] ?? 0)) * $rewardScale);
            $lifeformXp = (int) round(((int) ($rewards['lifeform_xp'] ?? 0)) * $rewardScale);
            $artifacts = (int) min(
                (int) config('projectorion.anomalies.artifact_cap', 3600),
                round(((int) ($rewards['artifacts'] ?? 0)) * $rewardScale)
            );
            $ships = $rewards['ships'] ?? [];

            if ($metal > 0 || $crystal > 0 || $deuterium > 0) {
                $planet->addResources(new Resources($metal, $crystal, $deuterium, 0), true);
            }

            if (is_array($ships)) {
                foreach ($ships as $machineName => $amount) {
                    $qty = (int) round(((int) $amount) * $rewardScale);
                    if ($qty > 0) {
                        $planet->addUnit((string) $machineName, $qty, false);
                    }
                }
                $planet->save();
            }

            if ($darkMatter > 0) {
                $this->darkMatterService->credit(
                    $player->getUser(),
                    $darkMatter,
                    DarkMatterTransactionType::EXPEDITION->value,
                    'Project Orion Anomaly #' . $anomaly->id
                );
            }

            $user = $player->getUser();
            if ($lifeformXp > 0) {
                $planetLifeform = $this->lifeformService->getLifeform($planet->getPlanet());
                $species = $planetLifeform->lifeform_type !== LifeformType::NONE
                    ? $planetLifeform->lifeform_type
                    : LifeformType::HUMANS;
                $this->lifeformService->addRaceXp($user, $species, $lifeformXp);
            }
            if ($artifacts > 0) {
                $user->artifacts = (int) ($user->artifacts ?? 0) + $artifacts;
            }
            $user->save();

            // 25% chance to discover bonus Lithium upon claiming
            $bonusChance = (int) ($rewards['bonus_lithium_chance'] ?? 25);
            if (random_int(1, 100) <= $bonusChance && $claimCost > 0) {
                $bonusLithium = max(5, (int) round($claimCost * (random_int(15, 40) / 100)));
                $this->lithiumService->creditLithium($userId, (float) $bonusLithium);
                $rewards['bonus_lithium_awarded'] = $bonusLithium;
            }

            $anomaly->status = OrionAnomaly::STATUS_CLAIMED;
            $anomaly->save();
            self::clearCache();

            return $rewards;
        });
    }

    /**
     * Get the player's own/group anomalies (resolving due waves first).
     *
     * @return Collection<int, OrionAnomaly>
     */
    public function getPlayerAnomalies(int $userId): Collection
    {
        $this->resolveDueWavesForUser($userId);

        $groupId = $this->groupService->getActiveGroupForUser($userId)?->id;

        return OrionAnomaly::where(function ($q) use ($userId, $groupId): void {
            $q->where('user_id', $userId);
            if ($groupId !== null) {
                $q->orWhere('group_id', $groupId);
            }
        })
            ->whereIn('status', [
                OrionAnomaly::STATUS_DISCOVERED,
                OrionAnomaly::STATUS_IN_PROGRESS,
                OrionAnomaly::STATUS_COMPLETED,
            ])
            ->where('expires_at', '>', Date::now())
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Get public PvP anomalies currently contestable by rival commanders.
     *
     * @return Collection<int, OrionAnomaly>
     */
    public function getPublicPvpAnomalies(int $excludeUserId): Collection
    {
        return OrionAnomaly::where('mode', OrionAnomaly::MODE_PVP)
            ->where('status', OrionAnomaly::STATUS_IN_PROGRESS)
            ->whereNotNull('wave_resolves_at')
            ->where('wave_resolves_at', '>', Date::now())
            ->where('active_user_id', '!=', $excludeUserId)
            ->with('activeUser')
            ->orderBy('wave_resolves_at')
            ->limit(25)
            ->get();
    }

    /**
     * Get Orion anomalies located in a specific galaxy/system for Galaxy View rendering.
     *
     * @return Collection<int, OrionAnomaly>
     */
    public function getAnomaliesForSystem(int $galaxy, int $system): Collection
    {
        $key = "{$galaxy}:{$system}";
        if (isset(self::$systemAnomaliesCache[$key])) {
            return self::$systemAnomaliesCache[$key];
        }

        $rows = OrionAnomaly::where('galaxy', $galaxy)
            ->where('system', $system)
            ->whereIn('status', [OrionAnomaly::STATUS_IN_PROGRESS, OrionAnomaly::STATUS_DISCOVERED])
            ->where('expires_at', '>', Date::now())
            ->with('activeUser')
            ->get();

        self::$systemAnomaliesCache[$key] = $rows;

        return $rows;
    }

    /**
     * Activate a scanned candidate anomaly ("Rechercher") into active missions & Galaxy view.
     */
    public function activateAnomaly(PlayerService $player, int $anomalyId): OrionAnomaly
    {
        $userId = $player->getId();

        return DB::transaction(function () use ($userId, $anomalyId): OrionAnomaly {
            /** @var OrionAnomaly|null $anomaly */
            $anomaly = OrionAnomaly::where('id', $anomalyId)->lockForUpdate()->first();
            if ($anomaly === null) {
                throw new RuntimeException(__('projectorion::t_orion.errors.anomaly_not_found'));
            }

            if (!$this->canUserAccessAnomaly($userId, $anomaly)) {
                throw new RuntimeException(__('projectorion::t_orion.errors.anomaly_not_owned'));
            }

            if ($anomaly->expires_at->isPast()) {
                $anomaly->status = OrionAnomaly::STATUS_EXPIRED;
                $anomaly->save();
                throw new RuntimeException(__('projectorion::t_orion.errors.anomaly_expired'));
            }

            if ($anomaly->status === OrionAnomaly::STATUS_IN_PROGRESS) {
                return $anomaly;
            }

            if ($anomaly->status !== OrionAnomaly::STATUS_DISCOVERED) {
                throw new RuntimeException(__('projectorion::t_orion.errors.anomaly_not_ready'));
            }

            $activeCap = $this->controlCenterService->getAnomalyDiscoveryLimit($userId);
            $activeCount = OrionAnomaly::where('user_id', $userId)
                ->whereIn('status', [OrionAnomaly::STATUS_IN_PROGRESS, OrionAnomaly::STATUS_COMPLETED])
                ->where('expires_at', '>', Date::now())
                ->count();

            if ($activeCount >= $activeCap) {
                throw new RuntimeException(__('projectorion::t_orion.errors.anomaly_cap_reached'));
            }

            $anomaly->status = OrionAnomaly::STATUS_IN_PROGRESS;
            $anomaly->active_user_id = $userId;
            $anomaly->save();
            self::clearCache();

            return $anomaly;
        });
    }

    /**
     * Abandon/remove an active anomaly mission when no wave fleet is currently engaging.
     */
    public function abandonAnomaly(PlayerService $player, int $anomalyId): void
    {
        $userId = $player->getId();

        DB::transaction(function () use ($userId, $anomalyId): void {
            /** @var OrionAnomaly|null $anomaly */
            $anomaly = OrionAnomaly::where('id', $anomalyId)->lockForUpdate()->first();
            if ($anomaly === null || !$this->canUserAccessAnomaly($userId, $anomaly)) {
                throw new RuntimeException(__('projectorion::t_orion.errors.anomaly_not_found'));
            }

            if ($anomaly->wave_resolves_at !== null) {
                throw new RuntimeException(__('projectorion::t_orion.errors.group_wave_in_progress'));
            }

            $anomaly->status = OrionAnomaly::STATUS_EXPIRED;
            $anomaly->save();
            self::clearCache();
        });
    }

    /**
     * Find an active anomaly at target coordinates accessible by a player (for Fleet Dispatch).
     */
    public function getActiveAnomalyAtCoordinate(int $galaxy, int $system, int $position, int $userId): OrionAnomaly|null
    {
        $anomalies = $this->getAnomaliesForSystem($galaxy, $system);
        foreach ($anomalies as $anomaly) {
            if ($anomaly->position !== $position) {
                continue;
            }
            if ($this->canUserAccessAnomaly($userId, $anomaly) || $anomaly->mode === OrionAnomaly::MODE_PVP) {
                return $anomaly;
            }
        }

        return null;
    }

    /**
     * Engage/resolve an anomaly wave when a standard OGame FleetMission (type 19: Visiter anomalie) arrives.
     */
    public function processFleetVisitArrival(FleetMission $mission): void
    {
        DB::transaction(function () use ($mission): void {
            /** @var OrionAnomaly|null $anomaly */
            $anomaly = OrionAnomaly::where('galaxy', $mission->galaxy_to)
                ->where('system', $mission->system_to)
                ->where('position', $mission->position_to)
                ->whereIn('status', [OrionAnomaly::STATUS_IN_PROGRESS, OrionAnomaly::STATUS_DISCOVERED])
                ->where('expires_at', '>', Date::now())
                ->lockForUpdate()
                ->orderByDesc('id')
                ->first();

            if ($anomaly === null) {
                return;
            }

            $anomaly->status = OrionAnomaly::STATUS_IN_PROGRESS;
            $waveIndex = max(0, $anomaly->current_wave - 1);
            $waves = $anomaly->waves_payload;
            if (!isset($waves[$waveIndex])) {
                $anomaly->status = OrionAnomaly::STATUS_COMPLETED;
                $anomaly->save();

                return;
            }

            $wave = $waves[$waveIndex];
            $fleetShips = [];
            foreach (ObjectService::getShipObjects() as $shipObj) {
                $col = $shipObj->machine_name;
                $qty = (int) ($mission->{$col} ?? 0);
                if ($qty > 0) {
                    $fleetShips[$col] = $qty;
                }
            }

            if (empty($fleetShips)) {
                return;
            }

            $isDelivery = ($wave['delivery_only'] ?? false) || $this->getMissionType($anomaly->mission_archetype) === 'delivery';
            if ($isDelivery) {
                $waves[$waveIndex]['last_engine'] = 'delivery';
                $waves[$waveIndex]['last_rounds'] = 0;
                $waves[$waveIndex]['cleared'] = true;
                $anomaly->waves_payload = $waves;
                $anomaly->wave_resolves_at = null;
                if ($anomaly->current_wave >= $anomaly->total_waves) {
                    $anomaly->status = OrionAnomaly::STATUS_COMPLETED;
                    $rewards = $anomaly->rewards_payload;
                    $rewards['claim_expires_at'] = Date::now()->addSeconds((int) config('projectorion.anomalies.claim_window_seconds', 3600))->timestamp;
                    $anomaly->rewards_payload = $rewards;
                } else {
                    $anomaly->current_wave++;
                }
                $anomaly->save();
                self::clearCache();

                return;
            }

            $senderPlayer = $this->playerServiceFactory->make($mission->user_id, true);
            $senderPlanet = $mission->planet_id_from !== null
                ? $this->planetServiceFactory->make($mission->planet_id_from, true)
                : $senderPlayer->planets->current();
            $senderPlanetId = $senderPlanet !== null ? $senderPlanet->getPlanetId() : $senderPlayer->planets->current()->getPlanetId();

            $attackerFleet = new AttackerFleet();
            $attackerFleet->units = $this->arrayToUnitCollection($fleetShips);
            $attackerFleet->player = $senderPlayer;
            $attackerFleet->fleetMissionId = $mission->id;
            $attackerFleet->ownerId = $mission->user_id;
            $attackerFleet->cargoResources = new Resources(0, 0, 0, 0);
            $attackerFleet->isInitiator = true;
            $attackerFleet->fleetMission = $mission;
            $attackerFleet->combatBonusMultiplier = 1.0 + $this->controlCenterService->getBuildingBonus($mission->user_id, 'tactical_coordination_hub');

            $npcTech = (int) ($wave['npc_tech'] ?? 0);
            $npcType = ($anomaly->mission_archetype === 'alien_dreadnought') ? 'alien' : 'pirate';
            $npcPlayer = new NPCPlayerService($npcType, $npcTech, $npcTech, $npcTech);
            $npcUnits = $this->arrayToUnitCollection($wave['npc_ships'] ?? []);
            $npcPlanet = new NPCPlanetService(
                $this->playerServiceFactory,
                $this->settingsService,
                $npcPlayer,
                $npcUnits,
                $senderPlanetId
            );

            $outcome = $this->executeBattleEngine([$attackerFleet], $npcPlanet, [DefenderFleet::fromPlanet($npcPlanet)]);
            $battleResult = $outcome['result'];
            $finalRound = end($battleResult->rounds);
            $survivingMap = $finalRound !== false
                ? $this->unitCollectionToArray($finalRound->attackerShips)
                : $fleetShips;

            foreach (ObjectService::getShipObjects() as $shipObj) {
                $col = $shipObj->machine_name;
                $mission->{$col} = (int) ($survivingMap[$col] ?? 0);
            }
            $mission->save();

            $npcRemaining = $finalRound !== false ? $finalRound->defenderShips->getAmount() : 0;
            $waves[$waveIndex]['last_engine'] = $outcome['engine'];
            $waves[$waveIndex]['last_rounds'] = count($battleResult->rounds);
            $waves[$waveIndex]['cleared'] = $npcRemaining === 0;
            $anomaly->waves_payload = $waves;
            $anomaly->wave_resolves_at = null;

            if ($npcRemaining === 0) {
                if ($anomaly->current_wave >= $anomaly->total_waves) {
                    $anomaly->status = OrionAnomaly::STATUS_COMPLETED;
                    $rewards = $anomaly->rewards_payload;
                    $rewards['claim_expires_at'] = Date::now()->addSeconds((int) config('projectorion.anomalies.claim_window_seconds', 3600))->timestamp;
                    $anomaly->rewards_payload = $rewards;
                } else {
                    $anomaly->current_wave++;
                }
            } else {
                $survivingNpc = $finalRound !== false
                    ? $this->unitCollectionToArray($finalRound->defenderShips)
                    : ($wave['npc_ships'] ?? []);
                $waves[$waveIndex]['npc_ships'] = $survivingNpc;
                $anomaly->waves_payload = $waves;
            }

            $anomaly->save();
            self::clearCache();
        });
    }

    /**
     * Execute combat using the configured PHP or Rust BattleEngine.
     *
     * @param array<AttackerFleet> $attackers
     * @param array<DefenderFleet> $defenders
     * @return array{result: BattleResult, engine: string}
     */
    private function executeBattleEngine(array $attackers, PlanetService $defenderPlanet, array $defenders): array
    {
        $engineType = $this->settingsService->get('battle_engine', 'rust');
        if ($engineType === 'php') {
            $engine = new PhpBattleEngine($attackers, $defenderPlanet, $defenders, $this->settingsService);

            return ['result' => $engine->simulateBattle(), 'engine' => 'php'];
        }

        $engine = new RustBattleEngine($attackers, $defenderPlanet, $defenders, $this->settingsService);

        return ['result' => $engine->simulateBattle(), 'engine' => 'rust'];
    }

    /**
     * Check if a user owns or belongs to the assigned Orion Group for an anomaly.
     */
    private function canUserAccessAnomaly(int $userId, OrionAnomaly $anomaly): bool
    {
        if ($anomaly->user_id === $userId || $anomaly->active_user_id === $userId) {
            return true;
        }

        if ($anomaly->group_id !== null) {
            $group = $this->groupService->getActiveGroupForUser($userId);

            return $group !== null && $group->id === $anomaly->group_id;
        }

        return false;
    }

    /**
     * Generate 1-5 tactical NPC waves or cargo delivery stages scaled to anomaly level.
     *
     * @return array<int, array<string, mixed>>
     */
    private function generateWaves(int $level, string $archetype): array
    {
        $isDelivery = $this->getMissionType($archetype) === 'delivery';
        $waveCount = $isDelivery
            ? ($level >= 8 ? 2 : 1)
            : ($level >= 15 ? 5 : ($level >= 10 ? 4 : ($level >= 6 ? 3 : ($level >= 3 ? 2 : 1))));

        $waves = [];

        for ($w = 1; $w <= $waveCount; $w++) {
            if ($isDelivery) {
                $waves[] = [
                    'wave' => $w,
                    'delivery_only' => true,
                    'required_cargo' => 25000 * $level * $w,
                    'npc_tech' => 0,
                    'npc_ships' => [],
                    'cleared' => false,
                ];
                continue;
            }

            $scale = $level * $w;
            $npcShips = match ($w) {
                1 => [
                    'light_fighter' => 6 * $scale,
                    'heavy_fighter' => 2 * $scale,
                    'cruiser' => $level >= 2 ? max(1, (int) floor($scale / 2)) : 0,
                ],
                2 => [
                    'heavy_fighter' => 5 * $scale,
                    'cruiser' => 2 * $scale,
                    'battle_ship' => max(1, (int) floor($scale / 3)),
                ],
                default => [
                    'cruiser' => 3 * $scale,
                    'battlecruiser' => max(1, (int) floor($scale / 2)),
                    'destroyer' => max(1, (int) floor($scale / 4)),
                    'deathstar' => ($level >= 12 || ($archetype === 'alien_dreadnought' && $level >= 8)) ? 1 : 0,
                ],
            };

            $filtered = array_filter($npcShips, static fn (int $qty): bool => $qty > 0);
            $waves[] = [
                'wave' => $w,
                'delivery_only' => false,
                'npc_tech' => max(0, (int) floor($level * 0.7) + ($w - 1)),
                'npc_ships' => $filtered,
                'cleared' => false,
            ];
        }

        return $waves;
    }

    /**
     * Generate previewed anomaly rewards scaled by Control Center bonuses, General class (+50% PvE / +100% PvP) & 2x PvP.
     *
     * @return array<string, mixed>
     */
    private function generateRewards(
        PlayerService $player,
        int $level,
        string $mode,
        float $synergyBonus,
        int $waveCount,
        string $missionType = 'combat',
        int $stars = 1
    ): array {
        $userId = $player->getId();
        $userModel = $player->getUser();

        $pvpMult = $mode === OrionAnomaly::MODE_PVP
            ? (float) config('projectorion.anomalies.pvp_reward_multiplier', 2.0)
            : 1.0;

        $generalBonus = 0.0;
        if ($this->characterClassService->isGeneral($userModel)) {
            $generalBonus = $mode === OrionAnomaly::MODE_PVP
                ? (float) config('projectorion.anomalies.general_pvp_bonus', 1.00)
                : (float) config('projectorion.anomalies.general_pve_bonus', 0.50);
        }

        $baseScale = $level * (1.0 + ($waveCount - 1) * 0.35) * (1.0 + $synergyBonus) * $pvpMult * (1.0 + $generalBonus);

        $metalMult = 1.0 + $this->controlCenterService->getBuildingBonus($userId, 'metal_yield_booster');
        $crystalMult = 1.0 + $this->controlCenterService->getBuildingBonus($userId, 'crystal_yield_booster');
        $deutMult = 1.0 + $this->controlCenterService->getBuildingBonus($userId, 'deuterium_yield_booster');
        $shipMult = 1.0 + $this->controlCenterService->getBuildingBonus($userId, 'ship_reward_enhancer');
        $lithiumBonusMult = 1.0 + $this->controlCenterService->getBuildingBonus($userId, 'lithium_efficiency_matrix');
        $dmMult = $lithiumBonusMult;
        $artifactMult = 1.0 + $this->controlCenterService->getBuildingBonus($userId, 'lifeform_xp_amplifier');
        $xpMult = $artifactMult;

        $metal = (int) round(15000 * $baseScale * $metalMult);
        $crystal = (int) round(10000 * $baseScale * $crystalMult);
        $deuterium = (int) round(5000 * $baseScale * $deutMult);
        $darkMatter = (int) round(150 * $baseScale * $dmMult);
        $lifeformXp = (int) round(400 * $baseScale * $xpMult);
        $artifactCap = (int) config('projectorion.anomalies.artifact_cap', 3600);
        $artifacts = (int) min($artifactCap, max(5, round(15 * $baseScale * $artifactMult)));

        $lightFighters = (int) max(1, round(3 * $baseScale * $shipMult));
        $ships = [
            'light_fighter' => $lightFighters,
        ];
        if ($level >= 3) {
            $ships['cruiser'] = (int) max(1, round(1 * $baseScale * $shipMult));
        }

        $shipsMin = array_sum($ships);
        $shipsMax = (int) max($shipsMin, ceil($shipsMin * 1.4));

        return [
            'mission_type' => $missionType,
            'stars' => $stars,
            'metal' => $metal,
            'crystal' => $crystal,
            'deuterium' => $deuterium,
            'dark_matter' => $darkMatter,
            'lifeform_xp' => $lifeformXp,
            'artifacts' => $artifacts,
            'ships' => $ships,
            'ships_range' => ['min' => $shipsMin, 'max' => $shipsMax],
            'bonus_lithium_chance' => 25,
            'pvp_doubled' => $mode === OrionAnomaly::MODE_PVP,
            'general_bonus_percent' => (int) round($generalBonus * 100),
            'synergy_bonus_percent' => (int) round($synergyBonus * 100),
        ];
    }

    /**
     * @param array<string, mixed> $ships
     */
    private function arrayToUnitCollection(array $ships): UnitCollection
    {
        $collection = new UnitCollection();
        foreach ($ships as $machineName => $amount) {
            $qty = (int) $amount;
            if ($qty > 0) {
                $unit = ObjectService::getUnitObjectByMachineName((string) $machineName);
                $collection->addUnit($unit, $qty);
            }
        }

        return $collection;
    }

    /**
     * @return array<string, int>
     */
    private function unitCollectionToArray(UnitCollection $collection): array
    {
        $map = [];
        foreach ($collection->units as $entry) {
            if ($entry->amount > 0) {
                $map[$entry->unitObject->machine_name] = $entry->amount;
            }
        }

        return $map;
    }

    /**
     * @param array<string, int> $ships
     */
    private function returnShipsToPlanet(PlanetService $planet, array $ships): void
    {
        if (empty($ships)) {
            return;
        }

        foreach ($ships as $machineName => $amount) {
            if ($amount > 0) {
                $planet->addUnit($machineName, $amount, false);
            }
        }
        $planet->save();
    }

    private function refundAllGroupMemberShips(int $groupId): void
    {
        /** @var OrionGroup|null $group */
        $group = OrionGroup::where('id', $groupId)->with('members')->first();
        if ($group === null) {
            return;
        }

        foreach ($group->members as $member) {
            $this->groupService->refundMemberShips($member);
        }
    }

    private function expireOrphanedAnomaly(OrionAnomaly $anomaly, int $primaryUserId): null
    {
        if (!User::whereKey($anomaly->user_id)->exists()) {
            $anomalyId = $anomaly->id;
            $anomaly->delete();

            Log::warning('Deleted orphaned Orion anomaly whose owner no longer exists.', [
                'anomaly_id' => $anomalyId,
                'user_id' => $anomaly->user_id,
                'primary_user_id' => $primaryUserId,
            ]);

            return null;
        }

        if ($anomaly->active_user_id !== null && !User::whereKey($anomaly->active_user_id)->exists()) {
            $anomaly->active_user_id = null;
        }
        if ($anomaly->active_planet_id !== null && !Planet::whereKey($anomaly->active_planet_id)->exists()) {
            $anomaly->active_planet_id = null;
        }

        $anomaly->status = OrionAnomaly::STATUS_EXPIRED;
        $anomaly->wave_resolves_at = null;
        $anomaly->active_fleet_ships = null;
        $anomaly->save();

        Log::warning('Expired orphaned Orion anomaly during wave resolution.', [
            'anomaly_id' => $anomaly->id,
            'user_id' => $primaryUserId,
            'planet_id' => $anomaly->active_planet_id,
        ]);

        return null;
    }
}

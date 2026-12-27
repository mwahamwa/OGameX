<?php

namespace Modules\Bots\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use OGame\Enums\AllianceClass;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameMissions\AttackMission;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Alliance;
use OGame\Models\AlliancePact;
use OGame\Models\AllianceWar;
use OGame\Models\DebrisField;
use OGame\Models\Enums\PlanetType;
use OGame\Models\EspionageReport;
use OGame\Models\FleetMission;
use OGame\Models\Highscore;
use OGame\Models\Message;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\CombatSimulatorService;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use RuntimeException;
use Throwable;

/**
 * Orchestrates galaxy scanning, automated espionage,
 * raid profitability simulation, and synchronized debris recycling for bots.
 */
class BotCombatService
{
    /**
     * @var array<int, array<string, EspionageReport>> Request-level memoized reports per player
     */
    private static array $reportsCache = [];

    /**
     * @var array<string, PlanetService|null> Request-level memoized target planets
     */
    private static array $targetPlanetsCache = [];

    /** @var array<int, array<int, int>> */
    private static array $enemyAllianceIdsCache = [];

    /** @var array<string, array<int, int>> */
    private static array $pactAllianceIdsCache = [];

    /** @var array<int, Collection<int, Message>> */
    private static array $counterEspionageMessagesCache = [];

    /**
     * @var array<string, array<int, array{coordinate: Coordinate, user_id: int, username: string, is_inactive: bool, distance: int, is_war_target: bool}>>
     */
    private static array $galaxyScanTargetsCache = [];

    /** @var array<string, Collection<int, DebrisField>> */
    private static array $nearbyDebrisCache = [];

    public static function clearCache(int|null $allianceId = null): void
    {
        if ($allianceId === null) {
            self::$reportsCache = [];
            self::$targetPlanetsCache = [];
            self::$enemyAllianceIdsCache = [];
            self::$pactAllianceIdsCache = [];
            self::$counterEspionageMessagesCache = [];
            self::$galaxyScanTargetsCache = [];
            self::$nearbyDebrisCache = [];
            return;
        }
        unset(self::$enemyAllianceIdsCache[$allianceId]);
        foreach (array_keys(self::$pactAllianceIdsCache) as $k) {
            if (str_starts_with($k, $allianceId . ':')) {
                unset(self::$pactAllianceIdsCache[$k]);
            }
        }
    }

    /**
     * @return array<int, int>
     */
    public function getEnemyAllianceIds(int $allianceId): array
    {
        if (!isset(self::$enemyAllianceIdsCache[$allianceId])) {
            $enemyIds = [];
            $activeWars = AllianceWar::whereIn('status', ['active', 'ceasefire_requested_by_attacker', 'ceasefire_requested_by_defender'])
                ->where(function ($q) use ($allianceId): void {
                    $q->where('attacker_alliance_id', $allianceId)
                        ->orWhere('defender_alliance_id', $allianceId);
                })
                ->get(['attacker_alliance_id', 'defender_alliance_id']);
            foreach ($activeWars as $war) {
                $enemyIds[] = ($war->attacker_alliance_id === $allianceId)
                    ? (int) $war->defender_alliance_id
                    : (int) $war->attacker_alliance_id;
            }
            self::$enemyAllianceIdsCache[$allianceId] = array_values(array_unique($enemyIds));
        }

        return self::$enemyAllianceIdsCache[$allianceId];
    }

    /**
     * Return alliance IDs linked by an active diplomatic pact ('nap', 'defense', or both).
     *
     * @return array<int, int>
     */
    public function getPactAllianceIds(int $allianceId, string|null $type = null): array
    {
        $cacheKey = $allianceId . ':' . ($type ?? 'all');
        if (!isset(self::$pactAllianceIdsCache[$cacheKey])) {
            $query = AlliancePact::where('status', 'active')
                ->where(function ($q) use ($allianceId): void {
                    $q->where('alliance_1_id', $allianceId)
                        ->orWhere('alliance_2_id', $allianceId);
                });
            if ($type !== null) {
                $query->where('type', $type);
            }
            $allyIds = [];
            foreach ($query->get(['alliance_1_id', 'alliance_2_id']) as $pact) {
                $allyIds[] = ((int) $pact->alliance_1_id === $allianceId)
                    ? (int) $pact->alliance_2_id
                    : (int) $pact->alliance_1_id;
            }
            self::$pactAllianceIdsCache[$cacheKey] = array_values(array_unique($allyIds));
        }

        return self::$pactAllianceIdsCache[$cacheKey];
    }

    /**
     * Return alliance IDs protected from raids/espionage (active NAP or Defense pact).
     *
     * @return array<int, int>
     */
    public function getProtectedAllianceIds(int $allianceId): array
    {
        return $this->getPactAllianceIds($allianceId, null);
    }

    private BotAiFfiService $botAiFfiService;

    private BotAiTrajectoryLogger $trajectoryLogger;

    private BotFleetDispatchGuard $fleetDispatchGuard;

    public function __construct(
        private FleetMissionService $fleetMissionService,
        private SettingsService $settingsService,
        private CombatSimulatorService $combatSimulatorService,
        private PlanetServiceFactory $planetServiceFactory,
        private PlayerServiceFactory $playerServiceFactory,
        BotAiFfiService|null $botAiFfiService = null,
        BotAiTrajectoryLogger|null $trajectoryLogger = null,
        BotFleetDispatchGuard|null $fleetDispatchGuard = null
    ) {
        $this->botAiFfiService = $botAiFfiService ?? resolve(BotAiFfiService::class);
        $this->trajectoryLogger = $trajectoryLogger ?? resolve(BotAiTrajectoryLogger::class);
        $this->fleetDispatchGuard = $fleetDispatchGuard ?? resolve(BotFleetDispatchGuard::class);
    }

    /**
     * Executes combat and fleet actions for a bot on a given planet.
     *
     * @param PlayerService $player
     * @param PlanetService $planet
     * @param string $profile
     * @param string $subType
     * @param (callable(string): void)|null $logger
     * @return void
     */
    public function processCombatTurn(PlayerService $player, PlanetService $planet, string $profile, string $subType = 'EQUILIBRE', callable|null $logger = null): void
    {
        try {
            $freeSlots = $player->getFleetSlotsMax() - $player->getFleetSlotsInUse();
            if ($freeSlots <= 0) {
                return;
            }

            // 1. Opportunistic Debris Recycling
            $this->harvestNearbyDebris($planet, $player, 5, $logger);

            $freeSlots = $player->getFleetSlotsMax() - $player->getFleetSlotsInUse();
            if ($freeSlots <= 0) {
                return;
            }

            // 2. Active Counter-Espionage (Probe-back)
            if ($planet->getObjectAmount('espionage_probe') > 0) {
                $this->processCounterEspionage($planet, $player, $logger);
            }

            $freeSlots = $player->getFleetSlotsMax() - $player->getFleetSlotsInUse();
            if ($freeSlots <= 0) {
                return;
            }

            // 3. Extended Scan & Espionage (skip passive DEFENSIF bots with no raid fleet so probes aren't wasted)
            $combatShipsOnPlanet = $planet->getObjectAmount('light_fighter')
                + $planet->getObjectAmount('heavy_fighter')
                + $planet->getObjectAmount('cruiser')
                + $planet->getObjectAmount('battle_ship')
                + $planet->getObjectAmount('battlecruiser')
                + $planet->getObjectAmount('destroyer')
                + $planet->getObjectAmount('bomber')
                + $planet->getObjectAmount('reaper');
            $cargosOnPlanet = $planet->getObjectAmount('small_cargo') + $planet->getObjectAmount('large_cargo');
            $allowOffensiveScan = !($subType === BotTurnService::SUBTYPE_DEFENSIVE && $combatShipsOnPlanet < 5 && $cargosOnPlanet < 20);

            if ($allowOffensiveScan && $planet->getObjectAmount('espionage_probe') > 0) {
                $scanRange = max(5, (int) config('bots.scan_system_range', 15));
                $targets = $this->scanGalaxyForTargets($planet, $scanRange, true);
                if (!empty($targets)) {
                    $this->processEspionage($planet, $player, $targets, $logger, $profile !== BotTurnService::PROFILE_RAIDER);
                }
            }

            $freeSlots = $player->getFleetSlotsMax() - $player->getFleetSlotsInUse();
            if ($freeSlots <= 0) {
                return;
            }

            // 4. Evaluate Top-N Raids (reserve 1 fleet slot for fleetsave when > 1 free)
            $maxRaidsCap = max(1, (int) config('bots.max_raids_per_planet', 1));
            $maxRaids = $freeSlots > 1 ? min($freeSlots - 1, $maxRaidsCap) : 1;
            $raidPlans = $this->evaluateTopRaidPlans($player, $planet, $profile, $subType, $maxRaids);
            foreach ($raidPlans as $raidPlan) {
                $currentFreeSlots = $player->getFleetSlotsMax() - $player->getFleetSlotsInUse();
                if ($currentFreeSlots <= 0 || ($maxRaids > 1 && $currentFreeSlots <= 1)) {
                    break;
                }

                // Re-verify live docked ships & deuterium before launching subsequent raids
                $hasShips = true;
                foreach ($raidPlan['units']->units as $unitEntry) {
                    if ($planet->getObjectAmount($unitEntry->unitObject->machine_name) < $unitEntry->amount) {
                        $hasShips = false;
                        break;
                    }
                }
                if (!$hasShips) {
                    continue;
                }

                $consumption = $this->fleetMissionService->calculateConsumption($planet, $raidPlan['units'], $raidPlan['coordinate'], 0, 10.0);
                if ($planet->deuterium()->get() < $consumption) {
                    continue;
                }

                $attackMission = $this->launchAttackAndRecycle($player, $planet, $raidPlan, $logger);
                PlayerService::clearFleetSlotCache();

                if ($attackMission !== null && $this->trajectoryLogger->isEnabled() && $raidPlan['ai_features'] !== []) {
                    $this->trajectoryLogger->recordRaidDispatch(
                        $player->getId(),
                        $planet->getPlanetId(),
                        $raidPlan['coordinate']->asString(),
                        $raidPlan['ai_features'],
                        $raidPlan['expected_loot'],
                        $raidPlan['expected_debris'],
                        $raidPlan['ai_raid_score'],
                        $raidPlan['planet_type']->value,
                        (int) $attackMission->time_arrival
                    );
                }
            }
        } catch (Throwable $e) {
            $this->logJson('BOT_COMBAT_PROCESS_ERROR', [
                'bot_id' => $player->getId(),
                'planet' => $planet->getPlanetName(),
                'profile' => $profile,
            ], $e);
        }
    }

    /**
     * Searches neighboring systems for candidate target planets.
     *
     * @param PlanetService $planet
     * @param int $systemRange
     * @param bool $useCache
     * @return array<int, array{coordinate: Coordinate, user_id: int, username: string, is_inactive: bool, distance: int, is_war_target: bool}>
     */
    public function scanGalaxyForTargets(PlanetService $planet, int $systemRange = 20, bool $useCache = false): array
    {
        $originCoords = $planet->getPlanetCoordinates();
        $minSystem = max(1, $originCoords->system - $systemRange);
        $maxSystem = min($this->settingsService->numberOfSystems(), $originCoords->system + $systemRange);

        $botUser = $planet->getPlayer()?->getUser();
        $botUserId = $botUser ? $botUser->id : 0;
        $botAllianceId = $botUser ? $botUser->alliance_id : null;
        $scanKey = "{$botUserId}:{$originCoords->galaxy}:{$minSystem}:{$maxSystem}";

        if ($useCache && isset(self::$galaxyScanTargetsCache[$scanKey])) {
            return self::$galaxyScanTargetsCache[$scanKey];
        }

        $planetModels = Planet::with(['user.highscore', 'user.roles'])
            ->where('galaxy', $originCoords->galaxy)
            ->whereBetween('system', [$minSystem, $maxSystem])
            ->where('planet_type', PlanetType::Planet->value)
            ->where('destroyed', 0)
            ->where('user_id', '!=', $botUserId)
            ->get();

        $enemyAllianceIds = $botAllianceId !== null ? $this->getEnemyAllianceIds((int) $botAllianceId) : [];
        $protectedAllianceIds = $botAllianceId !== null ? $this->getProtectedAllianceIds((int) $botAllianceId) : [];

        $targets = [];

        // Prefetch active mission coordinates in a single query to eliminate N+1 overhead
        $activeMissionCoords = array_fill_keys(
            FleetMission::where('user_id', $botUserId)
                ->where('galaxy_to', $originCoords->galaxy)
                ->whereBetween('system_to', [$minSystem, $maxSystem])
                ->where('processed', 0)
                ->where('canceled', 0)
                ->selectRaw("CONCAT(system_to, ':', position_to) as coord_key")
                ->pluck('coord_key')
                ->toArray(),
            true
        );

        $protectAdmins = $this->settingsService->botProtectAdmins();
        $noobProtectionEnabled = $this->settingsService->noobProtectionEnabled();
        $noobCutoff = $this->settingsService->noobProtectionPoints();
        $noobFactorLow = $this->settingsService->noobProtectionFactorLow();
        $noobFactorHigh = $this->settingsService->noobProtectionFactorHigh();
        $botPlayer = $planet->getPlayer();
        $botGeneralPoints = $botPlayer !== null ? $botPlayer->getCachedGeneralScore() : 0;
        $now = now();

        foreach ($planetModels as $planetModel) {
            $targetUser = $planetModel->user;
            if ($targetUser === null || $targetUser->vacation_mode) {
                continue;
            }

            // Admin players are protected only if the setting is enabled (roles eager-loaded)
            if ($protectAdmins && $targetUser->hasRole('admin')) {
                continue;
            }

            // Alliance check (don't spy or attack alliance members or NAP/Defense pact allies)
            if ($botAllianceId !== null && $targetUser->alliance_id !== null) {
                if ($botAllianceId === $targetUser->alliance_id || in_array((int) $targetUser->alliance_id, $protectedAllianceIds, true)) {
                    continue;
                }
            }

            // Inactive player check (last activity older than 7 days)
            $isInactive = false;
            if ($targetUser->time !== null) {
                $lastActivity = is_numeric($targetUser->time)
                    ? Date::createFromTimestamp((int) $targetUser->time)
                    : Date::parse($targetUser->time);
                $isInactive = $lastActivity->diffInDays($now) >= 7;
            }

            // Newbie protection check using eager-loaded highscore (zero per-neighbor PlayerService allocations)
            if ($noobProtectionEnabled && $botPlayer !== null && !$isInactive && !$targetUser->isOutlaw()) {
                /** @var Highscore|null $targetHighscore */
                $targetHighscore = $targetUser->highscore;
                $targetPoints = (int) ($targetHighscore->general ?? 0);
                if ($targetPoints < $noobCutoff && $botGeneralPoints > $targetPoints) {
                    $factor = $targetPoints < 50000 ? $noobFactorLow : $noobFactorHigh;
                    if ($factor > 0 && $targetPoints < ($botGeneralPoints / $factor)) {
                        continue;
                    }
                }
            }

            // Check if we already have an active mission towards this planet (O(1) memory lookup)
            $coordKey = "{$planetModel->system}:{$planetModel->planet}";
            if (isset($activeMissionCoords[$coordKey])) {
                continue;
            }

            $targetCoord = new Coordinate($planetModel->galaxy, $planetModel->system, $planetModel->planet);
            $distance = $this->fleetMissionService->calculateFleetMissionDistance($planet, $targetCoord);

            $isWarTarget = ($targetUser->alliance_id !== null && in_array($targetUser->alliance_id, $enemyAllianceIds, true));

            $targets[] = [
                'coordinate' => $targetCoord,
                'user_id' => $targetUser->id,
                'username' => $targetUser->username,
                'is_inactive' => $isInactive,
                'distance' => $distance,
                'is_war_target' => $isWarTarget,
            ];
        }

        // Sort by inactive first, then active war targets, then distance ascending
        usort($targets, function ($a, $b) {
            if ($a['is_inactive'] !== $b['is_inactive']) {
                return $a['is_inactive'] ? -1 : 1;
            }
            if ($a['is_war_target'] !== $b['is_war_target']) {
                return $a['is_war_target'] ? -1 : 1;
            }
            return $a['distance'] <=> $b['distance'];
        });

        if ($useCache) {
            self::$galaxyScanTargetsCache[$scanKey] = $targets;
        }

        return $targets;
    }

    /**
     * Dispatches espionage probes toward the top candidate targets.
     *
     * @param PlanetService $planet
     * @param PlayerService $player
     * @param array<int, array{coordinate: Coordinate, user_id: int, username: string, is_inactive: bool, distance: int, is_war_target?: bool}> $targets
     * @param (callable(string): void)|null $logger
     * @return void
     */
    public function processEspionage(PlanetService $planet, PlayerService $player, array $targets, callable|null $logger = null, bool $conservativeProbes = false): void
    {
        $availableProbes = $planet->getObjectAmount('espionage_probe');
        if ($availableProbes < 1) {
            return;
        }

        $freeSlots = $player->getFleetSlotsMax() - $player->getFleetSlotsInUse();
        if ($freeSlots <= 0) {
            return;
        }

        $availableSpySlots = $freeSlots > 1 ? ($freeSlots - 1) : $freeSlots;
        $maxSpyCap = max(1, (int) config('bots.max_spy_waves_per_planet', 2));
        if ($this->botAiFfiService->getMode() === 'autonomous') {
            $aggression = (float) ($this->botAiFfiService->getLastStrategy()['fleet_aggression'] ?? 0.5);
            $maxSpyCap = max(1, (int) round($maxSpyCap * (0.35 + (0.65 * $aggression))));
        }
        $maxEspionageMissions = min($availableSpySlots, $maxSpyCap, count($targets));
        $sentCount = 0;

        // Preload recently espionaged coordinates (last 60 min) in a single query before looping
        $recentlySpiedCoords = [];
        $recentReportIds = Message::where('user_id', $player->getId())
            ->whereNotNull('espionage_report_id')
            ->where('created_at', '>=', Date::now()->subMinutes(60))
            ->pluck('espionage_report_id')
            ->toArray();

        if (!empty($recentReportIds)) {
            $recentReports = EspionageReport::whereIn('id', $recentReportIds)
                ->get(['planet_galaxy', 'planet_system', 'planet_position']);
            foreach ($recentReports as $recentReport) {
                $recentlySpiedCoords["{$recentReport->planet_galaxy}:{$recentReport->planet_system}:{$recentReport->planet_position}"] = true;
            }
        }

        foreach ($targets as $target) {
            if ($sentCount >= $maxEspionageMissions || $availableProbes < 1) {
                break;
            }

            $targetCoord = $target['coordinate'];
            $coordKey = "{$targetCoord->galaxy}:{$targetCoord->system}:{$targetCoord->position}";

            // Skip if recently espionaged by this player within the last 60 minutes or already targeted this turn
            if (isset($recentlySpiedCoords[$coordKey]) || isset(self::$galaxyScanTargetsCache["dispatched:{$player->getId()}:{$coordKey}"])) {
                continue;
            }

            $probeObject = ObjectService::getUnitObjectByMachineName('espionage_probe');
            $probesToSend = $this->resolveProbesPerWave($availableProbes, $conservativeProbes);

            $units = new UnitCollection();
            $units->addUnit($probeObject, $probesToSend);

            if (!$this->fleetDispatchGuard->canDispatch($planet, $targetCoord, PlanetType::Planet, 6, $units, null, 10.0, 0)) {
                continue;
            }

            try {
                $this->fleetMissionService->createNewFromPlanet(
                    planet: $planet,
                    targetCoordinate: $targetCoord,
                    targetType: PlanetType::Planet,
                    missionType: 6, // Espionage
                    units: $units,
                    resources: new Resources(0, 0, 0, 0),
                    speedPercent: 10.0,
                    holdingHours: 0,
                    parent_id: 0,
                    retreatAfterDefenderRetreat: false
                );

                self::$galaxyScanTargetsCache["dispatched:{$player->getId()}:{$coordKey}"] = [];
                PlayerService::clearFleetSlotCache();
                $availableProbes -= $probesToSend;
                $sentCount++;

                if ($logger) {
                    $logger("   🛰️ Espionnage automatique : {$probesToSend}x sondes vers {$targetCoord->asString()} ({$target['username']})");
                }

                $this->logJson('BOT_ACTION_ESPIONAGE', [
                    'bot' => $player->getUsername(),
                    'planet' => $planet->getPlanetName(),
                    'target' => $targetCoord->asString(),
                    'target_user' => $target['username'],
                    'probes' => $probesToSend,
                ]);
            } catch (Throwable $e) {
                $this->logJson('BOT_ESPIONAGE_ERROR', [
                    'planet' => $planet->getPlanetName(),
                    'target' => $targetCoord->asString(),
                ], $e);
            }
        }
    }

    /**
     * Counter-espionage retaliation (probe-back) if the bot was scanned recently.
     *
     * @param PlanetService $planet
     * @param PlayerService $player
     * @param (callable(string): void)|null $logger
     * @return void
     */
    public function processCounterEspionage(PlanetService $planet, PlayerService $player, callable|null $logger = null): void
    {
        $playerId = $player->getId();
        if (!isset(self::$counterEspionageMessagesCache[$playerId])) {
            $cutoff = Date::now()->subHours(2);
            self::$counterEspionageMessagesCache[$playerId] = Message::where('user_id', $playerId)
                ->where('key', 'espionage_detected')
                ->where('created_at', '>=', $cutoff)
                ->orderByDesc('id')
                ->limit(5)
                ->get();
        }
        $recentSpyMessages = self::$counterEspionageMessagesCache[$playerId];

        if ($recentSpyMessages->isEmpty()) {
            return;
        }

        $availableProbes = $planet->getObjectAmount('espionage_probe');
        if ($availableProbes <= 0) {
            return;
        }

        if (($player->getFleetSlotsMax() - $player->getFleetSlotsInUse()) <= 0) {
            return;
        }

        foreach ($recentSpyMessages as $msg) {
            $params = $msg->params ?? [];
            $attackerName = $params['attacker_name'] ?? null;
            if (!$attackerName) {
                continue;
            }

            $attackerUser = User::where('username', $attackerName)->first();
            if (!$attackerUser || $attackerUser->id === $player->getId()) {
                continue;
            }

            // Find attacker's main or nearest planet
            $attackerPlanet = Planet::where('user_id', $attackerUser->id)
                ->where('planet_type', PlanetType::Planet->value)
                ->first();

            if (!$attackerPlanet) {
                continue;
            }

            $targetCoord = new Coordinate($attackerPlanet->galaxy, $attackerPlanet->system, $attackerPlanet->planet);

            // Check if already spying this target
            $activeMission = FleetMission::where('user_id', $player->getId())
                ->where('galaxy_to', $targetCoord->galaxy)
                ->where('system_to', $targetCoord->system)
                ->where('position_to', $targetCoord->position)
                ->where('mission_type', 6) // Espionage
                ->where('processed', 0)
                ->where('canceled', 0)
                ->exists();

            if ($activeMission) {
                continue;
            }

            $probeObject = ObjectService::getUnitObjectByMachineName('espionage_probe');
            $probesToSend = $this->resolveProbesPerWave($availableProbes, true);
            $units = new UnitCollection();
            $units->addUnit($probeObject, $probesToSend);

            if (!$this->fleetDispatchGuard->canDispatch($planet, $targetCoord, PlanetType::Planet, 6, $units, null, 10.0, 0)) {
                continue;
            }

            try {
                $this->fleetMissionService->createNewFromPlanet(
                    planet: $planet,
                    targetCoordinate: $targetCoord,
                    targetType: PlanetType::Planet,
                    missionType: 6,
                    units: $units,
                    resources: new Resources(0, 0, 0, 0),
                    speedPercent: 10.0,
                    holdingHours: 0,
                    parent_id: 0,
                    retreatAfterDefenderRetreat: false
                );

                PlayerService::clearFleetSlotCache();
                $availableProbes -= $probesToSend;

                if ($logger) {
                    $logger("   🛰️ [Contre-Espionnage v2] Riposte de sondage vers {$targetCoord->asString()} ({$attackerName})");
                }
                break;
            } catch (Throwable $e) {
                // Ignore probe-back dispatch errors
            }
        }
    }

    /**
     * Analyzes recent espionage reports and evaluates the highest-profit raid.
     *
     * @param PlayerService $player
     * @param PlanetService $planet
     * @param string $profile
     * @param string $subType
     * @return array{coordinate: Coordinate, planet_type: PlanetType, units: UnitCollection, expected_loot: int, expected_debris: int, target_user_id: int, is_war_target?: bool, score?: float, ai_features?: array<int, float>, ai_raid_score?: float}|null
     */
    public function evaluateRaidProfitability(PlayerService $player, PlanetService $planet, string $profile, string $subType = 'EQUILIBRE'): array|null
    {
        $topPlans = $this->evaluateTopRaidPlans($player, $planet, $profile, $subType, 1);

        return $topPlans[0] ?? null;
    }

    /**
     * Evaluates and ranks up to N profitable simulated raid opportunities.
     *
     * @param PlayerService $player
     * @param PlanetService $planet
     * @param string $profile
     * @param string $subType
     * @param int $maxPlans
     * @return array<int, array{coordinate: Coordinate, planet_type: PlanetType, units: UnitCollection, expected_loot: int, expected_debris: int, target_user_id: int, is_war_target: bool, score: float, ai_features: array<int, float>, ai_raid_score: float}>
     */
    public function evaluateTopRaidPlans(PlayerService $player, PlanetService $planet, string $profile, string $subType = 'EQUILIBRE', int $maxPlans = 5): array
    {
        $availableSmallCargo = $planet->getObjectAmount('small_cargo');
        $availableLargeCargo = $planet->getObjectAmount('large_cargo');
        if ($availableSmallCargo === 0 && $availableLargeCargo === 0 && $profile !== BotTurnService::PROFILE_RAIDER) {
            return [];
        }

        // Memoize reports at request level per player to avoid repeating queries across all planets
        $playerId = $player->getId();
        if (!array_key_exists($playerId, self::$reportsCache)) {
            $reportIds = Message::where('user_id', $playerId)
                ->whereNotNull('espionage_report_id')
                ->where('created_at', '>=', Date::now()->subHours(12))
                ->pluck('espionage_report_id')
                ->toArray();

            if (empty($reportIds)) {
                self::$reportsCache[$playerId] = [];
            } else {
                $reports = EspionageReport::whereIn('id', $reportIds)
                    ->orderBy('created_at', 'desc')
                    ->get();

                $latestReports = [];
                foreach ($reports as $report) {
                    $key = "{$report->planet_galaxy}:{$report->planet_system}:{$report->planet_position}:{$report->planet_type}";
                    if (!isset($latestReports[$key])) {
                        $latestReports[$key] = $report;
                    }
                }
                self::$reportsCache[$playerId] = $latestReports;
            }
        }

        $latestReports = self::$reportsCache[$playerId];
        if (empty($latestReports)) {
            return [];
        }

        // Prefetch active attacks in a single query to eliminate N+1 exists() calls
        $activeAttacks = array_fill_keys(
            FleetMission::where('user_id', $playerId)
                ->where('mission_type', 1) // Attack
                ->where('processed', 0)
                ->where('canceled', 0)
                ->selectRaw("CONCAT(galaxy_to, ':', system_to, ':', position_to) as coord_key")
                ->pluck('coord_key')
                ->toArray(),
            true
        );

        $ownCoords = [];
        foreach ($player->planets->all() as $p) {
            $ownCoords[$p->getPlanetCoordinates()->asString()] = true;
        }

        // Prevent continuous 10s-tick bashing on stale espionage reports (15m cooldown, <= 6 hits/24h, must re-spy after attack)
        $recentCompletedAttacks = [];
        $recentAttackRows = FleetMission::where('user_id', $playerId)
            ->where('mission_type', 1) // Attack
            ->where('processed', 1)
            ->where('canceled', 0)
            ->where('time_arrival', '>=', Date::now()->subHours(24)->timestamp)
            ->selectRaw("CONCAT(galaxy_to, ':', system_to, ':', position_to) as coord_key, MAX(time_arrival) as last_arrival, COUNT(*) as hit_count")
            ->groupBy('galaxy_to', 'system_to', 'position_to')
            ->toBase()
            ->get();
        foreach ($recentAttackRows as $recentRow) {
            /** @var object{coord_key: string|null, last_arrival: int|string, hit_count: int|string} $recentRow */
            if ($recentRow->coord_key === null) {
                continue;
            }
            $recentCompletedAttacks[(string) $recentRow->coord_key] = [
                'last_arrival' => (int) $recentRow->last_arrival,
                'hit_count' => (int) $recentRow->hit_count,
            ];
        }
        $cooldownSec = max(60, (int) config('bots.raid_target_cooldown_seconds', 900));
        $maxHits24h = max(1, (int) config('bots.max_raids_per_target_24h', 6));
        $nowTs = (int) Date::now()->timestamp;

        $attackMission = resolve(AttackMission::class);
        $candidatePlans = [];

        foreach ($latestReports as $report) {
            $targetCoordKey = "{$report->planet_galaxy}:{$report->planet_system}:{$report->planet_position}";

            // Check if attack already active towards this planet (O(1) memory lookup)
            if (isset($activeAttacks[$targetCoordKey])) {
                continue;
            }

            // Cannot raid own planets (in-memory lookup)
            if (isset($ownCoords[$targetCoordKey])) {
                continue;
            }

            // Anti-bashing cooldown & stale-report guard: must re-spy after last raid landed
            if (isset($recentCompletedAttacks[$targetCoordKey])) {
                $hist = $recentCompletedAttacks[$targetCoordKey];
                $lastArrival = $hist['last_arrival'];
                $reportTs = $report->created_at !== null ? (int) $report->created_at->timestamp : 0;
                if (
                    $hist['hit_count'] >= $maxHits24h
                    || ($nowTs - $lastArrival) < $cooldownSec
                    || $lastArrival >= $reportTs
                ) {
                    continue;
                }
            }

            // Calculate lootable resources (50% standard pillage)
            $metal = (int)($report->resources['metal'] ?? 0);
            $crystal = (int)($report->resources['crystal'] ?? 0);
            $deut = (int)($report->resources['deuterium'] ?? 0);

            $lootMetal = (int)floor($metal * 0.5);
            $lootCrystal = (int)floor($crystal * 0.5);
            $lootDeut = (int)floor($deut * 0.5);
            $totalLoot = $lootMetal + $lootCrystal + $lootDeut;

            // Defense & Ships evaluation: never treat unrevealed null espionage fields as undefended frigos
            if (!is_array($report->defense) || !is_array($report->ships)) {
                continue;
            }
            $defenseUnits = $report->defense;
            $shipUnits = $report->ships;
            $totalDefense = array_sum($defenseUnits);
            $totalShips = array_sum($shipUnits);

            $isPureFrigo = ($totalDefense === 0 && $totalShips === 0);

            // Filter targets according to bot profile & sub-type BEFORE instantiating any model
            if ($subType === BotTurnService::SUBTYPE_DEFENSIVE) {
                if (!$isPureFrigo || $totalLoot < 15000) {
                    continue;
                }
            } elseif ($subType === BotTurnService::SUBTYPE_OFFENSIVE) {
                if ($isPureFrigo && $totalLoot < 2500) {
                    continue;
                }
                if (!$isPureFrigo && $totalLoot < 8000) {
                    continue;
                }
            } else { // EQUILIBRE
                if ($profile === BotTurnService::PROFILE_MINER || $profile === BotTurnService::PROFILE_SCIENTIST) {
                    if (!$isPureFrigo || $totalLoot < 10000) {
                        continue;
                    }
                } else { // RAIDER
                    if ($isPureFrigo && $totalLoot < 5000) {
                        continue;
                    }
                    if (!$isPureFrigo && $totalLoot < 15000) {
                        continue;
                    }
                }
            }

            // Target is profitable: instantiate target planet service (cached across same bot turn)
            $targetCoord = new Coordinate($report->planet_galaxy, $report->planet_system, $report->planet_position);
            $cacheKey = "{$report->planet_galaxy}:{$report->planet_system}:{$report->planet_position}:{$report->planet_type}";
            if (!array_key_exists($cacheKey, self::$targetPlanetsCache)) {
                $targetType = PlanetType::from($report->planet_type);
                self::$targetPlanetsCache[$cacheKey] = $this->planetServiceFactory->makeForCoordinate($targetCoord, true, $targetType);
            }
            $targetPlanet = self::$targetPlanetsCache[$cacheKey];

            // 1. Verify target planet exists and is not destroyed
            if ($targetPlanet === null || $targetPlanet->isDestroyed()) {
                continue;
            }

            // 2. Cannot raid own planets
            if ($targetPlanet->getPlayer()?->getId() === $player->getId()) {
                continue;
            }

            // 3. Cannot raid players in vacation mode
            if ($targetPlanet->getPlayer()?->isInVacationMode()) {
                continue;
            }

            // 4. Alliance check (don't raid alliance members) + admin protection
            $botAllianceId = $player->getUser()->alliance_id;
            $targetUser = $targetPlanet->getPlayer()?->getUser();
            if ($targetUser !== null) {
                // Admin players are protected only if the setting is enabled
                if ($this->settingsService->botProtectAdmins() && ($targetUser->hasRole('admin') || $targetUser->username === 'Legor')) {
                    continue;
                }
                if ($botAllianceId !== null && $targetUser->alliance_id !== null) {
                    if ($targetUser->alliance_id === $botAllianceId || in_array((int) $targetUser->alliance_id, $this->getProtectedAllianceIds((int) $botAllianceId), true)) {
                        continue;
                    }
                }
                // Newbie protection check: do not raid protected newbies
                if ($targetPlanet->getPlayer() !== null && $targetPlanet->getPlayer()->isNewbie($player)) {
                    continue;
                }
            }

            // Active targets can quickly rebuild fleet/defense: reject stale espionage reports (> 2h)
            $isTargetInactive = $targetUser !== null ? (bool) ($targetUser->is_inactive ?? false) : false;
            if (!$isTargetInactive && $report->created_at !== null && $report->created_at->lt(Date::now()->subHours(2))) {
                continue;
            }

            // Fleet composition calculation for raid
            $raidUnits = new UnitCollection();
            $availableSmallCargo = $planet->getObjectAmount('small_cargo');
            $availableLargeCargo = $planet->getObjectAmount('large_cargo');

            $smallCargoObj = ObjectService::getUnitObjectByMachineName('small_cargo');
            $largeCargoObj = ObjectService::getUnitObjectByMachineName('large_cargo');

            $smallCargoCap = $smallCargoObj->properties->capacity->calculate($player)->totalValue;
            $largeCargoCap = $largeCargoObj->properties->capacity->calculate($player)->totalValue;

            $neededCapacity = $totalLoot;
            $allocatedCapacity = 0;

            // Allocate Large Cargos first
            if ($availableLargeCargo > 0 && $largeCargoCap > 0) {
                $neededLarge = (int)ceil(($neededCapacity - $allocatedCapacity) / $largeCargoCap);
                $sendLarge = min($availableLargeCargo, $neededLarge);
                if ($sendLarge > 0) {
                    $raidUnits->addUnit($largeCargoObj, $sendLarge);
                    $allocatedCapacity += $sendLarge * $largeCargoCap;
                }
            }

            // Allocate Small Cargos if capacity remains
            if ($allocatedCapacity < $neededCapacity && $availableSmallCargo > 0 && $smallCargoCap > 0) {
                $neededSmall = (int)ceil(($neededCapacity - $allocatedCapacity) / $smallCargoCap);
                $sendSmall = min($availableSmallCargo, $neededSmall);
                if ($sendSmall > 0) {
                    $raidUnits->addUnit($smallCargoObj, $sendSmall);
                    $allocatedCapacity += $sendSmall * $smallCargoCap;
                }
            }

            if ($raidUnits->getAmount() === 0) {
                continue;
            }

            // Add Counter-Prioritized Combat Escort (scaled by neural fleet_aggression only in active/autonomous mode)
            $expectedDebris = $totalShips > 0 ? (int) ($totalShips * 10000 * 0.3) : 0;
            $lastAggression = $this->botAiFfiService->isActiveOrAutonomous()
                ? (float) ($this->botAiFfiService->getLastStrategy()['fleet_aggression'] ?? 0.5)
                : 0.5;
            $escortCount = $this->allocateCombatEscort(
                $planet,
                $raidUnits,
                $shipUnits,
                $defenseUnits,
                $profile,
                $totalShips,
                $totalDefense,
                $lastAggression
            );

            if (!$isPureFrigo && $escortCount === 0) {
                continue;
            }

            $attackerLoss = 0.0;
            if (!$isPureFrigo && ($totalShips > 0 || $totalDefense > 0)) {
                $attackerShipsMap = [];
                foreach ($raidUnits->units as $unitEntry) {
                    $attackerShipsMap[$unitEntry->unitObject->machine_name] = $unitEntry->amount;
                }

                $defenderResearch = is_array($report->research) ? $report->research : [];
                $simParams = [
                    'attacker_ships' => $attackerShipsMap,
                    'defender_ships' => $shipUnits,
                    'defender_defense' => $defenseUnits,
                    'attacker_tech' => [
                        'weapon_technology' => $player->getResearchLevel('weapon_technology'),
                        'shielding_technology' => $player->getResearchLevel('shielding_technology'),
                        'armor_technology' => $player->getResearchLevel('armor_technology'),
                    ],
                    'defender_tech' => [
                        'weapon_technology' => (int) ($defenderResearch['weapon_technology'] ?? 0),
                        'shielding_technology' => (int) ($defenderResearch['shielding_technology'] ?? 0),
                        'armor_technology' => (int) ($defenderResearch['armor_technology'] ?? 0),
                    ],
                    'target_resources' => [
                        'metal' => $metal,
                        'crystal' => $crystal,
                        'deuterium' => $deut,
                    ],
                ];

                try {
                    $simResult = $this->combatSimulatorService->simulate(
                        clone $player,
                        $simParams,
                        1
                    );

                    $winRate = (float) ($simResult['win_rate'] ?? 0);
                    $attackerLoss = (float) ($simResult['attacker_losses']['total'] ?? 0);
                    $simDebris = (float) ($simResult['debris']['total'] ?? 0);
                    if ($simDebris > 0) {
                        $expectedDebris = (int) round($simDebris);
                    }

                    if ($winRate < 80.0 || $attackerLoss > (($totalLoot + $expectedDebris) * 0.25)) {
                        continue;
                    }
                } catch (Throwable) {
                    continue;
                }
            }

            $targetCoord = new Coordinate($report->planet_galaxy, $report->planet_system, $report->planet_position);
            $consumption = $this->fleetMissionService->calculateConsumption($planet, $raidUnits, $targetCoord, 0, 10.0);

            if ($planet->deuterium()->get() < $consumption) {
                continue;
            }

            $netProfit = $totalLoot + $expectedDebris - $consumption - $attackerLoss;
            if ($netProfit <= 0) {
                continue;
            }

            $targetUser ??= ($report->planet_user_id !== null ? $this->playerServiceFactory->make($report->planet_user_id)->getUser() : null);
            $isInactive = $targetUser !== null ? (bool) ($targetUser->is_inactive ?? false) : false;
            $safetyMultiplier = $isInactive ? 1.5 : ($isPureFrigo ? 1.1 : 0.85);

            $isWarTarget = $botAllianceId !== null
                && $targetUser !== null
                && $targetUser->alliance_id !== null
                && in_array((int) $targetUser->alliance_id, $this->getEnemyAllianceIds((int) $botAllianceId), true);

            if ($isWarTarget) {
                $botAllianceClass = $botAllianceId !== null ? Alliance::where('id', (int) $botAllianceId)->value('alliance_class') : null;
                $isWarrior = $botAllianceClass === AllianceClass::WARRIOR
                    || (is_numeric($botAllianceClass) && (int) $botAllianceClass === AllianceClass::WARRIOR->value);
                $safetyMultiplier *= $isWarrior ? 1.8 : 1.5; // War focus priority bonus (boosted for WARRIOR class)
            }

            $distance = $this->fleetMissionService->calculateFleetMissionDistance($planet, $targetCoord);
            $score = (float)(($netProfit * $safetyMultiplier) / max(1, $distance / 100));

            $aiMode = $this->botAiFfiService->getMode();
            $captureRaidFeatures = $this->trajectoryLogger->isEnabled();
            $aiFeatures = [];
            $aiRaidScore = 0.0;
            if ($aiMode !== 'off' || $captureRaidFeatures) {
                $raidContext = new BotContext(
                    botId: $player->getId(),
                    botName: $player->getUsername(),
                    planetId: $planet->getPlanetId(),
                    planetName: $planet->getPlanetName(),
                    profile: $profile,
                    playerService: $player,
                    planetService: $planet,
                    characterClass: $player->getUser()->character_class ?? 0,
                    subType: $subType
                );
                $heavyDefCount = ($defenseUnits['plasma_turret'] ?? 0) + ($defenseUnits['gauss_cannon'] ?? 0) + ($defenseUnits['heavy_laser'] ?? 0);
                $capitalShipCount = ($shipUnits['battle_ship'] ?? 0) + ($shipUnits['battlecruiser'] ?? 0) + ($shipUnits['destroyer'] ?? 0) + ($shipUnits['bomber'] ?? 0) + ($shipUnits['deathstar'] ?? 0);
                $raidExtra = [
                    'expected_loot' => $totalLoot,
                    'expected_debris' => $expectedDebris,
                    'target_defense_units' => $totalDefense,
                    'target_ship_units' => $totalShips,
                    'heavy_defense_units' => $heavyDefCount,
                    'capital_ship_units' => $capitalShipCount,
                    'fuel_cost' => $consumption,
                    'is_inactive' => $isInactive,
                    'is_war_target' => $isWarTarget,
                    'distance' => $distance,
                ];
                if ($captureRaidFeatures) {
                    $aiFeatures = $this->botAiFfiService->extractFeatures($raidContext, $raidExtra);
                }
                if ($aiMode !== 'off') {
                    $prediction = $this->botAiFfiService->predict($raidContext, $raidExtra);
                    if ($prediction !== null) {
                        $aiRaidScore = $prediction['raid_score'];
                        $phpRaidScore = $score;

                        if ($aiMode === 'autonomous') {
                            // Use macro-derived fleet_aggression & V14 war_posture (raid queries zero-pad action signals)
                            $lastStrategy = $this->botAiFfiService->getLastStrategy();
                            $aggression = (float) ($lastStrategy['fleet_aggression'] ?? 0.5);
                            $warPosture = (float) ($lastStrategy['war_posture'] ?? 0.5);
                            $vetoThreshold = -0.35 + ((1.0 - $aggression) * 0.45) - ($isWarTarget ? ($warPosture * 0.15) : 0.0);
                            if (!$isPureFrigo && $aiRaidScore < $vetoThreshold) {
                                continue;
                            }
                            $warBoost = $isWarTarget ? (1.0 + (0.35 * $warPosture)) : 1.0;
                            $score = max(1.0, ($aiRaidScore + 1.0) * 5000.0) * $warBoost * (log1p(max(0.0, $netProfit)) / max(1.0, $distance / 100.0));
                            if (config('bots.ai_shadow_log', true)) {
                                $decisionJson = json_encode([
                                    'timestamp' => Date::now()->format('Y-m-d H:i:s'),
                                    'event' => 'BOT_AI_RAID_DECISION',
                                    'ai_version' => BotAiFfiService::getModelBuildVersion(),
                                    'mode' => BotAiFfiService::AUTONOMOUS_MODE_TAG,
                                    'bot' => $player->getUsername(),
                                    'bot_id' => $playerId,
                                    'planet' => $planet->getPlanetName(),
                                    'profile' => $profile,
                                    'sub_type' => $subType,
                                    'target' => $targetCoord->asString(),
                                    'ai_raid_score' => round($aiRaidScore, 4),
                                    'fleet_aggression' => round($aggression, 4),
                                    'veto_threshold' => round($vetoThreshold, 4),
                                    'final_score' => round($score, 2),
                                    'expected_loot' => $totalLoot,
                                    'latency_us' => $prediction['latency_us'],
                                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                                if ($decisionJson !== false) {
                                    Log::channel('bots')->info($decisionJson);
                                }
                            }
                        } else {
                            $raidWeight = (float) config('bots.ai_raid_blend_weight', 0.25);
                            $aiFactor = 1.0 + ($aiRaidScore * $raidWeight);
                            if ($aiMode === 'active') {
                                $score *= max(0.5, min(1.5, $aiFactor));
                            }
                            if (config('bots.ai_shadow_log', true)) {
                                $shadowJson = json_encode([
                                    'timestamp' => Date::now()->format('Y-m-d H:i:s'),
                                    'event' => 'BOT_AI_RAID_SHADOW',
                                    'mode' => $aiMode,
                                    'bot' => $player->getUsername(),
                                    'bot_id' => $playerId,
                                    'planet' => $planet->getPlanetName(),
                                    'profile' => $profile,
                                    'sub_type' => $subType,
                                    'target' => $targetCoord->asString(),
                                    'php_score' => round($phpRaidScore, 2),
                                    'final_score' => round($score, 2),
                                    'ai_raid_score' => round($aiRaidScore, 4),
                                    'ai_factor' => round($aiFactor, 4),
                                    'latency_us' => $prediction['latency_us'],
                                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                                if ($shadowJson !== false) {
                                    Log::channel('bots')->info($shadowJson);
                                }
                            }
                        }
                    }
                }
            }

            if ($score > 0 && $report->planet_user_id !== null) {
                $targetType = PlanetType::from($report->planet_type);
                if (!$attackMission->isMissionPossible($planet, $targetCoord, $targetType, $raidUnits)->possible) {
                    continue;
                }

                $candidatePlans[] = [
                    'coordinate' => $targetCoord,
                    'planet_type' => $targetType,
                    'units' => $raidUnits,
                    'expected_loot' => $totalLoot,
                    'expected_debris' => $expectedDebris,
                    'target_user_id' => (int) $report->planet_user_id,
                    'is_war_target' => $isWarTarget,
                    'score' => $score,
                    'ai_features' => $aiFeatures,
                    'ai_raid_score' => $aiRaidScore,
                ];
            }
        }

        usort($candidatePlans, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_slice($candidatePlans, 0, max(1, $maxPlans));
    }

    /**
     * Launches the raid attack and synchronized debris recycling when applicable.
     *
     * @param PlayerService $player
     * @param PlanetService $planet
     * @param array{coordinate: Coordinate, planet_type: PlanetType, units: UnitCollection, expected_loot: int, expected_debris: int, target_user_id: int, is_war_target?: bool, score?: float, ai_features?: array<int, float>, ai_raid_score?: float} $raidPlan
     * @param (callable(string): void)|null $logger
     * @return FleetMission|null Dispatched attack mission, or null if aborted/failed.
     */
    public function launchAttackAndRecycle(PlayerService $player, PlanetService $planet, array $raidPlan, callable|null $logger = null): FleetMission|null
    {
        $freeSlots = $player->getFleetSlotsMax() - $player->getFleetSlotsInUse();
        if ($freeSlots <= 0) {
            return null;
        }

        $targetCoord = $raidPlan['coordinate'];
        $units = $raidPlan['units'];

        // Verify target planet still exists and mission is still legal before dispatching
        $targetPlanet = $this->planetServiceFactory->makeForCoordinate($targetCoord, true, $raidPlan['planet_type']);
        if ($targetPlanet === null || $targetPlanet->isDestroyed() || $targetPlanet->getPlayer()?->isInVacationMode()) {
            return null;
        }

        if (!$this->fleetDispatchGuard->canDispatch($planet, $targetCoord, $raidPlan['planet_type'], 1, $units, null, 10.0, 0)) {
            return null;
        }

        $attackMission = null;
        try {
            // 0. Soften target defenses with Interplanetary Missiles (MIP) if available and in range
            $availableMips = $planet->getObjectAmount('interplanetary_missile');
            $missileRange = $player->getMissileRange();
            $originCoords = $planet->getPlanetCoordinates();
            $distance = abs($originCoords->system - $targetCoord->system);

            if ($availableMips > 0 && $originCoords->galaxy === $targetCoord->galaxy && $distance <= $missileRange) {
                $mipsToSend = min($availableMips, 5); // volley of up to 5 missiles
                $universeSpeed = 1;
                $flightTime = (int)((30 + 60 * $distance) / $universeSpeed);

                $missileMission = new FleetMission();
                $missileMission->user_id = $player->getId();
                $missileMission->planet_id_from = $planet->getPlanetId();
                $missileMission->planet_id_to = $targetPlanet->getPlanetId();
                $missileMission->galaxy_from = $originCoords->galaxy;
                $missileMission->system_from = $originCoords->system;
                $missileMission->position_from = $originCoords->position;
                $missileMission->galaxy_to = $targetCoord->galaxy;
                $missileMission->system_to = $targetCoord->system;
                $missileMission->position_to = $targetCoord->position;
                $missileMission->type_from = $planet->getPlanetType()->value;
                $missileMission->mission_type = 10; // Missile attack
                $missileMission->time_departure = time();
                $missileMission->time_arrival = time() + $flightTime;
                $missileMission->time_arrival_ms = (time() + $flightTime) * 1000;
                $missileMission->canceled = 0;
                $missileMission->processed = 0;
                $missileMission->interplanetary_missile = $mipsToSend;
                $missileMission->target_priority = 0; // Primary defenses (Rocket launcher)
                $missileMission->save();

                $planet->removeUnit('interplanetary_missile', $mipsToSend);
                $planet->save();

                if ($logger) {
                    $logger("   🚀 [Frappe MIP] Tir tactique de {$mipsToSend}x missiles interplanétaires vers {$targetCoord->asString()} pour affaiblir les défenses");
                }
            }

            // 1. Dispatch Attack Mission
            /** @var FleetMission $attackMission */
            $attackMission = retry(3, function () use ($planet, $targetCoord, $raidPlan, $units): FleetMission {
                return $this->fleetMissionService->createNewFromPlanet(
                    planet: $planet,
                    targetCoordinate: $targetCoord,
                    targetType: $raidPlan['planet_type'],
                    missionType: 1, // Attack
                    units: $units,
                    resources: new Resources(0, 0, 0, 0),
                    speedPercent: 10.0,
                    holdingHours: 0,
                    parent_id: 0,
                    retreatAfterDefenderRetreat: false
                );
            });

            PlayerService::clearFleetSlotCache();

            if ($logger) {
                $warTag = (!empty($raidPlan['is_war_target'])) ? " [⚔️ GUERRE D'ALLIANCE]" : "";
                $logger("   ⚔️{$warTag} Raid d'attaque lancé vers {$targetCoord->asString()} avec {$units->getAmount()} vaisseaux (Gain estimé: " . number_format($raidPlan['expected_loot']) . " ressources)");
            }

            $json = json_encode([
                'timestamp' => Date::now()->format('Y-m-d H:i:s'),
                'event' => 'BOT_ACTION_ATTACK',
                'bot' => $player->getUsername(),
                'planet' => $planet->getPlanetName(),
                'target' => $targetCoord->asString(),
                'ships' => $units->getAmount(),
                'gain_estimated' => $raidPlan['expected_loot'],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json !== false) {
                Log::channel('bots')->info($json);
            }

            // 2. Synchronized Recycling if debris expected and recyclers available
            $availableRecyclers = $planet->getObjectAmount('recycler');
            $freeSlotsAfterAttack = $player->getFleetSlotsMax() - $player->getFleetSlotsInUse();

            if ($raidPlan['expected_debris'] > 0 && $availableRecyclers > 0 && $freeSlotsAfterAttack > 0) {
                $recyclerObj = ObjectService::getUnitObjectByMachineName('recycler');
                $recyclerCap = $recyclerObj->properties->capacity->calculate($player)->totalValue;
                $neededRecyclers = (int)ceil($raidPlan['expected_debris'] / max(1, $recyclerCap));
                $sendRecyclers = min($availableRecyclers, $neededRecyclers);

                if ($sendRecyclers > 0) {
                    $recycleUnits = new UnitCollection();
                    $recycleUnits->addUnit($recyclerObj, $sendRecyclers);

                    if ($this->fleetDispatchGuard->canDispatch($planet, $targetCoord, PlanetType::DebrisField, 8, $recycleUnits, null, 10.0, 0)) {
                        $this->fleetMissionService->createNewFromPlanet(
                            planet: $planet,
                            targetCoordinate: $targetCoord,
                            targetType: PlanetType::DebrisField,
                            missionType: 8, // Recycle
                            units: $recycleUnits,
                            resources: new Resources(0, 0, 0, 0),
                            speedPercent: 10.0,
                            holdingHours: 0,
                            parent_id: 0,
                            retreatAfterDefenderRetreat: false
                        );

                        PlayerService::clearFleetSlotCache();

                        if ($logger) {
                            $logger("   ♻️ Recyclage synchronisé lancé : {$sendRecyclers}x recycleurs vers CDR {$targetCoord->asString()}");
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            $this->logJson('BOT_ATTACK_DISPATCH_ERROR', [
                'planet' => $planet->getPlanetName(),
                'target' => $targetCoord->asString(),
            ], $e);
        }

        return $attackMission;
    }

    /**
     * Harvests profitable debris fields located in neighboring systems.
     *
     * @param PlanetService $planet
     * @param PlayerService $player
     * @param int $systemRange
     * @param (callable(string): void)|null $logger
     * @return void
     */
    public function harvestNearbyDebris(PlanetService $planet, PlayerService $player, int $systemRange = 5, callable|null $logger = null): void
    {
        $planet->reloadPlanet();
        $availableRecyclers = $planet->getObjectAmount('recycler');
        if ($availableRecyclers <= 0) {
            return;
        }

        $freeSlots = $player->getFleetSlotsMax() - $player->getFleetSlotsInUse();
        if ($freeSlots <= 0) {
            return;
        }

        $coords = $planet->getPlanetCoordinates();
        $minSystem = max(1, $coords->system - $systemRange);
        $maxSystem = min($this->settingsService->numberOfSystems(), $coords->system + $systemRange);
        $debrisKey = "{$coords->galaxy}:{$minSystem}:{$maxSystem}";

        if (!isset(self::$nearbyDebrisCache[$debrisKey])) {
            self::$nearbyDebrisCache[$debrisKey] = DebrisField::where('galaxy', $coords->galaxy)
                ->whereBetween('system', [$minSystem, $maxSystem])
                ->where('planet', '<=', 15)
                ->where(function ($query) {
                    $query->where('metal', '>', 1000)
                        ->orWhere('crystal', '>', 1000)
                        ->orWhere('deuterium', '>', 1000);
                })
                ->get();
        }
        $debrisFields = self::$nearbyDebrisCache[$debrisKey];

        if ($debrisFields->isEmpty()) {
            return;
        }

        // Prefetch active recycle missions to avoid N+1 queries in loop
        $activeRecycleCoords = array_fill_keys(
            FleetMission::where('user_id', $player->getId())
                ->where('galaxy_to', $coords->galaxy)
                ->whereBetween('system_to', [$minSystem, $maxSystem])
                ->where('type_to', PlanetType::DebrisField->value)
                ->where('processed', 0)
                ->where('canceled', 0)
                ->selectRaw("CONCAT(system_to, ':', position_to) as coord_key")
                ->pluck('coord_key')
                ->toArray(),
            true
        );

        foreach ($debrisFields as $df) {
            if ($freeSlots <= 0 || $availableRecyclers <= 0) {
                break;
            }

            // Check if we already have an active recycle mission to this debris field (O(1) lookup)
            $dfKey = "{$df->system}:{$df->planet}";
            if (isset($activeRecycleCoords[$dfKey])) {
                continue;
            }

            $totalDebris = (int)($df->metal + $df->crystal + $df->deuterium);
            if ($totalDebris < 1000) {
                continue;
            }

            $recyclerObj = ObjectService::getUnitObjectByMachineName('recycler');
            $recyclerCap = $recyclerObj->properties->capacity->calculate($player)->totalValue;
            $neededRecyclers = (int)ceil($totalDebris / max(1, $recyclerCap));
            $sendRecyclers = min($availableRecyclers, $neededRecyclers);

            if ($sendRecyclers <= 0) {
                continue;
            }

            $recycleUnits = new UnitCollection();
            $recycleUnits->addUnit($recyclerObj, $sendRecyclers);

            $targetCoord = new Coordinate($df->galaxy, $df->system, $df->planet);
            if (!$this->fleetDispatchGuard->canDispatch($planet, $targetCoord, PlanetType::DebrisField, 8, $recycleUnits, null, 10.0, 0)) {
                continue;
            }

            try {
                retry(
                    3,
                    function () use ($planet, $targetCoord, $recycleUnits): void {
                        $this->fleetMissionService->createNewFromPlanet(
                            planet: $planet,
                            targetCoordinate: $targetCoord,
                            targetType: PlanetType::DebrisField,
                            missionType: 8, // Recycle
                            units: $recycleUnits,
                            resources: new Resources(0, 0, 0, 0),
                            speedPercent: 10.0,
                            holdingHours: 0,
                            parent_id: 0,
                            retreatAfterDefenderRetreat: false
                        );
                    },
                    50,
                    static fn (Throwable $e): bool => $e instanceof QueryException
                );

                PlayerService::clearFleetSlotCache();
                $availableRecyclers -= $sendRecyclers;
                $freeSlots--;

                if ($logger) {
                    $logger("   ♻️ Recyclage de CDR d'opportunité : {$sendRecyclers}x recycleurs vers CDR {$targetCoord->asString()} (" . number_format($totalDebris) . " ressources)");
                }

                $this->logJson('BOT_ACTION_RECYCLE', [
                    'bot' => $player->getUsername(),
                    'planet' => $planet->getPlanetName(),
                    'target' => $targetCoord->asString(),
                    'recyclers' => $sendRecyclers,
                    'debris_total' => $totalDebris,
                ]);
            } catch (RuntimeException $e) {
                if (str_contains($e->getMessage(), 'Insufficient units')) {
                    $planet->reloadPlanet();
                    $availableRecyclers = $planet->getObjectAmount('recycler');
                    continue;
                }

                $this->logJson('BOT_DEBRIS_HARVEST_ERROR', [
                    'planet' => $planet->getPlanetName(),
                    'target' => $targetCoord->asString(),
                ], $e);
            } catch (Throwable $e) {
                $this->logJson('BOT_DEBRIS_HARVEST_ERROR', [
                    'planet' => $planet->getPlanetName(),
                    'target' => $targetCoord->asString(),
                ], $e);
            }
        }
    }

    /**
     * Evaluates whether a bot can defeat a target solo without ACS support.
     *
     * Used by BotAcsService to decide if a group attack is needed.
     *
     * @param array{units: array<string, int>, ships: array<string, int>} $defenseAndShips
     * @param PlanetService $planet
     * @param PlayerService $player
     * @return bool
     */
    public function canBotSoloAttack(array $defenseAndShips, PlanetService $planet, PlayerService $player): bool
    {
        $totalDefense = array_sum($defenseAndShips['units'] ?? []) + array_sum($defenseAndShips['ships'] ?? []);

        if ($totalDefense === 0) {
            return true;
        }

        // Count available combat ships on the planet
        $combatShips = ['battle_ship', 'battlecruiser', 'cruiser', 'heavy_fighter', 'light_fighter'];
        $totalCombatShips = 0;
        foreach ($combatShips as $ship) {
            $totalCombatShips += $planet->getObjectAmount($ship);
        }

        // Simplified conservative rule: bot can solo if combat ships exceed total enemy defenses
        return $totalCombatShips > $totalDefense;
    }

    /**
     * Allocate counter-prioritized combat escort ships for a raid based on enemy composition.
     *
     * @param array<string, int> $shipUnits
     * @param array<string, int> $defenseUnits
     */
    private function allocateCombatEscort(
        PlanetService $planet,
        UnitCollection $raidUnits,
        array $shipUnits,
        array $defenseUnits,
        string $profile,
        int $totalShips,
        int $totalDefense,
        float $fleetAggression = 0.5
    ): int {
        $totalTargets = $totalShips + $totalDefense;
        if ($totalTargets === 0) {
            if ($planet->getObjectAmount('light_fighter') > 0) {
                $raidUnits->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 1);

                return 1;
            }

            return 0;
        }

        $priorityOrder = [];
        $hasHeavyDefenses = (($defenseUnits['plasma_turret'] ?? 0) + ($defenseUnits['gauss_cannon'] ?? 0) + ($defenseUnits['heavy_laser'] ?? 0)) > 0;
        $hasSwarmOrRocket = (($defenseUnits['rocket_launcher'] ?? 0) + ($shipUnits['light_fighter'] ?? 0)) > 0;
        $hasCapitalOrCruiser = (($shipUnits['battle_ship'] ?? 0) + ($shipUnits['cruiser'] ?? 0) + ($shipUnits['large_cargo'] ?? 0)) > 0;

        if ($hasHeavyDefenses) {
            array_push($priorityOrder, 'bomber', 'destroyer');
        }
        if ($hasSwarmOrRocket) {
            $priorityOrder[] = 'cruiser';
        }
        if ($hasCapitalOrCruiser) {
            $priorityOrder[] = 'battlecruiser';
        }

        $fallbackPool = (!$hasHeavyDefenses && !$hasCapitalOrCruiser)
            ? ['cruiser', 'battle_ship', 'battlecruiser', 'heavy_fighter', 'light_fighter']
            : ['battle_ship', 'battlecruiser', 'cruiser', 'destroyer', 'bomber', 'heavy_fighter', 'light_fighter'];

        $combatShips = array_values(array_unique(array_merge($priorityOrder, $fallbackPool)));

        $aggMult = 1.10 + (0.65 * max(0.0, min(1.0, $fleetAggression)));
        $desiredCap = max(5, (int) ceil($totalTargets * $aggMult) + 2);
        $escortCount = 0;

        foreach ($combatShips as $shipMachineName) {
            $remaining = $desiredCap - $escortCount;
            if ($remaining <= 0) {
                break;
            }

            $amount = $planet->getObjectAmount($shipMachineName);
            if ($amount <= 0) {
                continue;
            }

            $sendAmount = min($amount, $remaining);
            $shipObj = ObjectService::getUnitObjectByMachineName($shipMachineName);
            $raidUnits->addUnit($shipObj, $sendAmount);
            $escortCount += $sendAmount;
        }

        return $escortCount;
    }

    /**
     * Resolve espionage probe count per wave while capping non-raider waves to conserve deuterium & probes.
     */
    private function resolveProbesPerWave(int $availableProbes, bool $conservativeProbes = false): int
    {
        $maxProbesPerWave = $conservativeProbes ? 5 : 12;

        if ($availableProbes >= 30) {
            return $maxProbesPerWave;
        }

        if ($availableProbes >= 15) {
            return min(8, $maxProbesPerWave);
        }

        if ($availableProbes >= 7) {
            return min(6, $maxProbesPerWave);
        }

        return min(5, $availableProbes);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function logJson(string $eventType, array $data, Throwable|null $exception = null): void
    {
        $logEntry = array_merge([
            'timestamp' => now()->format('Y-m-d H:i:s'),
            'event' => $eventType,
            'memory_mb' => round(memory_get_usage(true) / 1024 / 1024, 2),
        ], $data);

        if ($exception !== null) {
            $logEntry['exception'] = [
                'class' => get_class($exception),
                'message' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'code' => $exception->getCode(),
            ];
        }

        $json = json_encode($logEntry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            Log::channel('bots')->info($json);
        }
    }
}

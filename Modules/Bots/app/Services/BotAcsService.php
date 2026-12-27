<?php

namespace Modules\Bots\Services;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use OGame\Enums\AllianceClass;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Alliance;
use OGame\Models\Enums\PlanetType;
use OGame\Models\EspionageReport;
use OGame\Models\FleetMission;
use OGame\Models\FleetUnion;
use OGame\Models\Message;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\FleetMissionService;
use OGame\Services\FleetUnionService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Throwable;

/**
 * Orchestrates ACS (Alliance Combat Strike) group attacks between bots in the same alliance.
 *
 * Flow:
 *  1. A RAIDER bot identifies a target too heavily defended for a solo raid.
 *  2. It launches an attack mission (type 1) converted into an ACS union (type 2).
 *  3. Other bots in the same alliance with free fleet slots join the union.
 */
class BotAcsService
{
    /**
     * Minimum target resources (50% loot) required to trigger an ACS attack.
     */
    private const MIN_ACS_TARGET_LOOT = 50000;

    /**
     * Minimum defender ships/defenses required for ACS to be worthwhile
     * (undefended targets are handled solo by BotCombatService).
     */
    private const MIN_DEFENDED_UNITS = 50;

    /**
     * Bot profiles eligible to initiate an ACS attack.
     *
     * @var string[]
     */
    private const INITIATOR_PROFILES = [
        BotTurnService::PROFILE_RAIDER,
    ];

    private BotFleetDispatchGuard $fleetDispatchGuard;
    private PlayerServiceFactory $playerServiceFactory;

    public function __construct(
        private FleetMissionService $fleetMissionService,
        private FleetUnionService $fleetUnionService,
        private BotCombatService $botCombatService,
        private SettingsService $settingsService,
        BotFleetDispatchGuard|null $fleetDispatchGuard = null,
        PlayerServiceFactory|null $playerServiceFactory = null,
    ) {
        $this->fleetDispatchGuard = $fleetDispatchGuard ?? resolve(BotFleetDispatchGuard::class);
        $this->playerServiceFactory = $playerServiceFactory ?? resolve(PlayerServiceFactory::class);
    }

    /**
     * Orchestrates ACS attacks for a potential initiator bot.
     *
     * Called once per global cycle after the per-planet loop:
     * - Checks that the bot uses a RAIDER profile.
     * - Finds the best ACS target from recent espionage reports.
     * - Launches the initiator attack and creates the union.
     * - Invites available allied bots to join.
     *
     * @param PlayerService $initiator
     * @param string $profile
     * @param (callable(string): void)|null $logger
     * @return void
     */
    public function coordinateAcsAttacks(
        PlayerService $initiator,
        string $profile,
        callable|null $logger = null,
    ): void {
        // Allow RAIDER bots OR bots driven by V14 AI strategy (acs_appetite / war_posture) to initiate ACS attacks
        $aiStrat = resolve(BotAiFfiService::class)->getLastStrategy();
        $aiAllowsAcs = ((float) ($aiStrat['acs_appetite'] ?? 0.5)) >= 0.72
            || ((float) ($aiStrat['war_posture'] ?? 0.5)) >= 0.75;
        if (!in_array($profile, self::INITIATOR_PROFILES, true) && !$aiAllowsAcs) {
            return;
        }

        // Require at least 2 free slots (1 for the attack, 1 reserve)
        $freeSlots = $initiator->getFleetSlotsMax() - $initiator->getFleetSlotsInUse();
        if ($freeSlots < 2) {
            return;
        }

        $initiatorUser = User::find($initiator->getId());
        if ($initiatorUser === null || $initiatorUser->alliance_id === null) {
            return;
        }

        // Find the best planet to launch the attack (most combat ships)
        $bestPlanet = $this->findBestAttackPlanet($initiator);
        if ($bestPlanet === null) {
            return;
        }

        // Search for an ACS target
        $acsTarget = $this->findAcsTarget($initiator, $bestPlanet);
        if ($acsTarget === null) {
            return;
        }

        try {
            $mission = $this->launchInitiatorMission($initiator, $bestPlanet, $acsTarget, $logger);
            if ($mission === null) {
                return;
            }

            // Convert attack mission into an ACS union
            $union = $this->fleetUnionService->createUnion($mission, 'ACS-BOT');

            if ($logger) {
                $logger("   ⚔️ [ACS] Union créée (ID: {$union->id}) vers {$acsTarget['coordinate']->asString()} — Butin estimé: " . number_format($acsTarget['total_loot']));
            }

            // Invite allied bots to join the union
            $this->inviteAllyBots($initiatorUser, $union, $logger);
        } catch (Throwable $e) {
            $this->logJson('BOT_ACS_COORDINATE_ERROR', [
                'initiator_id' => $initiator->getId(),
                'profile' => $profile,
            ], $e);
        }
    }

    /**
     * Attempts to join an existing ACS union created by an allied bot.
     *
     * @param PlayerService $supporter Joining bot
     * @param FleetUnion $union Target union
     * @param (callable(string): void)|null $logger
     * @return void
     */
    public function tryJoinUnion(
        PlayerService $supporter,
        FleetUnion $union,
        callable|null $logger = null,
    ): void {
        $freeSlots = $supporter->getFleetSlotsMax() - $supporter->getFleetSlotsInUse();
        if ($freeSlots <= 0) {
            return;
        }

        // 1. Validate union capacity and arrival window before creating anything
        if ($union->hasReachedMaxFleets() || $union->hasReachedMaxPlayers()) {
            return;
        }

        $now = (int) Date::now()->timestamp;
        if ($union->time_arrival <= ($now + 10)) {
            return;
        }

        // Find the supporter's best planet to dispatch a fleet
        $bestPlanet = $this->findBestAttackPlanet($supporter);
        if ($bestPlanet === null) {
            return;
        }

        $targetCoord = new Coordinate($union->galaxy_to, $union->system_to, $union->position_to);

        // Build a small support escort
        $units = $this->buildSupportFleet($bestPlanet);
        if ($units->getAmount() === 0) {
            return;
        }

        // 2. Validate flight time, fuel, cargo capacity, and legality before dispatching
        $targetType = PlanetType::from($union->planet_type_to);
        $guard = $this->fleetDispatchGuard->check($bestPlanet, $targetCoord, $targetType, 1, $units, null, 10.0, 0);
        if (!$guard['ok'] || $guard['mission'] === null) {
            return;
        }

        $flightTime = $this->fleetMissionService->calculateFleetMissionDuration($bestPlanet, $targetCoord, $units, $guard['mission'], 10.0);
        $arrivalTime = $now + $flightTime;
        $maxArrival = $union->time_arrival + $this->fleetUnionService->getMaxDelayTime($union);
        if ($arrivalTime > $maxArrival) {
            return;
        }

        try {
            DB::transaction(function () use ($bestPlanet, $targetCoord, $union, $units, $supporter, $logger): void {
                if ($union->hasReachedMaxFleets() || $union->hasReachedMaxPlayers()) {
                    return;
                }

                // Create standard attack mission (joinUnion() converts it to ACS Attack type 2)
                $mission = $this->fleetMissionService->createNewFromPlanet(
                    planet: $bestPlanet,
                    targetCoordinate: $targetCoord,
                    targetType: PlanetType::from($union->planet_type_to),
                    missionType: 1,
                    units: $units,
                    resources: new Resources(0, 0, 0, 0),
                    speedPercent: 10.0,
                    holdingHours: 0,
                    parent_id: 0,
                    retreatAfterDefenderRetreat: false
                );

                // Join the union (validates ally/buddy, 30% delay cap, etc.)
                $this->fleetUnionService->joinUnion($union, $mission);
                PlayerService::clearFleetSlotCache();

                if ($logger) {
                    $logger("   🤝 [ACS] Bot {$supporter->getUsername()} a rejoint l'union {$union->id} avec {$units->getAmount()} vaisseaux");
                }
            }, 3);
        } catch (Throwable $e) {
            $this->logJson('BOT_ACS_JOIN_ERROR', [
                'supporter_id' => $supporter->getId(),
                'union_id' => $union->id,
            ], $e);
        }
    }

    /**
     * Finds the best ACS target from recent espionage reports (< 12h).
     *
     * Criteria:
     * - Estimated loot (50%) >= MIN_ACS_TARGET_LOOT
     * - Defenses/ships >= MIN_DEFENDED_UNITS (otherwise solo raid suffices)
     * - No active attack/ACS already in flight toward this target
     * - Not a member of the same alliance
     *
     * @param PlayerService $initiator
     * @param PlanetService $planet Reference planet for distance calculation
     * @return array{coordinate: Coordinate, planet_type: int, units: UnitCollection, total_loot: int, total_defense: int}|null
     */
    public function findAcsTarget(PlayerService $initiator, PlanetService $planet): array|null
    {
        $reportIds = Message::where('user_id', $initiator->getId())
            ->whereNotNull('espionage_report_id')
            ->where('created_at', '>=', Date::now()->subHours(12))
            ->pluck('espionage_report_id')
            ->toArray();

        if (empty($reportIds)) {
            return null;
        }

        $reports = EspionageReport::whereIn('id', $reportIds)
            ->orderBy('created_at', 'desc')
            ->get();

        // Deduplicate by coordinates (keep newest)
        $latestReports = [];
        foreach ($reports as $report) {
            $key = "{$report->planet_galaxy}:{$report->planet_system}:{$report->planet_position}:{$report->planet_type}";
            if (!isset($latestReports[$key])) {
                $latestReports[$key] = $report;
            }
        }

        $initiatorAllianceId = $initiator->getUser()->alliance_id;
        $enemyAllianceIds = $initiatorAllianceId !== null ? $this->botCombatService->getEnemyAllianceIds((int) $initiatorAllianceId) : [];
        $protectedAllianceIds = $initiatorAllianceId !== null ? $this->botCombatService->getProtectedAllianceIds((int) $initiatorAllianceId) : [];
        $initiatorClassRaw = $initiatorAllianceId !== null ? Alliance::where('id', (int) $initiatorAllianceId)->value('alliance_class') : null;
        $isWarriorAlliance = $initiatorClassRaw === AllianceClass::WARRIOR
            || (is_numeric($initiatorClassRaw) && (int) $initiatorClassRaw === AllianceClass::WARRIOR->value);
        $bestTarget = null;
        $highestScore = -1.0;

        foreach ($latestReports as $report) {
            $isWarTarget = false;
            // Skip allies, NAP/Defense pact allies, and admins
            if ($report->planet_user_id !== null) {
                $targetUser = User::find($report->planet_user_id);
                if ($targetUser !== null) {
                    // Admin players are protected only if the setting is enabled
                    if ($this->settingsService->botProtectAdmins() && $targetUser->hasRole('admin')) {
                        continue;
                    }
                    if ($initiatorAllianceId !== null && $targetUser->alliance_id !== null) {
                        if ($targetUser->alliance_id === $initiatorAllianceId || in_array((int) $targetUser->alliance_id, $protectedAllianceIds, true)) {
                            continue;
                        }
                        $isWarTarget = in_array((int) $targetUser->alliance_id, $enemyAllianceIds, true);
                    }
                }
            }

            // Skip if an attack or ACS is already in flight toward this target
            $hasActiveAttack = FleetMission::where('user_id', $initiator->getId())
                ->where('galaxy_to', $report->planet_galaxy)
                ->where('system_to', $report->planet_system)
                ->where('position_to', $report->planet_position)
                ->whereIn('mission_type', [1, 2])
                ->where('processed', 0)
                ->where('canceled', 0)
                ->exists();

            if ($hasActiveAttack) {
                continue;
            }

            // Compute estimated loot (standard 50% plunder)
            $metal = (int)($report->resources['metal'] ?? 0);
            $crystal = (int)($report->resources['crystal'] ?? 0);
            $deut = (int)($report->resources['deuterium'] ?? 0);
            $totalLoot = (int)(($metal + $crystal + $deut) * 0.5);

            if ($totalLoot < self::MIN_ACS_TARGET_LOOT) {
                continue;
            }

            // Reject reports missing fleet/defense detection (avoid blind suicides)
            if (!is_array($report->defense) || !is_array($report->ships)) {
                continue;
            }

            // Target must have enough defense to justify an ACS attack
            $totalDefense = array_sum($report->defense) + array_sum($report->ships);
            if ($totalDefense < self::MIN_DEFENDED_UNITS) {
                continue;
            }

            // Skip if the bot can solo the target (handled by solo raid)
            if ($this->botCombatService->canBotSoloAttack(['units' => $report->defense, 'ships' => $report->ships], $planet, $initiator)) {
                continue;
            }

            $targetCoord = new Coordinate($report->planet_galaxy, $report->planet_system, $report->planet_position);
            $distance = $this->fleetMissionService->calculateFleetMissionDistance($planet, $targetCoord);
            $score = (float) ($totalLoot / max(1, $distance / 100));
            if ($isWarTarget) {
                $score *= $isWarriorAlliance ? 2.5 : 2.0; // Prioritize active war enemies in ACS strikes
            }

            if ($score > $highestScore) {
                $highestScore = $score;
                $units = $this->buildInitiatorFleet($planet);

                $bestTarget = [
                    'coordinate' => $targetCoord,
                    'planet_type' => $report->planet_type,
                    'units' => $units,
                    'total_loot' => $totalLoot,
                    'total_defense' => $totalDefense,
                ];
            }
        }

        return $bestTarget;
    }

    /**
     * Finds the bot planet with the highest combat ship count.
     *
     * @param PlayerService $player
     * @return PlanetService|null
     */
    private function findBestAttackPlanet(PlayerService $player): PlanetService|null
    {
        $bestPlanet = null;
        $maxShips = 0;

        foreach ($player->planets->allPlanets() as $planetService) {
            $ships = $planetService->getObjectAmount('battle_ship')
                + $planetService->getObjectAmount('battlecruiser')
                + $planetService->getObjectAmount('cruiser')
                + $planetService->getObjectAmount('heavy_fighter')
                + $planetService->getObjectAmount('light_fighter');

            if ($ships > $maxShips) {
                $maxShips = $ships;
                $bestPlanet = $planetService;
            }
        }

        // Fallback: any planet with cargo ships
        if ($bestPlanet === null) {
            foreach ($player->planets->allPlanets() as $planetService) {
                $cargo = $planetService->getObjectAmount('large_cargo') + $planetService->getObjectAmount('small_cargo');
                if ($cargo > 0) {
                    $bestPlanet = $planetService;
                    break;
                }
            }
        }

        return $bestPlanet;
    }

    /**
     * Builds the initiator attack fleet for an ACS union (50% of combat ships).
     *
     * @param PlanetService $planet
     * @return UnitCollection
     */
    private function buildInitiatorFleet(PlanetService $planet): UnitCollection
    {
        $units = new UnitCollection();

        $combatShips = ['battle_ship', 'battlecruiser', 'cruiser', 'heavy_fighter', 'light_fighter'];
        foreach ($combatShips as $ship) {
            $amount = $planet->getObjectAmount($ship);
            if ($amount > 0) {
                $sendAmount = max(1, (int)ceil($amount * 0.5));
                $units->addUnit(ObjectService::getUnitObjectByMachineName($ship), $sendAmount);
            }
        }

        // Add cargo ships to carry loot
        $largeCargo = $planet->getObjectAmount('large_cargo');
        if ($largeCargo > 0) {
            $units->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), min($largeCargo, 10));
        } elseif ($planet->getObjectAmount('small_cargo') > 0) {
            $smallCargo = $planet->getObjectAmount('small_cargo');
            $units->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), min($smallCargo, 20));
        }

        return $units;
    }

    /**
     * Builds the support fleet for a bot joining an ACS union.
     * Sends 30% of each available combat ship type (avoiding isolated suicide sends).
     *
     * @param PlanetService $planet
     * @return UnitCollection
     */
    private function buildSupportFleet(PlanetService $planet): UnitCollection
    {
        $units = new UnitCollection();

        $combatShips = ['battle_ship', 'battlecruiser', 'cruiser', 'heavy_fighter', 'light_fighter'];
        foreach ($combatShips as $ship) {
            $amount = $planet->getObjectAmount($ship);
            if ($amount <= 0) {
                continue;
            }

            $isCapital = in_array($ship, ['battle_ship', 'battlecruiser', 'cruiser'], true);
            $sendAmount = ($isCapital && $amount >= 3)
                ? max(1, (int) floor($amount * 0.3))
                : (int) floor($amount * 0.3);
            if ($sendAmount > 0) {
                $units->addUnit(ObjectService::getUnitObjectByMachineName($ship), $sendAmount);
            }
        }

        return $units;
    }

    /**
     * Launches the initiator attack mission for the ACS union.
     *
     * @param PlayerService $initiator
     * @param PlanetService $planet
     * @param array{coordinate: Coordinate, planet_type: int, units: UnitCollection, total_loot: int, total_defense: int} $target
     * @param (callable(string): void)|null $logger
     * @return FleetMission|null
     */
    private function launchInitiatorMission(
        PlayerService $initiator,
        PlanetService $planet,
        array $target,
        callable|null $logger = null,
    ): FleetMission|null {
        $units = $target['units'];
        if ($units->getAmount() === 0) {
            return null;
        }

        $combatCount = 0;
        $combatPower = 0.0;
        foreach ($units->units as $unitEntry) {
            $name = $unitEntry->unitObject->machine_name;
            $qty = $unitEntry->amount;
            $weight = match ($name) {
                'battle_ship', 'battlecruiser', 'destroyer', 'bomber', 'reaper' => 15.0,
                'cruiser' => 7.0,
                'heavy_fighter' => 2.5,
                'light_fighter' => 1.0,
                default => 0.0,
            };
            if ($weight > 0.0 && $qty > 0) {
                $combatCount += $qty;
                $combatPower += $qty * $weight;
            }
        }

        if ($combatCount < 5 || $combatPower < max(20.0, $target['total_defense'] * 0.25)) {
            return null;
        }

        $targetType = PlanetType::from($target['planet_type']);
        if (!$this->fleetDispatchGuard->canDispatch($planet, $target['coordinate'], $targetType, 1, $units, null, 10.0, 0)) {
            if ($logger) {
                $logger("   ⛽ [ACS] Conditions de lancement ACS non remplies depuis {$planet->getPlanetName()}");
            }
            return null;
        }

        $mission = $this->fleetMissionService->createNewFromPlanet(
            planet: $planet,
            targetCoordinate: $target['coordinate'],
            targetType: $targetType,
            missionType: 1, // Attack — converted to ACS Attack (type 2) by createUnion()
            units: $units,
            resources: new Resources(0, 0, 0, 0),
            speedPercent: 10.0,
            holdingHours: 0,
            parent_id: 0,
            retreatAfterDefenderRetreat: false
        );

        PlayerService::clearFleetSlotCache();

        return $mission;
    }

    /**
     * Finds available allied bots and invites them to join the ACS union.
     *
     * @param User $initiatorUser
     * @param FleetUnion $union
     * @param (callable(string): void)|null $logger
     * @return void
     */
    private function inviteAllyBots(User $initiatorUser, FleetUnion $union, callable|null $logger = null): void
    {
        if ($initiatorUser->alliance_id === null) {
            return;
        }

        // Fetch all bots in the same alliance OR linked via an active defense pact (excluding initiator)
        $defenseAllyAllianceIds = $this->botCombatService->getPactAllianceIds((int) $initiatorUser->alliance_id, 'defense');
        $inviteAllianceIds = array_values(array_unique(array_merge([(int) $initiatorUser->alliance_id], $defenseAllyAllianceIds)));
        $allyBots = User::where('is_bot', true)
            ->whereIn('alliance_id', $inviteAllianceIds)
            ->where('id', '!=', $initiatorUser->id)
            ->get();

        foreach ($allyBots as $allyBot) {
            // Stop once the union is full
            $union->refresh();
            if ($union->hasReachedMaxFleets() || $union->hasReachedMaxPlayers()) {
                break;
            }

            try {
                // Build a fresh isolated PlayerService so we never overwrite the
                // container-bound initiator PlayerService in-place.
                $allyPlayerService = $this->playerServiceFactory->make($allyBot->id, true);

                $freeSlots = $allyPlayerService->getFleetSlotsMax() - $allyPlayerService->getFleetSlotsInUse();
                if ($freeSlots <= 0) {
                    continue;
                }

                $this->tryJoinUnion($allyPlayerService, $union, $logger);
            } catch (Throwable $e) {
                $this->logJson('BOT_ACS_INVITE_ERROR', [
                    'ally_bot_id' => $allyBot->id,
                    'union_id' => $union->id,
                ], $e);
            }
        }
    }

    /**
     * @param string $eventType
     * @param array<string, mixed> $data
     * @param Throwable|null $exception
     * @return void
     */
    private function logJson(string $eventType, array $data, Throwable|null $exception = null): void
    {
        $payload = array_merge(['event' => $eventType, 'timestamp' => now()->format('Y-m-d H:i:s')], $data);
        if ($exception !== null) {
            $payload['error'] = $exception->getMessage();
        }
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            Log::channel('bots')->error($json);
        }
    }
}

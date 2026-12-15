<?php

namespace OGame\GameMissions;

use Modules\DailyTasks\Services\DailyTaskService;
use Modules\Tournaments\Services\TournamentService;
use OGame\Enums\AllianceClass;
use OGame\Enums\FleetMissionStatus;
use OGame\Enums\FleetSpeedType;
use OGame\GameMessages\DebrisFieldHarvest;
use OGame\GameMessages\FleetLostContact;
use OGame\GameMissions\Abstracts\GameMission;
use OGame\GameMissions\BattleEngine\Models\AttackerFleet;
use OGame\GameMissions\BattleEngine\Models\BattleResult;
use OGame\GameMissions\BattleEngine\Models\DefenderFleet;
use OGame\GameMissions\BattleEngine\PhpBattleEngine;
use OGame\GameMissions\BattleEngine\RustBattleEngine;
use OGame\GameMissions\BattleEngine\Services\LootService;
use OGame\GameMissions\Models\MissionPossibleStatus;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\BattleReport;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Services\AllianceWarService;
use OGame\Services\CharacterClassService;
use OGame\Services\DebrisFieldService;
use OGame\Services\HallOfFameService;
use OGame\Services\HonorPointsService;
use OGame\Services\MilitaryStatisticsService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\WreckFieldService;
use OGame\Support\FleetMissionPlanetFormatter;
use RuntimeException;
use Throwable;

class AttackMission extends GameMission
{
    protected static string $name = 'Attack';
    protected static int $typeId = 1;
    protected static bool $hasReturnMission = true;
    protected static bool $blockedByServerAttackBlock = true;
    protected static FleetSpeedType $fleetSpeedType = FleetSpeedType::war;
    protected static FleetMissionStatus $friendlyStatus = FleetMissionStatus::Hostile;

    /**
     * @inheritdoc
     */
    public function isMissionPossible(PlanetService $planet, Coordinate $targetCoordinate, PlanetType $targetType, UnitCollection $units): MissionPossibleStatus
    {
        $parentCheck = parent::isMissionPossible($planet, $targetCoordinate, $targetType, $units);
        if (!$parentCheck->possible) {
            return $parentCheck;
        }

        // Attack mission is only possible for planets and moons.
        if (!in_array($targetType, [PlanetType::Planet, PlanetType::Moon])) {
            return new MissionPossibleStatus(false);
        }

        // If target planet does not exist, the mission is not possible.
        $targetPlanet = $this->planetServiceFactory->makeForCoordinate($targetCoordinate, true, $targetType);
        if ($targetPlanet === null) {
            return new MissionPossibleStatus(false);
        }

        // Destroyed moons cannot be attacked; destroyed planets can.
        if ($destroyedCheck = $this->checkDestroyedTarget($targetPlanet, $targetType, true)) {
            return $destroyedCheck;
        }

        // If planet belongs to current player, the mission is not possible.
        if ($ownPlanetCheck = $this->checkOwnPlanet($planet, $targetPlanet)) {
            return $ownPlanetCheck;
        }

        // If target player is in vacation mode, the mission is not possible.
        if ($vacationCheck = $this->checkTargetVacationMode($targetPlanet)) {
            return $vacationCheck;
        }

        // Legor's planet (Arakis at 1:1:2) cannot be attacked
        if ($adminCheck = $this->checkAdminProtection($targetPlanet, __('This planet belongs to an administrator and cannot be attacked.'))) {
            return $adminCheck;
        }

        // Target player under newbie protection cannot be attacked
        if ($noobCheck = $this->checkNewbieProtection($planet, $targetPlanet)) {
            return $noobCheck;
        }

        // If all checks pass, the mission is possible.
        return new MissionPossibleStatus(true);
    }

    /**
     * @inheritdoc
     */
    public function start(PlanetService $planet, Coordinate $targetCoordinate, PlanetType $targetType, UnitCollection $units, Resources $resources, float $speedPercent, int $holdingHours = 0, int $parentId = 0, bool $retreatAfterDefenderRetreat = false): FleetMission
    {
        // If an attacker launches an attack against a strong player, attacker becomes an Outlaw for 7 days
        $targetPlanet = $this->planetServiceFactory->makeForCoordinate($targetCoordinate, true, $targetType);
        if ($targetPlanet !== null && !$targetPlanet->isDestroyed()) {
            $targetPlayer = $targetPlanet->getPlayer();
            $originPlayer = $planet->getPlayer();
            if ($originPlayer !== null && $targetPlayer !== null && $targetPlayer->isStrong($originPlayer)) {
                $originPlayer->getUser()->setOutlaw(7);
            }
        }

        return parent::start($planet, $targetCoordinate, $targetType, $units, $resources, $speedPercent, $holdingHours, $parentId, $retreatAfterDefenderRetreat);
    }

    /**
     * @inheritdoc
     * @throws Throwable
     */
    protected function processArrival(FleetMission $mission): void
    {
        // In a union, only the initiator (slot 1) should execute the battle.
        // Non-initiator missions are collected by collectAttackingFleets() and their
        // return missions are handled by the multi-attacker processing block.
        if ($mission->isInUnion() && $mission->union_slot !== 1) {
            return;
        }

        if ($mission->planet_id_to === null) {
            throw new RuntimeException('Attack mission has no target planet.');
        }
        $defenderPlanet = $this->planetServiceFactory->make($mission->planet_id_to, true);
        if ($defenderPlanet === null) {
            throw new RuntimeException('Attack mission target planet does not exist.');
        }
        $defenderPlayer = $defenderPlanet->getPlayer();
        if ($defenderPlayer === null) {
            throw new RuntimeException('Attack mission target planet has no owner.');
        }

        // Trigger defender planet update to make sure the battle uses up-to-date info.
        $defenderPlanet->update();

        // Collect all attacking fleets (single or union)
        $attackerFleets = $this->collectAttackingFleets($mission);

        // Get the initiator (first fleet) for things like origin planet
        $initiatorFleet = $attackerFleets[0];
        $attackerPlayer = $initiatorFleet->player;

        // Collect all defending fleets (planet owner + ACS defend fleets)
        $defenders = $this->collectDefendingFleets($defenderPlanet);

        // Execute the battle logic using configured battle engine
        switch ($this->settings->battleEngine()) {
            case 'php':
                $battleEngine = new PhpBattleEngine($attackerFleets, $defenderPlanet, $defenders, $this->settings);
                break;
            case 'rust':
            default:
                // Default to RustBattleEngine if no specific engine is configured
                $battleEngine = new RustBattleEngine($attackerFleets, $defenderPlanet, $defenders, $this->settings);
                break;
        }

        $battleEngine->setRetreatAfterDefenderRetreat((bool)$mission->retreat_after_defender_retreat);
        $battleResult = $battleEngine->simulateBattle();

        // Set the attacker's origin planet ID on the battle result for the battle report.
        if ($mission->planet_id_from === null) {
            throw new RuntimeException('Attack mission has no origin planet.');
        }
        $battleResult->attackerPlanetId = $mission->planet_id_from;

        // Calculate and award honor points for attacker and defender
        $honorPointsService = resolve(HonorPointsService::class);
        $honorResult = $honorPointsService->calculateBattleHonorPoints(
            $attackerPlayer,
            $defenderPlayer,
            $battleResult->attackerResourceLoss->sum(),
            $battleResult->defenderResourceLoss->sum()
        );
        $attackerPlayer->addHonorPoints($honorResult['attacker']);
        $defenderPlayer->addHonorPoints($honorResult['defender']);

        // Update military statistics for both players
        $this->updateMilitaryStatistics($attackerPlayer, $defenderPlayer, $battleResult);

        // Deduct loot from the target planet.
        $defenderPlanet->deductResources($battleResult->loot);

        // Process defender fleet results (planet owner + ACS defend fleets)
        foreach ($battleResult->defenderFleetResults as $fleetResult) {
            if ($fleetResult->fleetMissionId === 0) {
                // Planet owner's stationary forces - remove permanently lost units
                // Calculate permanently lost: lost units minus repaired defenses
                $permanentlyLostUnits = clone $fleetResult->unitsLost;

                // Safely subtract repaired defenses - only subtract units that actually exist in the lost units
                if ($battleResult->repairedDefenses->getAmount() > 0) {
                    foreach ($battleResult->repairedDefenses->units as $repairedUnit) {
                        // Only subtract if this unit type exists in our lost units
                        if ($permanentlyLostUnits->hasUnit($repairedUnit->unitObject)) {
                            $permanentlyLostUnits->removeUnit($repairedUnit->unitObject, $repairedUnit->amount, true);
                        }
                    }
                }

                // Only remove units if there are any to remove
                if ($permanentlyLostUnits->getAmount() > 0) {
                    $defenderPlanet->removeUnits($permanentlyLostUnits, false);
                }

                $defenderPlanet->save();
            } else {
                // ACS Defend fleet - handle return or destruction
                $defendMission = FleetMission::find($fleetResult->fleetMissionId);
                if ($defendMission) {
                    if ($fleetResult->completelyDestroyed) {
                        // Fleet was completely destroyed - zero ships/cargo and mark processed
                        $this->fleetMissionService->zeroMissionCargoAndUnits($defendMission);
                        $defendMission->processed = 1;
                        $defendMission->save();

                        // Send fleet lost contact message to the fleet owner
                        $fleetOwner = $this->playerServiceFactory->make($fleetResult->ownerId);
                        $coordinates = '[coordinates]' . $defenderPlanet->getPlanetCoordinates()->asString() . '[/coordinates]';
                        $this->messageService->sendSystemMessageToPlayer($fleetOwner, FleetLostContact::class, [
                            'coordinates' => $coordinates,
                        ]);
                    } else {
                        // Fleet survived - update the outbound ACS defend mission with the
                        // post-battle unit counts and proportional resources. The fleet continues
                        // to hold at the target planet until its hold time expires, at which point
                        // AcsDefendMission::processArrival() creates the single return mission.
                        //
                        // We deliberately do NOT call startReturn() here because doing so would:
                        // 1. Show a second fleet slot in the widget immediately after battle.
                        // 2. Leave a dangling return mission if the player later recalls the fleet,
                        //    causing both missions to process and double the ships returned.
                        $fleetOwner = $this->playerServiceFactory->make($fleetResult->ownerId);
                        $originalUnits = $this->fleetMissionService->getFleetUnits($defendMission);
                        $originalCargoCapacity = $originalUnits->getTotalCargoCapacity($fleetOwner);
                        $remainingCargoCapacity = $fleetResult->unitsResult->getTotalCargoCapacity($fleetOwner);

                        $survivalRate = $originalCargoCapacity > 0
                            ? $remainingCargoCapacity / $originalCargoCapacity
                            : 0;

                        // Zero out all ship columns first (covers ship types fully destroyed in battle)
                        foreach ($originalUnits->units as $unit) {
                            if (!($unit->unitObject->id >= 10000 || str_starts_with($unit->unitObject->machine_name, 'custom_ship_'))) {
                                $defendMission->{$unit->unitObject->machine_name} = 0;
                            }
                        }

                        // Set surviving ship counts
                        $customShips = [];
                        foreach ($fleetResult->unitsResult->units as $unit) {
                            if ($unit->unitObject->id >= 10000 || str_starts_with($unit->unitObject->machine_name, 'custom_ship_')) {
                                $customShips[$unit->unitObject->id] = $unit->amount;
                            } else {
                                $defendMission->{$unit->unitObject->machine_name} = $unit->amount;
                            }
                        }
                        $defendMission->custom_ships = !empty($customShips) ? $customShips : null;

                        // Update resources to the proportionally surviving amounts
                        $defendMission->metal = max(0, (int)($defendMission->metal * $survivalRate));
                        $defendMission->crystal = max(0, (int)($defendMission->crystal * $survivalRate));
                        $defendMission->deuterium = max(0, (int)($defendMission->deuterium * $survivalRate));

                        $defendMission->save();
                    }
                }
            }
        }

        // Initialize debris field and precompute attacker Reaper automatic debris collection
        // (supports both single-attacker and multi-attacker ACS battles).
        $debrisFieldService = resolve(DebrisFieldService::class);
        $debrisFieldService->loadOrCreateForCoordinates($defenderPlanet->getPlanetCoordinates());

        $attackerCollectedDebris = new Resources(0, 0, 0, 0);
        $defenderCollectedDebris = new Resources(0, 0, 0, 0);
        $attackerFleetCollectedDebris = [];
        $qualifyingReaperFleets = [];
        $characterClassService = app(CharacterClassService::class);
        $reaperObject = ObjectService::getShipObjectByMachineName('reaper');

        $maxAttackerCollectionPct = 0.0;
        $totalEffectiveReaperCap = 0;

        foreach ($battleResult->attackerFleetResults as $fleetResult) {
            if ($fleetResult->completelyDestroyed || !$fleetResult->hasSurvivors()) {
                continue;
            }

            $fleetOwner = $this->playerServiceFactory->make($fleetResult->playerId);
            $collectionPct = $characterClassService->getReaperDebrisCollectionPercentage($fleetOwner->getUser());
            $reaperCount = $fleetResult->unitsResult->getAmountByMachineName('reaper');

            if ($collectionPct > 0 && $reaperCount > 0) {
                $reaperCap = (int) ($reaperObject->properties->capacity->calculate($fleetOwner)->totalValue * $reaperCount);
                $totalFleetCargo = $fleetResult->unitsResult->getTotalCargoCapacity($fleetOwner);
                $freeCargo = max(0, (int) ($totalFleetCargo - $fleetResult->survivingCargo->sum() - $fleetResult->lootShare->sum()));
                $effectiveCap = min($reaperCap, $freeCargo);

                if ($effectiveCap > 0) {
                    $qualifyingReaperFleets[$fleetResult->fleetMissionId] = [
                        'fleetResult' => $fleetResult,
                        'owner' => $fleetOwner,
                        'pct' => $collectionPct,
                        'reaperCount' => $reaperCount,
                        'reaperCap' => $reaperCap,
                        'effectiveCap' => $effectiveCap,
                    ];
                    $maxAttackerCollectionPct = max($maxAttackerCollectionPct, $collectionPct);
                    $totalEffectiveReaperCap += $effectiveCap;
                }
            }
        }

        if (!empty($qualifyingReaperFleets) && $battleResult->debris->sum() > 0 && $totalEffectiveReaperCap > 0) {
            $maxPool = new Resources(
                (int) ($battleResult->debris->metal->get() * $maxAttackerCollectionPct),
                (int) ($battleResult->debris->crystal->get() * $maxAttackerCollectionPct),
                (int) ($battleResult->debris->deuterium->get() * $maxAttackerCollectionPct),
                0
            );

            $collectedMetal = 0;
            $collectedCrystal = 0;
            $collectedDeuterium = 0;
            $qualifyingCount = count($qualifyingReaperFleets);

            foreach ($qualifyingReaperFleets as $missionId => $entry) {
                if ($qualifyingCount === 1) {
                    $fleetPool = $maxPool;
                } else {
                    $ratio = $entry['effectiveCap'] / $totalEffectiveReaperCap;
                    $fleetPool = new Resources(
                        (int) floor($maxPool->metal->get() * $ratio),
                        (int) floor($maxPool->crystal->get() * $ratio),
                        (int) floor($maxPool->deuterium->get() * $ratio),
                        0
                    );
                }

                $collected = $fleetPool->sum() <= $entry['effectiveCap']
                    ? $fleetPool
                    : LootService::distributeLoot($fleetPool, $entry['effectiveCap']);

                $attackerFleetCollectedDebris[$missionId] = $collected;
                $collectedMetal += (int) $collected->metal->get();
                $collectedCrystal += (int) $collected->crystal->get();
                $collectedDeuterium += (int) $collected->deuterium->get();
            }

            $attackerCollectedDebris = new Resources($collectedMetal, $collectedCrystal, $collectedDeuterium, 0);
        }

        // Process attacker fleet results (handle multi-fleet ACS battles)
        // Only use this loop for multi-attacker battles (count > 1)
        // Single-attacker battles use the original logic below
        if (count($battleResult->attackerFleetResults) > 1) {
            // Multi-attacker battle - process each fleet separately
            foreach ($battleResult->attackerFleetResults as $fleetResult) {
                $fleetMission = FleetMission::find($fleetResult->fleetMissionId);
                if (!$fleetMission || $fleetMission->canceled) {
                    continue; // Fleet may have been recalled or deleted
                }

                if ($fleetResult->completelyDestroyed || !$fleetResult->hasSurvivors()) {
                    // Fleet completely destroyed - no return mission
                    $fleetMission->processed = 1;
                    $fleetMission->save();

                    // Send fleet lost contact message to the fleet owner
                    $fleetOwner = $this->playerServiceFactory->make($fleetResult->playerId);
                    $coordinates = '[coordinates]' . $defenderPlanet->getPlanetCoordinates()->asString() . '[/coordinates]';
                    $this->messageService->sendSystemMessageToPlayer($fleetOwner, FleetLostContact::class, [
                        'coordinates' => $coordinates,
                    ]);
                } else {
                    // Fleet survived - create return mission with survivors
                    $fleetOwner = $this->playerServiceFactory->make($fleetResult->playerId);

                    $fleetCollectedDebris = $attackerFleetCollectedDebris[$fleetResult->fleetMissionId] ?? new Resources(0, 0, 0, 0);
                    $totalResources = new Resources(
                        $fleetResult->survivingCargo->metal->get() + $fleetResult->lootShare->metal->get() + $fleetCollectedDebris->metal->get(),
                        $fleetResult->survivingCargo->crystal->get() + $fleetResult->lootShare->crystal->get() + $fleetCollectedDebris->crystal->get(),
                        $fleetResult->survivingCargo->deuterium->get() + $fleetResult->lootShare->deuterium->get() + $fleetCollectedDebris->deuterium->get(),
                        0
                    );

                    // Ensure total doesn't exceed surviving cargo capacity
                    $remainingCargoCapacity = $fleetResult->unitsResult->getTotalCargoCapacity($fleetOwner);
                    if ($totalResources->sum() > $remainingCargoCapacity) {
                        $totalResources = LootService::distributeLoot($totalResources, $remainingCargoCapacity);
                    }

                    // Increment raid_resources daily task
                    $looted = $fleetResult->lootShare->sum();
                    if ($looted > 0 && app()->bound(DailyTaskService::class)) {
                        $dailyTaskService = resolve(DailyTaskService::class);
                        $dailyTaskService->incrementProgress($fleetOwner->getUser(), 'raid_resources', (int) $looted);
                    }

                    // Calculate natural return duration based on surviving ships and owner's tech.
                    // In original OGame, post-battle returns use each fleet's own natural speed,
                    // not the synced union speed. The origin planet provides correct tech levels
                    // for speed calculation, and distance is symmetric.
                    if ($fleetMission->planet_id_from === null) {
                        throw new RuntimeException('Attacking fleet mission has no origin planet.');
                    }
                    $originPlanet = $this->planetServiceFactory->makeForPlayer(
                        $fleetOwner,
                        $fleetMission->planet_id_from
                    );
                    $naturalReturnDuration = $this->fleetMissionService->calculateFleetMissionDuration(
                        $originPlanet,
                        $defenderPlanet->getPlanetCoordinates(),
                        $fleetResult->unitsResult,
                        $this,
                        10
                    );

                    // Calculate wreck field for General class attacker
                    // General perk: wreck field from attacker's lost ships is transported back with the return mission
                    $attackerWreckFieldData = null;
                    $characterClassService = resolve(CharacterClassService::class);
                    if ($characterClassService->isGeneral($fleetOwner->getUser())) {
                        $attackerWreckFieldData = $this->calculateAttackerWreckField($fleetResult->unitsLost, $fleetResult->unitsStart, $originPlanet);
                    }

                    // Mark outbound mission as processed and create return mission with survivors
                    $fleetMission->processed = 1;
                    $fleetMission->save();
                    $this->startReturn($fleetMission, $totalResources, $fleetResult->unitsResult, 0, $attackerWreckFieldData, $naturalReturnDuration);
                }
            }
        }

        // Calculate remaining debris after attacker collection
        $debrisAfterAttackerCollection = new Resources(
            $battleResult->debris->metal->get() - $attackerCollectedDebris->metal->get(),
            $battleResult->debris->crystal->get() - $attackerCollectedDebris->crystal->get(),
            $battleResult->debris->deuterium->get() - $attackerCollectedDebris->deuterium->get(),
            0
        );

        // Defender Reaper collection (from remaining debris after attacker collection)
        $defenderDebrisCollectionPercentage = $characterClassService->getReaperDebrisCollectionPercentage($defenderPlayer->getUser());
        if ($defenderDebrisCollectionPercentage > 0 && $battleResult->defenderUnitsResult->getAmountByMachineName('reaper') > 0) {
            // Calculate 30% of the remaining debris
            $collectionAmount = new Resources(
                (int)($debrisAfterAttackerCollection->metal->get() * $defenderDebrisCollectionPercentage),
                (int)($debrisAfterAttackerCollection->crystal->get() * $defenderDebrisCollectionPercentage),
                (int)($debrisAfterAttackerCollection->deuterium->get() * $defenderDebrisCollectionPercentage),
                0
            );

            // Calculate defender Reaper cargo capacity
            $reaperObject = ObjectService::getShipObjectByMachineName('reaper');
            $defenderReaperCount = $battleResult->defenderUnitsResult->getAmountByMachineName('reaper');
            $defenderReaperCargoCapacity = $reaperObject->properties->capacity->calculate($defenderPlayer)->totalValue * $defenderReaperCount;

            // Limit collected debris to Reaper cargo capacity
            if ($collectionAmount->sum() <= $defenderReaperCargoCapacity) {
                $defenderCollectedDebris = $collectionAmount;
            } else {
                // Distribute the 30% debris amount across Reaper capacity
                $defenderCollectedDebris = LootService::distributeLoot($collectionAmount, $defenderReaperCargoCapacity);
            }

            // Add collected debris to defender planet's resources
            $defenderPlanet->addResources($defenderCollectedDebris);
            $defenderPlanet->save();
        }

        // Total collected debris for battle report
        $collectedDebris = new Resources(
            $attackerCollectedDebris->metal->get() + $defenderCollectedDebris->metal->get(),
            $attackerCollectedDebris->crystal->get() + $defenderCollectedDebris->crystal->get(),
            $attackerCollectedDebris->deuterium->get() + $defenderCollectedDebris->deuterium->get(),
            0
        );

        // Add debris to the field atomically (minus what was collected by both attacker and defender Reapers)
        $remainingDebris = new Resources(
            $debrisAfterAttackerCollection->metal->get() - $defenderCollectedDebris->metal->get(),
            $debrisAfterAttackerCollection->crystal->get() - $defenderCollectedDebris->crystal->get(),
            $debrisAfterAttackerCollection->deuterium->get() - $defenderCollectedDebris->deuterium->get(),
            0
        );
        $debrisFieldService->appendResourcesAtomic($defenderPlanet->getPlanetCoordinates(), $remainingDebris);

        // Create or extend wreck field at defender's location if conditions are met
        // Note: If attacker is General class, a separate wreck field will be created at the attacker's
        // origin planet when the return mission arrives (see processReturn method).
        // IMPORTANT: If the battle is on a moon, the wreck field is created at the planet's coordinates
        // (not the moon's), and can only be interacted with from the planet.
        if (!empty($battleResult->wreckField) && $battleResult->wreckField['formed']) {
            $wreckFieldService = new WreckFieldService($defenderPlayer, $this->settings);

            // Determine the coordinates for the wreck field
            // If battle is on a moon, use the planet's coordinates. If on a planet, use its own coordinates.
            $wreckFieldCoordinates = $defenderPlanet->isMoon()
                ? $defenderPlanet->planet()->getPlanetCoordinates()
                : $defenderPlanet->getPlanetCoordinates();

            $wreckField = $wreckFieldService->createWreckField(
                $wreckFieldCoordinates,
                $battleResult->wreckField['ships'],
                $defenderPlayer->getId()
            );
        }

        // Create a moon for defender if result of battle indicates so and defender planet does not already have a moon.
        // Only create moon if defender is a planet (not already a moon).
        if ($defenderPlanet->isPlanet() && !$defenderPlanet->hasMoon() && $battleResult->moonCreated) {
            $debrisAmount = (int)$battleResult->debris->sum();
            $this->planetServiceFactory->createMoonForPlanet($defenderPlanet, $debrisAmount, $battleResult->moonChance);
        }

        // Check if attacker fleet was destroyed in first round
        $attackerDestroyedFirstRound = false;
        if (count($battleResult->rounds) > 0) {
            $firstRound = $battleResult->rounds[0];
            if ($firstRound->attackerShips->getAmount() === 0) {
                $attackerDestroyedFirstRound = true;
            }
        }

        $notifiedRecipientIds = [];
        $notifyBattleReport = function (PlayerService $recipient, int $battleReportId) use (&$notifiedRecipientIds): void {
            $recipientId = $recipient->getId();
            if ($recipientId <= 0 || isset($notifiedRecipientIds[$recipientId])) {
                return;
            }
            $notifiedRecipientIds[$recipientId] = true;
            $this->messageService->sendBattleReportMessageToPlayer($recipient, $battleReportId);
        };

        $reportId = $this->createBattleReport($attackerPlayer, $defenderPlanet, $battleResult, $collectedDebris, $attackerCollectedDebris, $defenderCollectedDebris, $honorResult, $attackerFleets, $defenders);

        if ($attackerDestroyedFirstRound) {
            // Send simplified "fleet lost contact" message to initiator (other destroyed ACS fleets are notified above)
            $coordinates = '[coordinates]' . $defenderPlanet->getPlanetCoordinates()->asString() . '[/coordinates]';
            $this->messageService->sendSystemMessageToPlayer($attackerPlayer, FleetLostContact::class, [
                'coordinates' => $coordinates,
            ]);
        } else {
            // Send battle report to all participating attackers
            $notifyBattleReport($attackerPlayer, $reportId);
            foreach ($battleResult->attackerFleetResults as $attackerFleetResult) {
                if ($attackerFleetResult->playerId > 0) {
                    $notifyBattleReport($this->playerServiceFactory->make($attackerFleetResult->playerId), $reportId);
                }
            }
        }

        // Send full battle report to planet defender and any stationed ACS defenders
        $notifyBattleReport($defenderPlayer, $reportId);
        foreach ($battleResult->defenderFleetResults as $defenderFleetResult) {
            if ($defenderFleetResult->ownerId > 0) {
                $notifyBattleReport($this->playerServiceFactory->make($defenderFleetResult->ownerId), $reportId);
            }
        }

        // Send Reaper auto-collection message to each qualifying attacking fleet owner
        foreach ($qualifyingReaperFleets as $missionId => $entry) {
            $fleetHarvested = $attackerFleetCollectedDebris[$missionId] ?? null;
            if ($fleetHarvested === null || $fleetHarvested->sum() <= 0) {
                continue;
            }

            $sourceMission = $missionId === $mission->id ? $mission : FleetMission::find($missionId);
            $fromTag = $sourceMission !== null
                ? FleetMissionPlanetFormatter::tag($sourceMission, 'from')
                : FleetMissionPlanetFormatter::tag($mission, 'from');

            $this->messageService->sendSystemMessageToPlayer($entry['owner'], DebrisFieldHarvest::class, [
                'from' => $fromTag,
                'to' => '[debrisfield]' . $defenderPlanet->getPlanetCoordinates()->asString() . '[/debrisfield]',
                'coordinates' => '[coordinates]' . $defenderPlanet->getPlanetCoordinates()->asString() . '[/coordinates]',
                'ship_name' => $reaperObject->title,
                'ship_amount' => $entry['reaperCount'],
                'storage_capacity' => $entry['reaperCap'],
                'metal' => $battleResult->debris->metal->get(),
                'crystal' => $battleResult->debris->crystal->get(),
                'deuterium' => $battleResult->debris->deuterium->get(),
                'harvested_metal' => $fleetHarvested->metal->get(),
                'harvested_crystal' => $fleetHarvested->crystal->get(),
                'harvested_deuterium' => $fleetHarvested->deuterium->get(),
            ]);
        }

        // Send Reaper auto-collection message to defender if debris was collected
        if ($defenderCollectedDebris->sum() > 0) {
            $reaperObject = ObjectService::getShipObjectByMachineName('reaper');
            $defenderReaperCount = $battleResult->defenderUnitsResult->getAmountByMachineName('reaper');
            $defenderReaperCargoCapacity = $reaperObject->properties->capacity->calculate($defenderPlayer)->totalValue * $defenderReaperCount;

            $this->messageService->sendSystemMessageToPlayer($defenderPlayer, DebrisFieldHarvest::class, [
                'from' => '[planet]' . $defenderPlanet->getPlanetId() . '[/planet]',
                'to' => '[debrisfield]' . $defenderPlanet->getPlanetCoordinates()->asString(). '[/debrisfield]',
                'coordinates' => '[coordinates]' . $defenderPlanet->getPlanetCoordinates()->asString() . '[/coordinates]',
                'ship_name' => $reaperObject->title,
                'ship_amount' => $defenderReaperCount,
                'storage_capacity' => $defenderReaperCargoCapacity,
                'metal' => $debrisAfterAttackerCollection->metal->get(),
                'crystal' => $debrisAfterAttackerCollection->crystal->get(),
                'deuterium' => $debrisAfterAttackerCollection->deuterium->get(),
                'harvested_metal' => $defenderCollectedDebris->metal->get(),
                'harvested_crystal' => $defenderCollectedDebris->crystal->get(),
                'harvested_deuterium' => $defenderCollectedDebris->deuterium->get(),
            ]);
        }

        // Mark the arrival mission as processed and create return mission
        // Single-attacker battles: use original return processing
        // Multi-attacker battles (ACS): each fleet is handled individually above
        if (count($battleResult->attackerFleetResults) === 1) {
            // Single-attacker battle - mark as processed and create return
            $mission->processed = 1;
            $mission->save();

            // Create and start the return mission (if single attacker has remaining units).
            $remainingCargoCapacity = $battleResult->attackerUnitsResult->getTotalCargoCapacity($attackerPlayer);
            $singleFleetResult = $battleResult->attackerFleetResults[0];

            // Total resources = remaining mission resources + remaining loot + collected debris (from attacker Reapers)
            $totalResources = new Resources(
                $singleFleetResult->survivingCargo->metal->get() + $singleFleetResult->lootShare->metal->get() + $attackerCollectedDebris->metal->get(),
                $singleFleetResult->survivingCargo->crystal->get() + $singleFleetResult->lootShare->crystal->get() + $attackerCollectedDebris->crystal->get(),
                $singleFleetResult->survivingCargo->deuterium->get() + $singleFleetResult->lootShare->deuterium->get() + $attackerCollectedDebris->deuterium->get(),
                0
            );

            // Defensive cap only: loot and carried cargo are already normalized before we reach
            // this point, so only edge-case rounding should ever hit this.
            if ($totalResources->sum() > $remainingCargoCapacity) {
                $totalResources = LootService::distributeLoot($totalResources, $remainingCargoCapacity);
            }

            // Increment raid_resources daily task
            $looted = $singleFleetResult->lootShare->sum();
            if ($looted > 0 && app()->bound(DailyTaskService::class)) {
                $dailyTaskService = resolve(DailyTaskService::class);
                $dailyTaskService->incrementProgress($attackerPlayer->getUser(), 'raid_resources', (int) $looted);
            }

            // Calculate wreck field for General class attacker
            // General perk: wreck field from attacker's lost ships is transported back with the return mission
            $attackerWreckFieldData = null;
            $characterClassService = resolve(CharacterClassService::class);
            if ($characterClassService->isGeneral($attackerPlayer->getUser())) {
                // Calculate attacker's lost units (start - result = lost)
                $attackerUnitsLost = clone $battleResult->attackerUnitsStart;
                $attackerUnitsLost->subtractCollection($battleResult->attackerUnitsResult);
                $originPlanet = $this->planetServiceFactory->makeForPlayer($attackerPlayer, $mission->planet_id_from);

                // Calculate wreck field data if conditions are met
                $attackerWreckFieldData = $this->calculateAttackerWreckField($attackerUnitsLost, $battleResult->attackerUnitsStart, $originPlanet);
            }

            $this->startReturn($mission, $totalResources, $battleResult->attackerUnitsResult, 0, $attackerWreckFieldData);
        }
        // End of single-attacker return processing
        // Note: For multi-attacker battles, each fleet is already processed above with its own return mission
    }

    /**
     * @inheritdoc
     */
    protected function processReturn(FleetMission $mission): void
    {
        // Load the target planet
        if ($mission->planet_id_to === null) {
            throw new RuntimeException('Attack return mission has no target planet.');
        }
        $target_planet = $this->planetServiceFactory->make($mission->planet_id_to, true);
        if ($target_planet === null) {
            throw new RuntimeException('Attack return mission target planet does not exist.');
        }
        $targetPlayer = $target_planet->getPlayer();
        if ($targetPlayer === null) {
            throw new RuntimeException('Attack return mission target planet has no owner.');
        }

        // Attack return trip: add back the units to the source planet. Then we're done.
        $target_planet->addUnits($this->fleetMissionService->getFleetUnits($mission));

        // Add resources to the origin planet (if any).
        $return_resources = $this->fleetMissionService->getResources($mission);
        if ($return_resources->any()) {
            $target_planet->addResources($return_resources);
        }

        // Create wreck field at origin planet if data exists (General class perk)
        // The wreck field is created from the attacker's lost ships and appears at the origin planet
        if (!empty($mission->wreck_field_data) && is_array($mission->wreck_field_data)) {
            $wreckFieldService = new WreckFieldService($targetPlayer, $this->settings);

            // Determine coordinates for wreck field
            // If returning to a moon, create wreck field at the planet's coordinates
            $wreckFieldCoordinates = $target_planet->isMoon()
                ? $target_planet->planet()->getPlanetCoordinates()
                : $target_planet->getPlanetCoordinates();

            // Create wreck field at origin planet
            $wreckFieldService->createWreckField(
                $wreckFieldCoordinates,
                $mission->wreck_field_data,
                $targetPlayer->getId()
            );
        }

        // Send message to player that the return mission has arrived.
        $this->sendFleetReturnMessage($mission, $targetPlayer);

        // Mark the return mission as processed
        $mission->processed = 1;
        $mission->save();
    }

    /**
     * Calculate the wreck field for attacker's lost ships (General class perk).
     * Similar logic to defender wreck field but for attacker's ships.
     *
     * @param UnitCollection $attackerUnitsLost Units lost by the attacker.
     * @param UnitCollection $attackerUnitsStart Starting units of the attacker.
     * @param PlanetService $originPlanet The planet whose Space Dock determines repairable wreckage.
     * @return array<array{machine_name: string, quantity: int, repair_progress: int}>|null Wreck field data with ships array, or null if conditions not met.
     */
    private function calculateAttackerWreckField(UnitCollection $attackerUnitsLost, UnitCollection $attackerUnitsStart, PlanetService $originPlanet): array|null
    {
        $spaceDockPlanet = $originPlanet->isMoon() ? $originPlanet->planet() : $originPlanet;
        $spaceDockLevel = max(1, $spaceDockPlanet->getObjectLevel('space_dock'));
        $spaceDockPlayer = $spaceDockPlanet->getPlayer();
        if ($spaceDockPlayer === null) {
            throw new RuntimeException('Space dock planet has no owner.');
        }
        $wreckFieldService = new WreckFieldService($spaceDockPlayer, $this->settings);
        $wreckFieldData = $wreckFieldService->calculateShipsForWreckField($attackerUnitsLost, $spaceDockLevel);

        // Check if wreck field conditions are met
        $totalLostValue = $attackerUnitsLost->toResources()->metal->get() +
                         $attackerUnitsLost->toResources()->crystal->get() +
                         $attackerUnitsLost->toResources()->deuterium->get();
        $totalFleetValue = $attackerUnitsStart->toResources()->metal->get() +
                          $attackerUnitsStart->toResources()->crystal->get() +
                          $attackerUnitsStart->toResources()->deuterium->get();

        if ($totalFleetValue > 0) {
            $destroyedPercentage = ($totalLostValue / $totalFleetValue) * 100;
            $minResourcesRequired = $this->settings->wreckFieldMinResourcesLoss();
            $minFleetPercentageRequired = $this->settings->wreckFieldMinFleetPercentage();

            // Only return wreck field data if conditions are met and there are ships
            if ($totalLostValue >= $minResourcesRequired
                && $destroyedPercentage >= $minFleetPercentageRequired
                && !empty($wreckFieldData)) {
                return $wreckFieldData;
            }
        }

        return null;
    }

    /**
     * Creates a battle report for the given battle result.
     *
     * @param PlayerService $attackPlayer The player who initiated the attack.
     * @param PlanetService $defenderPlanet The planet that was attacked.
     * @param BattleResult $battleResult The result of the battle.
     * @param Resources $collectedDebris Total debris collected automatically by Reaper ships (attacker + defender).
     * @param Resources $attackerCollectedDebris Debris collected by attacker's Reaper ships.
     * @param Resources $defenderCollectedDebris Debris collected by defender's Reaper ships.
     * @param array{attacker: int, defender: int} $honorResult Honor points gained/lost by attacker and defender.
     * @param array<AttackerFleet> $attackerFleets Participating attacking fleets.
     * @param array<DefenderFleet> $defenderFleets Participating defending fleets.
     * @return int
     */
    private function createBattleReport(
        PlayerService $attackPlayer,
        PlanetService $defenderPlanet,
        BattleResult $battleResult,
        Resources $collectedDebris,
        Resources $attackerCollectedDebris,
        Resources $defenderCollectedDebris,
        array $honorResult,
        array $attackerFleets = [],
        array $defenderFleets = []
    ): int {
        $defenderPlayer = $defenderPlanet->getPlayer();
        if ($defenderPlayer === null) {
            throw new RuntimeException('Battle report defender planet has no owner.');
        }

        // Create new battle report record.
        $report = new BattleReport();
        $report->planet_galaxy = $defenderPlanet->getPlanetCoordinates()->galaxy;
        $report->planet_system = $defenderPlanet->getPlanetCoordinates()->system;
        $report->planet_position = $defenderPlanet->getPlanetCoordinates()->position;
        $report->planet_type = $defenderPlanet->getPlanetType()->value;

        $report->planet_user_id = $defenderPlayer->getId();

        $report->general = [
            'moon_existed' => $battleResult->moonExisted,
            'moon_chance' => $battleResult->moonChance,
            'moon_created' => $battleResult->moonCreated,
            'hamill_manoeuvre_triggered' => $battleResult->hamillManoeuvreTriggered,
            'honor' => [
                ['side' => 'defender', 'points' => $honorResult['defender']],
                ['side' => 'attacker', 'points' => $honorResult['attacker']],
            ],
            'tactical_retreat' => [
                'ratio' => $battleResult->tacticalRetreatRatio,
                'attacker_points' => $battleResult->tacticalRetreatAttackerPoints,
                'defender_points' => $battleResult->tacticalRetreatDefenderPoints,
                'defender_fled' => $battleResult->tacticalRetreatDefenderFled,
                'attacker_also_retreated' => $battleResult->tacticalRetreatAttackerAlsoRetreated,
                'deuterium_cost' => $battleResult->tacticalRetreatDeuteriumCost,
                'by' => $battleResult->tacticalRetreatDefenderFled
                    ? ($battleResult->tacticalRetreatAttackerAlsoRetreated ? 'both' : 'defender')
                    : 'none',
                'supremacy' => $battleResult->tacticalRetreatAttackerPoints,
            ],
        ];

        $characterClassService = app(CharacterClassService::class);
        $attackerCharacterClass = $characterClassService->getCharacterClass($attackPlayer->getUser());
        $defenderCharacterClass = $characterClassService->getCharacterClass($defenderPlayer->getUser());

        $attackerFleetsByMission = [];
        foreach ($attackerFleets as $af) {
            $attackerFleetsByMission[$af->fleetMissionId] = $af;
        }
        $attackerFleetEntries = [];
        foreach ($battleResult->attackerFleetResults as $fleetResult) {
            $af = $attackerFleetsByMission[$fleetResult->fleetMissionId] ?? null;
            $fleetPlayer = $af !== null ? $af->player : $this->playerServiceFactory->make($fleetResult->playerId, true);
            $fleetUser = $fleetPlayer->getUser();
            $fleetCombatBonus = $characterClassService->getAdditionalCombatResearchLevels($fleetUser);
            if ($fleetPlayer->hasAllianceClass(AllianceClass::WARRIOR)) {
                $fleetCombatBonus += 1;
            }
            $originPlanetId = ($af !== null && $af->fleetMission !== null) ? $af->fleetMission->planet_id_from : $battleResult->attackerPlanetId;
            $attackerFleetEntries[] = array_merge([
                'fleet_mission_id' => $fleetResult->fleetMissionId,
                'player_id' => $fleetResult->playerId,
                'player_name' => $fleetPlayer->getUsername(false),
                'character_class' => $characterClassService->getCharacterClass($fleetUser)?->getName(),
                'weapon_technology' => $fleetPlayer->getResearchLevel('weapon_technology') + $fleetCombatBonus,
                'shielding_technology' => $fleetPlayer->getResearchLevel('shielding_technology') + $fleetCombatBonus,
                'armor_technology' => $fleetPlayer->getResearchLevel('armor_technology') + $fleetCombatBonus,
                'resource_loss' => $fleetResult->resourceLoss->sum(),
                'units' => $fleetResult->unitsStart->toArray(),
                'units_lost' => $fleetResult->unitsLost->toArray(),
                'units_result' => $fleetResult->unitsResult->toArray(),
                'planet_id' => $originPlanetId,
            ], $this->buildAttackerPlanetSnapshot($originPlanetId));
        }

        $report->attacker = array_merge([
            'player_id' => $attackPlayer->getId(),
            'resource_loss' => $battleResult->attackerResourceLoss->sum(),
            'units' => $battleResult->attackerUnitsStart->toArray(),
            'weapon_technology' => $battleResult->attackerWeaponLevel,
            'shielding_technology' => $battleResult->attackerShieldLevel,
            'armor_technology' => $battleResult->attackerArmorLevel,
            'planet_id' => $battleResult->attackerPlanetId,
            'character_class' => $attackerCharacterClass?->getName(),
            'honor_points' => $honorResult['attacker'],
            'fleets' => $attackerFleetEntries,
        ], $this->buildAttackerPlanetSnapshot($battleResult->attackerPlanetId));

        $defenderFleetsByMission = [];
        foreach ($defenderFleets as $df) {
            $defenderFleetsByMission[$df->fleetMissionId] = $df;
        }
        $defenderFleetEntries = [];
        foreach ($battleResult->defenderFleetResults as $fleetResult) {
            $df = $defenderFleetsByMission[$fleetResult->fleetMissionId] ?? null;
            $fleetPlayer = $df !== null ? $df->player : $this->playerServiceFactory->make($fleetResult->ownerId, true);
            $fleetUser = $fleetPlayer->getUser();
            $fleetCombatBonus = $characterClassService->getAdditionalCombatResearchLevels($fleetUser);
            if ($fleetPlayer->hasAllianceClass(AllianceClass::WARRIOR)) {
                $fleetCombatBonus += 1;
            }
            if ($fleetResult->fleetMissionId === 0) {
                $planetSnapshot = [
                    'planet_id' => $defenderPlanet->getPlanetId(),
                    'planet_name' => $defenderPlanet->getPlanetName(),
                    'planet_coords' => $defenderPlanet->getPlanetCoordinates()->asString(),
                    'planet_type' => $defenderPlanet->getPlanetType() === PlanetType::Moon ? 'Moon' : 'Planet',
                ];
            } else {
                $planetSnapshot = array_merge(
                    ['planet_id' => $df?->fleetMission?->planet_id_from],
                    $this->buildAttackerPlanetSnapshot($df?->fleetMission?->planet_id_from)
                );
            }
            $defenderFleetEntries[] = array_merge([
                'fleet_mission_id' => $fleetResult->fleetMissionId,
                'player_id' => $fleetResult->ownerId,
                'player_name' => $fleetPlayer->getUsername(false),
                'character_class' => $characterClassService->getCharacterClass($fleetUser)?->getName(),
                'weapon_technology' => $fleetPlayer->getResearchLevel('weapon_technology') + $fleetCombatBonus,
                'shielding_technology' => $fleetPlayer->getResearchLevel('shielding_technology') + $fleetCombatBonus,
                'armor_technology' => $fleetPlayer->getResearchLevel('armor_technology') + $fleetCombatBonus,
                'resource_loss' => $fleetResult->unitsLost->toResources()->sum(),
                'units' => $fleetResult->unitsStart->toArray(),
                'units_lost' => $fleetResult->unitsLost->toArray(),
                'units_result' => $fleetResult->unitsResult->toArray(),
            ], $planetSnapshot);
        }

        $report->defender = [
            'player_id' => $defenderPlayer->getId(),
            'resource_loss' => $battleResult->defenderResourceLoss->sum(),
            'units' => $battleResult->defenderUnitsStart->toArray(),
            'weapon_technology' => $battleResult->defenderWeaponLevel,
            'shielding_technology' => $battleResult->defenderShieldLevel,
            'armor_technology' => $battleResult->defenderArmorLevel,
            'character_class' => $defenderCharacterClass?->getName(),
            'honor_points' => $honorResult['defender'],
            'fleets' => $defenderFleetEntries,
        ];

        $report->loot = [
            'percentage' => $battleResult->lootPercentage,
            'metal' => (int)$battleResult->loot->metal->get(),
            'crystal' => (int)$battleResult->loot->crystal->get(),
            'deuterium' => (int)$battleResult->loot->deuterium->get(),
        ];

        $report->debris = [
            'metal' => $battleResult->debris->metal->get(),
            'crystal' => $battleResult->debris->crystal->get(),
            'deuterium' => $battleResult->debris->deuterium->get(),
            'collected_metal' => $collectedDebris->metal->get(),
            'collected_crystal' => $collectedDebris->crystal->get(),
            'collected_deuterium' => $collectedDebris->deuterium->get(),
            'attacker_collected_metal' => $attackerCollectedDebris->metal->get(),
            'attacker_collected_crystal' => $attackerCollectedDebris->crystal->get(),
            'attacker_collected_deuterium' => $attackerCollectedDebris->deuterium->get(),
            'defender_collected_metal' => $defenderCollectedDebris->metal->get(),
            'defender_collected_crystal' => $defenderCollectedDebris->crystal->get(),
            'defender_collected_deuterium' => $defenderCollectedDebris->deuterium->get(),
        ];

        $report->repaired_defenses = $battleResult->repairedDefenses->toArray();

        // Save defender's wreck field data (ships recoverable via Space Dock)
        if (!empty($battleResult->wreckField) && ($battleResult->wreckField['formed'] ?? false)) {
            $wreckageData = [];
            foreach ($battleResult->wreckField['ships'] as $ship) {
                $wreckageData[$ship['machine_name']] = $ship['quantity'];
            }
            $report->wreckage = $wreckageData;
        }

        // Save General class attacker's wreck field in the report.
        // Shown only if the attacker is General class AND at least one ship survived
        // (survivor condition ensures there is a return mission to transport the wreckage back).
        if ($characterClassService->isGeneral($attackPlayer->getUser())
            && $battleResult->attackerUnitsResult->getAmount() > 0) {
            $attackerUnitsLost = clone $battleResult->attackerUnitsStart;
            $attackerUnitsLost->subtractCollection($battleResult->attackerUnitsResult);
            $originPlanet = $this->planetServiceFactory->makeForPlayer($attackPlayer, $battleResult->attackerPlanetId);
            $generalWreckData = $this->calculateAttackerWreckField($attackerUnitsLost, $battleResult->attackerUnitsStart, $originPlanet);

            if ($generalWreckData !== null) {
                $generalWreckForReport = [];
                foreach ($generalWreckData as $ship) {
                    $generalWreckForReport[$ship['machine_name']] = $ship['quantity'];
                }
                $general = $report->general;
                $general['attacker_wreckage'] = $generalWreckForReport;
                $report->general = $general;
            }
        }

        $rounds = [];
        foreach ($battleResult->rounds as $round) {
            $rounds[] = [
                'attacker_ships' => $round->attackerShips->toArray(),
                'defender_ships' => $round->defenderShips->toArray(),
                'attacker_losses' => $round->attackerLosses->toArray(),
                'defender_losses' => $round->defenderLosses->toArray(),
                'attacker_losses_in_this_round' => $round->attackerLossesInRound->toArray(),
                'defender_losses_in_this_round' => $round->defenderLossesInRound->toArray(),
                'absorbed_damage_attacker' => $round->absorbedDamageAttacker,
                'absorbed_damage_defender' => $round->absorbedDamageDefender,
                'full_strength_attacker' => $round->fullStrengthAttacker,
                'full_strength_defender' => $round->fullStrengthDefender,
                'hits_attacker' => $round->hitsAttacker,
                'hits_defender' => $round->hitsDefender,
            ];
        }

        $report->rounds = $rounds;
        $report->save();

        // Evaluate and record to Hall of Fame if eligible
        $hallOfFameService = resolve(HallOfFameService::class);
        $combatType = count($battleResult->attackerFleetResults) > 1
            ? 'attack_acs'
            : (count($battleResult->defenderFleetResults) > 1 ? 'acs_defend' : 'attack_solo');
        $hallOfFameService->evaluateAndRecord($report, $combatType);

        // Record to Tournament and Alliance War
        $attackerLosses = (int) $battleResult->attackerResourceLoss->sum();
        $defenderLosses = (int) $battleResult->defenderResourceLoss->sum();
        $metalLoot = (float) $battleResult->loot->metal->get();
        $crystalLoot = (float) $battleResult->loot->crystal->get();
        $deuteriumLoot = (float) $battleResult->loot->deuterium->get();

        if (app()->bound(TournamentService::class)) {
            $tournamentService = resolve(TournamentService::class);
            $tournamentService->recordDestruction($attackPlayer->getUser(), $defenderLosses);
            $tournamentService->recordDestruction($defenderPlayer->getUser(), $attackerLosses);
            $tournamentService->recordRaid($attackPlayer->getUser(), $metalLoot, $crystalLoot, $deuteriumLoot);
        }

        $attackerAlliance = $attackPlayer->getAlliance();
        $defenderAlliance = $defenderPlayer->getAlliance();
        if ($attackerAlliance !== null && $defenderAlliance !== null && $attackerAlliance->id !== $defenderAlliance->id) {
            $allianceWarService = resolve(AllianceWarService::class);
            $allianceWarService->recordBattleLosses(
                $attackerAlliance->id,
                $defenderAlliance->id,
                $defenderLosses,
                $attackerLosses,
                $metalLoot,
                $crystalLoot,
                $deuteriumLoot
            );
        }

        return $report->id;
    }

    /**
     * Update military statistics for both attacker and defender after battle.
     * Tracks destroyed and lost military units for highscore purposes.
     *
     * @param PlayerService $attackerPlayer The attacking player
     * @param PlayerService $defenderPlayer The defending player
     * @param BattleResult $battleResult The battle result containing unit losses
     * @return void
     */
    private function updateMilitaryStatistics(PlayerService $attackerPlayer, PlayerService $defenderPlayer, BattleResult $battleResult): void
    {
        $militaryStatisticsService = resolve(MilitaryStatisticsService::class);

        $attackerLostPoints = $militaryStatisticsService->calculateMilitaryPoints($battleResult->attackerUnitsLost);
        $defenderLostPoints = $militaryStatisticsService->calculateMilitaryPoints($battleResult->defenderUnitsLost);

        // Update attacker statistics
        $attackerUser = $attackerPlayer->getUser();
        $militaryStatisticsService->addDestroyedPoints($attackerUser, $defenderLostPoints);
        $militaryStatisticsService->addLostPoints($attackerUser, $attackerLostPoints);

        // Update defender statistics
        $defenderUser = $defenderPlayer->getUser();
        $militaryStatisticsService->addDestroyedPoints($defenderUser, $attackerLostPoints);
        $militaryStatisticsService->addLostPoints($defenderUser, $defenderLostPoints);
    }
}

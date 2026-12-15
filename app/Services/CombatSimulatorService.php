<?php

namespace OGame\Services;

use Exception;
use OGame\GameMissions\BattleEngine\Models\AttackerFleet;
use OGame\GameMissions\BattleEngine\Models\DefenderFleet;
use OGame\GameMissions\BattleEngine\PhpBattleEngine;
use OGame\GameMissions\BattleEngine\RustBattleEngine;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\EspionageReport;
use OGame\Models\Message;
use OGame\Models\Resources;
use OGame\Models\UserTech;

class CombatSimulatorService
{
    public function __construct(
        private SettingsService $settingsService,
    ) {
    }

    /**
     * Get initial simulation data prepopulated from an espionage report and/or current player.
     *
     * @param PlayerService $player
     * @param int|null $reportId
     * @return array<string, mixed>
     */
    public function getInitialData(PlayerService $player, int|null $reportId = null): array
    {
        $currentPlanet = $player->planets->current();

        $attackerTech = [
            'weapon_technology' => $player->getResearchLevel('weapon_technology'),
            'shielding_technology' => $player->getResearchLevel('shielding_technology'),
            'armor_technology' => $player->getResearchLevel('armor_technology'),
        ];

        // Attacker ships available on current planet
        $attackerShips = [];
        foreach (ObjectService::getShipObjects() as $ship) {
            $amount = $currentPlanet->getObjectAmount($ship->machine_name);
            $attackerShips[$ship->machine_name] = $amount;
        }

        $defenderTech = [
            'weapon_technology' => 0,
            'shielding_technology' => 0,
            'armor_technology' => 0,
        ];

        $defenderShips = [];
        foreach (ObjectService::getShipObjects() as $ship) {
            $defenderShips[$ship->machine_name] = 0;
        }

        $defenderDefense = [];
        foreach (ObjectService::getDefenseObjects() as $defense) {
            $defenderDefense[$defense->machine_name] = 0;
        }

        $targetResources = [
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
        ];

        $targetCoordinates = null;
        $targetPlayerName = null;

        if ($reportId) {
            // Prevent cross-user IDOR: only load espionage reports present in the player's own messages.
            $canAccessReport = Message::where('user_id', $player->getId())
                ->where('espionage_report_id', $reportId)
                ->exists();
            /** @var EspionageReport|null $report */
            $report = $canAccessReport ? EspionageReport::find($reportId) : null;
            if ($report) {
                $targetCoordinates = $report->planet_galaxy . ':' . $report->planet_system . ':' . $report->planet_position;

                // Parse ships from report
                if (!empty($report->ships)) {
                    $shipsData = is_string($report->ships) ? json_decode($report->ships, true) : $report->ships;
                    if (is_array($shipsData)) {
                        foreach ($shipsData as $machineName => $count) {
                            if (isset($defenderShips[$machineName])) {
                                $defenderShips[$machineName] = (int)$count;
                            }
                        }
                    }
                }

                // Parse defenses from report
                if (!empty($report->defense)) {
                    $defData = is_string($report->defense) ? json_decode($report->defense, true) : $report->defense;
                    if (is_array($defData)) {
                        foreach ($defData as $machineName => $count) {
                            if (isset($defenderDefense[$machineName])) {
                                $amt = (int)$count;
                                if (in_array($machineName, ['small_shield_dome', 'large_shield_dome'])) {
                                    $amt = min(1, max(0, $amt));
                                }
                                $defenderDefense[$machineName] = $amt;
                            }
                        }
                    }
                }

                // Parse research from report
                if (!empty($report->research)) {
                    $resData = is_string($report->research) ? json_decode($report->research, true) : $report->research;
                    if (is_array($resData)) {
                        $defenderTech['weapon_technology'] = (int)($resData['weapon_technology'] ?? 0);
                        $defenderTech['shielding_technology'] = (int)($resData['shielding_technology'] ?? 0);
                        $defenderTech['armor_technology'] = (int)($resData['armor_technology'] ?? 0);
                    }
                }

                // Parse resources from report
                if (!empty($report->resources)) {
                    $resObj = is_string($report->resources) ? json_decode($report->resources, true) : $report->resources;
                    if (is_array($resObj)) {
                        $targetResources['metal'] = (int)($resObj['metal'] ?? 0);
                        $targetResources['crystal'] = (int)($resObj['crystal'] ?? 0);
                        $targetResources['deuterium'] = (int)($resObj['deuterium'] ?? 0);
                    }
                }

                if (!empty($report->player_info)) {
                    $playerInfo = is_string($report->player_info) ? json_decode($report->player_info, true) : $report->player_info;
                    $targetPlayerName = $playerInfo['player_name'] ?? null;
                }
            }
        }

        return [
            'attackerTech' => $attackerTech,
            'attackerShips' => $attackerShips,
            'defenderTech' => $defenderTech,
            'defenderShips' => $defenderShips,
            'defenderDefense' => $defenderDefense,
            'targetResources' => $targetResources,
            'targetCoordinates' => $targetCoordinates,
            'targetPlayerName' => $targetPlayerName,
            'shipObjects' => ObjectService::getShipObjects(),
            'defenseObjects' => ObjectService::getDefenseObjects(),
        ];
    }

    /**
     * Run simulation with given parameters.
     *
     * @param PlayerService $attackerPlayer
     * @param array<string, mixed> $params
     * @param int $iterations
     * @return array<string, mixed>
     * @throws Exception
     */
    public function simulate(PlayerService $attackerPlayer, array $params, int $iterations = 10): array
    {
        $iterations = max(1, min(20, $iterations));
        $maxUnitsPerType = 10_000_000;

        // Build Attacker Units
        $attackerUnits = new UnitCollection();
        $attackerInputShips = $params['attacker_ships'] ?? [];
        foreach (ObjectService::getShipObjects() as $ship) {
            $amount = min($maxUnitsPerType, max(0, (int)($attackerInputShips[$ship->machine_name] ?? 0)));
            if ($amount > 0) {
                $attackerUnits->addUnit($ship, $amount);
            }
        }

        // Build Defender Units (ships + defenses)
        $defenderUnits = new UnitCollection();
        $defenderInputShips = $params['defender_ships'] ?? [];
        foreach (ObjectService::getShipObjects() as $ship) {
            $amount = min($maxUnitsPerType, max(0, (int)($defenderInputShips[$ship->machine_name] ?? 0)));
            if ($amount > 0) {
                $defenderUnits->addUnit($ship, $amount);
            }
        }

        $defenderInputDefense = $params['defender_defense'] ?? [];
        foreach (ObjectService::getDefenseObjects() as $defense) {
            if (in_array($defense->machine_name, ['interplanetary_missile', 'anti_ballistic_missile'])) {
                continue;
            }
            $amount = min($maxUnitsPerType, max(0, (int)($defenderInputDefense[$defense->machine_name] ?? 0)));
            if (in_array($defense->machine_name, ['small_shield_dome', 'large_shield_dome'])) {
                $amount = min(1, max(0, $amount));
            }
            if ($amount > 0) {
                $defenderUnits->addUnit($defense, $amount);
            }
        }

        $engineType = $this->settingsService->get('battle_engine', 'rust');
        if ($engineType === 'php' && ($attackerUnits->getAmount() + $defenderUnits->getAmount()) > 50_000) {
            // Prevent synchronous OOM on pure-PHP engine when simulating huge unit counts
            $iterations = min($iterations, 2);
        }

        // Target Resources for loot calculation
        $targetResourcesInput = $params['target_resources'] ?? [];
        $targetMetal = (int)($targetResourcesInput['metal'] ?? 0);
        $targetCrystal = (int)($targetResourcesInput['crystal'] ?? 0);
        $targetDeuterium = (int)($targetResourcesInput['deuterium'] ?? 0);

        // Tech levels
        $attWeapon = (int)($params['attacker_tech']['weapon_technology'] ?? $attackerPlayer->getResearchLevel('weapon_technology'));
        $attShield = (int)($params['attacker_tech']['shielding_technology'] ?? $attackerPlayer->getResearchLevel('shielding_technology'));
        $attArmor = (int)($params['attacker_tech']['armor_technology'] ?? $attackerPlayer->getResearchLevel('armor_technology'));

        $defWeapon = (int)($params['defender_tech']['weapon_technology'] ?? 0);
        $defShield = (int)($params['defender_tech']['shielding_technology'] ?? 0);
        $defArmor = (int)($params['defender_tech']['armor_technology'] ?? 0);

        // Setup Virtual Attacker Player
        $attackerTechModel = new UserTech();
        $attackerTechModel->weapon_technology = $attWeapon;
        $attackerTechModel->shielding_technology = $attShield;
        $attackerTechModel->armor_technology = $attArmor;
        $attackerPlayer->setUserTech($attackerTechModel);

        // Setup Virtual Defender Player & Planet
        $defenderPlayer = clone $attackerPlayer;
        $defenderTechModel = new UserTech();
        $defenderTechModel->weapon_technology = $defWeapon;
        $defenderTechModel->shielding_technology = $defShield;
        $defenderTechModel->armor_technology = $defArmor;
        $defenderPlayer->setUserTech($defenderTechModel);

        $defenderPlanet = $attackerPlayer->planets->current();

        $wins = 0;
        $losses = 0;
        $draws = 0;
        $totalRounds = 0;
        $totalDebrisMetal = 0;
        $totalDebrisCrystal = 0;
        $totalAttackerLostMetal = 0;
        $totalAttackerLostCrystal = 0;
        $totalAttackerLostDeuterium = 0;
        $totalDefenderLostMetal = 0;
        $totalDefenderLostCrystal = 0;
        $totalDefenderLostDeuterium = 0;

        for ($i = 0; $i < $iterations; $i++) {
            $attFleet = new AttackerFleet();
            $attFleet->units = clone $attackerUnits;
            $attFleet->player = $attackerPlayer;
            $attFleet->fleetMissionId = 0;
            $attFleet->ownerId = $attackerPlayer->getId();
            $attFleet->cargoResources = new Resources(0, 0, 0, 0);
            $attFleet->isInitiator = true;
            $attFleet->fleetMission = null;

            $defFleet = new DefenderFleet();
            $defFleet->units = clone $defenderUnits;
            $defFleet->player = $defenderPlayer;
            $defFleet->fleetMissionId = 0;
            $defFleet->ownerId = 999999;
            $defFleet->fleetMission = null;

            $engineType = $this->settingsService->get('battle_engine', 'rust');
            if ($engineType === 'php') {
                $engine = new PhpBattleEngine([$attFleet], $defenderPlanet, [$defFleet], $this->settingsService);
            } else {
                $engine = new RustBattleEngine([$attFleet], $defenderPlanet, [$defFleet], $this->settingsService);
            }

            $battleResult = $engine->simulateBattle();

            $attSurviving = $battleResult->attackerUnitsResult->getAmount();
            $defSurviving = $battleResult->defenderUnitsResult->getAmount();

            if ($attSurviving > 0 && $defSurviving === 0) {
                $wins++;
            } elseif ($attSurviving === 0 && $defSurviving > 0) {
                $losses++;
            } else {
                $draws++;
            }

            $totalRounds += count($battleResult->rounds);

            $totalDebrisMetal += $battleResult->debris->metal->get();
            $totalDebrisCrystal += $battleResult->debris->crystal->get();

            $totalAttackerLostMetal += $battleResult->attackerResourceLoss->metal->get();
            $totalAttackerLostCrystal += $battleResult->attackerResourceLoss->crystal->get();
            $totalAttackerLostDeuterium += $battleResult->attackerResourceLoss->deuterium->get();

            $totalDefenderLostMetal += $battleResult->defenderResourceLoss->metal->get();
            $totalDefenderLostCrystal += $battleResult->defenderResourceLoss->crystal->get();
            $totalDefenderLostDeuterium += $battleResult->defenderResourceLoss->deuterium->get();
        }

        // Calculate Averages
        $avgRounds = round($totalRounds / $iterations, 1);
        $avgDebrisMetal = (int)round($totalDebrisMetal / $iterations);
        $avgDebrisCrystal = (int)round($totalDebrisCrystal / $iterations);
        $avgDebrisTotal = $avgDebrisMetal + $avgDebrisCrystal;

        $avgAttLostMetal = (int)round($totalAttackerLostMetal / $iterations);
        $avgAttLostCrystal = (int)round($totalAttackerLostCrystal / $iterations);
        $avgAttLostDeut = (int)round($totalAttackerLostDeuterium / $iterations);
        $avgAttLostTotal = $avgAttLostMetal + $avgAttLostCrystal + $avgAttLostDeut;

        $avgDefLostMetal = (int)round($totalDefenderLostMetal / $iterations);
        $avgDefLostCrystal = (int)round($totalDefenderLostCrystal / $iterations);
        $avgDefLostDeut = (int)round($totalDefenderLostDeuterium / $iterations);
        $avgDefLostTotal = $avgDefLostMetal + $avgDefLostCrystal + $avgDefLostDeut;

        // Surviving Cargo Capacity for plunder
        $totalCargoCapacity = $attackerUnits->getTotalCargoCapacity($attackerPlayer);
        $maxPlunderFactor = 0.50; // Standard OGame loot 50%
        $plunderableMetal = (int)floor($targetMetal * $maxPlunderFactor);
        $plunderableCrystal = (int)floor($targetCrystal * $maxPlunderFactor);
        $plunderableDeuterium = (int)floor($targetDeuterium * $maxPlunderFactor);

        $plunderTotal = min($totalCargoCapacity, $plunderableMetal + $plunderableCrystal + $plunderableDeuterium);

        // Recyclers / Reapers needed
        $recyclersNeeded = (int)ceil($avgDebrisTotal / 20000);
        $reapersNeeded = (int)ceil($avgDebrisTotal / 10000);

        // Net Profit = (Loot + Debris) - Losses
        $netProfitMetal = $plunderableMetal + $avgDebrisMetal - $avgAttLostMetal;
        $netProfitCrystal = $plunderableCrystal + $avgDebrisCrystal - $avgAttLostCrystal;
        $netProfitDeut = $plunderableDeuterium - $avgAttLostDeut;
        $netProfitTotal = $netProfitMetal + $netProfitCrystal + $netProfitDeut;

        return [
            'iterations' => $iterations,
            'win_rate' => round(($wins / $iterations) * 100, 1),
            'draw_rate' => round(($draws / $iterations) * 100, 1),
            'loss_rate' => round(($losses / $iterations) * 100, 1),
            'avg_rounds' => $avgRounds,
            'debris' => [
                'metal' => $avgDebrisMetal,
                'crystal' => $avgDebrisCrystal,
                'total' => $avgDebrisTotal,
                'recyclers_needed' => $recyclersNeeded,
                'reapers_needed' => $reapersNeeded,
            ],
            'attacker_losses' => [
                'metal' => $avgAttLostMetal,
                'crystal' => $avgAttLostCrystal,
                'deuterium' => $avgAttLostDeut,
                'total' => $avgAttLostTotal,
            ],
            'defender_losses' => [
                'metal' => $avgDefLostMetal,
                'crystal' => $avgDefLostCrystal,
                'deuterium' => $avgDefLostDeut,
                'total' => $avgDefLostTotal,
            ],
            'plunder' => [
                'metal' => $plunderableMetal,
                'crystal' => $plunderableCrystal,
                'deuterium' => $plunderableDeuterium,
                'total' => $plunderTotal,
            ],
            'net_profit' => [
                'metal' => $netProfitMetal,
                'crystal' => $netProfitCrystal,
                'deuterium' => $netProfitDeut,
                'total' => $netProfitTotal,
            ],
        ];
    }
}

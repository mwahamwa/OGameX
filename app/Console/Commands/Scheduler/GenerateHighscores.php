<?php

namespace OGame\Console\Commands\Scheduler;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use OGame\Enums\LifeformType;
use OGame\Models\FleetMission;
use OGame\Models\Highscore;
use OGame\Models\PlanetLifeform;
use OGame\Models\User;
use OGame\Services\LifeformService;
use OGame\Services\ObjectService;
use OGame\Services\SettingsService;

#[Description('Generates Highscore data')]
#[Signature('ogamex:scheduler:generate-highscores')]
class GenerateHighscores extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(SettingsService $settingsService): void
    {
        $economySpeed = max(1, $settingsService->economySpeed());
        $divisor = 1000 * $economySpeed;

        $buildingObjects = [...ObjectService::getBuildingObjects(), ...ObjectService::getStationObjects()];
        $defenseObjects = ObjectService::getDefenseObjects();
        $militaryShipObjects = ObjectService::getMilitaryShipObjects();
        $civilShipObjects = ObjectService::getCivilShipObjects();
        $researchObjects = ObjectService::getResearchObjects();

        // Precompute building cost properties
        $buildingProps = [];
        foreach ($buildingObjects as $object) {
            $buildingProps[$object->machine_name] = [
                'factor' => (float)$object->price->factor,
                'metal' => (float)$object->price->resources->metal->get(),
                'crystal' => (float)$object->price->resources->crystal->get(),
                'deuterium' => (float)$object->price->resources->deuterium->get(),
            ];
        }

        // Precompute research cost properties
        $researchProps = [];
        foreach ($researchObjects as $object) {
            $researchProps[$object->machine_name] = [
                'factor' => (float)$object->price->factor,
                'metal' => (float)$object->price->resources->metal->get(),
                'crystal' => (float)$object->price->resources->crystal->get(),
                'deuterium' => (float)$object->price->resources->deuterium->get(),
            ];
        }

        // Precompute fixed unit prices
        $defensePrices = [];
        foreach ($defenseObjects as $object) {
            $defensePrices[$object->machine_name] = (float)$object->price->resources->sum();
        }

        $militaryShipPrices = [];
        foreach ($militaryShipObjects as $object) {
            $militaryShipPrices[$object->machine_name] = (float)$object->price->resources->sum();
        }

        $civilShipPrices = [];
        foreach ($civilShipObjects as $object) {
            $civilShipPrices[$object->machine_name] = (float)$object->price->resources->sum();
        }

        $calcCumulativeCost = static function (array $prop, int $level): float {
            if ($level <= 0) {
                return 0.0;
            }
            $metal = $prop['metal'];
            $crystal = $prop['crystal'];
            $deuterium = $prop['deuterium'];
            $factor = $prop['factor'];

            if ($level === 1) {
                return floor($metal) + floor($crystal) + floor($deuterium);
            }

            $cost = 0.0;
            if ($metal > 0) {
                $cost += ($factor == 1) ? floor($metal * $level) : floor($metal * (1 - pow($factor, $level)) / (1 - $factor));
            }
            if ($crystal > 0) {
                $cost += ($factor == 1) ? floor($crystal * $level) : floor($crystal * (1 - pow($factor, $level)) / (1 - $factor));
            }
            if ($deuterium > 0) {
                $cost += ($factor == 1) ? floor($deuterium * $level) : floor($deuterium * (1 - pow($factor, $level)) / (1 - $factor));
            }

            return $cost;
        };

        $clampInt = static function (float $val): int {
            if ($val >= PHP_INT_MAX) {
                return PHP_INT_MAX;
            }
            if ($val <= 0) {
                return 0;
            }
            return (int)floor($val);
        };

        $query = User::query()->whereHas('tech')->with(['tech', 'planets']);
        $this->info('Updating highscores...');
        $bar = $this->output->createProgressBar();
        $bar->start($query->count());

        $query->chunk(200, function ($users) use (
            $buildingProps,
            $defensePrices,
            $militaryShipPrices,
            $civilShipPrices,
            $researchProps,
            $calcCumulativeCost,
            $clampInt,
            $divisor,
            &$bar
        ) {
            $userIds = $users->pluck('id')->all();
            $fleetMissions = FleetMission::whereIn('user_id', $userIds)
                ->where('processed', false)
                ->get()
                ->groupBy('user_id');

            $allPlanetIds = $users->flatMap->planets->pluck('id')->all();
            $planetLifeforms = PlanetLifeform::whereIn('planet_id', $allPlanetIds)
                ->get()
                ->groupBy('planet_id');

            $records = [];
            $now = now();

            foreach ($users as $user) {
                // Research score
                $researchCostSum = 0.0;
                if ($user->tech) {
                    foreach ($researchProps as $machineName => $prop) {
                        $level = (int)($user->tech->{$machineName} ?? 0);
                        if ($level > 0) {
                            $researchCostSum += $calcCumulativeCost($prop, $level);
                        }
                    }
                }
                $researchScore = $clampInt($researchCostSum / $divisor);

                // Planets (buildings, defenses, ships)
                $planetBuildingsCost = 0.0;
                $planetMoonMilitaryBuildingsCost = 0.0;
                $planetDefenseCost = 0.0;
                $planetMilitaryShipsCost = 0.0;
                $planetCivilShipsCost = 0.0;

                foreach ($user->planets as $planet) {
                    foreach ($buildingProps as $machineName => $prop) {
                        $level = (int)($planet->{$machineName} ?? 0);
                        if ($level > 0) {
                            $costSum = $calcCumulativeCost($prop, $level);
                            $planetBuildingsCost += $costSum;
                            if (in_array($machineName, ['sensor_phalanx', 'jump_gate'], true)) {
                                $planetMoonMilitaryBuildingsCost += $costSum;
                            }
                        }
                    }

                    foreach ($defensePrices as $machineName => $price) {
                        $amount = (int)($planet->{$machineName} ?? 0);
                        if ($amount > 0) {
                            $planetDefenseCost += $price * $amount;
                        }
                    }

                    foreach ($militaryShipPrices as $machineName => $price) {
                        $amount = (int)($planet->{$machineName} ?? 0);
                        if ($amount > 0) {
                            $planetMilitaryShipsCost += $price * $amount;
                        }
                    }

                    foreach ($civilShipPrices as $machineName => $price) {
                        $amount = (int)($planet->{$machineName} ?? 0);
                        if ($amount > 0) {
                            $planetCivilShipsCost += $price * $amount;
                        }
                    }
                }

                // Fleet missions in transit
                $userMissions = $fleetMissions->get($user->id, collect());
                $fleetMilitaryShipsCost = 0.0;
                $fleetCivilShipsCost = 0.0;

                foreach ($userMissions as $mission) {
                    foreach ($militaryShipPrices as $machineName => $price) {
                        $amount = (int)($mission->{$machineName} ?? 0);
                        if ($amount > 0) {
                            $fleetMilitaryShipsCost += $price * $amount;
                        }
                    }

                    foreach ($civilShipPrices as $machineName => $price) {
                        $amount = (int)($mission->{$machineName} ?? 0);
                        if ($amount > 0) {
                            $fleetCivilShipsCost += $price * $amount;
                        }
                    }
                }

                // Lifeforms score
                $userLifeformCost = 0.0;
                foreach ($user->planets as $planet) {
                    $pLifeforms = $planetLifeforms->get($planet->id, collect());
                    foreach ($pLifeforms as $lifeform) {
                        if ($lifeform->lifeform_type === LifeformType::NONE) {
                            continue;
                        }

                        if (!empty($lifeform->buildings)) {
                            foreach ($lifeform->buildings as $bId => $lvl) {
                                if ($lvl > 0) {
                                    $userLifeformCost += LifeformService::calculateCumulativeBuildingCost((int) $bId, (int) $lvl);
                                }
                            }
                        }

                        if (!empty($lifeform->techs)) {
                            foreach ($lifeform->techs as $techData) {
                                $lvl = $techData['level'] ?? 0;
                                $tId = $techData['tech_id'] ?? null;
                                if ($tId !== null && $lvl > 0) {
                                    $userLifeformCost += LifeformService::calculateCumulativeTechCost((int) $tId, (int) $lvl);
                                }
                            }
                        }
                    }
                }
                $lifeformScore = $clampInt($userLifeformCost / $divisor);

                // Calculate final scores
                $totalBuildings = $clampInt($planetBuildingsCost / $divisor);
                $totalDefense = $clampInt($planetDefenseCost / $divisor);
                $totalMilitaryShips = $clampInt(($planetMilitaryShipsCost + $fleetMilitaryShipsCost) / $divisor);
                $totalCivilShips = $clampInt(($planetCivilShipsCost + $fleetCivilShipsCost) / $divisor);

                $general = $clampInt($totalBuildings + $totalDefense + $totalMilitaryShips + $totalCivilShips + $researchScore + $lifeformScore);
                $economy = $clampInt((($planetBuildingsCost - $planetMoonMilitaryBuildingsCost * 0.5) + $planetDefenseCost + ($planetCivilShipsCost + $fleetCivilShipsCost) * 0.5) / $divisor);
                $military = $clampInt((($planetMoonMilitaryBuildingsCost * 0.5) + $planetDefenseCost + ($planetMilitaryShipsCost + $fleetMilitaryShipsCost) + ($planetCivilShipsCost + $fleetCivilShipsCost) * 0.5) / $divisor);

                $records[] = [
                    'player_id' => $user->id,
                    'general' => $general,
                    'economy' => $economy,
                    'research' => $researchScore,
                    'military_built' => $military,
                    'military_destroyed' => $user->military_units_destroyed_points ?? 0,
                    'military_lost' => $user->military_units_lost_points ?? 0,
                    'honor_points' => $user->honor_points ?? 0,
                    'lifeform' => $lifeformScore,
                    'achievements' => (int)($user->achievement_points ?? 0),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $bar->advance();
            }

            if (!empty($records)) {
                Highscore::upsert(
                    $records,
                    ['player_id'],
                    ['general', 'economy', 'research', 'military_built', 'military_destroyed', 'military_lost', 'honor_points', 'lifeform', 'achievements', 'updated_at']
                );
            }
        });

        $this->info("\nAll highscores completed!");
    }
}

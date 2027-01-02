<?php

namespace Modules\Bots\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\GalacticEvents\Models\GalaxyAnomaly;
use Modules\GalacticEvents\Services\GalaxyAnomalyService;
use Modules\ProjectOrion\Services\ControlCenterService;
use Modules\ProjectOrion\Services\LithiumService;
use Modules\ProjectOrion\Services\OrionAnomalyService;
use Modules\ProjectOrion\Services\OrionGroupService;
use Modules\ShipArchitect\Services\CustomShipProductionService;
use OGame\Enums\CharacterClass;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameConstants\UniverseConstants;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet\Coordinate;
use OGame\Models\PlanetActiveItem;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Models\UserItem;
use OGame\Services\AllianceJumpBeaconService;
use OGame\Services\AuctioneerService;
use OGame\Services\BuildingQueueService;
use OGame\Services\CharacterClassService;
use OGame\Services\ExpeditionDepletionService;
use OGame\Services\FleetMissionService;
use OGame\Services\ImportExportService;
use OGame\Services\ItemService;
use OGame\Services\LifeformService;
use OGame\Services\MilitaryStatisticsService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\ResearchQueueService;
use OGame\Services\SettingsService;
use OGame\Services\UnitQueueService;
use Throwable;

/**
 * Interface for action utility score evaluators.
 */
interface ActionEvaluatorInterface
{
    /**
     * @return BotAction[]
     */
    public function evaluate(BotContext $context): array;
}

/**
 * Evaluator for critical emergencies (negative energy, saturated storages, full fields).
 */
class CriticalStateEvaluator implements ActionEvaluatorInterface
{
    public function evaluate(BotContext $context): array
    {
        if ($context->planetService->isMoon()) {
            return [];
        }

        $actions = [];

        $solarLevel = $context->getBuildingLevel('solar_plant');
        $fusionLevel = $context->getBuildingLevel('fusion_plant');
        $totalMines = $context->getBuildingLevel('metal_mine')
            + $context->getBuildingLevel('crystal_mine')
            + $context->getBuildingLevel('deuterium_synthesizer');
        $availableEnergy = $context->getEnergy();

        // 1. Critical energy (highest priority: score 2500+)
        if ($availableEnergy < 0 || ($totalMines >= 1 && $solarLevel === 0 && $fusionLevel === 0)) {
            $energyTechLevel = $context->getResearchLevel('energy_technology');
            $deutSynthLevel = $context->getBuildingLevel('deuterium_synthesizer');
            $shipyardLevel = $context->getBuildingLevel('shipyard');
            $severity = max(10.0, abs($availableEnergy));
            $score = 2500.0 + $severity;

            if ($availableEnergy < 0 && $shipyardLevel >= 1) {
                $satEnergy = max(1, (int) floor(($context->planetService->getPlanetTempMax() + 140) / 6));
                if ($satEnergy >= 15 && ($solarLevel >= 18 || abs($availableEnergy) >= 500)) {
                    $satsNeeded = min(2500, (int) ceil((abs($availableEnergy) * 1.15) / $satEnergy));
                    $actions[] = new BotAction('build_unit', 'solar_satellite', $satsNeeded, $score + 100.0, [
                        'reason' => 'ENERGY_DEFICIT_SOLAR_SATELLITES',
                    ]);
                }
            }

            if (
                ($solarLevel >= 18 || $context->planetService->getPlanetTempMax() <= 0 || abs($availableEnergy) >= 5000)
                && $energyTechLevel >= 3
                && $deutSynthLevel >= 5
                && $context->getDeuterium() >= 10000
            ) {
                $fusionNextLevel = $fusionLevel + 1;
                $actions[] = new BotAction('build_building', 'fusion_plant', $fusionNextLevel, $score + 50.0, [
                    'reason' => 'ENERGY_DEFICIT_SMART_FUSION',
                ]);
            } else {
                $actions[] = new BotAction('build_building', 'solar_plant', $solarLevel + 1, $score, [
                    'reason' => 'ENERGY_DEFICIT_REROUTE',
                ]);
            }
        } elseif ($availableEnergy < 15) {
            // Strategic preventive energy buffer (above max mine ROI 260, without locking < 1000)
            $actions[] = new BotAction('build_building', 'solar_plant', $solarLevel + 1, 280.0 + (15 - $availableEnergy) * 2.0, [
                'reason' => 'ENERGY_BUFFER_PREVENTIVE',
            ]);
        }

        // 2. Smart storage management: critical urgency >= 90% only, moderate buffer >= 70%
        $metal = $context->getMetal();
        $crystal = $context->getCrystal();
        $deut = $context->getDeuterium();

        $metalMax = max(10000.0, $context->getMetalStorage());
        $crystalMax = max(10000.0, $context->getCrystalStorage());
        $deutMax = max(10000.0, $context->getDeuteriumStorage());

        $metalStoreLevel = $context->getBuildingLevel('metal_store');
        $crystalStoreLevel = $context->getBuildingLevel('crystal_store');
        $deutStoreLevel = $context->getBuildingLevel('deuterium_store');

        $metalMineLevel = $context->getBuildingLevel('metal_mine');
        $crystalMineLevel = $context->getBuildingLevel('crystal_mine');
        $deutSynthLevel = $context->getBuildingLevel('deuterium_synthesizer');

        $metalRatio = $metal / $metalMax;
        $crystalRatio = $crystal / $crystalMax;
        $deutRatio = $deut / $deutMax;

        if ($metalRatio >= 0.90 || ($metalStoreLevel === 0 && $metalMineLevel >= 6)) {
            $actions[] = new BotAction('build_building', 'metal_store', $metalStoreLevel + 1, 1400.0 + ($metalRatio * 100.0), [
                'reason' => 'CRITICAL_STORAGE_METAL_SATURATION',
            ]);
        } elseif ($metalRatio >= 0.70) {
            $actions[] = new BotAction('build_building', 'metal_store', $metalStoreLevel + 1, 135.0 + ($metalRatio * 100.0), [
                'reason' => 'STRATEGIC_STORAGE_BUFFER',
            ]);
        }

        if ($crystalRatio >= 0.90 || ($crystalStoreLevel === 0 && $crystalMineLevel >= 6)) {
            $actions[] = new BotAction('build_building', 'crystal_store', $crystalStoreLevel + 1, 1450.0 + ($crystalRatio * 100.0), [
                'reason' => 'CRITICAL_STORAGE_CRYSTAL_SATURATION',
            ]);
        } elseif ($crystalRatio >= 0.70) {
            $actions[] = new BotAction('build_building', 'crystal_store', $crystalStoreLevel + 1, 138.0 + ($crystalRatio * 100.0), [
                'reason' => 'STRATEGIC_STORAGE_BUFFER',
            ]);
        }

        if ($deutRatio >= 0.90 || ($deutStoreLevel === 0 && $deutSynthLevel >= 5)) {
            $actions[] = new BotAction('build_building', 'deuterium_store', $deutStoreLevel + 1, 1420.0 + ($deutRatio * 100.0), [
                'reason' => 'CRITICAL_STORAGE_DEUTERIUM_SATURATION',
            ]);
        } elseif ($deutRatio >= 0.70) {
            $actions[] = new BotAction('build_building', 'deuterium_store', $deutStoreLevel + 1, 132.0 + ($deutRatio * 100.0), [
                'reason' => 'STRATEGIC_STORAGE_BUFFER',
            ]);
        }

        // 3. Planet field space / Terraformer
        $freeFields = $context->getMaxFields() - $context->getUsedFields();
        if ($freeFields <= 4 && $freeFields > 0) {
            $terraformerLevel = $context->getBuildingLevel('terraformer') + 1;
            $energyTechLevel = $context->getResearchLevel('energy_technology');
            $nanoLevel = $context->getBuildingLevel('nano_factory');

            if ($nanoLevel < 1) {
                $actions[] = new BotAction('build_building', 'nano_factory', 1, 980.0, [
                    'reason' => 'TERRAFORMER_PREREQ_NANO',
                ]);
            }
            if ($energyTechLevel < 12 && !$context->isResearchInProgress()) {
                $actions[] = new BotAction('launch_research', 'energy_technology', 12, 990.0, [
                    'reason' => 'TERRAFORMER_PREREQ_ENERGY_TECH',
                ]);
            }

            $score = 900.0 + ((5 - $freeFields) * 50);
            $actions[] = new BotAction('build_building', 'terraformer', $terraformerLevel, $score, [
                'reason' => 'CRITICAL_SPACE_TERRAFORMER_LOCK',
            ]);
        }

        return $actions;
    }
}

/**
 * Strategic evaluator scoring actions according to the bot AI profile.
 */
class ProfileStrategyEvaluator implements ActionEvaluatorInterface
{
    public function evaluate(BotContext $context): array
    {
        $actions = [];

        $metalLevel = $context->getBuildingLevel('metal_mine');
        $crystalLevel = $context->getBuildingLevel('crystal_mine');
        $deutLevel = $context->getBuildingLevel('deuterium_synthesizer');
        $solarLevel = $context->getBuildingLevel('solar_plant');
        $fusionLevel = $context->getBuildingLevel('fusion_plant');
        $labLevel = $context->getBuildingLevel('research_lab');
        $robotLevel = $context->getBuildingLevel('robot_factory');
        $shipyardLevel = $context->getBuildingLevel('shipyard');

        $availableEnergy = $context->getEnergy();
        $hasEnergyEmergency = $availableEnergy < 0 || (($metalLevel + $crystalLevel + $deutLevel) >= 1 && $solarLevel === 0 && $fusionLevel === 0);

        $metalWeight = match ($context->profile) {
            'MINEUR' => 1.08,
            'SCIENTIFIQUE' => 0.85,
            default => 1.02,
        };
        $crystalWeight = match ($context->profile) {
            'MINEUR' => 1.04,
            'SCIENTIFIQUE' => 1.12,
            default => 0.95,
        };
        $deutWeight = match ($context->profile) {
            'MINEUR' => 0.98,
            'SCIENTIFIQUE' => 1.14,
            default => 1.12,
        };

        if (!$hasEnergyEmergency) {
            $needsProspectiveSolar = false;
            $metalRoi = $this->calculateMineRoiScore($context, 'metal_mine', $metalWeight);
            $crystalRoi = $this->calculateMineRoiScore($context, 'crystal_mine', $crystalWeight);
            $deutRoi = $this->calculateMineRoiScore($context, 'deuterium_synthesizer', $deutWeight);

            if ($metalLevel <= $crystalLevel + 4) {
                if ($availableEnergy >= $this->calculateMineEnergyDelta('metal_mine', $metalLevel)) {
                    $actions[] = new BotAction('build_building', 'metal_mine', $metalLevel + 1, $metalRoi['score'], ['roi' => $metalRoi['roi']]);
                } else {
                    $needsProspectiveSolar = true;
                }
            }
            if ($crystalLevel <= $deutLevel + 3) {
                if ($availableEnergy >= $this->calculateMineEnergyDelta('crystal_mine', $crystalLevel)) {
                    $actions[] = new BotAction('build_building', 'crystal_mine', $crystalLevel + 1, $crystalRoi['score'], ['roi' => $crystalRoi['roi']]);
                } else {
                    $needsProspectiveSolar = true;
                }
            }
            if ($deutLevel < $metalLevel - 1 || $context->profile !== 'MINEUR') {
                if ($availableEnergy >= $this->calculateMineEnergyDelta('deuterium_synthesizer', $deutLevel)) {
                    $actions[] = new BotAction('build_building', 'deuterium_synthesizer', $deutLevel + 1, $deutRoi['score'], ['roi' => $deutRoi['roi']]);
                } else {
                    $needsProspectiveSolar = true;
                }
            }

            if ($needsProspectiveSolar) {
                $actions[] = new BotAction('build_building', 'solar_plant', $solarLevel + 1, 275.0, [
                    'reason' => 'PROSPECTIVE_ENERGY_REQUIRED',
                ]);
            }
        }

        switch ($context->profile) {
            case 'MINEUR':
                if ($robotLevel < 10) {
                    $actions[] = new BotAction('build_building', 'robot_factory', $robotLevel + 1, 85.0);
                }
                if ($shipyardLevel < 8) {
                    $actions[] = new BotAction('build_building', 'shipyard', $shipyardLevel + 1, 80.0);
                }
                if ($labLevel < 5) {
                    $actions[] = new BotAction('build_building', 'research_lab', $labLevel + 1, 75.0);
                }
                break;

            case 'SCIENTIFIQUE':
                if ($labLevel < 14) {
                    $actions[] = new BotAction('build_building', 'research_lab', $labLevel + 1, 125.0);
                }
                if ($shipyardLevel < 9) {
                    $actions[] = new BotAction('build_building', 'shipyard', $shipyardLevel + 1, 85.0);
                }
                if ($robotLevel < 10) {
                    $actions[] = new BotAction('build_building', 'robot_factory', $robotLevel + 1, 80.0);
                }
                break;

            case 'RAIDEUR':
                if ($shipyardLevel < 12) {
                    $actions[] = new BotAction('build_building', 'shipyard', $shipyardLevel + 1, 120.0);
                }
                if ($shipyardLevel >= 4) {
                    $actions[] = new BotAction('build_unit', 'light_fighter', 5, 85.0);
                }
                if ($labLevel < 6) {
                    $actions[] = new BotAction('build_building', 'research_lab', $labLevel + 1, 75.0);
                }
                if ($robotLevel < 10) {
                    $actions[] = new BotAction('build_building', 'robot_factory', $robotLevel + 1, 80.0);
                }
                break;
        }

        // Dynamic Astrophysics ROI (slot unlock check) & Plasma Technology ROI (mine multiplier)
        if (!$context->isResearchInProgress() && $labLevel >= 3) {
            $astroLevel = $context->getResearchLevel('astrophysics');
            $planetCount = count($context->playerService->planets->all());
            $maxColonies = 1 + (int) floor(($astroLevel + 1) / 2);
            $astroBase = $context->profile === 'SCIENTIFIQUE' ? 145.0 : 110.0;
            if ($planetCount >= $maxColonies) {
                $astroBase += 45.0;
            }
            $actions[] = new BotAction('launch_research', 'astrophysics', $astroLevel + 1, $astroBase, [
                'reason' => $planetCount >= $maxColonies ? 'ASTRO_COLONY_SLOT_UNLOCK' : 'ASTRO_EXPANSION_ROI',
            ]);

            if (
                $labLevel >= 4
                && ($metalLevel + $crystalLevel + $deutLevel) >= 12
                && $context->getResearchLevel('energy_technology') >= 8
                && $context->getResearchLevel('laser_technology') >= 10
                && $context->getResearchLevel('ion_technology') >= 5
            ) {
                $plasmaLevel = $context->getResearchLevel('plasma_technology') + 1;
                $plasmaScore = 80.0 + min(140.0, (($metalLevel * 1.0) + ($crystalLevel * 0.66)) * 2.5);
                $actions[] = new BotAction('launch_research', 'plasma_technology', $plasmaLevel, $plasmaScore, [
                    'reason' => 'PLASMA_PRODUCTION_MULTIPLIER_ROI',
                ]);
            }
        }

        // Subtype Modulators
        if ($context->subType === 'DEFENSIF') {
            if ($shipyardLevel >= 1) {
                $actions[] = new BotAction('build_unit', 'rocket_launcher', 10, 105.0, ['reason' => 'DEFENSIVE_SUBTYPE_BUNKER']);
                if ($shipyardLevel >= 2) {
                    $actions[] = new BotAction('build_unit', 'light_laser', 5, 100.0, ['reason' => 'DEFENSIVE_SUBTYPE_LASER']);
                }
                if ($shipyardLevel >= 6) {
                    $actions[] = new BotAction('build_unit', 'gauss_cannon', 2, 95.0, ['reason' => 'DEFENSIVE_SUBTYPE_GAUSS']);
                }
            }
        } elseif ($context->subType === 'OFFENSIF') {
            if ($shipyardLevel >= 4) {
                $actions[] = new BotAction('build_unit', 'cruiser', 3, 110.0, ['reason' => 'OFFENSIVE_SUBTYPE_CRUISER']);
                $actions[] = new BotAction('build_unit', 'light_fighter', 15, 105.0, ['reason' => 'OFFENSIVE_SUBTYPE_FODDER']);
            }
            if ($shipyardLevel >= 7) {
                $actions[] = new BotAction('build_unit', 'battle_ship', 2, 115.0, ['reason' => 'OFFENSIVE_SUBTYPE_BATTLESHIP']);
            }
        }

        $depotLevel = $context->getBuildingLevel('alliance_depot');
        $userAllianceId = $context->playerService->getUser()->alliance_id;
        if ($userAllianceId !== null && $shipyardLevel >= 2 && $depotLevel < 3) {
            $actions[] = new BotAction('build_building', 'alliance_depot', $depotLevel + 1, 65.0);
        }

        if (!$context->hasCargoShips() && !$hasEnergyEmergency && $metalLevel >= 4 && $crystalLevel >= 2 && $deutLevel >= 1 && $solarLevel >= 4) {
            if ($robotLevel < 2) {
                $actions[] = new BotAction('build_building', 'robot_factory', 2, 380.0, [
                    'reason' => 'ROBOT_REQUIRED_FOR_SHIPYARD',
                ]);
            }
            if ($shipyardLevel < 2) {
                $actions[] = new BotAction('build_building', 'shipyard', 2, 370.0, [
                    'reason' => 'SHIPYARD_REQUIRED_FOR_CARGO',
                ]);
            }
            if ($labLevel < 1) {
                $actions[] = new BotAction('build_building', 'research_lab', 1, 360.0, [
                    'reason' => 'LAB_REQUIRED_FOR_COMBUSTION',
                ]);
            }
            $combustionLevel = $context->getResearchLevel('combustion_drive');
            if ($combustionLevel < 1 && !$context->isResearchInProgress() && $labLevel >= 1) {
                $actions[] = new BotAction('launch_research', 'combustion_drive', 1, 350.0, [
                    'reason' => 'COMBUSTION_REQUIRED_FOR_CARGO',
                ]);
            }
            if ($shipyardLevel >= 2 && $combustionLevel >= 1) {
                $actions[] = new BotAction('build_unit', 'small_cargo', 2, 340.0, [
                    'reason' => 'LOGISTICS_NO_CARGO_URGENT',
                ]);
            }
        }

        return $actions;
    }

    private function calculateMineEnergyDelta(string $machineName, int $currentLevel): int
    {
        $nextLevel = $currentLevel + 1;
        $baseFactor = $machineName === 'deuterium_synthesizer' ? 20.0 : 10.0;
        $nextConsumption = (int) ceil($baseFactor * $nextLevel * pow(1.1, $nextLevel));
        $currentConsumption = $currentLevel > 0 ? (int) ceil($baseFactor * $currentLevel * pow(1.1, $currentLevel)) : 0;

        return max(1, $nextConsumption - $currentConsumption);
    }

    /**
     * Compute real OGame MSU-weighted hourly delta / cost ROI score for a resource mine.
     *
     * @return array{score: float, roi: float}
     */
    private function calculateMineRoiScore(BotContext $context, string $machineName, float $profileWeight): array
    {
        $level = $context->getBuildingLevel($machineName);
        $nextLevel = $level + 1;

        $price = ObjectService::getObjectPrice($machineName, $context->planetService);
        $weightedCost = max(
            1.0,
            ($price->metal->get() * 1.0)
            + ($price->crystal->get() * 1.5)
            + ($price->deuterium->get() * 2.5)
        );

        $weightedDelta = match ($machineName) {
            'metal_mine' => (
                (30.0 * $nextLevel * pow(1.1, $nextLevel))
                - ($level > 0 ? 30.0 * $level * pow(1.1, $level) : 0.0)
            ) * 1.0,
            'crystal_mine' => (
                (20.0 * $nextLevel * pow(1.1, $nextLevel))
                - ($level > 0 ? 20.0 * $level * pow(1.1, $level) : 0.0)
            ) * 1.5,
            default => (
                (10.0 * $nextLevel * pow(1.1, $nextLevel) * max(0.2, 1.36 - 0.004 * $context->planetService->getPlanetTempAvg()))
                - ($level > 0 ? 10.0 * $level * pow(1.1, $level) * max(0.2, 1.36 - 0.004 * $context->planetService->getPlanetTempAvg()) : 0.0)
            ) * 2.5,
        };

        $roi = ($weightedDelta * 10000.0) / $weightedCost;
        $baseScore = (80.0 + (log10(max(1.0, $roi * 100.0)) * 35.0)) * $profileWeight;

        return [
            'score' => round(max(75.0, min(260.0, $baseScore)), 2),
            'roi' => round($roi, 4),
        ];
    }
}

/**
 * Evaluator for the reactive tech tree and strategic v2 milestones.
 */
class GoalOrientedTechTreeEvaluator implements ActionEvaluatorInterface
{
    public function __construct(private BotTechTreePlanner $planner)
    {
    }

    public function evaluate(BotContext $context): array
    {
        return $this->planner->evaluateTechTreeGoals($context);
    }
}

/**
 * Evaluator for threat adaptation and defensive retaliation v2.
 */
class ThreatAdaptationEvaluator implements ActionEvaluatorInterface
{
    public function __construct(private BotThreatAdaptationService $threatService)
    {
    }

    public function evaluate(BotContext $context): array
    {
        $actions = [];

        $defRecs = $this->threatService->getThreatDefenseRecommendations($context);
        foreach ($defRecs as $rec) {
            $actions[] = new BotAction(
                type: 'build_unit',
                target: $rec['target'],
                targetLevel: $rec['amount'],
                score: $rec['score'],
                payload: ['reason' => $rec['reason']]
            );
        }

        $fleetRecs = $this->threatService->getThreatFleetRecommendations($context);
        foreach ($fleetRecs as $rec) {
            $actions[] = new BotAction(
                type: 'build_unit',
                target: $rec['target'],
                targetLevel: $rec['amount'],
                score: $rec['score'],
                payload: ['reason' => $rec['reason']]
            );
        }

        return $actions;
    }
}

/**
 * Dynamic decision engine: aggregates candidate actions and selects the highest-scoring action.
 */
class DynamicDecisionEngine
{
    /** @var ActionEvaluatorInterface[] */
    private array $evaluators;

    private BotAiFfiService $aiFfiService;

    public function __construct(
        BotTechTreePlanner|null $planner = null,
        BotThreatAdaptationService|null $threatService = null,
        BotAiFfiService|null $aiFfiService = null
    ) {
        $this->evaluators = [
            new CriticalStateEvaluator(),
            new ThreatAdaptationEvaluator($threatService ?? resolve(BotThreatAdaptationService::class)),
            new GoalOrientedTechTreeEvaluator($planner ?? resolve(BotTechTreePlanner::class)),
            new ProfileStrategyEvaluator(),
        ];
        $this->aiFfiService = $aiFfiService ?? resolve(BotAiFfiService::class);
    }

    /**
     * @return BotAction[]
     */
    public function evaluateRankedActions(BotContext $context): array
    {
        $mode = $this->aiFfiService->getMode();
        if ($mode === 'autonomous') {
            $prediction = $this->aiFfiService->predict($context);
            if ($prediction !== null) {
                $autonomousActions = $this->aiFfiService->buildAutonomousActions($context, $prediction);
                if ($autonomousActions !== []) {
                    $this->aiFfiService->logAutonomousDecision($context, $autonomousActions[0], $prediction, count($autonomousActions));
                }

                return $autonomousActions;
            }
        }

        $allActions = [];

        foreach ($this->evaluators as $evaluator) {
            $actions = $evaluator->evaluate($context);
            foreach ($actions as $action) {
                $allActions[] = $action;
            }
        }

        if (empty($allActions)) {
            return [];
        }

        usort($allActions, function (BotAction $a, BotAction $b) {
            return $b->score <=> $a->score;
        });

        $mode = $this->aiFfiService->getMode();
        if ($mode !== 'off') {
            $prediction = $this->aiFfiService->predict($context);
            if ($prediction !== null) {
                $phpBest = $allActions[0];
                if ($mode === 'shadow') {
                    $this->aiFfiService->logShadowDecision($context, $phpBest, $prediction);
                } elseif ($mode === 'active') {
                    foreach ($allActions as $action) {
                        $boost = $this->aiFfiService->scoreActionBoost($action, $prediction);
                        if ($boost !== 0.0) {
                            $action->score += $boost;
                            $action->payload['ai_boost'] = $boost;
                        }
                    }

                    usort($allActions, function (BotAction $a, BotAction $b) {
                        return $b->score <=> $a->score;
                    });
                    if (($allActions[0]->type . ':' . $allActions[0]->target) !== ($phpBest->type . ':' . $phpBest->target)) {
                        $allActions[0]->payload['ai_overrode'] = true;
                    }
                    $this->aiFfiService->logShadowDecision($context, $phpBest, $prediction, $allActions[0]);
                }
            }
        }

        return $allActions;
    }

    public function evaluateBestAction(BotContext $context): BotAction|null
    {
        $ranked = $this->evaluateRankedActions($context);
        if (empty($ranked)) {
            return null;
        }

        $bestAction = $ranked[0];
        $json = json_encode([
            'timestamp' => now()->format('Y-m-d H:i:s'),
            'event' => 'DECISION_MADE',
            'bot_id' => $context->botId,
            'bot' => $context->botName,
            'planet' => $context->planetName,
            'profile' => $context->profile,
            'sub_type' => $context->subType,
            'selected_action' => $bestAction->type,
            'target' => $bestAction->target,
            'target_level' => $bestAction->targetLevel,
            'score' => $bestAction->score,
            'payload' => $bestAction->payload
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($json !== false) {
            Log::channel('bots')->info($json);
        }

        return $bestAction;
    }
}

class BotTurnService
{
    public const PROFILE_MINER = 'MINEUR';
    public const PROFILE_RAIDER = 'RAIDEUR';
    public const PROFILE_SCIENTIST = 'SCIENTIFIQUE';

    public const SUBTYPE_DEFENSIVE = 'DEFENSIF';
    public const SUBTYPE_BALANCED = 'EQUILIBRE';
    public const SUBTYPE_OFFENSIVE = 'OFFENSIF';

    /**
     * Maximum units a bot can order in a single queue entry.
     * Prevents BIGINT overflow and excessive queue flooding at x1000 speed.
     */
    public const MAX_UNITS_PER_ORDER = 500_000;

    private DynamicDecisionEngine $decisionEngine;

    /** @var array<int, Collection<int, UserItem>> */
    private array $botInventoryCache = [];

    private BotAiFfiService $botAiFfiService;

    private BotAiTrajectoryLogger $trajectoryLogger;

    private BotFleetDispatchGuard $fleetDispatchGuard;

    private BotLifeformService $botLifeformService;

    private BotOrionService $botOrionService;

    public function __construct(
        private ObjectService $objectService,
        private BuildingQueueService $buildingQueueService,
        private ResearchQueueService $researchQueueService,
        private UnitQueueService $unitQueueService,
        private FleetMissionService $fleetMissionService,
        private BotCombatService $botCombatService,
        private BotAcsService $botAcsService,
        private BotColonizationService $botColonizationService,
        private BotAllianceService $botAllianceService,
        private BotAcsDefendService $botAcsDefendService,
        private BotCommunicationService $botCommunicationService,
        private BotMoonService $botMoonService,
        private BotFleetsaveService $botFleetsaveService,
        private BotTechTreePlanner $botTechTreePlanner,
        private BotThreatAdaptationService $botThreatAdaptationService,
        DynamicDecisionEngine|null $decisionEngine = null,
        BotAiFfiService|null $botAiFfiService = null,
        BotAiTrajectoryLogger|null $trajectoryLogger = null,
        BotFleetDispatchGuard|null $fleetDispatchGuard = null,
        BotLifeformService|null $botLifeformService = null,
        BotOrionService|null $botOrionService = null
    ) {
        $this->botAiFfiService = $botAiFfiService ?? resolve(BotAiFfiService::class);
        $this->trajectoryLogger = $trajectoryLogger ?? resolve(BotAiTrajectoryLogger::class);
        $this->fleetDispatchGuard = $fleetDispatchGuard ?? resolve(BotFleetDispatchGuard::class);
        $this->botLifeformService = $botLifeformService ?? resolve(BotLifeformService::class);
        $this->botOrionService = $botOrionService ?? resolve(BotOrionService::class);
        $this->decisionEngine = $decisionEngine ?? new DynamicDecisionEngine(
            $this->botTechTreePlanner,
            $this->botThreatAdaptationService,
            $this->botAiFfiService
        );
    }

    /**
     * Traite le tour d'un bot individuel avec verrouillage atomique anti-concurrence.
     */
    public function processBotTurn(int $botId, callable|null $logger = null, bool $force = false): void
    {
        $lock = Cache::lock("bot_turn_{$botId}", 120);

        if (!$force && !$lock->get()) {
            $this->logJson('BOT_TURN_LOCKED', [
                'bot_id' => $botId,
                'reason' => 'Another worker is processing this bot'
            ]);
            return;
        }

        try {
            date_default_timezone_set('Europe/Paris');

            $bot = User::where('id', $botId)->where('is_bot', true)->first();
            if (!$bot) {
                return;
            }

            $now = now();
            $nowTime = time();

            DB::table('users')->where('id', $bot->id)->update([
                'updated_at' => $now,
                'time' => (string)$nowTime
            ]);

            $profile = $bot->bot_profile ?? $this->determineProfile($bot->id);
            $subType = $bot->bot_sub_type ?? $this->determineSubType($bot->id);

            if ($logger) {
                $logger("🤖 BOT : {$bot->username} (ID: {$bot->id}) - Profil : [{$profile}] - Posture : [{$subType}]");
            }

            $this->logJson('BOT_CYCLE_START', [
                'bot' => $bot->username,
                'bot_id' => $bot->id,
                'profile' => $profile,
                'sub_type' => $subType,
            ]);

            /** @var PlayerServiceFactory $playerServiceFactory */
            $playerServiceFactory = app(PlayerServiceFactory::class);
            $playerService = $playerServiceFactory->make($bot->id, true);
            app()->instance(PlayerService::class, $playerService);

            try {
                if (method_exists($playerService, 'updateFleetMissions')) {
                    $playerService->updateFleetMissions();
                }
            } catch (Throwable $e) {
                $this->logJson('USER_FLEET_UPDATE_ERROR', ['bot' => $bot->username, 'bot_id' => $bot->id], $e);
            }

            try {
                $playerService->updateResearchQueue();
            } catch (Throwable $e) {
                $this->logJson('USER_RESEARCH_UPDATE_ERROR', ['bot' => $bot->username, 'bot_id' => $bot->id], $e);
            }

            $playerService->load($bot->id);
            $this->processBotCharacterClass($playerService, $profile, $logger);

            // Pre-fetch player researches once per bot cycle
            $researchesList = [
                'energy_technology', 'laser_technology', 'ion_technology', 'hyperspace_technology',
                'plasma_technology', 'combustion_drive', 'impulse_drive', 'hyperspace_drive',
                'espionage_technology', 'computer_technology', 'astrophysics',
                'intergalactic_research_network', 'graviton_technology', 'weapon_technology',
                'shielding_technology', 'armor_technology'
            ];
            $researchesLevels = $this->collectResearchesLevels($playerService);

            $maxActionsPerTurn = max(1, (int) config('bots.max_actions_per_turn', 15));
            $maxTurnSeconds = max(2.0, (float) config('bots.max_turn_seconds', 8.0));
            $turnDeadline = microtime(true) + $maxTurnSeconds;
            $turnActions = 0;

            $isAutonomousAi = $this->botAiFfiService->getMode() === 'autonomous' && $this->botAiFfiService->isAvailable();
            if (!$isAutonomousAi) {
                try {
                    $this->processBotResearch($playerService, $profile, $subType, $researchesLevels, $logger, $turnActions, $maxActionsPerTurn, $turnDeadline);
                } catch (Throwable $e) {
                    $this->logJson('RESEARCH_PROCESS_ERROR', ['bot' => $bot->username, 'profile' => $profile, 'sub_type' => $subType], $e);
                }
            }

            // Execute turn loop for each planet
            $allBodyServices = $playerService->planets->all();
            $allBodyIds = array_map(static fn (PlanetService $body): int => $body->getPlanetId(), $allBodyServices);
            if ($allBodyIds !== []) {
                app(LifeformService::class)->preloadForPlanets($allBodyServices);
                BuildingQueueService::preloadForPlanets($allBodyIds);
                UnitQueueService::preloadForPlanets($allBodyIds);
                BotAiFfiService::preloadOrionAndAllianceForPlayer($playerService);
                if (app()->bound(LithiumService::class)) {
                    LithiumService::preloadConvertersForPlanets($allBodyIds);
                }
                PlanetService::preloadActiveItemsForPlanets($allBodyServices);
                $this->botFleetsaveService->preloadIncomingThreatsForPlanets($allBodyIds);
                $this->botAiFfiService->preloadInFlightUnits($playerService);
            }

            $planets = $playerService->planets->allPlanets();
            $totalPlanets = count($planets);
            $evaluatedPlanetsCount = 0;
            $savingPlanetsCount = 0;
            foreach ($planets as $planetIndex => $planetService) {
                $planetName = $planetService->getPlanetName();
                $planetId = $planetService->getPlanetId();

                try {
                    $planetService->update();
                } catch (Throwable $e) {
                    $this->logJson('PLANET_REFRESH_ERROR', ['bot' => $bot->username, 'planet' => $planetName], $e);
                }

                try {
                    $this->managePlanetEnergyAndPower($playerService, $planetService, $logger);
                } catch (Throwable $e) {
                    $this->logJson('CRAWLER_ENERGY_ERROR', ['bot' => $bot->username, 'planet' => $planetName], $e);
                }

                $fleetsaved = false;
                try {
                    $fleetsaved = $this->botFleetsaveService->processFleetsave($playerService, $planetService, $logger);
                } catch (Throwable $e) {
                    $this->logJson('FLEET_SAVE_ERROR', ['bot' => $bot->username, 'planet' => $planetName], $e);
                }

                if ($logger) {
                    $logger("📍 [Planète : {$planetName} - Coordonnées : {$planetService->getPlanetCoordinates()->asString()}]");
                }

                $shouldSaveResources = false;
                $anyExecutedBuilding = false;
                $anyExecutedUnit = false;
                $remainingPlanets = max(1, $totalPlanets - $planetIndex);
                $budgetRemaining = max(0, $maxActionsPerTurn - $turnActions);
                $planetActionCap = $budgetRemaining > 0 ? max(1, intdiv($budgetRemaining, $remainingPlanets)) : 0;
                $planetActionsUsed = 0;
                $maxPlanetPasses = min(25, max(1, $planetActionCap));
                if ($turnActions < $maxActionsPerTurn && microtime(true) < $turnDeadline) {
                    $evaluatedPlanetsCount++;
                }

                for ($pass = 0; $pass < $maxPlanetPasses && $planetActionsUsed < $planetActionCap && $turnActions < $maxActionsPerTurn && microtime(true) < $turnDeadline; $pass++) {
                    if ($pass > 0) {
                        BuildingQueueService::clearCache($planetId);
                        UnitQueueService::clearCache($planetId);
                        try {
                            $planetService->update();
                            $this->managePlanetEnergyAndPower($playerService, $planetService, $logger);
                        } catch (Throwable) {
                            break;
                        }
                    }

                    try {
                        $merchantUrgency = $isAutonomousAi ? (float) ($this->botAiFfiService->getLastStrategy()['merchant_urgency'] ?? 0.5) : 0.5;
                        $this->processBotMerchantExchange($playerService, $planetService, $profile, $logger, $merchantUrgency, $isAutonomousAi);
                    } catch (Throwable $e) {
                        $this->logJson('MERCHANT_ERROR', ['bot' => $bot->username, 'planet' => $planetName], $e);
                    }

                    $hasIncomingThreat = $this->botFleetsaveService->hasIncomingThreat($planetId);
                    $context = new BotContext(
                        botId: $bot->id,
                        botName: $bot->username,
                        planetId: $planetId,
                        planetName: $planetName,
                        profile: $profile,
                        playerService: $playerService,
                        planetService: $planetService,
                        researches: $researchesLevels,
                        characterClass: $bot->character_class ?? 0,
                        subType: $subType,
                        incomingThreat: $hasIncomingThreat
                    );

                    $recordTrajectory = $this->trajectoryLogger->isEnabled();
                    $beforeFeatures = $recordTrajectory ? $this->botAiFfiService->extractFeatures($context) : [];
                    $beforeEnergy = $recordTrajectory ? $context->getEnergy() : 0.0;
                    $beforeProdMsu = $recordTrajectory
                        ? ($planetService->getMetalProductionPerHour() + ($planetService->getCrystalProductionPerHour() * 1.5) + ($planetService->getDeuteriumProductionPerHour() * 2.5))
                        : 0.0;

                    $rankedActions = $this->decisionEngine->evaluateRankedActions($context);
                    $executed = false;
                    $executedTypes = [];
                    $passExecutedActions = [];
                    $blockLowerBuildings = false;

                    foreach ($rankedActions as $action) {
                        if ($planetActionsUsed >= $planetActionCap || $turnActions >= $maxActionsPerTurn || count($executedTypes) >= 3) {
                            break;
                        }

                        // Avoid duplicating the same action type in one pass (max 1 building, 1 research, 1 unit batch)
                        if (in_array($action->type, $executedTypes, true)) {
                            continue;
                        }

                        // If a critical building (>= 1000) is waiting for resources, do not spend on lower-priority buildings
                        if ($blockLowerBuildings && $action->type === 'build_building') {
                            continue;
                        }

                        // Do not queue new ships on a planet right after evacuating via fleetsave
                        if ($fleetsaved && $action->type === 'build_unit') {
                            continue;
                        }

                        // In autonomous ONNX mode, allow at most 1 unit batch pass per planet per turn so shipyard doesn't drain mine/research funds across multi-passes
                        if ($isAutonomousAi && $anyExecutedUnit && $action->type === 'build_unit') {
                            continue;
                        }

                        if ($action->type === 'strategic' && $action->target === 'save_resources') {
                            $shouldSaveResources = true;
                            $executed = true;
                            $executedTypes[] = $action->type;
                            $passExecutedActions[] = $action;
                            // Passive waiting must not burn $turnActions and starve later colonies, moons, or Project Orion.
                            if ($logger) {
                                $aiVersion = BotAiFfiService::getModelBuildVersion();
                                $logger("   💰 [IA {$aiVersion} Autonome] Économie stratégique des ressources activée (Score : {$action->score})");
                            }
                            break;
                        }

                        $actionExecuted = $this->executeDecisionAction($context, $action, $logger);
                        if ($actionExecuted) {
                            $executed = true;
                            $executedTypes[] = $action->type;
                            $passExecutedActions[] = $action;
                            $turnActions++;
                            $planetActionsUsed++;
                            if ($action->type === 'build_building') {
                                $anyExecutedBuilding = true;
                            } elseif ($action->type === 'build_unit') {
                                $anyExecutedUnit = true;
                            }
                            $targetLvlStr = " (Niv. {$action->targetLevel})";
                            if ($logger) {
                                $logger("   🎯 [Utility System] Action exécutée : {$action->type} -> {$action->target}{$targetLvlStr} (Score : {$action->score})");
                            }
                        } elseif ($action->type === 'build_building' && $action->score >= 1000.0) {
                            $blockLowerBuildings = true;
                            $shouldSaveResources = true;
                        } elseif (!$executed && in_array($action->type, ['build_building', 'launch_research', 'build_unit'], true) && ($action->score >= 1000.0 || ($action->score >= 200.0 && isset($action->payload['milestone_goal'])))) {
                            $price = $this->objectService->getObjectPrice($action->target, $planetService);
                            $reqMetal = $price->metal->get();
                            $reqCrystal = $price->crystal->get();
                            if ($reqMetal > 0 || $reqCrystal > 0) {
                                $metalPct = $reqMetal > 0 ? ($planetService->metal()->get() / $reqMetal) : 1.0;
                                $crystalPct = $reqCrystal > 0 ? ($planetService->crystal()->get() / $reqCrystal) : 1.0;
                                if ($metalPct >= 0.25 || $crystalPct >= 0.25) {
                                    $shouldSaveResources = true;
                                }
                            }
                        }
                    }

                    if ($passExecutedActions === []) {
                        break;
                    }
                    $savedOnlyPass = $shouldSaveResources && $executedTypes === ['strategic'];

                    if (!$savedOnlyPass) {
                        BuildingQueueService::clearCache($planetId);
                        UnitQueueService::clearCache($planetId);
                        ResearchQueueService::clearCache();
                        try {
                            $planetService->update();
                            $playerService->updateResearchQueue();
                            if (in_array('launch_research', $executedTypes, true)) {
                                $researchesLevels = $this->collectResearchesLevels($playerService);
                            }
                        } catch (Throwable) {
                            // Safe continuation
                        }
                    }

                    if ($recordTrajectory) {
                        $primary = $passExecutedActions[0];
                        $bucket = $this->botAiFfiService->mapActionToBucket($primary);
                        if ($bucket !== null) {
                            $afterContext = new BotContext(
                                botId: $bot->id,
                                botName: $bot->username,
                                planetId: $planetId,
                                planetName: $planetName,
                                profile: $profile,
                                playerService: $playerService,
                                planetService: $planetService,
                                researches: $researchesLevels,
                                characterClass: $bot->character_class ?? 0,
                                subType: $subType,
                                incomingThreat: $hasIncomingThreat
                            );
                            $afterFeatures = $savedOnlyPass
                                ? $beforeFeatures
                                : $this->botAiFfiService->extractFeatures($afterContext);
                            $afterEnergy = $savedOnlyPass ? $beforeEnergy : $afterContext->getEnergy();
                            $afterProdMsu = $savedOnlyPass
                                ? $beforeProdMsu
                                : ($planetService->getMetalProductionPerHour()
                                    + ($planetService->getCrystalProductionPerHour() * 1.5)
                                    + ($planetService->getDeuteriumProductionPerHour() * 2.5));
                            $primarySource = (string) ($primary->payload['source'] ?? 'php');
                            $decisionSource = str_starts_with($primarySource, BotAiFfiService::DECISION_SOURCE_PREFIX)
                                ? 'onnx'
                                : (!empty($primary->payload['ai_overrode']) ? 'onnx_active' : 'php');

                            $this->trajectoryLogger->recordMacroTransition(
                                $context,
                                $beforeFeatures,
                                $bucket,
                                $primary->type . ':' . $primary->target,
                                true,
                                (bool) ($primary->payload['ai_overrode'] ?? false),
                                $primary->score >= 1000.0,
                                $afterFeatures,
                                $afterProdMsu - $beforeProdMsu,
                                $beforeEnergy,
                                $afterEnergy,
                                $isAutonomousAi ? $this->botAiFfiService->getLastAux() : null,
                                $this->botAiFfiService->getMode(),
                                $decisionSource,
                                $beforeProdMsu
                            );
                        }
                    }

                    if ($savedOnlyPass) {
                        break;
                    }
                }

                if ($shouldSaveResources && !$anyExecutedBuilding && !$anyExecutedUnit) {
                    $savingPlanetsCount++;
                }

                if (!$isAutonomousAi && !$shouldSaveResources && !$anyExecutedBuilding) {
                    try {
                        $this->processBotMines($playerService, $planetService, $profile, $logger);
                    } catch (Throwable $e) {
                        $this->logJson('BUILDING_PROCESS_ERROR', ['bot' => $bot->username, 'planet' => $planetName, 'profile' => $profile], $e);
                    }
                }

                if (!$isAutonomousAi && !$fleetsaved && !$shouldSaveResources && !$anyExecutedUnit) {
                    try {
                        $this->processBotShipyardAndDefense($playerService, $planetService, $profile, $subType, $logger);
                    } catch (Throwable $e) {
                        $this->logJson('UNIT_PROCESS_ERROR', ['bot' => $bot->username, 'planet' => $planetName, 'profile' => $profile, 'sub_type' => $subType], $e);
                    }
                }

                try {
                    $this->processBotInventoryUsage($playerService, $planetService, $profile, $logger);
                } catch (Throwable $e) {
                    $this->logJson('INVENTORY_PROCESS_ERROR', ['bot' => $bot->username, 'planet' => $planetName, 'profile' => $profile], $e);
                }

                try {
                    if (!$fleetsaved) {
                        $this->ensureOptimalCrawlers($playerService, $planetService, $shouldSaveResources, $logger);
                    }
                    $this->manageFullPlanetFields($playerService, $planetService, $logger);
                } catch (Throwable $e) {
                    $this->logJson('PLANET_FIELD_RESCUE_ERROR', ['bot' => $bot->username, 'planet' => $planetName, 'profile' => $profile], $e);
                }

                try {
                    $this->botCombatService->processCombatTurn($playerService, $planetService, $profile, $subType, $logger);
                } catch (Throwable $e) {
                    $this->logJson('COMBAT_PROCESS_ERROR', ['bot' => $bot->username, 'planet' => $planetName, 'profile' => $profile, 'sub_type' => $subType], $e);
                }

                try {
                    $this->botLifeformService->processPlanetLifeforms(
                        $playerService,
                        $planetService,
                        $profile,
                        $shouldSaveResources,
                        $logger,
                        $turnActions,
                        $maxActionsPerTurn,
                        $turnDeadline,
                        $isAutonomousAi && $this->botAiFfiService->supportsLifeformsActions()
                    );
                } catch (Throwable $e) {
                    $this->logJson('LIFEFORM_PROCESS_ERROR', ['bot' => $bot->username, 'planet' => $planetName, 'profile' => $profile], $e);
                }

                try {
                    $this->botOrionService->processPlanetOrion(
                        $playerService,
                        $planetService,
                        $profile,
                        $shouldSaveResources,
                        $logger,
                        $turnActions,
                        $maxActionsPerTurn,
                        $turnDeadline
                    );
                } catch (Throwable $e) {
                    $this->logJson('ORION_PLANET_PROCESS_ERROR', ['bot' => $bot->username, 'planet' => $planetName, 'profile' => $profile], $e);
                }
            }

            $empireSavingResources = $evaluatedPlanetsCount > 0 && $savingPlanetsCount === $evaluatedPlanetsCount;

            $autonomousMoonsHandled = $isAutonomousAi && $this->botAiFfiService->supportsMoonActions();
            if ($autonomousMoonsHandled) {
                foreach ($this->rotateBodiesForTurn($playerService->planets->allMoons(), $bot->id) as $moonService) {
                    if ($turnActions >= $maxActionsPerTurn || microtime(true) >= $turnDeadline) {
                        break;
                    }
                    $moonName = $moonService->getPlanetName();
                    $moonId = $moonService->getPlanetId();
                    // Moons produce 0 resources/energy: only run DB-locked update() when a building or unit queue exists.
                    $moonHasPendingQueue = resolve(BuildingQueueService::class)->retrieveQueueItems($moonService)->isNotEmpty()
                        || resolve(UnitQueueService::class)->retrieveQueueItems($moonService)->isNotEmpty();
                    if ($moonHasPendingQueue) {
                        try {
                            $moonService->update();
                        } catch (Throwable $e) {
                            $this->logJson('MOON_REFRESH_ERROR', ['bot' => $bot->username, 'moon' => $moonName], $e);
                        }
                    }
                    $moonFleetsaved = false;
                    try {
                        $moonFleetsaved = $this->botFleetsaveService->processFleetsave($playerService, $moonService, $logger);
                    } catch (Throwable $e) {
                        $this->logJson('FLEET_SAVE_ERROR', ['bot' => $bot->username, 'planet' => $moonName], $e);
                    }
                    $moonIncomingThreat = $this->botFleetsaveService->hasIncomingThreat($moonId);
                    $moonPasses = min(3, max(1, $maxActionsPerTurn - $turnActions));
                    for ($mPass = 0; $mPass < $moonPasses && $turnActions < $maxActionsPerTurn && microtime(true) < $turnDeadline; $mPass++) {
                        if ($mPass > 0) {
                            BuildingQueueService::clearCache($moonId);
                            UnitQueueService::clearCache($moonId);
                            try {
                                $moonService->update();
                            } catch (Throwable) {
                                break;
                            }
                        }
                        $moonCtx = new BotContext(
                            botId: $bot->id,
                            botName: $bot->username,
                            planetId: $moonId,
                            planetName: $moonName,
                            profile: $profile,
                            playerService: $playerService,
                            planetService: $moonService,
                            researches: $researchesLevels,
                            characterClass: $bot->character_class ?? 0,
                            subType: $subType,
                            incomingThreat: $moonIncomingThreat
                        );
                        // Skip trajectory feature extraction on completely idle empty moons (saves CPU & disk I/O).
                        $moonIsEmptyIdle = !$moonHasPendingQueue
                            && ($moonService->metal()->get() + $moonService->crystal()->get() + $moonService->deuterium()->get()) < 1000;
                        $recordMoonTraj = $this->trajectoryLogger->isEnabled() && !$moonIsEmptyIdle;
                        $moonBeforeFeats = $recordMoonTraj ? $this->botAiFfiService->extractFeatures($moonCtx) : [];
                        $rankedMoonActions = $this->decisionEngine->evaluateRankedActions($moonCtx);
                        $moonPrimary = null;
                        $moonSavedOnly = false;
                        foreach ($rankedMoonActions as $mAct) {
                            if ($moonFleetsaved && $mAct->type === 'build_unit') {
                                continue;
                            }
                            if ($mAct->type === 'strategic' && $mAct->target === 'save_resources') {
                                $moonPrimary = $mAct;
                                $moonSavedOnly = true;
                                break;
                            }
                            if ($this->executeDecisionAction($moonCtx, $mAct, $logger)) {
                                $moonPrimary = $mAct;
                                $turnActions++;
                                break;
                            }
                        }
                        if ($moonPrimary === null) {
                            break;
                        }
                        if (!$moonSavedOnly) {
                            BuildingQueueService::clearCache($moonId);
                            UnitQueueService::clearCache($moonId);
                            try {
                                $moonService->update();
                            } catch (Throwable) {
                                // Safe continuation
                            }
                        }
                        if ($recordMoonTraj) {
                            $mBucket = $this->botAiFfiService->mapActionToBucket($moonPrimary);
                            if ($mBucket !== null) {
                                $moonAfterFeats = $moonSavedOnly ? $moonBeforeFeats : $this->botAiFfiService->extractFeatures($moonCtx);
                                $this->trajectoryLogger->recordMacroTransition(
                                    $moonCtx,
                                    $moonBeforeFeats,
                                    $mBucket,
                                    $moonPrimary->type . ':' . $moonPrimary->target,
                                    true,
                                    false,
                                    false,
                                    $moonAfterFeats,
                                    0.0,
                                    0.0,
                                    0.0,
                                    $this->botAiFfiService->getLastAux(),
                                    $this->botAiFfiService->getMode(),
                                    'onnx'
                                );
                            }
                        }
                        if ($moonSavedOnly) {
                            break;
                        }
                    }
                }
            }

            if ($isAutonomousAi && !$empireSavingResources && !$playerService->isResearching()) {
                try {
                    $this->processBotResearch($playerService, $profile, $subType, $researchesLevels, $logger, $turnActions, $maxActionsPerTurn, $turnDeadline);
                } catch (Throwable $e) {
                    $this->logJson('RESEARCH_PROCESS_ERROR', ['bot' => $bot->username, 'profile' => $profile, 'sub_type' => $subType], $e);
                }
            }

            try {
                $this->processBotAnomalyExploration($playerService, $profile, $logger);
            } catch (Throwable $e) {
                $this->logJson('ANOMALY_PROCESS_ERROR', ['bot' => $bot->username, 'profile' => $profile], $e);
            }

            try {
                $this->botOrionService->processEmpireOrion(
                    $playerService,
                    $profile,
                    $subType,
                    $empireSavingResources,
                    $logger,
                    $turnActions,
                    $maxActionsPerTurn,
                    $turnDeadline
                );
            } catch (Throwable $e) {
                $this->logJson('ORION_EMPIRE_PROCESS_ERROR', ['bot' => $bot->username, 'profile' => $profile, 'sub_type' => $subType], $e);
            }

            $lastStrategy = $isAutonomousAi ? $this->botAiFfiService->getLastStrategy() : [];

            try {
                $expAppetite = $isAutonomousAi ? (float) ($lastStrategy['expedition_appetite'] ?? 0.5) : 1.0;
                $this->processBotGlobalFleetActions($playerService, $profile, $logger, $turnActions, $maxActionsPerTurn, $turnDeadline, $expAppetite, $isAutonomousAi);
            } catch (Throwable $e) {
                $this->logJson('GLOBAL_FLEET_PROCESS_ERROR', ['bot' => $bot->username, 'profile' => $profile], $e);
            }

            try {
                resolve(BotPlanetNamer::class)->renameGenericPlanets($playerService, $logger);
            } catch (Throwable $e) {
                $this->logJson('PLANET_RENAME_ERROR', ['bot' => $bot->username, 'profile' => $profile], $e);
            }

            try {
                $colonizePriority = $isAutonomousAi ? (float) ($lastStrategy['colonize_priority'] ?? 0.5) : 1.0;
                if (!$isAutonomousAi || $colonizePriority >= 0.25) {
                    $this->botColonizationService->processColonization($playerService, $profile, $logger);
                }
            } catch (Throwable $e) {
                $this->logJson('COLONIZATION_PROCESS_ERROR', ['bot' => $bot->username, 'profile' => $profile], $e);
            }

            try {
                $this->processBotResourceConsolidation($playerService, $profile, $logger);
            } catch (Throwable $e) {
                $this->logJson('RESOURCE_CONSOLIDATION_ERROR', ['bot' => $bot->username, 'profile' => $profile], $e);
            }

            try {
                $this->processBotImportExport($playerService, $profile, $logger);
            } catch (Throwable $e) {
                $this->logJson('IMPORT_EXPORT_ERROR', ['bot' => $bot->username, 'profile' => $profile], $e);
            }

            try {
                $this->processBotAuctionBidding($playerService, $profile, $logger);
            } catch (Throwable $e) {
                $this->logJson('AUCTION_PROCESS_ERROR', ['bot' => $bot->username, 'profile' => $profile], $e);
            }

            try {
                $this->botAllianceService->processBotAlliance($playerService, $profile, $logger);
            } catch (Throwable $e) {
                $this->logJson('ALLIANCE_PROCESS_ERROR', ['bot' => $bot->username, 'profile' => $profile], $e);
            }

            try {
                $this->processBotAcsCoordination($playerService, $profile, $logger);
            } catch (Throwable $e) {
                $this->logJson('ACS_PROCESS_ERROR', ['bot' => $bot->username, 'profile' => $profile], $e);
            }

            try {
                $this->botAcsDefendService->coordinateAcsDefend($playerService, $profile, $logger);
            } catch (Throwable $e) {
                $this->logJson('ACS_DEFEND_PROCESS_ERROR', ['bot' => $bot->username, 'profile' => $profile], $e);
            }

            try {
                $this->botAcsDefendService->processAllianceDepotSupply($playerService, $logger);
            } catch (Throwable $e) {
                $this->logJson('ALLIANCE_DEPOT_SUPPLY_ERROR', ['bot' => $bot->username, 'profile' => $profile], $e);
            }

            try {
                $this->botCommunicationService->processBotCommunication($playerService, $profile, $logger);
            } catch (Throwable $e) {
                $this->logJson('COMMUNICATION_PROCESS_ERROR', ['bot' => $bot->username, 'profile' => $profile], $e);
            }

            try {
                $this->botMoonService->processBotMoons($playerService, $profile, $logger, $autonomousMoonsHandled);
            } catch (Throwable $e) {
                $this->logJson('MOON_PROCESS_ERROR', ['bot' => $bot->username, 'profile' => $profile], $e);
            }

            try {
                $this->processBotOfficersAndDarkMatter($playerService, $profile, $logger);
            } catch (Throwable $e) {
                $this->logJson('OFFICERS_PROCESS_ERROR', ['bot' => $bot->username, 'profile' => $profile], $e);
            }
        } catch (Throwable $e) {
            if (self::isTransientDbDisconnect($e)) {
                throw $e;
            }
            $this->logJson('BOT_ERROR', [
                'bot_id' => $botId,
            ], $e);
        } finally {
            $this->botInventoryCache = [];
            app()->forgetInstance(PlayerService::class);
            app(PlayerServiceFactory::class)->clearInstances();
            app(PlanetServiceFactory::class)->clearInstances();
            LifeformService::clearCache();
            AllianceJumpBeaconService::clearCache();
            BotThreatAdaptationService::clearCache();
            BuildingQueueService::clearCache();
            UnitQueueService::clearCache();
            ResearchQueueService::clearCache();
            PlayerService::clearFleetSlotCache();
            BotCombatService::clearCache();
            BotFleetsaveService::clearCache();
            BotAiFfiService::clearCache();
            if (class_exists(GalaxyAnomalyService::class)) {
                GalaxyAnomalyService::clearCache();
            }
            if (class_exists(ControlCenterService::class)) {
                ControlCenterService::clearCache();
            }
            if (class_exists(LithiumService::class)) {
                LithiumService::clearCache();
            }
            if (class_exists(OrionAnomalyService::class)) {
                OrionAnomalyService::clearCache();
            }
            if (class_exists(OrionGroupService::class)) {
                OrionGroupService::clearCache();
            }

            if (!$force) {
                $lock->release();
            }
        }
    }

    /**
     * Orchestrates ACS attacks for the current bot.
     * Only eligible RAIDER bots in an alliance initiate ACS unions.
     *
     * @param PlayerService $playerService
     * @param string $profile
     * @param (callable(string): void)|null $logger
     * @return void
     */
    private function processBotAcsCoordination(PlayerService $playerService, string $profile, callable|null $logger = null): void
    {
        $this->botAcsService->coordinateAcsAttacks($playerService, $profile, $logger);
    }

    public function determineProfile(int $botId): string
    {
        $profiles = [self::PROFILE_MINER, self::PROFILE_RAIDER, self::PROFILE_SCIENTIST];
        return $profiles[$botId % 3];
    }

    public function determineSubType(int $botId): string
    {
        $subTypes = [self::SUBTYPE_DEFENSIVE, self::SUBTYPE_BALANCED, self::SUBTYPE_OFFENSIVE];
        return $subTypes[intdiv($botId, 3) % 3];
    }

    /**
     * Public forwarder for AdminAutopilotService: executes one whitelisted decision action without touching bot flags.
     *
     * @param (callable(string): void)|null $logger
     */
    public function executeAutopilotAction(BotContext $context, BotAction $decision, callable|null $logger = null): bool
    {
        return $this->executeDecisionAction($context, $decision, $logger);
    }

    /**
     * Public forwarder for AdminAutopilotService: launches safe Slot 16 expeditions (never attacks or spies).
     *
     * @param (callable(string): void)|null $logger
     */
    public function runGlobalExpeditions(
        PlayerService $playerService,
        string $profile,
        callable|null $logger,
        int &$turnActions,
        int $maxActionsPerTurn,
        float $turnDeadline,
        float $expeditionAppetite = 0.75,
    ): void {
        $this->processBotGlobalFleetActions($playerService, $profile, $logger, $turnActions, $maxActionsPerTurn, $turnDeadline, $expeditionAppetite, true);
    }

    /**
     * Public forwarder for AdminAutopilotService: consolidates surplus resources between owned colonies.
     *
     * @param (callable(string): void)|null $logger
     */
    public function runResourceConsolidation(PlayerService $playerService, string $profile, callable|null $logger = null): void
    {
        $this->processBotResourceConsolidation($playerService, $profile, $logger);
    }

    private function executeDecisionAction(BotContext $context, BotAction $decision, callable|null $logger = null): bool
    {
        try {
            $planet = $context->planetService;

            if ($decision->type === 'lifeform') {
                return $this->botLifeformService->executeMacroAction(
                    $context->playerService,
                    $planet,
                    $decision->target,
                    $context->profile,
                    $logger
                );
            }

            if ($decision->type === 'orion') {
                return $this->botOrionService->executeMacroAction(
                    $context->playerService,
                    $planet,
                    $decision->target,
                    $context->profile,
                    $logger
                );
            }

            if ($decision->type === 'acs') {
                if ($decision->target === 'launch_or_join_attack') {
                    $this->botAcsService->coordinateAcsAttacks($context->playerService, $context->profile, $logger);

                    return true;
                }
                if ($decision->target === 'defend_ally') {
                    $this->botAcsDefendService->coordinateAcsDefend($context->playerService, $context->profile, $logger);

                    return true;
                }

                return false;
            }

            if ($decision->type === 'ship_architect' && $decision->target === 'build_custom_ship') {
                $blueprintId = (int) ($decision->payload['blueprint_id'] ?? 0);
                if ($blueprintId > 0 && class_exists(CustomShipProductionService::class)) {
                    resolve(CustomShipProductionService::class)->addProductionOrder(
                        $planet,
                        $blueprintId,
                        max(1, $decision->targetLevel)
                    );

                    return true;
                }

                return false;
            }

            $object = $this->objectService->getObjectByMachineName($decision->target);

            switch ($decision->type) {
                case 'build_building':
                    if (in_array($decision->target, ['metal_mine', 'crystal_mine', 'deuterium_synthesizer'], true)) {
                        $totalMines = $planet->getObjectLevel('metal_mine')
                            + $planet->getObjectLevel('crystal_mine')
                            + $planet->getObjectLevel('deuterium_synthesizer');
                        if (
                            $context->getEnergy() < 0
                            || ($planet->getObjectLevel('solar_plant') === 0 && $planet->getObjectLevel('fusion_plant') === 0 && $totalMines >= 1)
                        ) {
                            break;
                        }
                    }

                    BuildingQueueService::clearCache($planet->getPlanetId());
                    $buildQueue = $this->buildingQueueService->retrieveQueue($planet);
                    $maxQueueFill = max(1, min(5, (int) config('bots.max_build_queue_fill', 2)));
                    $queuedCount = $buildQueue->count();
                    if (!$buildQueue->isQueueFull() && $queuedCount < $maxQueueFill) {
                        // Hard Moon Anti-Deadlock guard: never occupy the last free field on a moon with anything other than lunar_base
                        if (
                            $planet->isMoon()
                            && $decision->target !== 'lunar_base'
                            && ($planet->getPlanetFieldMax() - $planet->getBuildingCount() - $queuedCount) <= 1
                        ) {
                            break;
                        }

                        $isMine = in_array($decision->target, ['metal_mine', 'crystal_mine', 'deuterium_synthesizer'], true);
                        if ($isMine && $queuedCount > 0 && $context->getEnergy() < 50) {
                            break;
                        }

                        $nextLevel = $planet->getObjectLevel($decision->target) + 1;
                        $queueItems = $this->buildingQueueService->retrieveQueueItems($planet);
                        foreach ($queueItems as $qItem) {
                            if ((int) $qItem->object_id === $object->id) {
                                $nextLevel = (int) $qItem->object_level_target + 1;
                            }
                        }

                        $hasFreeField = !$object->consumesPlanetField || (($planet->getBuildingCount() + $queuedCount) < $planet->getPlanetFieldMax());
                        $price = $this->objectService->getObjectPrice($decision->target, $planet);
                        $useProductionEnergy = in_array($decision->target, ['terraformer', 'space_dock'], true);
                        // If Terraformer/Space Dock needs more energy_max and Fusion is throttled, ramp Fusion % up to 100% first.
                        if (
                            $useProductionEnergy
                            && $price->energy->get() > 0
                            && $planet->energyProduction()->get() < $price->energy->get()
                            && $planet->getObjectLevel('fusion_plant') > 0
                            && $planet->getBuildingPercent('fusion_plant') < 10
                        ) {
                            $fusionObj = $this->objectService->getObjectByMachineName('fusion_plant');
                            $planet->setBuildingPercent($fusionObj->id, 10, true);
                        }
                        if ($hasFreeField && $planet->hasResources($price, $useProductionEnergy) && $this->objectService->objectRequirementsMetWithQueue($decision->target, $nextLevel, $planet)) {
                            $this->buildingQueueService->add($planet, $object->id);
                            if ($logger) {
                                $logger("      🏗️ Action exécutée : Construction de {$object->title} (Niv. {$nextLevel})");
                            }
                            $this->logJson('BOT_ACTION_BUILDING', [
                                'bot' => $context->botName,
                                'planet' => $context->planetName,
                                'building' => $object->title,
                                'level' => $nextLevel,
                                'score' => $decision->score,
                            ]);
                            return true;
                        }
                    }
                    break;

                case 'launch_research':
                    if (!$context->isResearchInProgress()) {
                        $price = $this->objectService->getObjectPrice($decision->target, $planet);
                        if ($planet->hasResources($price) && $this->objectService->objectRequirementsMet($decision->target, $planet)) {
                            $this->researchQueueService->add($context->playerService, $planet, $object->id);
                            if ($logger) {
                                $logger("      🔬 Action exécutée : Lancement de {$object->title} (Niv. {$decision->targetLevel})");
                            }
                            $this->logJson('BOT_ACTION_RESEARCH', [
                                'bot' => $context->botName,
                                'planet' => $context->planetName,
                                'research' => $object->title,
                                'level' => $decision->targetLevel,
                                'score' => $decision->score,
                            ]);
                            return true;
                        }
                    }
                    break;

                case 'build_unit':
                    $baseAmount = $decision->targetLevel > 0 ? $decision->targetLevel : 1;
                    if ($this->objectService->objectRequirementsMet($decision->target, $planet) && ObjectService::objectCharacterClassMet($decision->target, $planet)) {
                        $unitQueueItems = $this->unitQueueService->retrieveQueueItems($planet);

                        // Cap active unit queue items to avoid bloating the database
                        $activeUnitQueues = $unitQueueItems->count();
                        if ($activeUnitQueues >= 3) {
                            break;
                        }

                        // Do not overload the queue if cumulative build time already exceeds 2 hours
                        $lastQueueTimeEnd = $this->unitQueueService->retrieveQueueTimeEnd($planet);
                        if ($lastQueueTimeEnd && ($lastQueueTimeEnd - time()) > 7200) {
                            break;
                        }

                        // Prevent duplicate shield domes (max 1 per planet, including active queue)
                        if ($decision->target === 'small_shield_dome' || $decision->target === 'large_shield_dome') {
                            $alreadyQueued = $unitQueueItems->where('object_id', $object->id)->isNotEmpty();
                            if ($alreadyQueued || $planet->getObjectAmount($decision->target) >= 1) {
                                break;
                            }
                        }

                        // Soft cap on cargo ships per planet to prevent unbounded accumulation
                        if (in_array($decision->target, ['small_cargo', 'large_cargo'], true)) {
                            $cargoCap = match ($context->profile) {
                                self::PROFILE_MINER => 4000,
                                self::PROFILE_RAIDER => 8000,
                                default => 5000,
                            };
                            $queuedCargos = (int) $unitQueueItems->whereIn('object_id', [202, 203])->sum('object_amount');
                            $currentCargos = $planet->getObjectAmount('small_cargo') + $planet->getObjectAmount('large_cargo');
                            if (($currentCargos + $queuedCargos) >= $cargoCap) {
                                break;
                            }
                        }

                        // Defense caps unified with BotAiFfiService to keep legal_mask and execution 1:1
                        $defenseCaps = BotAiFfiService::getDefenseCapsForSubType($context->subType);
                        $defenseCap = $defenseCaps[$decision->target] ?? null;

                        if ($defenseCap !== null) {
                            $queuedDefense = (int) $unitQueueItems->where('object_id', $object->id)->sum('object_amount');
                            if (($planet->getObjectAmount($decision->target) + $queuedDefense) >= $defenseCap) {
                                break;
                            }
                        }

                        $maxBuildable = ObjectService::getObjectMaxBuildAmount($decision->target, $planet, true);
                        if ($maxBuildable > 0) {
                            $budgetRatio = match ($context->subType) {
                                self::SUBTYPE_OFFENSIVE => 0.70,
                                self::SUBTYPE_DEFENSIVE => 0.40,
                                default => 0.50,
                            };
                            if ($decision->target === 'small_shield_dome' || $decision->target === 'large_shield_dome') {
                                $amount = 1;
                            } elseif ($decision->target === 'solar_satellite' && ($decision->payload['reason'] ?? '') === 'ENERGY_DEFICIT_SOLAR_SATELLITES') {
                                $amount = min($maxBuildable, min(2500, max(1, $baseAmount)));
                            } else {
                                $maxBatch = match ($decision->target) {
                                    'deathstar' => 1,
                                    'reaper', 'destroyer', 'bomber', 'battlecruiser', 'battle_ship', 'plasma_turret', 'gauss_cannon' => 50,
                                    'cruiser', 'recycler', 'large_cargo', 'heavy_fighter', 'heavy_laser', 'ion_cannon', 'anti_ballistic_missile' => 250,
                                    default => 2500,
                                };
                                $isAutonomousUnit = str_starts_with(
                                    (string) ($decision->payload['source'] ?? ''),
                                    BotAiFfiService::DECISION_SOURCE_PREFIX
                                );
                                $scaledAmount = $isAutonomousUnit
                                    ? $baseAmount
                                    : (int) max($baseAmount, floor($maxBuildable * $budgetRatio));
                                $amount = min($maxBuildable, min($maxBatch, max(1, $scaledAmount)));
                            }
                            $this->unitQueueService->add($planet, $object->id, $amount);
                            if ($logger) {
                                $logger("      🚀 Action exécutée : Production (Dynamique) de {$amount}x {$object->title} (Max finançable : {$maxBuildable})");
                            }
                            $this->logJson('BOT_ACTION_SHIPYARD', [
                                'bot' => $context->botName,
                                'planet' => $context->planetName,
                                'unit' => $object->title,
                                'amount' => $amount,
                                'score' => $decision->score,
                            ]);
                            return true;
                        }
                    }
                    break;
            }
        } catch (Throwable $e) {
            $this->logJson('DECISION_EXECUTION_ERROR', [
                'target' => $decision->target,
                'type' => $decision->type,
            ], $e);
        }

        return false;
    }

    /**
     * Assigne automatiquement la classe de personnage optimale selon le profil du bot.
     */
    private function processBotCharacterClass(PlayerService $playerService, string $profile, callable|null $logger = null): void
    {
        $targetClass = match ($profile) {
            self::PROFILE_MINER => CharacterClass::COLLECTOR,
            self::PROFILE_RAIDER => CharacterClass::GENERAL,
            self::PROFILE_SCIENTIST => CharacterClass::DISCOVERER,
            default => CharacterClass::COLLECTOR,
        };

        $user = $playerService->getUser();
        if ($user->character_class !== $targetClass->value) {
            $user->character_class = $targetClass->value;
            $user->character_class_free_used = true;
            $user->character_class_changed_at = Date::now();
            $user->save();

            if ($logger) {
                $logger("   👑 Classe de personnage adoptée : {$targetClass->getName()} ({$profile}) pour {$user->username}");
            }
        }
    }

    /**
     * @return array<string, int>
     */
    private function collectResearchesLevels(PlayerService $playerService): array
    {
        $researchesList = [
            'energy_technology', 'laser_technology', 'ion_technology', 'hyperspace_technology',
            'plasma_technology', 'combustion_drive', 'impulse_drive', 'hyperspace_drive',
            'espionage_technology', 'computer_technology', 'astrophysics',
            'intergalactic_research_network', 'graviton_technology', 'weapon_technology',
            'shielding_technology', 'armor_technology',
        ];
        $researchesLevels = [];
        foreach ($researchesList as $rMachineName) {
            $researchesLevels[$rMachineName] = $playerService->getResearchLevel($rMachineName);
        }

        return $researchesLevels;
    }

    /**
     * @param array<string, int> $researchesLevels
     */
    private function processBotResearch(
        PlayerService $playerService,
        string $profile,
        string $subType,
        array &$researchesLevels,
        callable|null $logger = null,
        int &$turnActions = 0,
        int $maxActionsPerTurn = 15,
        float|null $turnDeadline = null
    ): void {
        if ($playerService->isResearching()) {
            return;
        }

        $planets = $playerService->planets->allPlanets();
        $bestLabPlanet = null;
        $maxLabLevel = 0;

        foreach ($planets as $planet) {
            $labLevel = $planet->getObjectLevel('research_lab');
            if ($labLevel > $maxLabLevel) {
                $maxLabLevel = $labLevel;
                $bestLabPlanet = $planet;
            }
        }

        if (!$bestLabPlanet || $maxLabLevel === 0) {
            return;
        }

        $priorities = match ($profile) {
            self::PROFILE_SCIENTIST => match ($subType) {
                self::SUBTYPE_OFFENSIVE => [
                    'astrophysics', 'plasma_technology', 'energy_technology',
                    'weapon_technology', 'hyperspace_technology', 'impulse_drive',
                    'hyperspace_drive', 'shielding_technology', 'armor_technology',
                    'espionage_technology', 'computer_technology', 'intergalactic_research_network',
                    'laser_technology', 'ion_technology', 'combustion_drive', 'graviton_technology'
                ],
                self::SUBTYPE_DEFENSIVE => [
                    'energy_technology', 'astrophysics', 'intergalactic_research_network',
                    'shielding_technology', 'armor_technology', 'plasma_technology',
                    'weapon_technology', 'computer_technology', 'hyperspace_technology',
                    'espionage_technology', 'laser_technology', 'ion_technology',
                    'combustion_drive', 'impulse_drive', 'hyperspace_drive', 'graviton_technology'
                ],
                default => [ // EQUILIBRE
                    'astrophysics', 'energy_technology', 'plasma_technology',
                    'espionage_technology', 'computer_technology', 'intergalactic_research_network',
                    'hyperspace_technology', 'weapon_technology', 'shielding_technology',
                    'armor_technology', 'combustion_drive', 'impulse_drive',
                    'hyperspace_drive', 'laser_technology', 'ion_technology', 'graviton_technology'
                ],
            },
            self::PROFILE_RAIDER => match ($subType) {
                self::SUBTYPE_OFFENSIVE => [
                    'weapon_technology', 'hyperspace_drive', 'impulse_drive',
                    'combustion_drive', 'armor_technology', 'shielding_technology',
                    'hyperspace_technology', 'energy_technology', 'laser_technology',
                    'plasma_technology', 'astrophysics', 'computer_technology',
                    'espionage_technology', 'ion_technology', 'intergalactic_research_network',
                    'graviton_technology'
                ],
                self::SUBTYPE_DEFENSIVE => [
                    'shielding_technology', 'armor_technology', 'weapon_technology',
                    'combustion_drive', 'impulse_drive', 'hyperspace_drive',
                    'espionage_technology', 'energy_technology', 'laser_technology',
                    'plasma_technology', 'astrophysics', 'computer_technology',
                    'hyperspace_technology', 'ion_technology', 'intergalactic_research_network',
                    'graviton_technology'
                ],
                default => [ // EQUILIBRE
                    'combustion_drive', 'impulse_drive', 'weapon_technology',
                    'shielding_technology', 'armor_technology', 'hyperspace_drive',
                    'energy_technology', 'hyperspace_technology', 'plasma_technology',
                    'astrophysics', 'computer_technology', 'espionage_technology',
                    'laser_technology', 'ion_technology', 'intergalactic_research_network',
                    'graviton_technology'
                ],
            },
            default => match ($subType) { // PROFILE_MINER
                self::SUBTYPE_OFFENSIVE => [
                    'plasma_technology', 'energy_technology', 'astrophysics',
                    'combustion_drive', 'weapon_technology', 'impulse_drive',
                    'hyperspace_drive', 'computer_technology', 'espionage_technology',
                    'shielding_technology', 'armor_technology', 'hyperspace_technology',
                    'laser_technology', 'ion_technology', 'intergalactic_research_network',
                    'graviton_technology'
                ],
                self::SUBTYPE_DEFENSIVE => [
                    'energy_technology', 'plasma_technology', 'shielding_technology',
                    'armor_technology', 'astrophysics', 'computer_technology',
                    'weapon_technology', 'combustion_drive', 'espionage_technology',
                    'hyperspace_technology', 'laser_technology', 'ion_technology',
                    'impulse_drive', 'hyperspace_drive', 'intergalactic_research_network',
                    'graviton_technology'
                ],
                default => [ // EQUILIBRE
                    'energy_technology', 'plasma_technology', 'astrophysics',
                    'combustion_drive', 'computer_technology', 'espionage_technology',
                    'shielding_technology', 'armor_technology', 'weapon_technology',
                    'hyperspace_technology', 'impulse_drive', 'hyperspace_drive',
                    'laser_technology', 'ion_technology', 'intergalactic_research_network',
                    'graviton_technology'
                ],
            },
        };

        // Threat adaptation: if alert mode active, prioritize defensive techs & counter-espionage
        $threat = $this->botThreatAdaptationService->analyzeThreatProfile($playerService->getId());
        if ($threat['alert_mode']) {
            array_unshift($priorities, 'espionage_technology', 'shielding_technology', 'weapon_technology', 'armor_technology');
            $priorities = array_values(array_unique($priorities));
        }

        $maxPasses = 10;
        for ($pass = 0; $pass < $maxPasses && $turnActions < $maxActionsPerTurn; $pass++) {
            if ($turnDeadline !== null && microtime(true) >= $turnDeadline) {
                break;
            }
            if ($playerService->isResearching()) {
                break;
            }

            $launched = false;
            foreach ($priorities as $techName) {
                $object = $this->objectService->getObjectByMachineName($techName);

                if ($this->objectService->objectRequirementsMet($techName, $bestLabPlanet)) {
                    $price = $this->objectService->getObjectPrice($techName, $bestLabPlanet);
                    if ($bestLabPlanet->hasResources($price)) {
                        $this->researchQueueService->add($playerService, $bestLabPlanet, $object->id);
                        $turnActions++;
                        $launched = true;
                        $nextTechLevel = ($researchesLevels[$techName] ?? 0) + 1;
                        if ($logger) {
                            $logger("   🔬 Recherche lancée : {$object->title} (Niv. {$nextTechLevel}) sur {$bestLabPlanet->getPlanetName()}");
                        }
                        $this->logJson('BOT_ACTION_RESEARCH', [
                            'bot' => $playerService->getUsername(),
                            'planet' => $bestLabPlanet->getPlanetName(),
                            'research' => $object->title,
                            'level' => $nextTechLevel,
                            'source' => 'fallback',
                        ]);
                        break;
                    }
                }
            }

            if (!$launched) {
                break;
            }

            ResearchQueueService::clearCache();
            $playerService->updateResearchQueue();
            $researchesLevels = $this->collectResearchesLevels($playerService);
        }
    }

    private function processBotMerchantExchange(
        PlayerService $playerService,
        PlanetService $planetService,
        string $profile,
        callable|null $logger = null,
        float $merchantUrgency = 0.5,
        bool $isAutonomousAi = false
    ): void {
        if ($isAutonomousAi && $merchantUrgency < 0.20) {
            return;
        }
        $metal = (float) $planetService->metal()->get();
        $crystal = (float) $planetService->crystal()->get();
        $deut = (float) $planetService->deuterium()->get();

        $metalMax = max(50000.0, (float) $planetService->metalStorage()->get());
        $crystalMax = max(50000.0, (float) $planetService->crystalStorage()->get());
        $deutMax = max(50000.0, (float) $planetService->deuteriumStorage()->get());

        // 1. Resolve Deuterium shortage using Metal or Crystal surplus (3M = 2C = 1D)
        if ($deut < 50000.0) {
            $headroom = max(0, (int) floor(($deutMax * 0.65) - $deut));
            if ($headroom >= 5000) {
                if ($metal > 500000.0) {
                    $sellMetal = min((int) floor($metal * 0.25), $headroom * 3);
                    $gainedDeut = (int) floor($sellMetal / 3);
                    if ($gainedDeut > 0 && $sellMetal > 0) {
                        $planetService->deductResources(new Resources($sellMetal, 0, 0, 0));
                        $planetService->addResources(new Resources(0, 0, $gainedDeut, 0));
                        if ($logger) {
                            $logger("   ⚖️ Marchand 3-voies : {$sellMetal} métal -> {$gainedDeut} deutérium");
                        }
                        return;
                    }
                } elseif ($crystal > 300000.0) {
                    $sellCrystal = min((int) floor($crystal * 0.25), $headroom * 2);
                    $gainedDeut = (int) floor($sellCrystal / 2);
                    if ($gainedDeut > 0 && $sellCrystal > 0) {
                        $planetService->deductResources(new Resources(0, $sellCrystal, 0, 0));
                        $planetService->addResources(new Resources(0, 0, $gainedDeut, 0));
                        if ($logger) {
                            $logger("   ⚖️ Marchand 3-voies : {$sellCrystal} cristal -> {$gainedDeut} deutérium");
                        }
                        return;
                    }
                }
            }
        }

        // 2. Resolve Crystal shortage using Metal or Deuterium surplus
        if ($crystal < 50000.0) {
            $headroom = max(0, (int) floor(($crystalMax * 0.65) - $crystal));
            if ($headroom >= 5000) {
                if ($metal > 500000.0) {
                    $sellMetal = min((int) floor($metal * 0.25), (int) floor($headroom * 1.5));
                    $gainedCrystal = (int) floor(($sellMetal * 2) / 3);
                    if ($gainedCrystal > 0 && $sellMetal > 0) {
                        $planetService->deductResources(new Resources($sellMetal, 0, 0, 0));
                        $planetService->addResources(new Resources(0, $gainedCrystal, 0, 0));
                        if ($logger) {
                            $logger("   ⚖️ Marchand 3-voies : {$sellMetal} métal -> {$gainedCrystal} cristal");
                        }
                        return;
                    }
                } elseif ($deut > 300000.0) {
                    $sellDeut = min((int) floor($deut * 0.25), (int) floor($headroom / 2));
                    $gainedCrystal = $sellDeut * 2;
                    if ($gainedCrystal > 0 && $sellDeut > 0) {
                        $planetService->deductResources(new Resources(0, 0, $sellDeut, 0));
                        $planetService->addResources(new Resources(0, $gainedCrystal, 0, 0));
                        if ($logger) {
                            $logger("   ⚖️ Marchand 3-voies : {$sellDeut} deutérium -> {$gainedCrystal} cristal");
                        }
                        return;
                    }
                }
            }
        }

        // 3. Resolve Metal shortage using Crystal or Deuterium surplus
        if ($metal < 50000.0) {
            $headroom = max(0, (int) floor(($metalMax * 0.65) - $metal));
            if ($headroom >= 5000) {
                if ($crystal > 500000.0) {
                    $sellCrystal = min((int) floor($crystal * 0.25), (int) floor($headroom / 1.5));
                    $gainedMetal = (int) floor($sellCrystal * 1.5);
                    if ($gainedMetal > 0 && $sellCrystal > 0) {
                        $planetService->deductResources(new Resources(0, $sellCrystal, 0, 0));
                        $planetService->addResources(new Resources($gainedMetal, 0, 0, 0));
                        if ($logger) {
                            $logger("   ⚖️ Marchand 3-voies : {$sellCrystal} cristal -> {$gainedMetal} métal");
                        }
                        return;
                    }
                } elseif ($deut > 300000.0) {
                    $sellDeut = min((int) floor($deut * 0.25), (int) floor($headroom / 3));
                    $gainedMetal = $sellDeut * 3;
                    if ($gainedMetal > 0 && $sellDeut > 0) {
                        $planetService->deductResources(new Resources(0, 0, $sellDeut, 0));
                        $planetService->addResources(new Resources($gainedMetal, 0, 0, 0));
                        if ($logger) {
                            $logger("   ⚖️ Marchand 3-voies : {$sellDeut} deutérium -> {$gainedMetal} métal");
                        }
                        return;
                    }
                }
            }
        }

        // 4. General surplus rebalancing when metal greatly outbalances crystal
        if ($metal > 5000000.0 && $crystal < 500000.0) {
            $tradeMetal = (int) floor($metal * 0.4);
            $gainedCrystal = (int) floor($tradeMetal * 0.5);

            $planetService->deductResources(new Resources($tradeMetal, 0, 0, 0));
            $planetService->addResources(new Resources(0, $gainedCrystal, 0, 0));

            if ($logger) {
                $logger("   ⚖️ Échange marchand : {$tradeMetal} métal converti en {$gainedCrystal} cristal");
            }
        }
    }

    private function processBotMines(PlayerService $playerService, PlanetService $planetService, string $profile, callable|null $logger = null): void
    {
        if ($this->buildingQueueService->retrieveQueue($planetService)->count() > 0) {
            return;
        }

        $isMoon = $planetService->getPlanetType() === PlanetType::Moon;
        $hasNoPowerPlant = !$isMoon
            && $planetService->getObjectLevel('solar_plant') === 0
            && $planetService->getObjectLevel('fusion_plant') === 0;

        // If energy is negative or no power plant exists on planet, NEVER build resource mines;
        // prioritize solar/fusion power exclusively to restore production.
        if (!$isMoon && ($planetService->energy()->get() < 0 || $hasNoPowerPlant)) {
            $solarObj = $this->objectService->getObjectByMachineName('solar_plant');
            $price = $this->objectService->getObjectPrice('solar_plant', $planetService);
            $hasFreeField = $planetService->getBuildingCount() < $planetService->getPlanetFieldMax();
            if ($hasFreeField && $planetService->hasResources($price)) {
                $this->buildingQueueService->add($planetService, $solarObj->id);
                $nextLvl = $planetService->getObjectLevel('solar_plant') + 1;
                if ($logger) {
                    $logger("   ⚡ Centrale solaire d'urgence lancée (Niv. {$nextLvl}) sur {$planetService->getPlanetName()}");
                }
                return;
            }

            // Fusion Plant fallback
            if ($this->objectService->objectRequirementsMet('fusion_plant', $planetService)) {
                $fusionPrice = $this->objectService->getObjectPrice('fusion_plant', $planetService);
                if ($hasFreeField && $planetService->hasResources($fusionPrice)) {
                    $fusionObj = $this->objectService->getObjectByMachineName('fusion_plant');
                    $this->buildingQueueService->add($planetService, $fusionObj->id);
                    $nextLvl = $planetService->getObjectLevel('fusion_plant') + 1;
                    if ($logger) {
                        $logger("   ⚡ Centrale à fusion d'urgence lancée (Niv. {$nextLvl}) sur {$planetService->getPlanetName()}");
                    }
                    return;
                }
            }
            return;
        }

        if ($isMoon) {
            $buildingPriorities = [
                'lunar_base', 'sensor_phalanx', 'jump_gate', 'shipyard',
                'metal_store', 'crystal_store', 'deuterium_store', 'robot_factory'
            ];
        } else {
            $buildingPriorities = match ($profile) {
                self::PROFILE_MINER => [
                    'metal_mine', 'crystal_mine', 'solar_plant',
                    'deuterium_synthesizer', 'robot_factory', 'research_lab', 'shipyard',
                    'metal_store', 'crystal_store', 'deuterium_store', 'nano_factory',
                    'fusion_plant', 'terraformer', 'missile_silo',
                ],
                self::PROFILE_SCIENTIST => [
                    'research_lab', 'metal_mine', 'crystal_mine',
                    'solar_plant', 'deuterium_synthesizer', 'robot_factory',
                    'shipyard', 'metal_store', 'crystal_store', 'deuterium_store', 'nano_factory',
                    'terraformer', 'fusion_plant', 'missile_silo',
                ],
                default => [ // PROFILE_RAIDER
                    'metal_mine', 'crystal_mine', 'deuterium_synthesizer',
                    'solar_plant', 'shipyard', 'robot_factory', 'nano_factory', 'research_lab',
                    'metal_store', 'crystal_store', 'deuterium_store', 'missile_silo',
                    'terraformer', 'fusion_plant',
                ],
            };
        }

        foreach ($buildingPriorities as $buildingName) {
            if (in_array($buildingName, ['metal_mine', 'crystal_mine', 'deuterium_synthesizer'], true)) {
                $curLvl = $planetService->getObjectLevel($buildingName);
                $nextLvl = $curLvl + 1;
                $factor = $buildingName === 'deuterium_synthesizer' ? 20.0 : 10.0;
                $deltaEnergy = (int) ceil($factor * $nextLvl * pow(1.1, $nextLvl))
                    - ($curLvl > 0 ? (int) ceil($factor * $curLvl * pow(1.1, $curLvl)) : 0);
                if ($planetService->energy()->get() < max(1, $deltaEnergy)) {
                    continue;
                }
            }

            $object = $this->objectService->getObjectByMachineName($buildingName);

            if ($this->objectService->objectRequirementsMet($buildingName, $planetService)) {
                $hasFreeField = !$object->consumesPlanetField || ($planetService->getBuildingCount() < $planetService->getPlanetFieldMax());
                $price = $this->objectService->getObjectPrice($buildingName, $planetService);
                if ($hasFreeField && $planetService->hasResources($price)) {
                    $this->buildingQueueService->add($planetService, $object->id);
                    $nextLvl = $planetService->getObjectLevel($buildingName) + 1;
                    if ($logger) {
                        $logger("   🏗️ Construction lancée : {$object->title} (Niv. {$nextLvl}) sur {$planetService->getPlanetName()}");
                    }
                    $this->logJson('BOT_ACTION_BUILDING', [
                        'bot' => $playerService->getUsername(),
                        'planet' => $planetService->getPlanetName(),
                        'building' => $object->title,
                        'level' => $nextLvl,
                    ]);
                    break;
                }
            }
        }
    }

    private function processBotShipyardAndDefense(PlayerService $playerService, PlanetService $planetService, string $profile, string $subType = self::SUBTYPE_BALANCED, callable|null $logger = null): void
    {
        $currentQueue = $this->unitQueueService->retrieveQueue($planetService);
        if (count($currentQueue->queue) >= 3) {
            return;
        }

        $alreadyQueuedObjectIds = array_map(fn ($item) => $item->object->id, $currentQueue->queue);

        $shipyardLevel = $planetService->getObjectLevel('shipyard');
        if ($shipyardLevel === 0) {
            return;
        }

        $budgetRatio = match ($subType) {
            self::SUBTYPE_OFFENSIVE => 0.70,
            self::SUBTYPE_DEFENSIVE => 0.40,
            default => 0.50, // EQUILIBRE
        };

        // 1. Posture-based defense caps to prevent oversized bunkers (e.g. 600M rocket launchers)
        $defenseCaps = match ($subType) {
            self::SUBTYPE_DEFENSIVE => [
                'rocket_launcher' => 15000,
                'light_laser' => 8000,
                'heavy_laser' => 2000,
                'gauss_cannon' => 600,
                'ion_cannon' => 400,
                'plasma_turret' => 200,
                'small_shield_dome' => 1,
                'large_shield_dome' => 1,
                'anti_ballistic_missile' => 50,
                'interplanetary_missile' => 20,
            ],
            self::SUBTYPE_OFFENSIVE => [
                'rocket_launcher' => 2500,
                'light_laser' => 1500,
                'heavy_laser' => 300,
                'gauss_cannon' => 100,
                'ion_cannon' => 80,
                'plasma_turret' => 25,
                'small_shield_dome' => 1,
                'large_shield_dome' => 1,
                'anti_ballistic_missile' => 20,
                'interplanetary_missile' => 10,
            ],
            default => [ // BALANCED / EQUILIBRE
                'rocket_launcher' => 5000,
                'light_laser' => 3000,
                'heavy_laser' => 600,
                'gauss_cannon' => 200,
                'ion_cannon' => 150,
                'plasma_turret' => 50,
                'small_shield_dome' => 1,
                'large_shield_dome' => 1,
                'anti_ballistic_missile' => 30,
                'interplanetary_missile' => 15,
            ],
        };

        // 2. Soft cap on cargo ships per planet so resources go toward combat fleets and research
        $cargoSoftCap = match ($profile) {
            self::PROFILE_MINER => 4000,
            self::PROFILE_RAIDER => 8000,
            default => 5000,
        };
        $currentCargoCount = $planetService->getObjectAmount('small_cargo') + $planetService->getObjectAmount('large_cargo');

        // 3. Evaluate priority needs for probes and recyclers
        $currentProbes = $planetService->getObjectAmount('espionage_probe');
        $currentRecyclers = $planetService->getObjectAmount('recycler');
        $combatShipsCount = $planetService->getObjectAmount('light_fighter')
            + $planetService->getObjectAmount('heavy_fighter')
            + $planetService->getObjectAmount('cruiser')
            + $planetService->getObjectAmount('battle_ship')
            + $planetService->getObjectAmount('battlecruiser')
            + $planetService->getObjectAmount('destroyer')
            + $planetService->getObjectAmount('reaper');

        $desiredRecyclers = max(30, (int) ceil($combatShipsCount * 0.20));

        // Inject urgent priorities on critical shortage of probes or recyclers
        $urgentPriorities = [];
        if ($shipyardLevel >= 3 && $currentProbes < 40 && ObjectService::objectRequirementsMet('espionage_probe', $planetService)) {
            $urgentPriorities[] = ['espionage_probe', min(30, 40 - $currentProbes)];
        }
        if ($shipyardLevel >= 4 && $currentRecyclers < $desiredRecyclers && ObjectService::objectRequirementsMet('recycler', $planetService)) {
            $urgentPriorities[] = ['recycler', min(50, $desiredRecyclers - $currentRecyclers)];
        }

        // Complete prioritized matrix of units (ships and defense) per profile and posture
        $shipPriorities = match ($profile) {
            self::PROFILE_RAIDER => match ($subType) {
                self::SUBTYPE_OFFENSIVE => [
                    ['reaper', 5],
                    ['destroyer', 8],
                    ['battlecruiser', 12],
                    ['battle_ship', 15],
                    ['bomber', 6],
                    ['cruiser', 20],
                    ['light_fighter', 50],
                    ['heavy_fighter', 25],
                    ['recycler', 25],
                    ['small_cargo', 30],
                    ['large_cargo', 15],
                    ['espionage_probe', 20],
                    ['deathstar', 1],
                    ['plasma_turret', 3],
                    ['gauss_cannon', 6],
                    ['rocket_launcher', 30],
                ],
                self::SUBTYPE_DEFENSIVE => [
                    ['large_shield_dome', 1],
                    ['small_shield_dome', 1],
                    ['plasma_turret', 4],
                    ['gauss_cannon', 10],
                    ['heavy_laser', 15],
                    ['light_laser', 30],
                    ['rocket_launcher', 50],
                    ['anti_ballistic_missile', 10],
                    ['cruiser', 10],
                    ['battle_ship', 5],
                    ['battlecruiser', 5],
                    ['destroyer', 3],
                    ['large_cargo', 15],
                    ['small_cargo', 20],
                    ['recycler', 15],
                    ['espionage_probe', 10],
                ],
                default => [ // EQUILIBRE
                    ['reaper', 2],
                    ['battlecruiser', 8],
                    ['battle_ship', 10],
                    ['destroyer', 5],
                    ['cruiser', 15],
                    ['light_fighter', 35],
                    ['heavy_fighter', 15],
                    ['recycler', 20],
                    ['small_cargo', 25],
                    ['large_cargo', 10],
                    ['espionage_probe', 15],
                    ['large_shield_dome', 1],
                    ['small_shield_dome', 1],
                    ['plasma_turret', 2],
                    ['gauss_cannon', 5],
                    ['rocket_launcher', 20],
                ],
            },
            self::PROFILE_SCIENTIST => match ($subType) {
                self::SUBTYPE_OFFENSIVE => [
                    ['pathfinder', 10],
                    ['reaper', 3],
                    ['battlecruiser', 8],
                    ['cruiser', 12],
                    ['recycler', 15],
                    ['large_cargo', 20],
                    ['small_cargo', 25],
                    ['espionage_probe', 30],
                    ['solar_satellite', 10],
                    ['destroyer', 4],
                    ['deathstar', 1],
                    ['plasma_turret', 3],
                    ['gauss_cannon', 5],
                    ['rocket_launcher', 20],
                ],
                self::SUBTYPE_DEFENSIVE => [
                    ['large_shield_dome', 1],
                    ['small_shield_dome', 1],
                    ['plasma_turret', 5],
                    ['gauss_cannon', 10],
                    ['heavy_laser', 15],
                    ['light_laser', 25],
                    ['rocket_launcher', 40],
                    ['anti_ballistic_missile', 10],
                    ['pathfinder', 5],
                    ['recycler', 10],
                    ['large_cargo', 15],
                    ['solar_satellite', 10],
                    ['espionage_probe', 15],
                ],
                default => [ // EQUILIBRE
                    ['pathfinder', 8],
                    ['espionage_probe', 25],
                    ['recycler', 15],
                    ['large_cargo', 15],
                    ['small_cargo', 20],
                    ['cruiser', 8],
                    ['battlecruiser', 5],
                    ['solar_satellite', 10],
                    ['large_shield_dome', 1],
                    ['small_shield_dome', 1],
                    ['plasma_turret', 2],
                    ['gauss_cannon', 5],
                    ['rocket_launcher', 20],
                ],
            },
            default => match ($subType) { // PROFILE_MINER
                self::SUBTYPE_OFFENSIVE => [
                    ['crawler', 10],
                    ['large_cargo', 25],
                    ['small_cargo', 30],
                    ['cruiser', 10],
                    ['light_fighter', 25],
                    ['battle_ship', 5],
                    ['recycler', 15],
                    ['solar_satellite', 10],
                    ['plasma_turret', 2],
                    ['gauss_cannon', 5],
                    ['rocket_launcher', 20],
                ],
                self::SUBTYPE_DEFENSIVE => [
                    ['large_shield_dome', 1],
                    ['small_shield_dome', 1],
                    ['plasma_turret', 8],
                    ['gauss_cannon', 15],
                    ['heavy_laser', 25],
                    ['light_laser', 50],
                    ['rocket_launcher', 80],
                    ['anti_ballistic_missile', 15],
                    ['crawler', 10],
                    ['large_cargo', 20],
                    ['small_cargo', 20],
                    ['recycler', 10],
                    ['solar_satellite', 15],
                ],
                default => [ // EQUILIBRE
                    ['crawler', 8],
                    ['large_cargo', 15],
                    ['small_cargo', 20],
                    ['solar_satellite', 10],
                    ['large_shield_dome', 1],
                    ['small_shield_dome', 1],
                    ['plasma_turret', 4],
                    ['gauss_cannon', 8],
                    ['light_laser', 20],
                    ['rocket_launcher', 30],
                    ['cruiser', 5],
                    ['light_fighter', 15],
                    ['recycler', 15],
                ],
            },
        };

        if ($planetService->energy()->get() < 0 && $planetService->getPlanetTempMax() > -40) {
            $satEnergy = max(1, (int) floor(($planetService->getPlanetTempMax() + 140) / 6));
            $satsNeeded = min(2500, (int) ceil((abs($planetService->energy()->get()) * 1.15) / $satEnergy));
            array_unshift($urgentPriorities, ['solar_satellite', $satsNeeded]);
        }

        $allPriorities = array_merge($urgentPriorities, $shipPriorities);

        foreach ($allPriorities as [$unitName, $baseAmount]) {
            $object = $this->objectService->getObjectByMachineName($unitName);

            // Avoid stacking the same unit type if already queued
            if (in_array($object->id, $alreadyQueuedObjectIds, true)) {
                continue;
            }

            // Enforce defense caps
            if (isset($defenseCaps[$unitName])) {
                $currentAmount = $planetService->getObjectAmount($unitName);
                if ($currentAmount >= $defenseCaps[$unitName]) {
                    continue;
                }
            }

            // Enforce cargo soft cap to reinvest in combat/tech
            if (($unitName === 'small_cargo' || $unitName === 'large_cargo') && $currentCargoCount >= $cargoSoftCap) {
                continue;
            }

            $reqMet = $this->objectService->objectRequirementsMet($unitName, $planetService)
                && ObjectService::objectCharacterClassMet($unitName, $planetService);

            if (!$reqMet) {
                continue;
            }

            $maxBuildable = ObjectService::getObjectMaxBuildAmount($unitName, $planetService, true);
            if ($maxBuildable <= 0) {
                continue;
            }

            // Single build units (shield domes)
            if ($unitName === 'small_shield_dome' || $unitName === 'large_shield_dome') {
                $amountToBuild = 1;
            } elseif ($unitName === 'crawler') {
                $surplusEnergy = $planetService->energy()->get();
                if ($surplusEnergy < 50) {
                    continue;
                }
                // Crawler cap for planet bounded by both mine levels and surplus energy
                $maxUsefulCrawlers = ($planetService->getObjectLevel('metal_mine')
                    + $planetService->getObjectLevel('crystal_mine')
                    + $planetService->getObjectLevel('deuterium_synthesizer')) * 8;
                $currentCrawlers = $planetService->getObjectAmount('crawler');
                if ($currentCrawlers >= $maxUsefulCrawlers) {
                    continue;
                }
                $neededCrawlers = min($maxUsefulCrawlers - $currentCrawlers, (int) floor($surplusEnergy / 50));
                if ($neededCrawlers <= 0) {
                    continue;
                }
                $amountToBuild = min($maxBuildable, min($neededCrawlers, (int)max($baseAmount, floor($maxBuildable * $budgetRatio))));
            } else {
                $maxBatch = match ($unitName) {
                    'deathstar' => 1,
                    'reaper', 'destroyer', 'bomber', 'battlecruiser', 'battle_ship', 'plasma_turret', 'gauss_cannon' => 50,
                    'cruiser', 'recycler', 'large_cargo', 'heavy_fighter', 'heavy_laser', 'anti_ballistic_missile' => 250,
                    default => 2500, // light_fighter, small_cargo, espionage_probe, rocket_launcher, light_laser, solar_satellite
                };
                $scaledAmount = (int)max($baseAmount, floor($maxBuildable * $budgetRatio));
                $amountToBuild = min($maxBuildable, min($maxBatch, max(1, $scaledAmount)));
            }

            if ($amountToBuild <= 0) {
                continue;
            }

            $this->unitQueueService->add($planetService, $object->id, $amountToBuild);
            if ($logger) {
                $logger("   🚀 Production d'unités (Équilibrée) : {$amountToBuild}x {$object->title} sur {$planetService->getPlanetName()} (Max finançable : {$maxBuildable})");
            }
            $this->logJson('BOT_ACTION_SHIPYARD', [
                'bot' => $playerService->getUsername(),
                'planet' => $planetService->getPlanetName(),
                'unit' => $object->title,
                'amount' => $amountToBuild,
            ]);
            break;
        }
    }

    /**
     * Throttle or restore crawler percentage to avoid energy deficits caused by crawlers.
     *
     * @param PlanetService $planetService
     * @param (callable(string): void)|null $logger
     */
    /**
     * Compute exact Fusion Reactor energy production at 100% (including Energy Tech, Officer, Class & Lifeform bonuses).
     */
    public static function computeFusionEnergyAt100(PlanetService $planetService, int $fusionLevel, int|null $economySpeed = null): int
    {
        if ($fusionLevel <= 0 || $planetService->isMoon()) {
            return 0;
        }

        $player = $planetService->getPlayer();
        if ($player === null) {
            return 0;
        }

        try {
            $fusionObj = ObjectService::getGameObjectsWithProductionByMachineName('fusion_plant');
            $fusionObj->production->planetService = $planetService;
            $fusionObj->production->playerService = $player;
            $fusionObj->production->characterClassService = app(CharacterClassService::class);
            $fusionObj->production->universe_speed = $economySpeed ?? max(1, (int) resolve(SettingsService::class)->economySpeed());

            return max(0, (int) floor($fusionObj->production->calculate($fusionLevel, 1.0, 1.0)->total->energy->get()));
        } catch (Throwable) {
            $player = $planetService->getPlayer();
            $eTech = $player !== null ? $player->getResearchLevel('energy_technology') : 0;

            return max(0, (int) floor(30.0 * $fusionLevel * pow(1.05 + ($eTech * 0.01), $fusionLevel)));
        }
    }

    /**
     * Compute extra energy immediately available by raising fusion_plant_percent from its current setting to 100%.
     */
    public static function computePotentialFusionReserve(PlanetService $planetService, int|null $economySpeed = null): int
    {
        if ($planetService->isMoon()) {
            return 0;
        }

        $fusionLevel = $planetService->getObjectLevel('fusion_plant');
        if ($fusionLevel <= 0) {
            return 0;
        }

        $fusionPct = $planetService->getBuildingPercent('fusion_plant');
        if ($fusionPct >= 10) {
            return 0;
        }

        // Do not count Fusion reserve if deuterium is critically dry
        if ($planetService->deuterium()->get() < 500 && $planetService->getDeuteriumProductionPerHour() <= 0) {
            return 0;
        }

        $fusion100 = self::computeFusionEnergyAt100($planetService, $fusionLevel, $economySpeed);
        $fusionNow = (int) floor($fusion100 * ($fusionPct / 10.0));

        return max(0, $fusion100 - $fusionNow);
    }

    /**
     * Orchestrates per-planet energy optimization (0 extra SQL when already optimal):
     * 1. Instant Fusion % ramp-up on energy deficit or crawler overload headroom.
     * 2. Crawler energy/overload regulation (up to 100% or 150% Collector).
     * 3. Fusion % throttling to save deuterium when Lifeforms/Fusion overproduce energy.
     * 4. Automatic Scrap Merchant (35% return, 0 DM) for 100%-redundant solar satellites.
     */
    public function managePlanetEnergyAndPower(
        PlayerService $playerService,
        PlanetService $planetService,
        callable|null $logger = null
    ): void {
        if ($planetService->isMoon()) {
            return;
        }

        $economySpeed = max(1, $this->resolveEconomySpeed());
        $this->ensureFusionHeadroomForEnergyAndCrawlers($planetService, $economySpeed, $logger);
        $this->manageBotCrawlerEnergy($planetService, $logger);
        $this->optimizeFusionPlantPercent($playerService, $planetService, $economySpeed, $logger);
        $this->scrapRedundantSolarSatellites($playerService, $planetService, $economySpeed, $logger);
    }

    /**
     * Ramp up fusion_plant_percent instantaneously (0 cost) if energy is negative or if crawlers
     * can profitably overload higher with existing Fusion capacity.
     */
    private function ensureFusionHeadroomForEnergyAndCrawlers(
        PlanetService $planetService,
        int $economySpeed,
        callable|null $logger = null
    ): void {
        $fusionLevel = $planetService->getObjectLevel('fusion_plant');
        $fusionPct = $planetService->getBuildingPercent('fusion_plant');
        if ($fusionLevel <= 0 || $fusionPct >= 10) {
            return;
        }
        if ($planetService->deuterium()->get() < 500 && $planetService->getDeuteriumProductionPerHour() <= 0) {
            return;
        }

        $energy = (int) $planetService->energy()->get();
        $extraCrawlerNeed = 0;
        $crawlerCount = $planetService->getObjectAmount('crawler');
        $player = $planetService->getPlayer();
        if ($crawlerCount > 0 && $player !== null) {
            $user = $player->getUser();
            $characterClassService = app(CharacterClassService::class);
            $baseMaxUseful = ($planetService->getObjectLevel('metal_mine')
                + $planetService->getObjectLevel('crystal_mine')
                + $planetService->getObjectLevel('deuterium_synthesizer')) * 8;
            $maxUseful = (int) floor(
                $baseMaxUseful * $characterClassService->getUsableCrawlersMultiplier($user, $player->hasGeologist())
            );
            $effectiveCrawlers = min($crawlerCount, $maxUseful);
            $maxCrawlerPct = max(10, (int) floor($characterClassService->getMaxCrawlerOverload($user) / 10));
            $curCrawlerPct = $planetService->getBuildingPercent('crawler');
            if ($effectiveCrawlers > 0 && $curCrawlerPct < $maxCrawlerPct) {
                for ($p = $curCrawlerPct; $p < $maxCrawlerPct; $p++) {
                    $extraCrawlerNeed += $p >= 10 ? ($effectiveCrawlers * 10) : ($effectiveCrawlers * 5);
                }
            }
        }

        $deficit = max(0, -$energy + $extraCrawlerNeed);
        if ($deficit <= 0) {
            return;
        }

        $fusion100 = self::computeFusionEnergyAt100($planetService, $fusionLevel, $economySpeed);
        if ($fusion100 <= 0) {
            return;
        }

        $neededSteps = (int) ceil(($deficit / $fusion100) * 10.0);
        $targetPct = min(10, $fusionPct + max(1, $neededSteps));
        if ($targetPct > $fusionPct) {
            $fusionObj = $this->objectService->getObjectByMachineName('fusion_plant');
            $planetService->setBuildingPercent($fusionObj->id, $targetPct, true);
            if ($logger) {
                $logger("   ⚡ Montée Fusion : {$fusionPct}0% -> {$targetPct}0% sur {$planetService->getPlanetName()}");
            }
        }
    }

    /**
     * Throttle fusion_plant_percent down to the minimal 10% step that preserves positive energy
     * plus a safe margin (+5% / +200), eliminating wasted deuterium burn from Lifeform energy bonuses.
     */
    private function optimizeFusionPlantPercent(
        PlayerService $playerService,
        PlanetService $planetService,
        int $economySpeed,
        callable|null $logger = null
    ): void {
        $fusionLevel = $planetService->getObjectLevel('fusion_plant');
        $fusionPct = $planetService->getBuildingPercent('fusion_plant');
        if ($fusionLevel <= 0 || $fusionPct <= 0) {
            return;
        }

        $energyUsed = max(0, (int) $planetService->energyConsumption()->get());
        $energyMax = (int) $planetService->energyProduction()->get();
        $fusion100 = self::computeFusionEnergyAt100($planetService, $fusionLevel, $economySpeed);
        if ($fusion100 <= 0) {
            return;
        }

        $fusionNow = (int) floor($fusion100 * ($fusionPct / 10.0));
        $otherEnergy = max(0, $energyMax - $fusionNow);
        $margin = max(200, (int) ceil($energyUsed * 0.05));
        $neededFusion = max(0, ($energyUsed + $margin) - $otherEnergy);

        $targetPct = $neededFusion <= 0
            ? 0
            : min(10, (int) ceil(($neededFusion / $fusion100) * 10.0));
        while ($targetPct < 10 && ($otherEnergy + (int) floor($fusion100 * ($targetPct / 10.0))) < ($energyUsed + $margin)) {
            $targetPct++;
        }

        if ($targetPct < $fusionPct) {
            $fusionObj = $this->objectService->getObjectByMachineName('fusion_plant');
            $planetService->setBuildingPercent($fusionObj->id, $targetPct, true);
            if ($logger) {
                $logger("   ♻️ Régulation Fusion (économie deutérium) : {$fusionPct}0% -> {$targetPct}0% sur {$planetService->getPlanetName()}");
            }
            $this->logJson('BOT_ENERGY_FUSION_THROTTLE', [
                'bot' => $playerService->getUsername(),
                'planet' => $planetService->getPlanetName(),
                'fusion_level' => $fusionLevel,
                'from_pct' => $fusionPct * 10,
                'to_pct' => $targetPct * 10,
                'energy_used' => $energyUsed,
                'fusion_100_energy' => $fusion100,
            ]);
        }
    }

    /**
     * Automatically scrap 100%-redundant solar satellites at the Scrap Merchant (35% base return, 0 DM)
     * once Fusion (at 100% potential) + existing solar comfortably cover >= 115% + 500 of total energy demand.
     */
    private function scrapRedundantSolarSatellites(
        PlayerService $playerService,
        PlanetService $planetService,
        int $economySpeed,
        callable|null $logger = null
    ): void {
        $satCount = $planetService->getObjectAmount('solar_satellite');
        $fusionLevel = $planetService->getObjectLevel('fusion_plant');
        if ($satCount <= 0 || $fusionLevel < 8) {
            return;
        }

        // Verify deuterium supply before giving up satellites
        if ($planetService->deuterium()->get() < 1000 && $planetService->getDeuteriumProductionPerHour() <= 0) {
            return;
        }

        $energyUsed = max(0, (int) $planetService->energyConsumption()->get());
        $energyMax = (int) $planetService->energyProduction()->get();
        try {
            $satEnergy = max(0, (int) $planetService->getObjectProduction('solar_satellite', $satCount, true)->energy->get());
        } catch (Throwable) {
            $satEach = max(1, (int) floor(($planetService->getPlanetTempMax() + 140) / 6));
            $satEnergy = $satCount * $satEach;
        }

        $potentialFusionReserve = self::computePotentialFusionReserve($planetService, $economySpeed);
        $nonSatMaxEnergy = ($energyMax - $satEnergy) + $potentialFusionReserve;
        $requiredHeadroom = $energyUsed + max(500, (int) ceil($energyUsed * 0.15));
        if ($nonSatMaxEnergy < $requiredHeadroom) {
            return;
        }

        // Preserve solar satellites when planet is near field cap and satellites are needed for next Terraformer energy.
        $freeFields = $planetService->getPlanetFieldMax() - $planetService->getBuildingCount();
        if ($freeFields <= 3 && $planetService->getObjectLevel('nano_factory') >= 1) {
            $nextTerraEnergy = (int) $this->objectService->getObjectPrice('terraformer', $planetService)->energy->get();
            if ($nextTerraEnergy > $nonSatMaxEnergy) {
                return;
            }
        }

        $satObj = $this->objectService->getObjectByMachineName('solar_satellite');
        $offerFraction = 0.35; // Base Scrap Merchant offer (0 Dark Matter spent)
        $metalPerUnit = (int) floor($satObj->price->resources->metal->get() * $offerFraction);
        $crystalPerUnit = (int) floor($satObj->price->resources->crystal->get() * $offerFraction);
        $deutPerUnit = (int) floor($satObj->price->resources->deuterium->get() * $offerFraction);

        $freeMetal = max(0.0, $planetService->metalStorage()->get() - $planetService->metal()->get());
        $freeCrystal = max(0.0, $planetService->crystalStorage()->get() - $planetService->crystal()->get());
        $freeDeut = max(0.0, $planetService->deuteriumStorage()->get() - $planetService->deuterium()->get());

        $maxByMetal = $metalPerUnit > 0 ? (int) floor($freeMetal / $metalPerUnit) : $satCount;
        $maxByCrystal = $crystalPerUnit > 0 ? (int) floor($freeCrystal / $crystalPerUnit) : $satCount;
        $maxByDeut = $deutPerUnit > 0 ? (int) floor($freeDeut / $deutPerUnit) : $satCount;

        $scrapAmount = min($satCount, $maxByMetal, $maxByCrystal, $maxByDeut);
        if ($scrapAmount <= 0) {
            return;
        }

        $returnMetal = (int) floor($satObj->price->resources->metal->get() * $scrapAmount * $offerFraction);
        $returnCrystal = (int) floor($satObj->price->resources->crystal->get() * $scrapAmount * $offerFraction);
        $returnDeut = (int) floor($satObj->price->resources->deuterium->get() * $scrapAmount * $offerFraction);

        $planetService->removeUnit('solar_satellite', $scrapAmount, true);

        try {
            $militaryStatisticsService = resolve(MilitaryStatisticsService::class);
            $lostPoints = $militaryStatisticsService->calculateMilitaryPointsFromMachineName('solar_satellite', $scrapAmount);
            if ($lostPoints > 0) {
                $militaryStatisticsService->addLostPoints($playerService->getUser(), $lostPoints);
            }
        } catch (Throwable) {
            // Non-blocking telemetry
        }

        $planetService->addResources(new Resources($returnMetal, $returnCrystal, $returnDeut, 0));
        $planetService->updateResourceProductionStats(true);

        // Smoothly re-balance Fusion % if scrapping satellites dipped energy slightly below 0
        $this->ensureFusionHeadroomForEnergyAndCrawlers($planetService, $economySpeed, $logger);
        $this->optimizeFusionPlantPercent($playerService, $planetService, $economySpeed, $logger);

        if ($logger) {
            $logger("   ♻️ [Ferrailleur] {$scrapAmount} satellites solaires redondants ferraillés sur {$planetService->getPlanetName()} (+{$returnCrystal}C / +{$returnDeut}D)");
        }
        $this->logJson('BOT_SCRAP_REDUNDANT_SATELLITES', [
            'bot' => $playerService->getUsername(),
            'planet' => $planetService->getPlanetName(),
            'amount' => $scrapAmount,
            'crystal' => $returnCrystal,
            'deuterium' => $returnDeut,
            'fusion_level' => $fusionLevel,
        ]);
    }

    /**
     * Proactively queues missing Crawlers up to the exact OGame usable cap when energy headroom
     * (including throttled Fusion reserve) and shipyard/tech prerequisites allow it.
     * Works for both autonomous AI bots and AdminAutopilotService; managePlanetEnergyAndPower()
     * then automatically overloads Collector crawlers up to 150%.
     */
    public function ensureOptimalCrawlers(
        PlayerService $playerService,
        PlanetService $planetService,
        bool $shouldSaveResources = false,
        callable|null $logger = null
    ): bool {
        if ($planetService->isMoon() || $shouldSaveResources) {
            return false;
        }

        // Exact OGame crawler requirements: shipyard >= 5, combustion >= 4, armor >= 4, laser >= 4
        if (
            $planetService->getObjectLevel('shipyard') < 5
            || $playerService->getResearchLevel('combustion_drive') < 4
            || $playerService->getResearchLevel('armor_technology') < 4
            || $playerService->getResearchLevel('laser_technology') < 4
        ) {
            return false;
        }

        $baseMaxUseful = ($planetService->getObjectLevel('metal_mine')
            + $planetService->getObjectLevel('crystal_mine')
            + $planetService->getObjectLevel('deuterium_synthesizer')) * 8;
        if ($baseMaxUseful <= 0) {
            return false;
        }

        $user = $playerService->getUser();
        $characterClassService = app(CharacterClassService::class);
        $maxUseful = (int) floor(
            $baseMaxUseful * $characterClassService->getUsableCrawlersMultiplier($user, $playerService->hasGeologist())
        );
        if ($maxUseful <= 0) {
            return false;
        }

        $crawlerObj = $this->objectService->getObjectByMachineName('crawler');
        $unitQueueItems = $this->unitQueueService->retrieveQueueItems($planetService);
        if (count($unitQueueItems) >= 3) {
            return false;
        }

        $queuedCrawlers = 0;
        foreach ($unitQueueItems as $qItem) {
            if ((int) $qItem->object_id === $crawlerObj->id) {
                $queuedCrawlers += max(0, (int) $qItem->object_amount - (int) $qItem->object_amount_progress);
            }
        }
        // Avoid stacking duplicate crawler batches in the same queue
        if ($queuedCrawlers > 0) {
            return false;
        }

        $currentCrawlers = $planetService->getObjectAmount('crawler');
        $missing = $maxUseful - $currentCrawlers;
        if ($missing <= 0) {
            return false;
        }

        $economySpeed = max(1, $this->resolveEconomySpeed());
        $effectiveEnergy = $planetService->energy()->get() + self::computePotentialFusionReserve($planetService, $economySpeed);
        $energyHeadroom = (int) floor($effectiveEnergy - 200);
        if ($energyHeadroom < 50) {
            return false;
        }

        $maxCrawlerPct = max(10, (int) floor($characterClassService->getMaxCrawlerOverload($user) / 10));
        $isCollector = $maxCrawlerPct > 10;
        // Prefer 100 energy/crawler headroom for Collector 150% overload, falling back to 50/crawler (100%) on younger planets
        $maxByEnergy = $isCollector ? (int) floor($energyHeadroom / 100) : (int) floor($energyHeadroom / 50);
        if ($maxByEnergy <= 0 && $isCollector) {
            $maxByEnergy = (int) floor($energyHeadroom / 50);
        }

        $targetToAdd = min($missing, $maxByEnergy);
        if ($targetToAdd <= 0) {
            return false;
        }

        $costM = max(1.0, (float) $crawlerObj->price->resources->metal->get());
        $costC = max(1.0, (float) $crawlerObj->price->resources->crystal->get());
        $costD = max(1.0, (float) $crawlerObj->price->resources->deuterium->get());

        // Spend up to 50% of liquid resources for Collector catching up (< 50% cap), 25% otherwise
        $budgetFraction = ($isCollector && $currentCrawlers < (int) floor($maxUseful * 0.5)) ? 0.50 : 0.25;
        $maxAff = min(
            (int) floor(($planetService->metal()->get() * $budgetFraction) / $costM),
            (int) floor(($planetService->crystal()->get() * $budgetFraction) / $costC),
            (int) floor(($planetService->deuterium()->get() * $budgetFraction) / $costD)
        );
        $amount = min($targetToAdd, $maxAff, 500);
        if ($amount < 5 && $amount < $targetToAdd) {
            return false;
        }
        if ($amount <= 0) {
            return false;
        }

        try {
            $this->unitQueueService->add($planetService, $crawlerObj->id, $amount);
            UnitQueueService::clearCache($planetService->getPlanetId());
            if ($logger) {
                $logger("   🚜 [Foreuses] +{$amount}x crawler ({$currentCrawlers}/{$maxUseful}) sur {$planetService->getPlanetName()}");
            }
            $this->logJson('BOT_ACTION_CRAWLER_BUILD', [
                'bot' => $playerService->getUsername(),
                'planet' => $planetService->getPlanetName(),
                'amount' => $amount,
                'current' => $currentCrawlers,
                'max_useful' => $maxUseful,
                'target_overload_pct' => $maxCrawlerPct * 10,
            ]);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function manageBotCrawlerEnergy(PlanetService $planetService, callable|null $logger = null): void
    {
        $crawlerCount = $planetService->getObjectAmount('crawler');
        if ($crawlerCount <= 0) {
            return;
        }

        $player = $planetService->getPlayer();
        if ($player === null) {
            return;
        }

        $user = $player->getUser();
        $characterClassService = app(CharacterClassService::class);
        $baseMaxUseful = ($planetService->getObjectLevel('metal_mine')
            + $planetService->getObjectLevel('crystal_mine')
            + $planetService->getObjectLevel('deuterium_synthesizer')) * 8;
        $maxUseful = (int) floor(
            $baseMaxUseful * $characterClassService->getUsableCrawlersMultiplier($user, $player->hasGeologist())
        );
        $effectiveCrawlers = min($crawlerCount, $maxUseful);
        if ($effectiveCrawlers <= 0) {
            return;
        }

        $maxPct = max(10, (int) floor($characterClassService->getMaxCrawlerOverload($user) / 10));
        $baseStepEnergy = $effectiveCrawlers * 5;
        $overloadStepEnergy = $effectiveCrawlers * 10; // Overload > 100% consumes 2x energy per 10% step
        $currentPct = $planetService->getBuildingPercent('crawler');
        $energy = $planetService->energy()->get();
        $crawlerObj = $this->objectService->getObjectByMachineName('crawler');

        if ($energy < 0 && $currentPct > 0) {
            $deficit = abs($energy);
            $targetPct = $currentPct;
            while ($deficit > 0 && $targetPct > 0) {
                $stepCost = $targetPct > 10 ? $overloadStepEnergy : $baseStepEnergy;
                $deficit -= $stepCost;
                $targetPct--;
            }
            if ($targetPct < $currentPct) {
                $planetService->setBuildingPercent($crawlerObj->id, $targetPct, true);
                if ($logger) {
                    $logger("   ⚡ Régulation des foreuses : {$currentPct}0% -> {$targetPct}0% sur {$planetService->getPlanetName()}");
                }
            }
        } elseif ($energy >= $baseStepEnergy && $currentPct < $maxPct) {
            $avail = $energy;
            $targetPct = $currentPct;
            while ($targetPct < $maxPct) {
                $stepCost = $targetPct >= 10 ? $overloadStepEnergy : $baseStepEnergy;
                if ($avail < $stepCost) {
                    break;
                }
                $avail -= $stepCost;
                $targetPct++;
            }
            if ($targetPct > $currentPct) {
                $planetService->setBuildingPercent($crawlerObj->id, $targetPct, true);
                if ($logger) {
                    $logger("   ⚡ Surcharge des foreuses : {$currentPct}0% -> {$targetPct}0% sur {$planetService->getPlanetName()}");
                }
            }
        }
    }

    private function processBotInventoryUsage(PlayerService $playerService, PlanetService $planetService, string $profile, callable|null $logger = null): void
    {
        try {
            $user = $playerService->getUser();
            if (!isset($this->botInventoryCache[$user->id])) {
                $this->botInventoryCache[$user->id] = UserItem::where('user_id', $user->id)
                    ->where('amount', '>', 0)
                    ->get();
            }
            $items = $this->botInventoryCache[$user->id];

            if ($items->isEmpty()) {
                return;
            }

            /** @var ItemService $itemService */
            $itemService = resolve(ItemService::class);
            $activeItems = array_map(
                static fn (PlanetActiveItem $item): string => $item->item_ref,
                $planetService->getActiveItems()->all()
            );

            $queuedBuildingsCount = $this->buildingQueueService->retrieveQueue($planetService)->count();
            $remainingFields = $planetService->getPlanetFieldMax() - ($planetService->getBuildingCount() + $queuedBuildingsCount);

            foreach ($items as $userItem) {
                $itemInfo = $itemService->getItemByRef($userItem->item_ref);
                if ($itemInfo === null) {
                    continue;
                }

                $nameKey = $itemInfo['name_key'] ?? '';
                $shouldActivate = false;

                // 0. Field extensions when planet or moon is nearly saturated
                if ($nameKey === 'fields_planet' && !$planetService->isMoon() && $remainingFields <= 2) {
                    $shouldActivate = true;
                } elseif ($nameKey === 'fields_moon' && $planetService->isMoon() && $remainingFields <= 1) {
                    $shouldActivate = true;
                }
                // 1. Resource boosters
                elseif (str_contains($nameKey, 'booster') || str_contains($nameKey, 'metal') || str_contains($nameKey, 'crystal') || str_contains($nameKey, 'deuterium')) {
                    if (!in_array($userItem->item_ref, $activeItems, true)) {
                        $shouldActivate = true;
                    }
                }
                // 2. Kraken (Building acceleration)
                elseif (str_contains($nameKey, 'kraken')) {
                    if ($this->buildingQueueService->retrieveQueueItems($planetService)->isNotEmpty()) {
                        $shouldActivate = true;
                    }
                }
                // 3. Newtron (Research acceleration)
                elseif (str_contains($nameKey, 'newtron')) {
                    if ($this->researchQueueService->retrieveQueueItemsForPlayer($playerService)->isNotEmpty()) {
                        $shouldActivate = true;
                    }
                }
                // 4. Detroid (Shipyard acceleration)
                elseif (str_contains($nameKey, 'detroid')) {
                    if ($this->unitQueueService->retrieveQueueItems($planetService)->isNotEmpty()) {
                        $shouldActivate = true;
                    }
                }

                if ($shouldActivate) {
                    $result = $itemService->activateItem($playerService, $planetService, $userItem->item_ref);
                    if ($result['success']) {
                        unset($this->botInventoryCache[$user->id]);
                        $title = $itemInfo['title'] ?? $itemInfo['name_key'];
                        if ($logger) {
                            $logger("   🧪 [Inventaire] Activation d'objet : {$title} sur {$planetService->getPlanetName()}");
                        }
                        $this->logJson('BOT_ACTION_ITEM_ACTIVATION', [
                            'bot' => $playerService->getUsername(),
                            'planet' => $planetService->getPlanetName(),
                            'item' => $title,
                            'item_ref' => $userItem->item_ref,
                        ]);
                        break;
                    }
                }
            }
        } catch (Throwable $e) {
            $this->logJson('INVENTORY_USAGE_ERROR', ['bot_id' => $playerService->getId()], $e);
        }
    }

    public static function isTransientDbDisconnect(Throwable $e): bool
    {
        $msg = $e->getMessage();

        return str_contains($msg, 'Connection refused')
            || str_contains($msg, 'SQLSTATE[HY000] [2002]')
            || str_contains($msg, 'SQLSTATE[HY000] [2006]')
            || str_contains($msg, 'MySQL server has gone away')
            || str_contains($msg, 'Lost connection to MySQL server');
    }

    /**
     * Unblocks a full planet by buying a field extension (DM) or downgrading a redundant building,
     * and proactively dismantles obsolete solar_plant levels once Fusion dominates.
     */
    public function manageFullPlanetFields(
        PlayerService $playerService,
        PlanetService $planetService,
        callable|null $logger = null,
        bool $allowDmFieldItems = true
    ): void {
        if ($planetService->isMoon()) {
            return;
        }

        $queue = $this->buildingQueueService->retrieveQueue($planetService);
        $queuedCount = $queue->count();
        $maxQueueFill = max(1, min(UniverseConstants::MAX_BUILD_QUEUE_TOTAL_ITEMS, (int) config('bots.max_build_queue_fill', 2)));
        $remainingFields = $planetService->getPlanetFieldMax() - ($planetService->getBuildingCount() + $queuedCount);
        $solarLevel = $planetService->getObjectLevel('solar_plant');
        $fusionLevel = $planetService->getObjectLevel('fusion_plant');

        // Check if solar_plant is already in queue so we never stack duplicate demolitions
        $solarObj = $this->objectService->getObjectByMachineName('solar_plant');
        $solarAlreadyQueued = false;
        foreach ($queue->queue as $qItem) {
            if ($qItem->object->id === $solarObj->id) {
                $solarAlreadyQueued = true;
                break;
            }
        }

        // Proactive Fusion transition: reclaim obsolete solar_plant levels once Fusion dominates
        // (fusion >= 10 regardless of free fields, fusion >= 8 with <= 6 free fields, or Fusion@100% alone covers >= 120% + 500 energy).
        $energyUsed = max(0, (int) $planetService->energyConsumption()->get());
        $fusion100 = $fusionLevel > 0 ? self::computeFusionEnergyAt100($planetService, $fusionLevel, max(1, $this->resolveEconomySpeed())) : 0;
        $fusionDominatesAlone = $fusionLevel >= 8 && $fusion100 >= ((int) ceil($energyUsed * 1.2) + 500);

        $economySpeed = max(1, $this->resolveEconomySpeed());
        $nanoLevel = $planetService->getObjectLevel('nano_factory');
        $energyTechLevel = $playerService->getResearchLevel('energy_technology');
        $computerTechLevel = $playerService->getResearchLevel('computer_technology');

        // Variant D rescue: proactively research Computer Tech 10 (for Nanites) or Energy Tech 12 (for Terraformer)
        // as soon as a planet gets tight on fields (<= 3 free).
        if ($remainingFields <= 3 && $planetService->getObjectLevel('research_lab') >= 1 && !$playerService->isResearching()) {
            $rescueTech = null;
            if ($nanoLevel < 1 && $computerTechLevel < 10) {
                $rescueTech = 'computer_technology';
            } elseif ($energyTechLevel < 12) {
                $rescueTech = 'energy_technology';
            }
            if ($rescueTech !== null) {
                $this->tryQueueDeadlockRescueResearch($playerService, $planetService, $rescueTech, $logger);
            }
        }

        if ($remainingFields > 1) {
            if (
                $queuedCount < $maxQueueFill
                && !$solarAlreadyQueued
                && $solarLevel >= 1
                && ($fusionLevel >= 10 || ($fusionLevel >= 8 && $remainingFields <= 6) || $fusionDominatesAlone)
                && $this->canSafelyDowngradeSolarPlant($planetService, $solarLevel, 500)
            ) {
                $this->tryQueueBuildingDowngrade($playerService, $planetService, 'solar_plant', $solarLevel, $logger);
            }

            return;
        }

        $terraPrice = $this->objectService->getObjectPrice('terraformer', $planetService);
        $terraNeedCrystal = (float) $terraPrice->crystal->get();
        $terraNeedDeut = (float) $terraPrice->deuterium->get();
        $terraNeedEnergy = (float) $terraPrice->energy->get();
        $energyProdAtFullFusion = (float) $planetService->energyProduction()->get()
            + (float) self::computePotentialFusionReserve($planetService, $economySpeed);

        $terraBlockedByPrereq = $nanoLevel < 1 || $energyTechLevel < 12;
        $terraNeedsCrystalCap = $terraNeedCrystal > $planetService->crystalStorage()->get();
        $terraNeedsDeutCap = $terraNeedDeut > $planetService->deuteriumStorage()->get();
        $terraBlockedByStorage = $terraNeedsCrystalCap || $terraNeedsDeutCap;
        $terraBlockedByEnergy = !$terraBlockedByPrereq && $terraNeedEnergy > $energyProdAtFullFusion;
        $terraformerActuallyUnblocked = !$terraBlockedByPrereq && !$terraBlockedByStorage && !$terraBlockedByEnergy;

        // If 1 field is reserved and terraformer is genuinely buildable (prereqs, storage cap, and energy_max all met),
        // let normal build handle it (unless fusion >= 8 already makes solar_plant obsolete).
        if ($remainingFields === 1 && $terraformerActuallyUnblocked && $fusionLevel < 8) {
            return;
        }

        // Variant B rescue: Terraformer is unlocked and fits in storage, but needs more total energy_max.
        // Build the missing Solar Satellites batch so Terraformer becomes buildable without demolishing buildings.
        if (
            $remainingFields === 1
            && !$terraBlockedByPrereq
            && !$terraBlockedByStorage
            && $terraBlockedByEnergy
            && $planetService->getObjectLevel('shipyard') >= 1
        ) {
            if ($this->tryQueueSolarSatellitesForTerraformer($playerService, $planetService, (int) ceil($terraNeedEnergy - $energyProdAtFullFusion), $logger)) {
                return;
            }
        }

        // 1. Purchase & activate Planet Fields item if Dark Matter reserve permits (keep >= 50k DM buffer)
        if ($allowDmFieldItems) {
            /** @var ItemService $itemService */
            $itemService = resolve(ItemService::class);
            $user = $playerService->getUser();
            foreach (['e103_planet_fields_gold', 'e102_planet_fields_silver', 'e101_planet_fields_bronze'] as $itemRef) {
                $item = $itemService->getItemByRef($itemRef);
                if ($item === null) {
                    continue;
                }
                $price = $itemService->getItemPrice($item, $economySpeed);
                if ($playerService->getDarkMatter() < ($price + 50000)) {
                    continue;
                }
                $buy = $itemService->buyItem($playerService, $itemRef, $economySpeed);
                if (!empty($buy['success'])) {
                    unset($this->botInventoryCache[$user->id]);
                    $activate = $itemService->activateItem($playerService, $planetService, $itemRef);
                    if (!empty($activate['success'])) {
                        if ($logger) {
                            $logger("   📦 [Boutique] Extension de cases {$itemRef} activée sur {$planetService->getPlanetName()}");
                        }
                        $this->logJson('BOT_ACTION_PLANET_FIELD_ITEM', [
                            'bot' => $playerService->getUsername(),
                            'planet' => $planetService->getPlanetName(),
                            'item_ref' => $itemRef,
                            'dm_cost' => $price,
                        ]);
                        return;
                    }
                }
            }
        }

        if ($queuedCount > 0) {
            return;
        }

        // 2. Lossless downgrade when queue is empty: empty missile_silo >=2 first, then redundant solar_plant covered by fusion/satellites
        $siloLevel = $planetService->getObjectLevel('missile_silo');
        if (
            $siloLevel >= 2
            && $planetService->getObjectAmount('interplanetary_missile') === 0
            && $planetService->getObjectAmount('anti_ballistic_missile') === 0
            && $this->tryQueueBuildingDowngrade($playerService, $planetService, 'missile_silo', $siloLevel, $logger)
        ) {
            return;
        }

        if ($solarLevel >= 1 && $this->canSafelyDowngradeSolarPlant($planetService, $solarLevel, 250)) {
            $this->tryQueueBuildingDowngrade($playerService, $planetService, 'solar_plant', $solarLevel, $logger);
            return;
        }

        $skipStorageNames = [];
        if ($terraNeedsCrystalCap) {
            $skipStorageNames[] = 'crystal_store';
        }
        if ($terraNeedsDeutCap) {
            $skipStorageNames[] = 'deuterium_store';
        }

        // 3. Reclaim fields from overbuilt storages when stored resources fit comfortably in level - 1
        if ($this->tryDowngradeOverbuiltStorage($playerService, $planetService, $logger, false, $skipStorageNames)) {
            return;
        }

        // 4. Emergency hard-deadlock escape (bots only, never unexpected on Admin Autopilot):
        // Planet is stuck at <= 1 free field with Terraformer impossible (Nanites = 0, Energy Tech < 12,
        // or Terraformer exceeds storage cap), and storages are 100% full precisely BECAUSE the planet is frozen.
        $isHardDeadlock = $allowDmFieldItems && (
            $remainingFields <= 0
            || $terraBlockedByPrereq
            || $terraBlockedByStorage
        );
        if (!$isHardDeadlock) {
            return;
        }

        // 4a. Force-downgrade an overbuilt storage (even at 100% fill) to break the deadlock, skipping any bottleneck storage.
        if ($this->tryDowngradeOverbuiltStorage($playerService, $planetService, $logger, true, $skipStorageNames)) {
            return;
        }

        // 4b. Final fallback: downgrade 1 level of a non-essential surplus building so Nanites/Terraformer can proceed.
        $this->tryEmergencyDeadlockBuildingDowngrade($playerService, $planetService, $logger);
    }

    private function tryQueueDeadlockRescueResearch(
        PlayerService $playerService,
        PlanetService $planetService,
        string $techName,
        callable|null $logger = null
    ): bool {
        try {
            $techObj = $this->objectService->getObjectByMachineName($techName);
            $price = $this->objectService->getObjectPrice($techName, $planetService);
            if (
                $planetService->hasResources($price)
                && $this->objectService->objectRequirementsMet($techName, $planetService)
            ) {
                $this->researchQueueService->add($playerService, $planetService, $techObj->id);
                if ($logger) {
                    $logger("   🔬 [Déblocage Cases] Recherche prioritaire {$techName} lancée sur {$planetService->getPlanetName()}");
                }
                $this->logJson('BOT_ACTION_RESEARCH_DEADLOCK_RESCUE', [
                    'bot' => $playerService->getUsername(),
                    'planet' => $planetService->getPlanetName(),
                    'research' => $techName,
                    'target_level' => $playerService->getResearchLevel($techName) + 1,
                ]);

                return true;
            }
        } catch (Throwable) {
            // Non-blocking
        }

        return false;
    }

    private function tryQueueSolarSatellitesForTerraformer(
        PlayerService $playerService,
        PlanetService $planetService,
        int $missingEnergy,
        callable|null $logger = null
    ): bool {
        if ($missingEnergy <= 0) {
            return false;
        }

        $satObj = $this->objectService->getObjectByMachineName('solar_satellite');
        if (!$this->objectService->objectRequirementsMet('solar_satellite', $planetService)) {
            return false;
        }

        $unitQueueItems = $this->unitQueueService->retrieveQueueItems($planetService);
        if (count($unitQueueItems) >= 3) {
            return false;
        }
        foreach ($unitQueueItems as $qItem) {
            if ((int) $qItem->object_id === $satObj->id) {
                return false;
            }
        }

        try {
            $satEnergy = max(1, (int) $planetService->getObjectProduction('solar_satellite', 1, true)->energy->get());
        } catch (Throwable) {
            $satEnergy = max(1, (int) floor(($planetService->getPlanetTempMax() + 140) / 6));
        }

        $satsNeeded = (int) ceil($missingEnergy / $satEnergy) + 5;
        $costC = max(1.0, (float) $satObj->price->resources->crystal->get());
        $costD = max(1.0, (float) $satObj->price->resources->deuterium->get());
        $maxAff = min(
            (int) floor($planetService->crystal()->get() / $costC),
            (int) floor($planetService->deuterium()->get() / $costD)
        );
        $amount = min($satsNeeded, $maxAff, 5000);
        if ($amount <= 0) {
            return false;
        }

        try {
            $this->unitQueueService->add($planetService, $satObj->id, $amount);
            UnitQueueService::clearCache($planetService->getPlanetId());
            if ($logger) {
                $logger("   🛰️ [Déblocage Terraformeur] +{$amount}x solar_satellite (manque {$missingEnergy} énergie) sur {$planetService->getPlanetName()}");
            }
            $this->logJson('BOT_ACTION_TERRAFORMER_SATELLITES', [
                'bot' => $playerService->getUsername(),
                'planet' => $planetService->getPlanetName(),
                'amount' => $amount,
                'missing_energy' => $missingEnergy,
                'terra_level' => $planetService->getObjectLevel('terraformer') + 1,
            ]);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function tryEmergencyDeadlockBuildingDowngrade(
        PlayerService $playerService,
        PlanetService $planetService,
        callable|null $logger = null
    ): bool {
        $unitQueueBusy = count($this->unitQueueService->retrieveQueueItems($planetService)) > 0;
        $isResearching = $playerService->isResearching();

        $fallbacks = [
            ['name' => 'alliance_depot', 'min' => 0, 'allowed' => true],
            [
                'name' => 'missile_silo',
                'min' => 0,
                'allowed' => $planetService->getObjectAmount('interplanetary_missile') === 0
                    && $planetService->getObjectAmount('anti_ballistic_missile') === 0,
            ],
            ['name' => 'research_lab', 'min' => 10, 'allowed' => !$isResearching],
            ['name' => 'robot_factory', 'min' => 10, 'allowed' => true],
            ['name' => 'shipyard', 'min' => 8, 'allowed' => !$unitQueueBusy],
        ];

        foreach ($fallbacks as $entry) {
            if (!$entry['allowed']) {
                continue;
            }
            $curLvl = $planetService->getObjectLevel($entry['name']);
            if ($curLvl <= $entry['min']) {
                continue;
            }
            if ($this->tryQueueBuildingDowngrade($playerService, $planetService, $entry['name'], $curLvl, $logger)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check whether removing 1 level of solar_plant preserves positive energy headroom
     * using exact game production (including Lifeform & Officer bonuses) and safe fusion deut feed.
     */
    private function canSafelyDowngradeSolarPlant(PlanetService $planetService, int $solarLevel, int $minMargin): bool
    {
        if ($solarLevel <= 0) {
            return false;
        }

        try {
            $currSolarEnergy = (int) $planetService->getObjectProduction('solar_plant', $solarLevel, true)->energy->get();
            $prevSolarEnergy = $solarLevel > 1
                ? (int) $planetService->getObjectProduction('solar_plant', $solarLevel - 1, true)->energy->get()
                : 0;
        } catch (Throwable) {
            $currSolarEnergy = (int) floor(20 * $solarLevel * pow(1.1, $solarLevel));
            $prevSolarEnergy = ($solarLevel - 1) > 0 ? (int) floor(20 * ($solarLevel - 1) * pow(1.1, $solarLevel - 1)) : 0;
        }
        $solarDrop = max(1, $currSolarEnergy - $prevSolarEnergy);

        // If relying on fusion without solar satellites, verify deuterium isn't critically dry
        if (
            $planetService->getObjectLevel('fusion_plant') > 0
            && $planetService->getObjectAmount('solar_satellite') === 0
            && $planetService->deuterium()->get() < 500
            && $planetService->getDeuteriumProductionPerHour() <= 0
        ) {
            return false;
        }

        $effectiveEnergy = $planetService->energy()->get() + self::computePotentialFusionReserve($planetService, max(1, $this->resolveEconomySpeed()));

        return $effectiveEnergy >= ($solarDrop + $minMargin);
    }

    /**
     * Safely step down overbuilt resource storages above floor levels without overflowing current stockpiles
     * (or forcefully in emergency field-deadlock mode when a frozen planet is stuck at 100% storage).
     *
     * @param array<int, string> $skipStorageNames
     */
    private function tryDowngradeOverbuiltStorage(
        PlayerService $playerService,
        PlanetService $planetService,
        callable|null $logger = null,
        bool $forceEmergency = false,
        array $skipStorageNames = []
    ): bool {
        $metalMineLvl = $planetService->getObjectLevel('metal_mine');
        $crystalMineLvl = $planetService->getObjectLevel('crystal_mine');
        $deutMineLvl = $planetService->getObjectLevel('deuterium_synthesizer');
        $nextMetalMineMetal = $metalMineLvl > 0 ? (60.0 * pow(1.5, $metalMineLvl)) : 0.0;
        $nextCrystalMineCrystal = $crystalMineLvl > 0 ? (24.0 * pow(1.6, $crystalMineLvl)) : 0.0;
        $nextDeutMineDeut = $deutMineLvl > 0 ? (225.0 * pow(1.5, $deutMineLvl)) : 0.0;

        $candidates = [
            [
                'name' => 'metal_store',
                'floor' => $forceEmergency ? 10 : 12,
                'amount' => max((float) $planetService->metal()->get(), $nextMetalMineMetal),
                'level' => $planetService->getObjectLevel('metal_store'),
            ],
            [
                'name' => 'crystal_store',
                'floor' => $forceEmergency ? 10 : 11,
                'amount' => max((float) $planetService->crystal()->get(), $nextCrystalMineCrystal),
                'level' => $planetService->getObjectLevel('crystal_store'),
            ],
            [
                'name' => 'deuterium_store',
                'floor' => $forceEmergency ? 8 : 10,
                'amount' => max((float) $planetService->deuterium()->get(), $nextDeutMineDeut),
                'level' => $planetService->getObjectLevel('deuterium_store'),
            ],
        ];

        usort($candidates, static fn (array $a, array $b): int => $b['level'] <=> $a['level']);

        foreach ($candidates as $entry) {
            if (in_array($entry['name'], $skipStorageNames, true)) {
                continue;
            }
            $curLvl = $entry['level'];
            if ($curLvl <= $entry['floor']) {
                continue;
            }
            if ($forceEmergency) {
                if ($this->tryQueueBuildingDowngrade($playerService, $planetService, $entry['name'], $curLvl, $logger)) {
                    return true;
                }
                continue;
            }
            $postCap = 5000.0 * floor(2.5 * exp(20.0 * ($curLvl - 1) / 33.0));
            if ($entry['amount'] <= ($postCap * 0.80)) {
                return $this->tryQueueBuildingDowngrade($playerService, $planetService, $entry['name'], $curLvl, $logger);
            }
        }

        return false;
    }

    private function tryQueueBuildingDowngrade(
        PlayerService $playerService,
        PlanetService $planetService,
        string $machineName,
        int $currentLevel,
        callable|null $logger = null
    ): bool {
        if ($currentLevel <= 0 || !ObjectService::canDowngradeBuilding($machineName, $planetService)) {
            return false;
        }

        $buildingObj = $this->objectService->getObjectByMachineName($machineName);
        $downgradePrice = ObjectService::getObjectDowngradePrice($machineName, $planetService, $currentLevel);
        if (!$planetService->hasResources($downgradePrice)) {
            return false;
        }

        $this->buildingQueueService->addDowngrade($planetService, $buildingObj->id);
        BuildingQueueService::clearCache($planetService->getPlanetId());
        if ($logger) {
            $logger("   🧨 [Démolition] {$machineName} nv.{$currentLevel} -> " . ($currentLevel - 1) . " sur {$planetService->getPlanetName()}");
        }
        $this->logJson('BOT_ACTION_DOWNGRADE', [
            'bot' => $playerService->getUsername(),
            'planet' => $planetService->getPlanetName(),
            'building' => $machineName,
            'from_level' => $currentLevel,
        ]);

        return true;
    }

    private function resolveEconomySpeed(): int
    {
        try {
            return (int) resolve(SettingsService::class)->economySpeed();
        } catch (Throwable) {
            return 1;
        }
    }

    private function processBotGlobalFleetActions(
        PlayerService $playerService,
        string $profile,
        callable|null $logger = null,
        int &$turnActions = 0,
        int $maxActionsPerTurn = 15,
        float|null $turnDeadline = null,
        float $expeditionAppetite = 1.0,
        bool $isAutonomousAi = false
    ): void {
        if ($isAutonomousAi && $expeditionAppetite < 0.15) {
            return;
        }
        // 1. Keep at least 1 fleet slot reserved for emergency/fleetsave
        $freeSlots = $playerService->getFleetSlotsMax() - $playerService->getFleetSlotsInUse();
        if ($freeSlots <= 1) {
            return;
        }

        $planets = $playerService->planets->allPlanets();
        if ($planets === []) {
            return;
        }

        // 2. Saturate available expedition slots in parallel up to configured turn limit (Astrophysics Lv.1+ required)
        if ($playerService->getResearchLevel('astrophysics') < 1) {
            return;
        }

        $expSlotsInUse = $playerService->getExpeditionSlotsInUse();
        $maxExpSlots = $playerService->getExpeditionSlotsMax();
        $baseExpCap = max(1, (int) config('bots.max_expeditions_per_turn', 1));
        $maxExpThisTurn = $isAutonomousAi
            ? max(1, (int) round($baseExpCap * (0.25 + 0.75 * $expeditionAppetite)))
            : $baseExpCap;
        $expLaunchedThisTurn = 0;

        $planetCount = count($planets);
        for ($wave = 0; $wave < $maxExpSlots && $expSlotsInUse < $maxExpSlots && $expLaunchedThisTurn < $maxExpThisTurn && $turnActions < $maxActionsPerTurn; $wave++) {
            if ($turnDeadline !== null && microtime(true) >= $turnDeadline) {
                break;
            }
            $launchedThisWave = false;

            for ($idx = 0; $idx < $planetCount && $expSlotsInUse < $maxExpSlots && $expLaunchedThisTurn < $maxExpThisTurn && $turnActions < $maxActionsPerTurn; $idx++) {
                $freeSlots = $playerService->getFleetSlotsMax() - $playerService->getFleetSlotsInUse();
                if ($freeSlots <= 1) {
                    break 2;
                }

                $planet = $planets[($idx + $wave) % $planetCount];
                $cargos = $planet->getObjectAmount('small_cargo') + $planet->getObjectAmount('large_cargo');
                if ($cargos <= 0) {
                    continue;
                }

                $units = new UnitCollection();
                if ($planet->getObjectAmount('large_cargo') > 0) {
                    $units->addUnit($this->objectService->getUnitObjectByMachineName('large_cargo'), min(5, $planet->getObjectAmount('large_cargo')));
                } elseif ($planet->getObjectAmount('small_cargo') > 0) {
                    $units->addUnit($this->objectService->getUnitObjectByMachineName('small_cargo'), min(10, $planet->getObjectAmount('small_cargo')));
                }

                if ($planet->getObjectAmount('espionage_probe') > 0) {
                    $units->addUnit($this->objectService->getUnitObjectByMachineName('espionage_probe'), 1);
                }

                if (($profile === self::PROFILE_SCIENTIST || $playerService->getUser()->character_class === CharacterClass::DISCOVERER->value)
                    && $planet->getObjectAmount('pathfinder') > 0) {
                    $units->addUnit($this->objectService->getUnitObjectByMachineName('pathfinder'), 1);
                } elseif ($profile === self::PROFILE_RAIDER || $playerService->getUser()->character_class === CharacterClass::GENERAL->value) {
                    if ($planet->getObjectAmount('cruiser') > 0) {
                        $units->addUnit($this->objectService->getUnitObjectByMachineName('cruiser'), 1);
                    } elseif ($planet->getObjectAmount('heavy_fighter') > 0) {
                        $units->addUnit($this->objectService->getUnitObjectByMachineName('heavy_fighter'), 1);
                    }
                }

                $depletionService = resolve(ExpeditionDepletionService::class);
                $targetSystem = $depletionService->findBestExpeditionSystem(
                    $planet->getPlanetCoordinates()->galaxy,
                    $planet->getPlanetCoordinates()->system,
                    3
                );

                $coord = new Coordinate(
                    $planet->getPlanetCoordinates()->galaxy,
                    $targetSystem,
                    16
                );

                if (!$this->fleetDispatchGuard->canDispatch($planet, $coord, PlanetType::Planet, 15, $units, null, 10.0, 1)) {
                    continue;
                }

                try {
                    $this->fleetMissionService->createNewFromPlanet(
                        planet: $planet,
                        targetCoordinate: $coord,
                        targetType: PlanetType::Planet,
                        missionType: 15, // Expedition
                        units: $units,
                        resources: new Resources(0, 0, 0, 0),
                        speedPercent: 10.0,
                        holdingHours: 1,
                        parent_id: 0,
                        retreatAfterDefenderRetreat: false
                    );
                    PlayerService::clearFleetSlotCache();
                    $expSlotsInUse++;
                    $expLaunchedThisTurn++;
                    $turnActions++;
                    $launchedThisWave = true;

                    if ($logger) {
                        $logger("   🌌 Expédition lancée depuis {$planet->getPlanetName()} vers {$coord->asString()}");
                    }
                    $this->logJson('BOT_ACTION_EXPEDITION', [
                        'bot' => $playerService->getUsername(),
                        'planet' => $planet->getPlanetName(),
                        'target' => $coord->asString(),
                        'ships' => $units->getAmount(),
                    ]);
                } catch (Throwable $e) {
                    $this->logJson('EXPEDITION_LAUNCH_ERROR', ['planet' => $planet->getPlanetName()], $e);
                }
            }

            if (!$launchedThisWave) {
                break;
            }
        }
    }

    /**
     * Analyse et envoie des flottes d'exploration vers les anomalies spatiales locales actives.
     */
    private function processBotAnomalyExploration(PlayerService $playerService, string $profile, callable|null $logger = null): void
    {
        $allowedTypes = match ($profile) {
            self::PROFILE_MINER => [GalaxyAnomaly::TYPE_ANCIENT_WRECKAGE],
            default => [GalaxyAnomaly::TYPE_ANCIENT_WRECKAGE, GalaxyAnomaly::TYPE_GRAVITATIONAL_RIFT],
        };

        if ($playerService->getFleetSlotsInUse() >= $playerService->getFleetSlotsMax()) {
            return;
        }

        if ($playerService->getResearchLevel('astrophysics') < 1) {
            return;
        }

        if ($playerService->getExpeditionSlotsInUse() >= $playerService->getExpeditionSlotsMax()) {
            return;
        }

        $planets = $playerService->planets->allPlanets();

        foreach ($planets as $planet) {
            $coords = $planet->getPlanetCoordinates();

            $anomaly = GalaxyAnomaly::active()
                ->forSystem($coords->galaxy, $coords->system)
                ->notDepleted()
                ->whereIn('type', $allowedTypes)
                ->first();

            if ($anomaly === null) {
                continue;
            }

            $cargos = $planet->getObjectAmount('small_cargo') + $planet->getObjectAmount('large_cargo');
            if ($cargos <= 0) {
                continue;
            }

            $units = new UnitCollection();
            if ($planet->getObjectAmount('large_cargo') > 0) {
                $units->addUnit($this->objectService->getUnitObjectByMachineName('large_cargo'), min(5, $planet->getObjectAmount('large_cargo')));
            } elseif ($planet->getObjectAmount('small_cargo') > 0) {
                $units->addUnit($this->objectService->getUnitObjectByMachineName('small_cargo'), min(10, $planet->getObjectAmount('small_cargo')));
            }

            if ($planet->getObjectAmount('cruiser') > 0) {
                $units->addUnit($this->objectService->getUnitObjectByMachineName('cruiser'), 1);
            }

            if ($planet->getObjectAmount('espionage_probe') > 0) {
                $units->addUnit($this->objectService->getUnitObjectByMachineName('espionage_probe'), 1);
            }

            if ($units->getAmount() === 0 || !$units->hasNonEspionageUnit()) {
                continue;
            }

            $targetCoord = new Coordinate(
                $anomaly->galaxy,
                $anomaly->system,
                $anomaly->position
            );

            if (!$this->fleetDispatchGuard->canDispatch($planet, $targetCoord, PlanetType::Planet, 15, $units, null, 1.0, 1)) {
                continue;
            }

            try {
                retry(3, function () use ($planet, $targetCoord, $units): void {
                    $this->fleetMissionService->createNewFromPlanet(
                        planet: $planet,
                        targetCoordinate: $targetCoord,
                        targetType: PlanetType::Planet,
                        missionType: 15, // Expedition
                        units: $units,
                        resources: new Resources(0, 0, 0, 0),
                        speedPercent: 1.0,
                        holdingHours: 1,
                        parent_id: 0,
                        retreatAfterDefenderRetreat: false
                    );
                });

                PlayerService::clearFleetSlotCache();

                if ($logger) {
                    $logger("   🌌 [Anomalie] Exploration de '{$anomaly->type}' lancée depuis {$planet->getPlanetName()} vers {$targetCoord->asString()}");
                }

                if ($playerService->getFleetSlotsInUse() >= $playerService->getFleetSlotsMax() ||
                    $playerService->getExpeditionSlotsInUse() >= $playerService->getExpeditionSlotsMax()) {
                    break;
                }
            } catch (Throwable $e) {
                $this->logJson('ANOMALY_EXPEDITION_LAUNCH_ERROR', [
                    'planet' => $planet->getPlanetName(),
                    'anomaly_id' => $anomaly->id,
                ], $e);
            }
        }
    }

    private function processBotAuctionBidding(PlayerService $playerService, string $profile, callable|null $logger = null): void
    {
        try {
            /** @var AuctioneerService $auctioneerService */
            $auctioneerService = resolve(AuctioneerService::class);
            $auction = $auctioneerService->getCurrentAuction();

            // If bot is already highest bidder, skip
            if ($auction->highest_bidder_user_id === $playerService->getId()) {
                return;
            }

            // If current bid is already too high (> 50,000 pts), skip to prevent overbidding
            if ($auction->current_bid > 50000) {
                return;
            }

            $currentBid = $auction->current_bid;
            $minRequired = ($currentBid === 0) ? AuctioneerService::MINIMUM_INITIAL_BID : ($currentBid + AuctioneerService::MINIMUM_INCREMENT);

            // Find richest planet
            $richestPlanet = null;
            $maxScore = 0;
            foreach ($playerService->planets->allPlanets() as $planet) {
                $resources = $planet->getResources();
                $metal = (int)$resources->metal->get();
                $crystal = (int)$resources->crystal->get();
                $deuterium = (int)$resources->deuterium->get();

                $totalPoints = $auctioneerService->calculateBidPoints($metal, $crystal, $deuterium);
                if ($totalPoints > $maxScore) {
                    $maxScore = $totalPoints;
                    $richestPlanet = $planet;
                }
            }

            if ($richestPlanet === null || $maxScore < $minRequired * 3) {
                // Keep reserves, don't bid if total resources aren't at least 3x the required bid
                return;
            }

            // Distribute bid across resources: 50% metal, 30% crystal, 20% deuterium
            $metalPart = (int)ceil($minRequired * 0.50 / AuctioneerService::METAL_RATIO);
            $crystalPart = (int)ceil($minRequired * 0.30 / AuctioneerService::CRYSTAL_RATIO);
            $deutPart = (int)ceil($minRequired * 0.20 / AuctioneerService::DEUTERIUM_RATIO);

            $planetRes = $richestPlanet->getResources();
            if ($planetRes->metal->get() >= $metalPart && $planetRes->crystal->get() >= $crystalPart && $planetRes->deuterium->get() >= $deutPart) {
                $result = $auctioneerService->placeBid($playerService, $metalPart, $crystalPart, $deutPart);
                if ($result['success'] && $logger) {
                    $logger("   🏛️ [Hôtel des ventes] Enchère de {$minRequired} pts placée pour {$auction->item_ref} par {$playerService->getUsername()}");
                }
            }
        } catch (Throwable $e) {
            $this->logJson('AUCTION_BIDDING_ERROR', ['bot_id' => $playerService->getId()], $e);
        }
    }

    private function processBotOfficersAndDarkMatter(PlayerService $playerService, string $profile, callable|null $logger = null): void
    {
        $dm = $playerService->getDarkMatter();
        if ($dm >= 10000 && !$playerService->hasCommander()) {
            // Activate Commander if dark matter permits
            try {
                DB::table('users')->where('id', $playerService->getId())->update([
                    'officer_commander_until' => Date::now()->addDays(7),
                    'dark_matter' => DB::raw('dark_matter - 10000')
                ]);
                if ($logger) {
                    $logger("   👑 Commandant activé pour 7 jours");
                }
            } catch (Throwable $e) {
                $this->logJson('OFFICER_ACTIVATE_ERROR', ['bot_id' => $playerService->getId()], $e);
            }
        }
    }

    /**
     * Consolidates surplus resources from secondary colonies to the main hub (logistics freight).
     */
    private function processBotResourceConsolidation(PlayerService $playerService, string $profile, callable|null $logger = null): void
    {
        $planets = $playerService->planets->allPlanets();
        if (count($planets) < 2) {
            return;
        }

        $freeSlots = $playerService->getFleetSlotsMax() - $playerService->getFleetSlotsInUse();
        if ($freeSlots <= 1) { // Conserve at least 1 slot for emergency/fleetsave
            return;
        }

        // 0. Targeted colony relief for energy-starved / resource-starved colonies
        $activeTransportTargets = array_fill_keys(
            FleetMission::where('user_id', $playerService->getId())
                ->where('mission_type', 3)
                ->where('processed', 0)
                ->where('canceled', 0)
                ->whereNotNull('planet_id_to')
                ->pluck('planet_id_to')
                ->all(),
            true
        );

        foreach ($planets as $needy) {
            if (($playerService->getFleetSlotsMax() - $playerService->getFleetSlotsInUse()) <= 1) {
                break;
            }
            if (isset($activeTransportTargets[$needy->getPlanetId()])) {
                continue;
            }

            $needyMetalLvl = $needy->getObjectLevel('metal_mine');
            $needyCrystalLvl = $needy->getObjectLevel('crystal_mine');
            $needyDeutLvl = $needy->getObjectLevel('deuterium_synthesizer');
            $isYoungColony = $needyMetalLvl < 30 || $needyCrystalLvl < 25 || $needyDeutLvl < 25;

            $needsEnergy = $needy->energy()->get() < 0;
            $needsCrystal = $needsEnergy || $needy->crystal()->get() < 20000;
            $needsDeut = $needsEnergy || $needy->deuterium()->get() < 20000;
            if (!$needsCrystal && !$needsDeut && !$isYoungColony) {
                continue;
            }

            // Compute desired starter/mine-upgrade pack for young colonies, capped to 50% of free storage
            $wantMetal = 0;
            $wantCrystal = 0;
            $wantDeut = 0;
            if ($isYoungColony) {
                $mmPrice = ObjectService::getObjectPrice('metal_mine', $needy);
                $cmPrice = ObjectService::getObjectPrice('crystal_mine', $needy);
                $dsPrice = ObjectService::getObjectPrice('deuterium_synthesizer', $needy);
                $freeM = max(0.0, (float) $needy->metalStorage()->get() - (float) $needy->metal()->get());
                $freeC = max(0.0, (float) $needy->crystalStorage()->get() - (float) $needy->crystal()->get());
                $freeD = max(0.0, (float) $needy->deuteriumStorage()->get() - (float) $needy->deuterium()->get());
                $targetM = max((float) $mmPrice->metal->get(), (float) $cmPrice->metal->get(), (float) $dsPrice->metal->get());
                $targetC = max((float) $mmPrice->crystal->get(), (float) $cmPrice->crystal->get(), (float) $dsPrice->crystal->get());
                $targetD = max((float) $mmPrice->deuterium->get(), (float) $cmPrice->deuterium->get(), (float) $dsPrice->deuterium->get());
                $wantMetal = (int) min($freeM * 0.5, max(0.0, $targetM - (float) $needy->metal()->get()));
                $wantCrystal = (int) min($freeC * 0.5, max(0.0, $targetC - (float) $needy->crystal()->get()));
                $wantDeut = (int) min($freeD * 0.5, max(0.0, $targetD - (float) $needy->deuterium()->get()));
                if ($wantMetal + $wantCrystal + $wantDeut < 40000 && !$needsCrystal && !$needsDeut) {
                    continue;
                }
            }

            foreach ($planets as $donor) {
                if ($donor->getPlanetId() === $needy->getPlanetId()) {
                    continue;
                }
                if ($isYoungColony && $donor->getObjectLevel('metal_mine') <= $needyMetalLvl) {
                    continue;
                }
                $donor->reloadPlanet();
                $donor->updateResources();
                if ($donor->getObjectAmount('large_cargo') === 0 && $donor->getObjectAmount('small_cargo') === 0) {
                    continue;
                }

                $sendMetal = 0;
                $sendCrystal = $needsCrystal && $donor->crystal()->get() > 200000 ? 75000 : 0;
                $sendDeut = $needsDeut && $donor->deuterium()->get() > 200000 ? 50000 : 0;
                if ($isYoungColony && ($wantMetal + $wantCrystal + $wantDeut) >= 40000) {
                    // Donor contributes at most 5% of its own stockpile so it never hurts its own queue.
                    $sendMetal = max($sendMetal, (int) min($wantMetal, floor((float) $donor->metal()->get() * 0.05)));
                    $sendCrystal = max($sendCrystal, (int) min($wantCrystal, floor((float) $donor->crystal()->get() * 0.05)));
                    $sendDeut = max($sendDeut, (int) min($wantDeut, floor((float) $donor->deuterium()->get() * 0.05)));
                }
                if ($sendMetal + $sendCrystal + $sendDeut === 0) {
                    continue;
                }

                $totalRelief = $sendMetal + $sendCrystal + $sendDeut;
                $largeCargoObj = ObjectService::getUnitObjectByMachineName('large_cargo');
                $smallCargoObj = ObjectService::getUnitObjectByMachineName('small_cargo');
                $largeCap = $largeCargoObj->properties->capacity->calculate($playerService)->totalValue;
                $smallCap = $smallCargoObj->properties->capacity->calculate($playerService)->totalValue;

                $units = new UnitCollection();
                $allocated = 0;
                $availLarge = $donor->getObjectAmount('large_cargo');
                if ($availLarge > 0 && $largeCap > 0) {
                    $sendL = min($availLarge, (int) ceil($totalRelief / $largeCap));
                    $units->addUnit($largeCargoObj, $sendL);
                    $allocated += $sendL * $largeCap;
                }
                $availSmall = $donor->getObjectAmount('small_cargo');
                if ($allocated < $totalRelief && $availSmall > 0 && $smallCap > 0) {
                    $sendS = min($availSmall, (int) ceil(($totalRelief - $allocated) / $smallCap));
                    $units->addUnit($smallCargoObj, $sendS);
                    $allocated += $sendS * $smallCap;
                }

                if ($units->getAmount() === 0 || $allocated <= 0) {
                    continue;
                }

                // Scale shipment proportionally if donor has limited cargo ships.
                $scale = min(1.0, (float) $allocated / $totalRelief);
                $sendMetal = (int) floor($sendMetal * $scale);
                $sendCrystal = (int) floor($sendCrystal * $scale);
                $sendDeut = (int) floor($sendDeut * $scale);
                if ($sendMetal + $sendCrystal + $sendDeut < 10000) {
                    continue;
                }

                $needyCoord = $needy->getPlanetCoordinates();
                $reliefRes = new Resources($sendMetal, $sendCrystal, $sendDeut, 0);
                if (!$this->fleetDispatchGuard->canDispatch($donor, $needyCoord, $needy->getPlanetType(), 3, $units, $reliefRes, 10.0, 0)) {
                    continue;
                }

                try {
                    $this->fleetMissionService->createNewFromPlanet(
                        planet: $donor,
                        targetCoordinate: $needyCoord,
                        targetType: $needy->getPlanetType(),
                        missionType: 3,
                        units: $units,
                        resources: $reliefRes,
                        speedPercent: 10.0,
                        holdingHours: 0,
                        parent_id: 0,
                        retreatAfterDefenderRetreat: false
                    );
                    PlayerService::clearFleetSlotCache();
                    $activeTransportTargets[$needy->getPlanetId()] = true;
                    if ($logger) {
                        $logger("   🚑 [Secours Colonie] {$sendCrystal}C / {$sendDeut}D envoyés vers {$needy->getPlanetName()} depuis {$donor->getPlanetName()}");
                    }
                    break;
                } catch (Throwable) {
                    continue;
                }
            }
        }

        // Choose main destination planet (richest facility planet or homeworld)
        $mainPlanet = $planets[0];
        $maxFacilityScore = 0;
        foreach ($planets as $p) {
            $score = $p->getObjectLevel('research_lab') * 2 + $p->getObjectLevel('shipyard') + $p->getObjectLevel('nano_factory') * 3;
            if ($score > $maxFacilityScore) {
                $maxFacilityScore = $score;
                $mainPlanet = $p;
            }
        }

        $mainCoords = $mainPlanet->getPlanetCoordinates();
        $activeTransportOrigins = array_fill_keys(
            FleetMission::where('user_id', $playerService->getId())
                ->where('planet_id_to', $mainPlanet->getPlanetId())
                ->where('mission_type', 3)
                ->where('processed', 0)
                ->where('canceled', 0)
                ->whereNotNull('planet_id_from')
                ->pluck('planet_id_from')
                ->all(),
            true
        );

        foreach ($planets as $colony) {
            if ($colony->getPlanetId() === $mainPlanet->getPlanetId()) {
                continue;
            }

            $freeSlots = $playerService->getFleetSlotsMax() - $playerService->getFleetSlotsInUse();
            if ($freeSlots <= 1) {
                break;
            }

            // Check if there is already an active transport mission from this colony to main planet
            if (isset($activeTransportOrigins[$colony->getPlanetId()])) {
                continue;
            }

            $colony->reloadPlanet();
            $colony->updateResources();

            $metal = (float) $colony->metal()->get();
            $crystal = (float) $colony->crystal()->get();
            $deut = (float) $colony->deuterium()->get();
            $metalCap = max(1.0, (float) $colony->metalStorage()->get());
            $crystalCap = max(1.0, (float) $colony->crystalStorage()->get());
            $nearOverflow = ($metal / $metalCap) >= 0.85 || ($crystal / $crystalCap) >= 0.85;

            // Let developing colonies keep resources to build their own mines; only export true surplus
            // above the next mine costs (unless storage is >= 85% full and risks wasting production).
            $bufferMetal = 20000.0;
            $bufferCrystal = 10000.0;
            $bufferDeut = 10000.0;
            if (!$nearOverflow) {
                if ($colony->getObjectLevel('metal_mine') < 30) {
                    continue;
                }
                foreach (['metal_mine', 'crystal_mine', 'deuterium_synthesizer'] as $mineName) {
                    $mPrice = ObjectService::getObjectPrice($mineName, $colony);
                    $bufferMetal = max($bufferMetal, (float) $mPrice->metal->get());
                    $bufferCrystal = max($bufferCrystal, (float) $mPrice->crystal->get());
                    $bufferDeut = max($bufferDeut, (float) $mPrice->deuterium->get());
                }
            }

            $sendMetal = max(0.0, $metal - $bufferMetal);
            $sendCrystal = max(0.0, $crystal - $bufferCrystal);
            $sendDeut = max(0.0, $deut - $bufferDeut);

            $totalToSend = $sendMetal + $sendCrystal + $sendDeut;
            if ($totalToSend < 40000.0) {
                continue;
            }

            // Calculate cargo ships needed
            $largeCargoCount = $colony->getObjectAmount('large_cargo');
            $smallCargoCount = $colony->getObjectAmount('small_cargo');
            if ($largeCargoCount === 0 && $smallCargoCount === 0) {
                continue;
            }

            $largeCargoObj = ObjectService::getUnitObjectByMachineName('large_cargo');
            $smallCargoObj = ObjectService::getUnitObjectByMachineName('small_cargo');
            $largeCap = $largeCargoObj->properties->capacity->calculate($playerService)->totalValue;
            $smallCap = $smallCargoObj->properties->capacity->calculate($playerService)->totalValue;

            $units = new UnitCollection();
            $allocatedCap = 0;

            if ($largeCargoCount > 0 && $largeCap > 0) {
                $neededLarge = (int) ceil($totalToSend / $largeCap);
                $sendLarge = min($largeCargoCount, $neededLarge);
                $units->addUnit($largeCargoObj, $sendLarge);
                $allocatedCap += $sendLarge * $largeCap;
            }

            if ($allocatedCap < $totalToSend && $smallCargoCount > 0 && $smallCap > 0) {
                $neededSmall = (int) ceil(($totalToSend - $allocatedCap) / $smallCap);
                $sendSmall = min($smallCargoCount, $neededSmall);
                $units->addUnit($smallCargoObj, $sendSmall);
                $allocatedCap += $sendSmall * $smallCap;
            }

            if ($units->getAmount() === 0 || $allocatedCap === 0) {
                continue;
            }

            // Scale resources to actual cargo capacity
            $ratio = min(1.0, (float) $allocatedCap / $totalToSend);
            $actualMetal = (int) floor($sendMetal * $ratio);
            $actualCrystal = (int) floor($sendCrystal * $ratio);
            $actualDeut = (int) floor($sendDeut * $ratio);

            $resourcesToSend = new Resources($actualMetal, $actualCrystal, $actualDeut, 0);

            $consumption = (float) $this->fleetMissionService->calculateConsumption($colony, $units, $mainCoords, 0, 10.0);
            $availableDeut = (float) $colony->deuterium()->get();
            if ($availableDeut < $consumption) {
                continue;
            }

            if ($availableDeut < ($actualDeut + $consumption)) {
                // Adjust deut to cover fuel and safety buffer
                $actualDeut = max(0, (int) floor($availableDeut - $consumption - $bufferDeut));
            }

            $resourcesToSend = new Resources($actualMetal, $actualCrystal, $actualDeut, 0);

            if ($resourcesToSend->sum() <= 0) {
                continue;
            }

            if (!$this->fleetDispatchGuard->canDispatch($colony, $mainCoords, $mainPlanet->getPlanetType(), 3, $units, $resourcesToSend, 10.0, 0)) {
                continue;
            }

            try {
                retry(3, function () use ($colony, $mainCoords, $mainPlanet, $units, $resourcesToSend): void {
                    $this->fleetMissionService->createNewFromPlanet(
                        planet: $colony,
                        targetCoordinate: $mainCoords,
                        targetType: $mainPlanet->getPlanetType(),
                        missionType: 3, // Transport
                        units: $units,
                        resources: $resourcesToSend,
                        speedPercent: 10.0,
                        holdingHours: 0,
                        parent_id: 0,
                        retreatAfterDefenderRetreat: false
                    );
                }, 50, static fn (Throwable $e): bool => $e instanceof QueryException);

                PlayerService::clearFleetSlotCache();

                if ($logger) {
                    $logger("   🚛 [Fret logistique] Rapatriement de " . number_format($resourcesToSend->sum()) . " ressources depuis {$colony->getPlanetName()} vers le hub {$mainPlanet->getPlanetName()} ({$units->getAmount()} transporteurs)");
                }

                $this->logJson('BOT_ACTION_RESOURCE_CONSOLIDATION', [
                    'bot' => $playerService->getUsername(),
                    'origin' => $colony->getPlanetName(),
                    'destination' => $mainPlanet->getPlanetName(),
                    'resources' => $resourcesToSend->sum(),
                    'cargos' => $units->getAmount(),
                ]);
            } catch (Throwable $e) {
                $this->logJson('RESOURCE_CONSOLIDATION_DISPATCH_ERROR', ['colony' => $colony->getPlanetName()], $e);
            }
        }
    }

    /**
     * Purchases the daily Import/Export container if planet resources allow.
     */
    private function processBotImportExport(PlayerService $playerService, string $profile, callable|null $logger = null): void
    {
        try {
            /** @var ImportExportService $importExportService */
            $importExportService = resolve(ImportExportService::class);
            $crate = $importExportService->getDailyCrate($playerService);

            if ($crate->is_bought) {
                return;
            }

            // Find planet that can comfortably afford the daily crate
            $planets = $playerService->planets->allPlanets();
            foreach ($planets as $planet) {
                $res = $planet->getResources();
                if ($res->metal->get() >= $crate->cost_metal * 2
                    && $res->crystal->get() >= $crate->cost_crystal * 2
                    && $res->deuterium->get() >= $crate->cost_deuterium * 2
                ) {
                    $playerService->setCurrentPlanetId($planet->getPlanetId());

                    $result = $importExportService->buyDailyCrate($playerService);
                    if ($result['success']) {
                        if ($logger) {
                            $itemTitle = $result['item']['title'] ?? $crate->item_type;
                            $logger("   📦 [Import/Export] Conteneur journalier acheté : {$itemTitle} sur {$planet->getPlanetName()}");
                        }
                        $this->logJson('BOT_ACTION_IMPORT_EXPORT_BUY', [
                            'bot' => $playerService->getUsername(),
                            'planet' => $planet->getPlanetName(),
                            'item' => $crate->item_type,
                        ]);
                        break;
                    }
                }
            }
        } catch (Throwable $e) {
            $this->logJson('BOT_IMPORT_EXPORT_ERROR', ['bot_id' => $playerService->getId()], $e);
        }
    }

    /**
     * Deterministically rotates planet/moon order per turn minute so later colonies and moons
     * never starve behind older saturated worlds when max_actions_per_turn or turnDeadline is tight.
     *
     * @param array<int, PlanetService> $bodies
     * @return array<int, PlanetService>
     */
    private function rotateBodiesForTurn(array $bodies, int $botId): array
    {
        $count = count($bodies);
        if ($count <= 1) {
            return $bodies;
        }

        $offset = ((int) floor(Date::now()->getTimestamp() / 60) + abs($botId)) % $count;
        if ($offset === 0) {
            return $bodies;
        }

        return array_merge(array_slice($bodies, $offset), array_slice($bodies, 0, $offset));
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

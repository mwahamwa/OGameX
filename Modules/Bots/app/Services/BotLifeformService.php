<?php

namespace Modules\Bots\Services;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use OGame\Enums\LifeformType;
use OGame\GameObjects\Models\LifeformBuildingObject;
use OGame\GameObjects\Models\LifeformTechObject;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\PlanetLifeform;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\LifeformService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use Throwable;

/**
 * Deterministic Lifeforms progression, ROI ranking, demographic caps, energy/save guards,
 * anti-wipe species protection, and artifact-backed cross-species selection for bots.
 */
class BotLifeformService
{
    /** Maximum invested LF levels (buildings + techs) allowing automatic species migration. */
    public const int SPECIES_SWITCH_MAX_INVESTED_LEVELS = 8;

    /** Safety buffer applied above slot population thresholds before halting housing/food growth. */
    public const float POP_UNLOCK_SAFETY_MARGIN = 1.20;

    /** Minimum score multiplier required before spending galactic artifacts to swap a tech slot. */
    public const float ARTIFACT_SWAP_MIN_GAIN_RATIO = 1.35;

    /**
     * Artifact cost per tech tier matching LifeformService::swapTechWithArtifacts().
     *
     * @var array<int, int>
     */
    private const array ARTIFACT_COST_BY_TIER = [
        1 => 200,
        2 => 400,
        3 => 600,
    ];

    /** @var array<int, string> */
    private const array DEMOGRAPHIC_BONUS_TYPES = [
        'population',
        'food',
        'food_storage',
        'population_and_food',
        'research_slot',
    ];

    /** @var array<int, string> */
    private const array ENERGY_EXEMPT_BONUS_TYPES = [
        'energy_production',
        'energy_boost',
        'energy_reduction',
    ];

    /** @var array<int, string> */
    private const array ECON_BONUS_TYPES = [
        'metal_production',
        'crystal_production',
        'deuterium_production',
        'all_mine_production',
        'all_production',
        'energy_production',
        'energy_boost',
        'energy_reduction',
        'storage_capacity',
        'planet_fields',
        'research_speed',
        'research_cost_reduction',
        'tech_boost',
    ];

    /** @var array<int, string> */
    private const array FLEET_BONUS_TYPES = [
        'weapon_power',
        'shield_power',
        'armor_power',
        'fleet_speed',
        'fuel_consumption',
        'fuel_reduction',
        'debris_recovery',
        'shipyard_speed',
        'cargo_capacity',
        'expedition_slots',
        'expedition_finds',
        'expedition_resources',
        'expedition_dark_matter',
        'expedition_ships',
        'expedition_all',
        'expedition_boost',
        'expedition_speed',
        'light_fighter_boost',
        'heavy_fighter_boost',
        'cruiser_boost',
        'battleship_boost',
        'bomber_boost',
        'destroyer_boost',
        'pathfinder_boost',
        'espionage_power',
        'probe_speed',
        'spy_boost',
        'class_bonus',
        'defense_armor',
        'shield_boost',
        'planetary_shield',
    ];

    public function __construct(private LifeformService $lifeformService)
    {
    }

    public function getPreferredSpecies(string $profile): LifeformType
    {
        return match ($profile) {
            BotTurnService::PROFILE_MINER => LifeformType::ROCKTAL,
            BotTurnService::PROFILE_RAIDER => LifeformType::MECHAS,
            BotTurnService::PROFILE_SCIENTIST => LifeformType::KAELESH,
            default => LifeformType::HUMANS,
        };
    }

    /**
     * Ensure planet has an active species while protecting developed Humans worlds from resets.
     *
     * @param (callable(string): void)|null $logger
     */
    public function ensureSpeciesSelection(
        Planet $planet,
        User $user,
        string $profile,
        string $planetName,
        callable|null $logger = null,
    ): PlanetLifeform {
        $this->bindUserRelation($planet, $user);

        $lifeform = $this->lifeformService->getLifeform($planet);
        $discovered = $this->lifeformService->getDiscoveredSpecies($user);
        $preferredType = $this->getPreferredSpecies($profile);

        if ($lifeform->lifeform_type === LifeformType::NONE) {
            $chosenType = in_array($preferredType->value, $discovered, true)
                ? $preferredType
                : LifeformType::HUMANS;
            $this->lifeformService->chooseSpecies($planet, $chosenType);
            if ($logger) {
                $logger("   🧬 [Forme de vie] Adoption initiale de l'espèce {$chosenType->getName()} sur {$planetName}");
            }

            return $this->lifeformService->getLifeform($planet);
        }

        if (
            $lifeform->lifeform_type === LifeformType::HUMANS
            && $preferredType !== LifeformType::HUMANS
            && in_array($preferredType->value, $discovered, true)
        ) {
            $investedLevels = $this->countInvestedLevels($lifeform);
            if ($investedLevels < self::SPECIES_SWITCH_MAX_INVESTED_LEVELS) {
                $this->lifeformService->chooseSpecies($planet, $preferredType);
                if ($logger) {
                    $logger("   🧬 [Forme de vie] Transition vers l'espèce spécialisée {$preferredType->getName()} sur {$planetName}");
                }

                return $this->lifeformService->getLifeform($planet);
            }
        }

        return $lifeform;
    }

    /**
     * Evaluate tier unlock status, unlocked slots 1..18, and exact next demographic bottleneck.
     *
     * @return array{
     *     needs_unlock: bool,
     *     bottleneck: string,
     *     recommended_slot_index: int|null,
     *     target_building_id: int|null,
     *     unlocked_slots: int,
     *     next_locked_slot: int|null,
     *     unlocked_slot_map: array<int, bool>,
     *     demographics: array<string, mixed>,
     * }
     */
    public function computePopulationUnlockTarget(Planet $planet, PlanetLifeform $lifeform): array
    {
        if ($lifeform->lifeform_type === LifeformType::NONE) {
            return [
                'needs_unlock' => false,
                'bottleneck' => 'none',
                'recommended_slot_index' => null,
                'target_building_id' => null,
                'unlocked_slots' => 0,
                'next_locked_slot' => null,
                'unlocked_slot_map' => array_fill(1, 18, false),
                'demographics' => $this->lifeformService->getPlanetDemographics($planet),
            ];
        }

        $type = $lifeform->lifeform_type;
        $bySlot = $this->getBuildingsBySlot($type);
        $buildingsMap = $lifeform->buildings ?? [];

        $demographics = $this->lifeformService->getPlanetDemographics($planet);
        $modulatorId = isset($bySlot[12]) ? $bySlot[12]->id : 0;
        $lvlModulator = $modulatorId > 0 ? (int) ($buildingsMap[$modulatorId] ?? 0) : 0;
        $discount = min(0.25, $lvlModulator * 0.02);

        $unlockedSlots = 0;
        $nextLockedSlot = null;
        $nextLockedTier = 1;
        $nextEffectiveReq = 0;
        /** @var array<int, bool> $unlockedSlotMap */
        $unlockedSlotMap = [];

        foreach (LifeformService::TECH_SLOT_THRESHOLDS as $slotIndex => $threshold) {
            $tier = (int) $threshold['tier'];
            $effectiveReq = (int) ($threshold['req'] * (1.0 - $discount));
            $popValue = match ($tier) {
                1 => (int) ($demographics['pop_t1'] ?? 0),
                2 => (int) ($demographics['pop_t2'] ?? 0),
                default => (int) ($demographics['pop_t3'] ?? 0),
            };

            $isUnlocked = $popValue >= $effectiveReq;
            $unlockedSlotMap[$slotIndex] = $isUnlocked;
            if ($isUnlocked) {
                $unlockedSlots++;
            } elseif ($nextLockedSlot === null) {
                $nextLockedSlot = $slotIndex;
                $nextLockedTier = $tier;
                $nextEffectiveReq = $effectiveReq;
            }
        }

        $needsUnlock = false;
        $bottleneck = 'none';
        $recommendedSlot = null;

        if ($nextLockedSlot === null) {
            if ($type !== LifeformType::MECHAS && (int) ($demographics['food_balance_hour'] ?? 0) < 0) {
                $needsUnlock = true;
                $bottleneck = 'food';
                $recommendedSlot = 2;
            }
        } else {
            $targetReq = (int) ceil($nextEffectiveReq * self::POP_UNLOCK_SAFETY_MARGIN);
            $lvlHousing1 = isset($bySlot[1]) ? (int) ($buildingsMap[$bySlot[1]->id] ?? 0) : 0;
            $lvlSchool = isset($bySlot[4]) ? (int) ($buildingsMap[$bySlot[4]->id] ?? 0) : 0;
            $lvlHighSchool = isset($bySlot[10]) ? (int) ($buildingsMap[$bySlot[10]->id] ?? 0) : 0;
            $livingSpace = (int) ($demographics['living_space'] ?? 0);
            $sustainablePop = (int) ($demographics['sustainable_pop'] ?? 0);
            $foodProdHour = (int) ($demographics['food_production_hour'] ?? 0);
            $popT1 = (int) ($demographics['pop_t1'] ?? 0);
            $popT2 = (int) ($demographics['pop_t2'] ?? 0);

            if ($nextLockedTier === 1) {
                [$needsUnlock, $bottleneck, $recommendedSlot] = $this->resolveT1Bottleneck(
                    $type,
                    $targetReq,
                    $livingSpace,
                    $sustainablePop,
                    $foodProdHour,
                    $lvlHousing1
                );
            } elseif ($nextLockedTier === 2) {
                if ($lvlSchool === 0) {
                    $needsUnlock = true;
                    $bottleneck = 'school_t2';
                    $recommendedSlot = 4;
                } else {
                    $neededT1 = (int) ceil($targetReq / max(0.01, $lvlSchool * 0.01));
                    if ($lvlSchool < 10 && $livingSpace >= 100_000) {
                        $needsUnlock = true;
                        $bottleneck = 'school_t2';
                        $recommendedSlot = 4;
                    } else {
                        [$needsUnlock, $bottleneck, $recommendedSlot] = $this->resolveT1Bottleneck(
                            $type,
                            $neededT1,
                            $livingSpace,
                            $sustainablePop,
                            $foodProdHour,
                            $lvlHousing1
                        );
                    }
                }
            } else {
                if ($lvlSchool === 0) {
                    $needsUnlock = true;
                    $bottleneck = 'school_t2';
                    $recommendedSlot = 4;
                } elseif ($lvlHighSchool === 0) {
                    $needsUnlock = true;
                    $bottleneck = 'school_t3';
                    $recommendedSlot = 10;
                } else {
                    $neededT2 = (int) ceil($targetReq / max(0.01, $lvlHighSchool * 0.01));
                    $neededT1 = (int) ceil($neededT2 / max(0.01, $lvlSchool * 0.01));
                    if ($lvlHighSchool < 10 && $popT2 >= 10_000) {
                        $needsUnlock = true;
                        $bottleneck = 'school_t3';
                        $recommendedSlot = 10;
                    } elseif ($lvlSchool < 15 && $popT1 >= 1_000_000) {
                        $needsUnlock = true;
                        $bottleneck = 'school_t2';
                        $recommendedSlot = 4;
                    } else {
                        [$needsUnlock, $bottleneck, $recommendedSlot] = $this->resolveT1Bottleneck(
                            $type,
                            $neededT1,
                            $livingSpace,
                            $sustainablePop,
                            $foodProdHour,
                            $lvlHousing1
                        );
                    }
                }
            }
        }

        $targetBuildingId = null;
        if ($needsUnlock && $recommendedSlot !== null) {
            $resolvedObj = $this->resolveBuildingWithPrerequisite($lifeform, $type, $recommendedSlot);
            if ($resolvedObj !== null) {
                $targetBuildingId = $resolvedObj->id;
                $recommendedSlot = $resolvedObj->slot_index;
            } else {
                $needsUnlock = false;
                $bottleneck = 'none';
                $recommendedSlot = null;
            }
        }

        return [
            'needs_unlock' => $needsUnlock,
            'bottleneck' => $bottleneck,
            'recommended_slot_index' => $recommendedSlot,
            'target_building_id' => $targetBuildingId,
            'unlocked_slots' => $unlockedSlots,
            'next_locked_slot' => $nextLockedSlot,
            'unlocked_slot_map' => $unlockedSlotMap,
            'demographics' => $demographics,
        ];
    }

    /**
     * Rank Lifeform economy/bonus building candidates by net ROI, enforcing prerequisite and energy guards.
     *
     * @return array<int, array{
     *     building: LifeformBuildingObject,
     *     cost: Resources,
     *     cost_msu: float,
     *     roi: float,
     *     has_resources: bool,
     *     within_budget: bool,
     *     delta_energy: int,
     * }>
     */
    public function rankBuildingCandidatesByRoi(
        PlanetService $planetService,
        Planet $planet,
        PlanetLifeform $lifeform,
        string $profile,
        bool $enforceBudgetCap = true,
    ): array {
        if ($lifeform->lifeform_type === LifeformType::NONE) {
            return [];
        }

        $type = $lifeform->lifeform_type;
        $buildings = ObjectService::getLifeformBuildingObjectsByType($type);
        $bySlot = $this->getBuildingsBySlot($type);
        $byMachine = $this->getBuildingsByMachineName($type);
        $buildingsMap = $lifeform->buildings ?? [];

        $metalAvail = (float) $planetService->metal()->get();
        $crystalAvail = (float) $planetService->crystal()->get();
        $deutAvail = (float) $planetService->deuterium()->get();
        $avgMineLvl = (
            (int) ($planet->metal_mine ?? 0)
            + (int) ($planet->crystal_mine ?? 0)
            + (int) ($planet->deuterium_synthesizer ?? 0)
        ) / 3.0;
        $slot6Id = isset($bySlot[6]) ? $bySlot[6]->id : 0;
        $slot12Id = isset($bySlot[12]) ? $bySlot[12]->id : 0;
        $slot6Built = $slot6Id > 0 && ((int) ($buildingsMap[$slot6Id] ?? 0)) > 0;
        $slot12Built = $slot12Id > 0 && ((int) ($buildingsMap[$slot12Id] ?? 0)) > 0;

        $candidates = [];
        foreach ($buildings as $building) {
            $bonusType = $building->bonus_type;
            $curLvl = (int) ($buildingsMap[$building->id] ?? 0);

            if ($bonusType === 'research_slot') {
                // Only build Slot 3 as tech-tree gateway to S6 (< 8) or late-game S12 (< 20).
                $gatewayCap = (!$slot6Built || $avgMineLvl < 22.0) ? 8 : (!$slot12Built ? 20 : 0);
                if ($curLvl >= $gatewayCap) {
                    continue;
                }
            } elseif (in_array($bonusType, self::DEMOGRAPHIC_BONUS_TYPES, true)) {
                continue;
            }

            if (!$this->areBuildingRequirementsMet($building, $buildingsMap, $byMachine)) {
                continue;
            }

            $deltaEnergy = $this->computeDeltaEnergyCost($planet, $building);
            if (!$this->passesEnergyGuardWithDelta($planetService, $building, $deltaEnergy)) {
                continue;
            }

            $cost = $this->lifeformService->getBuildingPrice($planet, $building->id);
            $costM = (float) $cost->metal->get();
            $costC = (float) $cost->crystal->get();
            $costD = (float) $cost->deuterium->get();
            $costMsu = max(1.0, $costM + ($costC * 1.5) + ($costD * 2.5));

            $marginalValue = $this->estimateBuildingMarginalValue($building, $planetService, $profile, $curLvl);
            if ($marginalValue <= 0.0) {
                continue;
            }

            $hasResources = $metalAvail >= $costM && $crystalAvail >= $costC && $deutAvail >= $costD;
            $withinBudget = !$enforceBudgetCap
                || ($costM <= $metalAvail * 0.50 && $costC <= $crystalAvail * 0.50 && $costD <= $deutAvail * 0.50);

            $candidates[] = [
                'building' => $building,
                'cost' => $cost,
                'cost_msu' => $costMsu,
                'roi' => ($marginalValue / $costMsu) * 1000.0,
                'has_resources' => $hasResources,
                'within_budget' => $withinBudget,
                'delta_energy' => $deltaEnergy,
            ];
        }

        usort($candidates, static fn (array $a, array $b): int => $b['roi'] <=> $a['roi']);

        return $candidates;
    }

    /**
     * Score a Lifeform tech per level based on normalized OGame unit scale, bot profile, and planet vs empire scope.
     */
    public function scoreTechForProfile(LifeformTechObject $tech, string $profile, int $planetCount = 1): float
    {
        $scopeMultiplier = $tech->bonus_scope === 'empire'
            ? max(1.0, min(6.0, $planetCount * 0.5))
            : 1.0;
        $bonusPerLevel = max(0.0, (float) $tech->bonus_per_level);
        if ($bonusPerLevel <= 0.0) {
            return 0.0;
        }

        // Normalize integer-unit bonuses (fields=+4, exp_slots=+1, class_bonus=+1.0) onto the same % utility scale.
        $normalizedBonus = match ($tech->bonus_type) {
            'planet_fields' => $bonusPerLevel * 0.01,
            'expedition_slots' => $bonusPerLevel * 0.08,
            'class_bonus' => $bonusPerLevel * 0.08,
            default => $bonusPerLevel,
        };

        $weight = match ($tech->bonus_type) {
            'all_production' => $profile === BotTurnService::PROFILE_MINER ? 12.0 : ($profile === BotTurnService::PROFILE_SCIENTIST ? 6.0 : 4.0),
            'all_mine_production' => $profile === BotTurnService::PROFILE_MINER ? 10.0 : 5.0,
            'metal_production', 'crystal_production', 'deuterium_production' => $profile === BotTurnService::PROFILE_MINER ? 8.0 : 3.5,
            'energy_production' => $profile === BotTurnService::PROFILE_MINER ? 2.6 : 1.5,
            'research_speed', 'tech_boost' => $profile === BotTurnService::PROFILE_SCIENTIST ? 4.5 : 2.0,
            'class_bonus' => $profile === BotTurnService::PROFILE_RAIDER ? 4.5 : 6.0,
            'weapon_power', 'shield_power', 'armor_power', 'fleet_speed', 'fuel_consumption',
            'debris_recovery', 'shipyard_speed' => $profile === BotTurnService::PROFILE_RAIDER ? 4.0 : 1.0,
            'light_fighter_boost', 'heavy_fighter_boost', 'cruiser_boost', 'battleship_boost',
            'bomber_boost', 'destroyer_boost', 'pathfinder_boost' => $profile === BotTurnService::PROFILE_RAIDER ? 3.0 : 0.4,
            'expedition_slots', 'expedition_finds', 'expedition_resources', 'expedition_dark_matter',
            'expedition_ships', 'expedition_all', 'expedition_boost', 'expedition_speed' => $profile === BotTurnService::PROFILE_SCIENTIST ? 5.0 : 0.8,
            'cargo_capacity', 'storage_capacity', 'planet_fields' => 1.2,
            'espionage_power', 'probe_speed' => $profile === BotTurnService::PROFILE_RAIDER ? 1.8 : 0.6,
            default => 1.0,
        };

        return $normalizedBonus * $weight * $scopeMultiplier;
    }

    /**
     * Find the highest-scoring discovered species technology for a given slot index (1..18).
     *
     * @param array<int, int> $discoveredSpecies
     * @return array{tech: LifeformTechObject, score: float}|null
     */
    public function selectBestCrossSpeciesTech(
        int $slotIndex,
        string $profile,
        array $discoveredSpecies,
        int $planetCount = 1,
    ): array|null {
        $bestTech = null;
        $bestScore = -1.0;

        foreach ($discoveredSpecies as $typeId) {
            $type = LifeformType::tryFrom((int) $typeId);
            if ($type === null || $type === LifeformType::NONE) {
                continue;
            }
            $tech = ObjectService::getLifeformTechObjectBySlot($type, $slotIndex);
            if ($tech === null) {
                continue;
            }
            $score = $this->scoreTechForProfile($tech, $profile, $planetCount);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestTech = $tech;
            }
        }

        if ($bestTech === null) {
            return null;
        }

        return [
            'tech' => $bestTech,
            'score' => $bestScore,
        ];
    }

    /**
     * Swap an unlocked tech slot using Galactic Artifacts when a discovered cross-species tech yields a clear upgrade.
     *
     * @param array<int, int> $discoveredSpecies
     * @param (callable(string): void)|null $logger
     */
    public function maybeSwapTechWithArtifacts(
        Planet $planet,
        User $user,
        int $slotIndex,
        string $profile,
        array $discoveredSpecies,
        int $planetCount = 1,
        callable|null $logger = null,
    ): bool {
        $threshold = LifeformService::TECH_SLOT_THRESHOLDS[$slotIndex] ?? null;
        if ($threshold === null) {
            return false;
        }
        $tierCost = self::ARTIFACT_COST_BY_TIER[(int) $threshold['tier']];
        if ((int) ($user->artifacts ?? 0) < $tierCost) {
            return false;
        }
        if (!$this->lifeformService->isSlotUnlocked($planet, $slotIndex)) {
            return false;
        }

        $info = $this->lifeformService->getTechSlotInfo($planet, $slotIndex);
        if ($info['tech_id'] === null) {
            return false;
        }

        $best = $this->selectBestCrossSpeciesTech($slotIndex, $profile, $discoveredSpecies, $planetCount);
        if ($best === null || $best['tech']->id === $info['tech_id']) {
            return false;
        }

        $currentTech = ObjectService::getObjectById($info['tech_id']);
        $currentScore = $currentTech instanceof LifeformTechObject
            ? $this->scoreTechForProfile($currentTech, $profile, $planetCount)
            : 0.0;

        if ($best['score'] < max(0.0001, $currentScore) * self::ARTIFACT_SWAP_MIN_GAIN_RATIO) {
            return false;
        }

        try {
            $this->lifeformService->swapTechWithArtifacts($planet, $slotIndex, $best['tech']->id);
            if ($logger) {
                $logger("   💠 [Artefacts FV] Slot {$slotIndex} optimisé -> {$best['tech']->title} (-{$tierCost} artefacts)");
            }
            $this->logBotEvent('BOT_ACTION_LIFEFORM_ARTIFACT_SWAP', [
                'planet_id' => $planet->id,
                'slot' => $slotIndex,
                'tech' => $best['tech']->machine_name,
                'cost' => $tierCost,
            ]);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Rank all unlocked tech slots 1..18 by marginal ROI / profile utility.
     *
     * @param array<int, bool>|null $unlockedSlotMap
     * @return array<int, array{
     *     slot_index: int,
     *     tech: LifeformTechObject,
     *     level: int,
     *     cost: Resources,
     *     cost_msu: float,
     *     roi: float,
     *     has_resources: bool,
     *     within_budget: bool,
     * }>
     */
    public function rankTechCandidatesByRoi(
        PlanetService $planetService,
        Planet $planet,
        PlanetLifeform $lifeform,
        User $user,
        string $profile,
        string $category = 'all',
        bool $enforceBudgetCap = true,
        array|null $unlockedSlotMap = null,
        int $planetCount = 1,
        bool $needsAmbassadorPriority = false,
    ): array {
        if ($lifeform->lifeform_type === LifeformType::NONE) {
            return [];
        }

        $slotMap = $unlockedSlotMap ?? $this->computePopulationUnlockTarget($planet, $lifeform)['unlocked_slot_map'];
        $xpMultiplier = 1.0 + ($this->lifeformService->getRaceLevel($user, $lifeform->lifeform_type) * 0.001);

        $metalAvail = (float) $planetService->metal()->get();
        $crystalAvail = (float) $planetService->crystal()->get();
        $deutAvail = (float) $planetService->deuterium()->get();
        $techsMap = $lifeform->techs ?? [];

        $candidates = [];
        for ($slotIndex = 1; $slotIndex <= 18; $slotIndex++) {
            if (empty($slotMap[$slotIndex])) {
                continue;
            }

            $slotData = $techsMap[$slotIndex] ?? null;
            $techId = is_array($slotData) && isset($slotData['tech_id']) ? (int) $slotData['tech_id'] : null;
            $level = is_array($slotData) ? (int) ($slotData['level'] ?? 0) : 0;

            $techObj = null;
            if ($techId !== null) {
                try {
                    $resolved = ObjectService::getObjectById($techId);
                    if ($resolved instanceof LifeformTechObject) {
                        $techObj = $resolved;
                    }
                } catch (Throwable) {
                    $techObj = null;
                }
            }
            $techObj ??= ObjectService::getLifeformTechObjectBySlot($lifeform->lifeform_type, $slotIndex);
            if (!$techObj instanceof LifeformTechObject) {
                continue;
            }

            if ($category === 'econ' && !$this->isEconTech($techObj)) {
                continue;
            }
            if ($category === 'fleet' && !$this->isFleetTech($techObj)) {
                continue;
            }

            $cost = $this->computeTechPriceForTarget($techObj, $level + 1);
            $costM = (float) $cost->metal->get();
            $costC = (float) $cost->crystal->get();
            $costD = (float) $cost->deuterium->get();
            $costMsu = max(1.0, $costM + ($costC * 1.5) + ($costD * 2.5));

            $roi = $this->estimateTechRoi($techObj, $planetService, $profile, $costMsu, $xpMultiplier, $planetCount);
            if ($slotIndex === 1 && $level === 0 && $needsAmbassadorPriority) {
                $roi = max($roi, 5000.0);
            }
            if ($roi <= 0.0) {
                continue;
            }

            $hasResources = $metalAvail >= $costM && $crystalAvail >= $costC && $deutAvail >= $costD;
            $isPrioritySlot1 = $slotIndex === 1 && $level === 0;
            $withinBudget = !$enforceBudgetCap
                || $isPrioritySlot1
                || ($costM <= $metalAvail * 0.40 && $costC <= $crystalAvail * 0.40 && $costD <= $deutAvail * 0.40);

            $candidates[] = [
                'slot_index' => $slotIndex,
                'tech' => $techObj,
                'level' => $level,
                'cost' => $cost,
                'cost_msu' => $costMsu,
                'roi' => $roi,
                'has_resources' => $hasResources,
                'within_budget' => $withinBudget,
            ];
        }

        usort($candidates, static fn (array $a, array $b): int => $b['roi'] <=> $a['roi']);

        return $candidates;
    }

    /**
     * Read-only Lifeforms state summary prepared for Phase 2 AI integration (0 SQL after preload).
     *
     * @return array{
     *     has_lifeform: bool,
     *     species: int,
     *     unlocked_slots: int,
     *     pop_unlock: array<string, mixed>,
     *     best_unlock_building: array{id: int, slot_index: int, cost: Resources, affordable: bool}|null,
     *     best_econ_building: array{id: int, slot_index: int, cost: Resources, roi: float, affordable: bool}|null,
     *     best_tech_econ: array{slot_index: int, tech_id: int, cost: Resources, roi: float, affordable: bool}|null,
     *     best_tech_fleet: array{slot_index: int, tech_id: int, cost: Resources, roi: float, affordable: bool}|null,
     *     bonuses: array<string, float>,
     *     combat_exp_bonus: float,
     *     best_lf_roi_vs_mine: float,
     * }
     */
    public function evaluateLifeformState(BotContext $context): array
    {
        $planetService = $context->planetService;
        if ($planetService->isMoon()) {
            return $this->emptyLifeformState();
        }

        $planet = $planetService->getPlanet();
        $user = $context->playerService->getUser();
        $this->bindUserRelation($planet, $user);

        $lifeform = $this->lifeformService->getLifeform($planet);
        if ($lifeform->lifeform_type === LifeformType::NONE) {
            return $this->emptyLifeformState();
        }

        $popUnlock = $this->computePopulationUnlockTarget($planet, $lifeform);
        $bestUnlock = null;
        if ($popUnlock['needs_unlock'] && $popUnlock['target_building_id'] !== null && $popUnlock['recommended_slot_index'] !== null) {
            $unlockObj = ObjectService::getObjectById((int) $popUnlock['target_building_id']);
            if ($unlockObj instanceof LifeformBuildingObject) {
                $deltaEnergy = $this->computeDeltaEnergyCost($planet, $unlockObj);
                if ($this->passesEnergyGuardWithDelta($planetService, $unlockObj, $deltaEnergy)) {
                    $uCost = $this->lifeformService->getBuildingPrice($planet, $unlockObj->id);
                    $bestUnlock = [
                        'id' => $unlockObj->id,
                        'slot_index' => $unlockObj->slot_index,
                        'cost' => $uCost,
                        'affordable' => $this->hasStockFor($planetService, $uCost),
                    ];
                }
            }
        }

        $rankedBuildings = $this->rankBuildingCandidatesByRoi($planetService, $planet, $lifeform, $context->profile, false);
        $bestEconBld = null;
        if ($rankedBuildings !== []) {
            $topB = $rankedBuildings[0];
            $bestEconBld = [
                'id' => $topB['building']->id,
                'slot_index' => $topB['building']->slot_index,
                'cost' => $topB['cost'],
                'roi' => $topB['roi'],
                'affordable' => $topB['has_resources'],
            ];
        }

        $planetCount = max(1, $context->playerService->planets->planetCount());
        $needsAmb = empty($lifeform->techs[1]['level']);

        $econTechs = $this->rankTechCandidatesByRoi(
            $planetService,
            $planet,
            $lifeform,
            $user,
            $context->profile,
            'econ',
            false,
            $popUnlock['unlocked_slot_map'],
            $planetCount,
            $needsAmb
        );
        $bestTechEcon = null;
        if ($econTechs !== []) {
            $topTe = $econTechs[0];
            $bestTechEcon = [
                'slot_index' => $topTe['slot_index'],
                'tech_id' => $topTe['tech']->id,
                'cost' => $topTe['cost'],
                'roi' => $topTe['roi'],
                'affordable' => $topTe['has_resources'],
            ];
        }

        $fleetTechs = $this->rankTechCandidatesByRoi(
            $planetService,
            $planet,
            $lifeform,
            $user,
            $context->profile,
            'fleet',
            false,
            $popUnlock['unlocked_slot_map'],
            $planetCount,
            $needsAmb
        );
        $bestTechFleet = null;
        if ($fleetTechs !== []) {
            $topTf = $fleetTechs[0];
            $bestTechFleet = [
                'slot_index' => $topTf['slot_index'],
                'tech_id' => $topTf['tech']->id,
                'cost' => $topTf['cost'],
                'roi' => $topTf['roi'],
                'affordable' => $topTf['has_resources'],
            ];
        }

        $bonuses = $this->lifeformService->getPlanetBonuses($planet);
        $xpMultiplier = 1.0 + ($this->lifeformService->getRaceLevel($user, $lifeform->lifeform_type) * 0.001);
        $combatExpBonus = (float) ($bonuses['expedition_boost'] ?? 0.0)
            + (float) ($bonuses['debris_recovery'] ?? 0.0)
            + (float) ($bonuses['shipyard_speed'] ?? 0.0);
        foreach (($lifeform->techs ?? []) as $slotData) {
            if (!is_array($slotData)) {
                continue;
            }
            $techId = isset($slotData['tech_id']) ? (int) $slotData['tech_id'] : null;
            $lvl = (int) ($slotData['level'] ?? 0);
            if ($techId === null || $lvl <= 0) {
                continue;
            }
            try {
                $techObj = ObjectService::getObjectById($techId);
            } catch (Throwable) {
                continue;
            }
            if (!$techObj instanceof LifeformTechObject || $techObj->bonus_scope !== 'empire') {
                continue;
            }
            if (!in_array($techObj->bonus_type, self::FLEET_BONUS_TYPES, true)) {
                continue;
            }
            $perLvl = in_array($techObj->bonus_type, ['expedition_slots', 'class_bonus'], true)
                ? ($techObj->bonus_per_level * 0.08)
                : ($techObj->bonus_per_level * $xpMultiplier);
            $combatExpBonus += max(0.0, $perLvl * $lvl);
        }

        $bestLfRoi = max(
            $bestEconBld['roi'] ?? 0.0,
            $bestTechEcon['roi'] ?? 0.0,
            $bestTechFleet['roi'] ?? 0.0
        );
        $bestMineRoi = $this->estimateBestMineRoi($planetService, $planet);
        $roiRatio = $bestMineRoi > 0.0 ? min(5.0, $bestLfRoi / $bestMineRoi) : ($bestLfRoi > 0.0 ? 1.0 : 0.0);

        return [
            'has_lifeform' => true,
            'species' => $lifeform->lifeform_type->value,
            'unlocked_slots' => $popUnlock['unlocked_slots'],
            'pop_unlock' => $popUnlock,
            'best_unlock_building' => $bestUnlock,
            'best_econ_building' => $bestEconBld,
            'best_tech_econ' => $bestTechEcon,
            'best_tech_fleet' => $bestTechFleet,
            'bonuses' => $bonuses,
            'combat_exp_bonus' => $combatExpBonus,
            'best_lf_roi_vs_mine' => $roiRatio,
        ];
    }

    /**
     * Execute one high-level Lifeforms macro action (Phase 2 hook: unlock_pop|econ_building|tech_econ|tech_fleet).
     *
     * @param (callable(string): void)|null $logger
     */
    public function executeMacroAction(
        PlayerService $playerService,
        PlanetService $planetService,
        string $macroAction,
        string $profile,
        callable|null $logger = null,
    ): bool {
        if ($planetService->isMoon()) {
            return false;
        }

        $planet = $planetService->getPlanet();
        $user = $playerService->getUser();
        $this->bindUserRelation($planet, $user);
        $lifeform = $this->lifeformService->getLifeform($planet);
        if ($lifeform->lifeform_type === LifeformType::NONE) {
            return false;
        }

        if ($macroAction === 'unlock_pop') {
            $popUnlock = $this->computePopulationUnlockTarget($planet, $lifeform);
            if (!$popUnlock['needs_unlock'] || $popUnlock['target_building_id'] === null) {
                return false;
            }
            $obj = ObjectService::getObjectById((int) $popUnlock['target_building_id']);
            if (!$obj instanceof LifeformBuildingObject) {
                return false;
            }

            return $this->attemptBuildingUpgrade($planetService, $planet, $user, $lifeform, $obj, false, $logger);
        }

        if ($macroAction === 'econ_building') {
            $ranked = $this->rankBuildingCandidatesByRoi($planetService, $planet, $lifeform, $profile, false);
            foreach ($ranked as $candidate) {
                if ($candidate['has_resources']) {
                    return $this->attemptBuildingUpgrade(
                        $planetService,
                        $planet,
                        $user,
                        $lifeform,
                        $candidate['building'],
                        false,
                        $logger
                    );
                }
            }

            return false;
        }

        $category = match ($macroAction) {
            'tech_econ' => 'econ',
            'tech_fleet' => 'fleet',
            default => 'all',
        };
        $popUnlock = $this->computePopulationUnlockTarget($planet, $lifeform);
        $planetCount = max(1, $playerService->planets->planetCount());
        $rankedTechs = $this->rankTechCandidatesByRoi(
            $planetService,
            $planet,
            $lifeform,
            $user,
            $profile,
            $category,
            false,
            $popUnlock['unlocked_slot_map'],
            $planetCount,
            $this->computePlayerMissingAmbassador($playerService, $user)
        );
        foreach ($rankedTechs as $candidate) {
            if ($candidate['has_resources']) {
                return $this->attemptTechUpgrade($planetService, $planet, $user, $lifeform, $candidate['slot_index'], $logger);
            }
        }

        return false;
    }

    /**
     * Full per-planet Lifeforms progression turn replacing BotTurnService::processBotLifeforms().
     *
     * @param (callable(string): void)|null $logger
     */
    public function processPlanetLifeforms(
        PlayerService $playerService,
        PlanetService $planetService,
        string $profile,
        bool $shouldSaveResources = false,
        callable|null $logger = null,
        int &$turnActions = 0,
        int $maxActionsPerTurn = 15,
        float|null $turnDeadline = null,
        bool $autonomousAiHandledUpgrades = false,
    ): void {
        $planet = $planetService->getPlanet();
        $user = $playerService->getUser();

        $lifeform = $this->ensureSpeciesSelection($planet, $user, $profile, $planetService->getPlanetName(), $logger);

        if ($lifeform->lifeform_type === LifeformType::NONE) {
            return;
        }

        // In autonomous v10/v11 mode, the neural network handles building/tech upgrades directly via actions 48..51;
        // keep only opportunistic artifact swaps and galactic lifeform discoveries here.
        if ($autonomousAiHandledUpgrades) {
            $discovered = $this->lifeformService->getDiscoveredSpecies($user);
            $planetCount = max(1, $playerService->planets->planetCount());
            if ((int) ($user->artifacts ?? 0) >= 200 && count($discovered) > 1) {
                for ($slot = 1; $slot <= 18; $slot++) {
                    if ($this->maybeSwapTechWithArtifacts($planet, $user, $slot, $profile, $discovered, $planetCount, $logger)) {
                        break;
                    }
                }
            }
            if (!$shouldSaveResources) {
                $this->processDiscoveries($planetService, $planet, $user, $logger);
            }

            return;
        }

        // Protect saving decisions made by AI so LF upgrades never siphon mine/Astro stockpiles.
        if ($shouldSaveResources) {
            return;
        }

        $maxLfUpgrades = max(1, (int) config('bots.max_lifeform_upgrades_per_planet', 1));

        // 1. Buildings: prioritize unlocking the next tech tier pop threshold, then best ROI econ building.
        for ($lfPass = 0; $lfPass < $maxLfUpgrades && $turnActions < $maxActionsPerTurn; $lfPass++) {
            if ($turnDeadline !== null && microtime(true) >= $turnDeadline) {
                break;
            }

            $lifeform = $this->lifeformService->getLifeform($planet);
            $popUnlock = $this->computePopulationUnlockTarget($planet, $lifeform);
            $upgraded = false;

            if ($popUnlock['needs_unlock'] && $popUnlock['target_building_id'] !== null) {
                $unlockObj = ObjectService::getObjectById((int) $popUnlock['target_building_id']);
                if (
                    $unlockObj instanceof LifeformBuildingObject
                    && $this->attemptBuildingUpgrade($planetService, $planet, $user, $lifeform, $unlockObj, true, $logger)
                ) {
                    $turnActions++;
                    $upgraded = true;
                }
            }

            if (!$upgraded) {
                $rankedBuildings = $this->rankBuildingCandidatesByRoi($planetService, $planet, $lifeform, $profile, true);
                foreach ($rankedBuildings as $candidate) {
                    if ($candidate['has_resources'] && $candidate['within_budget']) {
                        $executed = $this->executeBuildingUpgrade(
                            $planetService,
                            $planet,
                            $user,
                            $lifeform->lifeform_type,
                            $candidate['building'],
                            $candidate['cost'],
                            $logger
                        );
                        if ($executed) {
                            $turnActions++;
                            $upgraded = true;
                            break;
                        }
                    }
                }
            }

            if (!$upgraded) {
                break;
            }
        }

        // 2. Opportunistic cross-species artifact swap (max 1 per planet turn) + ROI-ordered tech upgrades.
        $discovered = $this->lifeformService->getDiscoveredSpecies($user);
        $planetCount = max(1, $playerService->planets->planetCount());
        if ((int) ($user->artifacts ?? 0) >= 200 && count($discovered) > 1) {
            for ($slot = 1; $slot <= 18; $slot++) {
                if ($this->maybeSwapTechWithArtifacts($planet, $user, $slot, $profile, $discovered, $planetCount, $logger)) {
                    break;
                }
            }
        }

        $lifeform = $this->lifeformService->getLifeform($planet);
        $popUnlock = $this->computePopulationUnlockTarget($planet, $lifeform);
        $needsAmbassador = $this->computePlayerMissingAmbassador($playerService, $user);
        $rankedTechs = $this->rankTechCandidatesByRoi(
            $planetService,
            $planet,
            $lifeform,
            $user,
            $profile,
            'all',
            true,
            $popUnlock['unlocked_slot_map'],
            $planetCount,
            $needsAmbassador
        );

        $lfTechUpgrades = 0;
        foreach ($rankedTechs as $candidate) {
            if ($lfTechUpgrades >= $maxLfUpgrades || $turnActions >= $maxActionsPerTurn) {
                break;
            }
            if ($turnDeadline !== null && microtime(true) >= $turnDeadline) {
                break;
            }
            if ($candidate['has_resources'] && $candidate['within_budget']) {
                if ($this->attemptTechUpgrade($planetService, $planet, $user, $lifeform, $candidate['slot_index'], $logger)) {
                    $turnActions++;
                    $lfTechUpgrades++;
                }
            }
        }

        // 3. Discover new lifeforms & artifacts once Intergalactic Envoys (slot 1) is unlocked.
        $this->processDiscoveries($planetService, $planet, $user, $logger);
    }

    /**
     * @param (callable(string): void)|null $logger
     */
    private function attemptBuildingUpgrade(
        PlanetService $planetService,
        Planet $planet,
        User $user,
        PlanetLifeform $lifeform,
        LifeformBuildingObject $building,
        bool $enforceBudgetCap,
        callable|null $logger = null,
    ): bool {
        $byMachine = $this->getBuildingsByMachineName($lifeform->lifeform_type);
        $buildingsMap = $lifeform->buildings ?? [];
        if (!$this->areBuildingRequirementsMet($building, $buildingsMap, $byMachine)) {
            return false;
        }

        $deltaEnergy = $this->computeDeltaEnergyCost($planet, $building);
        if (!$this->passesEnergyGuardWithDelta($planetService, $building, $deltaEnergy)) {
            return false;
        }

        $cost = $this->lifeformService->getBuildingPrice($planet, $building->id);
        if (!$this->hasStockFor($planetService, $cost)) {
            return false;
        }

        if ($enforceBudgetCap) {
            if (
                (float) $cost->metal->get() > (float) $planetService->metal()->get() * 0.50
                || (float) $cost->crystal->get() > (float) $planetService->crystal()->get() * 0.50
                || (float) $cost->deuterium->get() > (float) $planetService->deuterium()->get() * 0.50
            ) {
                return false;
            }
        }

        return $this->executeBuildingUpgrade($planetService, $planet, $user, $lifeform->lifeform_type, $building, $cost, $logger);
    }

    /**
     * @param (callable(string): void)|null $logger
     */
    private function executeBuildingUpgrade(
        PlanetService $planetService,
        Planet $planet,
        User $user,
        LifeformType $species,
        LifeformBuildingObject $building,
        Resources $cost,
        callable|null $logger = null,
    ): bool {
        try {
            $planetService->deductResources($cost);
            $this->lifeformService->upgradeBuilding($planet, $building->id);
            $xpGained = max(1, (int) floor($cost->sum() / 100));
            $this->lifeformService->addRaceXp($user, $species, $xpGained);

            if ($logger) {
                $newLevel = $this->lifeformService->getBuildingLevel($planet, $building->id);
                $logger("   🧬 [Forme de vie] Construction {$building->title} (Slot {$building->slot_index}) -> Niv. {$newLevel} (+{$xpGained} XP)");
            }

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param (callable(string): void)|null $logger
     */
    private function attemptTechUpgrade(
        PlanetService $planetService,
        Planet $planet,
        User $user,
        PlanetLifeform $lifeform,
        int $slotIndex,
        callable|null $logger = null,
    ): bool {
        if (!$this->lifeformService->isSlotUnlocked($planet, $slotIndex)) {
            return false;
        }

        $info = $this->lifeformService->getTechSlotInfo($planet, $slotIndex);
        if ($info['tech_id'] === null) {
            $nativeTech = ObjectService::getLifeformTechObjectBySlot($lifeform->lifeform_type, $slotIndex);
            if ($nativeTech !== null) {
                $this->lifeformService->selectTechForSlot($planet, $slotIndex, $nativeTech->id);
                $info = $this->lifeformService->getTechSlotInfo($planet, $slotIndex);
            }
        }
        if ($info['tech_id'] === null) {
            return false;
        }

        $techPrice = $this->lifeformService->getTechPrice($planet, $slotIndex);
        if (!$this->hasStockFor($planetService, $techPrice)) {
            return false;
        }

        try {
            $planetService->deductResources($techPrice);
            $this->lifeformService->upgradeTech($planet, $slotIndex);

            $xpGain = max(1, (int) floor($techPrice->sum() / 100));
            $this->lifeformService->addRaceXp($user, $lifeform->lifeform_type, $xpGain);

            $updatedInfo = $this->lifeformService->getTechSlotInfo($planet, $slotIndex);
            $techObj = ObjectService::getObjectById($info['tech_id']);
            if ($logger) {
                $logger("   🔬 [Technologie FV] Recherche {$techObj->title} (Slot {$slotIndex}) -> Niv. {$updatedInfo['level']}");
            }
            $this->logBotEvent('BOT_ACTION_LIFEFORM_TECH', [
                'bot' => $user->username,
                'planet' => $planetService->getPlanetName(),
                'slot' => $slotIndex,
                'tech' => $techObj->title,
                'level' => $updatedInfo['level'],
            ]);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param (callable(string): void)|null $logger
     */
    private function processDiscoveries(
        PlanetService $planetService,
        Planet $planet,
        User $user,
        callable|null $logger = null,
    ): void {
        if (
            (float) $planetService->deuterium()->get() < 5000.0
            || $this->lifeformService->getDiscoveryCountToday($user) >= 50
            || !$this->lifeformService->hasAmbassadorTech($user)
        ) {
            return;
        }

        $discoveryCost = new Resources(5000, 1000, 500, 0);
        for ($attempt = 0; $attempt < 2; $attempt++) {
            if (!$planetService->hasResources($discoveryCost) || $this->lifeformService->getDiscoveryCountToday($user) >= 50) {
                break;
            }

            $target = null;
            for ($t = 0; $t < 5; $t++) {
                $candidateTarget = new Coordinate(rand(1, 9), rand(1, 499), rand(1, 15));
                $check = $this->lifeformService->canDiscover($user, $candidateTarget);
                if ($check['can']) {
                    $target = $candidateTarget;
                    break;
                }
            }

            if ($target === null) {
                continue;
            }

            try {
                $result = $this->lifeformService->executeDiscovery($planet, $target);
                $planetService->reloadPlanet();
                if ($logger) {
                    $logger("   🛰️ [Exploration LF] Cible {$target->asString()} : {$result['message']}");
                }
                $this->logBotEvent('BOT_ACTION_LIFEFORM_DISCOVERY', [
                    'bot' => $user->username,
                    'planet' => $planetService->getPlanetName(),
                    'target' => $target->asString(),
                    'result' => $result['result_type'],
                    'message' => $result['message'],
                ]);
            } catch (Throwable) {
                break;
            }
        }
    }

    /**
     * @return array{0: bool, 1: string, 2: int|null}
     */
    private function resolveT1Bottleneck(
        LifeformType $type,
        int $targetPop,
        int $livingSpace,
        int $sustainablePop,
        int $foodProdHour,
        int $lvlHousing1,
    ): array {
        if ($type !== LifeformType::MECHAS && ($foodProdHour === 0 || $sustainablePop < $targetPop)) {
            if ($livingSpace < $targetPop && $livingSpace <= $sustainablePop) {
                return [true, 'housing', $lvlHousing1 >= 21 ? 9 : 1];
            }

            return [true, 'food', 2];
        }

        if ($livingSpace < $targetPop) {
            return [true, 'housing', $lvlHousing1 >= 21 ? 9 : 1];
        }

        return [false, 'none', null];
    }

    private function resolveBuildingWithPrerequisite(
        PlanetLifeform $lifeform,
        LifeformType $type,
        int $targetSlot,
        int $depth = 0,
    ): LifeformBuildingObject|null {
        if ($depth > 4) {
            return null;
        }

        $bySlot = $this->getBuildingsBySlot($type);
        $byMachine = $this->getBuildingsByMachineName($type);
        $buildingsMap = $lifeform->buildings ?? [];
        $targetObj = $bySlot[$targetSlot] ?? null;
        if ($targetObj === null) {
            return null;
        }

        foreach ($targetObj->requirements as $req) {
            $reqObj = $byMachine[$req->object_machine_name] ?? null;
            if ($reqObj === null) {
                return null;
            }
            $curLvl = (int) ($buildingsMap[$reqObj->id] ?? 0);
            if ($curLvl < (int) $req->level) {
                return $this->resolveBuildingWithPrerequisite($lifeform, $type, $reqObj->slot_index, $depth + 1);
            }
        }

        return $targetObj;
    }

    /**
     * @param array<int, int> $buildingsMap
     * @param array<string, LifeformBuildingObject> $byMachine
     */
    private function areBuildingRequirementsMet(
        LifeformBuildingObject $building,
        array $buildingsMap,
        array $byMachine,
    ): bool {
        foreach ($building->requirements as $req) {
            $reqObj = $byMachine[$req->object_machine_name] ?? null;
            if ($reqObj === null || ((int) ($buildingsMap[$reqObj->id] ?? 0)) < (int) $req->level) {
                return false;
            }
        }

        return true;
    }

    private function computeDeltaEnergyCost(Planet $planet, LifeformBuildingObject $building): int
    {
        return max(
            0,
            $this->lifeformService->getBuildingEnergyCost($planet, $building->id)
            - $this->lifeformService->getBuildingCurrentEnergyCost($planet, $building->id)
        );
    }

    private function passesEnergyGuardWithDelta(
        PlanetService $planetService,
        LifeformBuildingObject $building,
        int $deltaEnergy,
    ): bool {
        if ($deltaEnergy <= 0 || in_array($building->bonus_type, self::ENERGY_EXEMPT_BONUS_TYPES, true)) {
            return true;
        }

        $netEnergy = (float) $planetService->energy()->get();

        return $netEnergy >= 0.0 && $netEnergy >= (float) $deltaEnergy;
    }

    private function estimateBuildingMarginalValue(
        LifeformBuildingObject $building,
        PlanetService $planetService,
        string $profile,
        int $currentLevel,
    ): float {
        $metalH = max(50.0, (float) $planetService->getMetalProductionPerHour());
        $crystalH = max(30.0, (float) $planetService->getCrystalProductionPerHour());
        $deutH = max(10.0, (float) $planetService->getDeuteriumProductionPerHour());
        $totalMsuH = max(300.0, $metalH + ($crystalH * 1.5) + ($deutH * 2.5));
        $perLvl = max(0.005, (float) $building->bonus_per_level);

        return match ($building->bonus_type) {
            'metal_production' => $metalH * $perLvl,
            'crystal_production' => $crystalH * 1.5 * $perLvl,
            'deuterium_production' => $deutH * 2.5 * $perLvl,
            'all_mine_production', 'all_production' => $totalMsuH * $perLvl,
            'energy_production', 'energy_boost', 'energy_reduction' => ((float) $planetService->energy()->get() < 200.0 ? $totalMsuH * 0.025 : $totalMsuH * 0.006),
            'research_slot' => $currentLevel < 8 ? $totalMsuH * 0.012 : $totalMsuH * 0.004,
            'tech_boost', 'research_cost_reduction' => $totalMsuH * ($profile === BotTurnService::PROFILE_SCIENTIST ? 0.015 : 0.007),
            'shipyard_speed', 'fleet_speed', 'fuel_reduction', 'shield_boost', 'defense_armor', 'planetary_shield' => $totalMsuH * ($profile === BotTurnService::PROFILE_RAIDER ? 0.014 : 0.005),
            'expedition_boost', 'expedition_speed', 'spy_boost' => $totalMsuH * ($profile === BotTurnService::PROFILE_SCIENTIST ? 0.016 : 0.006),
            'storage_capacity' => $totalMsuH * 0.004,
            default => 0.0,
        };
    }

    private function estimateTechRoi(
        LifeformTechObject $tech,
        PlanetService $planetService,
        string $profile,
        float $costMsu,
        float $xpMultiplier,
        int $planetCount,
    ): float {
        $metalH = max(50.0, (float) $planetService->getMetalProductionPerHour());
        $crystalH = max(30.0, (float) $planetService->getCrystalProductionPerHour());
        $deutH = max(10.0, (float) $planetService->getDeuteriumProductionPerHour());
        $totalMsuH = max(300.0, $metalH + ($crystalH * 1.5) + ($deutH * 2.5));
        $effectiveBonus = max(0.0, (float) $tech->bonus_per_level) * $xpMultiplier;

        $gain = match ($tech->bonus_type) {
            'metal_production' => $metalH * $effectiveBonus,
            'crystal_production' => $crystalH * 1.5 * $effectiveBonus,
            'deuterium_production' => $deutH * 2.5 * $effectiveBonus,
            'all_mine_production', 'all_production' => $totalMsuH * $effectiveBonus,
            'energy_production' => ((float) $planetService->energy()->get() < 200.0 ? $totalMsuH * 0.04 : $totalMsuH * 0.005),
            default => $totalMsuH * 0.015 * $this->scoreTechForProfile($tech, $profile, $planetCount),
        };

        return ($gain / max(1.0, $costMsu)) * 1000.0;
    }

    private function computeTechPriceForTarget(LifeformTechObject $tech, int $targetLevel): Resources
    {
        $factor = $tech->price->factor;
        $multiplier = ($factor ** max(0, $targetLevel - 1)) * $targetLevel;

        return new Resources(
            (int) floor($tech->price->resources->metal->get() * $multiplier),
            (int) floor($tech->price->resources->crystal->get() * $multiplier),
            (int) floor($tech->price->resources->deuterium->get() * $multiplier),
            0
        );
    }

    private function isEconTech(LifeformTechObject $tech): bool
    {
        return in_array($tech->bonus_type, self::ECON_BONUS_TYPES, true);
    }

    private function isFleetTech(LifeformTechObject $tech): bool
    {
        return in_array($tech->bonus_type, self::FLEET_BONUS_TYPES, true) || !$this->isEconTech($tech);
    }

    private function countInvestedLevels(PlanetLifeform $lifeform): int
    {
        $total = 0;
        foreach (($lifeform->buildings ?? []) as $lvl) {
            $total += (int) $lvl;
        }
        foreach (($lifeform->techs ?? []) as $slotData) {
            if (is_array($slotData)) {
                $total += (int) ($slotData['level'] ?? 0);
            }
        }

        return $total;
    }

    private function computePlayerMissingAmbassador(PlayerService $playerService, User $user): bool
    {
        foreach ($playerService->planets->allPlanets() as $planetService) {
            $pl = $planetService->getPlanet();
            $this->bindUserRelation($pl, $user);
            $lf = $this->lifeformService->getLifeform($pl);
            if ($lf->lifeform_type !== LifeformType::NONE && (int) ($lf->techs[1]['level'] ?? 0) >= 1) {
                return false;
            }
        }

        return true;
    }

    private function estimateBestMineRoi(PlanetService $planetService, Planet $planet): float
    {
        $best = 0.0;
        foreach (['metal_mine', 'crystal_mine', 'deuterium_synthesizer'] as $mine) {
            $lvl = (int) ($planet->{$mine} ?? 0);
            $price = ObjectService::getObjectRawPrice($mine, $lvl + 1);
            $costMsu = max(
                1.0,
                (float) $price->metal->get()
                + ((float) $price->crystal->get() * 1.5)
                + ((float) $price->deuterium->get() * 2.5)
            );
            $curProd = match ($mine) {
                'metal_mine' => (float) $planetService->getMetalProductionPerHour(),
                'crystal_mine' => (float) $planetService->getCrystalProductionPerHour() * 1.5,
                default => (float) $planetService->getDeuteriumProductionPerHour() * 2.5,
            };
            // Approximate +11% marginal gain per mine level over cost in MSU/h.
            $best = max($best, (($curProd * 0.11) / $costMsu) * 1000.0);
        }

        return $best;
    }

    private function hasStockFor(PlanetService $planetService, Resources $cost): bool
    {
        return (float) $planetService->metal()->get() >= (float) $cost->metal->get()
            && (float) $planetService->crystal()->get() >= (float) $cost->crystal->get()
            && (float) $planetService->deuterium()->get() >= (float) $cost->deuterium->get();
    }

    private function bindUserRelation(Planet $planet, User $user): void
    {
        if (!$planet->relationLoaded('user')) {
            $planet->setRelation('user', $user);
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function logBotEvent(string $eventType, array $data): void
    {
        $json = json_encode(array_merge([
            'timestamp' => Date::now()->format('Y-m-d H:i:s'),
            'event' => $eventType,
        ], $data));
        if ($json !== false) {
            Log::channel('bots')->info($json);
        }
    }

    /**
     * @return array<int, LifeformBuildingObject>
     */
    private function getBuildingsBySlot(LifeformType $type): array
    {
        $map = [];
        foreach (ObjectService::getLifeformBuildingObjectsByType($type) as $building) {
            $map[$building->slot_index] = $building;
        }

        return $map;
    }

    /**
     * @return array<string, LifeformBuildingObject>
     */
    private function getBuildingsByMachineName(LifeformType $type): array
    {
        $map = [];
        foreach (ObjectService::getLifeformBuildingObjectsByType($type) as $building) {
            $map[$building->machine_name] = $building;
        }

        return $map;
    }

    /**
     * @return array{
     *     has_lifeform: bool,
     *     species: int,
     *     unlocked_slots: int,
     *     pop_unlock: array<string, mixed>,
     *     best_unlock_building: null,
     *     best_econ_building: null,
     *     best_tech_econ: null,
     *     best_tech_fleet: null,
     *     bonuses: array<string, float>,
     *     combat_exp_bonus: float,
     *     best_lf_roi_vs_mine: float,
     * }
     */
    private function emptyLifeformState(): array
    {
        return [
            'has_lifeform' => false,
            'species' => LifeformType::NONE->value,
            'unlocked_slots' => 0,
            'pop_unlock' => [
                'needs_unlock' => false,
                'bottleneck' => 'none',
                'recommended_slot_index' => null,
                'target_building_id' => null,
                'unlocked_slots' => 0,
                'next_locked_slot' => null,
                'unlocked_slot_map' => array_fill(1, 18, false),
                'demographics' => [],
            ],
            'best_unlock_building' => null,
            'best_econ_building' => null,
            'best_tech_econ' => null,
            'best_tech_fleet' => null,
            'bonuses' => [],
            'combat_exp_bonus' => 0.0,
            'best_lf_roi_vs_mine' => 0.0,
        ];
    }
}

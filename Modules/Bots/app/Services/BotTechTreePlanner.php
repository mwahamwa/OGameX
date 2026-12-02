<?php

namespace Modules\Bots\Services;

use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\GameObjects\Models\Fields\GameObjectRequirement;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;

/**
 * Service orchestrating goal-oriented, reactive technology tree planning for bots.
 * Resolves recursive dependencies to reach strategic milestones.
 */
class BotTechTreePlanner
{
    public function __construct()
    {
    }

    /**
     * Get strategic milestones for a bot based on its profile and sub-type.
     *
     * @param string $profile
     * @param string $subType
     * @return array<int, array{target: string, type: string, priority: float, max_level?: int, reason: string}>
     */
    public function getProfileMilestones(string $profile, string $subType = 'EQUILIBRE'): array
    {
        return match ($profile) {
            BotTurnService::PROFILE_RAIDER => match ($subType) {
                BotTurnService::SUBTYPE_OFFENSIVE => [
                    ['target' => 'small_cargo', 'type' => 'unit', 'priority' => 310.0, 'reason' => 'OFFENSIVE_RAIDER_SMALL_CARGO'],
                    ['target' => 'cruiser', 'type' => 'unit', 'priority' => 300.0, 'reason' => 'OFFENSIVE_RAIDER_CRUISER'],
                    ['target' => 'battle_ship', 'type' => 'unit', 'priority' => 290.0, 'reason' => 'OFFENSIVE_RAIDER_BATTLESHIP'],
                    ['target' => 'battlecruiser', 'type' => 'unit', 'priority' => 280.0, 'reason' => 'OFFENSIVE_RAIDER_BATTLECRUISER'],
                    ['target' => 'bomber', 'type' => 'unit', 'priority' => 275.0, 'reason' => 'OFFENSIVE_RAIDER_BOMBER'],
                    ['target' => 'destroyer', 'type' => 'unit', 'priority' => 270.0, 'reason' => 'OFFENSIVE_RAIDER_DESTROYER'],
                    ['target' => 'reaper', 'type' => 'unit', 'priority' => 265.0, 'reason' => 'OFFENSIVE_RAIDER_REAPER'],
                    ['target' => 'weapon_technology', 'type' => 'research', 'priority' => 260.0, 'max_level' => 15, 'reason' => 'OFFENSIVE_RAIDER_WEAPONS'],
                    ['target' => 'hyperspace_drive', 'type' => 'research', 'priority' => 250.0, 'max_level' => 12, 'reason' => 'OFFENSIVE_RAIDER_HYPER_DRIVE'],
                    ['target' => 'nano_factory', 'type' => 'building', 'priority' => 240.0, 'reason' => 'OFFENSIVE_RAIDER_NANO'],
                    ['target' => 'recycler', 'type' => 'unit', 'priority' => 230.0, 'reason' => 'OFFENSIVE_RAIDER_RECYCLER'],
                    ['target' => 'large_cargo', 'type' => 'unit', 'priority' => 220.0, 'reason' => 'OFFENSIVE_RAIDER_LARGE_CARGO'],
                    ['target' => 'deathstar', 'type' => 'unit', 'priority' => 210.0, 'reason' => 'OFFENSIVE_RAIDER_DEATHSTAR'],
                ],
                BotTurnService::SUBTYPE_DEFENSIVE => [
                    ['target' => 'small_cargo', 'type' => 'unit', 'priority' => 300.0, 'reason' => 'DEFENSIVE_RAIDER_SMALL_CARGO'],
                    ['target' => 'large_cargo', 'type' => 'unit', 'priority' => 290.0, 'reason' => 'DEFENSIVE_RAIDER_LARGE_CARGO'],
                    ['target' => 'recycler', 'type' => 'unit', 'priority' => 280.0, 'reason' => 'DEFENSIVE_RAIDER_RECYCLER'],
                    ['target' => 'shielding_technology', 'type' => 'research', 'priority' => 270.0, 'max_level' => 15, 'reason' => 'DEFENSIVE_RAIDER_SHIELD'],
                    ['target' => 'armor_technology', 'type' => 'research', 'priority' => 260.0, 'max_level' => 15, 'reason' => 'DEFENSIVE_RAIDER_ARMOR'],
                    ['target' => 'plasma_turret', 'type' => 'unit', 'priority' => 255.0, 'reason' => 'DEFENSIVE_RAIDER_PLASMA_TURRET'],
                    ['target' => 'cruiser', 'type' => 'unit', 'priority' => 250.0, 'reason' => 'DEFENSIVE_RAIDER_CRUISER'],
                    ['target' => 'battle_ship', 'type' => 'unit', 'priority' => 230.0, 'reason' => 'DEFENSIVE_RAIDER_BATTLESHIP'],
                    ['target' => 'reaper', 'type' => 'unit', 'priority' => 225.0, 'reason' => 'DEFENSIVE_RAIDER_REAPER'],
                    ['target' => 'nano_factory', 'type' => 'building', 'priority' => 220.0, 'reason' => 'DEFENSIVE_RAIDER_NANO'],
                ],
                default => [ // EQUILIBRE
                    ['target' => 'small_cargo', 'type' => 'unit', 'priority' => 300.0, 'reason' => 'RAIDER_UNLOCK_SMALL_CARGO'],
                    ['target' => 'large_cargo', 'type' => 'unit', 'priority' => 280.0, 'reason' => 'RAIDER_UNLOCK_LARGE_CARGO'],
                    ['target' => 'recycler', 'type' => 'unit', 'priority' => 270.0, 'reason' => 'RAIDER_UNLOCK_RECYCLER'],
                    ['target' => 'cruiser', 'type' => 'unit', 'priority' => 260.0, 'reason' => 'RAIDER_UNLOCK_CRUISER'],
                    ['target' => 'battle_ship', 'type' => 'unit', 'priority' => 240.0, 'reason' => 'RAIDER_UNLOCK_BATTLESHIP'],
                    ['target' => 'battlecruiser', 'type' => 'unit', 'priority' => 230.0, 'reason' => 'RAIDER_UNLOCK_BATTLECRUISER'],
                    ['target' => 'reaper', 'type' => 'unit', 'priority' => 225.0, 'reason' => 'RAIDER_UNLOCK_REAPER'],
                    ['target' => 'nano_factory', 'type' => 'building', 'priority' => 220.0, 'reason' => 'RAIDER_UNLOCK_NANO_FACTORY'],
                    ['target' => 'astrophysics', 'type' => 'research', 'priority' => 210.0, 'max_level' => 12, 'reason' => 'RAIDER_ASTRO_EXPANSION'],
                    ['target' => 'destroyer', 'type' => 'unit', 'priority' => 200.0, 'reason' => 'RAIDER_UNLOCK_DESTROYER'],
                ],
            },
            BotTurnService::PROFILE_SCIENTIST => match ($subType) {
                BotTurnService::SUBTYPE_OFFENSIVE => [
                    ['target' => 'small_cargo', 'type' => 'unit', 'priority' => 300.0, 'reason' => 'OFFENSIVE_SCIENTIST_CARGO'],
                    ['target' => 'pathfinder', 'type' => 'unit', 'priority' => 298.0, 'reason' => 'OFFENSIVE_SCIENTIST_PATHFINDER'],
                    ['target' => 'weapon_technology', 'type' => 'research', 'priority' => 295.0, 'max_level' => 15, 'reason' => 'OFFENSIVE_SCIENTIST_WEAPONS'],
                    ['target' => 'plasma_technology', 'type' => 'research', 'priority' => 290.0, 'max_level' => 15, 'reason' => 'OFFENSIVE_SCIENTIST_PLASMA'],
                    ['target' => 'astrophysics', 'type' => 'research', 'priority' => 280.0, 'max_level' => 15, 'reason' => 'OFFENSIVE_SCIENTIST_ASTRO'],
                    ['target' => 'battlecruiser', 'type' => 'unit', 'priority' => 270.0, 'reason' => 'OFFENSIVE_SCIENTIST_BATTLECRUISER'],
                    ['target' => 'reaper', 'type' => 'unit', 'priority' => 265.0, 'reason' => 'OFFENSIVE_SCIENTIST_REAPER'],
                    ['target' => 'hyperspace_technology', 'type' => 'research', 'priority' => 260.0, 'max_level' => 12, 'reason' => 'OFFENSIVE_SCIENTIST_HYPER'],
                    ['target' => 'nano_factory', 'type' => 'building', 'priority' => 240.0, 'reason' => 'OFFENSIVE_SCIENTIST_NANO'],
                    ['target' => 'deathstar', 'type' => 'unit', 'priority' => 220.0, 'reason' => 'OFFENSIVE_SCIENTIST_DEATHSTAR'],
                ],
                BotTurnService::SUBTYPE_DEFENSIVE => [
                    ['target' => 'small_cargo', 'type' => 'unit', 'priority' => 300.0, 'reason' => 'DEFENSIVE_SCIENTIST_CARGO'],
                    ['target' => 'pathfinder', 'type' => 'unit', 'priority' => 298.0, 'reason' => 'DEFENSIVE_SCIENTIST_PATHFINDER'],
                    ['target' => 'astrophysics', 'type' => 'research', 'priority' => 295.0, 'max_level' => 15, 'reason' => 'DEFENSIVE_SCIENTIST_ASTRO'],
                    ['target' => 'intergalactic_research_network', 'type' => 'research', 'priority' => 290.0, 'max_level' => 8, 'reason' => 'DEFENSIVE_SCIENTIST_IRN'],
                    ['target' => 'shielding_technology', 'type' => 'research', 'priority' => 280.0, 'max_level' => 15, 'reason' => 'DEFENSIVE_SCIENTIST_SHIELD'],
                    ['target' => 'plasma_technology', 'type' => 'research', 'priority' => 270.0, 'max_level' => 15, 'reason' => 'DEFENSIVE_SCIENTIST_PLASMA'],
                    ['target' => 'plasma_turret', 'type' => 'unit', 'priority' => 260.0, 'reason' => 'DEFENSIVE_SCIENTIST_PLASMA_TURRET'],
                    ['target' => 'terraformer', 'type' => 'building', 'priority' => 250.0, 'reason' => 'DEFENSIVE_SCIENTIST_TERRAFORMER'],
                    ['target' => 'nano_factory', 'type' => 'building', 'priority' => 240.0, 'reason' => 'DEFENSIVE_SCIENTIST_NANO'],
                ],
                default => [ // EQUILIBRE
                    ['target' => 'small_cargo', 'type' => 'unit', 'priority' => 300.0, 'reason' => 'SCIENTIST_UNLOCK_CARGO'],
                    ['target' => 'pathfinder', 'type' => 'unit', 'priority' => 295.0, 'reason' => 'SCIENTIST_UNLOCK_PATHFINDER'],
                    ['target' => 'astrophysics', 'type' => 'research', 'priority' => 290.0, 'max_level' => 15, 'reason' => 'SCIENTIST_ASTRO_EXPANSION'],
                    ['target' => 'colony_ship', 'type' => 'unit', 'priority' => 280.0, 'reason' => 'SCIENTIST_UNLOCK_COLONY_SHIP'],
                    ['target' => 'intergalactic_research_network', 'type' => 'research', 'priority' => 270.0, 'max_level' => 6, 'reason' => 'SCIENTIST_UNLOCK_IRN'],
                    ['target' => 'plasma_technology', 'type' => 'research', 'priority' => 260.0, 'max_level' => 12, 'reason' => 'SCIENTIST_UNLOCK_PLASMA'],
                    ['target' => 'large_cargo', 'type' => 'unit', 'priority' => 250.0, 'reason' => 'SCIENTIST_UNLOCK_LARGE_CARGO'],
                    ['target' => 'nano_factory', 'type' => 'building', 'priority' => 240.0, 'reason' => 'SCIENTIST_UNLOCK_NANO_FACTORY'],
                    ['target' => 'terraformer', 'type' => 'building', 'priority' => 230.0, 'reason' => 'SCIENTIST_UNLOCK_TERRAFORMER'],
                ],
            },
            default => match ($subType) { // PROFILE_MINER
                BotTurnService::SUBTYPE_OFFENSIVE => [
                    ['target' => 'small_cargo', 'type' => 'unit', 'priority' => 310.0, 'reason' => 'OFFENSIVE_MINER_CARGO'],
                    ['target' => 'crawler', 'type' => 'unit', 'priority' => 305.0, 'reason' => 'OFFENSIVE_MINER_CRAWLER'],
                    ['target' => 'cruiser', 'type' => 'unit', 'priority' => 290.0, 'reason' => 'OFFENSIVE_MINER_CRUISER'],
                    ['target' => 'plasma_technology', 'type' => 'research', 'priority' => 280.0, 'max_level' => 15, 'reason' => 'OFFENSIVE_MINER_PLASMA'],
                    ['target' => 'astrophysics', 'type' => 'research', 'priority' => 270.0, 'max_level' => 15, 'reason' => 'OFFENSIVE_MINER_ASTRO'],
                    ['target' => 'large_cargo', 'type' => 'unit', 'priority' => 260.0, 'reason' => 'OFFENSIVE_MINER_LARGE_CARGO'],
                    ['target' => 'nano_factory', 'type' => 'building', 'priority' => 240.0, 'reason' => 'OFFENSIVE_MINER_NANO'],
                ],
                BotTurnService::SUBTYPE_DEFENSIVE => [
                    ['target' => 'small_cargo', 'type' => 'unit', 'priority' => 300.0, 'reason' => 'DEFENSIVE_MINER_CARGO'],
                    ['target' => 'crawler', 'type' => 'unit', 'priority' => 298.0, 'reason' => 'DEFENSIVE_MINER_CRAWLER'],
                    ['target' => 'large_cargo', 'type' => 'unit', 'priority' => 295.0, 'reason' => 'DEFENSIVE_MINER_LARGE_CARGO'],
                    ['target' => 'shielding_technology', 'type' => 'research', 'priority' => 285.0, 'max_level' => 15, 'reason' => 'DEFENSIVE_MINER_SHIELD'],
                    ['target' => 'plasma_technology', 'type' => 'research', 'priority' => 275.0, 'max_level' => 15, 'reason' => 'DEFENSIVE_MINER_PLASMA'],
                    ['target' => 'astrophysics', 'type' => 'research', 'priority' => 270.0, 'max_level' => 15, 'reason' => 'DEFENSIVE_MINER_ASTRO'],
                    ['target' => 'plasma_turret', 'type' => 'unit', 'priority' => 265.0, 'reason' => 'DEFENSIVE_MINER_PLASMA_TURRET'],
                    ['target' => 'colony_ship', 'type' => 'unit', 'priority' => 260.0, 'reason' => 'DEFENSIVE_MINER_COLONY'],
                    ['target' => 'terraformer', 'type' => 'building', 'priority' => 250.0, 'reason' => 'DEFENSIVE_MINER_TERRAFORMER'],
                    ['target' => 'nano_factory', 'type' => 'building', 'priority' => 240.0, 'reason' => 'DEFENSIVE_MINER_NANO'],
                ],
                default => [ // EQUILIBRE
                    ['target' => 'small_cargo', 'type' => 'unit', 'priority' => 300.0, 'reason' => 'MINER_UNLOCK_CARGO'],
                    ['target' => 'crawler', 'type' => 'unit', 'priority' => 295.0, 'reason' => 'MINER_UNLOCK_CRAWLER'],
                    ['target' => 'large_cargo', 'type' => 'unit', 'priority' => 290.0, 'reason' => 'MINER_UNLOCK_LARGE_CARGO'],
                    ['target' => 'colony_ship', 'type' => 'unit', 'priority' => 280.0, 'reason' => 'MINER_UNLOCK_COLONY_SHIP'],
                    ['target' => 'astrophysics', 'type' => 'research', 'priority' => 270.0, 'max_level' => 15, 'reason' => 'MINER_ASTRO_EXPANSION'],
                    ['target' => 'plasma_technology', 'type' => 'research', 'priority' => 260.0, 'max_level' => 15, 'reason' => 'MINER_UNLOCK_PLASMA'],
                    ['target' => 'recycler', 'type' => 'unit', 'priority' => 250.0, 'reason' => 'MINER_UNLOCK_RECYCLER'],
                    ['target' => 'nano_factory', 'type' => 'building', 'priority' => 240.0, 'reason' => 'MINER_UNLOCK_NANO_FACTORY'],
                    ['target' => 'terraformer', 'type' => 'building', 'priority' => 230.0, 'reason' => 'MINER_UNLOCK_TERRAFORMER'],
                    ['target' => 'cruiser', 'type' => 'unit', 'priority' => 200.0, 'reason' => 'MINER_DEFENSIVE_CRUISER'],
                ],
            },
        };
    }

    /**
     * Recursively find the next unsatisfied prerequisite needed to reach a target game object.
     * Returns null if all requirements are already met.
     *
     * @param string $machineName
     * @param PlanetService $planet
     * @param PlayerService $player
     * @param array<string, bool> $visited
     * @return array{type: string, machine_name: string, target_level: int, reason: string}|null
     */
    public function findMissingPrerequisite(
        string $machineName,
        PlanetService $planet,
        PlayerService $player,
        array &$visited = []
    ): array|null {
        if (isset($visited[$machineName])) {
            return null;
        }
        $visited[$machineName] = true;

        $object = ObjectService::getObjectByMachineName($machineName);
        if (empty($object->requirements)) {
            return null;
        }

        foreach ($object->requirements as $req) {
            /** @var GameObjectRequirement $req */
            $reqName = $req->object_machine_name;
            $reqLevel = $req->level;

            $reqObject = ObjectService::getObjectByMachineName($reqName);
            $isResearch = ($reqObject->type === GameObjectType::Research);

            $currentLevel = $isResearch
                ? $player->getResearchLevel($reqName)
                : $planet->getObjectLevel($reqName);

            if ($currentLevel < $reqLevel) {
                // Check if this missing prerequisite itself has unsatisfied prerequisites
                $deeperMissing = $this->findMissingPrerequisite($reqName, $planet, $player, $visited);
                if ($deeperMissing !== null) {
                    return $deeperMissing;
                }

                // If deeper prerequisites are met, this is the exact next item to build or research
                $actionType = $isResearch ? 'launch_research' : 'build_building';
                $nextLevel = $currentLevel + 1;

                return [
                    'type' => $actionType,
                    'machine_name' => $reqName,
                    'target_level' => $nextLevel,
                    'reason' => "TECHTREE_PREREQ_FOR_" . strtoupper($machineName),
                ];
            }
        }

        return null;
    }

    /**
     * Evaluates goals for the bot context and returns recommended actions with utility scores.
     *
     * @param BotContext $context
     * @return array<BotAction>
     */
    public function evaluateTechTreeGoals(BotContext $context): array
    {
        $actions = [];
        $milestones = $this->getProfileMilestones($context->profile, $context->subType);

        foreach ($milestones as $milestone) {
            $target = $milestone['target'];
            $priority = $milestone['priority'];
            $reason = $milestone['reason'];

            // Check if the milestone is already fully unlocked or at required level
            $targetObject = ObjectService::getObjectByMachineName($target);
            $isResearch = ($targetObject->type === GameObjectType::Research);

            if ($isResearch) {
                $currentLvl = $context->getResearchLevel($target);
                $maxLvl = $milestone['max_level'] ?? 1;

                if ($currentLvl >= $maxLvl) {
                    continue;
                }

                // If requirements met and research lab is ready, queue the research itself
                if (ObjectService::objectRequirementsMet($target, $context->planetService)) {
                    if (!$context->isResearchInProgress()) {
                        $actions[] = new BotAction(
                            type: 'launch_research',
                            target: $target,
                            targetLevel: $currentLvl + 1,
                            score: $priority,
                            payload: ['reason' => $reason]
                        );
                    }
                    continue;
                }
            } else {
                // If unit or building is already unlocked, move to next milestone
                if (ObjectService::objectRequirementsMet($target, $context->planetService)) {
                    continue;
                }
            }

            // Find next missing prerequisite in the dependency chain
            $visited = [];
            $missing = $this->findMissingPrerequisite(
                $target,
                $context->planetService,
                $context->playerService,
                $visited
            );

            if ($missing !== null) {
                // Avoid queuing research if a research is already in progress
                if ($missing['type'] === 'launch_research' && $context->isResearchInProgress()) {
                    continue;
                }

                $actions[] = new BotAction(
                    type: $missing['type'],
                    target: $missing['machine_name'],
                    targetLevel: $missing['target_level'],
                    score: $priority - 5.0, // High score aligned with milestone
                    payload: ['reason' => $missing['reason'], 'milestone_goal' => $target]
                );

                // Stop at highest priority unsatisfied milestone to focus development
                break;
            }
        }

        return $actions;
    }
}

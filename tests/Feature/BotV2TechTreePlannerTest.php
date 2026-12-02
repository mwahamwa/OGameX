<?php

namespace Tests\Feature;

use Modules\Bots\Services\BotContext;
use Modules\Bots\Services\BotTechTreePlanner;
use Modules\Bots\Services\BotTurnService;
use Modules\Bots\Services\DynamicDecisionEngine;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

/**
 * Tests for Bot Tech Tree Planner v2 (Reactive Goal-Oriented Tech Tree).
 */
class BotV2TechTreePlannerTest extends IsolatedAccountTestCase
{
    public function test_planner_returns_profile_milestones(): void
    {
        $planner = resolve(BotTechTreePlanner::class);

        $raiderMilestones = $planner->getProfileMilestones(BotTurnService::PROFILE_RAIDER);
        $this->assertNotEmpty($raiderMilestones);
        $this->assertEquals('small_cargo', $raiderMilestones[0]['target']);

        $scientistMilestones = $planner->getProfileMilestones(BotTurnService::PROFILE_SCIENTIST);
        $this->assertNotEmpty($scientistMilestones);
        $this->assertEquals('small_cargo', $scientistMilestones[0]['target']);

        $minerMilestones = $planner->getProfileMilestones(BotTurnService::PROFILE_MINER);
        $this->assertNotEmpty($minerMilestones);
        $this->assertEquals('small_cargo', $minerMilestones[0]['target']);
    }

    public function test_planner_resolves_recursive_prerequisites_for_recycler(): void
    {
        $planner = resolve(BotTechTreePlanner::class);
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        // Fresh account has 0 buildings and 0 research
        // Recycler requires Shipyard 4, Combustion 6, Shielding 2
        // Shipyard requires Robot 2, etc.
        $visited = [];
        $missing = $planner->findMissingPrerequisite('recycler', $planet, $playerService, $visited);

        $this->assertNotNull($missing);
        $this->assertStringStartsWith('TECHTREE_PREREQ_FOR_', $missing['reason']);
    }

    public function test_dynamic_decision_engine_includes_tech_tree_evaluator(): void
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        $context = new BotContext(
            botId: $this->currentUserId,
            botName: 'TestBot',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_RAIDER,
            playerService: $playerService,
            planetService: $planet,
            researches: [],
            characterClass: 0
        );

        $decisionEngine = resolve(DynamicDecisionEngine::class);
        $bestAction = $decisionEngine->evaluateBestAction($context);

        $this->assertNotNull($bestAction);
        $this->assertNotEmpty($bestAction->type);
        $this->assertNotEmpty($bestAction->target);
    }
}

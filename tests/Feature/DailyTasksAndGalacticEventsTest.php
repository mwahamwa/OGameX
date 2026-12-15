<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use Modules\DailyTasks\Services\DailyTaskService;
use Modules\GalacticEvents\Services\GalacticEventService;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\DarkMatterTransaction;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\BuildingQueueService;
use OGame\Services\ObjectService;
use OGame\Services\SettingsService;
use OGame\Services\UnitQueueService;
use Tests\IsolatedAccountTestCase;

class DailyTasksAndGalacticEventsTest extends IsolatedAccountTestCase
{
    /**
     * Test daily tasks page loads with 200 OK.
     */
    public function testDailyTasksPageLoadsSuccessfully(): void
    {
        $response = $this->get('/daily-tasks');
        $response->assertStatus(200);
        $response->assertSee((string) __('t_dailytasks.title'));
        $response->assertSee((string) __('t_dailytasks.reward_tiers'));
    }

    /**
     * Test daily task initialization and progression increment.
     */
    public function testDailyTaskProgressionAndMilestoneUnlocking(): void
    {
        /** @var User $user */
        $user = auth()->user();
        $dailyTaskService = app(DailyTaskService::class);

        $dailyTaskService->ensureDailyTasksInitialized($user);
        $tasks = $dailyTaskService->getDailyTasks($user);

        $this->assertNotEmpty($tasks);
        $this->assertCount(6, $tasks);

        // Pick one task and advance it to completion
        $firstKey = (string) array_key_first($tasks);
        $target = $tasks[$firstKey]['target'];

        $dailyTaskService->incrementProgress($user, $firstKey, $target);

        $user->refresh();
        $updatedTasks = $dailyTaskService->getDailyTasks($user);
        $this->assertTrue($updatedTasks[$firstKey]['completed']);
        $this->assertGreaterThan(0, $user->daily_tasks_points);

        // Advance points to 250 to unlock milestone 1
        $user->daily_tasks_points = 250;
        $user->save();

        $milestones = $dailyTaskService->getMilestones($user);
        $this->assertTrue($milestones[1]['reached']);
        $this->assertFalse($milestones[1]['claimed']);

        // Claim milestone 1 via HTTP POST
        $claimResponse = $this->postJson('/daily-tasks/claim', [
            'milestone_id' => 1,
        ]);

        $claimResponse->assertStatus(200);
        $claimResponse->assertJson([
            'success' => true,
        ]);

        $user->refresh();
        $this->assertIsArray($user->daily_tasks_claimed_milestones);
        $this->assertContains(1, $user->daily_tasks_claimed_milestones);
    }

    /**
     * Test building upgrade and unit queue incrementing daily tasks.
     */
    public function testDailyTaskBuildingAndUnitQueueHooks(): void
    {
        /** @var User $user */
        $user = auth()->user();
        $dailyTaskService = app(DailyTaskService::class);

        // Force user to have all 8 tasks
        $tasks = [];
        foreach (DailyTaskService::TASK_TEMPLATES as $key => $template) {
            $tasks[$key] = [
                'key' => $template['key'],
                'title' => $template['title'],
                'description' => $template['description'],
                'target' => $template['target'],
                'current' => 0,
                'points' => $template['points'],
                'icon' => $template['icon'],
                'completed' => false,
            ];
        }
        $user->daily_tasks = $tasks;
        $user->daily_tasks_date = Date::now()->toDateString();
        $user->daily_tasks_points = 0;
        $user->save();

        // 1. Upgrade building hook & ensure shipyard requirement is satisfied for unit queue hook
        $this->planetSetObjectLevel('shipyard', 1);
        $planetServiceFactory = resolve(PlanetServiceFactory::class);
        $playerServiceFactory = resolve(PlayerServiceFactory::class);
        $planet = $planetServiceFactory->makeForPlayer($playerServiceFactory->make($user->id, true), $this->currentPlanetId, false);
        $planet->addResources(new Resources(100000, 100000, 100000, 0));

        $buildingQueueService = resolve(BuildingQueueService::class);
        $metalMine = ObjectService::getObjectByMachineName('metal_mine');
        $buildingQueueService->add($planet, $metalMine->id);

        $user->refresh();
        $this->assertIsArray($user->daily_tasks);
        $this->assertEquals(1, $user->daily_tasks['upgrade_building']['current'] ?? null);
        $this->assertTrue($user->daily_tasks['upgrade_building']['completed'] ?? false);

        // 2. Unit queue hook (ships & defense)
        $unitQueueService = resolve(UnitQueueService::class);
        $solarSatellite = ObjectService::getUnitObjectByMachineName('solar_satellite');
        $rocketLauncher = ObjectService::getUnitObjectByMachineName('rocket_launcher');

        $unitQueueService->add($planet, $solarSatellite->id, 5);
        $unitQueueService->add($planet, $rocketLauncher->id, 10);

        $user->refresh();
        $this->assertIsArray($user->daily_tasks);
        $this->assertEquals(5, $user->daily_tasks['build_ships']['current'] ?? null);
        $this->assertEquals(10, $user->daily_tasks['build_defense']['current'] ?? null);
    }

    /**
     * Test galactic events activation and multipliers.
     */
    public function testGalacticEventsActivationAndMultipliers(): void
    {
        $galacticEventService = app(GalacticEventService::class);
        $settingsService = app(SettingsService::class);

        // Standard debris field percentage
        $this->assertEquals(30, $galacticEventService->getDebrisFieldPercentage());

        // Activate debris boost event
        $galacticEventService->setEvent(GalacticEventService::EVENT_DEBRIS_BOOST, true, 48);
        $this->assertTrue($galacticEventService->isEventActive(GalacticEventService::EVENT_DEBRIS_BOOST));
        $this->assertEquals(70, $settingsService->debrisFieldFromShips());

        // Activate expedition DM event
        $galacticEventService->setEvent(GalacticEventService::EVENT_EXPEDITION_DM, true, 48);
        $this->assertTrue($galacticEventService->isEventActive(GalacticEventService::EVENT_EXPEDITION_DM));
        $this->assertEquals(9.0, $settingsService->expeditionRewardMultiplierDarkMatter());

        // Activate moonshot event
        $galacticEventService->setEvent(GalacticEventService::EVENT_MOONSHOT_BOOST, true, 48);
        $this->assertTrue($galacticEventService->isEventActive(GalacticEventService::EVENT_MOONSHOT_BOOST));
        $this->assertEquals(30, $settingsService->maximumMoonChance());

        // Check active events list
        $activeList = $galacticEventService->getActiveEvents();
        $this->assertArrayHasKey(GalacticEventService::EVENT_DEBRIS_BOOST, $activeList);
        $this->assertArrayHasKey(GalacticEventService::EVENT_EXPEDITION_DM, $activeList);
        $this->assertArrayHasKey(GalacticEventService::EVENT_MOONSHOT_BOOST, $activeList);

        // Deactivate events
        $galacticEventService->setEvent(GalacticEventService::EVENT_DEBRIS_BOOST, false);
        $galacticEventService->setEvent(GalacticEventService::EVENT_EXPEDITION_DM, false);
        $galacticEventService->setEvent(GalacticEventService::EVENT_MOONSHOT_BOOST, false);

        $this->assertFalse($galacticEventService->isEventActive(GalacticEventService::EVENT_DEBRIS_BOOST));
    }

    /**
     * Regression: Daily Tasks milestone claims are atomic, idempotent, and record DM transactions.
     */
    public function testClaimMilestoneIsIdempotentAndRecordsDarkMatterTransaction(): void
    {
        $user = User::findOrFail($this->currentUserId);
        $dailyTaskService = app(DailyTaskService::class);
        $dailyTaskService->ensureDailyTasksInitialized($user);

        $user->daily_tasks_points = 500;
        $user->daily_tasks_claimed_milestones = [];
        $user->save();

        $dmBefore = $user->dark_matter;
        $txBefore = DarkMatterTransaction::where('user_id', $user->id)->count();

        $first = $dailyTaskService->claimMilestone($user, 1, $this->planetService);
        $second = $dailyTaskService->claimMilestone($user, 1, $this->planetService);

        $this->assertTrue($first['success']);
        $this->assertFalse($second['success']);
        $user->refresh();
        $this->assertSame($dmBefore + 500, $user->dark_matter);
        $this->assertSame($txBefore + 1, DarkMatterTransaction::where('user_id', $user->id)->count());
    }
}

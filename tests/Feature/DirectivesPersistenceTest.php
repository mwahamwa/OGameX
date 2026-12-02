<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Tests\IsolatedAccountTestCase;

/**
 * Feature tests for Directives persistence in MariaDB.
 */
class DirectivesPersistenceTest extends IsolatedAccountTestCase
{
    /**
     * Test directives overlay layer loads successfully.
     */
    public function testDirectivesLayerReturnsOk(): void
    {
        $response = $this->get('/directives/layer?chapterId=4001');
        $response->assertStatus(200);
        $response->assertSee('ipioverviewlayer');
    }

    /**
     * Test claiming a task persists directly to user in database and survives cache flush.
     */
    public function testClaimingTaskPersistsInDatabaseAndSurvivesCacheFlush(): void
    {
        $response = $this->post('/directives/action', [
            '_token' => csrf_token(),
            'taskId' => 5001,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);

        $user = auth()->user();
        if ($user === null) {
            $this->fail('Not authenticated.');
        }

        $user->refresh();
        $this->assertIsArray($user->directives_collected);
        $this->assertContains(5001, $user->directives_collected);

        // Flush cache to simulate test run or cache:clear
        Cache::flush();

        // Check overlay layer still marks the task as collected
        $layerResponse = $this->get('/directives/layer?chapterId=4001');
        $layerResponse->assertStatus(200);
        $layerResponse->assertSee('Terminé');
    }

    /**
     * Test claiming an entire chapter persists in database and survives cache flush.
     */
    public function testClaimingChapterPersistsInDatabase(): void
    {
        $response = $this->post('/directives/action', [
            '_token' => csrf_token(),
            'chapterId' => 4001,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);

        $user = auth()->user();
        if ($user === null) {
            $this->fail('Not authenticated.');
        }

        $user->refresh();
        $this->assertIsArray($user->directives_chapters_collected);
        $this->assertContains(4001, $user->directives_chapters_collected);

        Cache::flush();

        $layerResponse = $this->get('/directives/layer?chapterId=4001');
        $layerResponse->assertStatus(200);
        $layerResponse->assertSee('Directive exécutée');
    }

    /**
     * Test all chapter layers (4001 to 4007) render properly without duplication.
     */
    public function testAllChapterLayersRenderProperly(): void
    {
        for ($chapterId = 4001; $chapterId <= 4007; $chapterId++) {
            $response = $this->get("/directives/layer?chapterId={$chapterId}");
            $response->assertStatus(200);
            $response->assertSee('ipioverviewlayer');
        }

        // Verify chapter 4001 has "Bienvenue, cadet,"
        $ch1 = $this->get('/directives/layer?chapterId=4001');
        $ch1->assertSee('Bienvenue, cadet,');

        // Verify chapter 4006 has Directive VI and task 5054
        $ch6 = $this->get('/directives/layer?chapterId=4006');
        $ch6->assertSee('Directive VI');
        $ch6->assertSee('data-taskid="5054"', false);
    }

    /**
     * Test task fulfillment checks for key corrected tasks.
     */
    public function testKeyTasksFulfillment(): void
    {
        $controller = app(\OGame\Http\Controllers\DirectivesController::class);
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $planet = $this->planetService;

        $metalMineId = \OGame\Services\ObjectService::getObjectByMachineName('metal_mine')->id;
        $solarPlantId = \OGame\Services\ObjectService::getObjectByMachineName('solar_plant')->id;
        $crystalMineId = \OGame\Services\ObjectService::getObjectByMachineName('crystal_mine')->id;
        $deutSynthId = \OGame\Services\ObjectService::getObjectByMachineName('deuterium_synthesizer')->id;

        // 5005: fulfilled when metal mine >= 1
        $planet->setObjectLevel($metalMineId, 0);
        $this->assertFalse($controller->isTaskFulfilled(5005, $player));
        $planet->setObjectLevel($metalMineId, 1);
        $this->assertTrue($controller->isTaskFulfilled(5005, $player));

        // 5006: solar plant >= 1
        $planet->setObjectLevel($solarPlantId, 0);
        $this->assertFalse($controller->isTaskFulfilled(5006, $player));
        $planet->setObjectLevel($solarPlantId, 1);
        $this->assertTrue($controller->isTaskFulfilled(5006, $player));

        // 5007: metal mine >= 1
        $planet->setObjectLevel($metalMineId, 0);
        $this->assertFalse($controller->isTaskFulfilled(5007, $player));
        $planet->setObjectLevel($metalMineId, 1);
        $this->assertTrue($controller->isTaskFulfilled(5007, $player));

        // 5008: metal mine >= 3 || solar plant >= 3
        $planet->setObjectLevel($metalMineId, 2);
        $planet->setObjectLevel($solarPlantId, 2);
        $this->assertFalse($controller->isTaskFulfilled(5008, $player));
        $planet->setObjectLevel($metalMineId, 3);
        $this->assertTrue($controller->isTaskFulfilled(5008, $player));

        // 5010: stimuler davantage production ressources
        $planet->setObjectLevel($metalMineId, 2);
        $planet->setObjectLevel($crystalMineId, 0);
        $planet->setObjectLevel($solarPlantId, 2);
        $this->assertFalse($controller->isTaskFulfilled(5010, $player));
        $planet->setObjectLevel($metalMineId, 5);
        $this->assertTrue($controller->isTaskFulfilled(5010, $player));

        // 5011: deuterium synthesizer 1
        $planet->setObjectLevel($deutSynthId, 0);
        $this->assertFalse($controller->isTaskFulfilled(5011, $player));
        $planet->setObjectLevel($deutSynthId, 1);
        $this->assertTrue($controller->isTaskFulfilled(5011, $player));

        // 5017: combustion drive 2
        $player->setResearchLevel('combustion_drive', 1);
        $this->assertFalse($controller->isTaskFulfilled(5017, $player));
        $player->setResearchLevel('combustion_drive', 2);
        $this->assertTrue($controller->isTaskFulfilled(5017, $player));

        // 5024: energy technology 3
        $player->setResearchLevel('energy_technology', 2);
        $this->assertFalse($controller->isTaskFulfilled(5024, $player));
        $player->setResearchLevel('energy_technology', 3);
        $this->assertTrue($controller->isTaskFulfilled(5024, $player));

        // 5033: metal 14, crystal 12, deut 10
        $planet->setObjectLevel($metalMineId, 14);
        $planet->setObjectLevel($crystalMineId, 12);
        $planet->setObjectLevel($deutSynthId, 9);
        $this->assertFalse($controller->isTaskFulfilled(5033, $player));
        $planet->setObjectLevel($deutSynthId, 10);
        $this->assertTrue($controller->isTaskFulfilled(5033, $player));
    }

    /**
     * Test lifeform directive tasks (Chapter VI) correctly validate using LifeformService.
     */
    public function testLifeformDirectiveTasksFulfilled(): void
    {
        $player = resolve(\OGame\Services\PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $player->planets->current()->getPlanet();
        $controller = app(\OGame\Http\Controllers\DirectivesController::class);
        $lifeformService = app(\OGame\Services\LifeformService::class);

        $lifeformService->chooseSpecies($planet, \OGame\Enums\LifeformType::HUMANS);

        // Before buildings: 5054 and 5055 must be false
        $this->assertFalse($controller->isTaskFulfilled(5054, $player));
        $this->assertFalse($controller->isTaskFulfilled(5055, $player));

        // Build research centre (11103)
        $lifeformService->upgradeBuilding($planet, 11103);
        $this->assertTrue($controller->isTaskFulfilled(5055, $player));

        // Upgrade housing (11101) to 21 and farm (11102) to 22
        $lifeform = $lifeformService->getLifeform($planet);
        $buildings = $lifeform->buildings ?? [];
        $buildings[11101] = 21;
        $buildings[11102] = 22;
        $lifeform->buildings = $buildings;
        $lifeform->save();

        $this->assertTrue($controller->isTaskFulfilled(5054, $player));

        // 5061 requires housing 22 and farm 23
        $this->assertFalse($controller->isTaskFulfilled(5061, $player));
        $buildings[11101] = 22;
        $buildings[11102] = 23;
        $lifeform->buildings = $buildings;
        $lifeform->save();

        $this->assertTrue($controller->isTaskFulfilled(5061, $player));
    }
}

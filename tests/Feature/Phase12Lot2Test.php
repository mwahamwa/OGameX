<?php

namespace Tests\Feature;

use Modules\ProjectOrion\Models\OrionAnomaly;
use Modules\ProjectOrion\Models\OrionPlanetConverter;
use OGame\Http\Controllers\DirectivesController;
use OGame\Services\ObjectService;
use Tests\IsolatedAccountTestCase;

class Phase12Lot2Test extends IsolatedAccountTestCase
{
    public function testDirectivesChapterEightRendersAndEvaluatesOrionTasks(): void
    {
        $ch1 = $this->get('/directives/layer?chapterId=4001');
        $ch1->assertStatus(200);
        $ch1->assertSeeHtml('chapterId=4008');

        $ch8 = $this->get('/directives/layer?chapterId=4008');
        $ch8->assertStatus(200);
        $ch8->assertSee('Directive VIII');
        $ch8->assertSeeHtml('data-taskid="5071"');
        $ch8->assertSeeHtml('data-taskid="5077"');
        $ch8->assertSeeHtml('resource-lithium');

        $controller = app(DirectivesController::class);
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        $this->assertFalse($controller->isTaskFulfilled(5071, $player));

        $this->planetSetObjectLevel('interstellar_anomaly_scanner', 1);
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $this->assertTrue($controller->isTaskFulfilled(5071, $player));

        $planet = $this->planetService->getPlanet();
        OrionPlanetConverter::create([
            'planet_id' => $planet->id,
            'user_id' => $player->getId(),
            'conversion_resource' => 'metal',
            'conversion_rate_percent' => 100,
            'last_converted_at' => time(),
        ]);
        $this->assertTrue($controller->isTaskFulfilled(5074, $player));

        OrionAnomaly::create([
            'user_id' => $player->getId(),
            'galaxy' => 1,
            'system' => 1,
            'position' => 1,
            'level' => 1,
            'mode' => OrionAnomaly::MODE_PVP,
            'mission_archetype' => 'pirate_armada',
            'total_waves' => 3,
            'current_wave' => 1,
            'status' => OrionAnomaly::STATUS_CLAIMED,
            'waves_payload' => [],
            'rewards_payload' => [],
            'scan_lithium_cost' => 10,
            'claim_lithium_cost' => 10,
            'expires_at' => now()->addHour(),
        ]);

        $this->assertTrue($controller->isTaskFulfilled(5072, $player));
        $this->assertTrue($controller->isTaskFulfilled(5073, $player));
        $this->assertTrue($controller->isTaskFulfilled(5075, $player));
        $this->assertTrue($controller->isTaskFulfilled(5077, $player));

        $claim = $this->post('/directives/action', [
            '_token' => csrf_token(),
            'chapterId' => 4008,
        ]);
        $claim->assertStatus(200);
        $claim->assertJson(['success' => true]);
    }

    public function testTechinfoSpaceDockMissileSiloStorageAndIasAlias(): void
    {
        $spaceDock = $this->get('ajax/techtree?tab=2&object_id=36');
        $spaceDock->assertStatus(200);
        $spaceDock->assertSeeHtml('repair_dock_capacity');

        $missileSilo = $this->get('ajax/techtree?tab=2&object_id=44');
        $missileSilo->assertStatus(200);
        $missileSilo->assertSeeHtml('capacity_level_difference');
        $missileSilo->assertSee('10');

        $metalStorage = $this->get('ajax/techtree?tab=2&object_id=22');
        $metalStorage->assertStatus(200);
        $metalStorage->assertSeeInOrder([
            __('t_ingame.techtree.col_level'),
            __('t_ingame.techtree.col_protected_percent'),
            __('t_ingame.techtree.storage_capacity'),
        ]);

        $ias = ObjectService::getObjectByMachineName('interstellar_anomaly_scanner');
        $iasResponse = $this->get('ajax/techtree?tab=2&object_id=' . $ias->id);
        $iasResponse->assertStatus(200);
        $iasResponse->assertSeeHtml('lithium_production_difference');
        $iasResponse->assertSeeHtml('anomaly_mission_level');

        $iasAliasResponse = $this->get('ajax/techtree?tab=2&object_id=45');
        $iasAliasResponse->assertStatus(200);
        $iasAliasResponse->assertSeeHtml('lithium_production');
    }

    public function testLifeformsBonusesIncludesDefensesAndCharacterClasses(): void
    {
        $response = $this->get('/lifeforms/bonuses');
        $response->assertStatus(200);
        $response->assertSeeHtml('categoryDefenses');
        $response->assertSeeHtml('categoryClasses');
    }

    public function testFrenchTranslationsHaveNoBackticks(): void
    {
        $files = [
            resource_path('lang/fr/t_resources.php'),
            resource_path('lang/fr/t_lifeforms.php'),
            resource_path('lang/fr/t_ingame.php'),
            resource_path('views/ingame/directives/chapters/4008.blade.php'),
            base_path('Modules/ProjectOrion/lang/fr/t_orion.php'),
        ];

        foreach ($files as $file) {
            $content = (string) file_get_contents($file);
            $this->assertStringNotContainsString('`', $content, $file . ' must not contain backticks');
            $this->assertStringNotContainsString('&#96;', $content, $file . ' must not contain &#96;');
        }
    }
}

<?php

namespace Tests\Feature;

use OGame\Enums\LifeformType;
use OGame\Services\LifeformService;
use Tests\IsolatedAccountTestCase;

class Phase12FixesTest extends IsolatedAccountTestCase
{
    public function testOverviewRendersLifeformProductionBoxes(): void
    {
        $response = $this->get('/overview');
        $response->assertStatus(200);
        $response->assertSeeHtml('id="productionboxlfbuildingcomponent"');
        $response->assertSeeHtml('id="productionboxlfresearchcomponent"');
        $response->assertSeeHtml(route('lifeforms.buildings'));
        $response->assertSeeHtml(route('lifeforms.research'));
    }

    public function testResourcesSettingsRendersAllianceClassRow(): void
    {
        $response = $this->get('/resources/settings');
        $response->assertStatus(200);
        $response->assertSee(__('t_ingame.galaxy.alliance_class'));
        $response->assertSeeHtml('sprite allianceclass small');
    }

    public function testLifeformsResearchHidesLockWarningWhenSlotUnlocked(): void
    {
        $lifeformService = resolve(LifeformService::class);
        $planet = $this->planetService->getPlanet();
        $lifeformService->chooseSpecies($planet, LifeformType::ROCKTAL);
        $lifeform = $lifeformService->getLifeform($planet);
        $lifeform->population = 500;
        $lifeform->buildings = [12101 => 5, 12102 => 5, 12103 => 3];
        $lifeform->save();
        LifeformService::clearCache($planet->id);

        $response = $this->get('/lifeforms/research');
        $response->assertStatus(200);
        $response->assertDontSeeHtml('id="additionalinformation"');
    }

    public function testLifeformsBonusesRendersRealNonZeroValues(): void
    {
        $lifeformService = resolve(LifeformService::class);
        $planet = $this->planetService->getPlanet();
        $lifeformService->chooseSpecies($planet, LifeformType::ROCKTAL);
        $lifeform = $lifeformService->getLifeform($planet);
        $lifeform->buildings = [12104 => 10];
        $lifeform->techs = [
            2 => ['tech_id' => 12202, 'level' => 5],
        ];
        $lifeform->save();
        LifeformService::clearCache($planet->id);

        $response = $this->get('/lifeforms/bonuses');
        $response->assertStatus(200);
        $response->assertSeeHtml('categoryResources');
        $response->assertSeeHtml('categoryShips');
        $response->assertSeeHtml('50.00%');
        $response->assertDontSeeHtml('t_objects.');
    }

    public function testGalaxyAndPanelsRenderOfficialChrome(): void
    {
        $galaxy = $this->get('/galaxy');
        $galaxy->assertStatus(200);
        $galaxy->assertSeeHtml('class="galaxyNavControls"');
        $galaxy->assertSeeHtml('class="systembuttons"');

        $profile = $this->get('/profile');
        $profile->assertStatus(200);
        $profile->assertSeeHtml('id="planet" class="shortHeader"');

        $tasks = $this->get('/daily-tasks');
        $tasks->assertStatus(200);
        $tasks->assertSeeHtml('id="planet" class="shortHeader"');

        $dm = $this->get('/darkmatter');
        $dm->assertStatus(200);
        $dm->assertSeeHtml('<div class="contentbox ogx-box"');
    }
}

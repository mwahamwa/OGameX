<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use OGame\Models\Resources;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

class PremiumOfficerTest extends IsolatedAccountTestCase
{
    /**
     * Get the current player, failing the test if it is null.
     */
    private function player(): PlayerService
    {
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player is null.');
        }

        return $player;
    }

    /**
     * Test that premium index page loads successfully.
     */
    public function testPremiumIndexPageLoads(): void
    {
        $response = $this->get('/premium');
        $response->assertStatus(200);
        $response->assertSee('Recruit Officers');
        $response->assertSee('Your officers');
    }

    /**
     * Test that dedicated dark matter page loads successfully.
     */
    public function testDarkMatterPageLoads(): void
    {
        $response = $this->get('/darkmatter');
        $response->assertStatus(200);
        $response->assertSee('Dark Matter');
        $response->assertSee('Discovery Pack');
    }

    /**
     * Test that AJAX detail endpoints load for each officer.
     */
    public function testPremiumAjaxDetailEndpoints(): void
    {
        $refs = [1, 2, 3, 4, 5, 6, 12];
        foreach ($refs as $ref) {
            $response = $this->get('/ajax/premium?type=' . $ref);
            $response->assertStatus(200);
        }
    }

    /**
     * Test hiring an officer for 7 days with sufficient Dark Matter.
     */
    public function testHireOfficer7DaysSuccess(): void
    {
        $player = $this->player();
        $user = $player->getUser();

        // Give player 20,000 Dark Matter
        $user->dark_matter = 20000;
        $user->save();

        $this->assertFalse($user->hasCommander());

        $response = $this->post('/premium/hire', [
            'officer' => 'commander',
            'days' => 7,
        ]);

        $response->assertRedirect(route('premium.index'));

        $user->refresh();
        $this->assertTrue($user->hasCommander());
        $this->assertEquals(10000, $user->dark_matter);
        $this->assertNotNull($user->officer_commander_until);
        $this->assertTrue($user->officer_commander_until->isFuture());
    }

    /**
     * Test hiring an officer with insufficient Dark Matter fails.
     */
    public function testHireOfficerInsufficientDarkMatter(): void
    {
        $player = $this->player();
        $user = $player->getUser();

        // Ensure 0 Dark Matter
        $user->dark_matter = 0;
        $user->save();

        $response = $this->post('/premium/hire', [
            'officer' => 'commander',
            'days' => 7,
        ]);

        $user->refresh();
        $this->assertFalse($user->hasCommander());
    }

    /**
     * Test extending an already active officer.
     */
    public function testExtendActiveOfficer(): void
    {
        $player = $this->player();
        $user = $player->getUser();

        $user->dark_matter = 30000;
        $user->officer_geologist_until = Date::now()->addDays(5);
        $user->save();

        $expectedExpiry = Date::now()->addDays(12);

        $response = $this->post('/premium/hire', [
            'officer' => 'geologist',
            'days' => 7,
        ]);

        $response->assertRedirect(route('premium.index'));

        $user->refresh();
        $this->assertTrue($user->hasGeologist());
        $this->assertEquals(17500, $user->dark_matter);
        $this->assertNotNull($user->officer_geologist_until);
        $this->assertEquals($expectedExpiry->timestamp, $user->officer_geologist_until->timestamp);
    }

    /**
     * Test hiring an officer for 90 days.
     */
    public function testHireOfficer90Days(): void
    {
        $player = $this->player();
        $user = $player->getUser();

        $user->dark_matter = 150000;
        $user->save();

        $response = $this->post('/premium/hire', [
            'officer' => 'engineer',
            'days' => 90,
        ]);

        $response->assertRedirect(route('premium.index'));

        $user->refresh();
        $this->assertTrue($user->hasEngineer());
        $this->assertEquals(100000, $user->dark_matter);
    }

    /**
     * Test hiring Commanding Staff pack recruits all 5 officers.
     */
    public function testHireCommandingStaffPack(): void
    {
        $player = $this->player();
        $user = $player->getUser();

        $user->dark_matter = 50000;
        $user->save();

        $response = $this->post('/premium/hire-pack', [
            'days' => 7,
        ]);

        $response->assertRedirect(route('premium.index'));

        $user->refresh();
        $this->assertTrue($user->hasCommander());
        $this->assertTrue($user->hasAdmiral());
        $this->assertTrue($user->hasEngineer());
        $this->assertTrue($user->hasGeologist());
        $this->assertTrue($user->hasTechnocrat());
        $this->assertTrue($user->hasCommandStaff());
        $this->assertTrue($user->hasCommandingStaff());
        $this->assertEquals(7500, $user->dark_matter); // 50000 - 42500
    }

    /**
     * Test Geologist increases mine production (+10%).
     */
    public function testGeologistIncreasesMineProduction(): void
    {
        $player = $this->player();
        $user = $player->getUser();

        $this->planetSetObjectLevel('solar_plant', 10);
        $this->planetSetObjectLevel('metal_mine', 10);
        $this->planetService->updateResourceProductionStats();
        $baseProduction = $this->planetService->getMetalProductionPerHour();

        // Activate Geologist
        $user->officer_geologist_until = Date::now()->addDays(7);
        $user->save();

        $this->planetService->updateResourceProductionStats();
        $bonusProduction = $this->planetService->getMetalProductionPerHour();
        $this->assertGreaterThan($baseProduction, $bonusProduction);
    }

    /**
     * Test Engineer increases energy production (+10%).
     */
    public function testEngineerIncreasesEnergyProduction(): void
    {
        $player = $this->player();
        $user = $player->getUser();

        $this->planetSetObjectLevel('solar_plant', 10);
        $this->planetService->updateResourceProductionStats();
        $baseEnergy = $this->planetService->energyProduction()->get();

        // Activate Engineer
        $user->officer_engineer_until = Date::now()->addDays(7);
        $user->save();

        $this->planetService->updateResourceProductionStats();
        $bonusEnergy = $this->planetService->energyProduction()->get();
        $this->assertGreaterThan($baseEnergy, $bonusEnergy);
    }

    /**
     * Test Admiral increases fleet slots (+2) and expedition slots (+1).
     */
    public function testAdmiralIncreasesSlots(): void
    {
        $player = $this->player();
        $user = $player->getUser();

        $baseFleetSlots = $player->getFleetSlotsMax();
        $baseExpeditionSlots = $player->getExpeditionSlotsMax();

        // Activate Admiral
        $user->officer_admiral_until = Date::now()->addDays(7);
        $user->save();

        $this->assertEquals($baseFleetSlots + 2, $player->getFleetSlotsMax());
        $this->assertEquals($baseExpeditionSlots + 1, $player->getExpeditionSlotsMax());
    }

    /**
     * Test Technocrat reduces research time (-25%) and increases espionage level (+2).
     */
    public function testTechnocratBonus(): void
    {
        $player = $this->player();
        $user = $player->getUser();

        $this->planetSetObjectLevel('research_lab', 5);
        $baseResearchTime = $this->planetService->getTechnologyResearchTime('energy_technology');
        $baseEspionageLevel = $player->getEspionageLevel();

        // Activate Technocrat
        $user->officer_technocrat_until = Date::now()->addDays(7);
        $user->save();

        $reducedResearchTime = $this->planetService->getTechnologyResearchTime('energy_technology');
        $this->assertLessThan($baseResearchTime, $reducedResearchTime);
        $this->assertEquals((int)($baseResearchTime * 0.75), (int)$reducedResearchTime);
        $this->assertEquals($baseEspionageLevel + 2, $player->getEspionageLevel());
    }

    /**
     * Test purchasing Dark Matter pack with Metal.
     */
    public function testBuyDarkMatterPackWithMetal(): void
    {
        $player = $this->player();
        $user = $player->getUser();
        $user->dark_matter = 500;
        $user->save();

        $settingsService = resolve(\OGame\Services\SettingsService::class);
        $economySpeed = max(1, $settingsService->economySpeed());
        $metalRequired = 10000 * 100 * $economySpeed;

        $this->planetAddResources(new Resources($metalRequired + 500000, 0, 0, 0));
        $initialMetal = $this->planetService->getResources()->metal->get();

        $response = $this->post(route('premium.buyDarkMatterPack'), [
            'pack' => 'discovery',
            'resource_type' => 'metal',
        ]);

        $response->assertRedirect(route('premium.index'));
        $response->assertSessionHas('status');

        $user->refresh();
        $this->assertEquals(10500, $user->dark_matter); // 500 + 10000
        $this->planetService->reloadPlanet();
        $this->assertLessThan($initialMetal, $this->planetService->getResources()->metal->get());
    }

    /**
     * Test purchasing Dark Matter pack with Mixed resources.
     */
    public function testBuyDarkMatterPackWithMix(): void
    {
        $player = $this->player();
        $user = $player->getUser();
        $user->dark_matter = 0;
        $user->save();

        $settingsService = resolve(\OGame\Services\SettingsService::class);
        $economySpeed = max(1, $settingsService->economySpeed());
        $metalRequired = (int)ceil((42500 * 100 / 3) * $economySpeed);
        $crystalRequired = (int)ceil((42500 * 50 / 3) * $economySpeed);
        $deutRequired = (int)ceil((42500 * 25 / 3) * $economySpeed);

        $this->planetAddResources(new Resources($metalRequired + 100000, $crystalRequired + 100000, $deutRequired + 100000, 0));

        $response = $this->post(route('premium.buyDarkMatterPack'), [
            'pack' => 'staff',
            'resource_type' => 'mix',
        ]);

        $response->assertRedirect(route('premium.index'));
        $response->assertSessionHas('status');

        $user->refresh();
        $this->assertEquals(42500, $user->dark_matter);
    }

    /**
     * Test purchasing Dark Matter pack fails with insufficient resources.
     */
    public function testBuyDarkMatterPackInsufficientResources(): void
    {
        $player = $this->player();
        $user = $player->getUser();
        $user->dark_matter = 100;
        $user->save();

        // Empty planet resources
        $currentResources = $this->planetService->getResources();
        $this->planetService->deductResources($currentResources);

        $response = $this->post(route('premium.buyDarkMatterPack'), [
            'pack' => 'discovery',
            'resource_type' => 'metal',
        ]);

        $response->assertSessionHas('error');
        $user->refresh();
        $this->assertEquals(100, $user->dark_matter);
    }

    /**
     * Test custom Dark Matter conversion.
     */
    public function testConvertDarkMatterCustom(): void
    {
        $player = $this->player();
        $user = $player->getUser();
        $user->dark_matter = 0;
        $user->save();

        $settingsService = resolve(\OGame\Services\SettingsService::class);
        $economySpeed = max(1, $settingsService->economySpeed());
        $metal = 100000 * $economySpeed;
        $crystal = 50000 * $economySpeed;
        $deuterium = 25000 * $economySpeed;

        $this->planetAddResources(new Resources($metal, $crystal, $deuterium, 0));

        $response = $this->post(route('premium.convertDarkMatter'), [
            'metal' => $metal,
            'crystal' => $crystal,
            'deuterium' => $deuterium,
        ]);

        $response->assertRedirect(route('premium.index'));
        $response->assertSessionHas('status');

        $user->refresh();
        // (100000*eco/100 + 50000*eco/50 + 25000*eco/25)/eco = 1000 + 1000 + 1000 = 3000 DM
        $this->assertEquals(3000, $user->dark_matter);
    }

    /**
     * Test custom Dark Matter conversion below minimum threshold fails.
     */
    public function testConvertDarkMatterBelowMinimum(): void
    {
        $player = $this->player();
        $user = $player->getUser();
        $user->dark_matter = 0;
        $user->save();

        $this->planetAddResources(new Resources(100, 0, 0, 0));

        $response = $this->post(route('premium.convertDarkMatter'), [
            'metal' => 100,
            'crystal' => 0,
            'deuterium' => 0,
        ]);

        $response->assertSessionHas('error');
        $user->refresh();
        $this->assertEquals(0, $user->dark_matter);
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Contracts\Container\BindingResolutionException;
use OGame\Models\Planet;
use OGame\Models\PlanetActiveItem;
use OGame\Models\UserItem;
use OGame\Services\ItemService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

/**
 * Functional tests for item activation (resource/energy boosters, M.O.O.N.S, field extensions)
 * and buffBar rendering on the overview page.
 */
class ItemActivationAndBuffBarTest extends IsolatedAccountTestCase
{
    /**
     * Tests deuterium booster activation and verifies increased deuterium production.
     *
     * @throws BindingResolutionException
     */
    public function testDeuteriumBoosterActivationAndProductionEffect(): void
    {
        /** @var ItemService $itemService */
        $itemService = app(ItemService::class);
        /** @var PlayerService $player */
        $player = app(PlayerService::class);
        $player->load($this->currentUserId);

        // Build deuterium synthesizer lv.10 and solar plant lv.10
        $this->planetSetObjectLevel('deuterium_synthesizer', 10);
        $this->planetSetObjectLevel('solar_plant', 10);
        $this->planetService->updateResourceProductionStats();

        $planetModel = Planet::find($this->planetService->getPlanetId());
        $this->assertNotNull($planetModel);
        $baseDeutProd = $planetModel->deuterium_production;
        $this->assertGreaterThan(0, $baseDeutProd);

        // Grant platinum deuterium booster (40%)
        $itemRef = 'item_28c30d6b52bc03d9_280';
        UserItem::create([
            'user_id' => $this->currentUserId,
            'item_ref' => $itemRef,
            'item_type' => 'booster_deuterium',
            'tier' => 'platinum',
            'amount' => 1,
        ]);

        $res = $itemService->activateItem($player, $this->planetService, $itemRef);
        $this->assertTrue($res['success']);

        // Verify item type is booster_deuterium and percentage is 40
        $activeItem = PlanetActiveItem::where('planet_id', $this->planetService->getPlanetId())
            ->where('item_type', 'booster_deuterium')
            ->first();

        $this->assertNotNull($activeItem, 'Le booster de deutérium doit être enregistré dans planet_active_items.');
        $this->assertSame(40, $activeItem->percentage);

        // Verify production increase
        $boostedPlanetModel = Planet::find($this->planetService->getPlanetId());
        $this->assertNotNull($boostedPlanetModel);
        $boostedDeutProd = $boostedPlanetModel->deuterium_production;
        $this->assertGreaterThan($baseDeutProd, $boostedDeutProd);
    }

    /**
     * Tests energy booster activation and verifies increased energy production.
     *
     * @throws BindingResolutionException
     */
    public function testEnergyBoosterActivationAndEnergyEffect(): void
    {
        /** @var ItemService $itemService */
        $itemService = app(ItemService::class);
        /** @var PlayerService $player */
        $player = app(PlayerService::class);
        $player->load($this->currentUserId);

        // Build solar plant lv.10
        $this->planetSetObjectLevel('solar_plant', 10);
        $this->planetService->updateResourceProductionStats();

        $baseEnergy = $this->planetService->energyProduction()->get();
        $this->assertGreaterThan(0, $baseEnergy);

        // Grant energy booster
        $itemRef = 'item_119a60ccb2251592_127';
        UserItem::create([
            'user_id' => $this->currentUserId,
            'item_ref' => $itemRef,
            'item_type' => 'booster_energy',
            'tier' => 'silver',
            'amount' => 1,
        ]);

        $res = $itemService->activateItem($player, $this->planetService, $itemRef);
        $this->assertTrue($res['success']);

        $activeItem = PlanetActiveItem::where('planet_id', $this->planetService->getPlanetId())
            ->where('item_type', 'booster_energy')
            ->first();

        $this->assertNotNull($activeItem, 'Le booster d\'énergie doit être enregistré dans planet_active_items.');

        $boostedEnergy = $this->planetService->energyProduction()->get();
        $this->assertGreaterThan($baseEnergy, $boostedEnergy);
    }

    /**
     * Tests M.O.O.N.S. item moon creation attempt on a planet.
     *
     * @throws BindingResolutionException
     */
    public function testMoonsItemValidationAndCreation(): void
    {
        /** @var ItemService $itemService */
        $itemService = app(ItemService::class);
        /** @var PlayerService $player */
        $player = app(PlayerService::class);
        $player->load($this->currentUserId);

        $itemRef = 'e303_moons_gold';
        UserItem::create([
            'user_id' => $this->currentUserId,
            'item_ref' => $itemRef,
            'item_type' => 'moons',
            'tier' => 'gold',
            'amount' => 1,
        ]);

        $res = $itemService->activateItem($player, $this->planetService, $itemRef);
        $this->assertTrue($res['success']);
    }

    /**
     * Tests planet and moon field extension validation.
     *
     * @throws BindingResolutionException
     */
    public function testPlanetAndMoonFieldsValidation(): void
    {
        /** @var ItemService $itemService */
        $itemService = app(ItemService::class);
        /** @var PlayerService $player */
        $player = app(PlayerService::class);
        $player->load($this->currentUserId);

        $initialFields = $this->planetService->getPlanetFieldMax();

        // Planet field extension on a planet -> should succeed
        $itemRefPlanet = 'e101_planet_fields_bronze';
        UserItem::create([
            'user_id' => $this->currentUserId,
            'item_ref' => $itemRefPlanet,
            'item_type' => 'fields_planet',
            'tier' => 'bronze',
            'amount' => 1,
        ]);

        $res = $itemService->activateItem($player, $this->planetService, $itemRefPlanet);
        $this->assertTrue($res['success']);
        $this->assertGreaterThan($initialFields, $this->planetService->getPlanetFieldMax());

        // Platinum planet field extension -> should add 20 fields
        $itemRefPlatinum = 'e104_planet_fields_platinum';
        $currentFields = $this->planetService->getPlanetFieldMax();
        UserItem::create([
            'user_id' => $this->currentUserId,
            'item_ref' => $itemRefPlatinum,
            'item_type' => 'fields_planet',
            'tier' => 'platinum',
            'amount' => 1,
        ]);

        $resPlatinum = $itemService->activateItem($player, $this->planetService, $itemRefPlatinum);
        $this->assertTrue($resPlatinum['success']);
        $this->assertSame($currentFields + 20, $this->planetService->getPlanetFieldMax());

        // Moon field extension on a planet -> should fail
        $itemRefMoon = 'e201_moon_fields_bronze';
        UserItem::create([
            'user_id' => $this->currentUserId,
            'item_ref' => $itemRefMoon,
            'item_type' => 'fields_moon',
            'tier' => 'bronze',
            'amount' => 1,
        ]);

        $resMoon = $itemService->activateItem($player, $this->planetService, $itemRefMoon);
        $this->assertFalse($resMoon['success']);
    }

    /**
     * Tests that the overview page renders active items in the buffBar.
     */
    public function testOverviewRendersActiveItemsInBuffBar(): void
    {
        // Create 2 active items on the planet
        PlanetActiveItem::create([
            'planet_id' => $this->planetService->getPlanetId(),
            'user_id' => $this->currentUserId,
            'item_ref' => 'item_28c30d6b52bc03d9_280',
            'item_type' => 'booster_deuterium',
            'tier' => 'platinum',
            'percentage' => 40,
            'time_start' => time(),
            'time_end' => time() + 86400,
        ]);

        PlanetActiveItem::create([
            'planet_id' => $this->planetService->getPlanetId(),
            'user_id' => $this->currentUserId,
            'item_ref' => 'item_8ebb3507898d4ba4_276',
            'item_type' => 'booster_crystal',
            'tier' => 'platinum',
            'percentage' => 40,
            'time_start' => time(),
            'time_end' => time() + 86400,
        ]);

        $response = $this->get('/overview');
        $response->assertStatus(200);
        $response->assertSee('active_items');
        $response->assertSee('buff_page');
        $response->assertSee('active_item');
        $response->assertSee('item_item_28c30d6b52bc03d9_280');
        $response->assertSee(__('t_overview.time_remaining'));
        $response->assertSee('item_item_8ebb3507898d4ba4_276');
    }

    /**
     * Regression: "Booster de ressources +40% (90 jours)" must classify as booster_all,
     * sanitize legacy booster_metal records, and boost metal + crystal + deuterium production.
     */
    public function testAllResourceBoosterSanitizesAndBoostsAllThreeMines(): void
    {
        $itemRef = 'item_84b1aedd775abad5_162';
        /** @var ItemService $itemService */
        $itemService = resolve(ItemService::class);
        if ($itemService->getItemByRef($itemRef) === null) {
            $this->markTestSkipped("Catalog item {$itemRef} not present in test environment.");
        }

        $this->planetSetObjectLevel('metal_mine', 20);
        $this->planetSetObjectLevel('crystal_mine', 20);
        $this->planetSetObjectLevel('deuterium_synthesizer', 20);
        $this->planetSetObjectLevel('solar_plant', 30);
        $this->planetService->reloadPlanet();
        $this->planetService->updateResourceProductionStats(true);

        $baseMetal = $this->planetService->getMetalProductionPerHour();
        $baseCrystal = $this->planetService->getCrystalProductionPerHour();
        $baseDeut = $this->planetService->getDeuteriumProductionPerHour();
        $this->assertGreaterThan(0, $baseMetal);
        $this->assertGreaterThan(0, $baseCrystal);
        $this->assertGreaterThan(0, $baseDeut);

        // Simulate legacy misclassified active record stored as booster_metal
        $active = PlanetActiveItem::create([
            'planet_id' => $this->planetService->getPlanetId(),
            'user_id' => $this->currentUserId,
            'item_ref' => $itemRef,
            'item_type' => 'booster_metal',
            'tier' => 'bronze',
            'percentage' => 40,
            'time_start' => time() - 60,
            'time_end' => time() + 86400,
        ]);

        $this->planetService->reloadPlanet();
        $this->planetService->updateResourceProductionStats(true);

        $active->refresh();
        $this->assertSame('booster_all', $active->item_type);
        $this->assertGreaterThan($baseMetal, $this->planetService->getMetalProductionPerHour());
        $this->assertGreaterThan($baseCrystal, $this->planetService->getCrystalProductionPerHour());
        $this->assertGreaterThan($baseDeut, $this->planetService->getDeuteriumProductionPerHour());
    }
}

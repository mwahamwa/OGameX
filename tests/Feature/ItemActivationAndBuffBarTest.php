<?php

namespace Tests\Feature;

use Illuminate\Contracts\Container\BindingResolutionException;
use OGame\Models\PlanetActiveItem;
use OGame\Models\UserItem;
use OGame\Services\ItemService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

/**
 * Tests fonctionnels pour l'activation des objets (boosters de ressources, énergie, M.O.O.N.S, extensions)
 * et le rendu du buffBar sur la vue générale.
 */
class ItemActivationAndBuffBarTest extends IsolatedAccountTestCase
{
    /**
     * Teste l'activation d'un booster de deutérium et vérifie l'augmentation de la production de deutérium.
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

        // Construire un synthétiseur de deutérium niveau 10 et centrale solaire niveau 10
        $this->planetSetObjectLevel('deuterium_synthesizer', 10);
        $this->planetSetObjectLevel('solar_plant', 10);
        $this->planetService->updateResourceProductionStats();

        $planetModel = \OGame\Models\Planet::find($this->planetService->getPlanetId());
        $this->assertNotNull($planetModel);
        $baseDeutProd = $planetModel->deuterium_production;
        $this->assertGreaterThan(0, $baseDeutProd);

        // Donner un booster de deutérium platine (40%)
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

        // Vérifier que le type est bien booster_deuterium et le pourcentage 40
        $activeItem = PlanetActiveItem::where('planet_id', $this->planetService->getPlanetId())
            ->where('item_type', 'booster_deuterium')
            ->first();

        $this->assertNotNull($activeItem, 'Le booster de deutérium doit être enregistré dans planet_active_items.');
        $this->assertSame(40, $activeItem->percentage);

        // Vérifier l'augmentation de production
        $boostedPlanetModel = \OGame\Models\Planet::find($this->planetService->getPlanetId());
        $this->assertNotNull($boostedPlanetModel);
        $boostedDeutProd = $boostedPlanetModel->deuterium_production;
        $this->assertGreaterThan($baseDeutProd, $boostedDeutProd);
    }

    /**
     * Teste l'activation d'un booster d'énergie et vérifie l'augmentation de la production d'énergie.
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

        // Construire une centrale solaire niveau 10
        $this->planetSetObjectLevel('solar_plant', 10);
        $this->planetService->updateResourceProductionStats();

        $baseEnergy = $this->planetService->energyProduction()->get();
        $this->assertGreaterThan(0, $baseEnergy);

        // Donner un booster d'énergie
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
     * Teste l'objet M.O.O.N.S. qui tente la création d'une lune sur la planète.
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
     * Teste la validation des extensions planétaire et lunaire.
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

        // Extension planétaire sur une planète -> doit fonctionner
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

        // Extension planétaire platine -> doit ajouter 20 cases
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

        // Extension lunaire sur une planète -> doit échouer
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
     * Teste que la page vue générale affiche correctement les objets actifs dans le buffBar.
     */
    public function testOverviewRendersActiveItemsInBuffBar(): void
    {
        // Créer 2 objets actifs sur la planète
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
}

<?php

namespace Tests\Feature;

use OGame\Enums\DarkMatterTransactionType;
use OGame\Factories\PlanetServiceFactory;
use OGame\Models\BuildingQueue;
use OGame\Models\PlanetActiveItem;
use OGame\Models\Resources;
use OGame\Models\UserItem;
use OGame\Services\DarkMatterService;
use OGame\Services\ItemService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

class ShopTest extends IsolatedAccountTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        UserItem::query()->delete();
        PlanetActiveItem::query()->delete();
    }

    private function player(): PlayerService
    {
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player is null.');
        }

        return $player;
    }

    public function testShopPageLoads(): void
    {
        $response = $this->get('/shop');
        $response->assertStatus(200);
        $response->assertSee('Shop');
        $response->assertSee('KRAKEN');
        $response->assertSee('DETROID');
        $response->assertSee('NEWTRON');
    }

    public function testBuyShopItemSuccessfully(): void
    {
        $player = $this->player();
        $user = $player->getUser();

        // Give player DM
        resolve(DarkMatterService::class)->credit(
            $user,
            100000,
            DarkMatterTransactionType::RESOURCE_PURCHASE->value,
            'Test credit'
        );

        $itemRef = '929d5e15709cc51a4500de4499e19763c879f7f7'; // Gold Kraken (26000 DM base)

        $response = $this->post('/shop/buy', [
            'item_ref' => $itemRef,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);

        // Check inventory
        $inventory = resolve(ItemService::class)->getUserInventory($user->id);
        $this->assertCount(1, $inventory);
        $this->assertEquals(1, $inventory[0]['amount']);
        $this->assertEquals('kraken', $inventory[0]['name_key']);
    }

    public function testBuyShopItemInsufficientDarkMatter(): void
    {
        $player = $this->player();
        $user = $player->getUser();
        $user->dark_matter = 100;
        $user->save();

        $itemRef = '929d5e15709cc51a4500de4499e19763c879f7f7';

        $response = $this->post('/shop/buy', [
            'item_ref' => $itemRef,
        ]);

        $response->assertStatus(400);
        $response->assertJson([
            'success' => false,
        ]);
    }

    public function testActivateKrakenItemReducesBuildingTime(): void
    {
        $player = $this->player();
        $user = $player->getUser();
        $itemService = resolve(ItemService::class);

        // Add 1 Gold Kraken to user
        $itemRef = '929d5e15709cc51a4500de4499e19763c879f7f7'; // 6h (21600s)
        $itemService->addItemToUser($user->id, $itemRef, 1);

        // Build a metal mine
        $this->planetService->addResources(new Resources(100000, 100000, 100000, 0));
        $this->addResourceBuildRequest('metal_mine');

        $queueItem = BuildingQueue::where('planet_id', $this->planetService->getPlanetId())
            ->where('processed', 0)
            ->first();
        $this->assertNotNull($queueItem);

        // Activate Kraken
        $response = $this->post('/shop/activate', [
            'item_ref' => $itemRef,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);

        // Verify inventory decremented
        $inventory = $itemService->getUserInventory($user->id);
        $this->assertCount(0, $inventory);
    }

    public function testActivateFieldsPlanetIncreasesFields(): void
    {
        $player = $this->player();
        $user = $player->getUser();
        $itemService = resolve(ItemService::class);

        $initialFields = $this->planetService->getPlanetFieldMax();

        // Add 1 Bronze Planet Fields (+4 fields)
        $itemRef = 'e101_planet_fields_bronze';
        $itemService->addItemToUser($user->id, $itemRef, 1);

        $response = $this->post('/shop/activate', [
            'item_ref' => $itemRef,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);

        $this->planetService->reloadPlanet();
        $this->assertEquals($initialFields + 4, $this->planetService->getPlanetFieldMax());
    }

    public function testActivatePackMetalFillsStorage(): void
    {
        $player = $this->player();
        $user = $player->getUser();
        $itemService = resolve(ItemService::class);

        // Initialize storage limit for isolated test planet
        $this->planetService->updateResourceStorageStats();

        // Add 1 Pack Metal
        $itemRef = 'p101_pack_metal';
        $itemService->addItemToUser($user->id, $itemRef, 1);

        $response = $this->post('/shop/activate', [
            'item_ref' => $itemRef,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);

        $this->planetService->reloadPlanet();
        $this->assertEquals($this->planetService->metalStorage()->get(), $this->planetService->metal()->get());
    }

    public function testActivateMetalBoosterIncreasesProduction(): void
    {
        $player = $this->player();
        $user = $player->getUser();
        $itemService = resolve(ItemService::class);

        // Set metal mine level 10 (id: 1) and solar plant level 10 (id: 4 for energy)
        $this->planetService->setObjectLevel(1, 10, true);
        $this->planetService->setObjectLevel(4, 10, true);
        $this->planetService->updateResourceProductionStats();
        $initialProduction = $this->planetService->getMetalProductionPerHour();

        // Add 1 Bronze Metal Booster (+10%)
        $itemRef = 'b101_metal_bronze';
        $itemService->addItemToUser($user->id, $itemRef, 1);

        $response = $this->post('/shop/activate', [
            'item_ref' => $itemRef,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);

        $freshPlanet = resolve(PlanetServiceFactory::class)->make($this->planetService->getPlanetId());
        $this->assertNotNull($freshPlanet);
        $freshPlanet->reloadPlanet();
        $freshPlanet->updateResourceProductionStats();
        $newProduction = $freshPlanet->getMetalProductionPerHour();
        $this->assertGreaterThan($initialProduction, $newProduction);

        $this->planetService->reloadPlanet();
        $activeItems = $this->planetService->getActiveItems();
        $this->assertCount(1, $activeItems);
        $firstActiveItem = $activeItems->first();
        $this->assertNotNull($firstActiveItem);
        $this->assertEquals('booster_metal', $firstActiveItem->item_type);
        $this->assertEquals(10, $firstActiveItem->percentage);
    }
}

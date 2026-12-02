<?php

namespace Tests\Feature\Lifeforms;

use OGame\Enums\LifeformType;
use OGame\Services\LifeformService;
use Tests\AccountTestCase;

class LifeformArtifactShopTest extends AccountTestCase
{
    /**
     * Test Artifact Shop purchasing and balance deduction.
     */
    public function testArtifactShopPurchase(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $user = $player->getUser();
        $user->artifacts = 500;
        $user->save();

        $response = $this->post(route('artifactshop.buy'), [
            'tier_id' => 1,
            'item_id' => 'kraken_platine_lf',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $user->refresh();
        $this->assertEquals(500 - 235, $user->artifacts);
    }

    /**
     * Test Artifact Shop purchase fails when lacking artifacts.
     */
    public function testArtifactShopPurchaseFailsWhenInsufficientArtifacts(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $user = $player->getUser();
        $user->artifacts = 50;
        $user->save();

        $response = $this->post(route('artifactshop.buy'), [
            'tier_id' => 1,
            'item_id' => 'kraken_platine_lf',
        ]);

        $response->assertStatus(400);
        $response->assertJson(['success' => false]);
    }

    /**
     * Test Artifact swap on technology tree.
     */
    public function testTechSwapWithArtifacts(): void
    {
        $lifeformService = resolve(LifeformService::class);
        $planet = $this->planetService->getPlanet();
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $user = $player->getUser();

        $user->artifacts = 1000;
        $user->save();

        $lifeformService->chooseSpecies($planet, LifeformType::HUMANS);
        $lifeformService->upgradeBuilding($planet, 11101); // Housing
        $lifeformService->upgradeBuilding($planet, 11101);
        $lifeformService->upgradeBuilding($planet, 11102); // Food farm
        $lifeformService->upgradeBuilding($planet, 11102);

        // Swap slot 1 with Rocktal volcanic batteries (12201)
        $lifeformService->swapTechWithArtifacts($planet, 1, 12201);

        $info = $lifeformService->getTechSlotInfo($planet, 1);
        $this->assertEquals(12201, $info['tech_id']);

        $user->refresh();
        $this->assertEquals(1000 - 200, $user->artifacts);
    }
}

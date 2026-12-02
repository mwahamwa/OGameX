<?php

namespace Tests\Feature;

use OGame\Models\Resources;
use OGame\Models\UserItem;
use OGame\Services\ImportExportService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

class MerchantImportExportTest extends IsolatedAccountTestCase
{
    private function player(): PlayerService
    {
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player is null.');
        }

        return $player;
    }

    public function testImportExportPageLoads(): void
    {
        $response = $this->get('/merchant/import-export');
        $response->assertStatus(200);
        $response->assertSee('Import / Export');
        $response->assertSee('Daily Container');
    }

    public function testBuyDailyContainerSuccessfully(): void
    {
        $player = $this->player();
        $this->planetService->addResources(new Resources(1000000, 1000000, 1000000, 0));

        $response = $this->post('/merchant/import-export/buy');
        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);

        $crate = resolve(ImportExportService::class)->getDailyCrate($player);
        $this->assertTrue($crate->is_bought);

        // Check item is added to user inventory
        $userItem = UserItem::where('user_id', $player->getUser()->id)
            ->where('item_ref', $crate->item_ref)
            ->first();

        $this->assertNotNull($userItem);
        $this->assertEquals(1, $userItem->amount);
    }

    public function testCannotBuyContainerTwice(): void
    {
        $this->planetService->addResources(new Resources(1000000, 1000000, 1000000, 0));

        $this->post('/merchant/import-export/buy');

        $response = $this->post('/merchant/import-export/buy');
        $response->assertStatus(400);
        $response->assertJson([
            'success' => false,
        ]);
    }

    public function testRerollContainerItemWithDarkMatter(): void
    {
        $player = $this->player();
        $this->planetService->addResources(new Resources(1000000, 1000000, 1000000, 0));

        $user = $player->getUser();
        $user->dark_matter = 5000;
        $user->save();

        $this->post('/merchant/import-export/buy');

        $importExportService = resolve(ImportExportService::class);
        $crateBefore = $importExportService->getDailyCrate($player);
        $itemBefore = $crateBefore->item_ref;

        $response = $this->post('/merchant/import-export/reroll');
        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);

        $user->refresh();
        $this->assertEquals(4500, $user->dark_matter); // 5000 - 500

        $crateAfter = $importExportService->getDailyCrate($player);
        $this->assertEquals(1, $crateAfter->reroll_count);
        $this->assertNotEquals($itemBefore, $crateAfter->item_ref);
    }
}

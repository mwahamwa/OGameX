<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use OGame\Models\Auction;
use OGame\Models\Resources;
use OGame\Models\UserItem;
use OGame\Services\AuctioneerService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

class MerchantAuctioneerTest extends IsolatedAccountTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\DB::table('auction_bids')->delete();
        \Illuminate\Support\Facades\DB::table('auctions')->delete();
        \Illuminate\Support\Facades\DB::table('user_items')->delete();
    }

    private function player(): PlayerService
    {
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player is null.');
        }

        return $player;
    }

    public function testAuctioneerPageLoads(): void
    {
        $response = $this->get('/merchant/auctioneer');
        $response->assertStatus(200);
        $response->assertSee('Auctioneer');
        $response->assertSee('Auction in progress');
    }

    public function testPlaceBidSuccessfully(): void
    {
        $player = $this->player();
        $this->planetService->addResources(new Resources(100000, 100000, 100000, 0));

        $response = $this->post('/merchant/auctioneer/bid', [
            'metal' => 5000,
            'crystal' => 2000,
            'deuterium' => 1000,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);

        // Points = 5000 * 1 + 2000 * 1.5 + 1000 * 3 = 5000 + 3000 + 3000 = 11000
        $auction = resolve(AuctioneerService::class)->getCurrentAuction();
        $this->assertEquals(11000, $auction->current_bid);
        $this->assertEquals($player->getUser()->id, $auction->highest_bidder_user_id);
    }

    public function testBidFailsWhenResourcesInsufficient(): void
    {
        $response = $this->post('/merchant/auctioneer/bid', [
            'metal' => 50000000,
            'crystal' => 0,
            'deuterium' => 0,
        ]);

        $response->assertStatus(400);
        $response->assertJson([
            'success' => false,
        ]);
    }

    public function testBidFailsWhenLowerThanMinimum(): void
    {
        $this->planetService->addResources(new Resources(10000, 10000, 10000, 0));

        // Minimum initial bid is 1,000 points
        $response = $this->post('/merchant/auctioneer/bid', [
            'metal' => 100,
            'crystal' => 0,
            'deuterium' => 0,
        ]);

        $response->assertStatus(400);
        $response->assertJson([
            'success' => false,
        ]);
    }

    public function testExpiredAuctionAwardsItemToWinner(): void
    {
        $player = $this->player();
        $this->planetService->addResources(new Resources(100000, 100000, 100000, 0));

        $auctioneerService = resolve(AuctioneerService::class);
        $auction = $auctioneerService->getCurrentAuction();
        $bidAmount = $auction->current_bid + 5000;

        $response = $this->post('/merchant/auctioneer/bid', [
            'metal' => $bidAmount,
            'crystal' => 0,
            'deuterium' => 0,
        ]);
        $response->assertStatus(200);

        // Fast-forward time past auction end
        $auction->refresh();
        $auction->end_time = Carbon::now()->subMinute();
        $auction->save();

        // Calling getCurrentAuction will resolve the expired auction
        $nextAuction = $auctioneerService->getCurrentAuction();
        $this->assertNotEquals($auction->id, $nextAuction->id);

        // Check winner received item in user_items
        $userItem = UserItem::where('user_id', $player->getUser()->id)
            ->where('item_ref', $auction->item_ref)
            ->first();

        $this->assertNotNull($userItem);
        $this->assertGreaterThanOrEqual(1, $userItem->amount);
    }
}

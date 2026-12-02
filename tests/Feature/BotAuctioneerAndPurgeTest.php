<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Bots\Services\BotTurnService;
use OGame\Models\ChatMessage;
use OGame\Models\EspionageReport;
use OGame\Models\Message;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\AuctioneerService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

class BotAuctioneerAndPurgeTest extends IsolatedAccountTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Mark test user as bot
        User::where('id', $this->currentUserId)->update(['is_bot' => true]);

        DB::table('auction_bids')->delete();
        DB::table('auctions')->delete();
    }

    private function player(): PlayerService
    {
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player is null.');
        }

        return $player;
    }

    public function testBotPlacesAuctionBidWhenActiveAndResourcesAvailable(): void
    {
        $player = $this->player();
        $this->planetService->addResources(new Resources(200000, 200000, 200000, 0));

        $auctioneerService = resolve(AuctioneerService::class);
        $auction = $auctioneerService->getCurrentAuction();

        $botTurnService = resolve(BotTurnService::class);
        $botTurnService->processBotTurn($player->getId(), null, true);

        // Check if bot placed a bid
        $auction->refresh();
        $this->assertEquals($player->getId(), $auction->highest_bidder_user_id);
        $this->assertGreaterThan(0, $auction->current_bid);
    }

    public function testDeleteOldMessagesPurgesAgedMessagesAndReports(): void
    {
        $player = $this->player();

        // 1. Create an old espionage report and message (8 days old)
        $oldEspReport = new EspionageReport();
        $oldEspReport->planet_galaxy = 1;
        $oldEspReport->planet_system = 100;
        $oldEspReport->planet_position = 5;
        $oldEspReport->planet_type = 1;
        $oldEspReport->planet_user_id = $player->getId();
        $oldEspReport->player_info = ['player_name' => 'Target'];
        $oldEspReport->ships = [];
        $oldEspReport->defense = [];
        $oldEspReport->research = [];
        $oldEspReport->resources = [];
        $oldEspReport->created_at = Date::now()->subDays(8);
        $oldEspReport->updated_at = Date::now()->subDays(8);
        $oldEspReport->save();

        $oldMessage = new Message();
        $oldMessage->user_id = $player->getId();
        $oldMessage->key = 'espionage_report';
        $oldMessage->params = [];
        $oldMessage->espionage_report_id = $oldEspReport->id;
        $oldMessage->created_at = Date::now()->subDays(8);
        $oldMessage->updated_at = Date::now()->subDays(8);
        $oldMessage->save();

        // 2. Create a recent message (12 hours old, within default 1-day bot retention)
        $recentMessage = new Message();
        $recentMessage->user_id = $player->getId();
        $recentMessage->key = 'welcome_message';
        $recentMessage->params = [];
        $recentMessage->created_at = Date::now()->subHours(12);
        $recentMessage->updated_at = Date::now()->subHours(12);
        $recentMessage->save();

        // 3. Create an old chat message
        $oldChat = new ChatMessage();
        $oldChat->sender_id = $player->getId();
        $oldChat->message = 'Old alliance chat';
        $oldChat->created_at = Date::now()->subDays(9);
        $oldChat->updated_at = Date::now()->subDays(9);
        $oldChat->save();

        // Run scheduler command with --days=7
        Artisan::call('ogamex:scheduler:delete-old-messages', ['--days' => 7]);

        // Assert old message and report were deleted
        $this->assertNull(Message::find($oldMessage->id));
        $this->assertNull(EspionageReport::find($oldEspReport->id));
        $this->assertNull(ChatMessage::find($oldChat->id));

        // Assert recent message still exists
        $this->assertNotNull(Message::find($recentMessage->id));
    }
}

<?php

namespace OGame\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Models\Auction;
use OGame\Models\AuctionBid;
use OGame\Models\Resources;

class AuctioneerService
{
    /**
     * Ratio for resource valuation in auction points:
     * Metal: 1
     * Crystal: 1.5
     * Deuterium: 3
     */
    public const METAL_RATIO = 1.0;
    public const CRYSTAL_RATIO = 1.5;
    public const DEUTERIUM_RATIO = 3.0;
    public const MINIMUM_INITIAL_BID = 1000;
    public const MINIMUM_INCREMENT = 1000;
    public const AUCTION_DURATION_MINUTES = 35;

    public function __construct(
        protected ItemService $itemService
    ) {
    }

    /**
     * Calculate bid points from resources.
     *
     * @param int $metal
     * @param int $crystal
     * @param int $deuterium
     * @return int
     */
    public function calculateBidPoints(int $metal, int $crystal, int $deuterium): int
    {
        return (int)floor($metal * self::METAL_RATIO + $crystal * self::CRYSTAL_RATIO + $deuterium * self::DEUTERIUM_RATIO);
    }

    /**
     * Get or create the currently active auction.
     *
     * @return Auction
     */
    public function getCurrentAuction(): Auction
    {
        $this->resolveExpiredAuctions();

        $auction = Auction::where('is_finished', false)
            ->where('end_time', '>', Date::now())
            ->orderBy('id', 'desc')
            ->first();

        if ($auction === null) {
            $auction = $this->createNextAuction();
        }

        return $auction;
    }

    /**
     * Resolve any finished auctions and grant items to winners.
     *
     * @return void
     */
    public function resolveExpiredAuctions(): void
    {
        $expiredAuctions = Auction::where('is_finished', false)
            ->where('end_time', '<=', Date::now())
            ->get();

        foreach ($expiredAuctions as $auction) {
            DB::transaction(function () use ($auction) {
                $auction->is_finished = true;
                $auction->save();

                if ($auction->highest_bidder_user_id !== null) {
                    $this->itemService->addItemToUser($auction->highest_bidder_user_id, $auction->item_ref, 1);
                }
            });
        }
    }

    /**
     * Create the next auction with a random item.
     *
     * @return Auction
     */
    public function createNextAuction(): Auction
    {
        $item = $this->itemService->getRandomItem();
        $now = Date::now();
        $duration = self::AUCTION_DURATION_MINUTES + mt_rand(-5, 10);

        return Auction::create([
            'item_ref' => $item['ref'],
            'item_type' => $item['name_key'],
            'tier' => $item['tier_key'],
            'current_bid' => 0,
            'highest_bidder_user_id' => null,
            'highest_bidder_name' => null,
            'start_time' => $now,
            'end_time' => $now->copy()->addMinutes($duration),
            'is_finished' => false,
        ]);
    }

    /**
     * Place a bid on the current auction.
     *
     * @param PlayerService $player
     * @param int $metal
     * @param int $crystal
     * @param int $deuterium
     * @return array{success: bool, message: string}
     */
    public function placeBid(PlayerService $player, int $metal, int $crystal, int $deuterium): array
    {
        $this->getCurrentAuction();

        $metal = max(0, $metal);
        $crystal = max(0, $crystal);
        $deuterium = max(0, $deuterium);

        $bidPoints = $this->calculateBidPoints($metal, $crystal, $deuterium);

        if ($bidPoints <= 0) {
            return [
                'success' => false,
                'message' => __('t_merchant.error_enter_valid_bid'),
            ];
        }

        $planet = $player->planets->current();
        $planetResources = $planet->getResources();

        if (
            $planetResources->metal->get() < $metal ||
            $planetResources->crystal->get() < $crystal ||
            $planetResources->deuterium->get() < $deuterium
        ) {
            return [
                'success' => false,
                'message' => __('t_merchant.not_enough_resources'),
            ];
        }

        return DB::transaction(function () use ($player, $planet, $metal, $crystal, $deuterium, $bidPoints) {
            $auction = Auction::where('is_finished', false)
                ->where('end_time', '>', Date::now())
                ->lockForUpdate()
                ->orderBy('id', 'desc')
                ->first();

            if ($auction === null) {
                return [
                    'success' => false,
                    'message' => __('t_merchant.auction_ended'),
                ];
            }

            $currentBid = $auction->current_bid;
            $minRequiredBid = ($currentBid === 0) ? self::MINIMUM_INITIAL_BID : ($currentBid + self::MINIMUM_INCREMENT);

            if ($bidPoints < $minRequiredBid) {
                return [
                    'success' => false,
                    'message' => __('t_merchant.bid_too_low', ['min' => number_format($minRequiredBid, 0, ',', '.')]),
                ];
            }

            // Deduct resources from planet
            $planet->deductResources(new Resources($metal, $crystal, $deuterium, 0));

            // Update auction
            $user = $player->getUser();
            $auction->current_bid = $bidPoints;
            $auction->highest_bidder_user_id = $user->id;
            $auction->highest_bidder_name = $user->username;
            $auction->save();

            // Record bid
            AuctionBid::create([
                'auction_id' => $auction->id,
                'user_id' => $user->id,
                'planet_id' => $planet->getPlanetId(),
                'metal_bid' => $metal,
                'crystal_bid' => $crystal,
                'deuterium_bid' => $deuterium,
                'total_bid_value' => $bidPoints,
                'bid_time' => Date::now(),
            ]);

            return [
                'success' => true,
                'message' => __('t_merchant.bid_placed_success', ['points' => number_format($bidPoints, 0, ',', '.')]),
            ];
        });
    }

    /**
     * Get human-friendly time remaining description matching OGame conventions.
     *
     * @param Auction $auction
     * @return string
     */
    public function getTimeRemainingDescription(Auction $auction): string
    {
        $now = Date::now();
        $diffInSeconds = $now->diffInSeconds($auction->end_time, false);

        if ($diffInSeconds <= 0) {
            return __('t_merchant.auction_almost_finished');
        }

        $minutes = ceil($diffInSeconds / 60);

        if ($minutes > 20) {
            return __('t_merchant.auction_time_about_30m');
        }
        if ($minutes > 10) {
            return __('t_merchant.auction_time_about_15m');
        }
        if ($minutes > 5) {
            return __('t_merchant.auction_time_about_10m');
        }
        if ($minutes > 2) {
            return __('t_merchant.auction_time_about_5m');
        }

        return __('t_merchant.auction_almost_finished');
    }

    /**
     * Get recent bids for the auction.
     *
     * @param int $auctionId
     * @param int $limit
     * @return Collection<int, AuctionBid>
     */
    public function getBidHistory(int $auctionId, int $limit = 10)
    {
        return AuctionBid::with('user')
            ->where('auction_id', $auctionId)
            ->orderBy('id', 'desc')
            ->limit($limit)
            ->get();
    }
}

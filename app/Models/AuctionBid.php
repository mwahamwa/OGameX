<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Class AuctionBid
 *
 * @property int $id
 * @property int $auction_id
 * @property int $user_id
 * @property int|null $planet_id
 * @property int $metal_bid
 * @property int $crystal_bid
 * @property int $deuterium_bid
 * @property int $total_bid_value
 * @property Carbon $bid_time
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Auction $auction
 * @property-read User $user
 */
#[Fillable([
    'auction_id',
    'user_id',
    'planet_id',
    'metal_bid',
    'crystal_bid',
    'deuterium_bid',
    'total_bid_value',
    'bid_time',
])]
#[Table(name: 'auction_bids')]
class AuctionBid extends Model
{
    /**
     * Get the auction for this bid.
     *
     * @return BelongsTo<Auction, $this>
     */
    public function auction(): BelongsTo
    {
        return $this->belongsTo(Auction::class);
    }

    /**
     * Get the user who placed the bid.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'auction_id' => 'integer',
            'user_id' => 'integer',
            'planet_id' => 'integer',
            'metal_bid' => 'integer',
            'crystal_bid' => 'integer',
            'deuterium_bid' => 'integer',
            'total_bid_value' => 'integer',
            'bid_time' => 'datetime',
        ];
    }
}

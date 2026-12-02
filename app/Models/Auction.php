<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Class Auction
 *
 * @property int $id
 * @property string $item_ref
 * @property string $item_type
 * @property string $tier
 * @property int $current_bid
 * @property int|null $highest_bidder_user_id
 * @property string|null $highest_bidder_name
 * @property Carbon $start_time
 * @property Carbon $end_time
 * @property bool $is_finished
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $highestBidder
 * @property-read Collection<int, AuctionBid> $bids
 */
#[Fillable([
    'item_ref',
    'item_type',
    'tier',
    'current_bid',
    'highest_bidder_user_id',
    'highest_bidder_name',
    'start_time',
    'end_time',
    'is_finished',
])]
#[Table(name: 'auctions')]
class Auction extends Model
{
    /**
     * Get the highest bidder user.
     *
     * @return BelongsTo<User, $this>
     */
    public function highestBidder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'highest_bidder_user_id');
    }

    /**
     * Get the bids placed on this auction.
     *
     * @return HasMany<AuctionBid, $this>
     */
    public function bids(): HasMany
    {
        return $this->hasMany(AuctionBid::class, 'auction_id')->orderBy('id', 'desc');
    }

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'current_bid' => 'integer',
            'highest_bidder_user_id' => 'integer',
            'start_time' => 'datetime',
            'end_time' => 'datetime',
            'is_finished' => 'boolean',
        ];
    }
}

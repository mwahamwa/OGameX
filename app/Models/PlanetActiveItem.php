<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $planet_id
 * @property int $user_id
 * @property string $item_ref
 * @property string $item_type
 * @property string|null $tier
 * @property int $percentage
 * @property int $time_start
 * @property int $time_end
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Planet $planet
 * @property-read User $user
 * @method static Builder|PlanetActiveItem newModelQuery()
 * @method static Builder|PlanetActiveItem newQuery()
 * @method static Builder|PlanetActiveItem query()
 * @mixin \Eloquent
 */
#[Fillable([
    'planet_id',
    'user_id',
    'item_ref',
    'item_type',
    'tier',
    'percentage',
    'time_start',
    'time_end',
])]
#[Table(name: 'planet_active_items')]
class PlanetActiveItem extends Model
{
    /**
     * Get the planet associated with this active item.
     *
     * @return BelongsTo<Planet, $this>
     */
    public function planet(): BelongsTo
    {
        return $this->belongsTo(Planet::class);
    }

    /**
     * Get the user that owns this active item.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Check if the active item is currently still running.
     */
    public function isActive(): bool
    {
        return $this->time_end > time();
    }

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'planet_id' => 'integer',
            'user_id' => 'integer',
            'percentage' => 'integer',
            'time_start' => 'integer',
            'time_end' => 'integer',
        ];
    }
}

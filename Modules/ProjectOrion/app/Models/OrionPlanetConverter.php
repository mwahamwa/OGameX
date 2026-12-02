<?php

namespace Modules\ProjectOrion\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use OGame\Models\Planet;
use OGame\Models\User;

/**
 * @property int $id
 * @property int $planet_id
 * @property int $user_id
 * @property string|null $conversion_resource
 * @property int $conversion_rate_percent
 * @property int $last_converted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Planet $planet
 * @property-read User $user
 */
#[Fillable([
    'planet_id',
    'user_id',
    'conversion_resource',
    'conversion_rate_percent',
    'last_converted_at',
])]
#[Table(name: 'orion_planet_converters')]
class OrionPlanetConverter extends Model
{
    /**
     * @return BelongsTo<Planet, $this>
     */
    public function planet(): BelongsTo
    {
        return $this->belongsTo(Planet::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'planet_id' => 'integer',
            'user_id' => 'integer',
            'conversion_rate_percent' => 'integer',
            'last_converted_at' => 'integer',
        ];
    }
}

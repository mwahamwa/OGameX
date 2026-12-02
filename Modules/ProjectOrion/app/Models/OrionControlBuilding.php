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
 * @property int $user_id
 * @property string $building_key
 * @property int $level
 * @property int|null $upgrading_planet_id
 * @property int|null $upgrade_started_at
 * @property int|null $upgrade_ends_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 * @property-read Planet|null $upgradingPlanet
 */
#[Fillable([
    'user_id',
    'building_key',
    'level',
    'upgrading_planet_id',
    'upgrade_started_at',
    'upgrade_ends_at',
])]
#[Table(name: 'orion_control_buildings')]
class OrionControlBuilding extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Planet, $this>
     */
    public function upgradingPlanet(): BelongsTo
    {
        return $this->belongsTo(Planet::class, 'upgrading_planet_id');
    }

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'level' => 'integer',
            'upgrading_planet_id' => 'integer',
            'upgrade_started_at' => 'integer',
            'upgrade_ends_at' => 'integer',
        ];
    }
}

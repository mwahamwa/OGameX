<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $planet_id
 * @property int $alliance_id
 * @property int $level
 * @property bool $is_active
 * @property int $range_systems
 * @property int $speed_bonus_percent
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Planet $planet
 * @property-read Alliance $alliance
 */
#[Fillable([
    'planet_id',
    'alliance_id',
    'level',
    'is_active',
    'range_systems',
    'speed_bonus_percent',
])]
class AllianceJumpBeacon extends Model
{
    use HasFactory;

    /**
     * Get the planet.
     */
    public function planet(): BelongsTo
    {
        return $this->belongsTo(Planet::class, 'planet_id');
    }

    /**
     * Get the alliance.
     */
    public function alliance(): BelongsTo
    {
        return $this->belongsTo(Alliance::class, 'alliance_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'planet_id' => 'integer',
            'alliance_id' => 'integer',
            'level' => 'integer',
            'is_active' => 'boolean',
            'range_systems' => 'integer',
            'speed_bonus_percent' => 'integer',
        ];
    }
}

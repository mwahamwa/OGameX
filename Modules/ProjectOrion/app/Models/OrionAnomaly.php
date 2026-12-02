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
 * @property int|null $group_id
 * @property int $galaxy
 * @property int $system
 * @property int $position
 * @property int $level
 * @property string $mode
 * @property string $mission_archetype
 * @property int $total_waves
 * @property int $current_wave
 * @property string $status
 * @property array<int, array<string, mixed>> $waves_payload
 * @property array<string, mixed> $rewards_payload
 * @property float $scan_lithium_cost
 * @property float $claim_lithium_cost
 * @property array<string, int>|null $active_fleet_ships
 * @property int|null $active_planet_id
 * @property int|null $active_user_id
 * @property Carbon|null $wave_resolves_at
 * @property Carbon $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 * @property-read OrionGroup|null $group
 * @property-read Planet|null $activePlanet
 * @property-read User|null $activeUser
 */
#[Fillable([
    'user_id',
    'group_id',
    'galaxy',
    'system',
    'position',
    'level',
    'mode',
    'mission_archetype',
    'total_waves',
    'current_wave',
    'status',
    'waves_payload',
    'rewards_payload',
    'scan_lithium_cost',
    'claim_lithium_cost',
    'active_fleet_ships',
    'active_planet_id',
    'active_user_id',
    'wave_resolves_at',
    'expires_at',
])]
#[Table(name: 'orion_anomalies')]
class OrionAnomaly extends Model
{
    public const MODE_PVE = 'pve';
    public const MODE_PVP = 'pvp';

    public const STATUS_DISCOVERED = 'discovered';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CLAIMED = 'claimed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_INTERCEPTED = 'intercepted';

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<OrionGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(OrionGroup::class, 'group_id');
    }

    /**
     * @return BelongsTo<Planet, $this>
     */
    public function activePlanet(): BelongsTo
    {
        return $this->belongsTo(Planet::class, 'active_planet_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function activeUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'active_user_id');
    }

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'group_id' => 'integer',
            'galaxy' => 'integer',
            'system' => 'integer',
            'position' => 'integer',
            'level' => 'integer',
            'total_waves' => 'integer',
            'current_wave' => 'integer',
            'waves_payload' => 'array',
            'rewards_payload' => 'array',
            'scan_lithium_cost' => 'float',
            'claim_lithium_cost' => 'float',
            'active_fleet_ships' => 'array',
            'active_planet_id' => 'integer',
            'active_user_id' => 'integer',
            'wave_resolves_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }
}

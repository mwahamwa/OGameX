<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Class LifeformDiscoveryLog
 *
 * @property int $id
 * @property int $user_id
 * @property int $galaxy
 * @property int $system
 * @property int $position
 * @property string $result_type
 * @property int $amount
 * @property int|null $discovered_species
 * @property string $created_at
 * @property-read User $user
 */
#[Fillable([
    'user_id',
    'galaxy',
    'system',
    'position',
    'result_type',
    'amount',
    'discovered_species',
    'created_at',
])]
#[Table(name: 'lifeform_discovery_logs')]
#[WithoutTimestamps]
class LifeformDiscoveryLog extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

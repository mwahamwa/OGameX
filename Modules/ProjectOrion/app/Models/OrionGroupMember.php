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
 * @property int $group_id
 * @property int $user_id
 * @property int|null $planet_id
 * @property array<string, int>|null $committed_ships
 * @property string $role
 * @property Carbon|null $joined_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read OrionGroup $group
 * @property-read User $user
 * @property-read Planet|null $planet
 */
#[Fillable([
    'group_id',
    'user_id',
    'planet_id',
    'committed_ships',
    'role',
    'joined_at',
])]
#[Table(name: 'orion_group_members')]
class OrionGroupMember extends Model
{
    /**
     * @return BelongsTo<OrionGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(OrionGroup::class, 'group_id');
    }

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
    public function planet(): BelongsTo
    {
        return $this->belongsTo(Planet::class);
    }

    protected function casts(): array
    {
        return [
            'group_id' => 'integer',
            'user_id' => 'integer',
            'planet_id' => 'integer',
            'committed_ships' => 'array',
            'joined_at' => 'datetime',
        ];
    }
}

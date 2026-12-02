<?php

namespace Modules\ProjectOrion\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use OGame\Models\Planet;
use OGame\Models\User;

/**
 * @property int $id
 * @property int $leader_user_id
 * @property int|null $planet_id
 * @property string $name
 * @property string $invite_code
 * @property int $max_members
 * @property string $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $leader
 * @property-read Planet|null $planet
 * @property-read Collection<int, OrionGroupMember> $members
 */
#[Fillable([
    'leader_user_id',
    'planet_id',
    'name',
    'invite_code',
    'max_members',
    'status',
])]
#[Table(name: 'orion_groups')]
class OrionGroup extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_DISBANDED = 'disbanded';

    /**
     * @return BelongsTo<User, $this>
     */
    public function leader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'leader_user_id');
    }

    /**
     * @return BelongsTo<Planet, $this>
     */
    public function planet(): BelongsTo
    {
        return $this->belongsTo(Planet::class);
    }

    /**
     * @return HasMany<OrionGroupMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(OrionGroupMember::class, 'group_id');
    }

    protected function casts(): array
    {
        return [
            'leader_user_id' => 'integer',
            'planet_id' => 'integer',
            'max_members' => 'integer',
        ];
    }
}

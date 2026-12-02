<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Class HallOfFameEntry
 *
 * @property int $id
 * @property int $battle_report_id
 * @property int $units_destroyed_total
 * @property int $units_destroyed_attacker
 * @property int $units_destroyed_defender
 * @property int $debris_metal
 * @property int $debris_crystal
 * @property int $debris_total
 * @property int $loot_metal
 * @property int $loot_crystal
 * @property int $loot_deuterium
 * @property int $loot_total
 * @property string $combat_type
 * @property int $tier
 * @property array<int> $attacker_user_ids
 * @property array<int> $defender_user_ids
 * @property array<string> $attacker_names
 * @property array<string> $defender_names
 * @property array<string>|null $attacker_alliances
 * @property array<string>|null $defender_alliances
 * @property int $coordinates_galaxy
 * @property int $coordinates_system
 * @property int $coordinates_position
 * @property int $planet_type
 * @property Carbon $battle_date
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read BattleReport $battleReport
 * @method static Builder|HallOfFameEntry forUser(int $userId)
 * @method static Builder|HallOfFameEntry ofType(string $type)
 * @method static Builder|HallOfFameEntry ofTier(int $tier)
 * @mixin \Eloquent
 */
#[Fillable([
    'battle_report_id',
    'units_destroyed_total',
    'units_destroyed_attacker',
    'units_destroyed_defender',
    'debris_metal',
    'debris_crystal',
    'debris_total',
    'loot_metal',
    'loot_crystal',
    'loot_deuterium',
    'loot_total',
    'combat_type',
    'tier',
    'attacker_user_ids',
    'defender_user_ids',
    'attacker_names',
    'defender_names',
    'attacker_alliances',
    'defender_alliances',
    'coordinates_galaxy',
    'coordinates_system',
    'coordinates_position',
    'planet_type',
    'battle_date',
])]
#[Table(name: 'hall_of_fame_entries')]
class HallOfFameEntry extends Model
{
    /**
     * Get the associated BattleReport.
     *
     * @return BelongsTo<BattleReport, $this>
     */
    public function battleReport(): BelongsTo
    {
        return $this->belongsTo(BattleReport::class, 'battle_report_id');
    }

    /**
     * Scope a query to include battles involving a specific user (attacker or defender).
     *
     * @param Builder<HallOfFameEntry> $query
     * @param int $userId
     * @return Builder<HallOfFameEntry>
     */
    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where(function (Builder $q) use ($userId) {
            $q->whereJsonContains('attacker_user_ids', $userId)
              ->orWhereJsonContains('defender_user_ids', $userId);
        });
    }

    /**
     * Scope a query by combat type.
     *
     * @param Builder<HallOfFameEntry> $query
     * @param string $type
     * @return Builder<HallOfFameEntry>
     */
    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('combat_type', $type);
    }

    /**
     * Scope a query by tier.
     *
     * @param Builder<HallOfFameEntry> $query
     * @param int $tier
     * @return Builder<HallOfFameEntry>
     */
    public function scopeOfTier(Builder $query, int $tier): Builder
    {
        return $query->where('tier', $tier);
    }

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attacker_user_ids' => 'array',
            'defender_user_ids' => 'array',
            'attacker_names' => 'array',
            'defender_names' => 'array',
            'attacker_alliances' => 'array',
            'defender_alliances' => 'array',
            'battle_date' => 'datetime',
            'units_destroyed_total' => 'integer',
            'units_destroyed_attacker' => 'integer',
            'units_destroyed_defender' => 'integer',
            'debris_metal' => 'integer',
            'debris_crystal' => 'integer',
            'debris_total' => 'integer',
            'loot_metal' => 'integer',
            'loot_crystal' => 'integer',
            'loot_deuterium' => 'integer',
            'loot_total' => 'integer',
            'tier' => 'integer',
            'coordinates_galaxy' => 'integer',
            'coordinates_system' => 'integer',
            'coordinates_position' => 'integer',
            'planet_type' => 'integer',
        ];
    }
}

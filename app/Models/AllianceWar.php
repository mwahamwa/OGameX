<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Bots\Services\BotCombatService;

/**
 * @property int $id
 * @property int $attacker_alliance_id
 * @property int $defender_alliance_id
 * @property string $status
 * @property string|null $reason
 * @property int $attacker_damage_points
 * @property int $defender_damage_points
 * @property float $attacker_raided_metal
 * @property float $attacker_raided_crystal
 * @property float $attacker_raided_deuterium
 * @property float $defender_raided_metal
 * @property float $defender_raided_crystal
 * @property float $defender_raided_deuterium
 * @property int $battles_count
 * @property int|null $winner_alliance_id
 * @property Carbon $declared_at
 * @property Carbon|null $ended_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Alliance $attackerAlliance
 * @property-read Alliance $defenderAlliance
 * @property-read Alliance|null $winnerAlliance
 */
#[Fillable([
    'attacker_alliance_id',
    'defender_alliance_id',
    'status',
    'reason',
    'attacker_damage_points',
    'defender_damage_points',
    'attacker_raided_metal',
    'attacker_raided_crystal',
    'attacker_raided_deuterium',
    'defender_raided_metal',
    'defender_raided_crystal',
    'defender_raided_deuterium',
    'battles_count',
    'winner_alliance_id',
    'declared_at',
    'ended_at',
])]
class AllianceWar extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::saved(static function (AllianceWar $war): void {
            if (class_exists(BotCombatService::class)) {
                BotCombatService::clearCache();
            }
        });

        static::deleted(static function (AllianceWar $war): void {
            if (class_exists(BotCombatService::class)) {
                BotCombatService::clearCache();
            }
        });
    }

    /**
     * Get the attacker alliance.
     */
    public function attackerAlliance(): BelongsTo
    {
        return $this->belongsTo(Alliance::class, 'attacker_alliance_id');
    }

    /**
     * Get the defender alliance.
     */
    public function defenderAlliance(): BelongsTo
    {
        return $this->belongsTo(Alliance::class, 'defender_alliance_id');
    }

    /**
     * Get the winning alliance.
     */
    public function winnerAlliance(): BelongsTo
    {
        return $this->belongsTo(Alliance::class, 'winner_alliance_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attacker_damage_points' => 'integer',
            'defender_damage_points' => 'integer',
            'attacker_raided_metal' => 'float',
            'attacker_raided_crystal' => 'float',
            'attacker_raided_deuterium' => 'float',
            'defender_raided_metal' => 'float',
            'defender_raided_crystal' => 'float',
            'defender_raided_deuterium' => 'float',
            'battles_count' => 'integer',
            'declared_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }
}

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
 * @property int $alliance_1_id
 * @property int $alliance_2_id
 * @property string $type
 * @property string $status
 * @property int $initiated_by_alliance_id
 * @property Carbon|null $activated_at
 * @property Carbon|null $ended_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Alliance $alliance1
 * @property-read Alliance $alliance2
 * @property-read Alliance $initiatedByAlliance
 */
#[Fillable([
    'alliance_1_id',
    'alliance_2_id',
    'type',
    'status',
    'initiated_by_alliance_id',
    'activated_at',
    'ended_at',
])]
class AlliancePact extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::saved(static function (AlliancePact $pact): void {
            if (class_exists(BotCombatService::class)) {
                BotCombatService::clearCache();
            }
        });

        static::deleted(static function (AlliancePact $pact): void {
            if (class_exists(BotCombatService::class)) {
                BotCombatService::clearCache();
            }
        });
    }

    /**
     * Get first alliance.
     */
    public function alliance1(): BelongsTo
    {
        return $this->belongsTo(Alliance::class, 'alliance_1_id');
    }

    /**
     * Get second alliance.
     */
    public function alliance2(): BelongsTo
    {
        return $this->belongsTo(Alliance::class, 'alliance_2_id');
    }

    /**
     * Get initiating alliance.
     */
    public function initiatedByAlliance(): BelongsTo
    {
        return $this->belongsTo(Alliance::class, 'initiated_by_alliance_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'activated_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }
}

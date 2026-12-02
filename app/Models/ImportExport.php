<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Class ImportExport
 *
 * @property int $id
 * @property int $user_id
 * @property string $date
 * @property string $item_ref
 * @property string $item_type
 * @property string $tier
 * @property int $cost_metal
 * @property int $cost_crystal
 * @property int $cost_deuterium
 * @property bool $is_bought
 * @property int $reroll_count
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 */
#[Fillable([
    'user_id',
    'date',
    'item_ref',
    'item_type',
    'tier',
    'cost_metal',
    'cost_crystal',
    'cost_deuterium',
    'is_bought',
    'reroll_count',
])]
#[Table(name: 'import_exports')]
class ImportExport extends Model
{
    /**
     * Get the user that owns this daily import/export record.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'cost_metal' => 'integer',
            'cost_crystal' => 'integer',
            'cost_deuterium' => 'integer',
            'is_bought' => 'boolean',
            'reroll_count' => 'integer',
        ];
    }
}

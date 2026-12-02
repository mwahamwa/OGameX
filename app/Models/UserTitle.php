<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Tournaments\Models\TournamentSeason;

/**
 * @property int $id
 * @property int $user_id
 * @property string $title_key
 * @property int|null $season_id
 * @property bool $is_active
 * @property Carbon $awarded_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 * @property-read TournamentSeason|null $season
 */
#[Fillable([
    'user_id',
    'title_key',
    'season_id',
    'is_active',
    'awarded_at',
])]
class UserTitle extends Model
{
    use HasFactory;

    /**
     * Get the user.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get the season.
     */
    public function season(): BelongsTo
    {
        return $this->belongsTo(TournamentSeason::class, 'season_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'season_id' => 'integer',
            'is_active' => 'boolean',
            'awarded_at' => 'datetime',
        ];
    }
}

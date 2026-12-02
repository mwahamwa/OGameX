<?php

namespace Modules\Tournaments\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use OGame\Models\User;

/**
 * @property int $id
 * @property int $season_id
 * @property int $user_id
 * @property int $raid_points
 * @property int $destruction_points
 * @property int $debris_points
 * @property int $expedition_points
 * @property int $total_score
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TournamentSeason $season
 * @property-read User $user
 */
#[Fillable([
    'season_id',
    'user_id',
    'raid_points',
    'destruction_points',
    'debris_points',
    'expedition_points',
    'total_score',
])]
class TournamentScore extends Model
{
    use HasFactory;

    /**
     * Get the tournament season.
     */
    public function season(): BelongsTo
    {
        return $this->belongsTo(TournamentSeason::class, 'season_id');
    }

    /**
     * Get the user.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'season_id' => 'integer',
            'user_id' => 'integer',
            'raid_points' => 'integer',
            'destruction_points' => 'integer',
            'debris_points' => 'integer',
            'expedition_points' => 'integer',
            'total_score' => 'integer',
        ];
    }
}

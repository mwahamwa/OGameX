<?php

namespace Modules\Tournaments\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use OGame\Models\UserTitle;

/**
 * @property int $id
 * @property string $name
 * @property string $theme
 * @property string $status
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, TournamentScore> $scores
 * @property-read Collection<int, UserTitle> $titles
 */
#[Fillable([
    'name',
    'theme',
    'status',
    'starts_at',
    'ends_at',
])]
class TournamentSeason extends Model
{
    use HasFactory;

    /**
     * Get tournament scores for this season.
     */
    public function scores(): HasMany
    {
        return $this->hasMany(TournamentScore::class, 'season_id');
    }

    /**
     * Get titles awarded in this season.
     */
    public function titles(): HasMany
    {
        return $this->hasMany(UserTitle::class, 'season_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }
}

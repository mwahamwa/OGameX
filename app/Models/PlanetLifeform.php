<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use OGame\Enums\LifeformType;

/**
 * @property int $id
 * @property int $planet_id
 * @property LifeformType $lifeform_type
 * @property int $population
 * @property int $food
 * @property int $experience_points
 * @property array<int, int>|null $buildings
 * @property array<int, array{tech_id: int, level: int}>|null $techs
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Planet $planet
 * @method static Builder|PlanetLifeform newModelQuery()
 * @method static Builder|PlanetLifeform newQuery()
 * @method static Builder|PlanetLifeform query()
 * @mixin \Eloquent
 */
#[Table('planet_lifeforms')]
#[Fillable([
    'planet_id',
    'lifeform_type',
    'population',
    'food',
    'experience_points',
    'buildings',
    'techs',
])]
class PlanetLifeform extends Model
{
    /**
     * Get the planet that owns this lifeform record.
     *
     * @return BelongsTo<Planet, $this>
     */
    public function planet(): BelongsTo
    {
        return $this->belongsTo(Planet::class);
    }

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'lifeform_type' => LifeformType::class,
            'population' => 'integer',
            'food' => 'integer',
            'experience_points' => 'integer',
            'buildings' => 'array',
            'techs' => 'array',
        ];
    }
}

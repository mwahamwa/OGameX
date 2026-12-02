<?php

namespace Modules\ShipArchitect\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OGame\Models\Planet;

/**
 * @property int $id
 * @property int $planet_id
 * @property int $blueprint_id
 * @property int $amount
 */
class PlanetCustomShip extends Model
{
    use HasFactory;

    protected $table = 'planet_custom_ships';

    protected $fillable = [
        'planet_id',
        'blueprint_id',
        'amount',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'planet_id' => 'integer',
            'blueprint_id' => 'integer',
            'amount' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Planet, $this>
     */
    public function planet(): BelongsTo
    {
        return $this->belongsTo(Planet::class);
    }

    /**
     * @return BelongsTo<CustomShipBlueprint, $this>
     */
    public function blueprint(): BelongsTo
    {
        return $this->belongsTo(CustomShipBlueprint::class, 'blueprint_id');
    }
}

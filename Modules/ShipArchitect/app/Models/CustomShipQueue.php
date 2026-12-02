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
 * @property int $time_duration
 * @property int $time_start
 * @property int $time_end
 * @property int $time_progress
 * @property bool $processed
 */
class CustomShipQueue extends Model
{
    use HasFactory;

    protected $table = 'custom_ship_queues';

    protected $fillable = [
        'planet_id',
        'blueprint_id',
        'amount',
        'time_duration',
        'time_start',
        'time_end',
        'time_progress',
        'processed',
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
            'time_duration' => 'integer',
            'time_start' => 'integer',
            'time_end' => 'integer',
            'time_progress' => 'integer',
            'processed' => 'boolean',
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

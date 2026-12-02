<?php

namespace Modules\ShipArchitect\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OGame\Models\User;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $base_chassis
 * @property string $hull_module
 * @property string $weapon_module
 * @property string $engine_module
 * @property string $special_module
 * @property array<string, int>|null $rapidfire_settings
 * @property int $cost_metal
 * @property int $cost_crystal
 * @property int $cost_deuterium
 * @property int $cost_energy
 * @property int $structural_integrity
 * @property int $shield
 * @property int $attack
 * @property int $speed
 * @property int $capacity
 * @property int $fuel_consumption
 */
class CustomShipBlueprint extends Model
{
    use HasFactory;

    protected $table = 'custom_ship_blueprints';

    protected $fillable = [
        'user_id',
        'name',
        'base_chassis',
        'hull_module',
        'weapon_module',
        'engine_module',
        'special_module',
        'rapidfire_settings',
        'cost_metal',
        'cost_crystal',
        'cost_deuterium',
        'cost_energy',
        'structural_integrity',
        'shield',
        'attack',
        'speed',
        'capacity',
        'fuel_consumption',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rapidfire_settings' => 'array',
            'cost_metal' => 'integer',
            'cost_crystal' => 'integer',
            'cost_deuterium' => 'integer',
            'cost_energy' => 'integer',
            'structural_integrity' => 'integer',
            'shield' => 'integer',
            'attack' => 'integer',
            'speed' => 'integer',
            'capacity' => 'integer',
            'fuel_consumption' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<PlanetCustomShip, $this>
     */
    public function planetInventories(): HasMany
    {
        return $this->hasMany(PlanetCustomShip::class, 'blueprint_id');
    }
}

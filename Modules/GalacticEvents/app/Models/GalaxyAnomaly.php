<?php

namespace Modules\GalacticEvents\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Modules\GalacticEvents\Services\GalaxyAnomalyService;
use OGame\Models\User;

/**
 * Class GalaxyAnomaly
 *
 * Represents dynamic space events and anomalies occurring in solar systems.
 *
 * @property int $id
 * @property int $galaxy
 * @property int $system
 * @property int $position
 * @property string $type
 * @property int $intensity
 * @property array<string, mixed>|null $properties
 * @property bool $is_depleted
 * @property int|null $discovered_by_user_id
 * @property Carbon $starts_at
 * @property Carbon $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $discoveredBy
 * @method static Builder|GalaxyAnomaly active()
 * @method static Builder|GalaxyAnomaly forSystem(int $galaxy, int $system)
 * @method static Builder|GalaxyAnomaly forCoordinates(int $galaxy, int $system, int $position)
 * @method static Builder|GalaxyAnomaly notDepleted()
 * @method static Builder|GalaxyAnomaly ofType(string $type)
 * @mixin \Eloquent
 */
#[Table('galaxy_anomalies')]
#[Fillable([
    'galaxy',
    'system',
    'position',
    'type',
    'intensity',
    'properties',
    'is_depleted',
    'discovered_by_user_id',
    'starts_at',
    'expires_at',
])]
class GalaxyAnomaly extends Model
{
    public const TYPE_ANCIENT_WRECKAGE = 'ancient_wreckage';
    public const TYPE_SOLAR_FLARE = 'solar_flare';
    public const TYPE_ION_STORM = 'ion_storm';
    public const TYPE_GRAVITATIONAL_RIFT = 'gravitational_rift';

    /**
     * Invalidate request-level anomaly caches when anomalies are created, updated, or deleted.
     */
    protected static function booted(): void
    {
        static::saved(static fn () => GalaxyAnomalyService::clearCache());
        static::deleted(static fn () => GalaxyAnomalyService::clearCache());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'galaxy' => 'integer',
            'system' => 'integer',
            'position' => 'integer',
            'intensity' => 'integer',
            'properties' => 'array',
            'is_depleted' => 'boolean',
            'discovered_by_user_id' => 'integer',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * Get the user who explored/discovered this anomaly first.
     *
     * @return BelongsTo<User, $this>
     */
    public function discoveredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'discovered_by_user_id');
    }

    /**
     * Scope query to only include currently active anomalies.
     *
     * @param Builder<$this> $query
     * @return Builder<$this>
     */
    public function scopeActive(Builder $query): Builder
    {
        $now = Date::now();
        return $query->where('starts_at', '<=', $now)
            ->where('expires_at', '>', $now);
    }

    /**
     * Scope query to a specific solar system.
     *
     * @param Builder<$this> $query
     * @param int $galaxy
     * @param int $system
     * @return Builder<$this>
     */
    public function scopeForSystem(Builder $query, int $galaxy, int $system): Builder
    {
        return $query->where('galaxy', $galaxy)
            ->where('system', $system);
    }

    /**
     * Scope query to specific coordinates.
     *
     * @param Builder<$this> $query
     * @param int $galaxy
     * @param int $system
     * @param int $position
     * @return Builder<$this>
     */
    public function scopeForCoordinates(Builder $query, int $galaxy, int $system, int $position): Builder
    {
        return $query->where('galaxy', $galaxy)
            ->where('system', $system)
            ->where('position', $position);
    }

    /**
     * Scope query to anomalies that haven't been depleted yet.
     *
     * @param Builder<$this> $query
     * @return Builder<$this>
     */
    public function scopeNotDepleted(Builder $query): Builder
    {
        return $query->where('is_depleted', false);
    }

    /**
     * Scope query by anomaly type.
     *
     * @param Builder<$this> $query
     * @param string $type
     * @return Builder<$this>
     */
    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    /**
     * Whether this anomaly has expired.
     *
     * @return bool
     */
    public function isExpired(): bool
    {
        return $this->expires_at->lessThanOrEqualTo(Date::now());
    }

    /**
     * Whether this anomaly is currently active and not depleted.
     *
     * @return bool
     */
    public function isActiveAndAvailable(): bool
    {
        $now = Date::now();
        return !$this->is_depleted && $this->starts_at->lessThanOrEqualTo($now) && $this->expires_at->greaterThan($now);
    }

    /**
     * Mark this anomaly as discovered and depleted.
     *
     * @param int $userId
     * @return void
     */
    public function markAsDepleted(int $userId): void
    {
        $this->is_depleted = true;
        $this->discovered_by_user_id = $userId;
        $this->save();
    }
}

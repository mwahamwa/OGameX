<?php

namespace OGame\Services;

use Illuminate\Database\Eloquent\Collection;
use OGame\Models\Alliance;
use OGame\Models\AllianceJumpBeacon;
use OGame\Models\Planet\Coordinate;

class AllianceJumpBeaconService
{
    /**
     * Runtime static cache of active jump beacons keyed by alliance ID.
     *
     * @var array<int, Collection<int, AllianceJumpBeacon>>
     */
    private static array $activeBeaconsByAlliance = [];

    /**
     * Runtime static cache of jump beacons keyed by planet ID.
     *
     * @var array<int, AllianceJumpBeacon|null>
     */
    private static array $planetBeaconCache = [];

    /**
     * Clear active jump beacon cache for a specific alliance or all alliances.
     */
    public static function clearCache(int|null $allianceId = null): void
    {
        if ($allianceId !== null) {
            unset(self::$activeBeaconsByAlliance[$allianceId]);
        } else {
            self::$activeBeaconsByAlliance = [];
        }
        self::$planetBeaconCache = [];
    }

    /**
     * Retrieve active jump beacons for an alliance using the per-request static cache.
     *
     * @return Collection<int, AllianceJumpBeacon>
     */
    private function getActiveBeaconsForAlliance(int $allianceId): Collection
    {
        if (!isset(self::$activeBeaconsByAlliance[$allianceId])) {
            $beacons = AllianceJumpBeacon::with('planet')
                ->where('alliance_id', $allianceId)
                ->where('is_active', true)
                ->get();

            foreach ($beacons as $beacon) {
                self::$planetBeaconCache[$beacon->planet_id] = $beacon;
            }

            self::$activeBeaconsByAlliance[$allianceId] = $beacons;
        }

        return self::$activeBeaconsByAlliance[$allianceId];
    }

    /**
     * Deploy or upgrade an alliance jump beacon on a planet/moon.
     */
    public function deployBeacon(PlanetService $planet, Alliance $alliance, int $level = 1): AllianceJumpBeacon
    {
        $beacon = AllianceJumpBeacon::where('planet_id', $planet->getPlanetId())->first();

        if ($beacon === null) {
            $beacon = new AllianceJumpBeacon();
            $beacon->planet_id = $planet->getPlanetId();
            $beacon->alliance_id = $alliance->id;
        }

        $beacon->level = $level;
        $beacon->is_active = true;
        $beacon->range_systems = 50 * $level;
        $beacon->speed_bonus_percent = min(50, 20 + ($level * 5)); // 25% to 50%
        $beacon->save();
        self::clearCache($beacon->alliance_id);

        return $beacon;
    }

    /**
     * Remove / deactivate jump beacon on a planet.
     */
    public function removeBeacon(PlanetService $planet): bool
    {
        $beacon = AllianceJumpBeacon::where('planet_id', $planet->getPlanetId())->first();
        if ($beacon === null) {
            return false;
        }

        $beacon->delete();
        self::clearCache($beacon->alliance_id);

        return true;
    }

    /**
     * Get beacon for a planet.
     */
    public function getBeaconForPlanet(int $planetId): AllianceJumpBeacon|null
    {
        if (!array_key_exists($planetId, self::$planetBeaconCache)) {
            self::$planetBeaconCache[$planetId] = AllianceJumpBeacon::where('planet_id', $planetId)->first();
        }

        return self::$planetBeaconCache[$planetId];
    }

    /**
     * Check if a coordinate is covered by an active alliance jump beacon.
     */
    public function isCoordinateCoveredByAllianceBeacon(int $allianceId, Coordinate $coordinate): bool
    {
        $beacons = $this->getActiveBeaconsForAlliance($allianceId);

        foreach ($beacons as $beacon) {
            if (!$beacon->planet) {
                continue;
            }

            // Must be in same galaxy
            if ($beacon->planet->galaxy !== $coordinate->galaxy) {
                continue;
            }

            $diffSystems = abs($beacon->planet->system - $coordinate->system);
            if ($diffSystems <= $beacon->range_systems) {
                return true;
            }
        }

        return false;
    }

    /**
     * Calculate jump reduction speed factor (e.g. 0.70 for 30% reduction, or 1.0 for normal).
     */
    public function calculateJumpReductionFactor(PlanetService $fromPlanet, Coordinate $toCoordinate, string|null $missionType = null): float
    {
        $player = $fromPlanet->getPlayer();
        if ($player === null) {
            return 1.0;
        }

        $alliance = $player->getAlliance();
        if ($alliance === null) {
            return 1.0;
        }

        $fromCoord = $fromPlanet->getPlanetCoordinates();

        $fromCovered = $this->isCoordinateCoveredByAllianceBeacon($alliance->id, $fromCoord);
        $toCovered = $this->isCoordinateCoveredByAllianceBeacon($alliance->id, $toCoordinate);

        if ($fromCovered || $toCovered) {
            // Find highest bonus in active beacons
            $maxBonus = (int) $this->getActiveBeaconsForAlliance($alliance->id)->max('speed_bonus_percent');

            if ($maxBonus > 0) {
                $reduction = min(0.50, $maxBonus / 100);
                return 1.0 - $reduction;
            }
        }

        return 1.0;
    }
}

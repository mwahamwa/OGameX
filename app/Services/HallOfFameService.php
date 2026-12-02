<?php

namespace OGame\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use OGame\Models\BattleReport;
use OGame\Models\HallOfFameEntry;
use OGame\Models\User;

class HallOfFameService
{
    /**
     * Tier thresholds in destroyed units.
     */
    public const TIER_1_THRESHOLD = 1_000_000;    // 1M
    public const TIER_2_THRESHOLD = 10_000_000;   // 10M
    public const TIER_3_THRESHOLD = 50_000_000;   // 50M
    public const TIER_4_THRESHOLD = 100_000_000;  // 100M
    public const TIER_5_THRESHOLD = 500_000_000;  // 500M

    public function __construct(private SettingsService $settings)
    {
    }

    /**
     * Get the minimum units destroyed required for a battle to enter the Hall of Fame.
     *
     * @return int
     */
    public function getMinimumUnitsThreshold(): int
    {
        return (int) $this->settings->get('hall_of_fame_min_units', self::TIER_1_THRESHOLD);
    }

    /**
     * Calculate tier based on total units destroyed.
     *
     * @param int $totalUnitsDestroyed
     * @return int 1 to 5
     */
    public function calculateTier(int $totalUnitsDestroyed): int
    {
        if ($totalUnitsDestroyed >= self::TIER_5_THRESHOLD) {
            return 5;
        }
        if ($totalUnitsDestroyed >= self::TIER_4_THRESHOLD) {
            return 4;
        }
        if ($totalUnitsDestroyed >= self::TIER_3_THRESHOLD) {
            return 3;
        }
        if ($totalUnitsDestroyed >= self::TIER_2_THRESHOLD) {
            return 2;
        }

        return 1;
    }

    /**
     * Evaluate a battle report and record it to the Hall of Fame if it qualifies.
     *
     * @param BattleReport $battleReport
     * @param string $combatType 'attack_solo', 'attack_acs', 'acs_defend', 'moon_destruction'
     * @return HallOfFameEntry|null
     */
    public function evaluateAndRecord(BattleReport $battleReport, string $combatType = 'attack_solo'): HallOfFameEntry|null
    {
        $general = $battleReport->general ?? [];
        $attackerData = $battleReport->attacker ?? [];
        $defenderData = $battleReport->defender ?? [];

        $lossAttacker = (int) ($general['loss_units_attacker'] ?? $attackerData['resource_loss'] ?? 0);
        $lossDefender = (int) ($general['loss_units_defender'] ?? $defenderData['resource_loss'] ?? 0);
        $totalLoss = $lossAttacker + $lossDefender;

        $minThreshold = $this->getMinimumUnitsThreshold();
        if ($combatType !== 'moon_destruction' && $totalLoss < $minThreshold) {
            return null;
        }

        $debris = $battleReport->debris ?? [];
        $debrisMetal = (int) ($debris['metal'] ?? 0);
        $debrisCrystal = (int) ($debris['crystal'] ?? 0);
        $debrisTotal = (int) ($debris['total'] ?? ($debrisMetal + $debrisCrystal));

        $loot = $battleReport->loot ?? [];
        $lootMetal = (int) ($loot['metal'] ?? 0);
        $lootCrystal = (int) ($loot['crystal'] ?? 0);
        $lootDeuterium = (int) ($loot['deuterium'] ?? 0);
        $lootTotal = $lootMetal + $lootCrystal + $lootDeuterium;

        // Extract attacker participants
        $attackerIds = [];
        $attackerNames = [];
        $attackerAlliances = [];
        if (isset($attackerData[0]) && is_array($attackerData[0])) {
            foreach ($attackerData as $att) {
                $uid = (int) ($att['player_id'] ?? $att['user_id'] ?? 0);
                if ($uid > 0) {
                    $attackerIds[] = $uid;
                    $user = User::find($uid);
                    $name = $att['username'] ?? ($user !== null ? $user->username : ('Player ' . $uid));
                    $attackerNames[] = (string) $name;
                    if (!empty($att['alliance_tag'])) {
                        $attackerAlliances[] = (string) $att['alliance_tag'];
                    }
                }
            }
        } else {
            $uid = (int) ($attackerData['player_id'] ?? $attackerData['user_id'] ?? 0);
            if ($uid > 0) {
                $attackerIds[] = $uid;
                $user = User::find($uid);
                $name = $attackerData['username'] ?? ($user !== null ? $user->username : ('Player ' . $uid));
                $attackerNames[] = (string) $name;
                if (!empty($attackerData['alliance_tag'])) {
                    $attackerAlliances[] = (string) $attackerData['alliance_tag'];
                }
            }
        }

        // Extract defender participants
        $defenderIds = [];
        $defenderNames = [];
        $defenderAlliances = [];
        if (isset($defenderData[0]) && is_array($defenderData[0])) {
            foreach ($defenderData as $def) {
                $uid = (int) ($def['player_id'] ?? $def['user_id'] ?? 0);
                if ($uid > 0) {
                    $defenderIds[] = $uid;
                    $user = User::find($uid);
                    $name = $def['username'] ?? ($user !== null ? $user->username : ('Player ' . $uid));
                    $defenderNames[] = (string) $name;
                    if (!empty($def['alliance_tag'])) {
                        $defenderAlliances[] = (string) $def['alliance_tag'];
                    }
                }
            }
        } else {
            $uid = (int) ($defenderData['player_id'] ?? $defenderData['user_id'] ?? $battleReport->planet_user_id ?? 0);
            if ($uid > 0) {
                $defenderIds[] = $uid;
                $user = User::find($uid);
                $name = $defenderData['username'] ?? ($user !== null ? $user->username : ('Player ' . $uid));
                $defenderNames[] = (string) $name;
                if (!empty($defenderData['alliance_tag'])) {
                    $defenderAlliances[] = (string) $defenderData['alliance_tag'];
                }
            }
        }

        // Do not record pure bot vs bot battles into Hall of Fame
        $hasHuman = false;
        foreach (array_unique(array_merge($attackerIds, $defenderIds)) as $participantId) {
            $pUser = User::find($participantId);
            if ($pUser !== null && !$pUser->isBot()) {
                $hasHuman = true;
                break;
            }
        }
        if (!$hasHuman) {
            return null;
        }

        // Determine coordinates
        $coordsGalaxy = (int) ($battleReport->planet_galaxy ?? 1);
        $coordsSystem = (int) ($battleReport->planet_system ?? 1);
        $coordsPosition = (int) ($battleReport->planet_position ?? 1);
        $planetType = (int) ($battleReport->planet_type ?? 1);

        $battleDate = $battleReport->created_at ?? Date::now();

        return HallOfFameEntry::updateOrCreate(
            ['battle_report_id' => $battleReport->id],
            [
                'units_destroyed_total' => $totalLoss,
                'units_destroyed_attacker' => $lossAttacker,
                'units_destroyed_defender' => $lossDefender,
                'debris_metal' => $debrisMetal,
                'debris_crystal' => $debrisCrystal,
                'debris_total' => $debrisTotal,
                'loot_metal' => $lootMetal,
                'loot_crystal' => $lootCrystal,
                'loot_deuterium' => $lootDeuterium,
                'loot_total' => $lootTotal,
                'combat_type' => $combatType,
                'tier' => $this->calculateTier($totalLoss),
                'attacker_user_ids' => array_values(array_unique($attackerIds)),
                'defender_user_ids' => array_values(array_unique($defenderIds)),
                'attacker_names' => array_values(array_unique($attackerNames)),
                'defender_names' => array_values(array_unique($defenderNames)),
                'attacker_alliances' => array_values(array_unique($attackerAlliances)),
                'defender_alliances' => array_values(array_unique($defenderAlliances)),
                'coordinates_galaxy' => $coordsGalaxy,
                'coordinates_system' => $coordsSystem,
                'coordinates_position' => $coordsPosition,
                'planet_type' => $planetType,
                'battle_date' => $battleDate,
            ]
        );
    }

    /**
     * Get Top Hall of Fame entries with filters.
     *
     * @param string $filter 'all', 'month', 'solo', 'acs', 'moon', 'mine'
     * @param int $limit
     * @param int|null $userId
     * @return Collection<int, HallOfFameEntry>
     */
    public function getTopBattles(string $filter = 'all', int $limit = 50, int|null $userId = null): Collection
    {
        $query = HallOfFameEntry::query()->with('battleReport');

        if ($filter === 'month') {
            $query->where('battle_date', '>=', Date::now()->subDays(30));
        } elseif ($filter === 'solo') {
            $query->where('combat_type', 'attack_solo');
        } elseif ($filter === 'acs') {
            $query->whereIn('combat_type', ['attack_acs', 'acs_defend']);
        } elseif ($filter === 'moon') {
            $query->where('combat_type', 'moon_destruction');
        } elseif ($filter === 'mine' && $userId !== null) {
            $query->forUser($userId);
        }

        return $query->orderByDesc('units_destroyed_total')
            ->latest('battle_date')
            ->limit($limit)
            ->get();
    }
}

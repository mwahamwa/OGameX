<?php

namespace OGame\Services;

use OGame\Models\BattleReport;
use OGame\Models\HallOfFameEntry;
use OGame\Models\User;

class CombatStatisticsService
{
    /**
     * Get aggregate combat statistics for a specific user.
     *
     * @param int $userId
     * @return array<string, mixed>
     */
    public function getUserCombatSummary(int $userId): array
    {
        $user = User::find($userId);

        $summary = [
            'total_battles' => 0,
            'attacker_battles' => 0,
            'defender_battles' => 0,
            'attacker_wins' => 0,
            'attacker_draws' => 0,
            'attacker_losses' => 0,
            'defender_wins' => 0,
            'defender_draws' => 0,
            'defender_losses' => 0,
            'total_wins' => 0,
            'total_draws' => 0,
            'total_losses' => 0,
            'win_rate' => 0.0,
            'loot_metal' => 0,
            'loot_crystal' => 0,
            'loot_deuterium' => 0,
            'loot_total' => 0,
            'debris_created_total' => 0,
            'units_destroyed_points' => $user !== null ? (int) $user->military_units_destroyed_points : 0,
            'units_lost_points' => $user !== null ? (int) $user->military_units_lost_points : 0,
            'honor_points' => $user !== null ? (int) $user->honor_points : 0,
            'hof_battles_count' => 0,
            'biggest_battle' => null,
            'recent_battles' => [],
        ];

        // Query all battle reports involving this user (planet owner, attacker/defender, or ACS fleet participant)
        BattleReport::query()
            ->select(['id', 'planet_user_id', 'general', 'attacker', 'defender', 'loot', 'debris', 'rounds'])
            ->where(function ($query) use ($userId): void {
                $query->where('planet_user_id', $userId)
                    ->orWhereJsonContains('attacker->user_id', $userId)
                    ->orWhereJsonContains('attacker->player_id', $userId)
                    ->orWhereJsonContains('attacker->fleets', [['player_id' => $userId]])
                    ->orWhereJsonContains('defender->user_id', $userId)
                    ->orWhereJsonContains('defender->player_id', $userId)
                    ->orWhereJsonContains('defender->fleets', [['player_id' => $userId]]);
            })
            ->chunkById(200, function ($reports) use ($userId, &$summary): void {
                foreach ($reports as $report) {
                    $attackerData = $report->attacker ?? [];
                    $defenderData = $report->defender ?? [];
                    $loot = $report->loot ?? [];
                    $debris = $report->debris ?? [];

                    $isAttacker = $this->participantContainsUser($attackerData, $userId);
                    $isDefender = $this->participantContainsUser($defenderData, $userId, $report->planet_user_id);

                    if (!$isAttacker && !$isDefender) {
                        continue;
                    }

                    $summary['total_battles']++;
                    $result = $this->resolveBattleOutcome($report);

                    if ($isAttacker) {
                        $summary['attacker_battles']++;
                        if ($result === 'attacker') {
                            $summary['attacker_wins']++;
                            $summary['total_wins']++;
                        } elseif ($result === 'defender') {
                            $summary['attacker_losses']++;
                            $summary['total_losses']++;
                        } else {
                            $summary['attacker_draws']++;
                            $summary['total_draws']++;
                        }

                        $summary['loot_metal'] += (int) ($loot['metal'] ?? 0);
                        $summary['loot_crystal'] += (int) ($loot['crystal'] ?? 0);
                        $summary['loot_deuterium'] += (int) ($loot['deuterium'] ?? 0);
                    }

                    if ($isDefender) {
                        $summary['defender_battles']++;
                        if ($result === 'defender') {
                            $summary['defender_wins']++;
                            $summary['total_wins']++;
                        } elseif ($result === 'attacker') {
                            $summary['defender_losses']++;
                            $summary['total_losses']++;
                        } else {
                            $summary['defender_draws']++;
                            $summary['total_draws']++;
                        }
                    }

                    $debrisMetal = (int) ($debris['metal'] ?? 0);
                    $debrisCrystal = (int) ($debris['crystal'] ?? 0);
                    $debrisTotal = (int) ($debris['total'] ?? ($debrisMetal + $debrisCrystal));
                    $summary['debris_created_total'] += $debrisTotal;
                }
            });

        $summary['loot_total'] = $summary['loot_metal'] + $summary['loot_crystal'] + $summary['loot_deuterium'];

        if ($summary['total_battles'] > 0) {
            $summary['win_rate'] = round(($summary['total_wins'] / $summary['total_battles']) * 100, 1);
        }

        // HoF entries for user
        $hofEntries = HallOfFameEntry::forUser($userId)
            ->orderByDesc('units_destroyed_total')
            ->get();

        $summary['hof_battles_count'] = $hofEntries->count();
        $summary['biggest_battle'] = $hofEntries->first();

        return $summary;
    }

    /**
     * Determine whether a battle report side (attacker or defender) includes the given user.
     *
     * @param array<int|string, mixed> $data
     * @param int $userId
     * @param int|null $fallbackUserId
     * @return bool
     */
    private function participantContainsUser(array $data, int $userId, int|null $fallbackUserId = null): bool
    {
        if (isset($data[0]) && is_array($data[0])) {
            foreach ($data as $participant) {
                $uid = (int) ($participant['player_id'] ?? $participant['user_id'] ?? 0);
                if ($uid === $userId) {
                    return true;
                }
            }

            return false;
        }

        $uid = (int) ($data['player_id'] ?? $data['user_id'] ?? $fallbackUserId ?? 0);
        if ($uid === $userId) {
            return true;
        }

        if (is_array($data['fleets'] ?? null)) {
            foreach ($data['fleets'] as $fleet) {
                if (!is_array($fleet)) {
                    continue;
                }
                $fleetUid = (int) ($fleet['player_id'] ?? $fleet['user_id'] ?? 0);
                if ($fleetUid === $userId) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Resolve the battle outcome ('attacker', 'defender', or 'draw') from a battle report.
     *
     * @param BattleReport $report
     * @return string
     */
    private function resolveBattleOutcome(BattleReport $report): string
    {
        $general = $report->general ?? [];
        if (isset($general['result']) && in_array($general['result'], ['attacker', 'defender', 'draw'], true)) {
            return (string) $general['result'];
        }

        $rounds = $report->rounds ?? [];
        if ($rounds === []) {
            $retreat = $general['tactical_retreat'] ?? [];
            if (!empty($retreat['attacker_also_retreated'])) {
                return 'draw';
            }

            return 'attacker';
        }

        $lastRound = $rounds[array_key_last($rounds)];
        $attackerShips = is_array($lastRound['attacker_ships'] ?? null) ? $lastRound['attacker_ships'] : [];
        $defenderShips = is_array($lastRound['defender_ships'] ?? null) ? $lastRound['defender_ships'] : [];

        $attackerRemaining = array_sum(array_map('intval', $attackerShips));
        $defenderRemaining = array_sum(array_map('intval', $defenderShips));

        if ($attackerRemaining > 0 && $defenderRemaining > 0) {
            return 'draw';
        }
        if ($attackerRemaining > 0) {
            return 'attacker';
        }
        if ($defenderRemaining > 0) {
            return 'defender';
        }

        return 'draw';
    }
}

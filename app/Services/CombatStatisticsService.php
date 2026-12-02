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

        // Query all battle reports involving this user (either planet_user_id or JSON attacker/defender matches)
        $reports = BattleReport::where('planet_user_id', $userId)
            ->orWhereJsonContains('attacker->user_id', $userId)
            ->orWhereJsonContains('attacker->player_id', $userId)
            ->orWhereJsonContains('defender->user_id', $userId)
            ->orWhereJsonContains('defender->player_id', $userId)
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        foreach ($reports as $report) {
            $general = $report->general ?? [];
            $attackerData = $report->attacker ?? [];
            $defenderData = $report->defender ?? [];
            $loot = $report->loot ?? [];
            $debris = $report->debris ?? [];

            $isAttacker = false;
            $isDefender = false;

            if (isset($attackerData[0]) && is_array($attackerData[0])) {
                foreach ($attackerData as $att) {
                    $uid = (int) ($att['player_id'] ?? $att['user_id'] ?? 0);
                    if ($uid === $userId) {
                        $isAttacker = true;
                        break;
                    }
                }
            } else {
                $uid = (int) ($attackerData['player_id'] ?? $attackerData['user_id'] ?? 0);
                if ($uid === $userId) {
                    $isAttacker = true;
                }
            }

            if (isset($defenderData[0]) && is_array($defenderData[0])) {
                foreach ($defenderData as $def) {
                    $uid = (int) ($def['player_id'] ?? $def['user_id'] ?? 0);
                    if ($uid === $userId) {
                        $isDefender = true;
                        break;
                    }
                }
            } else {
                $uid = (int) ($defenderData['player_id'] ?? $defenderData['user_id'] ?? $report->planet_user_id ?? 0);
                if ($uid === $userId) {
                    $isDefender = true;
                }
            }

            if (!$isAttacker && !$isDefender) {
                continue;
            }

            $summary['total_battles']++;
            $result = $general['result'] ?? 'draw';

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
}

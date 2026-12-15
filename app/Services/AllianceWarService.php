<?php

namespace OGame\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;
use OGame\Models\Alliance;
use OGame\Models\AlliancePact;
use OGame\Models\AllianceWar;

class AllianceWarService
{
    /**
     * Declare war from one alliance against another.
     */
    public function declareWar(Alliance $attacker, Alliance $defender, string|null $reason = null): AllianceWar
    {
        if ($attacker->id === $defender->id) {
            throw new InvalidArgumentException('An alliance cannot declare war against itself.');
        }

        // Cancel any existing active pacts
        AlliancePact::where(function ($outer) use ($attacker, $defender) {
            $outer->where(function ($query) use ($attacker, $defender) {
                $query->where('alliance_1_id', $attacker->id)->where('alliance_2_id', $defender->id);
            })->orWhere(function ($query) use ($attacker, $defender) {
                $query->where('alliance_1_id', $defender->id)->where('alliance_2_id', $attacker->id);
            });
        })->where('status', 'active')->update([
            'status' => 'cancelled',
            'ended_at' => Date::now(),
        ]);

        $war = new AllianceWar();
        $war->attacker_alliance_id = $attacker->id;
        $war->defender_alliance_id = $defender->id;
        $war->status = 'active';
        $war->reason = $reason;
        $war->declared_at = Date::now();
        $war->save();

        return $war;
    }

    /**
     * Check if an active war exists between two alliances.
     */
    public function getActiveWarBetween(int $alliance1Id, int $alliance2Id): AllianceWar|null
    {
        return AllianceWar::where(function ($outer) use ($alliance1Id, $alliance2Id) {
            $outer->where(function ($query) use ($alliance1Id, $alliance2Id) {
                $query->where('attacker_alliance_id', $alliance1Id)->where('defender_alliance_id', $alliance2Id);
            })->orWhere(function ($query) use ($alliance1Id, $alliance2Id) {
                $query->where('attacker_alliance_id', $alliance2Id)->where('defender_alliance_id', $alliance1Id);
            });
        })->whereIn('status', ['active', 'ceasefire_requested_by_attacker', 'ceasefire_requested_by_defender'])->first();
    }

    /**
     * Record battle results into an ongoing war between two alliances.
     */
    public function recordBattleLosses(
        int $attackerAllianceId,
        int $defenderAllianceId,
        int $attackerDamageInflicted,
        int $defenderDamageInflicted,
        float $metalRaided = 0,
        float $crystalRaided = 0,
        float $deuteriumRaided = 0
    ): void {
        $war = $this->getActiveWarBetween($attackerAllianceId, $defenderAllianceId);
        if ($war === null) {
            return;
        }

        $war->battles_count += 1;

        if ($war->attacker_alliance_id === $attackerAllianceId) {
            $war->attacker_damage_points += $attackerDamageInflicted;
            $war->defender_damage_points += $defenderDamageInflicted;
            $war->attacker_raided_metal += $metalRaided;
            $war->attacker_raided_crystal += $crystalRaided;
            $war->attacker_raided_deuterium += $deuteriumRaided;
        } else {
            $war->defender_damage_points += $attackerDamageInflicted;
            $war->attacker_damage_points += $defenderDamageInflicted;
            $war->defender_raided_metal += $metalRaided;
            $war->defender_raided_crystal += $crystalRaided;
            $war->defender_raided_deuterium += $deuteriumRaided;
        }

        $war->save();
    }

    /**
     * Request a ceasefire in an active war.
     */
    public function requestCeasefire(AllianceWar $war, Alliance $requestingAlliance): bool
    {
        if (!in_array($war->status, ['active', 'ceasefire_requested_by_attacker', 'ceasefire_requested_by_defender'], true)) {
            return false;
        }

        if ($war->attacker_alliance_id === $requestingAlliance->id) {
            if ($war->status === 'ceasefire_requested_by_defender') {
                return $this->endWarWithPeace($war);
            }
            $war->status = 'ceasefire_requested_by_attacker';
        } elseif ($war->defender_alliance_id === $requestingAlliance->id) {
            if ($war->status === 'ceasefire_requested_by_attacker') {
                return $this->endWarWithPeace($war);
            }
            $war->status = 'ceasefire_requested_by_defender';
        } else {
            return false;
        }

        $war->save();
        return true;
    }

    /**
     * End a war with peace / ceasefire agreement and determine winner by damage inflicted.
     */
    public function endWarWithPeace(AllianceWar $war): bool
    {
        $war->status = 'peace_agreed';
        $war->ended_at = Date::now();

        if ($war->attacker_damage_points > $war->defender_damage_points) {
            $war->winner_alliance_id = $war->attacker_alliance_id;
        } elseif ($war->defender_damage_points > $war->attacker_damage_points) {
            $war->winner_alliance_id = $war->defender_alliance_id;
        } else {
            $war->winner_alliance_id = null; // Draw
        }

        $war->save();
        return true;
    }

    /**
     * Propose a diplomatic pact (nap, defense).
     */
    public function proposePact(Alliance $fromAlliance, Alliance $toAlliance, string $type): AlliancePact
    {
        $pact = new AlliancePact();
        $pact->alliance_1_id = $fromAlliance->id;
        $pact->alliance_2_id = $toAlliance->id;
        $pact->type = $type;
        $pact->status = 'pending';
        $pact->initiated_by_alliance_id = $fromAlliance->id;
        $pact->save();

        return $pact;
    }

    /**
     * Accept a pending pact.
     */
    public function acceptPact(AlliancePact $pact, Alliance $acceptingAlliance): bool
    {
        if (
            $pact->status !== 'pending'
            || !in_array($acceptingAlliance->id, [$pact->alliance_1_id, $pact->alliance_2_id], true)
            || $pact->initiated_by_alliance_id === $acceptingAlliance->id
        ) {
            return false;
        }

        $pact->status = 'active';
        $pact->activated_at = Date::now();
        $pact->save();

        return true;
    }

    /**
     * Cancel an active or pending pact.
     */
    public function cancelPact(AlliancePact $pact, Alliance $cancellingAlliance): bool
    {
        if (!in_array($cancellingAlliance->id, [$pact->alliance_1_id, $pact->alliance_2_id], true)) {
            return false;
        }

        $pact->status = 'cancelled';
        $pact->ended_at = Date::now();
        $pact->save();

        return true;
    }

    /**
     * Get active wars for an alliance.
     *
     * @return Collection<int, AllianceWar>
     */
    public function getActiveWarsForAlliance(int $allianceId): Collection
    {
        return AllianceWar::with(['attackerAlliance', 'defenderAlliance'])
            ->where(function ($query) use ($allianceId) {
                $query->where('attacker_alliance_id', $allianceId)->orWhere('defender_alliance_id', $allianceId);
            })
            ->whereIn('status', ['active', 'ceasefire_requested_by_attacker', 'ceasefire_requested_by_defender'])
            ->get();
    }

    /**
     * Get active pacts for an alliance.
     *
     * @return Collection<int, AlliancePact>
     */
    public function getActivePactsForAlliance(int $allianceId): Collection
    {
        return AlliancePact::with(['alliance1', 'alliance2'])
            ->where(function ($query) use ($allianceId) {
                $query->where('alliance_1_id', $allianceId)->orWhere('alliance_2_id', $allianceId);
            })
            ->where('status', 'active')
            ->get();
    }
}

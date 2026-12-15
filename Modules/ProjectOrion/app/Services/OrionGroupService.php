<?php

namespace Modules\ProjectOrion\Services;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\ProjectOrion\Models\OrionAnomaly;
use Modules\ProjectOrion\Models\OrionGroup;
use Modules\ProjectOrion\Models\OrionGroupMember;
use OGame\Factories\PlanetServiceFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use RuntimeException;

class OrionGroupService
{
    /**
     * Per-request cache of active OrionGroup keyed by user_id.
     *
     * @var array<int, OrionGroup|null>
     */
    private static array $userGroupCache = [];

    public function __construct(
        private PlanetServiceFactory $planetServiceFactory
    ) {
    }

    /**
     * Clear per-request caches (called by OctaneResetStateListener).
     */
    public static function clearCache(): void
    {
        self::$userGroupCache = [];
    }

    /**
     * Maximum Orion Group member cap unlocked by Alliance Depot on the given planet (max 5).
     */
    public function getMaxGroupMembersForPlanet(PlanetService $planet): int
    {
        if (!$planet->isPlanet()) {
            return 0;
        }

        $depotLevel = $planet->getObjectLevel('alliance_depot');
        if ($depotLevel < 1) {
            return 0;
        }

        $maxCap = (int) config('projectorion.groups.max_players', 5);

        return min($maxCap, max(2, 1 + $depotLevel));
    }

    /**
     * Get the user's currently active Orion Group (if any).
     */
    public function getActiveGroupForUser(int $userId): OrionGroup|null
    {
        if (array_key_exists($userId, self::$userGroupCache)) {
            return self::$userGroupCache[$userId];
        }

        $membership = OrionGroupMember::where('user_id', $userId)
            ->whereHas('group', static function ($q): void {
                $q->where('status', OrionGroup::STATUS_ACTIVE);
            })
            ->with(['group.members.user', 'group.members.planet'])
            ->first();

        $group = $membership?->group;
        self::$userGroupCache[$userId] = $group;

        return $group;
    }

    /**
     * Create a new Orion co-op group coordinated from the planet's Alliance Depot.
     */
    public function createGroup(PlayerService $player, PlanetService $planet, string $name): OrionGroup
    {
        $maxMembers = $this->getMaxGroupMembersForPlanet($planet);
        if ($maxMembers < 2) {
            throw new RuntimeException(__('projectorion::t_orion.errors.alliance_depot_required'));
        }

        $userId = $player->getId();
        if ($this->getActiveGroupForUser($userId) !== null) {
            throw new RuntimeException(__('projectorion::t_orion.errors.already_in_group'));
        }

        $cleanName = trim(strip_tags($name));
        if ($cleanName === '') {
            $cleanName = 'Orion Squad';
        }

        return DB::transaction(function () use ($userId, $planet, $cleanName, $maxMembers): OrionGroup {
            $inviteCode = strtoupper(Str::random(8));
            while (OrionGroup::where('invite_code', $inviteCode)->exists()) {
                $inviteCode = strtoupper(Str::random(8));
            }

            $group = OrionGroup::create([
                'leader_user_id' => $userId,
                'planet_id' => $planet->getPlanetId(),
                'name' => Str::limit($cleanName, 60, ''),
                'invite_code' => $inviteCode,
                'max_members' => $maxMembers,
                'status' => OrionGroup::STATUS_ACTIVE,
            ]);

            OrionGroupMember::create([
                'group_id' => $group->id,
                'user_id' => $userId,
                'planet_id' => $planet->getPlanetId(),
                'committed_ships' => [],
                'role' => 'leader',
                'joined_at' => Date::now(),
            ]);

            self::clearCache();

            return $group->load(['members.user', 'members.planet']);
        });
    }

    /**
     * Join an existing active Orion Group via invite code.
     */
    public function joinGroup(PlayerService $player, PlanetService $planet, string $inviteCode): OrionGroup
    {
        $userId = $player->getId();
        if ($this->getActiveGroupForUser($userId) !== null) {
            throw new RuntimeException(__('projectorion::t_orion.errors.already_in_group'));
        }

        $normalizedCode = strtoupper(trim($inviteCode));

        return DB::transaction(function () use ($userId, $planet, $normalizedCode): OrionGroup {
            /** @var OrionGroup|null $group */
            $group = OrionGroup::where('invite_code', $normalizedCode)
                ->where('status', OrionGroup::STATUS_ACTIVE)
                ->lockForUpdate()
                ->first();

            if ($group === null) {
                throw new RuntimeException(__('projectorion::t_orion.errors.group_not_found'));
            }

            $currentCount = OrionGroupMember::where('group_id', $group->id)->count();
            if ($currentCount >= $group->max_members) {
                throw new RuntimeException(__('projectorion::t_orion.errors.group_full'));
            }

            OrionGroupMember::create([
                'group_id' => $group->id,
                'user_id' => $userId,
                'planet_id' => $planet->isPlanet() ? $planet->getPlanetId() : null,
                'committed_ships' => [],
                'role' => 'member',
                'joined_at' => Date::now(),
            ]);

            self::clearCache();

            return $group->load(['members.user', 'members.planet']);
        });
    }

    /**
     * Leave the active Orion Group (or disband it if called by the leader), refunding committed ships.
     */
    public function leaveOrDisbandGroup(PlayerService $player): void
    {
        $userId = $player->getId();
        $group = $this->getActiveGroupForUser($userId);
        if ($group === null) {
            throw new RuntimeException(__('projectorion::t_orion.errors.not_in_group'));
        }

        DB::transaction(function () use ($group, $userId): void {
            /** @var OrionGroup $lockedGroup */
            $lockedGroup = OrionGroup::where('id', $group->id)->lockForUpdate()->firstOrFail();

            $activeWave = OrionAnomaly::where('group_id', $lockedGroup->id)
                ->where('status', OrionAnomaly::STATUS_IN_PROGRESS)
                ->whereNotNull('wave_resolves_at')
                ->exists();
            if ($activeWave) {
                throw new RuntimeException(__('projectorion::t_orion.errors.group_wave_in_progress'));
            }

            if ($lockedGroup->leader_user_id === $userId) {
                foreach ($lockedGroup->members as $member) {
                    $this->refundMemberShips($member);
                    $member->delete();
                }
                $lockedGroup->status = OrionGroup::STATUS_DISBANDED;
                $lockedGroup->save();
            } else {
                /** @var OrionGroupMember|null $member */
                $member = OrionGroupMember::where('group_id', $lockedGroup->id)
                    ->where('user_id', $userId)
                    ->first();
                if ($member !== null) {
                    $this->refundMemberShips($member);
                    $member->delete();
                }
            }

            self::clearCache();
        });
    }

    /**
     * Commit ships from a member's planet to the Orion Group staging pool.
     *
     * @param array<string, int> $ships
     */
    public function commitShips(PlayerService $player, PlanetService $planet, array $ships): OrionGroupMember
    {
        if (!$planet->isPlanet()) {
            throw new RuntimeException(__('projectorion::t_orion.errors.planet_only'));
        }

        $userId = $player->getId();
        $group = $this->getActiveGroupForUser($userId);
        if ($group === null) {
            throw new RuntimeException(__('projectorion::t_orion.errors.not_in_group'));
        }

        $cleanShips = $this->normalizeShipMap($ships);
        if (empty($cleanShips)) {
            throw new RuntimeException(__('projectorion::t_orion.errors.no_ships_selected'));
        }

        return DB::transaction(function () use ($group, $userId, $planet, $cleanShips): OrionGroupMember {
            $activeWave = OrionAnomaly::where('group_id', $group->id)
                ->where('status', OrionAnomaly::STATUS_IN_PROGRESS)
                ->whereNotNull('wave_resolves_at')
                ->exists();
            if ($activeWave) {
                throw new RuntimeException(__('projectorion::t_orion.errors.group_wave_in_progress'));
            }

            /** @var OrionGroupMember $member */
            $member = OrionGroupMember::where('group_id', $group->id)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->firstOrFail();

            // Refund previous committed ships before replacing staging pool from current planet
            $this->refundMemberShips($member);

            $shipCollection = new UnitCollection();
            foreach ($cleanShips as $machineName => $amount) {
                $shipCollection->addUnit(ObjectService::getUnitObjectByMachineName($machineName), $amount);
            }
            if (!$planet->removeUnitsAtomic($shipCollection)) {
                throw new RuntimeException(__('projectorion::t_orion.errors.not_enough_ships'));
            }

            $member->planet_id = $planet->getPlanetId();
            $member->committed_ships = $cleanShips;
            $member->save();

            self::clearCache();

            return $member;
        });
    }

    /**
     * Withdraw a member's staged ships back to their staging planet.
     */
    public function withdrawCommittedShips(PlayerService $player): void
    {
        $userId = $player->getId();
        $group = $this->getActiveGroupForUser($userId);
        if ($group === null) {
            throw new RuntimeException(__('projectorion::t_orion.errors.not_in_group'));
        }

        DB::transaction(function () use ($group, $userId): void {
            $activeWave = OrionAnomaly::where('group_id', $group->id)
                ->where('status', OrionAnomaly::STATUS_IN_PROGRESS)
                ->whereNotNull('wave_resolves_at')
                ->exists();
            if ($activeWave) {
                throw new RuntimeException(__('projectorion::t_orion.errors.group_wave_in_progress'));
            }

            /** @var OrionGroupMember|null $member */
            $member = OrionGroupMember::where('group_id', $group->id)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            if ($member !== null) {
                $this->refundMemberShips($member);
            }

            self::clearCache();
        });
    }

    /**
     * Return committed ships from a member row back to their origin planet.
     */
    public function refundMemberShips(OrionGroupMember $member): void
    {
        $ships = $member->committed_ships ?? [];
        if (empty($ships) || $member->planet_id === null) {
            $member->committed_ships = [];
            $member->save();

            return;
        }

        $planet = $this->planetServiceFactory->make($member->planet_id, true);
        if ($planet !== null) {
            foreach ($ships as $machineName => $amount) {
                $qty = (int) $amount;
                if ($qty > 0) {
                    $planet->addUnit((string) $machineName, $qty, false);
                }
            }
            $planet->save();
        }

        $member->committed_ships = [];
        $member->save();
    }

    /**
     * Build a structured UI summary for the user's active group.
     *
     * @return array<string, mixed>|null
     */
    public function getGroupSummaryForUser(int $userId): array|null
    {
        $group = $this->getActiveGroupForUser($userId);
        if ($group === null) {
            return null;
        }

        $members = [];
        foreach ($group->members as $member) {
            $ships = $member->committed_ships ?? [];
            $members[] = [
                'user_id' => $member->user_id,
                'username' => $member->user->username ?? ('#' . $member->user_id),
                'role' => $member->role,
                'planet_id' => $member->planet_id,
                'planet_coords' => $member->planet !== null
                    ? "{$member->planet->galaxy}:{$member->planet->system}:{$member->planet->planet}"
                    : '-',
                'committed_ships' => $ships,
                'total_ships' => array_sum($ships),
            ];
        }

        return [
            'id' => $group->id,
            'name' => $group->name,
            'invite_code' => $group->invite_code,
            'leader_user_id' => $group->leader_user_id,
            'is_leader' => $group->leader_user_id === $userId,
            'max_members' => $group->max_members,
            'member_count' => count($members),
            'members' => $members,
        ];
    }

    /**
     * Filter and sanitize submitted ship counts to valid combat/civil ship machine names.
     *
     * @param array<string, mixed> $ships
     * @return array<string, int>
     */
    public function normalizeShipMap(array $ships): array
    {
        $validNames = [];
        foreach (ObjectService::getShipObjects() as $shipObj) {
            $validNames[$shipObj->machine_name] = true;
        }

        $clean = [];
        foreach ($ships as $name => $rawAmount) {
            $qty = (int) $rawAmount;
            if ($qty > 0 && isset($validNames[(string) $name])) {
                $clean[(string) $name] = $qty;
            }
        }

        return $clean;
    }
}

<?php

namespace OGame\Services;

use OGame\Enums\CharacterClass;

class HonorPointsService
{
    /**
     * Check if an attack from $attacker against $defender is an honorable combat.
     *
     * @param PlayerService $attacker
     * @param PlayerService $defender
     * @return bool
     */
    public function isHonorableCombat(PlayerService $attacker, PlayerService $defender): bool
    {
        // Attacks against inactives are neutral (not honorable, not dishonorable)
        if ($defender->isInactive()) {
            return false;
        }

        // Attacks against alliance members or buddies are neutral
        $attackerUser = $attacker->getUser();
        $defenderUser = $defender->getUser();

        // Attacks against self are neutral
        if ($attackerUser->id === $defenderUser->id) {
            return false;
        }

        if ($attackerUser->alliance_id !== null && $attackerUser->alliance_id === $defenderUser->alliance_id) {
            return false;
        }

        $buddyService = app(BuddyService::class);
        if ($buddyService->areBuddies($attackerUser->id, $defenderUser->id)) {
            return false;
        }

        // 1. Defending against a bandit / outlaw is always honorable
        if ($defender->isOutlaw()) {
            return true;
        }

        // 2. Targets in the Top 100 military rank are always honorable
        $defenderMilitaryRank = $defender->getMilitaryRank();
        if ($defenderMilitaryRank > 0 && $defenderMilitaryRank <= 100) {
            return true;
        }

        // 3. Targets with at least 50% of the attacker's military score are honorable
        $attackerMilitaryScore = $attacker->getMilitaryScore();
        $defenderMilitaryScore = $defender->getMilitaryScore();

        if ($attackerMilitaryScore > 0 && $defenderMilitaryScore >= ($attackerMilitaryScore * 0.5)) {
            return true;
        }

        return false;
    }

    /**
     * Check if a combat is completely neutral (no honor points awarded or deducted).
     *
     * @param PlayerService $attacker
     * @param PlayerService $defender
     * @return bool
     */
    public function isNeutralCombat(PlayerService $attacker, PlayerService $defender): bool
    {
        if ($defender->isInactive()) {
            return true;
        }

        $attackerUser = $attacker->getUser();
        $defenderUser = $defender->getUser();

        if ($attackerUser->alliance_id !== null && $attackerUser->alliance_id === $defenderUser->alliance_id) {
            return true;
        }

        $buddyService = app(BuddyService::class);
        if ($buddyService->areBuddies($attackerUser->id, $defenderUser->id)) {
            return true;
        }

        return false;
    }

    /**
     * Calculate honor points gained / lost by attacker and defender after a battle.
     *
     * @param PlayerService $attacker
     * @param PlayerService $defender
     * @param int|float $attackerLostMilitaryValue Total resource value of attacker's destroyed military units
     * @param int|float $defenderLostMilitaryValue Total resource value of defender's destroyed military units and defense
     * @return array{attacker: int, defender: int}
     */
    public function calculateBattleHonorPoints(
        PlayerService $attacker,
        PlayerService $defender,
        int|float $attackerLostMilitaryValue,
        int|float $defenderLostMilitaryValue
    ): array {
        if ($this->isNeutralCombat($attacker, $defender)) {
            return [
                'attacker' => 0,
                'defender' => 0,
            ];
        }

        // Defender defending their own planet is always an honorable combat for the defender
        $defenderPoints = 0;
        if ($attackerLostMilitaryValue > 0) {
            $defenderPoints = (int) round(pow(((float) $attackerLostMilitaryValue) / 1000, 0.9));
        }

        $isHonorable = $this->isHonorableCombat($attacker, $defender);
        $attackerPoints = 0;

        if ($defenderLostMilitaryValue > 0) {
            $rawPoints = (int) round(pow(((float) $defenderLostMilitaryValue) / 1000, 0.9));
            $attackerPoints = $isHonorable ? $rawPoints : -$rawPoints;
        }

        return [
            'attacker' => $attackerPoints,
            'defender' => $defenderPoints,
        ];
    }

    /**
     * Calculate the loot percentage when raiding a defender planet.
     *
     * @param PlayerService $attacker
     * @param PlayerService $defender
     * @return int
     */
    public function getLootPercentage(PlayerService $attacker, PlayerService $defender): int
    {
        // Discoverer character class gets 75% loot against inactive players
        if ($defender->isInactive()) {
            $characterClassService = resolve(CharacterClassService::class);
            return (int)($characterClassService->getInactiveLootPercentage($attacker->getUser()) * 100);
        }

        // Bandits can be looted for 100% of resources
        if ($defender->isOutlaw()) {
            return 100;
        }

        // General character class gets 75% loot against honorable targets
        $characterClassService = resolve(CharacterClassService::class);
        $attackerClass = $characterClassService->getCharacterClass($attacker->getUser());

        if ($attackerClass === CharacterClass::GENERAL && $this->isHonorableCombat($attacker, $defender)) {
            return 75;
        }

        return 50;
    }

    /**
     * Get the honor rank ID string for displaying badges/titles.
     *
     * @param int $honorPoints
     * @param int|null $honorRank
     * @return string|null
     */
    public function getHonorRankId(int $honorPoints, int|null $honorRank = null): string|null
    {
        if ($honorPoints <= -15000) {
            return 'rank_bandit_king';
        }
        if ($honorPoints <= -2500) {
            return 'rank_bandit_lord';
        }
        if ($honorPoints <= -500) {
            return 'rank_bandit';
        }

        if ($honorPoints >= 15000 && ($honorRank === null || $honorRank <= 10)) {
            return 'rank_grand_emperor';
        }
        if ($honorPoints >= 2500 && ($honorRank === null || $honorRank <= 100)) {
            return 'rank_emperor';
        }
        if ($honorPoints >= 500 && ($honorRank === null || $honorRank <= 250)) {
            return 'rank_starlord';
        }

        return null;
    }

    /**
     * Get the CSS class name for displaying honor badges/icons in Galaxy view.
     *
     * @param string|null $rankId
     * @return string|null
     */
    public function getHonorRankCssClass(string|null $rankId): string|null
    {
        return match ($rankId) {
            'rank_bandit' => 'rank_bandit1',
            'rank_bandit_lord' => 'rank_bandit2',
            'rank_bandit_king' => 'rank_bandit3',
            'rank_starlord' => 'rank_starlord1',
            'rank_emperor' => 'rank_starlord2',
            'rank_grand_emperor' => 'rank_starlord3',
            default => null,
        };
    }

    /**
     * Get the translated title of an honor rank.
     *
     * @param string|null $rankId
     * @return string|null
     */
    public function getHonorRankTitle(string|null $rankId): string|null
    {
        return match ($rankId) {
            'rank_bandit' => (string) __('t_ingame.galaxy.rank_bandit'),
            'rank_bandit_lord' => (string) __('t_ingame.galaxy.rank_bandit_lord'),
            'rank_bandit_king' => (string) __('t_ingame.galaxy.rank_bandit_king'),
            'rank_starlord' => (string) __('t_ingame.galaxy.rank_starlord'),
            'rank_emperor' => (string) __('t_ingame.galaxy.rank_emperor'),
            'rank_grand_emperor' => (string) __('t_ingame.galaxy.rank_grand_emperor'),
            default => null,
        };
    }
}

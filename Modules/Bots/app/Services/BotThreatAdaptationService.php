<?php

namespace Modules\Bots\Services;

use Illuminate\Support\Facades\Date;
use OGame\Models\BattleReport;
use OGame\Models\Message;
use OGame\Services\ObjectService;

/**
 * Service evaluating local threat environment and adjusting fleet & defense composition.
 */
class BotThreatAdaptationService
{
    public const THREAT_NONE = 'NONE';
    public const THREAT_LIGHT_FIGHTERS = 'LIGHT_FIGHTERS';
    public const THREAT_CRUISERS = 'CRUISERS';
    public const THREAT_HEAVY_SHIPS = 'HEAVY_SHIPS';

    /**
     * Runtime cache for threat profiles per bot during execution.
     *
     * @var array<int, array{level: string, alert_mode: bool, dominant_threat: string, attack_count: int, spy_count: int}>
     */
    private static array $threatCache = [];

    /**
     * Clear runtime threat profile cache.
     */
    public static function clearCache(): void
    {
        self::$threatCache = [];
    }

    /**
     * Analyze recent attacks and spy probes targeting the bot to determine threat level and profile.
     *
     * @param int $botId
     * @return array{level: string, alert_mode: bool, dominant_threat: string, attack_count: int, spy_count: int}
     */
    public function analyzeThreatProfile(int $botId): array
    {
        if (isset(self::$threatCache[$botId])) {
            return self::$threatCache[$botId];
        }

        $cutoff = Date::now()->subHours(48);

        // 1. Check recent spy scans against this bot
        $spyCount = Message::where('user_id', $botId)
            ->where('key', 'espionage_detected')
            ->where('created_at', '>=', $cutoff)
            ->count();

        // 2. Check recent battles where bot was defender (indexed via planet_user_id foreign key)
        $recentDefendBattles = BattleReport::where('planet_user_id', $botId)
            ->where('created_at', '>=', $cutoff)
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        $attackCount = $recentDefendBattles->count();
        $alertMode = ($attackCount >= 2 || $spyCount >= 4);

        $lightCount = 0;
        $cruiserCount = 0;
        $heavyCount = 0;

        foreach ($recentDefendBattles as $report) {
            $attackerData = $report->attacker ?? [];
            $units = $attackerData['units'] ?? [];

            if (!empty($units)) {
                $lightCount += (int) ($units['light_fighter'] ?? 0) + (int) ($units['heavy_fighter'] ?? 0);
                $cruiserCount += (int) ($units['cruiser'] ?? 0);
                $heavyCount += (int) ($units['battle_ship'] ?? 0)
                    + (int) ($units['battlecruiser'] ?? 0)
                    + (int) ($units['destroyer'] ?? 0)
                    + (int) ($units['bomber'] ?? 0);
            }
        }

        $dominantThreat = self::THREAT_NONE;
        if ($lightCount > 0 || $cruiserCount > 0 || $heavyCount > 0) {
            if ($heavyCount >= $cruiserCount && $heavyCount >= $lightCount) {
                $dominantThreat = self::THREAT_HEAVY_SHIPS;
            } elseif ($cruiserCount >= $lightCount) {
                $dominantThreat = self::THREAT_CRUISERS;
            } else {
                $dominantThreat = self::THREAT_LIGHT_FIGHTERS;
            }
        }

        return self::$threatCache[$botId] = [
            'level' => $alertMode ? 'HIGH' : ($attackCount > 0 || $spyCount > 0 ? 'MODERATE' : 'LOW'),
            'alert_mode' => $alertMode,
            'dominant_threat' => $dominantThreat,
            'attack_count' => $attackCount,
            'spy_count' => $spyCount,
        ];
    }

    /**
     * Get optimal defense counter-measures based on current threat profile.
     *
     * @param BotContext $context
     * @return array<int, array{target: string, amount: int, score: float, reason: string}>
     */
    public function getThreatDefenseRecommendations(BotContext $context): array
    {
        $threat = $this->analyzeThreatProfile($context->botId);
        $recommendations = [];

        // Shield Domes are mandatory if alert mode active and missing
        if ($threat['alert_mode']) {
            if ($context->planetService->getObjectAmount('small_shield_dome') === 0
                && ObjectService::objectRequirementsMet('small_shield_dome', $context->planetService)) {
                $recommendations[] = [
                    'target' => 'small_shield_dome',
                    'amount' => 1,
                    'score' => 280.0,
                    'reason' => 'THREAT_ALERT_SMALL_SHIELD_DOME',
                ];
            }

            if ($context->planetService->getObjectAmount('large_shield_dome') === 0
                && ObjectService::objectRequirementsMet('large_shield_dome', $context->planetService)) {
                $recommendations[] = [
                    'target' => 'large_shield_dome',
                    'amount' => 1,
                    'score' => 290.0,
                    'reason' => 'THREAT_ALERT_LARGE_SHIELD_DOME',
                ];
            }

            // Anti-Ballistic Missiles (ABM) for Silo defense
            $siloLevel = $context->getBuildingLevel('missile_silo');
            if ($siloLevel >= 2) {
                $abmAmount = $context->planetService->getObjectAmount('anti_ballistic_missile');
                $maxAbm = $siloLevel * 10;
                if ($abmAmount < $maxAbm && ObjectService::objectRequirementsMet('anti_ballistic_missile', $context->planetService)) {
                    $recommendations[] = [
                        'target' => 'anti_ballistic_missile',
                        'amount' => min(5, $maxAbm - $abmAmount),
                        'score' => 275.0,
                        'reason' => 'THREAT_ALERT_ABM_INTERCEPTORS',
                    ];
                }
            }
        }

        // Targeted turret counters based on dominant threat
        switch ($threat['dominant_threat']) {
            case self::THREAT_LIGHT_FIGHTERS:
                // Heavy Laser / Ion Cannon counters light fighter swarms
                if (ObjectService::objectRequirementsMet('heavy_laser', $context->planetService)) {
                    $recommendations[] = [
                        'target' => 'heavy_laser',
                        'amount' => 5,
                        'score' => 180.0,
                        'reason' => 'COUNTER_LIGHT_FIGHTERS_HEAVY_LASER',
                    ];
                }
                break;

            case self::THREAT_CRUISERS:
                // Gauss Cannon shreds cruisers with high hull penetration
                if (ObjectService::objectRequirementsMet('gauss_cannon', $context->planetService)) {
                    $recommendations[] = [
                        'target' => 'gauss_cannon',
                        'amount' => 2,
                        'score' => 200.0,
                        'reason' => 'COUNTER_CRUISERS_GAUSS_CANNON',
                    ];
                }
                break;

            case self::THREAT_HEAVY_SHIPS:
                // Plasma Turret + Fodder (Rocket launcher) against heavy fleets
                if (ObjectService::objectRequirementsMet('plasma_turret', $context->planetService)) {
                    $recommendations[] = [
                        'target' => 'plasma_turret',
                        'amount' => 1,
                        'score' => 220.0,
                        'reason' => 'COUNTER_HEAVY_SHIPS_PLASMA_TURRET',
                    ];
                }
                if (ObjectService::objectRequirementsMet('rocket_launcher', $context->planetService)) {
                    $recommendations[] = [
                        'target' => 'rocket_launcher',
                        'amount' => 10,
                        'score' => 170.0,
                        'reason' => 'COUNTER_HEAVY_SHIPS_ROCKET_FODDER',
                    ];
                }
                break;
        }

        return $recommendations;
    }

    /**
     * Get optimal fleet composition recommendations based on current threat profile.
     *
     * @param BotContext $context
     * @return array<int, array{target: string, amount: int, score: float, reason: string}>
     */
    public function getThreatFleetRecommendations(BotContext $context): array
    {
        $threat = $this->analyzeThreatProfile($context->botId);
        $recommendations = [];

        switch ($threat['dominant_threat']) {
            case self::THREAT_LIGHT_FIGHTERS:
                // Cruisers have Rapid Fire 6 against light fighters
                if (ObjectService::objectRequirementsMet('cruiser', $context->planetService)) {
                    $recommendations[] = [
                        'target' => 'cruiser',
                        'amount' => 3,
                        'score' => 240.0,
                        'reason' => 'COUNTER_FLEET_CRUISER_VS_LIGHT_FIGHTERS',
                    ];
                }
                break;

            case self::THREAT_CRUISERS:
                // Battleships destroy cruisers (cruisers have no RF against Battleships)
                if (ObjectService::objectRequirementsMet('battle_ship', $context->planetService)) {
                    $recommendations[] = [
                        'target' => 'battle_ship',
                        'amount' => 2,
                        'score' => 250.0,
                        'reason' => 'COUNTER_FLEET_BATTLESHIP_VS_CRUISERS',
                    ];
                }
                break;

            case self::THREAT_HEAVY_SHIPS:
                // Battlecruisers specialize against capital ships + Light Fighter buffer
                if (ObjectService::objectRequirementsMet('battlecruiser', $context->planetService)) {
                    $recommendations[] = [
                        'target' => 'battlecruiser',
                        'amount' => 2,
                        'score' => 260.0,
                        'reason' => 'COUNTER_FLEET_BATTLECRUISER_VS_HEAVIES',
                    ];
                }
                if (ObjectService::objectRequirementsMet('light_fighter', $context->planetService)) {
                    $recommendations[] = [
                        'target' => 'light_fighter',
                        'amount' => 8,
                        'score' => 210.0,
                        'reason' => 'COUNTER_FLEET_FODDER_BUFFER',
                    ];
                }
                break;
        }

        return $recommendations;
    }
}

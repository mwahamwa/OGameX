<?php

namespace Modules\Bots\Services;

use Illuminate\Support\Facades\Date;
use Throwable;

/**
 * Records real RL transitions (s_t, a_t, r_t, s_{t+1}) and pre-raid state features to rotating JSONL.
 */
class BotAiTrajectoryLogger
{
    public function isEnabled(): bool
    {
        return (bool) config('bots.trajectory_log_enabled', false);
    }

    public function getLogPath(): string
    {
        return (string) config('bots.trajectory_log_path', storage_path('app/bot_ai/trajectories.jsonl'));
    }

    /**
     * Compute single-step macro transition reward in [-1.0, 1.0].
     * Shared by live logging (immediate fallback) and ExportBotAiDataset (deferred t -> t+Δt outcome scoring).
     *
     * @param array<int, float> $stateFeatures
     */
    public static function computeTransitionReward(
        int $actionBucket,
        array $stateFeatures,
        bool $executed,
        bool $safetyLocked,
        float $deltaProdMsu,
        float $energyBefore,
        float $energyAfter,
    ): float {
        $prodGain = min(0.6, log1p(max(0.0, $deltaProdMsu)) / 12.0);
        // Passive save_resources (47) must never earn a free +0.15 (+0.10 energy + +0.05 exec) reward
        // higher than active unit builds (+0.11); reward only genuine deferred prod gains or penalize overflow.
        if ($actionBucket === 47) {
            $fillM = (float) ($stateFeatures[3] ?? 0.0);
            $fillC = (float) ($stateFeatures[4] ?? 0.0);
            $nearFullPenalty = ($fillM >= 0.90 || $fillC >= 0.90) ? -0.10 : 0.0;
            $energyDropPenalty = ($energyBefore >= 0.0 && $energyAfter < 0.0) ? -0.45 : 0.0;

            return max(-1.0, min(1.0, $prodGain + $nearFullPenalty + $energyDropPenalty));
        }

        if ($energyBefore < 0.0 && $energyAfter > $energyBefore) {
            $energyBonus = 0.35;
        } elseif ($energyBefore >= 0.0 && $energyAfter < 0.0) {
            $energyBonus = -0.45;
        } elseif ($energyAfter >= 0.0) {
            $energyBonus = 0.10;
        } else {
            $energyBonus = -0.10;
        }

        // Discourage unneeded storage upgrades, probe/recycler/sat spam, or ships under energy deficit from polluting positive RL transitions.
        $shapingAdj = 0.0;
        if ($actionBucket >= 5 && $actionBucket <= 7 && !$safetyLocked && ($stateFeatures[$actionBucket - 2] ?? 0.0) < 0.72) {
            $shapingAdj = -0.20;
        } elseif ($actionBucket === 38 && ($stateFeatures[54] ?? 0.0) > 0.45) {
            $shapingAdj = -0.25;
        } elseif ($actionBucket === 37 && ($stateFeatures[53] ?? 0.0) > 0.55) {
            $shapingAdj = -0.20;
        } elseif ($actionBucket === 39 && ($stateFeatures[6] ?? 0.0) >= 0.05) {
            $shapingAdj = -0.20;
        } elseif ($actionBucket >= 28 && $actionBucket <= 45 && $actionBucket !== 39 && $energyBefore < 0.0) {
            $shapingAdj = -0.25;
        }

        $execBonus = $executed ? (($actionBucket >= 28 && $actionBucket <= 45) ? 0.01 : 0.05) : -0.10;

        return max(-1.0, min(1.0, $prodGain + $energyBonus + $execBonus + $shapingAdj));
    }

    /**
     * @param array<int, float> $stateFeatures
     * @param array<int, float> $nextStateFeatures
     * @param array{batch_scale?: float, strategy?: array{expedition_appetite: float, merchant_urgency: float, colonize_priority: float, fleet_aggression: float}}|null $auxMeta
     */
    public function recordMacroTransition(
        BotContext $context,
        array $stateFeatures,
        int $actionBucket,
        string $actionKey,
        bool $executed,
        bool $aiOverrode,
        bool $safetyLocked,
        array $nextStateFeatures,
        float $deltaProdMsu,
        float $energyBefore,
        float $energyAfter,
        array|null $auxMeta = null,
        string $aiMode = 'off',
        string $decisionSource = 'php',
        float $prodMsuBefore = 0.0,
    ): void {
        if (!$this->isEnabled()) {
            return;
        }

        // Sub-sample repetitive shipyard/defense queues and passive save_resources (keeps 100% of buildings, techs & LF).
        if ($actionBucket >= 28 && $actionBucket <= 45) {
            $unitSampleRate = max(1, (int) config('bots.trajectory_unit_sample_rate', 8));
            if ($unitSampleRate > 1 && random_int(1, $unitSampleRate) !== 1) {
                return;
            }
        } elseif ($actionBucket === 47) {
            $saveSampleRate = max(1, (int) config('bots.trajectory_save_sample_rate', 10));
            if ($saveSampleRate > 1 && random_int(1, $saveSampleRate) !== 1) {
                return;
            }
        }

        $reward = self::computeTransitionReward(
            $actionBucket,
            $stateFeatures,
            $executed,
            $safetyLocked,
            $deltaProdMsu,
            $energyBefore,
            $energyAfter
        );

        $payload = [
            'kind' => 'macro_transition',
            'schema_version' => BotAiFfiService::SCHEMA_VERSION,
            'feature_dim' => count($stateFeatures),
            'action_dim' => BotAiFfiService::MACRO_ACTION_DIM,
            'ai_mode' => $aiMode,
            'decision_source' => $decisionSource,
            'ts' => Date::now()->timestamp,
            'bot_id' => $context->botId,
            'planet_id' => $context->planetId,
            'profile' => $context->profile,
            'sub_type' => $context->subType,
            'features' => array_map(static fn (float $v): float => round($v, 5), $stateFeatures),
            'action_bucket' => $actionBucket,
            'action_key' => $actionKey,
            'executed' => $executed,
            'ai_overrode' => $aiOverrode,
            'safety_locked' => $safetyLocked,
            'reward' => round($reward, 4),
            'prod_msu_before' => round($prodMsuBefore, 2),
            'energy_before' => round($energyBefore, 2),
            'delta_prod_msu' => round($deltaProdMsu, 2),
            'next_features' => array_map(static fn (float $v): float => round($v, 5), $nextStateFeatures),
        ];

        if ($auxMeta !== null && isset($auxMeta['batch_scale'], $auxMeta['strategy'])) {
            $payload['batch_scale'] = round((float) $auxMeta['batch_scale'], 4);
            $payload['strategy'] = [
                round((float) ($auxMeta['strategy']['expedition_appetite'] ?? 0.5), 4),
                round((float) ($auxMeta['strategy']['merchant_urgency'] ?? 0.5), 4),
                round((float) ($auxMeta['strategy']['colonize_priority'] ?? 0.5), 4),
                round((float) ($auxMeta['strategy']['fleet_aggression'] ?? 0.5), 4),
            ];
        }

        $this->appendLine($payload);
    }

    /**
     * @param array<int, float> $features
     */
    public function recordRaidDispatch(
        int $botId,
        int $planetId,
        string $targetCoord,
        array $features,
        int $expectedLoot,
        int $expectedDebris,
        float $aiRaidScore,
        int $targetPlanetType = 1,
        int|null $expectedArrivalTs = null,
    ): void {
        if (!$this->isEnabled()) {
            return;
        }

        $payload = [
            'kind' => 'raid_dispatch',
            'schema_version' => BotAiFfiService::SCHEMA_VERSION,
            'feature_dim' => count($features),
            'action_dim' => BotAiFfiService::MACRO_ACTION_DIM,
            'ts' => Date::now()->timestamp,
            'bot_id' => $botId,
            'planet_id' => $planetId,
            'target' => $targetCoord,
            'target_planet_type' => $targetPlanetType,
            'features' => array_map(static fn (float $v): float => round($v, 5), $features),
            'expected_loot' => $expectedLoot,
            'expected_debris' => $expectedDebris,
            'ai_raid_score' => round($aiRaidScore, 4),
        ];

        if ($expectedArrivalTs !== null && $expectedArrivalTs > 0) {
            $payload['expected_arrival_ts'] = $expectedArrivalTs;
        }

        $this->appendLine($payload);
    }

    /**
     * @param array<string, mixed> $record
     */
    private function appendLine(array $record): void
    {
        try {
            $path = $this->getLogPath();
            $dir = dirname($path);
            if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
                return;
            }

            $halfCapBytes = max(1, (int) config('bots.trajectory_max_mb', 500)) * 1024 * 512;
            if (is_file($path) && (int) filesize($path) >= $halfCapBytes) {
                $backup = $path . '.1';
                if (is_file($backup)) {
                    @unlink($backup);
                }
                @rename($path, $backup);
            }

            $json = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json !== false) {
                $isNew = !is_file($path);
                @file_put_contents($path, $json . "\n", FILE_APPEND | LOCK_EX);
                if ($isNew) {
                    @chmod($path, 0666);
                }
            }
        } catch (Throwable) {
            // Telemetry logging must never interrupt bot execution
        }
    }
}

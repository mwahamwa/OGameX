<?php

namespace Modules\Bots\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Bots\Services\BotAiFfiService;
use Modules\Bots\Services\BotAiTrajectoryLogger;
use Modules\Bots\Services\BotContext;
use Modules\Bots\Services\BotTechTreePlanner;
use Modules\Bots\Services\BotThreatAdaptationService;
use Modules\Bots\Services\BotTurnService;
use Modules\Bots\Services\DynamicDecisionEngine;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\User;
use Throwable;

/**
 * Exports anonymized OGameX v11 (194D -> 55) macro, RL transition & tactical telemetry for GPU/Colab training.
 */
#[Description('Export anonymized bot states, RL transitions, and battle outcomes to compact JSONL(.gz) for Bot AI v11 (194D -> 55) training.')]
#[Signature('bot:export-ai-dataset
        {--output= : Output path (defaults to storage/app/bot_ai/dataset.jsonl.gz)}
        {--limit-bots=1000 : Maximum number of bot accounts to sample}
        {--limit-battles=150000 : Maximum number of battle reports to sample}
        {--limit-trajectories=1000000 : Maximum logged RL transitions to include}
        {--plain : Write uncompressed .jsonl instead of .jsonl.gz}')]
class ExportBotAiDataset extends Command
{
    public function handle(
        PlayerServiceFactory $playerServiceFactory,
        BotTurnService $botTurnService,
        BotAiFfiService $botAiFfiService,
        BotAiTrajectoryLogger $trajectoryLogger,
        BotTechTreePlanner $techTreePlanner,
        BotThreatAdaptationService $threatAdaptationService,
    ): int {
        $plain = (bool) $this->option('plain');
        $defaultPath = storage_path('app/bot_ai/' . ($plain ? 'dataset.jsonl' : 'dataset.jsonl.gz'));
        $outputPath = (string) ($this->option('output') ?: $defaultPath);

        $dir = dirname($outputPath);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            $this->error("Unable to create output directory: {$dir}");

            return self::FAILURE;
        }

        // Evaluate pure PHP heuristic teacher without triggering ONNX inference during export.
        $disabledAi = new class () extends BotAiFfiService {
            public function getMode(): string
            {
                return 'off';
            }
        };
        $teacherEngine = new DynamicDecisionEngine($techTreePlanner, $threatAdaptationService, $disabledAi);

        $limitBots = max(1, (int) $this->option('limit-bots'));
        $limitBattles = max(0, (int) $this->option('limit-battles'));
        $limitTrajectories = max(0, (int) $this->option('limit-trajectories'));

        $outHandle = $plain ? @fopen($outputPath, 'wb') : @gzopen($outputPath, 'wb9');
        if ($outHandle === false) {
            $this->error("Failed to open output: {$outputPath}");

            return self::FAILURE;
        }
        $writeLine = static function (string $line) use ($plain, $outHandle): void {
            if ($plain) {
                fwrite($outHandle, $line . "\n");
            } else {
                gzwrite($outHandle, $line . "\n");
            }
        };

        $macroCount = 0;
        $transitionCount = 0;
        $raidCount = 0;
        $realMatchedRaidCount = 0;

        $researchesList = [
            'energy_technology', 'laser_technology', 'ion_technology', 'hyperspace_technology',
            'plasma_technology', 'combustion_drive', 'impulse_drive', 'hyperspace_drive',
            'espionage_technology', 'computer_technology', 'astrophysics',
            'intergalactic_research_network', 'graviton_technology', 'weapon_technology',
            'shielding_technology', 'armor_technology',
        ];

        /** @var array<int, int> $macroBucketCounts */
        $macroBucketCounts = [];
        $bots = User::where('is_bot', true)
            ->orderBy('id')
            ->limit($limitBots)
            ->get(['id', 'username', 'bot_profile', 'bot_sub_type', 'character_class']);

        foreach ($bots as $bot) {
            try {
                $player = $playerServiceFactory->make($bot->id, true);
                $profile = $bot->bot_profile ?: $botTurnService->determineProfile($bot->id);
                $subType = $bot->bot_sub_type ?: $botTurnService->determineSubType($bot->id);

                $researchesLevels = [];
                foreach ($researchesList as $techName) {
                    $researchesLevels[$techName] = $player->getResearchLevel($techName);
                }

                $threat = $threatAdaptationService->analyzeThreatProfile($bot->id);

                foreach ($player->planets->all() as $planet) {
                    $context = new BotContext(
                        botId: $bot->id,
                        botName: 'bot_' . $bot->id,
                        planetId: $planet->getPlanetId(),
                        planetName: 'planet_' . $planet->getPlanetId(),
                        profile: $profile,
                        playerService: $player,
                        planetService: $planet,
                        researches: $researchesLevels,
                        characterClass: (int) ($bot->character_class ?? 0),
                        subType: $subType,
                        incomingThreat: (bool) ($threat['alert_mode'] ?? false)
                    );

                    // Macro snapshot MUST compute live [84..193] legal_mask & action_readiness (never zero-padded raid path)
                    $features = $botAiFfiService->extractFeatures($context);

                    $ranked = $teacherEngine->evaluateRankedActions($context);
                    $bucket = null;
                    $teacherScore = 0.0;
                    foreach ($ranked as $candidate) {
                        $mapped = $botAiFfiService->mapActionToBucket($candidate);
                        if ($mapped !== null) {
                            $bucket = $mapped;
                            $teacherScore = $candidate->score;
                            break;
                        }
                    }
                    if ($bucket === null) {
                        continue;
                    }

                    // Keep macro snapshots balanced so storage/cargo fallbacks never drown out mines and techs
                    $macroCap = (($bucket >= 5 && $bucket <= 7) || ($bucket >= 28 && $bucket <= 45)) ? 80 : 350;
                    if (($macroBucketCounts[$bucket] ?? 0) >= $macroCap) {
                        continue;
                    }
                    $macroBucketCounts[$bucket] = ($macroBucketCounts[$bucket] ?? 0) + 1;

                    $encoded = json_encode([
                        'kind' => 'macro',
                        'schema_version' => BotAiFfiService::SCHEMA_VERSION,
                        'feature_dim' => count($features),
                        'action_dim' => BotAiFfiService::MACRO_ACTION_DIM,
                        'features' => array_map(static fn (float $v): float => round($v, 5), $features),
                        'action_bucket' => $bucket,
                        'teacher_score' => round($teacherScore, 2),
                    ], JSON_THROW_ON_ERROR);

                    $writeLine($encoded);
                    $macroCount++;
                }
            } catch (Throwable) {
                continue;
            } finally {
                $playerServiceFactory->clearInstances();
            }
        }

        // Stream logged RL transitions and pre-raid dispatch feature vectors (active + rotated .1)
        /** @var array<string, array<int, array{ts: int, expected_arrival_ts: int|null, features: array<int, float>}>> $raidDispatchIndex */
        $raidDispatchIndex = [];
        /** @var array<int, array<int, string>> $transitionBuckets */
        $transitionBuckets = [];
        /** @var array<int, int> $transitionBucketTotals */
        $transitionBucketTotals = [];
        if ($limitTrajectories > 0 || $limitBattles > 0) {
            $baseLogPath = $trajectoryLogger->getLogPath();
            /** @var array<string, array<int, array{ts: int, reward: float, prod_msu: float|null, energy: float|null, bucket: int, executed: bool, safety_locked: bool, shaping_feats: array<int, float>, deferred_dt: int, deferred_delta_prod: float|null}>> $planetStepSeq */
            $planetStepSeq = [];
            /** @var array<string, int> $planetStepCursor */
            $planetStepCursor = [];
            if ($limitTrajectories > 0) {
                foreach ([$baseLogPath . '.1', $baseLogPath] as $logFile) {
                    if (!is_file($logFile)) {
                        continue;
                    }
                    $fh = @fopen($logFile, 'rb');
                    if ($fh === false) {
                        continue;
                    }
                    while (($rawLine = fgets($fh)) !== false) {
                        $decoded = json_decode($rawLine, true);
                        if (!is_array($decoded) || ($decoded['kind'] ?? '') !== 'macro_transition') {
                            continue;
                        }
                        if (!empty($decoded['bot_id']) && !empty($decoded['planet_id'])) {
                            $seqKey = ((int) $decoded['bot_id']) . ':' . ((int) $decoded['planet_id']);
                            $featsRaw = is_array($decoded['features'] ?? null) ? $decoded['features'] : [];
                            $shapingFeats = [];
                            foreach ([3, 4, 5, 6, 53, 54] as $fIdx) {
                                if (isset($featsRaw[$fIdx])) {
                                    $shapingFeats[$fIdx] = (float) $featsRaw[$fIdx];
                                }
                            }
                            $planetStepSeq[$seqKey][] = [
                                'ts' => (int) ($decoded['ts'] ?? 0),
                                'reward' => (float) ($decoded['reward'] ?? 0.0),
                                'prod_msu' => isset($decoded['prod_msu_before']) ? (float) $decoded['prod_msu_before'] : null,
                                'energy' => isset($decoded['energy_before']) ? (float) $decoded['energy_before'] : null,
                                'bucket' => (int) ($decoded['action_bucket'] ?? -1),
                                'executed' => !array_key_exists('executed', $decoded) || (bool) $decoded['executed'],
                                'safety_locked' => !empty($decoded['safety_locked']),
                                'shaping_feats' => $shapingFeats,
                                'deferred_dt' => 0,
                                'deferred_delta_prod' => null,
                            ];
                        }
                    }
                    fclose($fh);
                }

                // Lot 4.2: recompute deferred multi-tick outcomes (t -> t+Δt, 30s..7200s) so non-instant
                // buildings/energy rescues reflect real completion gains instead of +1ms post-queue zeros.
                foreach ($planetStepSeq as $seqKey => $steps) {
                    $stepCount = count($steps);
                    $updatedSteps = $steps;
                    for ($i = 0; $i < $stepCount; $i++) {
                        $curStep = $steps[$i];
                        $curProd = $curStep['prod_msu'];
                        $curEnergy = $curStep['energy'];
                        if ($curProd === null || $curEnergy === null) {
                            continue;
                        }

                        $curTs = $curStep['ts'];
                        $bestIdx = null;
                        $bestProdDelta = 0.0;
                        $energyRecovered = false;
                        $maxLookahead = min($stepCount - 1, $i + 24);

                        for ($j = $i + 1; $j <= $maxLookahead; $j++) {
                            $futStep = $steps[$j];
                            $dt = $futStep['ts'] - $curTs;
                            if ($dt > 7200) {
                                break;
                            }
                            if ($dt < 30 || $futStep['prod_msu'] === null || $futStep['energy'] === null) {
                                continue;
                            }

                            $futProd = $futStep['prod_msu'];
                            $futEnergy = $futStep['energy'];
                            $prodDelta = $futProd - $curProd;

                            if ($curEnergy < 0.0) {
                                if ($futEnergy > $curEnergy) {
                                    $bestIdx = $j;
                                    $energyRecovered = true;
                                    break;
                                }
                                if ($dt <= 3600) {
                                    $bestIdx = $j;
                                }
                            } else {
                                if ($prodDelta > $bestProdDelta + 0.01) {
                                    $bestProdDelta = $prodDelta;
                                    $bestIdx = $j;
                                } elseif ($bestIdx === null && $dt <= 3600) {
                                    $bestIdx = $j;
                                } elseif ($bestProdDelta <= 0.01 && $futEnergy < 0.0 && $dt <= 3600) {
                                    $bestIdx = $j;
                                }
                            }
                        }

                        if ($bestIdx !== null && ($energyRecovered || $steps[$bestIdx]['prod_msu'] !== null)) {
                            $bestStep = $steps[$bestIdx];
                            $futProd = (float) $bestStep['prod_msu'];
                            $futEnergy = (float) $bestStep['energy'];
                            $deferredDeltaProd = $futProd - $curProd;
                            $curStep['reward'] = round(
                                BotAiTrajectoryLogger::computeTransitionReward(
                                    $curStep['bucket'],
                                    $curStep['shaping_feats'],
                                    $curStep['executed'],
                                    $curStep['safety_locked'],
                                    $deferredDeltaProd,
                                    $curEnergy,
                                    $futEnergy
                                ),
                                4
                            );
                            $curStep['deferred_dt'] = $bestStep['ts'] - $curTs;
                            $curStep['deferred_delta_prod'] = round($deferredDeltaProd, 2);
                            $updatedSteps[$i] = $curStep;
                        }
                    }
                    $planetStepSeq[$seqKey] = $updatedSteps;
                }
            }

            foreach ([$baseLogPath . '.1', $baseLogPath] as $logFile) {
                if (!is_file($logFile)) {
                    continue;
                }
                $fh = @fopen($logFile, 'rb');
                if ($fh === false) {
                    continue;
                }
                while (($rawLine = fgets($fh)) !== false) {
                    $decoded = json_decode($rawLine, true);
                    if (!is_array($decoded) || empty($decoded['kind'])) {
                        continue;
                    }
                    $kind = (string) $decoded['kind'];
                    if ($kind === 'macro_transition' && $limitTrajectories > 0 && is_array($decoded['features'] ?? null) && is_array($decoded['next_features'] ?? null)) {
                        $reward = (float) ($decoded['reward'] ?? 0.0);
                        $return5Step = $reward;
                        $deferredDt = 0;
                        $deferredDeltaProd = null;
                        if (!empty($decoded['bot_id']) && !empty($decoded['planet_id'])) {
                            $seqKey = ((int) $decoded['bot_id']) . ':' . ((int) $decoded['planet_id']);
                            $pos = $planetStepCursor[$seqKey] ?? 0;
                            $planetStepCursor[$seqKey] = $pos + 1;
                            if (isset($planetStepSeq[$seqKey][$pos])) {
                                $reward = $planetStepSeq[$seqKey][$pos]['reward'];
                                $deferredDt = $planetStepSeq[$seqKey][$pos]['deferred_dt'];
                                $deferredDeltaProd = $planetStepSeq[$seqKey][$pos]['deferred_delta_prod'];
                                $g5 = 0.0;
                                $gammaPow = 1.0;
                                $prevStepTs = $planetStepSeq[$seqKey][$pos]['ts'];
                                for ($k = 0; $k < 5 && isset($planetStepSeq[$seqKey][$pos + $k]); $k++) {
                                    $stepItem = $planetStepSeq[$seqKey][$pos + $k];
                                    if ($k > 0 && ($stepItem['ts'] - $prevStepTs) > 3600) {
                                        break;
                                    }
                                    $g5 += $gammaPow * $stepItem['reward'];
                                    $gammaPow *= 0.90;
                                    $prevStepTs = $stepItem['ts'];
                                }
                                $return5Step = $g5;
                            }
                        }

                        $bucket = (int) ($decoded['action_bucket'] ?? -1);
                        $rawFeats = is_array($decoded['features'] ?? null) ? $decoded['features'] : [];
                        $rawNext = is_array($decoded['next_features'] ?? null) ? $decoded['next_features'] : [];
                        $featCount = count($rawFeats);
                        $nextCount = count($rawNext);
                        $validTransitionDims = [
                            BotAiFfiService::LEGACY_FEATURE_DIM => BotAiFfiService::LEGACY_MACRO_ACTION_DIM,
                            BotAiFfiService::V10_FEATURE_DIM => BotAiFfiService::V10_MACRO_ACTION_DIM,
                            BotAiFfiService::FEATURE_DIM => BotAiFfiService::MACRO_ACTION_DIM,
                        ];
                        // Require full action-aware feature vectors (168/184/194D; never fake-pad legacy 64D/72D rows)
                        if (
                            !isset($validTransitionDims[$featCount])
                            || $nextCount !== $featCount
                            || $bucket < 0
                            || $bucket >= $validTransitionDims[$featCount]
                        ) {
                            continue;
                        }
                        $inferredActionDim = $validTransitionDims[$featCount];
                        $paddedFeats = array_map('floatval', $rawFeats);
                        $paddedNext = array_map('floatval', $rawNext);
                        if (array_key_exists('executed', $decoded) && !$decoded['executed']) {
                            continue;
                        }
                        if ($reward < 0.05) {
                            continue;
                        }
                        if ($bucket >= 5 && $bucket <= 7 && ($paddedFeats[$bucket - 2] ?? 0.0) < 0.72 && empty($decoded['safety_locked'])) {
                            continue;
                        }
                        if ($bucket === 38 && ($paddedFeats[54] ?? 0.0) > 0.45) {
                            continue;
                        }
                        if ($bucket === 37 && ($paddedFeats[53] ?? 0.0) > 0.55) {
                            continue;
                        }
                        if ($bucket === 39 && ($paddedFeats[6] ?? 0.0) >= 0.05) {
                            continue;
                        }
                        if ($bucket >= 28 && $bucket <= 45) {
                            if ($bucket !== 39 && ($paddedFeats[6] ?? 0.0) < 0.0) {
                                continue;
                            }
                            if (!in_array($bucket, [28, 39], true) && ($paddedFeats[8] ?? 0.0) < 0.14) {
                                continue;
                            }
                        }
                        $bucketCap = ($bucket >= 28 && $bucket <= 45) ? 800 : 6000;
                        $seen = ($transitionBucketTotals[$bucket] ?? 0) + 1;
                        $transitionBucketTotals[$bucket] = $seen;
                        $rowPayload = [
                            'kind' => 'macro_transition',
                            'schema_version' => (int) ($decoded['schema_version'] ?? ($featCount === BotAiFfiService::LEGACY_FEATURE_DIM ? 9 : BotAiFfiService::SCHEMA_VERSION)),
                            'feature_dim' => count($paddedFeats),
                            'action_dim' => (int) ($decoded['action_dim'] ?? $inferredActionDim),
                            'ai_mode' => (string) ($decoded['ai_mode'] ?? 'unknown'),
                            'decision_source' => (string) ($decoded['decision_source'] ?? 'unknown'),
                            'features' => $paddedFeats,
                            'action_bucket' => $bucket,
                            'reward' => $reward,
                            'return_5step' => round($return5Step, 4),
                            'next_features' => $paddedNext,
                            'executed' => true,
                            'ai_overrode' => (bool) ($decoded['ai_overrode'] ?? false),
                        ];
                        if ($deferredDt > 0) {
                            $rowPayload['deferred_dt'] = $deferredDt;
                            if ($deferredDeltaProd !== null) {
                                $rowPayload['deferred_delta_prod_msu'] = $deferredDeltaProd;
                            }
                        }
                        if (isset($decoded['batch_scale'], $decoded['strategy']) && is_array($decoded['strategy'])) {
                            $rowPayload['batch_scale'] = (float) $decoded['batch_scale'];
                            $rowPayload['strategy'] = array_map('floatval', $decoded['strategy']);
                        }
                        $encodedRow = json_encode($rowPayload, JSON_THROW_ON_ERROR);
                        if (!isset($transitionBuckets[$bucket]) || count($transitionBuckets[$bucket]) < $bucketCap) {
                            $transitionBuckets[$bucket][] = $encodedRow;
                        } else {
                            // Reservoir sampling keeps newer v4.2/v4.3 samples alongside earlier history
                            $slot = random_int(0, $seen - 1);
                            if ($slot < $bucketCap) {
                                $transitionBuckets[$bucket][$slot] = $encodedRow;
                            }
                        }
                    } elseif ($kind === 'raid_dispatch' && !empty($decoded['bot_id']) && !empty($decoded['target']) && is_array($decoded['features'] ?? null)) {
                        $targetPlanetType = (int) ($decoded['target_planet_type'] ?? 1);
                        $key = ((int) $decoded['bot_id']) . ':' . ((string) $decoded['target']) . ':' . $targetPlanetType;
                        $rfCount = count($decoded['features']);
                        if (in_array($rfCount, [
                            64,
                            BotAiFfiService::LEGACY_BASE_FEATURE_DIM,
                            BotAiFfiService::BASE_FEATURE_DIM,
                            BotAiFfiService::LEGACY_FEATURE_DIM,
                            BotAiFfiService::V10_FEATURE_DIM,
                            BotAiFfiService::FEATURE_DIM,
                        ], true)) {
                            $baseSlice = array_slice(
                                array_map(static fn (mixed $v): float => round((float) $v, 5), $decoded['features']),
                                0,
                                min($rfCount, BotAiFfiService::LEGACY_BASE_FEATURE_DIM)
                            );
                            $raidDispatchIndex[$key][] = [
                                'ts' => (int) ($decoded['ts'] ?? 0),
                                'expected_arrival_ts' => isset($decoded['expected_arrival_ts']) ? (int) $decoded['expected_arrival_ts'] : null,
                                'features' => array_pad($baseSlice, BotAiFfiService::FEATURE_DIM, 0.0),
                            ];
                        }
                    }
                }
                fclose($fh);
            }

            unset($planetStepSeq, $planetStepCursor);
            foreach ($transitionBuckets as $bucketRows) {
                foreach ($bucketRows as $rowLine) {
                    if ($transitionCount >= $limitTrajectories) {
                        break 2;
                    }
                    $writeLine($rowLine);
                    $transitionCount++;
                }
            }
            unset($transitionBuckets, $transitionBucketTotals);
        }

        if ($limitBattles > 0) {
            $decodeJson = static function (mixed $raw): array {
                if (is_array($raw)) {
                    return $raw;
                }
                if (!is_string($raw) || $raw === '') {
                    return [];
                }
                $decoded = json_decode($raw, true);

                return is_array($decoded) ? $decoded : [];
            };

            $lastReportId = PHP_INT_MAX;
            $remainingBattles = $limitBattles;
            while ($remainingBattles > 0) {
                $batchSize = min(1000, $remainingBattles);
                $reports = DB::table('battle_reports')
                    ->where('id', '<', $lastReportId)
                    ->orderByDesc('id')
                    ->limit($batchSize)
                    ->get(['id', 'planet_galaxy', 'planet_system', 'planet_position', 'planet_type', 'attacker', 'defender', 'loot', 'debris', 'created_at']);

                if ($reports->isEmpty()) {
                    break;
                }

                foreach ($reports as $report) {
                    $lastReportId = (int) $report->id;
                    $remainingBattles--;

                    $loot = $decodeJson($report->loot ?? null);
                    $debris = $decodeJson($report->debris ?? null);
                    $attacker = $decodeJson($report->attacker ?? null);
                    $defender = $decodeJson($report->defender ?? null);

                    $lootTotal = (float) (($loot['metal'] ?? 0) + ($loot['crystal'] ?? 0) + ($loot['deuterium'] ?? 0));
                    $debrisTotal = (float) (($debris['metal'] ?? 0) + ($debris['crystal'] ?? 0));
                    $attLoss = (float) ($attacker['resource_loss'] ?? 0);

                    $defStart = 0.0;
                    $defUnits = $defender['units'] ?? [];
                    if (is_array($defUnits)) {
                        foreach ($defUnits as $cnt) {
                            $defStart += (float) $cnt;
                        }
                    }

                    $defFleetStart = 0.0;
                    $attSurvivors = 0;
                    $attCombatStart = 0;
                    $attCargoStart = 0;
                    $attFleets = $attacker['fleets'] ?? [];
                    if (is_array($attFleets)) {
                        foreach ($attFleets as $fl) {
                            if (!is_array($fl)) {
                                continue;
                            }
                            if (is_array($fl['units'] ?? null)) {
                                foreach ($fl['units'] as $unitKey => $cnt) {
                                    $qty = (int) $cnt;
                                    if (in_array((string) $unitKey, ['small_cargo', 'large_cargo'], true)) {
                                        $attCargoStart += $qty;
                                    } elseif (!in_array((string) $unitKey, ['espionage_probe', 'recycler', 'colony_ship', 'solar_satellite'], true)) {
                                        $attCombatStart += $qty;
                                    }
                                }
                            }
                            if (is_array($fl['units_result'] ?? null)) {
                                foreach ($fl['units_result'] as $cnt) {
                                    $attSurvivors += (int) $cnt;
                                }
                            }
                        }
                    }

                    $defSurvivors = 0;
                    $defFleets = $defender['fleets'] ?? [];
                    if (is_array($defFleets)) {
                        foreach ($defFleets as $fl) {
                            if (!is_array($fl)) {
                                continue;
                            }
                            if (is_array($fl['units'] ?? null)) {
                                foreach ($fl['units'] as $cnt) {
                                    $defFleetStart += (float) $cnt;
                                }
                            }
                            if (is_array($fl['units_result'] ?? null)) {
                                foreach ($fl['units_result'] as $cnt) {
                                    $defSurvivors += (int) $cnt;
                                }
                            }
                        }
                    }
                    $defTotalStart = $defStart + $defFleetStart;

                    $attTech = is_array($attacker['weapon_technology'] ?? null) ? 0 : (int) ($attacker['weapon_technology'] ?? 0);
                    $attackerId = is_array($attacker['player_id'] ?? null) ? 0 : (int) ($attacker['player_id'] ?? 0);
                    $won = ($attSurvivors > 0 && $defSurvivors === 0) || $lootTotal > 0.0;

                    // Match real pre-raid state vector causally by (attacker, coord, planet_type) + exact arrival window (>2h flights supported)
                    $matchedFeatures = null;
                    $targetCoordStr = "{$report->planet_galaxy}:{$report->planet_system}:{$report->planet_position}";
                    $reportPlanetType = (int) ($report->planet_type ?? 1);
                    $matchKey = "{$attackerId}:{$targetCoordStr}:{$reportPlanetType}";
                    if ($attackerId > 0 && isset($raidDispatchIndex[$matchKey])) {
                        $reportTs = $report->created_at !== null
                            ? (int) Date::parse((string) $report->created_at, (string) config('app.timezone', 'UTC'))->timestamp
                            : 0;
                        $bestDelta = PHP_INT_MAX;
                        foreach ($raidDispatchIndex[$matchKey] as $entry) {
                            // Never match a dispatch logged after the battle already happened
                            if ($entry['ts'] > $reportTs + 5) {
                                continue;
                            }
                            if ($entry['expected_arrival_ts'] !== null && $entry['expected_arrival_ts'] > 0) {
                                $arrivalDelta = abs($reportTs - $entry['expected_arrival_ts']);
                                if ($arrivalDelta <= 1800 && $arrivalDelta < $bestDelta) {
                                    $bestDelta = $arrivalDelta;
                                    $matchedFeatures = $entry['features'];
                                }
                            } else {
                                $flightDelta = max(0, $reportTs - $entry['ts']);
                                if ($flightDelta <= 28800 && $flightDelta < $bestDelta) {
                                    $bestDelta = $flightDelta;
                                    $matchedFeatures = $entry['features'];
                                }
                            }
                        }
                    }

                    $realFeaturesUsed = $matchedFeatures !== null && count($matchedFeatures) === BotAiFfiService::FEATURE_DIM;

                    // Exclude legacy blind suicides and tiny 1..3-ship ACS scout losses against heavy defenses
                    if (!$won && $attCombatStart === 0 && $attLoss > 0.0 && ($defTotalStart > 0.0 || ($realFeaturesUsed && ($matchedFeatures[30] ?? 0.0) <= 0.0))) {
                        continue;
                    }
                    if (!$won && $attCombatStart <= 3 && $attLoss > 0.0 && $defTotalStart >= 50.0) {
                        continue;
                    }
                    if ($realFeaturesUsed && ($matchedFeatures[30] ?? 0.0) <= 0.001 && (!$won || $defTotalStart > 5.0)) {
                        continue;
                    }

                    // Target raid_score in [-1, 1]: rewards clean high-loot wins, penalizes losses and tiny-loot bunkers.
                    $totalGain = $lootTotal + $debrisTotal;
                    $gainRatio = ($totalGain - $attLoss) / max(50000.0, $totalGain + $attLoss);
                    $wealthBonus = $won ? (0.20 * min(1.0, $totalGain / 300000.0)) : 0.0;
                    $raidTarget = max(-1.0, min(1.0, ($won ? 0.30 : -0.55) + 0.50 * $gainRatio + $wealthBonus));

                    if ($realFeaturesUsed) {
                        $features = $matchedFeatures;
                        $realMatchedRaidCount++;
                    } else {
                        $features = array_fill(0, BotAiFfiService::FEATURE_DIM, 0.0);
                        $features[18] = min(1.5, $attTech / 25.0);
                        $features[28] = min(1.5, log1p(max(0.0, $lootTotal)) / 20.0);
                        $features[29] = min(1.5, log1p(max(0.0, $debrisTotal)) / 20.0);
                        $features[30] = min(1.5, log1p($defTotalStart) / 15.0);
                        $features[31] = $lootTotal > 0.0 ? 0.30 : 0.15;
                        $features[44] = min(1.5, ($attTech * 3) / 60.0);
                        $features[45] = min(1.5, log1p((float) $attCombatStart) / 12.0);
                        $features[47] = min(1.5, log1p((float) $attCargoStart) / 10.0);
                    }

                    $encoded = json_encode([
                        'kind' => 'raid',
                        'features' => array_map(static fn (float $v): float => round($v, 5), $features),
                        'raid_target' => round($raidTarget, 4),
                        'won' => $won ? 1 : 0,
                        'real_features' => $realFeaturesUsed,
                    ], JSON_THROW_ON_ERROR);

                    $writeLine($encoded);
                    $raidCount++;
                }
            }
        }

        if ($plain) {
            fclose($outHandle);
        } else {
            gzclose($outHandle);
        }

        $sizeKb = round(((int) filesize($outputPath)) / 1024, 2);
        $this->info("Exported {$macroCount} macro snapshots, {$transitionCount} RL transitions, and {$raidCount} raid samples ({$realMatchedRaidCount} with real pre-raid state) -> {$outputPath} ({$sizeKb} KB)");

        return self::SUCCESS;
    }
}

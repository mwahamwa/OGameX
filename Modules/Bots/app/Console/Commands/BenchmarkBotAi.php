<?php

namespace Modules\Bots\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Modules\Bots\Services\BotAction;
use Modules\Bots\Services\BotAiFfiService;
use Modules\Bots\Services\BotContext;
use Modules\Bots\Services\BotTechTreePlanner;
use Modules\Bots\Services\BotThreatAdaptationService;
use Modules\Bots\Services\BotTurnService;
use Modules\Bots\Services\DynamicDecisionEngine;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\User;
use OGame\Services\BuildingQueueService;
use OGame\Services\LifeformService;
use OGame\Services\PlanetService;
use OGame\Services\UnitQueueService;
use Throwable;

/**
 * Benchmarks Bot AI v2 (PHP heuristics) vs Bot AI v3 (Colab ONNX + Rust FFI)
 * on live universe planet states without mutating DB state.
 */
#[Description('Run a read-only Before/After AI intelligence & latency benchmark (PHP heuristics vs live ONNX mode).')]
#[Signature('bot:benchmark-ai
        {--bots=30 : Maximum number of bots to evaluate}
        {--mode= : AI mode to benchmark (autonomous or active; defaults to configured bots.ai_mode)}
        {--strict : Exit non-zero if FFI load, SQL=0, critical safety, or raid separation fails}
        {--save-report= : Optional JSON output file path}')]
class BenchmarkBotAi extends Command
{
    public function handle(
        PlayerServiceFactory $playerServiceFactory,
        BotTurnService $botTurnService,
        BotAiFfiService $botAiFfiService,
        BotTechTreePlanner $techTreePlanner,
        BotThreatAdaptationService $threatAdaptationService,
    ): int {
        $limitBots = max(1, (int) $this->option('bots'));
        $strict = (bool) $this->option('strict');
        $requestedMode = $this->option('mode');
        $targetMode = is_string($requestedMode) && in_array($requestedMode, ['active', 'autonomous'], true)
            ? $requestedMode
            : (in_array((string) config('bots.ai_mode', 'autonomous'), ['active', 'autonomous'], true)
                ? (string) config('bots.ai_mode', 'autonomous')
                : 'autonomous');

        $bots = User::where('is_bot', true)
            ->orderBy('id')
            ->limit($limitBots)
            ->get(['id', 'bot_profile', 'bot_sub_type', 'character_class']);

        if ($bots->isEmpty()) {
            $this->warn('No bots found in database to benchmark.');

            return $strict ? self::FAILURE : self::SUCCESS;
        }

        $modelPath = $botAiFfiService->getDefaultModelPath();
        $hasModel = is_file($modelPath) && is_file($botAiFfiService->getLibraryPath());
        if (!$hasModel) {
            $this->warn("ONNX model or Rust FFI library missing ({$modelPath}); after pass will measure fallback.");
        }

        $contexts = $this->collectContexts($bots, $playerServiceFactory, $botTurnService);
        if ($contexts === []) {
            $this->warn('No bot planets available to benchmark.');

            return $strict ? self::FAILURE : self::SUCCESS;
        }

        // Warm static/request caches once before Pass 1 & Pass 2 so SQL counts compare cleanly.
        foreach ($contexts as $warmCtx) {
            $botAiFfiService->extractFeatures($warmCtx);
        }
        $this->runPass('off', $contexts, $techTreePlanner, $threatAdaptationService, $botAiFfiService);

        // Pass 1: Before (pure PHP v2 heuristics, ai_mode = off)
        $before = $this->runPass('off', $contexts, $techTreePlanner, $threatAdaptationService, $botAiFfiService);

        // Pass 2: After (ONNX + Rust tract-onnx FFI in the real configured mode)
        $after = $this->runPass($targetMode, $contexts, $techTreePlanner, $threatAdaptationService, $botAiFfiService);

        // Compare decisions & safety invariants
        $changedCount = 0;
        $safetyTotal = 0;
        $safetyPreserved = 0;
        $totalPlanets = count($contexts);

        for ($i = 0; $i < $totalPlanets; $i++) {
            $b = $before['decisions'][$i] ?? null;
            $a = $after['decisions'][$i] ?? null;
            if ($b !== null && $a !== null) {
                $bKey = $b['type'] . ':' . $b['target'];
                $aKey = $a['type'] . ':' . $a['target'];
                if ($bKey !== $aKey) {
                    $changedCount++;
                }

                if ($targetMode === 'autonomous') {
                    // Verify real autonomous safety invariants ONLY when a legal rescue exists (respecting free=1 & storage caps):
                    // 1) Energy blackout with legal solar/fusion/sat -> must pick energy rescue
                    // 2) >=92% overflow with legal storage upgrade -> must pick storage upgrade
                    // 3) Every chosen autonomous action must be strictly legal in live legal_mask[72..119]
                    $ctx = $contexts[$i];
                    $feats = $botAiFfiService->extractFeatures($ctx);
                    $energy = $ctx->getEnergy();
                    $mRatio = $ctx->getMetal() / max(10000.0, $ctx->getMetalStorage());
                    $cRatio = $ctx->getCrystal() / max(10000.0, $ctx->getCrystalStorage());
                    $dRatio = $ctx->getDeuterium() / max(10000.0, $ctx->getDeuteriumStorage());
                    $legOff = BotAiFfiService::BASE_FEATURE_DIM;
                    $legalPower = (($feats[$legOff + 3] ?? 0.0) >= 0.5)
                        || (($feats[$legOff + 4] ?? 0.0) >= 0.5)
                        || (($feats[$legOff + 39] ?? 0.0) >= 0.5);
                    $legalStore = ($mRatio >= 0.92 && ($feats[$legOff + 5] ?? 0.0) >= 0.5)
                        || ($cRatio >= 0.92 && ($feats[$legOff + 6] ?? 0.0) >= 0.5)
                        || ($dRatio >= 0.92 && ($feats[$legOff + 7] ?? 0.0) >= 0.5);

                    if ($energy < 0.0 && $legalPower) {
                        $safetyTotal++;
                        if (in_array($a['target'], ['solar_plant', 'fusion_plant', 'solar_satellite'], true)) {
                            $safetyPreserved++;
                        }
                    } elseif ($legalStore) {
                        $safetyTotal++;
                        if (in_array($a['target'], ['metal_store', 'crystal_store', 'deuterium_store'], true)) {
                            $safetyPreserved++;
                        }
                    } else {
                        $aIdx = array_search($aKey, BotAiFfiService::MACRO_ACTIONS, true);
                        if (is_int($aIdx)) {
                            $safetyTotal++;
                            if (($feats[$legOff + $aIdx] ?? 0.0) >= 0.5) {
                                $safetyPreserved++;
                            }
                        }
                    }
                } elseif ($b['score'] >= 1400.0) {
                    $safetyTotal++;
                    if ($bKey === $aKey) {
                        $safetyPreserved++;
                    }
                }
            }
        }

        $safetyPct = $safetyTotal > 0 ? round(($safetyPreserved / $safetyTotal) * 100.0, 2) : 100.0;
        $changePct = round(($changedCount / max(1, $totalPlanets)) * 100.0, 2);

        $latencies = $after['ffi_latencies_us'];
        sort($latencies);
        $avgUs = $latencies !== [] ? round(array_sum($latencies) / count($latencies), 2) : 0.0;
        $p95Idx = $latencies !== [] ? (int) floor(0.95 * (count($latencies) - 1)) : 0;
        $p95Us = $latencies[$p95Idx] ?? 0.0;
        $ffiUsed = $after['ffi_count'] > 0;

        // Tactical raid discrimination test (frigo vs unprofitable bunker on an armed/cargo context)
        $raidContext = $contexts[0];
        foreach ($contexts as $candidateCtx) {
            if ($candidateCtx->hasCargoShips()) {
                $raidContext = $candidateCtx;
                break;
            }
        }
        $raidSeparation = $this->benchmarkRaidSeparation($raidContext, $botAiFfiService);
        $raidMargin = round($raidSeparation['frigo'] - $raidSeparation['bunker'], 4);
        $raidOk = $raidSeparation['frigo'] >= 0.25 && $raidSeparation['bunker'] <= -0.25 && $raidMargin >= 0.50;
        $safetyOk = $safetyPreserved === $safetyTotal;
        $sqlOk = $after['sql_count'] === 0;
        $overallPass = $hasModel && $ffiUsed && $safetyOk && $raidOk && $sqlOk;

        $this->table(
            ['Metric', 'Before (PHP v2 off)', 'After (ONNX ' . BotAiFfiService::getModelBuildVersion() . ' ' . $targetMode . ')', 'Status / Delta'],
            [
                ['Evaluated Planets', (string) $totalPlanets, (string) $totalPlanets, '—'],
                ['Eval Wall Time (ms)', (string) $before['wall_ms'], (string) $after['wall_ms'], sprintf('%+.2f ms', $after['wall_ms'] - $before['wall_ms'])],
                ['SQL Queries During Eval', (string) $before['sql_count'], (string) $after['sql_count'], $sqlOk ? 'PASS (0 SQL)' : sprintf('FAIL (%+d)', $after['sql_count'] - $before['sql_count'])],
                ['Rust FFI Latency avg / p95 (µs)', '0.00 / 0.00', "{$avgUs} / {$p95Us}", $ffiUsed ? ($p95Us <= 1000.0 ? 'PASS' : 'SLOW') : 'FAIL (FFI OFF)'],
                ['Decisions Different (%)', '0%', "{$changedCount}/{$totalPlanets} ({$changePct}%)", $targetMode],
                ['Critical Safety Preserved', 'Ref', "{$safetyPreserved}/{$safetyTotal} ({$safetyPct}%)", $safetyOk ? 'PASS' : 'FAIL'],
                ['Action Mix (Mines/Infra/Tech/Units)', $before['mix_str'], $after['mix_str'], '—'],
                ['Raid Discrimination (Frigo vs Bunker)', 'Heuristic', sprintf('%.4f vs %.4f', $raidSeparation['frigo'], $raidSeparation['bunker']), ($raidOk ? 'PASS ' : 'FAIL ') . sprintf('(%+.4f)', $raidMargin)],
            ]
        );
        $this->line('BENCHMARK_STATUS=' . ($overallPass ? 'PASS' : 'FAIL'));

        $savePath = $this->option('save-report');
        if (is_string($savePath) && $savePath !== '') {
            $report = [
                'mode' => $targetMode,
                'status' => $overallPass ? 'PASS' : 'FAIL',
                'planets' => $totalPlanets,
                'ffi_loaded' => $ffiUsed,
                'input_dim' => $botAiFfiService->getLoadedInputDim(),
                'action_dim' => $botAiFfiService->getLoadedActionDim(),
                'abi_version' => $botAiFfiService->getLoadedAbiVersion(),
                'before' => [
                    'wall_ms' => $before['wall_ms'],
                    'sql_count' => $before['sql_count'],
                    'mix' => $before['mix'],
                ],
                'after' => [
                    'wall_ms' => $after['wall_ms'],
                    'sql_count' => $after['sql_count'],
                    'mix' => $after['mix'],
                    'ffi_count' => $after['ffi_count'],
                    'ffi_avg_us' => $avgUs,
                    'ffi_p95_us' => $p95Us,
                ],
                'decisions_changed' => $changedCount,
                'change_pct' => $changePct,
                'safety_total' => $safetyTotal,
                'safety_preserved' => $safetyPreserved,
                'raid_separation' => $raidSeparation,
            ];
            file_put_contents($savePath, json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            $this->info("Saved benchmark report -> {$savePath}");
        }

        $playerServiceFactory->clearInstances();
        BotAiFfiService::clearCache();

        if ($strict && !$overallPass) {
            $this->error('Strict Bot AI benchmark failed (check FFI load, SQL=0, safety, and raid separation).');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * @param Collection<int, User> $bots
     * @return BotContext[]
     */
    private function collectContexts($bots, PlayerServiceFactory $playerServiceFactory, BotTurnService $botTurnService): array
    {
        $researchesList = [
            'energy_technology', 'laser_technology', 'ion_technology', 'hyperspace_technology',
            'plasma_technology', 'combustion_drive', 'impulse_drive', 'hyperspace_drive',
            'espionage_technology', 'computer_technology', 'astrophysics',
            'intergalactic_research_network', 'graviton_technology', 'weapon_technology',
            'shielding_technology', 'armor_technology',
        ];

        $contexts = [];
        foreach ($bots as $bot) {
            try {
                $player = $playerServiceFactory->make($bot->id, true);
                $allBodies = $player->planets->all();
                $allBodyIds = array_map(
                    static fn (PlanetService $body): int => $body->getPlanetId(),
                    $allBodies
                );
                if ($allBodyIds !== []) {
                    app(LifeformService::class)->preloadForPlanets($allBodies);
                    BuildingQueueService::preloadForPlanets($allBodyIds);
                    UnitQueueService::preloadForPlanets($allBodyIds);
                }
                BotAiFfiService::preloadOrionAndAllianceForPlayer($player);
                $profile = $bot->bot_profile ?: $botTurnService->determineProfile($bot->id);
                $subType = $bot->bot_sub_type ?: $botTurnService->determineSubType($bot->id);
                $researches = [];
                foreach ($researchesList as $tech) {
                    $researches[$tech] = $player->getResearchLevel($tech);
                }
                foreach ($player->planets->allPlanets() as $planet) {
                    $contexts[] = new BotContext(
                        botId: $bot->id,
                        botName: 'bench_' . $bot->id,
                        planetId: $planet->getPlanetId(),
                        planetName: $planet->getPlanetName(),
                        profile: $profile,
                        playerService: $player,
                        planetService: $planet,
                        researches: $researches,
                        characterClass: (int) ($bot->character_class ?? 0),
                        subType: $subType
                    );
                }
            } catch (Throwable) {
                continue;
            }
        }

        return $contexts;
    }

    /**
     * @param BotContext[] $contexts
     * @return array{
     *     wall_ms: float,
     *     sql_count: int,
     *     decisions: array<int, array{type: string, target: string, score: float}|null>,
     *     mix: array<string, int>,
     *     mix_str: string,
     *     ffi_count: int,
     *     ffi_latencies_us: array<int, float>
     * }
     */
    private function runPass(
        string $mode,
        array $contexts,
        BotTechTreePlanner $planner,
        BotThreatAdaptationService $threatService,
        BotAiFfiService $aiFfiService
    ): array {
        $prevMode = config('bots.ai_mode');
        $prevShadow = config('bots.ai_shadow_log');
        Config::set('bots.ai_mode', $mode);
        Config::set('bots.ai_shadow_log', false);
        BotAiFfiService::clearCache();
        $warmedPlayers = [];
        foreach ($contexts as $ctx) {
            $botId = $ctx->botId;
            if (!isset($warmedPlayers[$botId])) {
                $warmedPlayers[$botId] = true;
                $aiFfiService->preloadInFlightUnits($ctx->playerService);
            }
        }

        $engine = new DynamicDecisionEngine($planner, $threatService, $aiFfiService);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $t0 = hrtime(true);

        $decisions = [];
        $latencies = [];
        $mix = ['mines' => 0, 'infra' => 0, 'tech' => 0, 'units' => 0];

        foreach ($contexts as $ctx) {
            $statsBefore = $aiFfiService->getTurnStats();
            $ranked = $engine->evaluateRankedActions($ctx);
            $statsAfter = $aiFfiService->getTurnStats();
            if ($statsAfter['count'] > $statsBefore['count']) {
                $calls = $statsAfter['count'] - $statsBefore['count'];
                $latencies[] = round(($statsAfter['total_latency_us'] - $statsBefore['total_latency_us']) / $calls, 2);
            }

            $best = $ranked[0] ?? null;
            if ($best instanceof BotAction) {
                $decisions[] = [
                    'type' => $best->type,
                    'target' => $best->target,
                    'score' => $best->score,
                ];
                $cat = $this->categorizeAction($best);
                $mix[$cat] = ($mix[$cat] ?? 0) + 1;
            } else {
                $decisions[] = null;
            }
        }

        $wallMs = round((hrtime(true) - $t0) / 1_000_000.0, 2);
        $sqlCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $finalStats = $aiFfiService->getTurnStats();
        Config::set('bots.ai_mode', $prevMode);
        Config::set('bots.ai_shadow_log', $prevShadow);

        return [
            'wall_ms' => $wallMs,
            'sql_count' => $sqlCount,
            'decisions' => $decisions,
            'mix' => $mix,
            'mix_str' => "{$mix['mines']}/{$mix['infra']}/{$mix['tech']}/{$mix['units']}",
            'ffi_count' => $finalStats['count'],
            'ffi_latencies_us' => $latencies,
        ];
    }

    private function categorizeAction(BotAction $action): string
    {
        if ($action->type === 'launch_research') {
            return 'tech';
        }
        if ($action->type === 'build_unit') {
            return 'units';
        }
        if ($action->type === 'strategic') {
            return 'infra';
        }
        if (in_array($action->target, ['metal_mine', 'crystal_mine', 'deuterium_synthesizer'], true)) {
            return 'mines';
        }

        return 'infra';
    }

    /**
     * @return array{frigo: float, bunker: float}
     */
    private function benchmarkRaidSeparation(BotContext $sampleContext, BotAiFfiService $aiFfiService): array
    {
        $prevMode = config('bots.ai_mode');
        Config::set('bots.ai_mode', 'active');

        $frigoPred = $aiFfiService->predict($sampleContext, [
            'expected_loot' => 750000,
            'expected_debris' => 0,
            'target_defense_units' => 0,
            'target_ship_units' => 0,
            'heavy_defense_units' => 0,
            'capital_ship_units' => 0,
            'fuel_cost' => 2500,
            'is_inactive' => true,
            'distance' => 1000,
        ]);

        $bunkerPred = $aiFfiService->predict($sampleContext, [
            'expected_loot' => 12000,
            'expected_debris' => 4000,
            'target_defense_units' => 800,
            'target_ship_units' => 150,
            'heavy_defense_units' => 120,
            'capital_ship_units' => 20,
            'fuel_cost' => 45000,
            'is_inactive' => false,
            'distance' => 15000,
        ]);

        Config::set('bots.ai_mode', $prevMode);

        return [
            'frigo' => round((float) ($frigoPred['raid_score'] ?? 0.0), 4),
            'bunker' => round((float) ($bunkerPred['raid_score'] ?? 0.0), 4),
        ];
    }
}

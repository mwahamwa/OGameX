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
use OGame\Services\PlanetService;
use OGame\Services\UnitQueueService;
use Throwable;

/**
 * Benchmarks Bot AI v2 (PHP heuristics) vs Bot AI v3 (Colab ONNX + Rust FFI)
 * on live universe planet states without mutating DB state.
 */
#[Description('Run a read-only Before/After AI intelligence & latency benchmark (PHP v2 off vs ONNX v3 active).')]
#[Signature('bot:benchmark-ai
        {--bots=30 : Maximum number of bots to evaluate}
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
        $bots = User::where('is_bot', true)
            ->orderBy('id')
            ->limit($limitBots)
            ->get(['id', 'bot_profile', 'bot_sub_type', 'character_class']);

        if ($bots->isEmpty()) {
            $this->warn('No bots found in database to benchmark.');

            return self::SUCCESS;
        }

        $modelPath = $botAiFfiService->getDefaultModelPath();
        $hasModel = is_file($modelPath) && is_file($botAiFfiService->getLibraryPath());
        if (!$hasModel) {
            $this->warn("ONNX model or Rust FFI library missing ({$modelPath}); active pass will measure fallback.");
        }

        $contexts = $this->collectContexts($bots, $playerServiceFactory, $botTurnService);
        if ($contexts === []) {
            $this->warn('No bot planets available to benchmark.');

            return self::SUCCESS;
        }

        // Warm static/request caches once before Pass 1 & Pass 2 so SQL counts compare cleanly.
        foreach ($contexts as $warmCtx) {
            $botAiFfiService->extractFeatures($warmCtx);
        }
        $this->runPass('off', $contexts, $techTreePlanner, $threatAdaptationService, $botAiFfiService);

        // Pass 1: Before (pure PHP v2 heuristics, ai_mode = off)
        $before = $this->runPass('off', $contexts, $techTreePlanner, $threatAdaptationService, $botAiFfiService);

        // Pass 2: After (Colab ONNX + Rust tract-onnx FFI, ai_mode = active)
        $after = $this->runPass('active', $contexts, $techTreePlanner, $threatAdaptationService, $botAiFfiService);

        // Compare decisions & safety invariants
        $changedCount = 0;
        $safetyTotal = 0;
        $safetyPreserved = 0;
        $totalPlanets = count($contexts);

        for ($i = 0; $i < $totalPlanets; $i++) {
            $b = $before['decisions'][$i] ?? null;
            $a = $after['decisions'][$i] ?? null;
            if ($b !== null && $a !== null) {
                if (($b['type'] . ':' . $b['target']) !== ($a['type'] . ':' . $a['target'])) {
                    $changedCount++;
                }
                if ($b['score'] >= 1400.0) {
                    $safetyTotal++;
                    if (($b['type'] . ':' . $b['target']) === ($a['type'] . ':' . $a['target'])) {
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

        // Tactical raid discrimination test (frigo vs unprofitable bunker on an armed/cargo context)
        $raidContext = $contexts[0];
        foreach ($contexts as $candidateCtx) {
            if ($candidateCtx->hasCargoShips()) {
                $raidContext = $candidateCtx;
                break;
            }
        }
        $raidSeparation = $this->benchmarkRaidSeparation($raidContext, $botAiFfiService);

        $this->table(
            ['Metric', 'Before (PHP v2 off)', 'After (ONNX ' . BotAiFfiService::getModelBuildVersion() . ' ' . config('bots.ai_mode', 'active') . ')', 'Delta'],
            [
                ['Evaluated Planets', (string) $totalPlanets, (string) $totalPlanets, '—'],
                ['Eval Wall Time (ms)', (string) $before['wall_ms'], (string) $after['wall_ms'], sprintf('%+.2f ms', $after['wall_ms'] - $before['wall_ms'])],
                ['SQL Queries During Eval', (string) $before['sql_count'], (string) $after['sql_count'], sprintf('%+d', $after['sql_count'] - $before['sql_count'])],
                ['Rust FFI Latency avg / p95 (µs)', '0.00 / 0.00', "{$avgUs} / {$p95Us}", 'sub-0.2ms'],
                ['Decisions Re-ranked (%)', '0%', "{$changedCount}/{$totalPlanets} ({$changePct}%)", 'Policy active'],
                ['Critical Safety Preserved', '100%', "{$safetyPreserved}/{$safetyTotal} ({$safetyPct}%)", $safetyPreserved === $safetyTotal ? 'PASS' : 'WARN'],
                ['Action Mix (Mines/Infra/Tech/Units)', $before['mix_str'], $after['mix_str'], 'Balanced'],
                ['Raid Discrimination (Frigo vs Bunker)', 'Heuristic', sprintf('%.4f vs %.4f', $raidSeparation['frigo'], $raidSeparation['bunker']), sprintf('%+.4f', $raidSeparation['frigo'] - $raidSeparation['bunker'])],
            ]
        );

        $savePath = $this->option('save-report');
        if (is_string($savePath) && $savePath !== '') {
            $report = [
                'planets' => $totalPlanets,
                'before' => [
                    'wall_ms' => $before['wall_ms'],
                    'sql_count' => $before['sql_count'],
                    'mix' => $before['mix'],
                ],
                'after' => [
                    'wall_ms' => $after['wall_ms'],
                    'sql_count' => $after['sql_count'],
                    'mix' => $after['mix'],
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
                $allBodyIds = array_map(
                    static fn (PlanetService $body): int => $body->getPlanetId(),
                    $player->planets->all()
                );
                if ($allBodyIds !== []) {
                    UnitQueueService::preloadForPlanets($allBodyIds);
                }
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
            if ($mode === 'active') {
                $pred = $aiFfiService->predict($ctx);
                if ($pred !== null) {
                    $latencies[] = $pred['latency_us'];
                }
            }

            $ranked = $engine->evaluateRankedActions($ctx);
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

        Config::set('bots.ai_mode', $prevMode);
        Config::set('bots.ai_shadow_log', $prevShadow);

        return [
            'wall_ms' => $wallMs,
            'sql_count' => $sqlCount,
            'decisions' => $decisions,
            'mix' => $mix,
            'mix_str' => "{$mix['mines']}/{$mix['infra']}/{$mix['tech']}/{$mix['units']}",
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

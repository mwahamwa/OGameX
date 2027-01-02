<?php

namespace Tests\Feature;

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\PendingCommand;
use Modules\Bots\Jobs\ExecuteBotTurnJob;
use Modules\Bots\Services\BotAction;
use Modules\Bots\Services\BotAiFfiService;
use Modules\Bots\Services\BotAiTrajectoryLogger;
use Modules\Bots\Services\BotCombatService;
use Modules\Bots\Services\BotContext;
use Modules\Bots\Services\BotTurnService;
use Modules\Bots\Services\CriticalStateEvaluator;
use Modules\Bots\Services\DynamicDecisionEngine;
use Modules\Bots\Services\ProfileStrategyEvaluator;
use OGame\Enums\CharacterClass;
use OGame\Enums\LifeformType;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\BattleReport;
use OGame\Models\BuildingQueue;
use OGame\Models\EspionageReport;
use OGame\Models\FleetMission;
use OGame\Models\Message;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\BuildingQueueService;
use OGame\Services\ItemService;
use OGame\Services\LifeformService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\ResearchQueueService;
use OGame\Services\SettingsService;
use OGame\Services\UnitQueueService;
use ReflectionMethod;
use RuntimeException;
use Tests\IsolatedAccountTestCase;

/**
 * Tests for Phase 19 Bot AI v3 (Rust tract-onnx FFI, feature extraction, fallback & dataset export).
 */
class BotAiFfiTest extends IsolatedAccountTestCase
{
    private string $tempOnnxPath = '';

    private string $tempDatasetPath = '';

    protected function tearDown(): void
    {
        if ($this->tempOnnxPath !== '' && is_file($this->tempOnnxPath)) {
            @unlink($this->tempOnnxPath);
        }
        if ($this->tempDatasetPath !== '' && is_file($this->tempDatasetPath)) {
            @unlink($this->tempDatasetPath);
        }
        BotAiFfiService::resetFfiForTests();

        parent::tearDown();
    }

    public function test_feature_extraction_produces_32_bounded_floats(): void
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        $context = new BotContext(
            botId: $this->currentUserId,
            botName: 'TestAiBot',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_RAIDER,
            playerService: $playerService,
            planetService: $planet,
            researches: ['astrophysics' => 4, 'plasma_technology' => 3, 'weapon_technology' => 7],
            characterClass: 0,
            subType: BotTurnService::SUBTYPE_OFFENSIVE
        );

        $service = resolve(BotAiFfiService::class);
        $features = $service->extractFeatures($context, [
            'incoming_threat' => true,
            'expected_loot' => 250000,
            'expected_debris' => 75000,
            'target_defense_units' => 120,
            'target_ship_units' => 30,
            'is_inactive' => true,
            'is_war_target' => false,
            'distance' => 2000,
        ]);

        $this->assertCount(BotAiFfiService::FEATURE_DIM, $features);
        foreach ($features as $val) {
            $this->assertIsFloat($val);
            $this->assertGreaterThanOrEqual(-1.0, $val);
            $this->assertLessThanOrEqual(2.0, $val);
        }

        // RAIDER one-hot at index 22, OFFENSIF at index 26, threat at 27, galaxy/empire/class indices
        $this->assertSame(1.0, $features[22]);
        $this->assertSame(0.0, $features[21]);
        $this->assertSame(1.0, $features[26]);
        $this->assertSame(1.0, $features[27]);
        $this->assertGreaterThan(0.0, $features[28]);
        $this->assertSame(0.0, $features[57]); // not a moon
        $this->assertSame(0.0, $features[58]); // no class
    }

    public function test_graceful_fallback_when_model_is_missing(): void
    {
        BotAiFfiService::resetFfiForTests();
        Config::set('bots.ai_mode', 'active');
        Config::set('bots.ai_model_path', '/tmp/non_existent_ogamex_bot_brain.onnx');

        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        $context = new BotContext(
            botId: $this->currentUserId,
            botName: 'FallbackBot',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_MINER,
            playerService: $playerService,
            planetService: $planet,
        );

        $service = resolve(BotAiFfiService::class);
        $this->assertFalse($service->isAvailable());
        $this->assertNull($service->predict($context));

        // PHP heuristic engine still decides normally
        $engine = resolve(DynamicDecisionEngine::class);
        $best = $engine->evaluateBestAction($context);
        $this->assertNotNull($best);
        $this->assertNotEmpty($best->target);
    }

    public function test_rust_ffi_onnx_inference_and_active_mode(): void
    {
        $libPath = base_path('storage/rust-libs/libbot_ai_ffi.so');
        if (!is_file($libPath)) {
            $this->markTestSkipped('libbot_ai_ffi.so not compiled yet.');
        }

        $fixturePath = base_path('tests/Fixtures/bot_brain_test.onnx');
        $this->assertFileExists($fixturePath);

        BotAiFfiService::resetFfiForTests();
        Config::set('bots.ai_mode', 'active');
        Config::set('bots.ai_model_path', $fixturePath);
        Config::set('bots.ai_shadow_log', false);

        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        $context = new BotContext(
            botId: $this->currentUserId,
            botName: 'OnnxBot',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_SCIENTIST,
            playerService: $playerService,
            planetService: $planet,
        );

        $service = resolve(BotAiFfiService::class);
        $this->assertTrue($service->isAvailable());

        $prediction = $service->predict($context, [
            'expected_loot' => 100000,
            'expected_debris' => 25000,
            'target_defense_units' => 10,
            'is_inactive' => true,
        ]);

        $this->assertIsArray($prediction);
        $this->assertCount(BotAiFfiService::MACRO_ACTION_DIM, $prediction['macro_probs']);
        $this->assertEqualsWithDelta(1.0, array_sum($prediction['macro_probs']), 0.001);
        $this->assertGreaterThanOrEqual(-1.0, $prediction['raid_score']);
        $this->assertLessThanOrEqual(1.0, $prediction['raid_score']);
        $this->assertGreaterThanOrEqual(0.0, $prediction['batch_scale']);
        $this->assertLessThanOrEqual(1.0, $prediction['batch_scale']);
        $this->assertCount(BotAiFfiService::STRATEGY_DIM, $prediction['strategy']);
        $this->assertArrayHasKey('fleet_aggression', $prediction['strategy']);
        $this->assertArrayHasKey('expedition_appetite', $prediction['strategy']);
        $this->assertArrayHasKey('acs_appetite', $prediction['strategy']);
        $this->assertArrayHasKey('war_posture', $prediction['strategy']);
        $this->assertGreaterThan(0.0, $prediction['latency_us']);

        // Safety invariant: emergency actions (>= 1000) never get distorted by AI boost
        $emergencyAction = new BotAction('build_building', 'solar_plant', 1, 2500.0);
        $this->assertSame(0.0, $service->scoreActionBoost($emergencyAction, $prediction));

        $engine = resolve(DynamicDecisionEngine::class);
        $ranked = $engine->evaluateRankedActions($context);
        $this->assertNotEmpty($ranked);
    }

    public function test_export_ai_dataset_command_writes_valid_jsonl(): void
    {
        $report = new BattleReport();
        $report->planet_galaxy = 1;
        $report->planet_system = 1;
        $report->planet_position = 2;
        $report->planet_type = 1;
        $report->planet_user_id = $this->currentUserId;
        $report->general = ['moon_existed' => false];
        $report->attacker = [
            'player_id' => $this->currentUserId,
            'resource_loss' => 0,
            'weapon_technology' => 10,
            'fleets' => [['units_result' => ['large_cargo' => 10]]],
        ];
        $report->defender = [
            'player_id' => 999999,
            'resource_loss' => 0,
            'units' => [],
            'fleets' => [['units_result' => []]],
        ];
        $report->loot = ['percentage' => 50, 'metal' => 50000, 'crystal' => 25000, 'deuterium' => 10000];
        $report->debris = ['metal' => 0, 'crystal' => 0];
        $report->rounds = [];
        $report->save();

        $this->tempDatasetPath = sys_get_temp_dir() . '/ogamex_bot_ai_test_' . uniqid('', true) . '.jsonl';

        $command = $this->artisan('bot:export-ai-dataset', [
            '--plain' => true,
            '--limit-bots' => 2,
            '--limit-battles' => 3,
            '--output' => $this->tempDatasetPath,
        ]);
        $this->assertInstanceOf(PendingCommand::class, $command);
        $exitCode = $command->execute();
        $this->assertSame(0, $exitCode);

        $this->assertFileExists($this->tempDatasetPath);
        $lines = file($this->tempDatasetPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $this->assertIsArray($lines);
        $foundWonRaid = false;
        foreach ($lines as $line) {
            $decoded = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            $this->assertIsArray($decoded);
            $this->assertArrayHasKey('features', $decoded);
            if (($decoded['kind'] ?? null) === 'macro_transition') {
                $this->assertContains(count($decoded['features']), [
                    BotAiFfiService::LEGACY_FEATURE_DIM,
                    BotAiFfiService::V10_FEATURE_DIM,
                    BotAiFfiService::V11_FEATURE_DIM,
                    BotAiFfiService::V12_FEATURE_DIM,
                    BotAiFfiService::FEATURE_DIM,
                ]);
            } else {
                $this->assertCount(BotAiFfiService::FEATURE_DIM, $decoded['features']);
            }
            if (($decoded['kind'] ?? null) === 'raid' && ($decoded['won'] ?? 0) === 1 && ($decoded['raid_target'] ?? 0.0) > 0.5) {
                $foundWonRaid = true;
            }
        }
        $this->assertTrue($foundWonRaid);
    }

    public function test_train_colab_command_prints_cli_plan_with_zero_credits(): void
    {
        $command = $this->artisan('bot:train-colab', ['--cli' => true]);
        $this->assertInstanceOf(PendingCommand::class, $command);
        $exitCode = $command->execute();
        $this->assertSame(0, $exitCode);
    }

    public function test_colab_trained_bot_brain_onnx_runs_inference_cleanly(): void
    {
        $modelPath = base_path('Modules/Bots/resources/models/bot_brain.onnx');
        if (!is_file($modelPath) || !is_file(base_path('storage/rust-libs/libbot_ai_ffi.so'))) {
            $this->markTestSkipped('bot_brain.onnx or libbot_ai_ffi.so not present.');
        }

        BotAiFfiService::resetFfiForTests();
        Config::set('bots.ai_mode', 'shadow');
        Config::set('bots.ai_model_path', $modelPath);

        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        $context = new BotContext(
            botId: $this->currentUserId,
            botName: 'ColabBrainBot',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_MINER,
            playerService: $playerService,
            planetService: $planet,
        );

        $service = resolve(BotAiFfiService::class);
        $prediction = $service->predict($context);

        $this->assertIsArray($prediction);
        $this->assertCount(BotAiFfiService::MACRO_ACTION_DIM, $prediction['macro_probs']);
        $this->assertEqualsWithDelta(1.0, array_sum($prediction['macro_probs']), 0.001);
        $this->assertGreaterThanOrEqual(-1.0, $prediction['raid_score']);
        $this->assertLessThanOrEqual(1.0, $prediction['raid_score']);
        $this->assertGreaterThanOrEqual(0.0, $prediction['batch_scale']);
        $this->assertLessThanOrEqual(1.0, $prediction['batch_scale']);
        $this->assertCount(BotAiFfiService::STRATEGY_DIM, $prediction['strategy']);
    }

    public function test_benchmark_ai_command_outputs_before_and_after_report(): void
    {
        $reportPath = sys_get_temp_dir() . '/ogamex_bot_bench_' . uniqid('', true) . '.json';
        try {
            $command = $this->artisan('bot:benchmark-ai', [
                '--bots' => 2,
                '--save-report' => $reportPath,
            ]);
            $this->assertInstanceOf(PendingCommand::class, $command);
            $exitCode = $command->execute();
            $this->assertSame(0, $exitCode);

            $this->assertFileExists($reportPath);
            $decoded = json_decode((string) file_get_contents($reportPath), true, 512, JSON_THROW_ON_ERROR);
            $this->assertIsArray($decoded);
            $this->assertArrayHasKey('before', $decoded);
            $this->assertArrayHasKey('after', $decoded);
            $this->assertSame($decoded['safety_total'], $decoded['safety_preserved']);
        } finally {
            if (is_file($reportPath)) {
                @unlink($reportPath);
            }
        }
    }

    public function test_lot1_storage_critical_threshold_and_mine_roi_payload(): void
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_store')->id, 1, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('solar_plant')->id, 20, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 10, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('crystal_mine')->id, 8, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('deuterium_synthesizer')->id, 5, false);
        $planet->updateResourceProductionStats(true);
        $planet->addResources(new Resources(50000, 0, 0, 0));

        // 65% of storage must NOT emit CRITICAL_STORAGE_METAL_SATURATION (>= 1000)
        $metalMax = max(10000.0, (float) $planet->metalStorage()->get());
        $planet->deductResources(new Resources($planet->metal()->get(), 0, 0, 0), false);
        $planet->addResources(new Resources((int) floor($metalMax * 0.65), 0, 0, 0));

        $context65 = new BotContext(
            botId: $this->currentUserId,
            botName: 'RoiBot',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_MINER,
            playerService: $playerService,
            planetService: $planet,
        );

        $criticalEvaluator = new CriticalStateEvaluator();
        $actions65 = $criticalEvaluator->evaluate($context65);
        $criticalStorage65 = array_filter(
            $actions65,
            fn (BotAction $a): bool => $a->target === 'metal_store' && $a->score >= 1000.0
        );
        $this->assertCount(0, $criticalStorage65);

        // 92% of storage MUST emit CRITICAL_STORAGE_METAL_SATURATION (>= 1400)
        $planet->addResources(new Resources((int) ceil($metalMax * 0.27), 0, 0, 0));
        $actions92 = $criticalEvaluator->evaluate($context65);
        $criticalStorage92 = array_filter(
            $actions92,
            fn (BotAction $a): bool => $a->target === 'metal_store' && $a->score >= 1400.0 && ($a->payload['reason'] ?? '') === 'CRITICAL_STORAGE_METAL_SATURATION'
        );
        $this->assertNotEmpty($criticalStorage92);

        // ProfileStrategyEvaluator assigns computed OGame ROI payloads to mines
        $profileEvaluator = new ProfileStrategyEvaluator();
        $profileActions = $profileEvaluator->evaluate($context65);
        $mineActions = array_filter(
            $profileActions,
            fn (BotAction $a): bool => in_array($a->target, ['metal_mine', 'crystal_mine', 'deuterium_synthesizer'], true)
        );
        $this->assertNotEmpty($mineActions);
        foreach ($mineActions as $mineAction) {
            $this->assertArrayHasKey('roi', $mineAction->payload);
            $this->assertGreaterThan(0.0, (float) $mineAction->payload['roi']);
        }
    }

    public function test_lot2_defended_raid_uses_real_simulator_keys_and_defender_tech(): void
    {
        BotCombatService::clearCache();
        Config::set('bots.ai_mode', 'off');

        $attacker = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $attackerPlanet = $attacker->planets->current();

        $attackerPlanet->addUnit('cruiser', 15, true);
        $attackerPlanet->addUnit('large_cargo', 50, true);
        $attackerPlanet->addResources(new Resources(0, 0, 100000, 0));

        // Create an inactive defender planet with 20 rocket_launchers (more units than 15 cruisers!)
        $defenderUser = User::factory()->create([
            'username' => 'InactiveRaidTarget_' . uniqid(),
            'time' => Date::now()->subDays(14)->timestamp,
        ]);
        $targetGalaxy = $attackerPlanet->getPlanetCoordinates()->galaxy;
        $targetSystem = $attackerPlanet->getPlanetCoordinates()->system;
        $targetPosition = 1;
        for ($sys = $targetSystem; $sys <= 499; $sys++) {
            for ($pos = 1; $pos <= 15; $pos++) {
                if (!Planet::where('galaxy', $targetGalaxy)->where('system', $sys)->where('planet', $pos)->exists()) {
                    $targetSystem = $sys;
                    $targetPosition = $pos;
                    break 2;
                }
            }
        }

        $defenderPlanet = Planet::factory()->create([
            'user_id' => $defenderUser->id,
            'name' => 'TargetColony',
            'galaxy' => $targetGalaxy,
            'system' => $targetSystem,
            'planet' => $targetPosition,
            'planet_type' => 1,
            'rocket_launcher' => 20,
            'metal' => 500000,
            'crystal' => 250000,
            'deuterium' => 0,
        ]);

        $report = new EspionageReport();
        $report->planet_galaxy = $defenderPlanet->galaxy;
        $report->planet_system = $defenderPlanet->system;
        $report->planet_position = $defenderPlanet->planet;
        $report->planet_type = 1;
        $report->planet_user_id = $defenderUser->id;
        $report->player_info = ['player_name' => $defenderUser->username];
        $report->resources = ['metal' => 500000, 'crystal' => 250000, 'deuterium' => 0];
        $report->buildings = [];
        $report->ships = [];
        $report->defense = ['rocket_launcher' => 20];
        $report->research = [
            'weapon_technology' => 8,
            'shielding_technology' => 6,
            'armor_technology' => 6,
        ];
        $report->save();

        $message = new Message();
        $message->user_id = $this->currentUserId;
        $message->key = 'espionage_report';
        $message->params = [];
        $message->espionage_report_id = $report->id;
        $message->save();

        $combatService = resolve(BotCombatService::class);
        $plan = $combatService->evaluateRaidProfitability($attacker, $attackerPlanet, BotTurnService::PROFILE_RAIDER);

        $this->assertIsArray($plan);
        $this->assertSame($defenderUser->id, $plan['target_user_id']);
        $this->assertGreaterThan(0, $plan['expected_loot']);
        $this->assertGreaterThan(0, $plan['units']->getAmountByMachineName('cruiser'));
    }

    public function test_lot3_shadow_log_records_override_and_safety_flags(): void
    {
        Config::set('bots.ai_shadow_log', true);

        $captured = [];
        Log::listen(function (MessageLogged $event) use (&$captured): void {
            $decoded = json_decode($event->message, true);
            if (is_array($decoded) && ($decoded['event'] ?? null) === 'BOT_AI_SHADOW') {
                $captured[] = $decoded;
            }
        });

        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        $context = new BotContext(
            botId: $this->currentUserId,
            botName: 'ShadowAuditBot',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_MINER,
            playerService: $playerService,
            planetService: $planet,
        );

        $prediction = [
            'macro_probs' => array_fill(0, BotAiFfiService::MACRO_ACTION_DIM, 1.0 / BotAiFfiService::MACRO_ACTION_DIM),
            'raid_score' => 0.25,
            'batch_scale' => 0.5,
            'strategy' => [
                'expedition_appetite' => 0.5,
                'merchant_urgency' => 0.5,
                'colonize_priority' => 0.5,
                'fleet_aggression' => 0.5,
            ],
            'top_bucket_index' => 5,
            'top_bucket' => BotAiFfiService::MACRO_ACTIONS[5],
            'top_prob' => 0.85,
            'latency_us' => 42.5,
        ];

        $service = resolve(BotAiFfiService::class);

        $phpBest = new BotAction('build_building', 'crystal_store', 2, 110.0);
        $aiOverride = new BotAction('launch_research', 'astrophysics', 3, 185.0);
        $service->logShadowDecision($context, $phpBest, $prediction, $aiOverride);

        $safetyPhp = new BotAction('build_building', 'solar_plant', 4, 2500.0);
        $service->logShadowDecision($context, $safetyPhp, $prediction, $safetyPhp);

        $this->assertCount(2, $captured);
        $this->assertSame('launch_research:astrophysics', $captured[0]['final_action']);
        $this->assertTrue($captured[0]['ai_overrode']);
        $this->assertFalse($captured[0]['safety_locked']);

        $this->assertSame('build_building:solar_plant', $captured[1]['final_action']);
        $this->assertFalse($captured[1]['ai_overrode']);
        $this->assertTrue($captured[1]['safety_locked']);
    }

    public function test_bot_never_builds_mines_without_energy_and_persists_queue_energy_stats(): void
    {
        Config::set('bots.ai_mode', 'off');

        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        // Simulate instant-finished solar_plant upgrade via BuildingQueue & verify DB persistence
        $solarId = ObjectService::getObjectByMachineName('solar_plant')->id;
        $queueItem = new BuildingQueue();
        $queueItem->planet_id = $planet->getPlanetId();
        $queueItem->object_id = $solarId;
        $queueItem->object_level_target = 1;
        $queueItem->time_duration = 0;
        $queueItem->time_start = (int) Date::now()->timestamp - 10;
        $queueItem->time_end = (int) Date::now()->timestamp - 5;
        $queueItem->building = 1;
        $queueItem->processed = 0;
        $queueItem->save();

        $planet->updateBuildingQueue();

        $freshAfterSolar = Planet::findOrFail($planet->getPlanetId());
        $this->assertSame(1, $freshAfterSolar->solar_plant);
        $this->assertGreaterThan(0, $freshAfterSolar->energy_max);
        $this->assertGreaterThan(0, $freshAfterSolar->metal_production);

        // Now force metal_mine=4 with solar_plant=0 (Krypton_Unit_23 scenario) & ensure mines are blocked while solar_plant ranks #1
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('solar_plant')->id, 0, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 4, false);
        $planet->updateResourceProductionStats(true);

        $this->assertLessThan(0, $planet->energy()->get());

        $context = new BotContext(
            botId: $this->currentUserId,
            botName: 'EnergyGuardBot',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_SCIENTIST,
            playerService: $playerService,
            planetService: $planet,
        );

        $engine = resolve(DynamicDecisionEngine::class);
        $ranked = $engine->evaluateRankedActions($context);
        $this->assertNotEmpty($ranked);
        $this->assertSame('build_building', $ranked[0]->type);
        $this->assertSame('solar_plant', $ranked[0]->target);
        $this->assertGreaterThanOrEqual(2500.0, $ranked[0]->score);

        $mineActions = array_filter(
            $ranked,
            fn (BotAction $a): bool => in_array($a->target, ['metal_mine', 'crystal_mine', 'deuterium_synthesizer'], true)
        );
        $this->assertCount(0, $mineActions);

        // Even with 400M/400C (enough for metal_mine=0->? or robot_factory 1=400M/120C/200D), solar_plant 1 (75M/30C) is picked by BotTurnService
        $user = User::findOrFail($this->currentUserId);
        $user->is_bot = true;
        $user->bot_profile = BotTurnService::PROFILE_SCIENTIST;
        $user->bot_sub_type = BotTurnService::SUBTYPE_DEFENSIVE;
        $user->save();

        // Give insufficient resources for solar_plant 1 (75M/30C): 60M / 30C -> must NOT downgrade to lower building
        $planet->deductResources(new Resources($planet->metal()->get(), $planet->crystal()->get(), $planet->deuterium()->get(), 0), false);
        $planet->addResources(new Resources(60, 30, 0, 0));

        /** @var BotTurnService $turnService */
        $turnService = resolve(BotTurnService::class);
        $turnService->processBotTurn($this->currentUserId, null, true);

        $queuedCount = BuildingQueue::where('planet_id', $planet->getPlanetId())->where('processed', 0)->count();
        $freshAfterSaveLock = Planet::findOrFail($planet->getPlanetId());
        $this->assertSame(0, $queuedCount);
        $this->assertSame(4, $freshAfterSaveLock->metal_mine);
        $this->assertSame(0, $freshAfterSaveLock->robot_factory);
    }

    public function test_fresh_bot_builds_solar_plant_before_mines_and_robot_factory(): void
    {
        Config::set('bots.ai_mode', 'off');

        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        $planet->setObjectLevel(ObjectService::getObjectByMachineName('solar_plant')->id, 0, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 0, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('crystal_mine')->id, 0, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('deuterium_synthesizer')->id, 0, false);
        $planet->updateResourceProductionStats(true);

        $context = new BotContext(
            botId: $this->currentUserId,
            botName: 'FreshBot',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_MINER,
            playerService: $playerService,
            planetService: $planet,
        );

        $engine = resolve(DynamicDecisionEngine::class);
        $ranked = $engine->evaluateRankedActions($context);
        $this->assertNotEmpty($ranked);
        $this->assertSame('build_building', $ranked[0]->type);
        $this->assertSame('solar_plant', $ranked[0]->target);
        $this->assertSame(1, $ranked[0]->targetLevel);
    }

    public function test_bot_throttles_crawlers_and_queues_emergency_solar_satellites_on_energy_deficit(): void
    {
        Config::set('bots.ai_mode', 'off');

        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        // Enable crawler class (Collector) or default 100% crawlers causing energy deficit
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('solar_plant')->id, 10, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 8, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('crystal_mine')->id, 6, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('deuterium_synthesizer')->id, 4, false);
        $planet->addUnit('crawler', 60, false);
        $planet->setBuildingPercent(ObjectService::getObjectByMachineName('crawler')->id, 10, true);

        $deficitBefore = $planet->energy()->get();
        $this->assertLessThan(0, $deficitBefore);

        $user = User::findOrFail($this->currentUserId);
        $user->is_bot = true;
        $user->bot_profile = BotTurnService::PROFILE_MINER;
        $user->bot_sub_type = BotTurnService::SUBTYPE_BALANCED;
        $user->save();

        /** @var BotTurnService $turnService */
        $turnService = resolve(BotTurnService::class);
        $turnService->processBotTurn($this->currentUserId, null, true);

        $freshPlanet = resolve(PlanetService::class, ['player' => $playerService, 'planet_id' => $planet->getPlanetId()]);
        $this->assertGreaterThanOrEqual(0, $freshPlanet->energy()->get());
        $this->assertLessThan(10, $freshPlanet->getBuildingPercent('crawler'));

        // Verify warm planet with solar_plant >= 18 and negative energy recommends ENERGY_DEFICIT_SOLAR_SATELLITES
        $planet->removeUnit('crawler', 60, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('solar_plant')->id, 20, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('shipyard')->id, 4, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 35, false);
        $planet->updateResourceProductionStats(true);

        if ($planet->getPlanetTempMax() >= -50 && $planet->energy()->get() < 0) {
            $context = new BotContext(
                botId: $this->currentUserId,
                botName: 'SatBot',
                planetId: $planet->getPlanetId(),
                planetName: $planet->getPlanetName(),
                profile: BotTurnService::PROFILE_MINER,
                playerService: $playerService,
                planetService: $planet,
            );
            $critical = (new CriticalStateEvaluator())->evaluate($context);
            $satActions = array_filter(
                $critical,
                fn (BotAction $a): bool => $a->target === 'solar_satellite' && ($a->payload['reason'] ?? '') === 'ENERGY_DEFICIT_SOLAR_SATELLITES'
            );
            $this->assertNotEmpty($satActions);
        }
    }

    public function test_phase21_multi_action_burst_and_trajectory_logging(): void
    {
        $trajPath = sys_get_temp_dir() . '/ogamex_traj_test_' . uniqid('', true) . '.jsonl';
        $datasetPath = sys_get_temp_dir() . '/ogamex_traj_ds_' . uniqid('', true) . '.jsonl';

        try {
            resolve(SettingsService::class)->set('economy_speed', 100000);
            Config::set('bots.ai_mode', 'off');
            Config::set('bots.max_actions_per_turn', 10);
            Config::set('bots.max_turn_seconds', 10.0);
            Config::set('bots.max_build_queue_fill', 5);
            Config::set('bots.trajectory_log_enabled', true);
            Config::set('bots.trajectory_log_path', $trajPath);

            $user = User::findOrFail($this->currentUserId);
            $user->is_bot = true;
            $user->bot_profile = BotTurnService::PROFILE_MINER;
            $user->bot_sub_type = BotTurnService::SUBTYPE_BALANCED;
            $user->save();

            $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
            $planet = $playerService->planets->current();
            $planet->addResources(new Resources(500000, 500000, 100000, 0));

            /** @var BotTurnService $turnService */
            $turnService = resolve(BotTurnService::class);
            $turnService->processBotTurn($this->currentUserId, null, true);

            $freshPlanet = Planet::findOrFail($planet->getPlanetId());
            $totalLevels = $freshPlanet->solar_plant + $freshPlanet->metal_mine + $freshPlanet->crystal_mine + $freshPlanet->deuterium_synthesizer;
            $queuedBuildings = BuildingQueue::where('planet_id', $planet->getPlanetId())->where('processed', 0)->count();
            $this->assertGreaterThan(1, $totalLevels + $queuedBuildings, 'Burst turn should complete or queue multiple upgrades in one cycle');

            $this->assertFileExists($trajPath);
            $lines = file($trajPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            $this->assertIsArray($lines);
            $this->assertGreaterThan(1, count($lines));

            $first = json_decode($lines[0], true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame('macro_transition', $first['kind']);
            $this->assertCount(BotAiFfiService::FEATURE_DIM, $first['features']);
            $this->assertCount(BotAiFfiService::FEATURE_DIM, $first['next_features']);
            $this->assertArrayHasKey('reward', $first);

            $command = $this->artisan('bot:export-ai-dataset', [
                '--plain' => true,
                '--limit-bots' => 1,
                '--limit-battles' => 0,
                '--limit-trajectories' => 50,
                '--output' => $datasetPath,
            ]);
            $this->assertInstanceOf(PendingCommand::class, $command);
            $this->assertSame(0, $command->execute());

            $exported = file_get_contents($datasetPath);
            $this->assertIsString($exported);
            $this->assertStringContainsString('"kind":"macro_transition"', $exported);
        } finally {
            if (is_file($trajPath)) {
                @unlink($trajPath);
            }
            if (is_file($trajPath . '.1')) {
                @unlink($trajPath . '.1');
            }
            if (is_file($datasetPath)) {
                @unlink($datasetPath);
            }
        }
    }

    public function test_phase21_three_way_smart_merchant_resolves_deuterium_and_crystal_shortages(): void
    {
        $user = User::findOrFail($this->currentUserId);
        $user->is_bot = true;
        $user->bot_profile = BotTurnService::PROFILE_RAIDER;
        $user->bot_sub_type = BotTurnService::SUBTYPE_OFFENSIVE;
        $user->save();

        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        // Storage high enough to hold exchanged resources, massive metal, near-zero deut
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('deuterium_store')->id, 8, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_store')->id, 12, true);
        $planet->updateResourceStorageStats(true);

        $planet->deductResources(new Resources($planet->metal()->get(), $planet->crystal()->get(), $planet->deuterium()->get(), 0), false);
        $planet->addResources(new Resources(5000000, 1000000, 100, 0));

        Config::set('bots.ai_mode', 'off');
        Config::set('bots.max_actions_per_turn', 1);
        Config::set('bots.trajectory_log_enabled', false);

        /** @var BotTurnService $turnService */
        $turnService = resolve(BotTurnService::class);
        $turnService->processBotTurn($this->currentUserId, null, true);

        $freshPlanet = Planet::findOrFail($planet->getPlanetId());
        $this->assertGreaterThan(10000, $freshPlanet->deuterium);
        $this->assertLessThanOrEqual($freshPlanet->deuterium_max, $freshPlanet->deuterium);
    }

    public function test_phase22_autonomous_mode_decides_directly_with_legal_action_masking(): void
    {
        $libPath = base_path('storage/rust-libs/libbot_ai_ffi.so');
        if (!is_file($libPath)) {
            $this->markTestSkipped('libbot_ai_ffi.so not compiled yet.');
        }

        $fixturePath = base_path('tests/Fixtures/bot_brain_test.onnx');
        $this->assertFileExists($fixturePath);

        BotAiFfiService::resetFfiForTests();
        Config::set('bots.ai_mode', 'autonomous');
        Config::set('bots.ai_model_path', $fixturePath);
        Config::set('bots.ai_shadow_log', true);

        $capturedEvents = [];
        Log::listen(function (MessageLogged $event) use (&$capturedEvents): void {
            $decoded = json_decode($event->message, true);
            if (is_array($decoded) && isset($decoded['event'])) {
                $capturedEvents[] = $decoded['event'];
            }
        });

        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        // Give planet legal baseline (solar_plant=2, enough energy surplus)
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('solar_plant')->id, 2, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 1, false);
        $planet->updateResourceProductionStats(true);

        $context = new BotContext(
            botId: $this->currentUserId,
            botName: 'AutonomousBot',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_MINER,
            playerService: $playerService,
            planetService: $planet,
        );

        $engine = resolve(DynamicDecisionEngine::class);
        $ranked = $engine->evaluateRankedActions($context);
        $this->assertNotEmpty($ranked);
        $this->assertSame(BotAiFfiService::DECISION_SOURCE, $ranked[0]->payload['source'] ?? null);
        $this->assertContains('BOT_AI_DECISION', $capturedEvents);
        $this->assertNotContains('BOT_AI_SHADOW', $capturedEvents);
        $this->assertTrue(collect($capturedEvents)->isNotEmpty());

        // Energy deficit action masking: NO mines may be selected by autonomous ONNX
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('solar_plant')->id, 0, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 4, false);
        $planet->updateResourceProductionStats(true);

        $deficitActions = $engine->evaluateRankedActions($context);
        $this->assertNotEmpty($deficitActions);
        $minesOnDeficit = array_filter(
            $deficitActions,
            fn (BotAction $a): bool => in_array($a->target, ['metal_mine', 'crystal_mine', 'deuterium_synthesizer'], true)
        );
        $this->assertCount(0, $minesOnDeficit);
        $this->assertSame('solar_plant', $deficitActions[0]->target);

        // Missing ONNX gracefully falls back to PHP decision engine
        BotAiFfiService::resetFfiForTests();
        Config::set('bots.ai_model_path', '/tmp/non_existent_autonomous_model.onnx');
        $fallbackActions = $engine->evaluateRankedActions($context);
        $this->assertNotEmpty($fallbackActions);
    }

    public function test_discoverer_bot_with_astrophysics_zero_never_logs_expedition_launch_error(): void
    {
        Config::set('bots.ai_mode', 'off');
        Config::set('bots.trajectory_log_enabled', false);

        $user = User::findOrFail($this->currentUserId);
        $user->is_bot = true;
        $user->character_class = CharacterClass::DISCOVERER->value;
        $user->bot_profile = BotTurnService::PROFILE_SCIENTIST;
        $user->bot_sub_type = BotTurnService::SUBTYPE_BALANCED;
        $user->save();

        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $playerService->load($this->currentUserId);
        $planet = $playerService->planets->current();
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('solar_plant')->id, 5, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 2, false);
        $planet->addUnit('small_cargo', 10, false);
        $planet->addResources(new Resources(0, 0, 50000, 0));

        $expeditionErrors = [];
        Log::listen(function (MessageLogged $event) use (&$expeditionErrors): void {
            if (
                str_contains($event->message, 'EXPEDITION_LAUNCH_ERROR')
                || str_contains($event->message, 'ANOMALY_EXPEDITION_LAUNCH_ERROR')
            ) {
                $expeditionErrors[] = $event->message;
            }
        });

        /** @var BotTurnService $turnService */
        $turnService = resolve(BotTurnService::class);
        $turnService->processBotTurn($this->currentUserId, null, true);

        $this->assertCount(0, $expeditionErrors);
    }

    public function test_autonomous_mode_skips_unaffordable_astrophysics_and_keeps_emergency_saves(): void
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        $planet->setObjectLevel(ObjectService::getObjectByMachineName('research_lab')->id, 4, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('solar_plant')->id, 5, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 2, false);
        $planet->updateResourceProductionStats(true);

        $playerService->setResearchLevel('espionage_technology', 4);
        $playerService->setResearchLevel('impulse_drive', 3);

        // Enough for metal_mine 3 (135M / 33C), NOT enough for astrophysics 1 (4000M / 8000C / 4000D)
        $planet->deductResources(new Resources($planet->metal()->get(), $planet->crystal()->get(), $planet->deuterium()->get(), 0), false);
        $planet->addResources(new Resources(300, 300, 0, 0));

        $context = new BotContext(
            botId: $this->currentUserId,
            botName: 'AutonomousFilterBot',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_SCIENTIST,
            playerService: $playerService,
            planetService: $planet,
            researches: ['espionage_technology' => 4, 'impulse_drive' => 3],
        );

        $probs = array_fill(0, BotAiFfiService::MACRO_ACTION_DIM, 0.001);
        $probs[13] = 0.90; // launch_research:astrophysics (unaffordable)
        $probs[0] = 0.05;  // build_building:metal_mine (affordable)
        $prediction = [
            'macro_probs' => $probs,
            'raid_score' => 0.0,
            'batch_scale' => 0.5,
            'strategy' => [
                'expedition_appetite' => 0.5,
                'merchant_urgency' => 0.5,
                'colonize_priority' => 0.5,
                'fleet_aggression' => 0.5,
            ],
            'top_bucket_index' => 13,
            'top_bucket' => BotAiFfiService::MACRO_ACTIONS[13],
            'top_prob' => 0.90,
            'latency_us' => 50.0,
        ];

        $ffiService = resolve(BotAiFfiService::class);
        $actions = $ffiService->buildAutonomousActions($context, $prediction);

        $this->assertNotEmpty($actions);
        $actionKeys = array_map(static fn (BotAction $a): string => $a->type . ':' . $a->target, $actions);
        $this->assertNotContains('launch_research:astrophysics', $actionKeys);
        $this->assertContains('build_building:metal_mine', $actionKeys);

        // True energy deficit MUST keep solar_plant emergency even when resources are insufficient (60M < 75M)
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('solar_plant')->id, 0, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 4, false);
        $planet->updateResourceProductionStats(true);
        $planet->deductResources(new Resources($planet->metal()->get(), $planet->crystal()->get(), $planet->deuterium()->get(), 0), false);
        $planet->addResources(new Resources(60, 30, 0, 0));

        $emergencyActions = $ffiService->buildAutonomousActions($context, $prediction);
        $this->assertNotEmpty($emergencyActions);
        $this->assertSame('solar_plant', $emergencyActions[0]->target);
        $this->assertGreaterThanOrEqual(2000.0, $emergencyActions[0]->score);
    }

    public function test_v4_autonomous_picks_granular_tech_unit_and_save_resources_with_neural_batch_scale(): void
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        $planet->setObjectLevel(ObjectService::getObjectByMachineName('research_lab')->id, 2, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('shipyard')->id, 3, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('solar_plant')->id, 6, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 2, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_store')->id, 8, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('crystal_store')->id, 8, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('deuterium_store')->id, 8, false);
        $planet->updateResourceStorageStats(false);
        $planet->updateResourceProductionStats(true);
        $playerService->setResearchLevel('combustion_drive', 2);

        $planet->deductResources(new Resources($planet->metal()->get(), $planet->crystal()->get(), $planet->deuterium()->get(), 0), false);
        $planet->addResources(new Resources(60000, 60000, 10000, 0));

        $context = new BotContext(
            botId: $this->currentUserId,
            botName: 'V4GranularBot',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_SCIENTIST,
            playerService: $playerService,
            planetService: $planet,
            researches: ['combustion_drive' => 2],
        );

        $ffiService = resolve(BotAiFfiService::class);

        // 1. Direct granular research pick (energy_technology, bucket 14) + dynamic unit sizing (small_cargo, bucket 28)
        $probs = array_fill(0, BotAiFfiService::MACRO_ACTION_DIM, 0.001);
        $probs[14] = 0.70; // launch_research:energy_technology
        $probs[28] = 0.20; // build_unit:small_cargo
        $pred = [
            'macro_probs' => $probs,
            'raid_score' => 0.1,
            'batch_scale' => 0.85,
            'strategy' => [
                'expedition_appetite' => 0.5,
                'merchant_urgency' => 0.5,
                'colonize_priority' => 0.5,
                'fleet_aggression' => 0.5,
            ],
            'top_bucket_index' => 14,
            'top_bucket' => BotAiFfiService::MACRO_ACTIONS[14],
            'top_prob' => 0.70,
            'latency_us' => 45.0,
        ];

        $actions = $ffiService->buildAutonomousActions($context, $pred);
        $this->assertNotEmpty($actions);
        $this->assertSame('launch_research', $actions[0]->type);
        $this->assertSame('energy_technology', $actions[0]->target);

        $unitActions = array_values(array_filter(
            $actions,
            static fn (BotAction $a): bool => $a->type === 'build_unit' && $a->target === 'small_cargo'
        ));
        $this->assertCount(1, $unitActions);
        $this->assertGreaterThan(5, $unitActions[0]->targetLevel);

        // 2. strategic:save_resources (bucket 47) emitted as #1 when storages are < 88% and no energy emergency
        $saveProbs = array_fill(0, BotAiFfiService::MACRO_ACTION_DIM, 0.001);
        $saveProbs[47] = 0.88;
        $saveProbs[0] = 0.05;
        $predSave = $pred;
        $predSave['macro_probs'] = $saveProbs;
        $predSave['top_bucket_index'] = 47;
        $predSave['top_bucket'] = BotAiFfiService::MACRO_ACTIONS[47];
        $predSave['top_prob'] = 0.88;

        $saveActions = $ffiService->buildAutonomousActions($context, $predSave);
        $this->assertNotEmpty($saveActions);
        $this->assertSame('strategic', $saveActions[0]->type);
        $this->assertSame('save_resources', $saveActions[0]->target);
    }

    public function test_cleanup_bot_ai_data_purges_bak_and_expired_rotations_while_preserving_active_trajectories(): void
    {
        $tmpDir = sys_get_temp_dir() . '/ogamex_bot_ai_cleanup_' . uniqid('', true);
        mkdir($tmpDir, 0775, true);

        try {
            $active = $tmpDir . '/trajectories.jsonl';
            $oldRot = $tmpDir . '/trajectories.jsonl.1';
            $freshRot = $tmpDir . '/trajectories.jsonl.2';
            $bakFile = $tmpDir . '/trajectories.v40.jsonl.bak';
            $staleDataset = $tmpDir . '/dataset.jsonl.gz';

            file_put_contents($active, "{\"kind\":\"macro_transition\"}\n");
            file_put_contents($oldRot, "{\"kind\":\"macro_transition\"}\n");
            file_put_contents($freshRot, "{\"kind\":\"macro_transition\"}\n");
            file_put_contents($bakFile, "{\"kind\":\"macro_transition\"}\n");
            file_put_contents($staleDataset, 'old-gz');

            $nowTs = (int) Date::now()->timestamp;
            touch($oldRot, $nowTs - 10 * 86400);
            touch($freshRot, $nowTs - 3600);
            touch($staleDataset, $nowTs - 2 * 86400);

            config(['bots.trajectory_log_path' => $active]);

            $exitCode = Artisan::call('ogamex:scheduler:cleanup-bot-ai-data', ['--retention-days' => 7]);
            $this->assertSame(0, $exitCode);

            $this->assertFileExists($active);
            $this->assertFileExists($freshRot);
            $this->assertFileDoesNotExist($oldRot);
            $this->assertFileDoesNotExist($bakFile);
            $this->assertFileDoesNotExist($staleDataset);
        } finally {
            foreach (glob($tmpDir . '/*') ?: [] as $leftover) {
                @unlink($leftover);
            }
            @rmdir($tmpDir);
        }
    }

    public function test_trajectory_logger_subsamples_unit_spam_while_preserving_tech_and_raids(): void
    {
        $tmpDir = sys_get_temp_dir() . '/ogamex_traj_sample_' . uniqid('', true);
        mkdir($tmpDir, 0775, true);
        $logPath = $tmpDir . '/trajectories.jsonl';

        try {
            config([
                'bots.trajectory_log_enabled' => true,
                'bots.trajectory_log_path' => $logPath,
                'bots.trajectory_unit_sample_rate' => 100000,
                'bots.trajectory_save_sample_rate' => 1,
            ]);

            $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
            $planet = $playerService->planets->current();
            $context = new BotContext(
                botId: $this->currentUserId,
                botName: 'TestAiBot',
                planetId: $planet->getPlanetId(),
                planetName: $planet->getPlanetName(),
                profile: BotTurnService::PROFILE_SCIENTIST,
                playerService: $playerService,
                planetService: $planet,
                researches: [],
                characterClass: 0,
                subType: BotTurnService::SUBTYPE_BALANCED
            );

            $feats = array_fill(0, BotAiFfiService::FEATURE_DIM, 0.1);
            $logger = resolve(BotAiTrajectoryLogger::class);

            // Passive save_resources (47) must not earn a free +0.15 energy/exec reward.
            $saveRewardCalm = BotAiTrajectoryLogger::computeTransitionReward(47, $feats, true, false, 0.0, 10.0, 10.0);
            $this->assertSame(0.0, $saveRewardCalm);
            $fullFeats = $feats;
            $fullFeats[3] = 0.95;
            $saveRewardFull = BotAiTrajectoryLogger::computeTransitionReward(47, $fullFeats, true, false, 0.0, 10.0, 10.0);
            $this->assertLessThan(0.0, $saveRewardFull);

            // Tech (bucket 13) + Building (bucket 0) + Save (bucket 47) + Raid Dispatch must be logged 100% when save rate = 1.
            $logger->recordMacroTransition($context, $feats, 13, 'launch_research:astrophysics', true, false, false, $feats, 100.0, 10.0, 10.0);
            $logger->recordMacroTransition($context, $feats, 0, 'build_building:metal_mine', true, false, false, $feats, 150.0, 10.0, 5.0);
            $logger->recordMacroTransition($context, $feats, 47, 'strategic:save_resources', true, false, false, $feats, 0.0, 10.0, 10.0);
            $logger->recordRaidDispatch($this->currentUserId, $planet->getPlanetId(), '1:2:3', $feats, 50000, 10000, 0.75);

            // Repetitive unit transitions (bucket 32) are sub-sampled at 1 / 100000.
            for ($i = 0; $i < 25; $i++) {
                $logger->recordMacroTransition($context, $feats, 32, 'build_unit:light_fighter', true, false, false, $feats, 0.0, 10.0, 10.0);
            }

            $lines = file($logPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            $this->assertIsArray($lines);
            $this->assertGreaterThanOrEqual(4, count($lines));
            $this->assertLessThanOrEqual(5, count($lines));

            $techFound = false;
            $raidFound = false;
            foreach ($lines as $raw) {
                $row = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                if (($row['action_bucket'] ?? null) === 13) {
                    $techFound = true;
                }
                if (($row['kind'] ?? null) === 'raid_dispatch') {
                    $raidFound = true;
                }
            }
            $this->assertTrue($techFound);
            $this->assertTrue($raidFound);
        } finally {
            foreach (glob($tmpDir . '/*') ?: [] as $leftover) {
                @unlink($leftover);
            }
            @rmdir($tmpDir);
        }
    }

    public function test_execute_bot_turn_job_skips_when_per_bot_execution_lock_is_held(): void
    {
        $lock = Cache::lock('bot_turn_exec_' . $this->currentUserId, 240);
        $this->assertTrue($lock->get());

        try {
            $mockTurnService = $this->createMock(BotTurnService::class);
            $mockTurnService->expects($this->never())->method('processBotTurn');

            $job = new ExecuteBotTurnJob($this->currentUserId);
            $job->handle($mockTurnService);
        } finally {
            $lock->release();
        }
    }

    public function test_autonomous_enforces_unit_probe_storage_caps_and_dataset_drops_blind_suicides(): void
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        $planet->setObjectLevel(ObjectService::getObjectByMachineName('solar_plant')->id, 10, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 4, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_store')->id, 5, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('deuterium_store')->id, 5, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('shipyard')->id, 4, false);
        $planet->updateResourceStorageStats(false);
        $planet->updateResourceProductionStats(true);
        $playerService->setResearchLevel('combustion_drive', 3);
        $playerService->setResearchLevel('espionage_technology', 2);

        // Already at probe cap (75) -> espionage_probe MUST NOT be emitted by buildAutonomousActions()
        $planet->addUnit('espionage_probe', 80, false);
        $planet->deductResources(new Resources($planet->metal()->get(), $planet->crystal()->get(), $planet->deuterium()->get(), 0), false);
        // Set resources to ~60% of storage (< 72% gate) -> metal_store / deuterium_store must NOT be emitted
        $m60 = (int) floor(max(10000.0, (float) $planet->metalStorage()->get()) * 0.60);
        $d60 = (int) floor(max(10000.0, (float) $planet->deuteriumStorage()->get()) * 0.60);
        $planet->addResources(new Resources($m60, 40000, $d60, 0));

        $context = new BotContext(
            botId: $this->currentUserId,
            botName: 'CapCheckBot',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_MINER,
            playerService: $playerService,
            planetService: $planet,
            researches: ['combustion_drive' => 3, 'espionage_technology' => 2],
        );

        $probs = array_fill(0, BotAiFfiService::MACRO_ACTION_DIM, 0.001);
        $probs[38] = 0.40; // espionage_probe (capped)
        $probs[5] = 0.25;  // metal_store (< 72%)
        $probs[7] = 0.20;  // deuterium_store (< 72%)
        $probs[0] = 0.10;  // metal_mine
        $pred = [
            'macro_probs' => $probs,
            'raid_score' => 0.0,
            'batch_scale' => 0.25,
            'strategy' => [
                'expedition_appetite' => 0.5,
                'merchant_urgency' => 0.5,
                'colonize_priority' => 0.5,
                'fleet_aggression' => 0.5,
            ],
            'top_bucket_index' => 38,
            'top_bucket' => BotAiFfiService::MACRO_ACTIONS[38],
            'top_prob' => 0.40,
            'latency_us' => 30.0,
        ];

        $ffiService = resolve(BotAiFfiService::class);
        $actions = $ffiService->buildAutonomousActions($context, $pred);
        $keys = array_map(static fn (BotAction $a): string => $a->type . ':' . $a->target, $actions);
        $this->assertNotContains('build_unit:espionage_probe', $keys);
        $this->assertNotContains('build_building:metal_store', $keys);
        $this->assertNotContains('build_building:deuterium_store', $keys);

        // Dataset export populates features[45]/[47] on valid raids & drops legacy blind 0-combat cargo suicides
        $blindSuicide = new BattleReport();
        $blindSuicide->planet_galaxy = 1;
        $blindSuicide->planet_system = 1;
        $blindSuicide->planet_position = 3;
        $blindSuicide->planet_type = 1;
        $blindSuicide->planet_user_id = $this->currentUserId;
        $blindSuicide->general = ['moon_existed' => false];
        $blindSuicide->attacker = [
            'player_id' => $this->currentUserId,
            'resource_loss' => 4000,
            'weapon_technology' => 6,
            'fleets' => [['units' => ['small_cargo' => 1], 'units_result' => []]],
        ];
        $blindSuicide->defender = [
            'player_id' => 999999,
            'resource_loss' => 0,
            'units' => ['rocket_launcher' => 500],
            'fleets' => [['units_result' => ['rocket_launcher' => 500]]],
        ];
        $blindSuicide->loot = ['percentage' => 50, 'metal' => 0, 'crystal' => 0, 'deuterium' => 0];
        $blindSuicide->debris = ['metal' => 0, 'crystal' => 0];
        $blindSuicide->rounds = [];
        $blindSuicide->save();

        $validFleetBattle = new BattleReport();
        $validFleetBattle->planet_galaxy = 1;
        $validFleetBattle->planet_system = 1;
        $validFleetBattle->planet_position = 4;
        $validFleetBattle->planet_type = 1;
        $validFleetBattle->planet_user_id = $this->currentUserId;
        $validFleetBattle->general = ['moon_existed' => false];
        $validFleetBattle->attacker = [
            'player_id' => $this->currentUserId,
            'resource_loss' => 30000,
            'weapon_technology' => 8,
            'fleets' => [['units' => ['cruiser' => 25, 'small_cargo' => 15], 'units_result' => ['cruiser' => 24, 'small_cargo' => 15]]],
        ];
        $validFleetBattle->defender = [
            'player_id' => 999998,
            'resource_loss' => 50000,
            'units' => ['light_fighter' => 10],
            'fleets' => [['units_result' => []]],
        ];
        $validFleetBattle->loot = ['percentage' => 50, 'metal' => 60000, 'crystal' => 30000, 'deuterium' => 10000];
        $validFleetBattle->debris = ['metal' => 12000, 'crystal' => 6000];
        $validFleetBattle->rounds = [];
        $validFleetBattle->save();

        $tmpDs = sys_get_temp_dir() . '/ogamex_ds_filter_' . uniqid('', true) . '.jsonl';
        try {
            $exitCode = Artisan::call('bot:export-ai-dataset', [
                '--plain' => true,
                '--limit-bots' => 1,
                '--limit-battles' => 2,
                '--limit-trajectories' => 0,
                '--output' => $tmpDs,
            ]);
            $this->assertSame(0, $exitCode);
            $lines = file($tmpDs, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            $this->assertIsArray($lines);
            $raidRows = [];
            foreach ($lines as $raw) {
                $d = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                if (($d['kind'] ?? null) === 'raid') {
                    $raidRows[] = $d;
                }
            }
            $this->assertCount(1, $raidRows);
            $this->assertSame(1, $raidRows[0]['won']);
            $this->assertGreaterThan(0.0, $raidRows[0]['features'][45]);
            $this->assertGreaterThan(0.0, $raidRows[0]['features'][47]);
        } finally {
            if (is_file($tmpDs)) {
                @unlink($tmpDs);
            }
        }
    }

    public function test_skips_double_queued_deuterium_store_and_export_drops_parasitic_transitions_and_tiny_acs_suicides(): void
    {
        // 1. Verify autonomous mode skips queueing a storage already present in the active building queue
        $buildingQueueService = resolve(BuildingQueueService::class);
        $deutStoreObj = ObjectService::getBuildingObjectByMachineName('deuterium_store');
        $this->planetService->setObjectLevel($deutStoreObj->id, 1, false);
        $this->planetService->addResources(new Resources(500000, 500000, 500000, 0));
        $this->planetService->save();

        $queueRow = new BuildingQueue();
        $queueRow->planet_id = $this->planetService->getPlanetId();
        $queueRow->object_id = $deutStoreObj->id;
        $queueRow->object_level_target = 2;
        $queueRow->time_start = (int) now()->timestamp;
        $queueRow->time_end = (int) now()->addMinutes(5)->timestamp;
        $queueRow->building = 1;
        $queueRow->processed = 0;
        $queueRow->save();

        BuildingQueueService::clearCache($this->planetService->getPlanetId());
        $this->planetService->reloadPlanet();

        $player = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $context = new BotContext(
            botId: $this->currentUserId,
            botName: 'StorageGuardBot',
            planetId: $this->planetService->getPlanetId(),
            planetName: $this->planetService->getPlanetName(),
            profile: BotTurnService::PROFILE_MINER,
            playerService: $player,
            planetService: $this->planetService,
        );

        $mockFfi = new class () extends BotAiFfiService {
            public function predict(BotContext $context, array $raidContext = [], string|null $modelPathOverride = null): array
            {
                $probs = array_fill(0, self::MACRO_ACTION_DIM, 0.001);
                $probs[7] = 0.99; // Force deuterium_store as top neural choice

                return [
                    'macro_probs' => $probs,
                    'raid_score' => 0.0,
                    'batch_scale' => 0.5,
                    'strategy' => [
                        'expedition_appetite' => 0.5,
                        'merchant_urgency' => 0.5,
                        'colonize_priority' => 0.5,
                        'fleet_aggression' => 0.5,
                    ],
                    'top_bucket_index' => 7,
                    'top_bucket' => self::MACRO_ACTIONS[7],
                    'top_prob' => 0.99,
                    'latency_us' => 10.0,
                ];
            }
        };

        $prediction = $mockFfi->predict($context);
        $actions = $mockFfi->buildAutonomousActions($context, $prediction);
        $actionTargets = array_map(static fn (BotAction $a): string => $a->type . ':' . $a->target, $actions);
        $this->assertNotContains('build_building:deuterium_store', $actionTargets);

        // 2. Verify ExportBotAiDataset drops parasitic transitions (b=38 f54>0.45, b=37 f53>0.55, b=39 f6>=0.05)
        //    AND drops tiny 1-heavy_fighter ACS suicide BattleReports.
        $baseFeatures = array_fill(0, BotAiFfiService::FEATURE_DIM, 0.25);
        $baseFeatures[8] = 0.20;
        $baseFeatures[6] = 0.15;

        $makeTrans = static function (int $bucket, array $feats): string {
            return json_encode([
                'kind' => 'macro_transition',
                'ts' => time(),
                'bot_id' => 1,
                'planet_id' => 1,
                'profile' => BotTurnService::PROFILE_RAIDER,
                'sub_type' => BotTurnService::SUBTYPE_BALANCED,
                'features' => $feats,
                'action_bucket' => $bucket,
                'action_key' => BotAiFfiService::MACRO_ACTIONS[$bucket] ?? 'unknown',
                'executed' => true,
                'reward' => 0.30,
                'next_features' => $feats,
            ], JSON_THROW_ON_ERROR);
        };

        $fProbeSpam = $baseFeatures;
        $fProbeSpam[54] = 0.65;
        $fRecyclerSpam = $baseFeatures;
        $fRecyclerSpam[53] = 0.70;
        $fSatSurplus = $baseFeatures;
        $fSatSurplus[6] = 0.30;
        $fValidMine = $baseFeatures;

        $tmpTraj = sys_get_temp_dir() . '/ogamex_traj_parasite_' . uniqid('', true) . '.jsonl';
        $tmpOut = sys_get_temp_dir() . '/ogamex_ds_parasite_' . uniqid('', true) . '.jsonl';
        file_put_contents($tmpTraj, implode("\n", [
            $makeTrans(38, $fProbeSpam),
            $makeTrans(37, $fRecyclerSpam),
            $makeTrans(39, $fSatSurplus),
            $makeTrans(0, $fValidMine),
        ]) . "\n");

        $hfSuicide = new BattleReport();
        $hfSuicide->planet_galaxy = 1;
        $hfSuicide->planet_system = 1;
        $hfSuicide->planet_position = 5;
        $hfSuicide->planet_type = 1;
        $hfSuicide->planet_user_id = $this->currentUserId;
        $hfSuicide->general = ['moon_existed' => false];
        $hfSuicide->attacker = [
            'player_id' => $this->currentUserId,
            'resource_loss' => 10000,
            'weapon_technology' => 8,
            'fleets' => [['units' => ['heavy_fighter' => 1], 'units_result' => []]],
        ];
        $hfSuicide->defender = [
            'player_id' => 999997,
            'resource_loss' => 0,
            'units' => ['rocket_launcher' => 800, 'light_laser' => 100],
            'fleets' => [['units_result' => ['rocket_launcher' => 800]]],
        ];
        $hfSuicide->loot = ['percentage' => 50, 'metal' => 0, 'crystal' => 0, 'deuterium' => 0];
        $hfSuicide->debris = ['metal' => 0, 'crystal' => 0];
        $hfSuicide->rounds = [];
        $hfSuicide->save();

        Config::set('bots.trajectory_log_enabled', true);
        Config::set('bots.trajectory_log_path', $tmpTraj);

        try {
            $exitCode = Artisan::call('bot:export-ai-dataset', [
                '--plain' => true,
                '--limit-bots' => 1,
                '--limit-battles' => 1,
                '--limit-trajectories' => 50,
                '--output' => $tmpOut,
            ]);
            $this->assertSame(0, $exitCode);

            $lines = file($tmpOut, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            $this->assertIsArray($lines);
            $transBuckets = [];
            $raidCount = 0;
            foreach ($lines as $raw) {
                $d = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                if (($d['kind'] ?? null) === 'macro_transition') {
                    $transBuckets[] = (int) $d['action_bucket'];
                } elseif (($d['kind'] ?? null) === 'raid') {
                    $raidCount++;
                }
            }
            $this->assertSame([0], $transBuckets);
            $this->assertSame(0, $raidCount);
        } finally {
            @unlink($tmpTraj);
            @unlink($tmpOut);
            BuildingQueueService::clearCache($this->planetService->getPlanetId());
        }
    }

    public function test_v5_predict_returns_logits_masked_softmax_rescores_legal_actions_and_export_emits_return_5step(): void
    {
        $libPath = base_path('storage/rust-libs/libbot_ai_ffi.so');
        if (!is_file($libPath)) {
            $this->markTestSkipped('libbot_ai_ffi.so not compiled yet.');
        }

        // 1. Live Rust bot_ai_predict_v5 returns raw macro_logits and softmax macro_probs
        $fixturePath = base_path('tests/Fixtures/bot_brain_test.onnx');
        $this->assertFileExists($fixturePath);

        BotAiFfiService::resetFfiForTests();
        Config::set('bots.ai_mode', 'active');
        Config::set('bots.ai_model_path', $fixturePath);
        Config::set('bots.ai_shadow_log', false);

        $player = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $player->planets->current();
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('research_lab')->id, 4, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('solar_plant')->id, 5, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 2, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('crystal_mine')->id, 1, false);
        $planet->updateResourceProductionStats(true);

        $player->setResearchLevel('espionage_technology', 4);
        $player->setResearchLevel('impulse_drive', 3);

        // Enough for metal_mine/crystal_mine, NOT astrophysics (4000M / 8000C / 4000D)
        $planet->deductResources(new Resources($planet->metal()->get(), $planet->crystal()->get(), $planet->deuterium()->get(), 0), false);
        $planet->addResources(new Resources(400, 400, 0, 0));

        $context = new BotContext(
            botId: $this->currentUserId,
            botName: 'V5MaskedSoftmaxBot',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_SCIENTIST,
            playerService: $player,
            planetService: $planet,
            researches: ['espionage_technology' => 4, 'impulse_drive' => 3],
        );

        $ffiService = resolve(BotAiFfiService::class);
        $livePrediction = $ffiService->predict($context);
        $this->assertNotNull($livePrediction);
        $this->assertArrayHasKey('macro_logits', $livePrediction);
        $macroLogits = $livePrediction['macro_logits'] ?? [];
        $this->assertCount(BotAiFfiService::MACRO_ACTION_DIM, $macroLogits);
        $this->assertEqualsWithDelta(1.0, array_sum($livePrediction['macro_probs']), 0.01);

        // 2. Masked softmax over macro_logits gives legal candidate metal_mine sharp mass > 0.90
        //    even when illegal astrophysics dominates raw logits (+45.0).
        $logits = array_fill(0, BotAiFfiService::MACRO_ACTION_DIM, -15.0);
        $logits[13] = 45.0; // astrophysics (illegal: unaffordable)
        $logits[0] = 3.0;   // metal_mine (legal)
        $logits[1] = -1.0;  // crystal_mine (legal)
        $syntheticPred = [
            'macro_logits' => $logits,
            'macro_probs' => array_fill(0, BotAiFfiService::MACRO_ACTION_DIM, 0.0),
            'raid_score' => 0.0,
            'batch_scale' => 0.5,
            'strategy' => [
                'expedition_appetite' => 0.5,
                'merchant_urgency' => 0.5,
                'colonize_priority' => 0.5,
                'fleet_aggression' => 0.5,
            ],
            'top_bucket_index' => 13,
            'top_bucket' => BotAiFfiService::MACRO_ACTIONS[13],
            'top_prob' => 1.0,
            'latency_us' => 25.0,
        ];

        $actions = $ffiService->buildAutonomousActions($context, $syntheticPred);
        $this->assertNotEmpty($actions);
        $metalAction = null;
        foreach ($actions as $act) {
            if ($act->type === 'build_building' && $act->target === 'metal_mine') {
                $metalAction = $act;
                break;
            }
        }
        $this->assertNotNull($metalAction);
        $this->assertGreaterThan(0.90, $metalAction->payload['ai_prob'] ?? 0.0);

        // 3. ExportBotAiDataset computes 5-step discounted return_5step over trajectory sequence
        $tmpTraj = tempnam(sys_get_temp_dir(), 'ogx_v5_traj_') . '.jsonl';
        $tmpOut = tempnam(sys_get_temp_dir(), 'ogx_v5_out_') . '.jsonl';
        $baseFeatures = array_fill(0, BotAiFfiService::FEATURE_DIM, 0.25);
        $baseFeatures[6] = 0.25;
        $baseFeatures[8] = 0.25;

        $trajLines = [
            json_encode([
                'kind' => 'macro_transition',
                'bot_id' => 999888,
                'planet_id' => 777666,
                'ts' => 1000,
                'features' => $baseFeatures,
                'action_bucket' => 0,
                'reward' => 0.10,
                'next_features' => $baseFeatures,
                'executed' => true,
            ], JSON_THROW_ON_ERROR),
            json_encode([
                'kind' => 'macro_transition',
                'bot_id' => 999888,
                'planet_id' => 777666,
                'ts' => 1300,
                'features' => $baseFeatures,
                'action_bucket' => 1,
                'reward' => 0.40,
                'next_features' => $baseFeatures,
                'executed' => true,
            ], JSON_THROW_ON_ERROR),
            json_encode([
                'kind' => 'macro_transition',
                'bot_id' => 999888,
                'planet_id' => 777666,
                'ts' => 1600,
                'features' => $baseFeatures,
                'action_bucket' => 2,
                'reward' => 0.50,
                'next_features' => $baseFeatures,
                'executed' => true,
            ], JSON_THROW_ON_ERROR),
        ];
        file_put_contents($tmpTraj, implode("\n", $trajLines) . "\n");

        Config::set('bots.trajectory_log_enabled', true);
        Config::set('bots.trajectory_log_path', $tmpTraj);

        try {
            $exitCode = Artisan::call('bot:export-ai-dataset', [
                '--plain' => true,
                '--limit-bots' => 0,
                '--limit-battles' => 0,
                '--limit-trajectories' => 50,
                '--output' => $tmpOut,
            ]);
            $this->assertSame(0, $exitCode);

            $lines = file($tmpOut, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            $this->assertIsArray($lines);
            $returnsByBucket = [];
            foreach ($lines as $raw) {
                $d = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                if (($d['kind'] ?? null) === 'macro_transition') {
                    $returnsByBucket[(int) $d['action_bucket']] = (float) ($d['return_5step'] ?? -999.0);
                }
            }
            // G_0 = 0.10 + 0.90 * 0.40 + 0.81 * 0.50 = 0.865
            $this->assertArrayHasKey(0, $returnsByBucket);
            $this->assertEqualsWithDelta(0.865, $returnsByBucket[0], 0.0001);
        } finally {
            @unlink($tmpTraj);
            @unlink($tmpOut);
            BuildingQueueService::clearCache($this->planetService->getPlanetId());
        }
    }

    public function test_v6_72_features_empire_tactical_escort_and_legacy_64d_export_padding(): void
    {
        $player = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $player->planets->current();

        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 6, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('research_lab')->id, 6, false);
        $player->setResearchLevel('intergalactic_research_network', 3);

        // 1. Verify 72D features (empire econ ratio, IG network, heavy fleet ratio, target heavy/cap, fuel, dist)
        $planet->addUnit('cruiser', 50);
        $planet->addUnit('battle_ship', 50);
        $planet->addUnit('bomber', 10);
        $planet->save();

        $context = new BotContext(
            botId: $this->currentUserId,
            botName: 'V6FeatureBot',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_RAIDER,
            playerService: $player,
            planetService: $planet,
        );

        $ffiService = resolve(BotAiFfiService::class);
        $feats = $ffiService->extractFeatures($context, [
            'expected_loot' => 250000,
            'expected_debris' => 50000,
            'target_defense_units' => 100,
            'target_ship_units' => 20,
            'heavy_defense_units' => 25,
            'capital_ship_units' => 4,
            'fuel_cost' => 12000,
            'distance' => 5000,
        ]);

        $this->assertCount(BotAiFfiService::FEATURE_DIM, $feats);
        $this->assertSame(104, BotAiFfiService::BASE_FEATURE_DIM);
        $this->assertSame(224, BotAiFfiService::FEATURE_DIM);
        // Raid-only queries zero-pad [104..223] fast path; macro queries populate 60D legal_mask + 60D readiness.
        $this->assertSame(0.0, $feats[BotAiFfiService::BASE_FEATURE_DIM]);
        $macroFeats = $ffiService->extractFeatures($context);
        $this->assertCount(BotAiFfiService::FEATURE_DIM, $macroFeats);
        $legalSlice = array_slice($macroFeats, BotAiFfiService::BASE_FEATURE_DIM, BotAiFfiService::MACRO_ACTION_DIM);
        $this->assertGreaterThanOrEqual(1.0, array_sum($legalSlice), 'Macro 194D feature vector must expose at least 1 legal action.');
        $this->assertGreaterThanOrEqual(0.45, $feats[64]);
        $this->assertLessThanOrEqual(1.0, $feats[64]);
        $this->assertGreaterThan(0.25, $feats[65]);
        $this->assertGreaterThan(0.45, $feats[67]);
        $this->assertEqualsWithDelta(0.25, $feats[68], 0.001);
        $this->assertEqualsWithDelta(0.20, $feats[69], 0.001);
        $this->assertGreaterThan(0.5, $feats[70]);
        $this->assertEqualsWithDelta(0.25, $feats[71], 0.001);

        // 2. Verify counter-prioritized allocateCombatEscort excludes slow bombers vs swarm targets & obeys desiredCap
        $combatService = resolve(BotCombatService::class);
        $raidUnits = new UnitCollection();
        $method = new ReflectionMethod(BotCombatService::class, 'allocateCombatEscort');
        $escortCount = $method->invoke(
            $combatService,
            $planet,
            $raidUnits,
            ['light_fighter' => 10],
            ['rocket_launcher' => 20],
            BotTurnService::PROFILE_RAIDER,
            10,
            20,
            0.5
        );
        $this->assertGreaterThan(0, $escortCount);
        $this->assertLessThanOrEqual(50, $escortCount);
        $this->assertSame(0, $raidUnits->getAmountByMachineName('bomber'));
        $this->assertGreaterThan(0, $raidUnits->getAmountByMachineName('cruiser'));

        // 3. Verify ExportBotAiDataset rejects legacy 64D macro transitions (never fake-pads to 168D)
        //    while exporting native 168D macro transitions with schema metadata.
        $tmpTraj = tempnam(sys_get_temp_dir(), 'ogx_v6_64d_') . '.jsonl';
        $tmpOut = tempnam(sys_get_temp_dir(), 'ogx_v6_72d_') . '.jsonl';
        $legacyFeatures = array_fill(0, 64, 0.25);
        $legacyFeatures[6] = 0.25;
        $legacyFeatures[8] = 0.25;
        $v11Features = array_fill(0, BotAiFfiService::FEATURE_DIM, 0.25);
        $v11Features[BotAiFfiService::BASE_FEATURE_DIM] = 1.0;

        file_put_contents(
            $tmpTraj,
            json_encode([
                'kind' => 'macro_transition',
                'bot_id' => 999889,
                'planet_id' => 777667,
                'ts' => 2000,
                'features' => $legacyFeatures,
                'action_bucket' => 0,
                'reward' => 0.35,
                'next_features' => $legacyFeatures,
                'executed' => true,
            ], JSON_THROW_ON_ERROR) . "\n" .
            json_encode([
                'kind' => 'macro_transition',
                'bot_id' => 999889,
                'planet_id' => 777668,
                'ts' => 2001,
                'features' => $v11Features,
                'action_bucket' => 0,
                'reward' => 0.35,
                'next_features' => $v11Features,
                'executed' => true,
            ], JSON_THROW_ON_ERROR) . "\n"
        );

        Config::set('bots.trajectory_log_enabled', true);
        Config::set('bots.trajectory_log_path', $tmpTraj);

        try {
            $exitCode = Artisan::call('bot:export-ai-dataset', [
                '--plain' => true,
                '--limit-bots' => 0,
                '--limit-battles' => 0,
                '--limit-trajectories' => 50,
                '--output' => $tmpOut,
            ]);
            $this->assertSame(0, $exitCode);

            $lines = file($tmpOut, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            $this->assertIsArray($lines);
            $transitionRows = [];
            foreach ($lines as $raw) {
                $d = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                if (($d['kind'] ?? null) === 'macro_transition') {
                    $transitionRows[] = $d;
                }
            }
            $this->assertCount(1, $transitionRows);
            $this->assertCount(BotAiFfiService::FEATURE_DIM, $transitionRows[0]['features']);
            $this->assertCount(BotAiFfiService::FEATURE_DIM, $transitionRows[0]['next_features']);
            $this->assertSame(BotAiFfiService::SCHEMA_VERSION, $transitionRows[0]['schema_version'] ?? null);
            $this->assertSame(BotAiFfiService::FEATURE_DIM, $transitionRows[0]['feature_dim'] ?? null);
            $this->assertEqualsWithDelta(1.0, (float) $transitionRows[0]['features'][BotAiFfiService::BASE_FEATURE_DIM], 1e-6);
        } finally {
            @unlink($tmpTraj);
            @unlink($tmpOut);
            BuildingQueueService::clearCache($this->planetService->getPlanetId());
        }
    }

    public function test_autonomous_mode_reserves_field_for_terraformer_and_saves_for_top_target(): void
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        $planet->setObjectLevel(ObjectService::getObjectByMachineName('robot_factory')->id, 10, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('nano_factory')->id, 1, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('solar_plant')->id, 27, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 25, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('shipyard')->id, 4, false);
        $planet->updateResourceProductionStats(true);

        $playerService->setResearchLevel('computer_technology', 10);
        $playerService->setResearchLevel('energy_technology', 12);

        $usedBuildings = $planet->getBuildingCount();
        Planet::where('id', $planet->getPlanetId())->update(['field_max' => $usedBuildings + 1]);
        $planet->reloadPlanet();

        $planet->deductResources(new Resources($planet->metal()->get(), $planet->crystal()->get(), $planet->deuterium()->get(), 0), false);
        $planet->addResources(new Resources(200000, 150000, 100000, 0));

        $context = new BotContext(
            botId: $this->currentUserId,
            botName: 'TerraformSaveBot',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_MINER,
            playerService: $playerService,
            planetService: $planet,
            researches: ['computer_technology' => 10, 'energy_technology' => 12],
        );

        // 1. With 1 field remaining, regular buildings (metal_mine) are blocked so terraformer stays queueable
        $probs = array_fill(0, BotAiFfiService::MACRO_ACTION_DIM, 0.001);
        $probs[0] = 0.70;  // metal_mine
        $probs[12] = 0.20; // terraformer
        $prediction = [
            'macro_probs' => $probs,
            'raid_score' => 0.0,
            'batch_scale' => 0.5,
            'strategy' => [
                'expedition_appetite' => 0.5,
                'merchant_urgency' => 0.5,
                'colonize_priority' => 0.5,
                'fleet_aggression' => 0.5,
            ],
            'top_bucket_index' => 0,
            'top_bucket' => BotAiFfiService::MACRO_ACTIONS[0],
            'top_prob' => 0.70,
            'latency_us' => 40.0,
        ];

        $ffiService = resolve(BotAiFfiService::class);
        $actions = $ffiService->buildAutonomousActions($context, $prediction);
        $actionKeys = array_map(static fn (BotAction $a): string => $a->type . ':' . $a->target, $actions);

        $this->assertNotContains('build_building:metal_mine', $actionKeys);
        $this->assertContains('build_building:terraformer', $actionKeys);

        // 2. When free fields exist and metal_mine 26 is >=25% funded (unaffordable), suppress cheap filler units & save
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_store')->id, 12, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('crystal_store')->id, 12, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('deuterium_store')->id, 12, false);
        $planet->updateResourceStorageStats(true);
        $planet->updateResourceProductionStats(true);
        Planet::where('id', $planet->getPlanetId())->update(['field_max' => $planet->getBuildingCount() + 20]);
        $planet->reloadPlanet();

        $mine26Price = ObjectService::getObjectPrice('metal_mine', $planet);
        $planet->deductResources(new Resources($planet->metal()->get(), $planet->crystal()->get(), $planet->deuterium()->get(), 0), false);
        $planet->addResources(new Resources(
            max(3000, (int) floor($mine26Price->metal->get() * 0.60)),
            max(1500, (int) floor($mine26Price->crystal->get() * 0.60)),
            0,
            0
        ));

        $probs2 = array_fill(0, BotAiFfiService::MACRO_ACTION_DIM, 0.001);
        $probs2[0] = 0.65;  // metal_mine (unaffordable yet, 60% funded)
        $probs2[41] = 0.20; // rocket_launcher (affordable filler)
        $probs2[47] = 0.10; // save_resources
        $logits2 = array_fill(0, BotAiFfiService::MACRO_ACTION_DIM, -6.0);
        $logits2[0] = 2.5;
        $logits2[41] = 1.3;
        $logits2[47] = 0.6;
        $prediction2 = array_merge($prediction, [
            'macro_probs' => $probs2,
            'macro_logits' => $logits2,
        ]);

        $context2 = new BotContext(
            botId: $this->currentUserId,
            botName: 'TerraformSaveBot',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_MINER,
            playerService: $playerService,
            planetService: $planet,
            researches: ['computer_technology' => 10, 'energy_technology' => 12],
        );

        $saveActions = $ffiService->buildAutonomousActions($context2, $prediction2);
        $saveKeys = array_map(static fn (BotAction $a): string => $a->type . ':' . $a->target, $saveActions);

        $this->assertNotContains('build_unit:rocket_launcher', $saveKeys);
        $this->assertContains('strategic:save_resources', $saveKeys);
        $this->assertSame('strategic:save_resources', $saveKeys[0]);
    }

    public function test_defensive_bot_without_fleet_skips_espionage_and_caps_non_raider_probes(): void
    {
        Config::set('bots.ai_mode', 'off');
        Config::set('bots.scan_system_range', 50);

        $targetPlanet = $this->createForeignPlanet();
        $targetCoords = $targetPlanet->getPlanetCoordinates();

        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        $planet->setObjectLevel(ObjectService::getObjectByMachineName('shipyard')->id, 3, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('research_lab')->id, 3, false);
        $playerService->setResearchLevel('espionage_technology', 8);
        $playerService->setResearchLevel('computer_technology', 5);
        $playerService->setResearchLevel('combustion_drive', 5);

        $this->planetAddUnit('espionage_probe', 40);
        $this->planetAddResources(new Resources(0, 0, 50000, 0));

        $combatService = resolve(BotCombatService::class);
        $combatService->processCombatTurn(
            $playerService,
            $planet,
            BotTurnService::PROFILE_MINER,
            BotTurnService::SUBTYPE_DEFENSIVE
        );

        // Passive DEFENSIF bot with <5 combat ships and <20 cargos must NOT burn probes
        $this->assertDatabaseMissing('fleet_missions', [
            'user_id' => $this->currentUserId,
            'mission_type' => 6,
        ]);

        // Even when a non-raider does spy manually, conservative probe cap is 5 (not 12)
        $method = new ReflectionMethod(BotCombatService::class, 'processEspionage');
        $method->setAccessible(true);
        $method->invoke(
            $combatService,
            $planet,
            $playerService,
            [[
                'coordinate' => $targetCoords,
                'user_id' => $targetPlanet->getPlayer()?->getId() ?? 0,
                'username' => $targetPlanet->getPlayer()?->getUsername() ?? 'Target',
                'is_inactive' => false,
                'distance' => 1,
            ]],
            null,
            true
        );

        $this->assertDatabaseHas('fleet_missions', [
            'user_id' => $this->currentUserId,
            'mission_type' => 6,
            'galaxy_to' => $targetCoords->galaxy,
            'system_to' => $targetCoords->system,
            'position_to' => $targetCoords->position,
            'espionage_probe' => 5,
        ]);
    }

    public function test_full_planet_uses_field_item_and_safely_downgrades_redundant_solar_plant(): void
    {
        $botTurnService = resolve(BotTurnService::class);
        $itemService = resolve(ItemService::class);

        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        $solarObj = ObjectService::getObjectByMachineName('solar_plant');
        $planet->setObjectLevel($solarObj->id, 10, true);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 2, true);
        $this->planetAddUnit('solar_satellite', 120);
        $this->planetAddResources(new Resources(100000, 100000, 50000, 0));
        $planet->updateResourceProductionStats(true);

        // 1. Owned fields_planet inventory item activates automatically when planet fields are full
        $baseMax = $planet->getBuildingCount();
        Planet::where('id', $planet->getPlanetId())->update(['field_max' => $baseMax]);
        $planet->reloadPlanet();
        $itemService->addItemToUser($this->currentUserId, 'e101_planet_fields_bronze', 1);

        $invMethod = new ReflectionMethod(BotTurnService::class, 'processBotInventoryUsage');
        $invMethod->setAccessible(true);
        $invMethod->invoke($botTurnService, $playerService, $planet, BotTurnService::PROFILE_MINER);
        $planet->reloadPlanet();
        $this->assertSame($baseMax + 4, $planet->getPlanetFieldMax());

        // 2. When no inventory item exists and DM buffer suffices, buys & activates fields_planet item
        $fullMax = $planet->getBuildingCount();
        Planet::where('id', $planet->getPlanetId())->update(['field_max' => $fullMax]);
        $planet->reloadPlanet();
        User::where('id', $this->currentUserId)->update(['dark_matter' => 250000]);
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        $rescueMethod = new ReflectionMethod(BotTurnService::class, 'manageFullPlanetFields');
        $rescueMethod->setAccessible(true);
        $rescueMethod->invoke($botTurnService, $playerService, $planet);
        $planet->reloadPlanet();
        $this->assertGreaterThan($fullMax, $planet->getPlanetFieldMax());
        $this->assertLessThan(250000, User::findOrFail($this->currentUserId)->dark_matter);

        // 3. When DM buffer is low and solar_satellites provide abundant surplus energy, safely downgrades solar_plant
        $satOnlyMax = $planet->getBuildingCount();
        Planet::where('id', $planet->getPlanetId())->update(['field_max' => $satOnlyMax]);
        $planet->reloadPlanet();
        User::where('id', $this->currentUserId)->update(['dark_matter' => 10000]);
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        $rescueMethod->invoke($botTurnService, $playerService, $planet);

        $this->assertDatabaseHas('building_queues', [
            'planet_id' => $planet->getPlanetId(),
            'object_id' => $solarObj->id,
            'is_downgrade' => 1,
            'processed' => 0,
        ]);
    }

    public function test_evaluate_top_raid_plans_blocks_stale_reports_and_enforces_cooldown_bashing_guard(): void
    {
        Config::set('bots.ai_mode', 'off');
        Config::set('bots.raid_target_cooldown_seconds', 900);
        Config::set('bots.max_raids_per_target_24h', 6);

        $targetPlanet = $this->createForeignPlanet();
        $targetCoords = $targetPlanet->getPlanetCoordinates();

        $this->planetAddUnit('large_cargo', 50);
        $this->planetAddUnit('light_fighter', 5);
        $this->planetAddResources(new Resources(0, 0, 100000, 0));

        /** @var PlayerService $playerService */
        $playerService = app(PlayerService::class);
        $playerService->load($this->currentUserId);
        $planet = $this->planetService;

        // 1. Create a fresh espionage report on rich undefended frigo
        $report = new EspionageReport();
        $report->planet_galaxy = $targetCoords->galaxy;
        $report->planet_system = $targetCoords->system;
        $report->planet_position = $targetCoords->position;
        $report->planet_type = 1;
        $report->planet_user_id = $targetPlanet->getPlayer()?->getId() ?? 1;
        $report->player_info = [
            'player_id' => (string) ($targetPlanet->getPlayer()?->getId() ?? 1),
            'player_name' => 'TargetUser',
        ];
        $report->resources = ['metal' => 200000, 'crystal' => 100000, 'deuterium' => 50000];
        $report->defense = [];
        $report->ships = [];
        $report->buildings = [];
        $report->research = [];
        $report->created_at = Date::now()->subSeconds(300);
        $report->updated_at = Date::now()->subSeconds(300);
        $report->save();

        $msg = new Message();
        $msg->user_id = $this->currentUserId;
        $msg->key = 'espionage_report';
        $msg->subject = 'Spy Report';
        $msg->body = 'Spy Report';
        $msg->espionage_report_id = $report->id;
        $msg->created_at = Date::now()->subSeconds(300);
        $msg->updated_at = Date::now()->subSeconds(300);
        $msg->save();

        BotCombatService::clearCache();
        $combatService = resolve(BotCombatService::class);
        $initialPlans = $combatService->evaluateTopRaidPlans($playerService, $planet, BotTurnService::PROFILE_RAIDER, BotTurnService::SUBTYPE_OFFENSIVE, 3);
        $this->assertCount(1, $initialPlans);

        // 2. Log a completed attack that landed 100s ago (AFTER report creation & within 900s cooldown)
        $mission = new FleetMission();
        $mission->user_id = $this->currentUserId;
        $mission->planet_id_from = $planet->getPlanetId();
        $mission->planet_id_to = $targetPlanet->getPlanetId();
        $mission->galaxy_from = $planet->getPlanetCoordinates()->galaxy;
        $mission->system_from = $planet->getPlanetCoordinates()->system;
        $mission->position_from = $planet->getPlanetCoordinates()->position;
        $mission->type_from = 1;
        $mission->galaxy_to = $targetCoords->galaxy;
        $mission->system_to = $targetCoords->system;
        $mission->position_to = $targetCoords->position;
        $mission->type_to = 1;
        $mission->mission_type = 1;
        $mission->time_departure = (int) Date::now()->subSeconds(120)->timestamp;
        $mission->time_arrival = (int) Date::now()->subSeconds(100)->timestamp;
        $mission->processed = 1;
        $mission->canceled = 0;
        $mission->save();

        // Both stale report AND cooldown must block repeat raid
        $blockedPlans = $combatService->evaluateTopRaidPlans($playerService, $planet, BotTurnService::PROFILE_RAIDER, BotTurnService::SUBTYPE_OFFENSIVE, 3);
        $this->assertCount(0, $blockedPlans);
        $this->assertStringStartsWith(BotAiFfiService::MODEL_VERSION . '+', BotAiFfiService::getModelBuildVersion());
    }

    public function test_autonomous_caps_respect_in_flight_fleets_and_proactive_downgrade(): void
    {
        $service = resolve(BotAiFfiService::class);
        $botTurnService = resolve(BotTurnService::class);
        BotAiFfiService::clearCache();

        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        // Set up Fusion >= 8 with surplus energy, 3 free fields, shipyard + requirements for probes/cargos, and 0 docked ships
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('deuterium_synthesizer')->id, 10, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('solar_plant')->id, 12, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('fusion_plant')->id, 12, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('shipyard')->id, 6, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_store')->id, 16, true);
        $playerService->setResearchLevel('energy_technology', 12);
        $playerService->setResearchLevel('combustion_drive', 6);
        $playerService->setResearchLevel('espionage_technology', 6);
        $this->planetAddResources(new Resources(5000000, 5000000, 5000000, 0));
        $planet->updateResourceProductionStats(true);

        // Simulate night fleetsave: 0 docked probes/cargos on planet, 800 probes & 12000 large_cargos currently flying
        $mission = new FleetMission();
        $mission->user_id = $this->currentUserId;
        $mission->planet_id_from = $planet->getPlanetId();
        $mission->planet_id_to = $planet->getPlanetId();
        $mission->galaxy_from = $planet->getPlanetCoordinates()->galaxy;
        $mission->system_from = $planet->getPlanetCoordinates()->system;
        $mission->position_from = $planet->getPlanetCoordinates()->position;
        $mission->type_from = 1;
        $mission->galaxy_to = $planet->getPlanetCoordinates()->galaxy;
        $mission->system_to = $planet->getPlanetCoordinates()->system;
        $mission->position_to = $planet->getPlanetCoordinates()->position;
        $mission->type_to = 3;
        $mission->mission_type = 4;
        $mission->espionage_probe = 800;
        $mission->large_cargo = 12000;
        $mission->time_departure = (int) Date::now()->timestamp;
        $mission->time_arrival = (int) Date::now()->addMinutes(30)->timestamp;
        $mission->processed = 0;
        $mission->canceled = 0;
        $mission->save();

        BotAiFfiService::clearCache();
        $context = new BotContext(
            botId: $this->currentUserId,
            botName: 'bot_cap_check',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_MINER,
            playerService: $playerService,
            planetService: $planet,
            researches: ['energy_technology' => 12, 'combustion_drive' => 6, 'espionage_technology' => 6],
            characterClass: 0,
            subType: BotTurnService::SUBTYPE_BALANCED,
        );

        $probs = array_fill(0, 48, 0.001);
        $probs[38] = 0.40; // espionage_probe (docked=0, empire in-flight=800)
        $probs[29] = 0.35; // large_cargo (docked=0, empire in-flight=12000)
        $probs[5] = 0.15;  // metal_store (already lvl 16 >= cap)
        $probs[3] = 0.05;  // solar_plant (fusion >= 8 covers energy)
        $probs[0] = 0.04;  // metal_mine
        $prediction = [
            'macro_probs' => $probs,
            'raid_score' => 0.0,
            'batch_scale' => 0.5,
            'strategy' => ['expedition_appetite' => 0.5, 'merchant_urgency' => 0.5, 'colonize_priority' => 0.5, 'fleet_aggression' => 0.5],
            'top_bucket_index' => 38,
            'top_bucket' => 'build_unit:espionage_probe',
            'top_prob' => 0.40,
            'latency_us' => 100.0,
        ];

        $actions = $service->buildAutonomousActions($context, $prediction);
        $keys = array_map(static fn (BotAction $a): string => $a->type . ':' . $a->target, $actions);
        $this->assertNotContains('build_unit:espionage_probe', $keys);
        $this->assertNotContains('build_unit:large_cargo', $keys);
        $this->assertNotContains('build_building:metal_store', $keys);
        $this->assertNotContains('build_building:solar_plant', $keys);

        // Proactive solar_plant downgrade triggers at 3 remaining fields when fusion_plant >= 8 provides high surplus
        User::where('id', $this->currentUserId)->update(['dark_matter' => 0]);
        $usedWithMargin = $planet->getBuildingCount() + 3;
        Planet::where('id', $planet->getPlanetId())->update(['field_max' => $usedWithMargin]);
        $planet->reloadPlanet();
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();
        $planet->updateResourceProductionStats(true);

        $rescueMethod = new ReflectionMethod(BotTurnService::class, 'manageFullPlanetFields');
        $rescueMethod->setAccessible(true);
        $rescueMethod->invoke($botTurnService, $playerService, $planet);

        $solarObj = ObjectService::getObjectByMachineName('solar_plant');
        $this->assertDatabaseHas('building_queues', [
            'planet_id' => $planet->getPlanetId(),
            'object_id' => $solarObj->id,
            'is_downgrade' => 1,
            'processed' => 0,
        ]);

        // Overbuilt metal_store (lvl 16 -> 15) downgrades cleanly when solar_plant is 0 and stored metal fits safely
        BuildingQueue::where('planet_id', $planet->getPlanetId())->delete();
        BuildingQueueService::clearCache($planet->getPlanetId());
        $planet->setObjectLevel($solarObj->id, 0, true);
        $planet->addResources(new Resources(40000000, 0, 0, 0));
        Planet::where('id', $planet->getPlanetId())->update(['field_max' => $planet->getBuildingCount()]);
        $planet->reloadPlanet();
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        $rescueMethod->invoke($botTurnService, $playerService, $planet);
        $metalStoreObj = ObjectService::getObjectByMachineName('metal_store');
        $this->assertDatabaseHas('building_queues', [
            'planet_id' => $planet->getPlanetId(),
            'object_id' => $metalStoreObj->id,
            'is_downgrade' => 1,
            'processed' => 0,
        ]);

        // Collector bots push crawlers to 150% (15) when surplus energy allows 2x overload step cost
        User::where('id', $this->currentUserId)->update(['character_class' => CharacterClass::COLLECTOR->value]);
        resolve(PlayerServiceFactory::class)->clearInstances();
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $collectorPlanet = $playerService->planets->current();
        $collectorPlanet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 20, false);
        $collectorPlanet->setObjectLevel(ObjectService::getObjectByMachineName('solar_plant')->id, 25, false);
        $collectorPlanet->addUnit('crawler', 50, true);
        $collectorPlanet->updateResourceProductionStats(true);

        $crawlerMethod = new ReflectionMethod(BotTurnService::class, 'manageBotCrawlerEnergy');
        $crawlerMethod->setAccessible(true);
        $crawlerMethod->invoke($botTurnService, $collectorPlanet);

        $collectorPlanet->reloadPlanet();
        $this->assertSame(15, $collectorPlanet->getBuildingPercent('crawler'));

        // Transient DB disconnects (e.g., MariaDB restart) release ExecuteBotTurnJob cleanly without spamming BOT_ERROR
        $dbExc = new RuntimeException('SQLSTATE[HY000] [2002] Connection refused');
        $this->assertTrue(BotTurnService::isTransientDbDisconnect($dbExc));

        $mockTurnService = $this->createMock(BotTurnService::class);
        $mockTurnService->expects($this->once())
            ->method('processBotTurn')
            ->willThrowException($dbExc);

        $job = new ExecuteBotTurnJob(987654);
        $job->handle($mockTurnService);
        $this->assertFalse(Cache::has('bot_turn_exec_987654'));
    }

    public function test_phase15_macro_incoming_threat_preserves_action_signals_and_excludes_moons_from_planet_count(): void
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('solar_plant')->id, 4, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 2, false);
        $planet->updateResourceProductionStats(true);
        $planet->addResources(new Resources(5000, 3000, 1000, 0));

        // Give the player astrophysics=3 (maxPlanets = 3) and create a moon on the homeworld
        $playerService->setResearchLevel('astrophysics', 3);
        $homeModel = $planet->getPlanet();
        $moon = new Planet();
        $moon->name = 'Phase15TestMoon';
        $moon->user_id = $this->currentUserId;
        $moon->galaxy = $homeModel->galaxy;
        $moon->system = $homeModel->system;
        $moon->planet = $homeModel->planet;
        $moon->planet_type = 3;
        $moon->destroyed = 0;
        $moon->diameter = 8000;
        $moon->field_current = 0;
        $moon->field_max = 1;
        $moon->temp_min = -20;
        $moon->temp_max = 20;
        $moon->metal = 0;
        $moon->crystal = 0;
        $moon->deuterium = 0;
        $moon->save();

        resolve(PlayerServiceFactory::class)->clearInstances();
        BotAiFfiService::clearCache();
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->allPlanets()[0];
        $expectedPlanetCount = $playerService->planets->planetCount();
        $this->assertGreaterThan($expectedPlanetCount, count($playerService->planets->all()));

        $contextWithThreat = new BotContext(
            botId: $this->currentUserId,
            botName: 'ThreatBot',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_MINER,
            playerService: $playerService,
            planetService: $planet,
            researches: ['astrophysics' => 3],
            incomingThreat: true,
        );

        $ffiService = resolve(BotAiFfiService::class);
        $featsCtx = $ffiService->extractFeatures($contextWithThreat);
        $this->assertCount(BotAiFfiService::FEATURE_DIM, $featsCtx);
        $this->assertSame(1.0, $featsCtx[27]);
        $this->assertEqualsWithDelta($expectedPlanetCount / 15.0, $featsCtx[37], 1e-5);
        $this->assertGreaterThan(0.0, array_sum(array_slice($featsCtx, BotAiFfiService::BASE_FEATURE_DIM, BotAiFfiService::MACRO_ACTION_DIM)));

        // Legacy callers passing ['incoming_threat' => true] without raid keys must ALSO keep live legal_mask/readiness
        $contextPlain = new BotContext(
            botId: $this->currentUserId,
            botName: 'ThreatBot',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_MINER,
            playerService: $playerService,
            planetService: $planet,
            researches: ['astrophysics' => 3],
        );
        $featsFlag = $ffiService->extractFeatures($contextPlain, ['incoming_threat' => true]);
        $this->assertSame(1.0, $featsFlag[27]);
        $this->assertGreaterThan(0.0, array_sum(array_slice($featsFlag, BotAiFfiService::BASE_FEATURE_DIM, BotAiFfiService::MACRO_ACTION_DIM)));
    }

    public function test_phase15_raid_predict_isolates_macro_strategy_and_exposes_abi_v3_and_schema_parity(): void
    {
        // 1. Shared schema manifest parity (ml/bot_ai_schema.json <-> BotAiFfiService)
        $schemaPath = base_path('ml/bot_ai_schema.json');
        $this->assertFileExists($schemaPath);
        $schema = json_decode((string) file_get_contents($schemaPath), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(BotAiFfiService::SCHEMA_VERSION, $schema['schema_version']);
        $this->assertSame(BotAiFfiService::BASE_FEATURE_DIM, $schema['base_feature_dim']);
        $this->assertSame(BotAiFfiService::MACRO_ACTION_DIM, $schema['macro_action_dim']);
        $this->assertSame(BotAiFfiService::FEATURE_DIM, $schema['feature_dim']);
        $this->assertSame(BotAiFfiService::STRATEGY_DIM, $schema['strategy_dim']);
        $this->assertSame(BotAiFfiService::MACRO_ACTIONS, $schema['macro_actions']);

        // 2. Unified defense caps helper
        $defCaps = BotAiFfiService::getDefenseCapsForSubType(BotTurnService::SUBTYPE_DEFENSIVE);
        $balCaps = BotAiFfiService::getDefenseCapsForSubType(BotTurnService::SUBTYPE_BALANCED);
        $offCaps = BotAiFfiService::getDefenseCapsForSubType(BotTurnService::SUBTYPE_OFFENSIVE);
        $this->assertGreaterThan($balCaps['rocket_launcher'], $defCaps['rocket_launcher']);
        $this->assertGreaterThan($offCaps['plasma_turret'], $balCaps['plasma_turret']);
        $this->assertSame(1, $balCaps['small_shield_dome']);

        // 3. Rust FFI v3 dynamic dims + raid strategy isolation
        $ffiService = resolve(BotAiFfiService::class);
        $modelPath = $ffiService->getDefaultModelPath();
        if (!is_file($modelPath) || !is_file($ffiService->getLibraryPath())) {
            $this->markTestSkipped('Live ONNX model or libbot_ai_ffi.so unavailable.');
        }

        BotAiFfiService::resetFfiForTests();
        Config::set('bots.ai_mode', 'autonomous');

        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('solar_plant')->id, 4, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 2, false);
        $planet->updateResourceProductionStats(true);

        $context = new BotContext(
            botId: $this->currentUserId,
            botName: 'AbiV3Bot',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_RAIDER,
            playerService: $playerService,
            planetService: $planet,
        );

        $macroPred = $ffiService->predict($context);
        $this->assertNotNull($macroPred);
        $this->assertGreaterThanOrEqual(3, $ffiService->getLoadedAbiVersion());
        $this->assertContains($ffiService->getLoadedInputDim(), [
            BotAiFfiService::LEGACY_BASE_FEATURE_DIM,
            BotAiFfiService::LEGACY_FEATURE_DIM,
            BotAiFfiService::V10_FEATURE_DIM,
            BotAiFfiService::V11_FEATURE_DIM,
            BotAiFfiService::V12_FEATURE_DIM,
            BotAiFfiService::FEATURE_DIM,
        ]);
        $this->assertContains($ffiService->getLoadedActionDim(), [
            BotAiFfiService::LEGACY_MACRO_ACTION_DIM,
            BotAiFfiService::V10_MACRO_ACTION_DIM,
            BotAiFfiService::V11_MACRO_ACTION_DIM,
            BotAiFfiService::V12_MACRO_ACTION_DIM,
            BotAiFfiService::MACRO_ACTION_DIM,
        ]);
        $this->assertCount(BotAiFfiService::MACRO_ACTION_DIM, $macroPred['macro_probs']);
        $this->assertArrayHasKey('macro_logits', $macroPred);
        $this->assertCount(BotAiFfiService::MACRO_ACTION_DIM, $macroPred['macro_logits'] ?? []);

        $savedStrategy = $ffiService->getLastStrategy();
        $savedAux = $ffiService->getLastAux();

        // Running a raid query MUST NOT overwrite macro $lastStrategy or $lastAux
        $raidPred = $ffiService->predict($context, [
            'expected_loot' => 12000,
            'expected_debris' => 4000,
            'target_defense_units' => 900,
            'target_ship_units' => 150,
            'heavy_defense_units' => 120,
            'capital_ship_units' => 20,
            'fuel_cost' => 45000,
            'is_inactive' => false,
            'distance' => 15000,
        ]);
        $this->assertNotNull($raidPred);
        $this->assertSame($savedStrategy, $ffiService->getLastStrategy());
        $this->assertSame($savedAux, $ffiService->getLastAux());
    }

    public function test_v11_lifeforms_194d_features_legal_mask_and_autonomous_action(): void
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('solar_plant')->id, 10, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 6, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_store')->id, 10, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('crystal_store')->id, 10, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('deuterium_store')->id, 10, false);
        $planet->updateResourceStorageStats(true);
        $planet->updateResourceProductionStats(true);
        $planet->addResources(new Resources(500000, 500000, 200000, 0));

        $lifeformService = resolve(LifeformService::class);
        $lifeformService->chooseSpecies($planet->getPlanet(), LifeformType::HUMANS);

        $context = new BotContext(
            botId: $this->currentUserId,
            botName: 'LfAiBot',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_MINER,
            playerService: $playerService,
            planetService: $planet,
        );

        $ffiService = resolve(BotAiFfiService::class);
        BotAiFfiService::clearCache();
        $feats = $ffiService->extractFeatures($context);
        $this->assertCount(BotAiFfiService::FEATURE_DIM, $feats);
        $this->assertSame(1.0, $feats[72], 'has_lifeform feature [72] must be 1.0 when species is active.');
        $this->assertSame(1.0, $feats[74], 'lf_pop_bottleneck [74] must be 1.0 on a brand-new LF planet.');
        // Legal mask for action 48 (lifeform:unlock_pop) at index 90 + 48 = 138 must be 1.0
        $this->assertSame(1.0, $feats[BotAiFfiService::BASE_FEATURE_DIM + 48]);
        // Moon actions 52..54 must be strictly masked off on a regular planet
        $this->assertSame(0.0, $feats[BotAiFfiService::BASE_FEATURE_DIM + 52]);
        $this->assertSame(0.0, $feats[BotAiFfiService::BASE_FEATURE_DIM + 53]);
        $this->assertSame(0.0, $feats[BotAiFfiService::BASE_FEATURE_DIM + 54]);

        // Fake prediction favoring bucket 48 (lifeform:unlock_pop) -> buildAutonomousActions emits BotAction('lifeform', 'unlock_pop')
        $probs = array_fill(0, BotAiFfiService::MACRO_ACTION_DIM, 0.001);
        $probs[48] = 0.85;
        $logits = array_fill(0, BotAiFfiService::MACRO_ACTION_DIM, -6.0);
        $logits[48] = 5.0;
        $actions = $ffiService->buildAutonomousActions($context, [
            'macro_probs' => $probs,
            'macro_logits' => $logits,
            'raid_score' => 0.0,
            'batch_scale' => 0.5,
            'strategy' => [
                'expedition_appetite' => 0.5,
                'merchant_urgency' => 0.5,
                'colonize_priority' => 0.5,
                'fleet_aggression' => 0.5,
            ],
            'top_bucket_index' => 48,
            'top_bucket' => 'lifeform:unlock_pop',
            'top_prob' => 0.85,
            'latency_us' => 50.0,
        ]);
        $this->assertNotEmpty($actions);
        $this->assertSame('lifeform', $actions[0]->type);
        $this->assertSame('unlock_pop', $actions[0]->target);
    }

    public function test_v11_moon_194d_features_anti_deadlock_and_facility_progression(): void
    {
        $planetFactory = app(PlanetServiceFactory::class);

        // Create two moons (one on home planet, one on second planet) so Jump Gate eligibility is tested realistically
        $moonService1 = $planetFactory->createMoonForPlanet($this->planetService, 2000000, 20);
        $this->assertNotNull($this->secondPlanetService);
        $moonService2 = $planetFactory->createMoonForPlanet($this->secondPlanetService, 2000000, 20);
        $this->assertNotNull($moonService2);

        $moonModel1 = $moonService1->getPlanet();
        $moonModel1->field_max = 1;
        $moonModel1->metal = 10_000_000;
        $moonModel1->crystal = 10_000_000;
        $moonModel1->deuterium = 10_000_000;
        $moonModel1->save();

        $playerFactory = app(PlayerServiceFactory::class);
        $playerFactory->clearInstances();
        $playerService = $playerFactory->make($this->currentUserId, true);
        $moonService = $playerService->planets->getById($moonModel1->id);

        $moonCtx = new BotContext(
            botId: $this->currentUserId,
            botName: 'MoonAiBot',
            planetId: $moonService->getPlanetId(),
            planetName: $moonService->getPlanetName(),
            profile: BotTurnService::PROFILE_RAIDER,
            playerService: $playerService,
            planetService: $moonService,
            researches: ['hyperspace_technology' => 7],
        );

        $ffiService = resolve(BotAiFfiService::class);
        BotAiFfiService::clearCache();

        // 1. Fresh moon (1 free field, 0 lunar_base): ONLY lunar_base (52) may be legal among buildings!
        //    robot_factory (8), shipyard (9), sensor_phalanx (53), jump_gate (54) MUST be 0.0 (anti-deadlock invariant).
        $featsFresh = $ffiService->extractFeatures($moonCtx);
        $leg = BotAiFfiService::BASE_FEATURE_DIM;
        $this->assertSame(1.0, $featsFresh[57], 'is_moon [57] must be 1.0');
        $this->assertEqualsWithDelta(0.2, $featsFresh[83], 1e-5, 'empire_moon_count_norm [83] must be 2/10 = 0.2');
        $this->assertSame(1.0, $featsFresh[$leg + 52], 'lunar_base (52) must be legal on 1-field fresh moon.');
        $this->assertSame(0.0, $featsFresh[$leg + 8], 'robot_factory (8) MUST be blocked when moon has <= 1 free field.');
        $this->assertSame(0.0, $featsFresh[$leg + 9], 'shipyard (9) MUST be blocked when moon has <= 1 free field.');
        $this->assertSame(0.0, $featsFresh[$leg + 53], 'sensor_phalanx (53) MUST be blocked without lunar_base & free fields.');
        $this->assertSame(0.0, $featsFresh[$leg + 54], 'jump_gate (54) MUST be blocked without lunar_base & free fields.');
        $this->assertSame(0.0, $featsFresh[$leg + 0], 'metal_mine (0) must be blocked on moon.');
        $this->assertSame(0.0, $featsFresh[$leg + 48], 'lifeform:unlock_pop (48) must be blocked on moon.');

        // 2. Upgraded moon (lunar_base=2 -> field_max=7, used=2 -> 5 free fields, hyperspace=7, 2 moons):
        //    lunar_base (52), robot_factory (8), sensor_phalanx (53), AND jump_gate (54) must ALL be legal!
        $moonModel1->lunar_base = 2;
        $moonModel1->field_max = 7;
        $moonModel1->save();
        $moonService->reloadPlanet();
        BotAiFfiService::clearCache();

        $featsUpgraded = $ffiService->extractFeatures($moonCtx);
        $this->assertEqualsWithDelta(2.0 / 15.0, $featsUpgraded[80], 1e-5);
        $this->assertSame(1.0, $featsUpgraded[$leg + 52]);
        $this->assertSame(1.0, $featsUpgraded[$leg + 8]);
        $this->assertSame(1.0, $featsUpgraded[$leg + 53]);
        $this->assertSame(1.0, $featsUpgraded[$leg + 54]);
    }

    public function test_lot42_deferred_multi_tick_rewards_rescue_non_instant_energy_and_mine_builds(): void
    {
        $tmpDir = storage_path('app/bot_ai/test_lot42_deferred_' . uniqid());
        $logPath = $tmpDir . '/trajectories.jsonl';
        $outPath = $tmpDir . '/dataset.jsonl';
        @mkdir($tmpDir, 0775, true);

        try {
            config([
                'bots.trajectory_log_enabled' => true,
                'bots.trajectory_log_path' => $logPath,
                'bots.trajectory_unit_sample_rate' => 1,
                'bots.trajectory_save_sample_rate' => 1,
            ]);

            $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
            $planet = $playerService->planets->current();
            $context = new BotContext(
                botId: $this->currentUserId,
                botName: 'Lot42DeferredBot',
                planetId: $planet->getPlanetId(),
                planetName: $planet->getPlanetName(),
                profile: BotTurnService::PROFILE_MINER,
                playerService: $playerService,
                planetService: $planet,
                researches: [],
                characterClass: 0,
                subType: BotTurnService::SUBTYPE_BALANCED
            );

            $feats = array_fill(0, BotAiFfiService::FEATURE_DIM, 0.2);
            $logger = resolve(BotAiTrajectoryLogger::class);

            $t0 = Date::createFromTimestamp(1_765_000_000);
            Date::setTestNow($t0);
            // Non-instant solar_plant during energy deficit: +1ms energy is STILL -50 (immediate reward = -0.05 -> previously dropped!)
            $logger->recordMacroTransition($context, $feats, 3, 'build_building:solar_plant', true, false, true, $feats, 0.0, -50.0, -50.0, null, 'autonomous', 'onnx', 1000.0);

            Date::setTestNow($t0->copy()->addSeconds(180));
            // 3 minutes later: solar_plant finished -> energy is +120, prod jumped to 2000 MSU/h; bot now queues a metal_mine (+1ms delta=0)
            $logger->recordMacroTransition($context, $feats, 0, 'build_building:metal_mine', true, false, false, $feats, 0.0, 120.0, 120.0, null, 'autonomous', 'onnx', 2000.0);

            Date::setTestNow($t0->copy()->addSeconds(540));
            // 6 minutes later: metal_mine finished -> prod jumped to 4500 MSU/h!
            $logger->recordMacroTransition($context, $feats, 47, 'strategic:save_resources', true, false, false, $feats, 0.0, 90.0, 90.0, null, 'autonomous', 'onnx', 4500.0);

            $exitCode = Artisan::call('bot:export-ai-dataset', [
                '--output' => $outPath,
                '--plain' => true,
                '--limit-bots' => 1,
                '--limit-battles' => 0,
                '--limit-trajectories' => 100,
            ]);
            $this->assertSame(0, $exitCode);

            $lines = file($outPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            $this->assertIsArray($lines);

            $byBucket = [];
            foreach ($lines as $raw) {
                $row = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                if (($row['kind'] ?? '') === 'macro_transition') {
                    $byBucket[(int) $row['action_bucket']] = $row;
                }
            }

            // Solar plant rescue was kept (not dropped at -0.05) and got deferred energy recovery + prod gain reward
            $this->assertArrayHasKey(3, $byBucket, 'Non-instant solar_plant energy rescue must be retained via deferred reward.');
            $this->assertGreaterThanOrEqual(0.35, (float) $byBucket[3]['reward']);
            $this->assertSame(180, (int) ($byBucket[3]['deferred_dt'] ?? 0));
            $this->assertEqualsWithDelta(1000.0, (float) ($byBucket[3]['deferred_delta_prod_msu'] ?? 0.0), 0.1);

            // Metal mine got real deferred +2500 MSU/h gain (not +0 from +1ms post-queue snapshot)
            $this->assertArrayHasKey(0, $byBucket, 'Non-instant metal_mine must receive deferred prod delta.');
            $this->assertGreaterThan(0.50, (float) $byBucket[0]['reward']);
            $this->assertSame(360, (int) ($byBucket[0]['deferred_dt'] ?? 0));
            $this->assertEqualsWithDelta(2500.0, (float) ($byBucket[0]['deferred_delta_prod_msu'] ?? 0.0), 0.1);
        } finally {
            Date::setTestNow();
            foreach (glob($tmpDir . '/*') ?: [] as $leftover) {
                @unlink($leftover);
            }
            @rmdir($tmpDir);
        }
    }

    public function test_lot42_raid_export_matches_planet_type_causally_and_supports_long_flights(): void
    {
        $tmpDir = storage_path('app/bot_ai/test_lot42_raid_' . uniqid());
        $logPath = $tmpDir . '/trajectories.jsonl';
        $outPath = $tmpDir . '/dataset.jsonl';
        @mkdir($tmpDir, 0775, true);

        $planetReportId = null;
        $moonReportId = null;

        try {
            config([
                'bots.trajectory_log_enabled' => true,
                'bots.trajectory_log_path' => $logPath,
            ]);

            $logger = resolve(BotAiTrajectoryLogger::class);
            $planetId = $this->planetService->getPlanetId();

            $planetFeats = array_fill(0, BotAiFfiService::FEATURE_DIM, 0.0);
            $planetFeats[28] = 0.77777;
            $planetFeats[30] = 0.25;

            $moonFeats = array_fill(0, BotAiFfiService::FEATURE_DIM, 0.0);
            $moonFeats[28] = 0.33333;
            $moonFeats[30] = 0.25;

            $futureFeats = array_fill(0, BotAiFfiService::FEATURE_DIM, 0.0);
            $futureFeats[28] = 0.99999;
            $futureFeats[30] = 0.25;

            $dispatchBase = Date::now()->subHours(6);
            $planetArrivalTs = (int) $dispatchBase->copy()->addHours(5)->timestamp; // 5h flight (> old 2h cutoff!)
            $moonArrivalTs = (int) $dispatchBase->copy()->addMinutes(20)->timestamp;

            // Dispatch #1: 5h flight targeting Planet [9:499:7] (planet_type = 1)
            Date::setTestNow($dispatchBase);
            $logger->recordRaidDispatch($this->currentUserId, $planetId, '9:499:7', $planetFeats, 400000, 50000, 0.80, 1, $planetArrivalTs);

            // Dispatch #2: 20m flight targeting Moon [9:499:7] (planet_type = 3)
            $logger->recordRaidDispatch($this->currentUserId, $planetId, '9:499:7', $moonFeats, 120000, 10000, 0.55, 3, $moonArrivalTs);

            // Dispatch #3 (non-causal future dispatch logged AFTER the planet battle): must NEVER match
            Date::setTestNow(Date::createFromTimestamp($planetArrivalTs + 600));
            $logger->recordRaidDispatch($this->currentUserId, $planetId, '9:499:7', $futureFeats, 999999, 99999, 0.99, 1, $planetArrivalTs + 1200);
            Date::setTestNow();

            $planetReport = new BattleReport();
            $planetReport->planet_galaxy = 9;
            $planetReport->planet_system = 499;
            $planetReport->planet_position = 7;
            $planetReport->planet_type = 1;
            $planetReport->planet_user_id = $this->currentUserId;
            $planetReport->general = ['battle_timestamp' => $planetArrivalTs];
            $planetReport->attacker = [
                'player_id' => $this->currentUserId,
                'resource_loss' => 0,
                'weapon_technology' => 10,
                'fleets' => [['units' => ['cruiser' => 20, 'large_cargo' => 15], 'units_result' => ['cruiser' => 20, 'large_cargo' => 15]]],
            ];
            $planetReport->defender = ['units' => ['rocket_launcher' => 10], 'fleets' => []];
            $planetReport->loot = ['metal' => 200000, 'crystal' => 150000, 'deuterium' => 50000];
            $planetReport->debris = ['metal' => 30000, 'crystal' => 20000];
            $planetReport->rounds = [];
            $planetReport->repaired_defenses = [];
            $appTz = (string) config('app.timezone', 'UTC');
            $planetReport->created_at = Date::createFromTimestamp($planetArrivalTs + 10, $appTz);
            $planetReport->updated_at = Date::createFromTimestamp($planetArrivalTs + 10, $appTz);
            $planetReport->save();
            $planetReportId = $planetReport->id;

            $moonReport = new BattleReport();
            $moonReport->planet_galaxy = 9;
            $moonReport->planet_system = 499;
            $moonReport->planet_position = 7;
            $moonReport->planet_type = 3;
            $moonReport->planet_user_id = $this->currentUserId;
            $moonReport->general = ['battle_timestamp' => $moonArrivalTs];
            $moonReport->attacker = [
                'player_id' => $this->currentUserId,
                'resource_loss' => 0,
                'weapon_technology' => 10,
                'fleets' => [['units' => ['cruiser' => 10, 'large_cargo' => 5], 'units_result' => ['cruiser' => 10, 'large_cargo' => 5]]],
            ];
            $moonReport->defender = ['units' => ['rocket_launcher' => 5], 'fleets' => []];
            $moonReport->loot = ['metal' => 80000, 'crystal' => 40000, 'deuterium' => 0];
            $moonReport->debris = ['metal' => 5000, 'crystal' => 5000];
            $moonReport->rounds = [];
            $moonReport->repaired_defenses = [];
            $moonReport->created_at = Date::createFromTimestamp($moonArrivalTs + 5, $appTz);
            $moonReport->updated_at = Date::createFromTimestamp($moonArrivalTs + 5, $appTz);
            $moonReport->save();
            $moonReportId = $moonReport->id;

            $exitCode = Artisan::call('bot:export-ai-dataset', [
                '--output' => $outPath,
                '--plain' => true,
                '--limit-bots' => 1,
                '--limit-trajectories' => 0,
                '--limit-battles' => 20,
            ]);
            $this->assertSame(0, $exitCode);

            $lines = file($outPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            $this->assertIsArray($lines);

            $matchedF28 = [];
            foreach ($lines as $raw) {
                $row = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                if (($row['kind'] ?? '') === 'raid' && !empty($row['real_features'])) {
                    $matchedF28[] = round((float) $row['features'][28], 5);
                }
            }

            $this->assertContains(0.77777, $matchedF28, '5h planet raid must match planet dispatch via expected_arrival_ts.');
            $this->assertContains(0.33333, $matchedF28, 'Moon raid must match moon dispatch (target_planet_type=3) without colliding with planet.');
            $this->assertNotContains(0.99999, $matchedF28, 'Future non-causal dispatch logged after battle must never match.');
        } finally {
            Date::setTestNow();
            if ($planetReportId !== null) {
                BattleReport::where('id', $planetReportId)->delete();
            }
            if ($moonReportId !== null) {
                BattleReport::where('id', $moonReportId)->delete();
            }
            foreach (glob($tmpDir . '/*') ?: [] as $leftover) {
                @unlink($leftover);
            }
            @rmdir($tmpDir);
        }
    }

    public function test_lot1_storage_level_cap_unlocks_late_game_stores(): void
    {
        $this->assertSame(11, BotAiFfiService::getStorageLevelCap(10.0));
        $this->assertSame(14, BotAiFfiService::getStorageLevelCap(20.0));
        $this->assertSame(18, BotAiFfiService::getStorageLevelCap(28.0));
        $this->assertSame(22, BotAiFfiService::getStorageLevelCap(38.0));
        $this->assertSame(26, BotAiFfiService::getStorageLevelCap(46.0));

        $service = resolve(BotAiFfiService::class);
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 44, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('crystal_mine')->id, 38, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('deuterium_synthesizer')->id, 38, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_store')->id, 15, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('crystal_store')->id, 15, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('deuterium_store')->id, 15, true);
        Planet::where('id', $planet->getPlanetId())->update([
            'field_max' => 280,
            'metal' => 120000000,
            'crystal' => 120000000,
            'deuterium' => 50000000,
        ]);
        $planet->reloadPlanet();
        $planet->updateResourceStorageStats(true);
        $planet->updateResourceProductionStats(true);

        BotAiFfiService::clearCache();
        $context = new BotContext(
            botId: $this->currentUserId,
            botName: 'bot_late_storage',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_MINER,
            playerService: $playerService,
            planetService: $planet,
            researches: [],
            characterClass: 0,
            subType: BotTurnService::SUBTYPE_BALANCED,
        );

        $signals = $service->computeActionSignals($context);
        $this->assertSame(1.0, $signals['legal'][5], 'Late-game planet (econLvl=40) must allow upgrading metal_store beyond lvl 15.');
        $this->assertSame(1.0, $signals['legal'][6], 'Late-game planet (econLvl=40) must allow upgrading crystal_store beyond lvl 15.');
    }

    public function test_fusion_throttling_redundant_sat_scrapping_solar_demolition_and_ai_headroom(): void
    {
        $botTurnService = resolve(BotTurnService::class);
        $ffiService = resolve(BotAiFfiService::class);
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        // High Energy Tech (18) + Fusion 18 vastly overproduces energy vs modest mines -> should:
        // 1) Throttle fusion_plant_percent far below 100% (saving deut) while keeping energy >= 0
        // 2) Auto-scrap all 40 redundant solar satellites (35% return: +28k crystal, +7k deut, 0 DM)
        // 3) Keep mines legal in BotAiFfiService via potential Fusion reserve while blocking solar_plant & solar_satellite
        // 4) Proactively queue solar_plant demolition (even with fusion throttled!)
        $playerService->setResearchLevel('energy_technology', 18, true);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 20, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('crystal_mine')->id, 18, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('deuterium_synthesizer')->id, 16, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('solar_plant')->id, 15, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('fusion_plant')->id, 18, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_store')->id, 10, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('crystal_store')->id, 10, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('deuterium_store')->id, 10, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('shipyard')->id, 4, true);

        Planet::where('id', $planet->getPlanetId())->update([
            'field_max' => 240,
            'metal' => 500000,
            'crystal' => 300000,
            'deuterium' => 200000,
            'solar_satellite' => 40,
            'fusion_plant_percent' => 10,
        ]);
        $planet->reloadPlanet();
        $planet->updateResourceStorageStats(true);
        $planet->updateResourceProductionStats(true);

        $deutProdBefore = $planet->getDeuteriumProductionPerHour();
        $crystalBefore = $planet->crystal()->get();
        $deutBefore = $planet->deuterium()->get();
        $dmBefore = $playerService->getDarkMatter();

        $botTurnService->managePlanetEnergyAndPower($playerService, $planet);
        $planet->reloadPlanet();

        // 1. Redundant solar satellites must be scrapped (35% of 40 * 2000 C = 28,000 C, 35% of 40 * 500 D = 7,000 D, 0 DM)
        $this->assertSame(0, $planet->getObjectAmount('solar_satellite'), 'All 40 redundant satellites must be auto-scrapped.');
        $this->assertSame($dmBefore, $playerService->getDarkMatter(), 'Auto-scrapping satellites must spend 0 Dark Matter.');
        $this->assertGreaterThanOrEqual($crystalBefore + 28000, $planet->crystal()->get(), 'Scrap Merchant must return 35% crystal.');
        $this->assertGreaterThanOrEqual($deutBefore + 7000, $planet->deuterium()->get(), 'Scrap Merchant must return 35% deuterium.');

        // 2. Fusion reactor must be throttled below 100%, saving deuterium while maintaining positive energy
        $throttledPct = $planet->getBuildingPercent('fusion_plant');
        $this->assertLessThan(10, $throttledPct, 'Overproducing Fusion reactor must be throttled below 100%.');
        $this->assertGreaterThanOrEqual(0, $planet->energy()->get(), 'Energy balance must stay non-negative after throttling.');
        $this->assertGreaterThan($deutProdBefore, $planet->getDeuteriumProductionPerHour(), 'Throttling Fusion must increase net deuterium/h.');

        // 3. BotAiFfiService must see potential Fusion reserve: mines stay legal, solar_plant & solar_satellite stay blocked
        BotAiFfiService::clearCache();
        $context = new BotContext(
            botId: $this->currentUserId,
            botName: 'bot_fusion_opt',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_MINER,
            playerService: $playerService,
            planetService: $planet,
            researches: ['energy_technology' => 18],
            characterClass: 0,
            subType: BotTurnService::SUBTYPE_BALANCED,
        );
        $signals = $ffiService->computeActionSignals($context);
        $this->assertSame(1.0, $signals['legal'][0], 'metal_mine must remain legal when throttled Fusion has reserve.');
        $this->assertSame(0.0, $signals['legal'][3], 'solar_plant must be blocked once Fusion dominates.');
        $this->assertSame(0.0, $signals['legal'][39], 'solar_satellite must be blocked once Fusion dominates.');

        // 4. Proactive solar_plant demolition must trigger even with Fusion throttled and plenty of free fields
        $botTurnService->manageFullPlanetFields($playerService, $planet, null, false);
        $queue = resolve(BuildingQueueService::class)->retrieveQueue($planet);
        $this->assertGreaterThan(0, $queue->count(), 'Obsolete solar_plant demolition must be queued proactively.');
        $this->assertSame('solar_plant', $queue->queue[0]->object->machine_name);
        $this->assertSame(14, $queue->queue[0]->level_target, 'Queued solar_plant action must be a demolition (15 -> 14).');

        // 5. Instant Fusion ramp-up when energy dips negative (e.g. after mines grow)
        $fusionObj = ObjectService::getObjectByMachineName('fusion_plant');
        $planet->setBuildingPercent($fusionObj->id, 0, true);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('solar_plant')->id, 0, true);
        $planet->updateResourceProductionStats(true);
        $this->assertLessThan(0, $planet->energy()->get(), 'Precondition: planet with Fusion 0% and Solar 0 must be negative energy.');

        $botTurnService->managePlanetEnergyAndPower($playerService, $planet);
        $planet->reloadPlanet();
        $this->assertGreaterThan(0, $planet->getBuildingPercent('fusion_plant'), 'Fusion % must instantly ramp up on energy deficit.');
        $this->assertGreaterThanOrEqual(0, $planet->energy()->get(), 'Energy must be restored to >= 0 after Fusion ramp-up.');
    }

    public function test_collector_auto_builds_crawlers_and_overloads_to_150_percent(): void
    {
        $botTurnService = resolve(BotTurnService::class);
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $user = $playerService->getUser();
        $user->character_class = 1; // Collector
        $user->save();

        $playerService->setResearchLevel('energy_technology', 18, false);
        $playerService->setResearchLevel('combustion_drive', 6, false);
        $playerService->setResearchLevel('armor_technology', 6, false);
        $playerService->setResearchLevel('laser_technology', 6, true);

        $planet = $playerService->planets->current();
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 25, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('crystal_mine')->id, 22, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('deuterium_synthesizer')->id, 20, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('fusion_plant')->id, 20, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('shipyard')->id, 8, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_store')->id, 12, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('crystal_store')->id, 12, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('deuterium_store')->id, 12, true);

        Planet::where('id', $planet->getPlanetId())->update([
            'metal' => 5_000_000,
            'crystal' => 5_000_000,
            'deuterium' => 2_000_000,
            'crawler' => 0,
            'crawler_percent' => 10,
            'fusion_plant_percent' => 2, // Throttled to 20% — potential reserve must still unlock crawlers!
        ]);
        $planet->reloadPlanet();
        $planet->updateResourceStorageStats(true);
        $planet->updateResourceProductionStats(true);

        // 1. Respects $shouldSaveResources = true (does not spend savings)
        $this->assertFalse($botTurnService->ensureOptimalCrawlers($playerService, $planet, true));

        // 2. Queues crawlers when not saving (up to 500 per batch, capped at maxUseful = (25+22+20)*8 = 536)
        $this->assertTrue($botTurnService->ensureOptimalCrawlers($playerService, $planet, false));
        $unitQueue = resolve(UnitQueueService::class)->retrieveQueueItems($planet);
        $this->assertCount(1, $unitQueue);
        $firstItem = $unitQueue->first();
        $this->assertNotNull($firstItem);
        $crawlerObj = ObjectService::getObjectByMachineName('crawler');
        $this->assertSame($crawlerObj->id, (int) $firstItem->object_id);
        $queuedAmt = (int) $firstItem->object_amount;
        $this->assertGreaterThanOrEqual(300, $queuedAmt, 'Must queue crawlers up to exact 150%-overload energy headroom.');
        $this->assertLessThanOrEqual(500, $queuedAmt);

        // 3. Does not stack a duplicate crawler batch while one is already queued
        $this->assertFalse($botTurnService->ensureOptimalCrawlers($playerService, $planet, false));

        // 4. Once crawlers arrive on planet, managePlanetEnergyAndPower() ramps Fusion as needed and sets crawler_percent = 15 (150%)!
        Planet::where('id', $planet->getPlanetId())->update(['crawler' => $queuedAmt, 'crawler_percent' => 10]);
        $planet->reloadPlanet();
        $planet->updateResourceProductionStats(true);

        $botTurnService->managePlanetEnergyAndPower($playerService, $planet);
        $planet->reloadPlanet();
        $this->assertSame(15, $planet->getBuildingPercent('crawler'), 'Collector crawlers must automatically overload to 150%.');
        $this->assertGreaterThanOrEqual(0, $planet->energy()->get(), 'Energy must stay non-negative after 150% crawler overload.');
    }

    public function test_field_deadlock_krypton_pattern_forces_storage_demolition_and_reserves_nano_fields(): void
    {
        $botTurnService = resolve(BotTurnService::class);
        $ffiService = resolve(BotAiFfiService::class);
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $playerService->setResearchLevel('energy_technology', 12, false);
        $playerService->setResearchLevel('computer_technology', 12, true);

        $planet = $playerService->planets->current();
        // Exact Krypton_Unit_23 deadlock: 162/163 fields (1 free), Nan=0, Ship=0, Sol=27, Fus=0, Stor=17/11/8, 100% full
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 32, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('crystal_mine')->id, 27, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('deuterium_synthesizer')->id, 16, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('solar_plant')->id, 27, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('robot_factory')->id, 12, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('research_lab')->id, 12, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_store')->id, 17, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('crystal_store')->id, 11, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('deuterium_store')->id, 8, true);

        Planet::where('id', $planet->getPlanetId())->update([
            'field_max' => 163,
            'metal' => 372_785_000,
            'crystal' => 9_820_000,
            'deuterium' => 1_590_000,
        ]);
        $planet->reloadPlanet();
        $planet->updateResourceStorageStats(true);
        $planet->updateResourceProductionStats(true);

        // 1. Admin Autopilot mode (allowDmFieldItems=false) must NOT force-demolish full storages
        $botTurnService->manageFullPlanetFields($playerService, $planet, null, false);
        $this->assertSame(0, resolve(BuildingQueueService::class)->retrieveQueue($planet)->count());

        // 2. Autonomous bot mode (allowDmFieldItems=true) MUST force-demolish metal_store 17 -> 16 even at 100% fill
        $botTurnService->manageFullPlanetFields($playerService, $planet, null, true);
        $queue = resolve(BuildingQueueService::class)->retrieveQueue($planet);
        $this->assertSame(1, $queue->count(), 'Hard deadlock at 1 free field + Nan=0 must force-downgrade overbuilt storage.');
        $this->assertSame('metal_store', $queue->queue[0]->object->machine_name);
        $this->assertSame(16, $queue->queue[0]->level_target);

        // 3. Once a field is freed (161/163, 2 free) with Nan=0, preventive guard blocks mines/storages and keeps nano_factory legal
        resolve(BuildingQueueService::class)->cancel($planet, $queue->queue[0]->id, $queue->queue[0]->object->id);
        BuildingQueueService::clearCache($planet->getPlanetId());
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_store')->id, 16, true);
        $planet->reloadPlanet();
        BotAiFfiService::clearCache();

        $context = new BotContext(
            botId: $this->currentUserId,
            botName: 'Krypton_Unit_23',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_SCIENTIST,
            playerService: $playerService,
            planetService: $planet,
            researches: ['energy_technology' => 12, 'computer_technology' => 12],
            characterClass: 3,
            subType: BotTurnService::SUBTYPE_DEFENSIVE,
        );
        $signals = $ffiService->computeActionSignals($context);
        $this->assertSame(1.0, $signals['legal'][11], 'nano_factory must be legal once field is freed.');
        $this->assertSame(0.0, $signals['legal'][0], 'metal_mine must be blocked when <=4 fields remain without Nanites.');
        $this->assertSame(0.0, $signals['legal'][5], 'metal_store must be blocked when <=4 fields remain without Nanites.');
    }

    public function test_terraformer_energy_max_fusion_rampup_and_solar_satellites_rescue(): void
    {
        $botTurnService = resolve(BotTurnService::class);
        $ffiService = resolve(BotAiFfiService::class);
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $playerService->setResearchLevel('energy_technology', 18, false);
        $playerService->setResearchLevel('computer_technology', 12, true);

        $planet = $playerService->planets->current();
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_mine')->id, 25, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('crystal_mine')->id, 22, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('deuterium_synthesizer')->id, 20, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('fusion_plant')->id, 18, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('robot_factory')->id, 10, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('nano_factory')->id, 2, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('shipyard')->id, 6, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('research_lab')->id, 10, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('metal_store')->id, 15, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('crystal_store')->id, 15, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('deuterium_store')->id, 15, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('terraformer')->id, 4, true);

        // Total buildings = 25+22+20+18+10+2+6+10+15+15+15+4 = 162. With Terra=4 (+22 fields), field_max=141 -> max=163 (free=1)
        Planet::where('id', $planet->getPlanetId())->update([
            'field_max' => 141,
            'temp_max' => 40,
            'metal' => 50_000_000,
            'crystal' => 50_000_000,
            'deuterium' => 50_000_000,
            'fusion_plant_percent' => 1, // Throttled to 10%: current energy_max < T5 (16k), but Fusion@100% covers it!
        ]);
        $planet->reloadPlanet();
        $planet->updateResourceStorageStats(true);
        $planet->updateResourceProductionStats(true);

        // 1. Terraformer 5 (needs 16,000 total energy_max) must be LEGAL when throttled Fusion@100% covers it
        BotAiFfiService::clearCache();
        $context = new BotContext(
            botId: $this->currentUserId,
            botName: 'TerraBot',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_MINER,
            playerService: $playerService,
            planetService: $planet,
            researches: ['energy_technology' => 18, 'computer_technology' => 12],
            characterClass: 1,
            subType: BotTurnService::SUBTYPE_BALANCED,
        );
        $signals = $ffiService->computeActionSignals($context);
        $this->assertSame(1.0, $signals['legal'][12], 'Terraformer must check total energyProduction + throttled Fusion reserve.');

        // 2. Variant B: When next Terraformer genuinely exceeds Fusion@100% (T7 needs 64k, Fusion 10 @100% ~12k),
        //    manageFullPlanetFields must queue solar_satellite batch, and Scrap Merchant must NOT scrap them.
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('fusion_plant')->id, 10, false);
        $planet->setObjectLevel(ObjectService::getObjectByMachineName('terraformer')->id, 6, true);
        // Total buildings = 156, Terra=6 (+33 fields) -> field_max=124 => max=157 (free=1)
        Planet::where('id', $planet->getPlanetId())->update([
            'field_max' => 124,
            'fusion_plant_percent' => 10,
        ]);
        $planet->reloadPlanet();
        $planet->updateResourceProductionStats(true);

        $botTurnService->manageFullPlanetFields($playerService, $planet, null, false);
        $unitQueue = resolve(UnitQueueService::class)->retrieveQueueItems($planet);
        $this->assertCount(1, $unitQueue, 'Energy-blocked Terraformer must queue missing solar_satellites.');
        $satObj = ObjectService::getObjectByMachineName('solar_satellite');
        $firstUnit = $unitQueue->first();
        $this->assertNotNull($firstUnit);
        $this->assertSame($satObj->id, (int) $firstUnit->object_id);
        $this->assertGreaterThan(100, (int) $firstUnit->object_amount);

        // Verify Scrap Merchant preserves satellites needed for next Terraformer
        Planet::where('id', $planet->getPlanetId())->update(['solar_satellite' => 2500]);
        $planet->reloadPlanet();
        $planet->updateResourceProductionStats(true);
        $botTurnService->managePlanetEnergyAndPower($playerService, $planet);
        $planet->reloadPlanet();
        $this->assertSame(2500, $planet->getObjectAmount('solar_satellite'), 'Satellites required for Terraformer must not be scrapped.');

        // 3. Variant D: Energy Tech < 12 with <= 3 free fields triggers priority energy_technology rescue research
        $playerService->setResearchLevel('energy_technology', 11, true);
        $botTurnService->manageFullPlanetFields($playerService, $planet, null, false);
        $resQueue = resolve(ResearchQueueService::class)->retrieveQueueItemsForPlayer($playerService);
        $this->assertCount(1, $resQueue, 'Tight planet with Energy Tech < 12 must auto-queue energy_technology.');
        $firstRes = $resQueue->first();
        $this->assertNotNull($firstRes);
        $this->assertSame(ObjectService::getObjectByMachineName('energy_technology')->id, (int) $firstRes->object_id);
    }
}

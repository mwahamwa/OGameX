<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Modules\Bots\Services\BotAction;
use Modules\Bots\Services\BotAiFfiService;
use Modules\Bots\Services\BotContext;
use Modules\Bots\Services\BotOrionService;
use Modules\Bots\Services\BotTurnService;
use Modules\Bots\Services\DynamicDecisionEngine;
use Modules\ProjectOrion\Models\OrionAnomaly;
use Modules\ProjectOrion\Models\OrionControlBuilding;
use Modules\ProjectOrion\Services\ControlCenterService;
use Modules\ProjectOrion\Services\LithiumService;
use Modules\ProjectOrion\Services\OrionAnomalyService;
use Modules\ProjectOrion\Services\OrionGroupService;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Models\UserTech;
use OGame\Services\AllianceService;
use OGame\Services\BuildingQueueService;
use Tests\IsolatedAccountTestCase;

class BotOrionServiceTest extends IsolatedAccountTestCase
{
    public function test_ias_respects_save_resources_free_fields_and_profile_cap(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        // Unlock prerequisites + provide ample energy & resources
        $player->setResearchLevel('astrophysics', 5);
        $player->setResearchLevel('combustion_drive', 3);
        $this->planetService->setObjectLevel(21, 5); // shipyard
        $this->planetService->setObjectLevel(1, 6);  // metal_mine
        $this->planetService->setObjectLevel(2, 6);  // crystal_mine
        $this->planetService->setObjectLevel(3, 6);  // deuterium_synthesizer
        $this->planetService->setObjectLevel(4, 10); // solar_plant
        $this->planetService->addResources(new Resources(50000, 50000, 20000, 0), true);
        $this->planetService->update();

        $service = app(BotOrionService::class);
        $queueService = app(BuildingQueueService::class);
        $turnActions = 0;

        // 1. Must NOT queue IAS while AI is saving resources
        $service->processPlanetOrion(
            $player,
            $this->planetService,
            BotTurnService::PROFILE_SCIENTIST,
            true,
            null,
            $turnActions,
            10,
            microtime(true) + 10.0
        );
        $this->assertSame(0, $turnActions);
        $this->assertTrue($queueService->retrieveQueueItems($this->planetService)->isEmpty());

        // 2. Must NOT queue IAS when planet has < MIN_FREE_FIELDS_FOR_IAS free fields
        $planetModel = $this->planetService->getPlanet();
        $origFieldMax = $planetModel->field_max;
        $planetModel->field_max = $this->planetService->getBuildingCount() + 5;
        $planetModel->save();
        $this->planetService->reloadPlanet();

        $service->processPlanetOrion(
            $player,
            $this->planetService,
            BotTurnService::PROFILE_SCIENTIST,
            false,
            null,
            $turnActions,
            10,
            microtime(true) + 10.0
        );
        $this->assertSame(0, $turnActions);
        $this->assertTrue($queueService->retrieveQueueItems($this->planetService)->isEmpty());

        // 3. Restore fields -> IAS Lv.1 queues cleanly via official BuildingQueueService
        $planetModel->field_max = max($origFieldMax, $this->planetService->getBuildingCount() + 50);
        $planetModel->save();
        $this->planetService->reloadPlanet();

        $service->processPlanetOrion(
            $player,
            $this->planetService,
            BotTurnService::PROFILE_SCIENTIST,
            false,
            null,
            $turnActions,
            10,
            microtime(true) + 10.0
        );
        $this->assertSame(1, $turnActions);
        BuildingQueueService::clearCache($this->planetService->getPlanetId());
        $items = $queueService->retrieveQueueItems($this->planetService);
        $this->assertCount(1, $items);
        $this->assertSame(BotOrionService::IAS_OBJECT_ID, $items->first()?->object_id);

        // 4. Profile caps: SCIENTIFIQUE > RAIDEUR > MINEUR at mid-game mines
        $this->planetService->setObjectLevel(1, 24);
        $this->planetService->setObjectLevel(2, 24);
        $this->planetService->setObjectLevel(3, 24);
        $sciCap = $service->getTargetIasLevelForPlanet($this->planetService, BotTurnService::PROFILE_SCIENTIST);
        $raidCap = $service->getTargetIasLevelForPlanet($this->planetService, BotTurnService::PROFILE_RAIDER);
        $minerCap = $service->getTargetIasLevelForPlanet($this->planetService, BotTurnService::PROFILE_MINER);
        $this->assertGreaterThan($raidCap, $sciCap);
        $this->assertGreaterThan($minerCap, $raidCap);
    }

    public function test_lithium_converter_activates_on_surplus_and_pauses_on_save_resources(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        $this->planetService->setObjectLevel(BotOrionService::IAS_OBJECT_ID, 2);
        // Push metal to ~78% of storage cap (default 10,000): active when not saving, pauses below 85% overflow when saving
        $this->planetService->addResources(new Resources(7800, 1000, 500, 0), true);
        $this->planetService->reloadPlanet();

        $service = app(BotOrionService::class);
        $lithiumService = app(LithiumService::class);
        $turnActions = 0;

        // Surplus metal -> activates converter on metal @ 100%
        $service->processPlanetOrion(
            $player,
            $this->planetService,
            BotTurnService::PROFILE_MINER,
            false,
            null,
            $turnActions,
            10,
            microtime(true) + 10.0
        );

        LithiumService::clearCache();
        $conv = $lithiumService->getPlanetConverter($this->planetService->getPlanetId());
        $this->assertNotNull($conv);
        $this->assertSame('metal', $conv->conversion_resource);
        $this->assertSame(100, (int) $conv->conversion_rate_percent);

        // Saving resources -> immediately pauses converter so stockpiles aren't drained
        $service->processPlanetOrion(
            $player,
            $this->planetService,
            BotTurnService::PROFILE_MINER,
            true,
            null,
            $turnActions,
            10,
            microtime(true) + 10.0
        );

        LithiumService::clearCache();
        $paused = $lithiumService->getPlanetConverter($this->planetService->getPlanetId());
        $this->assertNotNull($paused);
        $this->assertNull($paused->conversion_resource);
        $this->assertSame(0, (int) $paused->conversion_rate_percent);
    }

    public function test_control_center_upgrade_respects_save_guard_and_budget(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        $this->planetService->setObjectLevel(BotOrionService::IAS_OBJECT_ID, 2);
        $this->planetService->setObjectLevel(22, 10); // metal_store
        $this->planetService->setObjectLevel(23, 10); // crystal_store
        $this->planetService->setObjectLevel(24, 10); // deuterium_store
        $this->planetService->addResources(new Resources(500000, 500000, 500000, 0), true);
        $this->planetService->reloadPlanet();

        $service = app(BotOrionService::class);
        $turnActions = 0;

        // 1. Blocked while empire is saving resources
        $service->processEmpireOrion(
            $player,
            BotTurnService::PROFILE_SCIENTIST,
            BotTurnService::SUBTYPE_BALANCED,
            true,
            null,
            $turnActions,
            10,
            microtime(true) + 10.0
        );
        $this->assertSame(0, OrionControlBuilding::where('user_id', $player->getId())->count());

        // 2. Starts highest-ROI unlocked Control Center research when not saving
        ControlCenterService::clearCache();
        $service->processEmpireOrion(
            $player,
            BotTurnService::PROFILE_SCIENTIST,
            BotTurnService::SUBTYPE_BALANCED,
            false,
            null,
            $turnActions,
            10,
            microtime(true) + 10.0
        );
        $this->assertGreaterThanOrEqual(1, $turnActions);

        $started = OrionControlBuilding::where('user_id', $player->getId())
            ->where(function ($q): void {
                $q->where('level', '>=', 1)->orWhereNotNull('upgrade_ends_at');
            })
            ->first();
        $this->assertNotNull($started);
        $this->assertContains($started->building_key, ['scanner_range_enhancer', 'tactical_coordination_hub']);
    }

    public function test_orion_anomaly_full_lifecycle_scan_wave_claim_and_cooldown(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        $now = Date::parse('2026-12-13 14:00:00');
        $this->travelTo($now);
        Cache::forget("bot_orion_scan_cd:{$player->getId()}");

        $this->planetService->setObjectLevel(BotOrionService::IAS_OBJECT_ID, 2);
        $this->planetService->addUnit('cruiser', 60);
        $this->planetService->addUnit('destroyer', 20);
        $this->planetService->save();
        app(LithiumService::class)->creditLithium($player->getId(), 5000.0);

        $service = app(BotOrionService::class);
        $turnActions = 0;

        // Turn 1: Scans a safe PvE combat anomaly & sets Valkey cooldown
        $service->processEmpireOrion(
            $player,
            BotTurnService::PROFILE_RAIDER,
            BotTurnService::SUBTYPE_BALANCED,
            true,
            null,
            $turnActions,
            10,
            microtime(true) + 10.0
        );

        $anomaly = OrionAnomaly::where('user_id', $player->getId())->first();
        $this->assertNotNull($anomaly);
        $this->assertSame(OrionAnomaly::STATUS_DISCOVERED, $anomaly->status);
        $this->assertTrue(Cache::has("bot_orion_scan_cd:{$player->getId()}"));

        // Turn 2: Launches Wave 1 safely committing <= 50% of planet ships
        $cruisersBefore = $this->planetService->getObjectAmount('cruiser');
        $destroyersBefore = $this->planetService->getObjectAmount('destroyer');

        $service->processEmpireOrion(
            $player,
            BotTurnService::PROFILE_RAIDER,
            BotTurnService::SUBTYPE_BALANCED,
            true,
            null,
            $turnActions,
            10,
            microtime(true) + 10.0
        );

        $anomaly->refresh();
        $this->planetService->reloadPlanet();
        $this->assertSame(OrionAnomaly::STATUS_IN_PROGRESS, $anomaly->status);
        $this->assertNotNull($anomaly->wave_resolves_at);
        $this->assertGreaterThanOrEqual((int) floor($cruisersBefore * 0.5), $this->planetService->getObjectAmount('cruiser'));
        $this->assertGreaterThanOrEqual((int) floor($destroyersBefore * 0.5), $this->planetService->getObjectAmount('destroyer'));

        // Advance past wave resolution & claim rewards cleanly (zero Dark Matter spent)
        $this->travelTo($now->copy()->addMinutes(5));
        $dmBefore = $player->getDarkMatter();
        $metalBefore = $this->planetService->metal()->get();

        $service->processEmpireOrion(
            $player,
            BotTurnService::PROFILE_RAIDER,
            BotTurnService::SUBTYPE_BALANCED,
            true,
            null,
            $turnActions,
            10,
            microtime(true) + 10.0
        );

        $anomaly->refresh();
        $this->planetService->reloadPlanet();
        $player->getUser()->refresh();

        $this->assertSame(OrionAnomaly::STATUS_CLAIMED, $anomaly->status);
        $this->assertGreaterThan($metalBefore, $this->planetService->metal()->get());
        $this->assertGreaterThanOrEqual($dmBefore, $player->getDarkMatter());

        // Turn 4: Cooldown still active -> must NOT immediately scan a second anomaly
        $service->processEmpireOrion(
            $player,
            BotTurnService::PROFILE_RAIDER,
            BotTurnService::SUBTYPE_BALANCED,
            true,
            null,
            $turnActions,
            10,
            microtime(true) + 10.0
        );
        $this->assertSame(1, OrionAnomaly::where('user_id', $player->getId())->count());
        OrionAnomalyService::clearCache();
    }

    public function test_disabled_config_flag_is_clean_noop(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        config(['bots.orion_enabled' => false]);
        $service = app(BotOrionService::class);
        $this->assertFalse($service->isEnabled());

        $turnActions = 0;
        $service->processPlanetOrion(
            $player,
            $this->planetService,
            BotTurnService::PROFILE_SCIENTIST,
            false,
            null,
            $turnActions,
            10,
            microtime(true) + 10.0
        );
        $service->processEmpireOrion(
            $player,
            BotTurnService::PROFILE_SCIENTIST,
            BotTurnService::SUBTYPE_BALANCED,
            false,
            null,
            $turnActions,
            10,
            microtime(true) + 10.0
        );
        $this->assertSame(0, $turnActions);
    }

    public function test_passive_save_resources_does_not_burn_turn_actions_and_starve_other_planets_or_orion(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        $user = User::findOrFail($player->getId());
        $user->is_bot = true;
        $user->bot_profile = BotTurnService::PROFILE_SCIENTIST;
        $user->bot_sub_type = BotTurnService::SUBTYPE_BALANCED;
        $user->save();

        // Use the second colony alongside the homeworld
        $colony = $this->secondPlanetService;
        $this->assertNotNull($colony);
        $player->setResearchLevel('astrophysics', 5);
        $player->setResearchLevel('combustion_drive', 3);

        // Homeworld: saturated (1 free field), cannot build IAS; will return save_resources
        $this->planetService->setObjectLevel(1, 20);
        $this->planetService->setObjectLevel(4, 20);
        $this->planetService->getPlanet()->field_max = $this->planetService->getBuildingCount() + 1;
        $this->planetService->getPlanet()->save();

        // Colony: wealthy world with ample free fields & prerequisites eligible for Orion IAS
        $colony->setObjectLevel(21, 5); // shipyard
        $colony->setObjectLevel(1, 10); // metal_mine
        $colony->setObjectLevel(2, 10); // crystal_mine
        $colony->setObjectLevel(3, 10); // deuterium_synthesizer
        $colony->setObjectLevel(4, 15); // solar_plant
        $colony->addResources(new Resources(500_000, 500_000, 200_000, 0), true);
        $colony->update();

        // Stub DynamicDecisionEngine so EVERY planet chooses passive strategic:save_resources
        $stubEngine = new class () extends DynamicDecisionEngine {
            public function __construct()
            {
            }

            public function evaluateRankedActions(BotContext $context): array
            {
                return [
                    new BotAction(
                        type: 'strategic',
                        target: 'save_resources',
                        targetLevel: 0,
                        score: 500.0,
                        payload: ['source' => BotAiFfiService::DECISION_SOURCE_PREFIX . '_test']
                    ),
                ];
            }
        };
        $this->app->instance(DynamicDecisionEngine::class, $stubEngine);

        // Tight Prod-like action budget (1 action/turn): passive save_resources on planet #1 must NOT consume it!
        config([
            'bots.ai_mode' => 'off',
            'bots.max_actions_per_turn' => 1,
            'bots.max_turn_seconds' => 10.0,
            'bots.trajectory_log_enabled' => false,
            'bots.orion_enabled' => true,
        ]);

        /** @var BotTurnService $turnService */
        $turnService = app(BotTurnService::class);
        $turnService->processBotTurn($player->getId(), null, true);

        BuildingQueueService::clearCache($colony->getPlanetId());
        $colonyQueue = app(BuildingQueueService::class)->retrieveQueue($colony);
        $queuedTargets = array_map(static fn ($item) => $item->object->machine_name, $colonyQueue->queue);
        $colony->reloadPlanet();

        $this->assertTrue(
            in_array('interstellar_anomaly_scanner', $queuedTargets, true)
                || $colony->getObjectLevel('interstellar_anomaly_scanner') >= 1,
            'Passive save_resources must not burn $turnActions and starve Project Orion IAS on wealthy colonies'
        );
    }

    public function test_stale_in_progress_and_completed_anomalies_expire_cleanly_without_locking_groups(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        $this->planetService->setObjectLevel(BotOrionService::IAS_OBJECT_ID, 5);
        $this->planetService->setObjectLevel(34, 2); // alliance_depot

        /** @var OrionGroupService $groupService */
        $groupService = app(OrionGroupService::class);
        /** @var OrionAnomalyService $anomalyService */
        $anomalyService = app(OrionAnomalyService::class);

        $group = $groupService->createGroup($player, $this->planetService, 'Expiry Test Squad');

        $staleInProgress = OrionAnomaly::create([
            'user_id' => $player->getId(),
            'group_id' => $group->id,
            'galaxy' => 1,
            'system' => 1,
            'position' => 5,
            'level' => 5,
            'mode' => OrionAnomaly::MODE_PVE,
            'mission_archetype' => 'pirate_skirmish',
            'total_waves' => 3,
            'current_wave' => 3,
            'status' => OrionAnomaly::STATUS_IN_PROGRESS,
            'waves_payload' => [],
            'rewards_payload' => [],
            'scan_lithium_cost' => 100,
            'claim_lithium_cost' => 50,
            'wave_resolves_at' => null,
            'expires_at' => Date::now()->subMinutes(10),
        ]);

        $staleCompleted = OrionAnomaly::create([
            'user_id' => $player->getId(),
            'group_id' => $group->id,
            'galaxy' => 1,
            'system' => 1,
            'position' => 6,
            'level' => 5,
            'mode' => OrionAnomaly::MODE_PVE,
            'mission_archetype' => 'pirate_skirmish',
            'total_waves' => 2,
            'current_wave' => 2,
            'status' => OrionAnomaly::STATUS_COMPLETED,
            'waves_payload' => [],
            'rewards_payload' => [],
            'scan_lithium_cost' => 100,
            'claim_lithium_cost' => 50,
            'wave_resolves_at' => null,
            'expires_at' => Date::now()->subMinutes(10),
        ]);

        $activeWave = OrionAnomaly::create([
            'user_id' => $player->getId(),
            'group_id' => null,
            'galaxy' => 1,
            'system' => 1,
            'position' => 7,
            'level' => 5,
            'mode' => OrionAnomaly::MODE_PVE,
            'mission_archetype' => 'pirate_skirmish',
            'total_waves' => 2,
            'current_wave' => 1,
            'status' => OrionAnomaly::STATUS_IN_PROGRESS,
            'waves_payload' => [],
            'rewards_payload' => [],
            'scan_lithium_cost' => 100,
            'claim_lithium_cost' => 50,
            'wave_resolves_at' => Date::now()->addMinutes(5),
            'expires_at' => Date::now()->subMinutes(1),
        ]);

        // Idle/expired group anomaly must NOT deadlock group management
        $groupService->leaveOrDisbandGroup($player);
        $this->assertNull($groupService->getActiveGroupForUser($player->getId()));

        // Global sweep expires stale idle in_progress and completed anomalies, while leaving active in-flight waves alone
        $anomalyService->resolveAllDueWaves();
        $staleInProgress->refresh();
        $staleCompleted->refresh();
        $activeWave->refresh();

        $this->assertSame(OrionAnomaly::STATUS_EXPIRED, $staleInProgress->status);
        $this->assertSame(OrionAnomaly::STATUS_EXPIRED, $staleCompleted->status);
        $this->assertSame(OrionAnomaly::STATUS_IN_PROGRESS, $activeWave->status);
    }

    public function test_estimate_safe_anomaly_level_accounts_for_boss_wave_deathstar_and_margin(): void
    {
        $service = app(BotOrionService::class);

        // Mid-game fleet (200 cruisers + 100 battlecruisers -> 50% usable = 7,150 power; /2.2 = 3,250 safe power)
        // Must NOT over-scan into Lv>=8 Deathstar boss waves (power >= 12,860)!
        $this->planetService->addUnit('cruiser', 200);
        $this->planetService->addUnit('battlecruiser', 100);
        $this->planetService->reloadPlanet();

        $midLevel = $service->estimateSafeAnomalyLevel($this->planetService);
        $this->assertGreaterThanOrEqual(4, $midLevel);
        $this->assertLessThan(8, $midLevel, 'Mid-game fleet without Deathstar power must stay below Lv.8 boss Deathstar wave.');

        // Late-game capital fleet (+20 Deathstars -> 10 usable * 9,000 = 90,000 extra power -> /2.2 >= 44,000 safe power)
        $this->planetService->addUnit('deathstar', 20);
        $this->planetService->reloadPlanet();

        $lateLevel = $service->estimateSafeAnomalyLevel($this->planetService);
        $this->assertGreaterThanOrEqual(15, $lateLevel);
    }

    public function test_alliance_bot_joins_human_orion_group_commits_ships_and_never_steals_human_anomaly(): void
    {
        $botPlayer = $this->planetService->getPlayer();
        $this->assertNotNull($botPlayer);
        $botUser = $botPlayer->getUser();
        $botUser->is_bot = true;
        $botUser->save();

        // Human ally creates an alliance and an Orion Group
        $humanUser = User::factory()->create([
            'is_bot' => false,
            'username' => 'HumanAlly_' . uniqid(),
            'email' => 'human_ally_' . uniqid() . '@test.com',
        ]);
        UserTech::create(['user_id' => $humanUser->id]);
        $humanPlanetModel = Planet::factory()->create([
            'user_id' => $humanUser->id,
            'galaxy' => 9,
            'system' => 480,
            'planet' => 7,
            'interstellar_anomaly_scanner' => 4,
            'alliance_depot' => 3,
        ]);
        $humanUser->planet_current = $humanPlanetModel->id;
        $humanUser->save();

        $allianceService = app(AllianceService::class);
        $alliance = $allianceService->createAlliance(
            $humanUser->id,
            'OR' . substr(md5(uniqid('', true)), 0, 4),
            'OrionHumanAlly_' . substr(md5(uniqid('', true)), 0, 6)
        );
        $botUser->alliance_id = $alliance->id;
        $botUser->save();

        $playerFactory = app(PlayerServiceFactory::class);
        $playerFactory->clearInstances();
        $humanPlayer = $playerFactory->make($humanUser->id, true);
        $humanPlanet = $humanPlayer->planets->current();

        /** @var OrionGroupService $groupService */
        $groupService = app(OrionGroupService::class);
        $humanGroup = $groupService->createGroup($humanPlayer, $humanPlanet, 'Human Orion Squad');

        // Human owns a COMPLETED anomaly inside the group — bot must NEVER claim or abandon it!
        $humanAnomaly = OrionAnomaly::create([
            'user_id' => $humanUser->id,
            'group_id' => $humanGroup->id,
            'galaxy' => 1,
            'system' => 1,
            'position' => 9,
            'level' => 3,
            'mode' => OrionAnomaly::MODE_PVE,
            'mission_archetype' => 'pirate_skirmish',
            'total_waves' => 2,
            'current_wave' => 2,
            'status' => OrionAnomaly::STATUS_COMPLETED,
            'waves_payload' => [],
            'rewards_payload' => ['metal' => 100000, 'claim_expires_at' => Date::now()->addHour()->timestamp],
            'scan_lithium_cost' => 100,
            'claim_lithium_cost' => 50,
            'expires_at' => Date::now()->addHours(6),
        ]);

        // Equip bot with IAS + 100 cruisers + Lithium
        $this->planetService->setObjectLevel(BotOrionService::IAS_OBJECT_ID, 4);
        $this->planetService->addUnit('cruiser', 100);
        $this->planetService->reloadPlanet();
        app(LithiumService::class)->creditLithium($botUser->id, 5000.0);

        $playerFactory->clearInstances();
        $reloadedBot = $playerFactory->make($botUser->id, true);
        OrionGroupService::clearCache();
        ControlCenterService::clearCache();

        $turnActions = 0;
        app(BotOrionService::class)->processEmpireOrion(
            $reloadedBot,
            BotTurnService::PROFILE_RAIDER,
            BotTurnService::SUBTYPE_BALANCED,
            false,
            null,
            $turnActions,
            10,
            microtime(true) + 10.0
        );

        OrionGroupService::clearCache();
        $joinedGroup = $groupService->getActiveGroupForUser($botUser->id);
        $this->assertNotNull($joinedGroup, 'Bot in same alliance must join human-led Orion Group.');
        $this->assertSame($humanGroup->id, $joinedGroup->id);

        $botMember = $joinedGroup->members->firstWhere('user_id', $botUser->id);
        $this->assertNotNull($botMember);
        $this->assertSame(15, (int) ($botMember->committed_ships['cruiser'] ?? 0), 'Bot must stage conservative 15% cruiser detachment.');

        // Human's completed anomaly must remain untouched (bot never steals human rewards)
        $humanAnomaly->refresh();
        $this->assertSame(OrionAnomaly::STATUS_COMPLETED, $humanAnomaly->status);
    }
}

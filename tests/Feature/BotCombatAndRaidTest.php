<?php

namespace Tests\Feature;

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use Modules\Bots\Services\BotCombatService;
use Modules\Bots\Services\BotTurnService;
use OGame\Models\DebrisField;
use OGame\Models\Enums\PlanetType;
use OGame\Models\EspionageReport;
use OGame\Models\FleetMission;
use OGame\Models\Highscore;
use OGame\Models\Message;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Feature tests for Bot Combat, Target Scanning, Espionage, Raid Evaluation, and Debris Harvesting.
 */
class BotCombatAndRaidTest extends IsolatedAccountTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::lock('bot_run_execution_lock', 60)->forceRelease();
        Cache::lock("bot_turn_{$this->currentUserId}", 120)->forceRelease();

        // Mark the test account created by AccountTestCase as bot
        User::where('id', $this->currentUserId)->update(['is_bot' => true]);
    }

    protected function tearDown(): void
    {
        Cache::lock('bot_run_execution_lock', 60)->forceRelease();
        Cache::lock("bot_turn_{$this->currentUserId}", 120)->forceRelease();

        parent::tearDown();
    }

    /**
     * Test scanGalaxyForTargets finds foreign candidate planets and filters out vacation mode / self.
     */
    public function testScanGalaxyForTargets(): void
    {
        $foreignPlanet = $this->createForeignPlanet();
        $botCombatService = app(BotCombatService::class);

        $targets = $botCombatService->scanGalaxyForTargets($this->planetService, 15);

        $this->assertNotEmpty($targets);

        $targetCoords = array_map(fn ($t) => $t['coordinate']->asString(), $targets);
        $this->assertContains($foreignPlanet->getPlanetCoordinates()->asString(), $targetCoords);

        // Vacation mode target should be filtered out
        $foreignUser = $foreignPlanet->getPlayer()?->getUser();
        if ($foreignUser) {
            $foreignUser->vacation_mode = true;
            $foreignUser->save();

            $filteredTargets = $botCombatService->scanGalaxyForTargets($this->planetService, 15);
            $filteredCoords = array_map(fn ($t) => $t['coordinate']->asString(), $filteredTargets);
            $this->assertNotContains($foreignPlanet->getPlanetCoordinates()->asString(), $filteredCoords);

            $foreignUser->vacation_mode = false;
            $foreignUser->save();
        }
    }

    /**
     * Test admin targets are attackable by default, but excluded when bot_protect_admins is enabled.
     */
    public function testAdminTargetingRespectsBotProtectAdminsSetting(): void
    {
        $adminPlanet = $this->createForeignPlanet();
        $adminUser = $adminPlanet->getPlayer()?->getUser();
        $this->assertNotNull($adminUser);
        $adminUser->assignRole('admin');

        $botCombatService = app(BotCombatService::class);
        $settingsService = app(SettingsService::class);

        // 1. By default (bot_protect_admins = 0), admin can be targeted
        $settingsService->set('bot_protect_admins', 0);
        $targets = $botCombatService->scanGalaxyForTargets($this->planetService, 15);
        $targetCoords = array_map(fn ($t) => $t['coordinate']->asString(), $targets);
        $this->assertContains($adminPlanet->getPlanetCoordinates()->asString(), $targetCoords);

        // 2. When bot_protect_admins = 1, admin is protected and excluded
        $settingsService->set('bot_protect_admins', 1);
        $protectedTargets = $botCombatService->scanGalaxyForTargets($this->planetService, 15);
        $protectedCoords = array_map(fn ($t) => $t['coordinate']->asString(), $protectedTargets);
        $this->assertNotContains($adminPlanet->getPlanetCoordinates()->asString(), $protectedCoords);

        // Reset setting
        $settingsService->set('bot_protect_admins', 0);
    }

    /**
     * Test processEspionage dispatches espionage probes to candidate targets.
     */
    public function testProcessEspionageDispatchesProbes(): void
    {
        $foreignPlanet = $this->createForeignPlanet();
        $botCombatService = app(BotCombatService::class);

        // Add probes and deuterium to bot planet
        $this->planetAddUnit('espionage_probe', 5);
        $this->planetAddResources(new Resources(0, 0, 50000, 0));

        $targets = [
            [
                'coordinate' => $foreignPlanet->getPlanetCoordinates(),
                'user_id' => $foreignPlanet->getPlayer()?->getId() ?? 0,
                'username' => 'TargetUser',
                'is_inactive' => false,
                'distance' => 100,
            ]
        ];

        /** @var PlayerService $playerService */
        $playerService = app(PlayerService::class);
        $playerService->load($this->currentUserId);

        $botCombatService->processEspionage($this->planetService, $playerService, $targets);

        $mission = FleetMission::where('user_id', $this->currentUserId)
            ->where('mission_type', 6) // Espionage
            ->where('galaxy_to', $foreignPlanet->getPlanetCoordinates()->galaxy)
            ->where('system_to', $foreignPlanet->getPlanetCoordinates()->system)
            ->where('position_to', $foreignPlanet->getPlanetCoordinates()->position)
            ->first();

        $this->assertNotNull($mission, 'Espionage mission was not dispatched.');
        $this->assertGreaterThan(0, $mission->espionage_probe);
    }

    /**
     * Test evaluateRaidProfitability selects profitable targets and computes required cargo.
     */
    public function testEvaluateRaidProfitabilityAndLaunchAttack(): void
    {
        $foreignPlanet = $this->createForeignPlanet();
        $botCombatService = app(BotCombatService::class);

        // 1. Create a simulated Espionage Report with 200,000 metal and 100,000 crystal
        $report = new EspionageReport();
        $report->planet_galaxy = $foreignPlanet->getPlanetCoordinates()->galaxy;
        $report->planet_system = $foreignPlanet->getPlanetCoordinates()->system;
        $report->planet_position = $foreignPlanet->getPlanetCoordinates()->position;
        $report->planet_type = PlanetType::Planet->value;
        $report->planet_user_id = $foreignPlanet->getPlayer()?->getId() ?? 0;
        $report->player_info = [
            'player_id' => (string)($foreignPlanet->getPlayer()?->getId() ?? 0),
            'player_name' => 'TargetUser',
        ];
        $report->resources = ['metal' => 200000, 'crystal' => 100000, 'deuterium' => 50000];
        $report->ships = [];
        $report->defense = [];
        $report->buildings = [];
        $report->research = [];
        $report->save();

        $message = new Message();
        $message->user_id = $this->currentUserId;
        $message->key = 'espionage_report';
        $message->espionage_report_id = $report->id;
        $message->created_at = Date::now();
        $message->save();

        // 2. Add cargo ships and deuterium to bot planet
        $this->planetAddUnit('large_cargo', 10);
        $this->planetAddUnit('small_cargo', 20);
        $this->planetAddUnit('light_fighter', 5);
        $this->planetAddResources(new Resources(0, 0, 50000, 0));

        /** @var PlayerService $playerService */
        $playerService = app(PlayerService::class);
        $playerService->load($this->currentUserId);

        $raidPlan = $botCombatService->evaluateRaidProfitability($playerService, $this->planetService, BotTurnService::PROFILE_RAIDER);

        $this->assertNotNull($raidPlan, 'Raid plan should have been evaluated as profitable.');
        $this->assertGreaterThan(0, $raidPlan['expected_loot']);
        $this->assertGreaterThan(0, $raidPlan['units']->getAmount());

        // 3. Launch Attack
        $botCombatService->launchAttackAndRecycle($playerService, $this->planetService, $raidPlan);

        $attackMission = FleetMission::where('user_id', $this->currentUserId)
            ->where('mission_type', 1) // Attack
            ->where('galaxy_to', $foreignPlanet->getPlanetCoordinates()->galaxy)
            ->where('system_to', $foreignPlanet->getPlanetCoordinates()->system)
            ->where('position_to', $foreignPlanet->getPlanetCoordinates()->position)
            ->first();

        $this->assertNotNull($attackMission, 'Attack mission was not dispatched.');
        $this->assertGreaterThan(0, $attackMission->large_cargo + $attackMission->small_cargo);
    }

    /**
     * Test harvestNearbyDebris dispatches recyclers to nearby debris fields.
     */
    public function testHarvestNearbyDebris(): void
    {
        $botCombatService = app(BotCombatService::class);
        $coords = $this->planetService->getPlanetCoordinates();

        // Clear any old debris fields in the system range so test is deterministic
        DebrisField::where('galaxy', $coords->galaxy)->delete();

        // Create a debris field nearby
        $debrisField = new DebrisField();
        $debrisField->galaxy = $coords->galaxy;
        $debrisField->system = $coords->system;
        $debrisField->planet = $coords->position === 1 ? 2 : 1;
        $debrisField->metal = 50000;
        $debrisField->crystal = 30000;
        $debrisField->deuterium = 0;
        $debrisField->save();

        // Add recyclers and deuterium to bot planet
        $this->playerSetResearchLevel('computer_technology', 5);
        $this->planetAddUnit('recycler', 5);
        $this->planetAddResources(new Resources(0, 0, 50000, 0));

        /** @var PlayerService $playerService */
        $playerService = app(PlayerService::class);
        $playerService->load($this->currentUserId);

        $botCombatService->harvestNearbyDebris($this->planetService, $playerService, 5);

        $recycleMission = FleetMission::where('user_id', $this->currentUserId)
            ->where('mission_type', 8) // Recycle
            ->where('galaxy_to', $debrisField->galaxy)
            ->where('system_to', $debrisField->system)
            ->where('position_to', $debrisField->planet)
            ->first();

        $this->assertNotNull($recycleMission, 'Recycle mission was not dispatched.');
        $this->assertGreaterThan(0, $recycleMission->recycler);
    }

    /**
     * Test full BotTurnService integration with combat processing.
     */
    public function testBotTurnExecutesCombatActions(): void
    {
        $botTurnService = app(BotTurnService::class);
        $this->planetAddUnit('espionage_probe', 5);
        $this->planetAddUnit('recycler', 5);
        $this->planetAddResources(new Resources(50000, 50000, 50000, 0));

        $foreignPlanet = $this->createForeignPlanet();

        $executed = false;
        $botTurnService->processBotTurn($this->currentUserId, function ($msg) use (&$executed) {
            $executed = true;
        }, force: true);

        $this->assertTrue($executed, 'Bot turn should have executed with log output.');
    }

    public function test_evaluate_top_raid_plans_returns_multiple_sorted_targets(): void
    {
        BotCombatService::clearCache();
        $foreignPlanet = $this->createForeignPlanet();
        $botCombatService = app(BotCombatService::class);

        $target2User = User::factory()->create([
            'username' => 'RichTarget_' . uniqid(),
            'time' => Date::now()->subDays(14)->timestamp,
        ]);
        $target2Galaxy = $foreignPlanet->getPlanetCoordinates()->galaxy;
        $target2System = $foreignPlanet->getPlanetCoordinates()->system;
        $target2Pos = 1;
        for ($sys = $target2System; $sys <= 499; $sys++) {
            for ($pos = 1; $pos <= 15; $pos++) {
                if (!Planet::where('galaxy', $target2Galaxy)->where('system', $sys)->where('planet', $pos)->exists()) {
                    $target2System = $sys;
                    $target2Pos = $pos;
                    break 2;
                }
            }
        }
        $target2Planet = Planet::factory()->create([
            'user_id' => $target2User->id,
            'name' => 'RichColony',
            'galaxy' => $target2Galaxy,
            'system' => $target2System,
            'planet' => $target2Pos,
            'planet_type' => PlanetType::Planet->value,
            'metal' => 1000000,
            'crystal' => 500000,
            'deuterium' => 200000,
        ]);

        $makeReport = function (int $galaxy, int $system, int $pos, int $userId, int $metal, int $crystal): void {
            $report = new EspionageReport();
            $report->planet_galaxy = $galaxy;
            $report->planet_system = $system;
            $report->planet_position = $pos;
            $report->planet_type = PlanetType::Planet->value;
            $report->planet_user_id = $userId;
            $report->player_info = ['player_id' => (string) $userId, 'player_name' => 'Target_' . $userId];
            $report->resources = ['metal' => $metal, 'crystal' => $crystal, 'deuterium' => 0];
            $report->ships = [];
            $report->defense = [];
            $report->buildings = [];
            $report->research = [];
            $report->save();

            $message = new Message();
            $message->user_id = $this->currentUserId;
            $message->key = 'espionage_report';
            $message->espionage_report_id = $report->id;
            $message->created_at = Date::now();
            $message->save();
        };

        $makeReport(
            $foreignPlanet->getPlanetCoordinates()->galaxy,
            $foreignPlanet->getPlanetCoordinates()->system,
            $foreignPlanet->getPlanetCoordinates()->position,
            $foreignPlanet->getPlayer()?->getId() ?? 0,
            200000,
            100000
        );
        $makeReport($target2Galaxy, $target2System, $target2Pos, $target2User->id, 1000000, 500000);

        $this->planetAddUnit('large_cargo', 50);
        $this->planetAddResources(new Resources(0, 0, 100000, 0));

        /** @var PlayerService $playerService */
        $playerService = app(PlayerService::class);
        $playerService->load($this->currentUserId);

        $plans = $botCombatService->evaluateTopRaidPlans($playerService, $this->planetService, BotTurnService::PROFILE_RAIDER, BotTurnService::SUBTYPE_BALANCED, 5);
        $this->assertCount(2, $plans);
        $this->assertSame($target2User->id, $plans[0]['target_user_id']);
        $this->assertGreaterThan($plans[1]['score'], $plans[0]['score']);
    }

    /**
     * Test processEspionage skips newbie-protected targets via EspionageMission::isMissionPossible() without logging BOT_ESPIONAGE_ERROR.
     */
    public function testProcessEspionageSkipsNewbieProtectedTargetWithoutError(): void
    {
        $settings = resolve(SettingsService::class);
        $settings->set('noob_protection_enabled', 1);
        $settings->set('noob_protection_points', 500000);
        $settings->set('noob_protection_factor_low', 5);
        $settings->set('noob_protection_factor_high', 10);

        /** @var PlayerService $botPlayer */
        $botPlayer = app(PlayerService::class);
        $botPlayer->load($this->currentUserId);
        Highscore::updateOrCreate(
            ['player_id' => $botPlayer->getId()],
            ['general' => 30000, 'economy' => 30000, 'research' => 0, 'military' => 0]
        );
        $botPlayer->clearScoreCache();

        $newbiePlanet = $this->createForeignPlanet();
        $newbiePlayer = $newbiePlanet->getPlayer();
        $this->assertNotNull($newbiePlayer);

        $newbieUser = $newbiePlayer->getUser();
        $newbieUser->time = (string) Date::now()->timestamp;
        $newbieUser->outlaw_until = null;
        $newbieUser->save();

        Highscore::updateOrCreate(
            ['player_id' => $newbiePlayer->getId()],
            ['general' => 1000, 'economy' => 1000, 'research' => 0, 'military' => 0]
        );
        $newbiePlayer->clearScoreCache();
        $this->assertTrue($newbiePlayer->isNewbie($botPlayer));

        $this->planetAddUnit('espionage_probe', 5);
        $this->planetAddResources(new Resources(0, 0, 50000, 0));

        $espionageErrors = [];
        Log::listen(function (MessageLogged $event) use (&$espionageErrors): void {
            if (str_contains($event->message, 'BOT_ESPIONAGE_ERROR')) {
                $espionageErrors[] = $event->message;
            }
        });

        $targets = [
            [
                'coordinate' => $newbiePlanet->getPlanetCoordinates(),
                'user_id' => $newbiePlayer->getId(),
                'username' => $newbieUser->username,
                'is_inactive' => false,
                'distance' => 100,
            ],
        ];

        $botCombatService = app(BotCombatService::class);
        $botCombatService->processEspionage($this->planetService, $botPlayer, $targets);

        $this->assertSame([], $espionageErrors);

        $missionExists = FleetMission::where('user_id', $this->currentUserId)
            ->where('mission_type', 6)
            ->where('galaxy_to', $newbiePlanet->getPlanetCoordinates()->galaxy)
            ->where('system_to', $newbiePlanet->getPlanetCoordinates()->system)
            ->where('position_to', $newbiePlanet->getPlanetCoordinates()->position)
            ->exists();

        $this->assertFalse($missionExists, 'Espionage mission should not be dispatched to a newbie-protected target.');
        $this->assertSame(5, $this->planetService->getObjectAmount('espionage_probe'));
    }

    public function test_evaluate_top_raid_plans_rejects_unrevealed_null_defense_reports_and_scales_probes(): void
    {
        BotCombatService::clearCache();
        Config::set('bots.ai_mode', 'off');

        $foreignPlanet = $this->createForeignPlanet();
        $botCombatService = app(BotCombatService::class);

        $report = new EspionageReport();
        $report->planet_galaxy = $foreignPlanet->getPlanetCoordinates()->galaxy;
        $report->planet_system = $foreignPlanet->getPlanetCoordinates()->system;
        $report->planet_position = $foreignPlanet->getPlanetCoordinates()->position;
        $report->planet_type = PlanetType::Planet->value;
        $report->planet_user_id = $foreignPlanet->getPlayer()?->getId() ?? 0;
        $report->player_info = ['player_name' => 'TargetUser'];
        $report->resources = ['metal' => 500000, 'crystal' => 300000, 'deuterium' => 100000];
        $report->forceFill(['ships' => null, 'defense' => null]);
        $report->save();

        $message = new Message();
        $message->user_id = $this->currentUserId;
        $message->key = 'espionage_report';
        $message->espionage_report_id = $report->id;
        $message->created_at = Date::now();
        $message->save();

        $this->planetAddUnit('small_cargo', 25);
        $this->planetAddUnit('espionage_probe', 35);
        $this->planetAddResources(new Resources(0, 0, 50000, 0));

        /** @var PlayerService $playerService */
        $playerService = app(PlayerService::class);
        $playerService->load($this->currentUserId);

        // Blind report with null defense/ships MUST NOT be treated as undefended frigo
        $plans = $botCombatService->evaluateTopRaidPlans($playerService, $this->planetService, BotTurnService::PROFILE_RAIDER, BotTurnService::SUBTYPE_OFFENSIVE);
        $this->assertSame([], $plans);

        // With >= 30 probes on planet, processEspionage scales up wave size (>= 10 probes) for deeper visibility
        $unspiedPlanet = $this->createForeignPlanet();
        $targets = [[
            'coordinate' => $unspiedPlanet->getPlanetCoordinates(),
            'user_id' => $unspiedPlanet->getPlayer()?->getId() ?? 0,
            'username' => 'UnspiedTargetUser',
            'is_inactive' => false,
            'distance' => 100,
        ]];
        $botCombatService->processEspionage($this->planetService, $playerService, $targets);

        $mission = FleetMission::where('user_id', $this->currentUserId)
            ->where('mission_type', 6)
            ->where('galaxy_to', $unspiedPlanet->getPlanetCoordinates()->galaxy)
            ->where('system_to', $unspiedPlanet->getPlanetCoordinates()->system)
            ->where('position_to', $unspiedPlanet->getPlanetCoordinates()->position)
            ->orderByDesc('id')
            ->first();
        $this->assertNotNull($mission);
        $this->assertGreaterThanOrEqual(10, $mission->espionage_probe);
    }
}

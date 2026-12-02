<?php

namespace Tests\Feature;

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Bots\Services\BotAcsDefendService;
use Modules\Bots\Services\BotContext;
use Modules\Bots\Services\BotTurnService;
use Modules\Bots\Services\ProfileStrategyEvaluator;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\AllianceMember;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\AllianceService;
use OGame\Services\BuddyService;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
use Tests\IsolatedAccountTestCase;

class BotAcsDefendAndDepotTest extends IsolatedAccountTestCase
{
    /**
     * @var array<int> Track created user IDs for cleanup.
     */
    protected static array $createdUserIds = [];

    /**
     * @var int|null Track created alliance ID for cleanup.
     */
    protected ?int $createdAllianceId = null;

    protected function tearDown(): void
    {
        if ($this->createdAllianceId !== null) {
            DB::table('alliance_members')->where('alliance_id', $this->createdAllianceId)->delete();
            DB::table('alliances')->where('id', $this->createdAllianceId)->delete();
        }

        while (!empty(self::$createdUserIds)) {
            $userId = array_shift(self::$createdUserIds);
            DB::table('buddy_requests')->where('sender_user_id', $userId)->orWhere('receiver_user_id', $userId)->delete();
            DB::table('users')->where('id', $userId)->update(['alliance_id' => null]);
        }

        parent::tearDown();
    }

    /**
     * Test that bot coordinates ACS Defend (Mission 5) when an alliance member is attacked.
     */
    public function testBotDispatchesAcsDefendForAllianceMember(): void
    {
        // 1. Current user is Bot
        User::where('id', $this->currentUserId)->update(['is_bot' => true]);
        $botPlanet = $this->planetService;

        // Bot fleet & tech setup
        $this->planetSetObjectLevel('robot_factory', 2);
        $this->planetSetObjectLevel('shipyard', 1);
        $this->planetSetObjectLevel('research_lab', 1);
        $this->playerSetResearchLevel('combustion_drive', 5);
        $this->planetAddUnit('light_fighter', 20);
        $this->planetAddResources(new Resources(10000, 10000, 50000, 0));

        // 2. Create Ally player & planet
        $allyUser = User::factory()->create();
        self::$createdUserIds[] = $allyUser->id;
        $allyPlanet = $this->createPlanetAtSafeCoordinate($allyUser->id);

        // Put Bot and Ally into same alliance
        $allianceService = resolve(AllianceService::class);
        $alliance = $allianceService->createAlliance($this->currentUserId, 'DEF', 'Bot Defenders');
        $this->createdAllianceId = $alliance->id;

        AllianceMember::create([
            'alliance_id' => $alliance->id,
            'user_id' => $allyUser->id,
            'rank_id' => null,
            'joined_at' => now(),
        ]);
        User::where('id', $allyUser->id)->update(['alliance_id' => $alliance->id]);
        User::where('id', $this->currentUserId)->update(['alliance_id' => $alliance->id]);

        // 3. Create Enemy player who attacks Ally planet
        $enemyUser = User::factory()->create();
        self::$createdUserIds[] = $enemyUser->id;
        $enemyPlanet = $this->createPlanetAtSafeCoordinate($enemyUser->id);

        // Create hostile mission directly
        $mission = new FleetMission();
        $mission->user_id = $enemyUser->id;
        $mission->planet_id_from = $enemyPlanet->getPlanetId();
        $mission->galaxy_from = $enemyPlanet->getPlanetCoordinates()->galaxy;
        $mission->system_from = $enemyPlanet->getPlanetCoordinates()->system;
        $mission->position_from = $enemyPlanet->getPlanetCoordinates()->position;
        $mission->type_from = 1;
        $mission->planet_id_to = $allyPlanet->getPlanetId();
        $mission->galaxy_to = $allyPlanet->getPlanetCoordinates()->galaxy;
        $mission->system_to = $allyPlanet->getPlanetCoordinates()->system;
        $mission->position_to = $allyPlanet->getPlanetCoordinates()->position;
        $mission->type_to = 1;
        $mission->mission_type = 1; // Attack
        $mission->time_departure = (int) Date::now()->timestamp;
        $mission->time_arrival = (int) Date::now()->timestamp + 7200;
        $mission->processed = 0;
        $mission->processed_hold = 0;
        $mission->canceled = 0;
        $mission->large_cargo = 5;
        $mission->save();

        // 4. Run Bot ACS Defend Service
        $botPlayer = resolve(PlayerServiceFactory::class)->make($this->currentUserId);
        $botAcsService = resolve(BotAcsDefendService::class);
        $botAcsService->coordinateAcsDefend($botPlayer, 'general', function ($msg) {
            // Logger
        });

        // 5. Verify ACS Defend mission exists
        $defendMission = FleetMission::where('user_id', $this->currentUserId)
            ->where('mission_type', 5)
            ->where('galaxy_to', $allyPlanet->getPlanetCoordinates()->galaxy)
            ->where('system_to', $allyPlanet->getPlanetCoordinates()->system)
            ->where('position_to', $allyPlanet->getPlanetCoordinates()->position)
            ->first();

        $this->assertNotNull($defendMission, 'ACS Defend mission should exist in database.');
        $physicalDefendArrival = $defendMission->time_arrival - $defendMission->time_holding;
        $this->assertLessThan($mission->time_arrival, $physicalDefendArrival, 'Defend fleet should physically arrive before enemy attack.');
    }

    /**
     * Test that bot does NOT dispatch ACS Defend if defense fleet cannot arrive before attack.
     */
    public function testBotDoesNotDispatchAcsDefendIfArrivingLate(): void
    {
        User::where('id', $this->currentUserId)->update(['is_bot' => true]);
        $botPlanet = $this->planetService;

        $this->planetSetObjectLevel('robot_factory', 2);
        $this->planetSetObjectLevel('shipyard', 1);
        $this->planetSetObjectLevel('research_lab', 1);
        $this->playerSetResearchLevel('combustion_drive', 1);
        $this->planetAddUnit('light_fighter', 5);
        $this->planetAddResources(new Resources(10000, 10000, 50000, 0));

        $allyUser = User::factory()->create();
        self::$createdUserIds[] = $allyUser->id;
        $allyPlanet = $this->createPlanetAtSafeCoordinate($allyUser->id);

        $buddyService = resolve(BuddyService::class);
        $req = $buddyService->sendRequest($this->currentUserId, $allyUser->id);
        $buddyService->acceptRequest($req->id, $allyUser->id);

        $enemyUser = User::factory()->create();
        self::$createdUserIds[] = $enemyUser->id;
        $enemyPlanet = $this->createPlanetAtSafeCoordinate($enemyUser->id);

        // Enemy attack landing in 5 seconds (impossible for bot to arrive in time)
        $mission = new FleetMission();
        $mission->user_id = $enemyUser->id;
        $mission->planet_id_from = $enemyPlanet->getPlanetId();
        $mission->galaxy_from = $enemyPlanet->getPlanetCoordinates()->galaxy;
        $mission->system_from = $enemyPlanet->getPlanetCoordinates()->system;
        $mission->position_from = $enemyPlanet->getPlanetCoordinates()->position;
        $mission->type_from = 1;
        $mission->planet_id_to = $allyPlanet->getPlanetId();
        $mission->galaxy_to = $allyPlanet->getPlanetCoordinates()->galaxy;
        $mission->system_to = $allyPlanet->getPlanetCoordinates()->system;
        $mission->position_to = $allyPlanet->getPlanetCoordinates()->position;
        $mission->type_to = 1;
        $mission->mission_type = 1; // Attack
        $mission->time_departure = (int) Date::now()->timestamp - 100;
        $mission->time_arrival = (int) Date::now()->timestamp + 5;
        $mission->processed = 0;
        $mission->processed_hold = 0;
        $mission->canceled = 0;
        $mission->large_cargo = 5;
        $mission->save();

        $botPlayer = resolve(PlayerServiceFactory::class)->make($this->currentUserId);
        $botAcsService = resolve(BotAcsDefendService::class);
        $botAcsService->coordinateAcsDefend($botPlayer, 'general');

        $defendMission = FleetMission::where('user_id', $this->currentUserId)
            ->where('mission_type', 5)
            ->first();

        $this->assertNull($defendMission, 'Bot should not dispatch when arriving after attack.');
    }

    /**
     * Test that bot fires Alliance Depot deuterium supply rockets for holding allied fleets.
     */
    public function testBotSuppliesHoldingFleetsViaAllianceDepot(): void
    {
        User::where('id', $this->currentUserId)->update(['is_bot' => true]);
        $botPlanet = $this->planetService;

        // Build Alliance Depot lvl 2 and give deuterium
        $this->planetSetObjectLevel('alliance_depot', 2);
        $this->planetAddResources(new Resources(10000, 10000, 50000, 0));

        // Create ally player with holding fleet on bot planet
        $allyUser = User::factory()->create();
        self::$createdUserIds[] = $allyUser->id;
        $allyPlanet = $this->createPlanetAtSafeCoordinate($allyUser->id);

        $buddyService = resolve(BuddyService::class);
        $req = $buddyService->sendRequest($this->currentUserId, $allyUser->id);
        $buddyService->acceptRequest($req->id, $allyUser->id);

        // Prepare ally planet and dispatch ACS defend fleet from ally to bot planet
        $allyPlanet->setObjectLevel(14, 2); // robot_factory
        $allyPlanet->setObjectLevel(21, 1); // shipyard
        $allyPlanet->addUnit('light_fighter', 10);
        $allyPlanet->addResources(new Resources(0, 0, 10000, 0));

        $fleetMissionService = resolve(FleetMissionService::class);
        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 10);

        $holdingMission = $fleetMissionService->createNewFromPlanet(
            $allyPlanet,
            $botPlanet->getPlanetCoordinates(),
            PlanetType::Planet,
            5, // ACS Defend
            $units,
            new Resources(0, 0, 0, 0),
            10,
            1 // 1 hour hold time
        );

        $physicalArrivalTime = $holdingMission->time_arrival - $holdingMission->time_holding;
        $currentTime = (int) Date::now()->timestamp;
        $travelSeconds = $physicalArrivalTime - $currentTime + 1805; // < 30m hold remaining
        $this->travel($travelSeconds)->seconds();

        // Depot supply activates when there is an active incoming hostile attack
        $enemyUser = User::factory()->create();
        self::$createdUserIds[] = $enemyUser->id;
        $incomingAttack = new FleetMission();
        $incomingAttack->user_id = $enemyUser->id;
        $incomingAttack->planet_id_to = $botPlanet->getPlanetId();
        $incomingAttack->galaxy_to = $botPlanet->getPlanetCoordinates()->galaxy;
        $incomingAttack->system_to = $botPlanet->getPlanetCoordinates()->system;
        $incomingAttack->position_to = $botPlanet->getPlanetCoordinates()->position;
        $incomingAttack->type_to = PlanetType::Planet->value;
        $incomingAttack->mission_type = 1;
        $incomingAttack->time_departure = (int) Date::now()->timestamp;
        $incomingAttack->time_arrival = (int) Date::now()->timestamp + 600;
        $incomingAttack->processed = 0;
        $incomingAttack->canceled = 0;
        $incomingAttack->save();

        $botPlayer = resolve(PlayerServiceFactory::class)->make($this->currentUserId);
        $botAcsService = resolve(BotAcsDefendService::class);
        $botAcsService->processAllianceDepotSupply($botPlayer);

        $holdingMission->refresh();
        $this->assertEquals(7200, $holdingMission->time_holding, 'Hold time should have increased by 1 hour (3600s).');
    }

    /**
     * Test that bot strategy evaluator proposes Alliance Depot building if bot is in alliance.
     */
    public function testBotTurnBuildsAllianceDepotWhenInAlliance(): void
    {
        User::where('id', $this->currentUserId)->update(['is_bot' => true]);
        $botPlanet = $this->planetService;

        $this->planetSetObjectLevel('robot_factory', 2);
        $this->planetSetObjectLevel('shipyard', 2);
        $this->planetSetObjectLevel('alliance_depot', 0);

        // 1. Without alliance, alliance depot should NOT be evaluated
        class_exists(BotTurnService::class);
        $botPlayer = resolve(PlayerServiceFactory::class)->make($this->currentUserId);
        $contextWithoutAlliance = new BotContext(
            $this->currentUserId,
            'BotUser',
            $botPlanet->getPlanetId(),
            $botPlanet->getPlanetName(),
            'MINEUR',
            $botPlayer,
            $botPlanet
        );
        $evaluator = new ProfileStrategyEvaluator();
        $actionsWithout = $evaluator->evaluate($contextWithoutAlliance);

        $depotActionWithout = collect($actionsWithout)->first(fn ($a) => $a->target === 'alliance_depot');
        $this->assertNull($depotActionWithout, 'Alliance Depot should not be proposed without alliance.');

        // 2. With alliance, alliance depot SHOULD be evaluated
        $allianceService = resolve(AllianceService::class);
        $alliance = $allianceService->createAlliance($this->currentUserId, 'TAG', 'Test Alliance');
        $this->createdAllianceId = $alliance->id;
        User::where('id', $this->currentUserId)->update(['alliance_id' => $alliance->id]);

        $botPlayerWithAlliance = resolve(PlayerServiceFactory::class)->make($this->currentUserId, true);
        $contextWithAlliance = new BotContext(
            $this->currentUserId,
            'BotUser',
            $botPlanet->getPlanetId(),
            $botPlanet->getPlanetName(),
            'MINEUR',
            $botPlayerWithAlliance,
            $botPlanet
        );
        $actionsWith = $evaluator->evaluate($contextWithAlliance);

        $depotActionWith = collect($actionsWith)->first(fn ($a) => $a->target === 'alliance_depot');
        $this->assertNotNull($depotActionWith, 'ProfileStrategyEvaluator should propose Alliance Depot when in alliance.');
        $this->assertEquals('build_building', $depotActionWith->type);
        $this->assertEquals(1, $depotActionWith->targetLevel);
        $this->assertEquals(65.0, $depotActionWith->score);
    }

    /**
     * Test that bot skips distant ACS Defend cleanly when combat ships lack fuel capacity without logging BOT_ACS_DEFEND_DISPATCH_ERROR.
     */
    public function testBotSkipsAcsDefendWhenFuelCapacityIsInsufficientWithoutError(): void
    {
        User::where('id', $this->currentUserId)->update(['is_bot' => true]);

        $this->planetSetObjectLevel('robot_factory', 2);
        $this->planetSetObjectLevel('shipyard', 1);
        $this->planetSetObjectLevel('research_lab', 1);
        $this->playerSetResearchLevel('combustion_drive', 5);
        $this->planetAddUnit('light_fighter', 5);
        $this->planetAddResources(new Resources(10000, 10000, 500000, 0));

        $allyUser = User::factory()->create();
        self::$createdUserIds[] = $allyUser->id;

        $botGalaxy = $this->planetService->getPlanetCoordinates()->galaxy;
        $distantGalaxy = $botGalaxy === 1 ? 5 : 1;
        $distantSystem = 1;
        $distantPos = 1;
        for ($sys = 1; $sys <= 499; $sys++) {
            for ($pos = 1; $pos <= 15; $pos++) {
                if (!Planet::where('galaxy', $distantGalaxy)->where('system', $sys)->where('planet', $pos)->exists()) {
                    $distantSystem = $sys;
                    $distantPos = $pos;
                    break 2;
                }
            }
        }
        $allyPlanetModel = Planet::factory()->create([
            'user_id' => $allyUser->id,
            'name' => 'DistantAllyColony',
            'galaxy' => $distantGalaxy,
            'system' => $distantSystem,
            'planet' => $distantPos,
            'planet_type' => PlanetType::Planet->value,
        ]);
        $allyPlanet = resolve(PlanetServiceFactory::class)->makeForCoordinate(
            new Coordinate($allyPlanetModel->galaxy, $allyPlanetModel->system, $allyPlanetModel->planet),
            true,
            PlanetType::Planet
        );
        $this->assertNotNull($allyPlanet);

        $allianceService = resolve(AllianceService::class);
        $alliance = $allianceService->createAlliance($this->currentUserId, 'DF2', 'Bot Defenders 2');
        $this->createdAllianceId = $alliance->id;

        AllianceMember::create([
            'alliance_id' => $alliance->id,
            'user_id' => $allyUser->id,
            'rank_id' => null,
            'joined_at' => now(),
        ]);
        User::where('id', $allyUser->id)->update(['alliance_id' => $alliance->id]);
        User::where('id', $this->currentUserId)->update(['alliance_id' => $alliance->id]);

        $enemyUser = User::factory()->create();
        self::$createdUserIds[] = $enemyUser->id;
        $enemyPlanet = $this->createPlanetAtSafeCoordinate($enemyUser->id);

        $mission = new FleetMission();
        $mission->user_id = $enemyUser->id;
        $mission->planet_id_from = $enemyPlanet->getPlanetId();
        $mission->galaxy_from = $enemyPlanet->getPlanetCoordinates()->galaxy;
        $mission->system_from = $enemyPlanet->getPlanetCoordinates()->system;
        $mission->position_from = $enemyPlanet->getPlanetCoordinates()->position;
        $mission->type_from = 1;
        $mission->planet_id_to = $allyPlanet->getPlanetId();
        $mission->galaxy_to = $allyPlanet->getPlanetCoordinates()->galaxy;
        $mission->system_to = $allyPlanet->getPlanetCoordinates()->system;
        $mission->position_to = $allyPlanet->getPlanetCoordinates()->position;
        $mission->type_to = 1;
        $mission->mission_type = 1;
        $mission->time_departure = (int) Date::now()->timestamp;
        $mission->time_arrival = (int) Date::now()->timestamp + 172800;
        $mission->processed = 0;
        $mission->processed_hold = 0;
        $mission->canceled = 0;
        $mission->large_cargo = 5;
        $mission->save();

        $acsErrors = [];
        Log::listen(function (MessageLogged $event) use (&$acsErrors): void {
            if (str_contains($event->message, 'BOT_ACS_DEFEND_DISPATCH_ERROR')) {
                $acsErrors[] = $event->message;
            }
        });

        $botPlayer = resolve(PlayerServiceFactory::class)->make($this->currentUserId);
        $botAcsService = resolve(BotAcsDefendService::class);
        $botAcsService->coordinateAcsDefend($botPlayer, 'general');

        $this->assertSame([], $acsErrors);
        $defendExists = FleetMission::where('user_id', $this->currentUserId)
            ->where('mission_type', 5)
            ->exists();
        $this->assertFalse($defendExists, 'ACS Defend should not dispatch when fuel capacity is insufficient.');
    }
}

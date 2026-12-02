<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use OGame\Enums\CharacterClass;
use OGame\Facades\AppUtil;
use OGame\Factories\GameMessageFactory;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameMissions\ExpeditionMission;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\BattleReport;
use OGame\Models\DebrisField;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Message;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Models\UserItem;
use OGame\Services\BuddyService;
use OGame\Services\DebrisFieldService;
use OGame\Services\FleetMissionService;
use OGame\Services\FleetUnionService;
use OGame\Services\MessageService;
use OGame\Services\ObjectService;
use OGame\Services\SettingsService;
use ReflectionMethod;
use Tests\IsolatedAccountTestCase;

class Phase17BOfficialParityTest extends IsolatedAccountTestCase
{
    private function createOutboundExpeditionMission(int $pathfinders = 1): FleetMission
    {
        $coords = $this->planetService->getPlanetCoordinates();
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        $this->playerSetResearchLevel('astrophysics', 1);
        $this->playerSetResearchLevel('computer_technology', 10);
        $this->planetAddUnit('large_cargo', 10);
        if ($pathfinders > 0) {
            $this->planetAddUnit('pathfinder', $pathfinders);
        }
        $this->planetAddResources(new Resources(0, 0, 100000, 0));

        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 10);
        if ($pathfinders > 0) {
            $units->addUnit(ObjectService::getUnitObjectByMachineName('pathfinder'), $pathfinders);
        }

        return resolve(FleetMissionService::class, ['player' => $player])->createNewFromPlanet(
            $this->planetService,
            new Coordinate($coords->galaxy, $coords->system, 16),
            PlanetType::Planet,
            15,
            $units,
            new Resources(0, 0, 0, 0),
            10,
            1
        );
    }

    public function testExpeditionPathfinderGrantsPathfinderDarkMatterReward(): void
    {
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('expedition_dark_matter_min_pathfinder', 300);
        $settingsService->set('expedition_dark_matter_max_pathfinder', 400);
        $settingsService->set('expedition_dark_matter_min_no_pathfinder', 150);
        $settingsService->set('expedition_dark_matter_max_no_pathfinder', 200);
        $settingsService->set('expedition_dark_matter_multiplier', '1.0');
        $settingsService->set('expedition_reward_multiplier_dark_matter', 1);

        $user = User::find($this->currentUserId);
        $this->assertNotNull($user);
        $initialDm = $user->dark_matter;

        $mission = $this->createOutboundExpeditionMission(1);

        $proxyMission = new class (
            resolve(FleetMissionService::class),
            resolve(MessageService::class),
            resolve(PlanetServiceFactory::class),
            resolve(PlayerServiceFactory::class),
            $settingsService
        ) extends ExpeditionMission {
            protected function selectExpeditionFindVariant(): array
            {
                return ['variant' => 'normal', 'multiplier' => 1];
            }
        };

        $method = new ReflectionMethod(ExpeditionMission::class, 'processExpeditionGainDarkMatterOutcome');
        $method->invoke($proxyMission, $mission);

        $user->refresh();
        $gained = $user->dark_matter - $initialDm;
        $this->assertGreaterThanOrEqual(300, $gained);
        $this->assertLessThanOrEqual(400, $gained);
    }

    public function testExpeditionGainItemOutcomeAddsItemAndSendsMessage(): void
    {
        $mission = $this->createOutboundExpeditionMission(1);

        $expeditionMission = resolve(ExpeditionMission::class);
        $method = new ReflectionMethod(ExpeditionMission::class, 'processExpeditionGainItemOutcome');
        $method->invoke($expeditionMission, $mission);

        $this->assertGreaterThanOrEqual(1, (int) UserItem::where('user_id', $this->currentUserId)->sum('amount'));
        $this->assertTrue(
            Message::where('user_id', $this->currentUserId)
                ->where('key', 'expedition_gain_item')
                ->exists()
        );
    }

    public function testDebrisFieldCalculatesPathfindersAndBattleReportShowsPathfindersAndFood(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        $pathfinder = ObjectService::getUnitObjectByMachineName('pathfinder');
        $pathfinderCapacity = $pathfinder->properties->capacity->calculate($player)->totalValue;
        $expectedPathfinders = (int) ceil(100000 / $pathfinderCapacity);

        $debrisFieldService = resolve(DebrisFieldService::class, ['playerService' => $player]);
        $debrisFieldService->loadOrCreateForCoordinates($this->planetService->getPlanetCoordinates());
        $debrisFieldService->appendResources(new Resources(100000, 0, 0, 0));
        $this->assertSame($expectedPathfinders, $debrisFieldService->calculateRequiredPathfinders());

        $coords = $this->planetService->getPlanetCoordinates();
        $reportModel = new BattleReport();
        $reportModel->planet_galaxy = $coords->galaxy;
        $reportModel->planet_system = $coords->system;
        $reportModel->planet_position = $coords->position;
        $reportModel->planet_type = PlanetType::Planet->value;
        $reportModel->planet_user_id = $this->currentUserId;
        $reportModel->general = [
            'moon_existed' => false,
            'moon_chance' => 0,
            'moon_created' => false,
            'expedition_battle' => true,
        ];
        $reportModel->attacker = [
            'player_id' => -1,
            'planet_id' => null,
            'planet_coords' => $coords->galaxy . ':' . $coords->system . ':16',
            'resource_loss' => 0,
            'units' => ['light_fighter' => 10],
            'weapon_technology' => 0,
            'shielding_technology' => 0,
            'armor_technology' => 0,
        ];
        $reportModel->defender = [
            'player_id' => $this->currentUserId,
            'resource_loss' => 0,
            'units' => ['pathfinder' => 5],
            'weapon_technology' => 0,
            'shielding_technology' => 0,
            'armor_technology' => 0,
        ];
        $reportModel->loot = [
            'percentage' => 50,
            'metal' => 500,
            'crystal' => 300,
            'deuterium' => 100,
            'food' => 1234,
        ];
        $reportModel->debris = [
            'metal' => 100000,
            'crystal' => 0,
            'deuterium' => 0,
        ];
        $reportModel->repaired_defenses = [];
        $reportModel->rounds = [];
        $reportModel->save();

        $messageModel = resolve(MessageService::class)->sendBattleReportMessageToPlayer($player, $reportModel->id);
        $battleReport = GameMessageFactory::createGameMessage($messageModel);
        $html = $battleReport->getBodyFull();

        $this->assertStringContainsString(__('t_resources.pathfinder.title'), $html);
        $this->assertStringContainsString((string) $expectedPathfinders, $html);
        $this->assertStringContainsString('resourceIconSmall food', $html);
        $this->assertStringContainsString(AppUtil::formatNumberShort(1234), $html);
    }

    public function testMultiAttackerAcsReaperSplitsCollectedDebrisProportionally(): void
    {
        $initiatorUser = User::find($this->currentUserId);
        $this->assertNotNull($initiatorUser);
        $initiatorUser->character_class = CharacterClass::GENERAL->value;
        $initiatorUser->save();

        $this->playerSetResearchLevel('computer_technology', 10);
        $this->playerSetResearchLevel('weapon_technology', 12);
        $this->playerSetResearchLevel('shielding_technology', 12);
        $this->playerSetResearchLevel('armor_technology', 12);
        $this->planetAddUnit('reaper', 20);
        $this->planetAddResources(new Resources(0, 0, 1000000, 0));

        // Defender with ships that generate debris and zero planet resources so loot stays 0
        $targetUser = User::factory()->create();
        $targetPlanet = $this->createPlanetAtSafeCoordinate($targetUser->id, 13, 15, 3);
        $targetPlanet->deductResources($targetPlanet->getResources());
        $targetPlanet->addUnit('light_fighter', 200);

        // Ally also General class, placed in same system as target and befriended
        $allyUser = User::factory()->create([
            'character_class' => CharacterClass::GENERAL->value,
        ]);
        $buddyService = resolve(BuddyService::class);
        $buddyRequest = $buddyService->sendRequest($this->currentUserId, $allyUser->id);
        $buddyService->acceptRequest($buddyRequest->id, $allyUser->id);

        $targetCoords = $targetPlanet->getPlanetCoordinates();
        $allyPos = collect([1, 2, 3, 13, 14, 15])->first(
            fn (int $p): bool => !Planet::where('galaxy', $targetCoords->galaxy)
                ->where('system', $targetCoords->system)
                ->where('planet', $p)
                ->exists()
        );
        $this->assertNotNull($allyPos);
        $allyPlanetModel = Planet::factory()->create([
            'user_id' => $allyUser->id,
            'galaxy' => $targetCoords->galaxy,
            'system' => $targetCoords->system,
            'planet' => $allyPos,
            'time_last_update' => (int) Date::now()->timestamp,
        ]);
        $allyPlayer = resolve(PlayerServiceFactory::class)->make($allyUser->id);
        $allyPlayer->setResearchLevel('computer_technology', 10);
        $allyPlayer->setResearchLevel('weapon_technology', 12);
        $allyPlayer->setResearchLevel('shielding_technology', 12);
        $allyPlayer->setResearchLevel('armor_technology', 12);
        $allyPlanet = resolve(PlanetServiceFactory::class)->makeForPlayer($allyPlayer, $allyPlanetModel->id);
        $allyPlanet->addUnit('reaper', 10);
        $allyPlanet->addResources(new Resources(0, 0, 1000000, 0));

        $initiatorPlayer = $this->planetService->getPlayer();
        $this->assertNotNull($initiatorPlayer);
        $initiatorPlayer->load($this->currentUserId);
        $allyPlayer->load($allyUser->id);

        $initiatorUnits = new UnitCollection();
        $initiatorUnits->addUnit(ObjectService::getUnitObjectByMachineName('reaper'), 20);
        $initiatorMissionService = resolve(FleetMissionService::class, ['player' => $initiatorPlayer]);
        $initiatorMission = $initiatorMissionService->createNewFromPlanet(
            $this->planetService,
            $targetCoords,
            PlanetType::Planet,
            1,
            $initiatorUnits,
            new Resources(0, 0, 0, 0),
            10,
            0
        );

        $union = resolve(FleetUnionService::class)->createUnion($initiatorMission, 'ReaperSplitTest');

        $allyUnits = new UnitCollection();
        $allyUnits->addUnit(ObjectService::getUnitObjectByMachineName('reaper'), 10);
        $allyMissionService = resolve(FleetMissionService::class, ['player' => $allyPlayer]);
        $allyMission = $allyMissionService->createNewFromPlanet(
            $allyPlanet,
            $targetCoords,
            PlanetType::Planet,
            1,
            $allyUnits,
            new Resources(0, 0, 0, 0),
            10,
            0
        );
        resolve(FleetUnionService::class)->joinUnion($union, $allyMission);

        $arrivalTime = max($initiatorMission->time_arrival, $allyMission->time_arrival);
        $this->travelTo(Date::createFromTimestamp($arrivalTime + 10));
        $this->get('/overview');

        $initiatorReturn = FleetMission::where('parent_id', $initiatorMission->id)->where('canceled', 0)->first();
        $allyReturn = FleetMission::where('parent_id', $allyMission->id)->where('canceled', 0)->first();

        $this->assertNotNull($initiatorReturn);
        $this->assertNotNull($allyReturn);

        $initiatorCollected = $initiatorReturn->metal + $initiatorReturn->crystal + $initiatorReturn->deuterium;
        $allyCollected = $allyReturn->metal + $allyReturn->crystal + $allyReturn->deuterium;

        $this->assertGreaterThan(0, $initiatorCollected);
        $this->assertGreaterThan(0, $allyCollected);
        // Initiator has 20 Reapers vs Ally 10 Reapers -> ~2:1 share
        $this->assertGreaterThan($allyCollected, $initiatorCollected);

        // Both attackers receive Reaper debris harvest messages
        $this->assertTrue(Message::where('user_id', $this->currentUserId)->where('key', 'debris_field_harvest')->exists());
        $this->assertTrue(Message::where('user_id', $allyUser->id)->where('key', 'debris_field_harvest')->exists());

        // Remaining debris on the field corresponds to 70% (minus 30% collected)
        $df = DebrisField::where('galaxy', $targetCoords->galaxy)
            ->where('system', $targetCoords->system)
            ->where('planet', $targetCoords->position)
            ->first();
        $this->assertNotNull($df);
        $remaining = $df->metal + $df->crystal + $df->deuterium;
        $this->assertGreaterThan(0, $remaining);
        $this->assertGreaterThan($initiatorCollected + $allyCollected, $remaining);
    }

    public function testOverviewPageHasNoDuplicateErrorMsgAndIncludesDenCapacity(): void
    {
        $this->planetSetObjectLevel('metal_mine', 5);
        $this->planetSetObjectLevel('metal_store', 2);
        $this->planetService->reloadPlanet();

        $response = $this->get('/overview');
        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertIsString($content);

        $this->assertSame(2, substr_count($content, 'let errorMsg ='));
        $this->assertStringNotContainsString("'Repairs started successfully!'", $content);
        $this->assertStringNotContainsString("'Error starting repairs: '", $content);
        $this->assertStringNotContainsString("'Error collecting ships'", $content);
        $protected = $this->planetService->getProtectedResources();
        $this->assertGreaterThan(0, $protected->metal->get());
        $this->assertStringContainsString(AppUtil::formatNumberLong($protected->metal->get()), $content);
    }
}

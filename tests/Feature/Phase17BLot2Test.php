<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use OGame\Factories\GameMessageFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\BattleReport;
use OGame\Models\Enums\PlanetType;
use OGame\Models\EspionageReport;
use OGame\Models\FleetMission;
use OGame\Models\Message;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Models\WreckField;
use OGame\Services\BuddyService;
use OGame\Services\FleetMissionService;
use OGame\Services\FleetUnionService;
use OGame\Services\MerchantService;
use OGame\Services\MessageService;
use OGame\Services\ObjectService;
use OGame\Services\WreckFieldService;
use Tests\IsolatedAccountTestCase;

class Phase17BLot2Test extends IsolatedAccountTestCase
{
    public function testMultiFleetBattleReportIncludesPerFleetBreakdownAndDropdowns(): void
    {
        $this->playerSetResearchLevel('computer_technology', 10);
        $this->playerSetResearchLevel('weapon_technology', 10);
        $this->playerSetResearchLevel('shielding_technology', 10);
        $this->playerSetResearchLevel('armor_technology', 10);
        $this->planetAddUnit('cruiser', 30);
        $this->planetAddResources(new Resources(0, 0, 1000000, 0));

        // Create defender planet with stationary defenses
        $defenderUser = User::factory()->create();
        $defenderPlanet = $this->createPlanetAtSafeCoordinate($defenderUser->id, 13, 15, 4);
        $defenderPlanet->addUnit('rocket_launcher', 20);
        $targetCoords = $defenderPlanet->getPlanetCoordinates();

        // Create second defender (ACS Defend ally) holding at the target planet
        $defendAllyUser = User::factory()->create();
        $defendAllyPlanet = $this->createPlanetAtSafeCoordinate($defendAllyUser->id, 4, 12, 4);
        $defendAllyCoords = $defendAllyPlanet->getPlanetCoordinates();
        $defendAllyPlayer = resolve(PlayerServiceFactory::class)->make($defendAllyUser->id);
        $defendAllyPlayer->setResearchLevel('weapon_technology', 6);
        $defendAllyPlayer->setResearchLevel('shielding_technology', 6);
        $defendAllyPlayer->setResearchLevel('armor_technology', 6);
        $defendAllyPlanet->addUnit('heavy_fighter', 15);
        $defendAllyPlanet->addResources(new Resources(0, 0, 1000000, 0));

        // Create second attacker (ACS Attack ally)
        $attackAllyUser = User::factory()->create();
        $buddyService = resolve(BuddyService::class);
        $req = $buddyService->sendRequest($this->currentUserId, $attackAllyUser->id);
        $buddyService->acceptRequest($req->id, $attackAllyUser->id);

        $attackAllyPlanet = $this->createPlanetAtSafeCoordinate($attackAllyUser->id, 4, 12, 4);
        $attackAllyPlayer = resolve(PlayerServiceFactory::class)->make($attackAllyUser->id);
        $attackAllyPlayer->setResearchLevel('computer_technology', 10);
        $attackAllyPlayer->setResearchLevel('weapon_technology', 8);
        $attackAllyPlayer->setResearchLevel('shielding_technology', 8);
        $attackAllyPlayer->setResearchLevel('armor_technology', 8);
        $attackAllyPlanet->addUnit('light_fighter', 40);
        $attackAllyPlanet->addResources(new Resources(0, 0, 1000000, 0));

        // Launch initiator attack + union
        $initiatorPlayer = $this->planetService->getPlayer();
        $this->assertNotNull($initiatorPlayer);
        $initiatorPlayer->load($this->currentUserId);

        $initiatorUnits = new UnitCollection();
        $initiatorUnits->addUnit(ObjectService::getUnitObjectByMachineName('cruiser'), 30);
        $initiatorMission = resolve(FleetMissionService::class, ['player' => $initiatorPlayer])->createNewFromPlanet(
            $this->planetService,
            $targetCoords,
            PlanetType::Planet,
            1,
            $initiatorUnits,
            new Resources(0, 0, 0, 0),
            10,
            0
        );
        $union = resolve(FleetUnionService::class)->createUnion($initiatorMission, 'Lot2Union');

        $allyUnits = new UnitCollection();
        $allyUnits->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 40);
        $allyMission = resolve(FleetMissionService::class, ['player' => $attackAllyPlayer])->createNewFromPlanet(
            $attackAllyPlanet,
            $targetCoords,
            PlanetType::Planet,
            1,
            $allyUnits,
            new Resources(0, 0, 0, 0),
            10,
            0
        );
        resolve(FleetUnionService::class)->joinUnion($union, $allyMission);

        // Station an active ACS Defend mission physically holding at the target planet at battle time
        $arrivalTime = max($initiatorMission->time_arrival, $allyMission->time_arrival);
        $defendMission = new FleetMission();
        $defendMission->user_id = $defendAllyUser->id;
        $defendMission->planet_id_from = $defendAllyPlanet->getPlanetId();
        $defendMission->planet_id_to = $defenderPlanet->getPlanetId();
        $defendMission->galaxy_from = $defendAllyCoords->galaxy;
        $defendMission->system_from = $defendAllyCoords->system;
        $defendMission->position_from = $defendAllyCoords->position;
        $defendMission->type_from = PlanetType::Planet->value;
        $defendMission->galaxy_to = $targetCoords->galaxy;
        $defendMission->system_to = $targetCoords->system;
        $defendMission->position_to = $targetCoords->position;
        $defendMission->type_to = PlanetType::Planet->value;
        $defendMission->mission_type = 5;
        $defendMission->time_departure = (int) Date::now()->timestamp;
        $defendMission->time_holding = 7200;
        $defendMission->time_arrival = $arrivalTime + 3600;
        $defendMission->heavy_fighter = 15;
        $defendMission->processed = 0;
        $defendMission->canceled = 0;
        $defendMission->save();

        $this->travelTo(Date::createFromTimestamp($arrivalTime + 10));
        $this->get('/overview');

        $report = BattleReport::where('planet_user_id', $defenderUser->id)->latest('id')->first();
        $this->assertNotNull($report);

        /** @var array<string, mixed> $attackerData */
        $attackerData = $report->attacker ?? [];
        /** @var array<string, mixed> $defenderData */
        $defenderData = $report->defender ?? [];
        $attackerFleets = is_array($attackerData['fleets'] ?? null) ? $attackerData['fleets'] : [];
        $defenderFleets = is_array($defenderData['fleets'] ?? null) ? $defenderData['fleets'] : [];

        $this->assertCount(2, $attackerFleets);
        $this->assertCount(2, $defenderFleets);
        $this->assertSame(80, $attackerFleets[1]['weapon_technology'] * 10);
        $this->assertSame(60, $defenderFleets[1]['weapon_technology'] * 10);

        $message = Message::where('user_id', $this->currentUserId)
            ->where('battle_report_id', $report->id)
            ->first();
        $this->assertNotNull($message);

        $html = GameMessageFactory::createGameMessage($message)->getBodyFull();
        $this->assertStringContainsString('<select id="attacker_select_combatreport" class="participant_select">', $html);
        $this->assertStringContainsString('<select id="defender_select_combatreport" class="participant_select">', $html);
        $this->assertStringContainsString($attackAllyUser->username . '|', $html);
        $this->assertStringContainsString($defendAllyUser->username . '|', $html);
        $this->assertStringContainsString('var combatData =', $html);
        $this->assertStringNotContainsString('8196210', $html);
    }

    public function testReportSharingOverlayAndPostActionShareReports(): void
    {
        $buddy = User::factory()->create();
        $buddyService = resolve(BuddyService::class);
        $req = $buddyService->sendRequest($this->currentUserId, $buddy->id);
        $buddyService->acceptRequest($req->id, $buddy->id);

        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $coords = $this->planetService->getPlanetCoordinates();
        $spyReport = new EspionageReport();
        $spyReport->planet_galaxy = $coords->galaxy;
        $spyReport->planet_system = $coords->system;
        $spyReport->planet_position = $coords->position;
        $spyReport->planet_type = PlanetType::Planet->value;
        $spyReport->planet_user_id = $this->currentUserId;
        $spyReport->player_info = [
            'player_id' => (string) $this->currentUserId,
            'player_name' => $player->getUsername(false),
        ];
        $spyReport->resources = ['metal' => 1000, 'crystal' => 500, 'deuterium' => 250, 'energy' => 100];
        $spyReport->save();
        $spyMessage = resolve(MessageService::class)->sendEspionageReportMessageToPlayer($player, $spyReport->id);

        // Full espionage report links to real share overlay route
        $fullHtml = GameMessageFactory::createGameMessage($spyMessage)->getBodyFull();
        $this->assertStringContainsString(route('messages.share.overlay', ['messageId' => $spyMessage->id]), $fullHtml);
        $this->assertStringNotContainsString('#TODOpage=shareReportOverlay', $fullHtml);

        // GET share overlay shows recipient buddy and form
        $overlayResponse = $this->get(route('messages.share.overlay', ['messageId' => $spyMessage->id]));
        $overlayResponse->assertStatus(200);
        $overlayResponse->assertSeeHtml('id="newSharedReportForm"');
        $overlayResponse->assertSee($buddy->username);

        // POST action=106 shares report to buddy with comment
        $shareResponse = $this->postJson(route('messages.post'), [
            'messageId' => $spyMessage->id,
            'empfaenger' => [$buddy->username],
            'action' => 106,
            'text' => 'Good raid target',
        ]);
        $shareResponse->assertStatus(200);
        $shareResponse->assertJson(['error' => false, 'shared_count' => 1]);

        $sharedMessage = Message::where('user_id', $buddy->id)
            ->where('espionage_report_id', $spyReport->id)
            ->first();
        $this->assertNotNull($sharedMessage);
        $this->assertSame($this->currentUserId, $sharedMessage->sender_user_id);
        $this->assertSame($this->currentUsername, $sharedMessage->params['shared_by'] ?? null);
        $this->assertSame('Good raid target', $sharedMessage->params['comments'][0]['text'] ?? null);
    }

    public function testSpaceDockWreckFieldStatusReturnsDynamicRepairDuration(): void
    {
        $this->planetSetObjectLevel('space_dock', 2);
        $coords = $this->planetService->getPlanetCoordinates();

        $wreckField = new WreckField();
        $wreckField->galaxy = $coords->galaxy;
        $wreckField->system = $coords->system;
        $wreckField->planet = $coords->position;
        $wreckField->owner_player_id = $this->currentUserId;
        $wreckField->created_at = now();
        $wreckField->expires_at = now()->addHours(72);
        $wreckField->status = 'active';
        $wreckField->ship_data = [
            ['machine_name' => 'light_fighter', 'quantity' => 1200, 'repair_progress' => 0],
        ];
        $wreckField->save();

        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $expectedDuration = resolve(WreckFieldService::class, ['playerService' => $player])->calculateRepairDuration(1200);

        $response = $this->getJson(route('facilities.wreckfieldstatus'));
        $response->assertStatus(200);
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('wreckField.estimated_repair_time', $expectedDuration);

        $overviewHtml = $this->get('/overview')->getContent();
        $this->assertIsString($overviewHtml);
        $this->assertStringNotContainsString("const repairTime = '32m 0s'", $overviewHtml);
    }

    public function testResourceMarketProductionPackagesRenderAndPurchase(): void
    {
        $this->planetSetObjectLevel('metal_mine', 10);
        $this->planetSetObjectLevel('metal_store', 5);
        $this->planetService->reloadPlanet();

        $user = User::find($this->currentUserId);
        $this->assertNotNull($user);
        $user->dark_matter = 50000;
        $user->save();

        $pageResponse = $this->get(route('merchant.resource-market'));
        $pageResponse->assertStatus(200);
        $pageResponse->assertSeeHtml('id="tabs-buyResource"');
        $pageResponse->assertSeeHtml('data-itemuuid="pack_metal"');
        $pageResponse->assertSeeHtml('data-itemuuid="pack_all"');

        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $packages = MerchantService::getDailyProductionPackages($player);
        $metalPack = $packages['packages']['pack_metal'];

        $beforeMetal = $this->planetService->metal()->get();
        $buyResponse = $this->postJson(route('merchant.buy-resources'), [
            'itemUuid' => 'pack_metal',
            'userInputAmounts' => ['metal' => 5000],
        ]);
        $buyResponse->assertStatus(200);
        $buyResponse->assertJson(['status' => 'success']);

        $user->refresh();
        $this->planetService->reloadPlanet();
        $this->assertLessThan(50000, $user->dark_matter);
        $this->assertGreaterThan($beforeMetal, $this->planetService->metal()->get());
        $this->assertGreaterThanOrEqual(MerchantService::DAILY_PACK_MIN_AMOUNT, $metalPack['amounts']['metal']);
    }

    public function testFleetPageExposesAcsSynchronizedArrivalAndUnionTiming(): void
    {
        $this->playerSetResearchLevel('computer_technology', 10);
        $this->planetAddUnit('light_fighter', 20);
        $this->planetAddResources(new Resources(0, 0, 100000, 0));

        $targetUser = User::factory()->create();
        $targetPlanet = $this->createPlanetAtSafeCoordinate($targetUser->id, 13, 15, 7);

        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 5);
        $mission = resolve(FleetMissionService::class, ['player' => $player])->createNewFromPlanet(
            $this->planetService,
            $targetPlanet->getPlanetCoordinates(),
            PlanetType::Planet,
            1,
            $units,
            new Resources(0, 0, 0, 0),
            10,
            0
        );
        $union = resolve(FleetUnionService::class)->createUnion($mission, 'SyncArrivalTest');

        $response = $this->get(route('fleet.index'));
        $response->assertStatus(200);
        $response->assertSeeHtml('id="durationAKS"');
        $response->assertSeeHtml((string) $union->time_arrival);
    }
}

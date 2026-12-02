<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use OGame\Factories\GameMessageFactory;
use OGame\Models\BattleReport;
use OGame\Models\DebrisField;
use OGame\Models\Enums\PlanetType;
use OGame\Models\EspionageReport;
use OGame\Models\FleetMission;
use OGame\Models\Message;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\DebrisFieldService;
use OGame\Services\FleetMissionService;
use Tests\IsolatedAccountTestCase;

/**
 * Regression tests for Phase 18 (TODO resolution & Merchant CSS parity).
 */
class Phase18TodoResolutionTest extends IsolatedAccountTestCase
{
    public function testLayoutAndFleetHaveZeroTodoPlaceholdersAndValidMetaTags(): void
    {
        $overview = $this->get('/overview');
        $overview->assertStatus(200);
        $overview->assertDontSeeHtml('#TODO_');
        $overview->assertDontSeeHtml('TODO_changelog');
        $overview->assertSeeHtml('<meta name="ogame-planet-type" content="planet"/>');
        $overview->assertSeeHtml((string) parse_url(route('options.ajax.change-setting'), PHP_URL_PATH));
        $overview->assertSeeHtml('var currentSpaceObjectId = ' . $this->planetService->getPlanetId() . ';');

        $this->planetAddUnit('small_cargo', 1);
        $fleet = $this->get('/fleet');
        $fleet->assertStatus(200);
        $fleet->assertDontSeeHtml('#TODO_');
        $fleet->assertSeeHtml('/fleet">');
        $fleet->assertSeeHtml('/fleet/movement">');
    }

    public function testAjaxChangeSettingPersistsUiPreference(): void
    {
        $this->get('/overview')->assertStatus(200);

        $ok = $this->post(route('options.ajax.change-setting'), [
            '_token' => csrf_token(),
            'key' => 'planetOrderLocked',
            'value' => '1',
        ]);
        $ok->assertStatus(200);
        $ok->assertJson(['error' => false]);
        $this->assertNotEmpty($ok->json('newToken'));

        $user = $this->planetService->getPlayer()?->getUser();
        $this->assertNotNull($user);
        $user->refresh();
        $this->assertSame('1', $user->options['ui_planetOrderLocked'] ?? null);

        $bad = $this->post(route('options.ajax.change-setting'), [
            '_token' => csrf_token(),
            'key' => 'not_allowed_key',
            'value' => '1',
        ]);
        $bad->assertStatus(422);
        $bad->assertJson(['error' => true]);
    }

    public function testMerchantPagesRenderWithTraderIds(): void
    {
        $this->get(route('merchant.index'))->assertStatus(200);

        $resources = $this->get(route('merchant.resource-market'));
        $resources->assertStatus(200);
        $resources->assertSeeHtml('id="div_traderResources"');

        $scrap = $this->get(route('merchant.scrap'));
        $scrap->assertStatus(200);
        $scrap->assertSeeHtml('id="div_traderScrap"');

        $auctioneer = $this->get(route('merchant.auctioneer'));
        $auctioneer->assertStatus(200);
        $auctioneer->assertSeeHtml('id="div_traderAuctioneer"');

        $importExport = $this->get(route('merchant.import-export'));
        $importExport->assertStatus(200);
        $importExport->assertSeeHtml('id="div_traderImportExport"');
    }

    public function testPlanetAbandonControllerRespectsExplicitPlanetId(): void
    {
        $this->assertNotNull($this->secondPlanetService);
        $firstPlanetId = $this->planetService->getPlanetId();
        $secondPlanetId = $this->secondPlanetService->getPlanetId();

        // Render overlay while focused on second planet: forms include explicit planet_id
        $overlay = $this->get('/overlay/planet-abandon?cp=' . $secondPlanetId);
        $overlay->assertStatus(200);
        $overlay->assertSeeHtml('name="planet_id" value="' . $secondPlanetId . '"');

        // Switch current planet back to first planet, but pass second planet_id explicitly
        $this->get('/overview?cp=' . $firstPlanetId)->assertStatus(200);

        $rename = $this->post(route('planetabandon.rename'), [
            '_token' => csrf_token(),
            'planet_id' => $secondPlanetId,
            'newPlanetName' => 'ExplicitTargetName',
        ]);
        $rename->assertStatus(200);
        $rename->assertJson(['status' => 'success']);

        $this->assertSame('ExplicitTargetName', Planet::findOrFail($secondPlanetId)->name);
        $this->assertNotSame('ExplicitTargetName', Planet::findOrFail($firstPlanetId)->name);
    }

    public function testColonisationMissionCancelsWhenTargetOccupied(): void
    {
        $this->playerSetResearchLevel('astrophysics', 4);
        $this->planetAddUnit('colony_ship', 1);
        $this->planetAddResources(new Resources(0, 0, 100000, 0));

        $occupiedPlanet = $this->createForeignPlanet();
        $coords = $occupiedPlanet->getPlanetCoordinates();

        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $player]);

        $nowTs = (int) Date::now()->timestamp;
        $mission = new FleetMission();
        $mission->user_id = $this->currentUserId;
        $mission->planet_id_from = $this->planetService->getPlanetId();
        $mission->planet_id_to = null;
        $mission->galaxy_from = $this->planetService->getPlanetCoordinates()->galaxy;
        $mission->system_from = $this->planetService->getPlanetCoordinates()->system;
        $mission->position_from = $this->planetService->getPlanetCoordinates()->position;
        $mission->type_from = PlanetType::Planet->value;
        $mission->galaxy_to = $coords->galaxy;
        $mission->system_to = $coords->system;
        $mission->position_to = $coords->position;
        $mission->type_to = PlanetType::Planet->value;
        $mission->mission_type = 7;
        $mission->time_departure = $nowTs - 120;
        $mission->time_arrival = $nowTs - 10;
        $mission->time_arrival_ms = ($nowTs - 10) * 1000;
        $mission->canceled = 0;
        $mission->processed = 0;
        $mission->colony_ship = 1;
        $mission->save();

        // Trigger mission processing on arrival
        $this->get('/overview')->assertStatus(200);

        $mission->refresh();
        $this->assertSame(1, (int) $mission->processed);

        // Return mission should have been created carrying the colony ship back
        $returnMission = FleetMission::where('parent_id', $mission->id)->first();
        $this->assertNotNull($returnMission);
        $this->assertSame(1, (int) $returnMission->colony_ship);
        $this->assertSame(1, $fleetMissionService->getFleetUnits($returnMission)->getAmountByMachineName('colony_ship'));
    }

    public function testBattleAndEspionageReportsHandleDeletedPlanetAndUser(): void
    {
        // Use empty coordinates where no planet exists and simulate a deleted defender user
        $emptyCoords = new Coordinate(1, 450, 14);
        $deletedUser = User::factory()->create();
        $deletedUserId = $deletedUser->id;

        $battleReport = new BattleReport();
        $battleReport->planet_galaxy = $emptyCoords->galaxy;
        $battleReport->planet_system = $emptyCoords->system;
        $battleReport->planet_position = $emptyCoords->position;
        $battleReport->planet_type = PlanetType::Planet->value;
        $battleReport->planet_user_id = $deletedUserId;
        $battleReport->attacker = [
            'player_id' => $this->currentUserId,
            'resource_loss' => 4000,
            'units' => ['light_fighter' => 10],
            'weapon_technology' => 12,
            'shielding_technology' => 11,
            'armor_technology' => 10,
        ];
        $battleReport->defender = [
            'player_id' => $deletedUserId,
            'resource_loss' => 2000,
            'units' => [],
            'weapon_technology' => 8,
            'shielding_technology' => 9,
            'armor_technology' => 7,
        ];
        $battleReport->rounds = [];
        $battleReport->loot = ['percentage' => 50, 'metal' => 0, 'crystal' => 0, 'deuterium' => 0];
        $battleReport->debris = ['metal' => 0, 'crystal' => 0];
        $battleReport->repaired_defenses = [];
        $battleReport->save();

        $espReport = new EspionageReport();
        $espReport->planet_galaxy = $emptyCoords->galaxy;
        $espReport->planet_system = $emptyCoords->system;
        $espReport->planet_position = $emptyCoords->position;
        $espReport->planet_type = PlanetType::Planet->value;
        $espReport->planet_user_id = $deletedUserId;
        $espReport->player_info = ['player_name' => $deletedUser->username];
        $espReport->resources = ['metal' => 100, 'crystal' => 50, 'deuterium' => 25, 'energy' => 0];
        $espReport->save();

        // Deleting the user triggers ON DELETE SET NULL on battle_reports and leaves stale user_id on espionage_reports
        $deletedUser->delete();

        $battleMsg = new Message();
        $battleMsg->user_id = $this->currentUserId;
        $battleMsg->key = 'battle_report';
        $battleMsg->battle_report_id = $battleReport->id;
        $battleMsg->save();

        $battleHtml = GameMessageFactory::createGameMessage($battleMsg)->getBodyFull();
        $this->assertStringContainsString('Unknown', $battleHtml);
        $this->assertStringContainsString('120%', $battleHtml);
        $this->assertStringContainsString('110%', $battleHtml);
        $this->assertStringContainsString('100%', $battleHtml);

        $espMsg = new Message();
        $espMsg->user_id = $this->currentUserId;
        $espMsg->key = 'espionage_report';
        $espMsg->espionage_report_id = $espReport->id;
        $espMsg->save();

        $espBody = GameMessageFactory::createGameMessage($espMsg)->getBody();
        $this->assertStringContainsString('Planet has been deleted', $espBody);
    }

    public function testDebrisFieldServiceAppendResourcesAtomic(): void
    {
        $coords = new Coordinate(1, 451, 13);
        DebrisField::where('galaxy', $coords->galaxy)
            ->where('system', $coords->system)
            ->where('planet', $coords->position)
            ->delete();

        $debrisService = resolve(DebrisFieldService::class);
        $debrisService->appendResourcesAtomic($coords, new Resources(1200, 600, 0, 0));
        $debrisService->appendResourcesAtomic($coords, new Resources(800, 400, 100, 0));

        $row = DebrisField::where('galaxy', $coords->galaxy)
            ->where('system', $coords->system)
            ->where('planet', $coords->position)
            ->firstOrFail();

        $this->assertSame(2000, (int) $row->metal);
        $this->assertSame(1000, (int) $row->crystal);
        $this->assertSame(100, (int) $row->deuterium);
    }
}

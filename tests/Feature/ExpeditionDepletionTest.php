<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use OGame\Factories\GameMessageFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\ExpeditionDepletion;
use OGame\Models\Message;
use OGame\Models\Resources;
use OGame\Services\ExpeditionDepletionService;
use OGame\Services\ObjectService;
use OGame\Services\SettingsService;
use Tests\FleetDispatchTestCase;

class ExpeditionDepletionTest extends FleetDispatchTestCase
{
    protected int $missionType = 15;
    protected string $missionName = 'Expedition';

    protected function setUp(): void
    {
        parent::setUp();
        $this->basicSetup();
    }

    protected function basicSetup(): void
    {
        $this->planetAddUnit('large_cargo', 500);
        $this->planetAddUnit('espionage_probe', 10);
        $this->playerSetResearchLevel('astrophysics', 10);
        $this->playerSetResearchLevel('computer_technology', 10);
        $this->planetAddResources(new Resources(0, 0, 500000, 0));

        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 1);
        $settingsService->set('fleet_speed_war', 1);
        $settingsService->set('fleet_speed_holding', 1);
        $settingsService->set('fleet_speed_peaceful', 1);

        ExpeditionDepletion::truncate();
        Message::truncate();
    }

    /**
     * Test depletion service level calculation, penalty multipliers and temporal regeneration.
     */
    public function testExpeditionDepletionLevelsAndRegeneration(): void
    {
        $depletionService = resolve(ExpeditionDepletionService::class);

        // Pristine (0 visits)
        $dep = $depletionService->getDepletion(1, 100);
        $this->assertEquals(ExpeditionDepletionService::LEVEL_PRISTINE, $dep['level']);
        $this->assertEquals('pristine', $dep['level_key']);
        $this->assertEquals(1.0, $dep['multiplier']);
        $this->assertEquals(0, $dep['failed_weight_addition']);

        // Record 1 visit
        $dep = $depletionService->recordExpedition(1, 100);
        $this->assertEquals(1, $dep['visits']);
        $this->assertEquals(ExpeditionDepletionService::LEVEL_PRISTINE, $dep['level']);

        // Record up to 10 visits (Low activity)
        for ($i = 2; $i <= 10; $i++) {
            $dep = $depletionService->recordExpedition(1, 100);
        }
        $this->assertEquals(10, $dep['visits']);
        $this->assertEquals(ExpeditionDepletionService::LEVEL_LOW, $dep['level']);
        $this->assertEquals(0.85, $dep['multiplier']);
        $this->assertEquals(5, $dep['failed_weight_addition']);

        // Record up to 20 visits (Medium activity)
        for ($i = 11; $i <= 20; $i++) {
            $dep = $depletionService->recordExpedition(1, 100);
        }
        $this->assertEquals(20, $dep['visits']);
        $this->assertEquals(ExpeditionDepletionService::LEVEL_MEDIUM, $dep['level']);
        $this->assertEquals(0.65, $dep['multiplier']);
        $this->assertEquals(15, $dep['failed_weight_addition']);

        // Record up to 30 visits (Exhausted)
        for ($i = 21; $i <= 30; $i++) {
            $dep = $depletionService->recordExpedition(1, 100);
        }
        $this->assertEquals(30, $dep['visits']);
        $this->assertEquals(ExpeditionDepletionService::LEVEL_EXHAUSTED, $dep['level']);
        $this->assertEquals(0.40, $dep['multiplier']);
        $this->assertEquals(30, $dep['failed_weight_addition']);

        // Test temporal decay: travel forward in time
        $interval = $depletionService->getRegenerationInterval();
        // Forward 10 intervals -> 10 visits regenerated -> 30 - 10 = 20 visits (Medium)
        $this->travelTo(Date::now()->addSeconds($interval * 10 + 1));
        $dep = $depletionService->getDepletion(1, 100);
        $this->assertEquals(20, $dep['visits']);
        $this->assertEquals(ExpeditionDepletionService::LEVEL_MEDIUM, $dep['level']);

        // Forward another 20 intervals -> total 30 regenerated -> 0 visits (Pristine)
        $this->travelTo(Date::now()->addSeconds($interval * 20 + 1));
        $dep = $depletionService->getDepletion(1, 100);
        $this->assertEquals(0, $dep['visits']);
        $this->assertEquals(ExpeditionDepletionService::LEVEL_PRISTINE, $dep['level']);

        $this->travelTo(null);
    }

    /**
     * Test best expedition system selection for bots and players.
     */
    public function testFindBestExpeditionSystem(): void
    {
        $depletionService = resolve(ExpeditionDepletionService::class);

        // Pristine home system -> stays home
        $best = $depletionService->findBestExpeditionSystem(1, 50, 3);
        $this->assertEquals(50, $best);

        // Deplete system 50 heavily (Exhausted: 30 visits)
        for ($i = 0; $i < 30; $i++) {
            $depletionService->recordExpedition(1, 50);
        }

        // Deplete system 49 to Low level (10 visits, not pristine)
        for ($i = 0; $i < 10; $i++) {
            $depletionService->recordExpedition(1, 49);
        }

        // System 51 is untouched (0 visits, pristine) -> should pick 51
        $best = $depletionService->findBestExpeditionSystem(1, 50, 3);
        $this->assertEquals(51, $best);
    }

    /**
     * Test that expedition arrivals record depletion and attach logbook when espionage probe is present.
     */
    public function testExpeditionArrivalWithProbeAttachesLogbook(): void
    {
        $objectService = resolve(ObjectService::class);

        $units = new UnitCollection();
        $units->addUnit($objectService->getUnitObjectByMachineName('large_cargo'), 5);
        $units->addUnit($objectService->getUnitObjectByMachineName('espionage_probe'), 1);

        $coords = $this->planetService->getPlanetCoordinates();

        // Dispatch expedition to Position 16
        $this->sendMissionToPosition16($units, new Resources(0, 0, 0, 0));

        // Fast-forward past arrival and holding duration
        $this->travel(10)->hours();
        $this->get('/overview');

        // Check depletion was recorded in database
        $depletionRecord = ExpeditionDepletion::where('galaxy', $coords->galaxy)->where('system', $coords->system)->first();
        $this->assertNotNull($depletionRecord);
        $this->assertEquals(1, $depletionRecord->visits_count);

        // Check message contains the communications officer logbook entry
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $expeditionKeys = GameMessageFactory::GetGameMessageKeysByTab('fleets', 'expeditions');
        $message = Message::where('user_id', $player->getId())
            ->whereIn('key', $expeditionKeys)
            ->orderBy('id', 'desc')
            ->first();

        $this->assertNotNull($message);
        $this->assertArrayHasKey('depletion_logbook_key', $message->params);
        $messageViewModel = GameMessageFactory::createGameMessage($message);
        $this->assertStringContainsString('logbook', strtolower($messageViewModel->getBody()));
    }

    /**
     * Verify both new logbook keys, legacy English logbooks, and return_of_fleet "planet " prefixes
     * translate cleanly into the viewer's active locale (French).
     */
    public function testFrenchMessagesRenderLogbookAndReturnOfFleetLocalized(): void
    {
        app()->setLocale('fr');
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        $legacyLogbook = new Message();
        $legacyLogbook->user_id = $player->getId();
        $legacyLogbook->key = 'expedition_failed';
        $legacyLogbook->params = [
            'message_variation_id' => 5,
            'depletion_logbook' => 'Entry from the communications officers logbook: It feels great to be the first ones traveling through an unexplored sector.',
        ];
        $legacyVm = GameMessageFactory::createGameMessage($legacyLogbook);
        $this->assertStringContainsString('journal de bord', strtolower($legacyVm->getBody()));
        $this->assertStringNotContainsString('entry from the communications', strtolower($legacyVm->getBody()));

        $keyLogbook = new Message();
        $keyLogbook->user_id = $player->getId();
        $keyLogbook->key = 'expedition_failed';
        $keyLogbook->params = [
            'message_variation_id' => 5,
            'depletion_logbook_key' => 't_messages.expedition_depletion.logbook_level_0_1',
        ];
        $keyVm = GameMessageFactory::createGameMessage($keyLogbook);
        $this->assertStringContainsString('journal de bord', strtolower($keyVm->getBody()));

        $retMsg = new Message();
        $retMsg->user_id = $player->getId();
        $retMsg->key = 'return_of_fleet';
        $retMsg->params = [
            'from' => '[coordinates]1:2:16[/coordinates]',
            'to' => 'planet [planet]' . $this->planetService->getPlanetId() . '[/planet]',
        ];
        $retVm = GameMessageFactory::createGameMessage($retMsg);
        $this->assertStringContainsString('sur planète ', strtolower($retVm->getBody()));
        $this->assertStringNotContainsString('sur planet ', strtolower($retVm->getBody()));

        app()->setLocale('en');
    }

    /**
     * Test that expedition arrivals without espionage probe do not attach logbook entry.
     */
    public function testExpeditionArrivalWithoutProbeOmitsLogbook(): void
    {
        $objectService = resolve(ObjectService::class);

        $units = new UnitCollection();
        $units->addUnit($objectService->getUnitObjectByMachineName('large_cargo'), 5);

        $coords = $this->planetService->getPlanetCoordinates();

        // Dispatch expedition without probe
        $this->sendMissionToPosition16($units, new Resources(0, 0, 0, 0));

        // Fast-forward past arrival and holding duration
        $this->travel(10)->hours();
        $this->get('/overview');

        // Check depletion was recorded
        $depletionRecord = ExpeditionDepletion::where('galaxy', $coords->galaxy)->where('system', $coords->system)->first();
        $this->assertNotNull($depletionRecord);
        $this->assertEquals(1, $depletionRecord->visits_count);

        // Check message body does NOT contain logbook
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $expeditionKeys = GameMessageFactory::GetGameMessageKeysByTab('fleets', 'expeditions');
        $message = Message::where('user_id', $player->getId())
            ->whereIn('key', $expeditionKeys)
            ->orderBy('id', 'desc')
            ->first();

        $this->assertNotNull($message);
        $this->assertArrayNotHasKey('depletion_logbook', $message->params);
        $messageViewModel = GameMessageFactory::createGameMessage($message);
        $this->assertStringNotContainsString('logbook', strtolower($messageViewModel->getBody()));
        $this->assertStringNotContainsString('journal de bord', strtolower($messageViewModel->getBody()));
    }

    /**
     * Test that the galaxy view renders the slot 16 depletion badge.
     */
    public function testGalaxyViewRendersSlot16DepletionBadge(): void
    {
        $response = $this->get('/galaxy');
        $response->assertStatus(200);
        $response->assertSee('slot16DepletionBadge');
        $response->assertSee('Pristine sector');
    }
}

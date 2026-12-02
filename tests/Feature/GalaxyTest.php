<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use OGame\Enums\AllianceClass;
use OGame\Enums\LifeformType;
use OGame\Models\Alliance;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Resources;
use OGame\Services\DebrisFieldService;
use OGame\Services\LifeformService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

/**
 * Test that the galaxy page works as expected.
 */
class GalaxyTest extends IsolatedAccountTestCase
{
    /**
     * Verify that debris fields are shown on the galaxy page.
     */
    public function testGalaxyDebrisFieldShown(): void
    {
        $coordinates = $this->planetService->getPlanetCoordinates();

        // Add debris field to the current planet.
        $debrisField = resolve(DebrisFieldService::class);
        $debrisField->loadOrCreateForCoordinates($coordinates);
        $debrisField->appendResources(new Resources(5555, 6666, 7777, 0));
        $debrisField->save();

        // Request overview page first to make sure the csrf_token is set.
        $response = $this->get('/');

        // Request the galaxy page AJAX call for current coordinates.
        // POST to http://localhost/ajax/galaxy with data:
        // galaxy = current galaxy
        // system = current system
        $response = $this->post('ajax/galaxy', [
            '_token' => csrf_token(),
            'galaxy' => $coordinates->galaxy,
            'system' => $coordinates->system,
        ]);

        $responseContent = $response->getContent();
        if ($response->status() !== 200 || ($responseContent !== false && stristr($responseContent, 'debris_1') === false)) {
            // Include HTML error message (first 2k chars)
            $customMessage = 'Galaxy page does not contain debris field.';
            if (!empty($responseContent)) {
                $customMessage .= "\nGalaxy ajax response: " . substr($responseContent, 0, 2000);
            }
            $this->fail($customMessage);
        }

        // Check that the response contains the debris field by checking for the name and resource amounts.
        $response->assertSeeText('debris_1');
        $response->assertSeeText('5555');
        $response->assertSeeText('6666');
        $response->assertSeeText('7777');
    }

    /**
     * Verify galaxy AJAX returns real fleet slot counts from the player.
     */
    public function testGalaxyAjaxReturnsRealFleetSlots(): void
    {
        $coordinates = $this->planetService->getPlanetCoordinates();
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player, 'Player not found');

        $this->get('/');

        $response = $this->post('ajax/galaxy', [
            '_token' => csrf_token(),
            'galaxy' => $coordinates->galaxy,
            'system' => $coordinates->system,
        ]);

        $response->assertOk();
        $response->assertJsonPath('system.usedFleetSlots', $player->getFleetSlotsInUse());
        $response->assertJsonPath('system.maximumFleetSlots', $player->getFleetSlotsMax());
        $response->assertJsonPath('system.canFly', true);
        $response->assertJsonPath('system.hasAdmiral', $player->hasAdmiral());
        $response->assertJsonPath('system.isOutlaw', $player->isOutlaw());

        $galaxyContent = $response->json('system.galaxyContent');
        $this->assertIsArray($galaxyContent);
        $found = false;
        foreach ($galaxyContent as $row) {
            if (isset($row['player']) && $row['player']['playerId'] === $player->getId()) {
                $this->assertArrayHasKey('rank', $row['player']);
                $this->assertArrayHasKey('hasRank', $row['player']['rank']);
                $this->assertArrayHasKey('rankClass', $row['player']['rank']);
                $this->assertArrayHasKey('rankTitle', $row['player']['rank']);
                $this->assertArrayHasKey('isOutlaw', $row['player']);
                $found = true;
                break;
            }
        }
        $this->assertTrue($found, 'Current player row not found in galaxy content');
    }

    /**
     * Verify canFly is false when all fleet slots are in use.
     */
    public function testGalaxyAjaxCanFlyFalseWhenSlotsFull(): void
    {
        $this->playerSetResearchLevel('computer_technology', 0);

        $coordinates = $this->planetService->getPlanetCoordinates();
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player, 'Player not found');

        // Fill the only available fleet slot with an active mission.
        $mission = new FleetMission();
        $mission->user_id = $player->getId();
        $mission->planet_id_from = $this->planetService->getPlanetId();
        $mission->galaxy_from = $coordinates->galaxy;
        $mission->system_from = $coordinates->system;
        $mission->position_from = $coordinates->position;
        $mission->type_from = PlanetType::Planet->value;
        $mission->galaxy_to = $coordinates->galaxy;
        $mission->system_to = $coordinates->system;
        $mission->position_to = $coordinates->position;
        $mission->type_to = PlanetType::Planet->value;
        $mission->mission_type = 3;
        $mission->time_departure = (int) Date::now()->timestamp;
        $mission->time_arrival = (int) Date::now()->addHour()->timestamp;
        $mission->processed = 0;
        $mission->processed_hold = 0;
        $mission->canceled = 0;
        $mission->small_cargo = 1;
        $mission->save();

        $this->assertEquals(1, $player->getFleetSlotsInUse());
        $this->assertEquals(1, $player->getFleetSlotsMax());

        $this->get('/');

        $response = $this->post('ajax/galaxy', [
            '_token' => csrf_token(),
            'galaxy' => $coordinates->galaxy,
            'system' => $coordinates->system,
        ]);

        $response->assertOk();
        $response->assertJsonPath('system.usedFleetSlots', 1);
        $response->assertJsonPath('system.maximumFleetSlots', 1);
        $response->assertJsonPath('system.canFly', false);
    }

    /**
     * Verify empty-slot colonisation tooltip warns about missing astrophysics and disables the link.
     */
    public function testGalaxyColoniseTooltipShowsAstrophysicsWarning(): void
    {
        $this->playerSetResearchLevel('astrophysics', 0);
        $this->planetAddUnit('colony_ship', 1);

        $coordinates = $this->planetService->getPlanetCoordinates();

        $this->get('/');

        $response = $this->post('ajax/galaxy', [
            '_token' => csrf_token(),
            'galaxy' => $coordinates->galaxy,
            'system' => $coordinates->system,
        ]);

        $response->assertOk();
        $response->assertJsonPath('system.canColonize', false);

        $galaxyContent = $response->json('system.galaxyContent');
        $this->assertIsArray($galaxyContent);

        $emptySlot = null;
        foreach ($galaxyContent as $row) {
            if (($row['positionFilters'] ?? null) === 'empty_filter') {
                $emptySlot = $row;
                break;
            }
        }

        $this->assertNotNull($emptySlot, 'Expected an empty galaxy slot for colonisation tooltip assertion.');

        $coloniseMission = null;
        foreach ($emptySlot['availableMissions'] as $mission) {
            if (($mission['missionType'] ?? null) === 7) {
                $coloniseMission = $mission;
                break;
            }
        }

        $this->assertNotNull($coloniseMission, 'Expected a colonisation mission on the empty slot.');
        $this->assertSame('#', $coloniseMission['link']);
        $this->assertStringContainsString(__('t_ingame.galaxy.astro_required'), $coloniseMission['description']);
    }

    /**
     * Verify galaxy colonisation is disabled and warns when planet cap is reached (#1516).
     */
    public function testGalaxyColoniseDisabledWhenAtMaxPlanetCap(): void
    {
        // AccountTestCase creates 2 planets; Astrophysics 1 caps max planets at 2 while allowing slots 4-12.
        $this->playerSetResearchLevel('astrophysics', 1);
        $this->planetAddUnit('colony_ship', 1);

        $coordinates = $this->planetService->getPlanetCoordinates();

        $this->get('/');

        $response = $this->post('ajax/galaxy', [
            '_token' => csrf_token(),
            'galaxy' => $coordinates->galaxy,
            'system' => $coordinates->system,
        ]);

        $response->assertOk();
        $response->assertJsonPath('system.canColonize', false);

        $galaxyContent = $response->json('system.galaxyContent');
        $this->assertIsArray($galaxyContent);

        $emptySlot = null;
        foreach ($galaxyContent as $row) {
            $position = (int) ($row['position'] ?? 0);
            if (($row['positionFilters'] ?? null) === 'empty_filter' && $position >= 4 && $position <= 12) {
                $emptySlot = $row;
                break;
            }
        }

        $this->assertNotNull($emptySlot, 'Expected an empty galaxy slot in positions 4-12.');

        $coloniseMission = null;
        foreach ($emptySlot['availableMissions'] as $mission) {
            if (($mission['missionType'] ?? null) === 7) {
                $coloniseMission = $mission;
                break;
            }
        }

        $this->assertNotNull($coloniseMission, 'Expected a colonisation mission on the empty slot.');
        $this->assertSame('#', $coloniseMission['link']);
        $this->assertStringContainsString(__('t_ingame.galaxy.astro_required'), $coloniseMission['description']);

        // Raising Astrophysics to level 3 lifts max planet cap to 3 (> 2 planets), enabling colonisation.
        $this->playerSetResearchLevel('astrophysics', 3);

        $unlockedResponse = $this->post('ajax/galaxy', [
            '_token' => csrf_token(),
            'galaxy' => $coordinates->galaxy,
            'system' => $coordinates->system,
        ]);

        $unlockedResponse->assertOk();
        $unlockedResponse->assertJsonPath('system.canColonize', true);
    }

    /**
     * Verify galaxy system action buttons reflect prerequisites and validate backend endpoints.
     */
    public function testGalaxySystemButtonsRequirePrerequisitesAndWorkWhenUnlocked(): void
    {
        $coordinates = $this->planetService->getPlanetCoordinates();
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $user = $player->getUser();

        $this->get('/');

        // 1. Fresh account lacks Researcher phalanx, Commanding Staff/Warrior, and Ambassador tech.
        $lockedAjax = $this->post('ajax/galaxy', [
            '_token' => csrf_token(),
            'galaxy' => $coordinates->galaxy,
            'system' => $coordinates->system,
        ]);
        $lockedAjax->assertOk();
        $lockedAjax->assertJsonPath('system.canSystemPhalanx', false);
        $lockedAjax->assertJsonPath('system.canSystemEspionage', false);
        $lockedAjax->assertJsonPath('system.canSendSystemDiscovery', false);
        $lockedAjax->assertJsonPath('system.hasResearcherAlliance', false);
        $lockedAjax->assertJsonPath('system.hasSpySystemUnlock', false);
        $lockedAjax->assertJsonPath('system.hasAmbassadorTech', false);

        $this->post('/ajax/galaxy/discover-system', [
            '_token' => csrf_token(),
            'galaxy' => $coordinates->galaxy,
            'system' => $coordinates->system,
        ])->assertOk()->assertJsonPath('response.success', false);

        $this->post('/ajax/galaxy/spy-system', [
            '_token' => csrf_token(),
            'galaxy' => $coordinates->galaxy,
            'system' => $coordinates->system,
        ])->assertOk()->assertJsonPath('success', false)->assertJsonPath('count', 0);

        $this->post('/ajax/phalanx/scan-system', [
            '_token' => csrf_token(),
            'galaxy' => $coordinates->galaxy,
            'system' => $coordinates->system,
        ])->assertOk()->assertJsonPath('is_error', true);

        // 2. Unlock Ambassador tech + resources and verify discover-system dispatches missions.
        $lifeformService = resolve(LifeformService::class);
        $planetModel = $this->planetService->getPlanet();
        $lifeformService->chooseSpecies($planetModel, LifeformType::HUMANS);
        $lifeformService->upgradeBuilding($planetModel, 11101);
        $lifeformService->upgradeBuilding($planetModel, 11101);
        $lifeformService->upgradeBuilding($planetModel, 11102);
        $lifeformService->upgradeBuilding($planetModel, 11102);
        $lifeformService->upgradeTech($planetModel, 1);

        $this->planetAddResources(new Resources(500_000, 200_000, 100_000, 0));

        $unlockedDiscoveryAjax = $this->post('ajax/galaxy', [
            '_token' => csrf_token(),
            'galaxy' => $coordinates->galaxy,
            'system' => $coordinates->system,
        ]);
        $unlockedDiscoveryAjax->assertOk();
        $unlockedDiscoveryAjax->assertJsonPath('system.hasAmbassadorTech', true);
        $unlockedDiscoveryAjax->assertJsonPath('system.canSendSystemDiscovery', true);

        $discoverSystemResp = $this->post('/ajax/galaxy/discover-system', [
            '_token' => csrf_token(),
            'galaxy' => $coordinates->galaxy,
            'system' => $coordinates->system,
        ]);
        $discoverSystemResp->assertOk();
        $discoverSystemResp->assertJsonPath('response.success', true);
        $discoverSystemResp->assertJsonPath('response.discoveryCount', 15);
        $this->assertCount(15, $discoverSystemResp->json('response.sentToCoordinates'));

        // 3. Grant Commanding Staff + probes + slot headroom and Researcher alliance class.
        $future = Date::now()->addDays(7);
        $user->officer_commander_until = $future;
        $user->officer_admiral_until = $future;
        $user->officer_engineer_until = $future;
        $user->officer_geologist_until = $future;
        $user->officer_technocrat_until = $future;

        $alliance = Alliance::create([
            'alliance_name' => 'Researcher Test ' . uniqid(),
            'alliance_tag' => 'RT' . random_int(10, 99),
            'founder_user_id' => $user->id,
            'alliance_class' => AllianceClass::RESEARCHER,
        ]);
        $user->alliance_id = $alliance->id;
        $user->save();

        // Clear test discovery missions so fleet slots are free for system espionage check.
        FleetMission::where('user_id', $user->id)->where('mission_type', 18)->delete();
        PlayerService::clearFleetSlotCache($user->id);

        $this->planetService->reloadPlanet();
        $this->planetAddUnit('espionage_probe', 10);

        // Reload galaxy/ajax after Researcher alliance + Commanding Staff + probes
        $spyAjax = $this->post('ajax/galaxy', [
            '_token' => csrf_token(),
            'galaxy' => $coordinates->galaxy,
            'system' => $coordinates->system,
        ]);
        $spyAjax->assertOk();
        $spyAjax->assertJsonPath('system.hasResearcherAlliance', true);
        $spyAjax->assertJsonPath('system.hasSpySystemUnlock', true);
        $spyAjax->assertJsonPath('system.canSystemEspionage', true);

        // Verify French LocalizationStrings do not get overwritten by eventlist AJAX
        $this->withSession(['locale' => 'fr']);
        app()->setLocale('fr');
        $eventListResp = $this->get('/ajax/fleet/eventlist/fetch');
        $eventListResp->assertOk();
        $eventListResp->assertSee('"yes":"Oui"', false);
        $eventListResp->assertSee('"no":"Non"', false);
        $eventListResp->assertDontSee('"yes":"yes"', false);

        // Sensor Phalanx unit check via direct ObjectService ensures class exists cleanly
        $this->assertSame('sensor_phalanx', ObjectService::getObjectByMachineName('sensor_phalanx')->machine_name);
    }
}

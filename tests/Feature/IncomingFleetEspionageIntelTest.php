<?php

namespace Tests\Feature;

use Illuminate\Testing\TestResponse;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Tests\FleetDispatchTestCase;

/**
 * Tests that foreign incoming fleet details in the event list are limited
 * by the viewing player's Espionage Technology level (issue #668).
 */
class IncomingFleetEspionageIntelTest extends FleetDispatchTestCase
{
    protected int $missionType = 1;

    protected string $missionName = 'Attack';

    protected function basicSetup(): void
    {
        $this->planetAddUnit('light_fighter', 20);
        $this->playerSetResearchLevel('computer_technology', 1);

        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 8);
        $settingsService->set('fleet_speed_war', 1);
        $settingsService->set('fleet_speed_holding', 1);
        $settingsService->set('fleet_speed_peaceful', 1);
        $settingsService->set('attack_block_until', 0);

        $this->planetAddResources(new Resources(0, 0, 1000000, 0));
    }

    protected function tearDown(): void
    {
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('attack_block_until', 0);
        parent::tearDown();
    }

    /**
     * At espionage 0, defender sees the attack but no ship count or composition.
     */
    public function testEspionageLevelZeroHidesFleetComposition(): void
    {
        $response = $this->fetchDefenderEventListWithIncomingAttack(0, 13);

        $response->assertStatus(200);
        $response->assertSee('Attack');
        $response->assertDontSee('Light Fighter');
        $response->assertDontSee('Shipment');
        $content = $response->getContent() ?: '';
        $this->assertStringNotContainsString('class=&quot;fleetinfo&quot;', $content);
        // detailsFleet span should be empty (no total count)
        $this->assertMatchesRegularExpression('/class="detailsFleet">\s*<span><\/span>/', $content);
    }

    /**
     * At espionage 2, defender sees total ship count but not ship types/amounts.
     */
    public function testEspionageLevelTwoShowsTotalCountOnly(): void
    {
        $response = $this->fetchDefenderEventListWithIncomingAttack(2, 13);

        $response->assertStatus(200);
        $response->assertSee('Attack');
        $content = $response->getContent() ?: '';
        $this->assertMatchesRegularExpression('/class="detailsFleet">\s*<span>13<\/span>/', $content);
        $response->assertDontSee('Light Fighter');
        $response->assertDontSee('Shipment');
    }

    /**
     * At espionage 4, defender sees ship types with "?" amounts, not real counts.
     */
    public function testEspionageLevelFourShowsShipTypesWithoutAmounts(): void
    {
        $response = $this->fetchDefenderEventListWithIncomingAttack(4, 13);

        $response->assertStatus(200);
        $response->assertSee('Attack');
        $response->assertSee('Light Fighter');
        // Tooltip HTML is entity-encoded inside the title attribute
        $response->assertSeeHtml('class=&quot;value&quot;&gt;?&lt;/td&gt;');
        $response->assertDontSeeHtml('class=&quot;value&quot;&gt;13&lt;/td&gt;');
        $response->assertDontSee('Shipment');
    }

    /**
     * At espionage 8, defender sees exact per-type counts (still no shipment).
     */
    public function testEspionageLevelEightShowsFullComposition(): void
    {
        $response = $this->fetchDefenderEventListWithIncomingAttack(8, 13);

        $response->assertStatus(200);
        $response->assertSee('Attack');
        $response->assertSee('Light Fighter');
        $response->assertSeeHtml('class=&quot;value&quot;&gt;13&lt;/td&gt;');
        $response->assertDontSee('Shipment');
    }

    /**
     * Own outgoing fleets always show full composition even with espionage 0.
     */
    public function testOwnFleetAlwaysShowsFullDetailsAtEspionageZero(): void
    {
        $this->basicSetup();
        $this->playerSetResearchLevel('espionage_technology', 0);

        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 3);
        $this->sendMissionToOtherPlayerPlanet($unitCollection, new Resources(0, 0, 0, 0));

        $response = $this->get('/ajax/fleet/eventlist/fetch');
        $response->assertStatus(200);
        $response->assertSee('Light Fighter');
        $response->assertSeeHtml('class=&quot;value&quot;&gt;3&lt;/td&gt;');
        $response->assertSee('Shipment');
    }

    /**
     * Issue #1216: Test that the event list distinguishes between own fleets and hostile fleets in tooltips and CSS.
     */
    public function testFleetEventsTooltipDistinguishesOwnFromHostileFleet(): void
    {
        $this->basicSetup();

        $defenderUser = User::factory()->create();
        $defenderPlanet = $this->createPlanetAtSafeCoordinate($defenderUser->id);

        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 5);
        $this->dispatchFleet($defenderPlanet->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);

        // 1. As the attacker (sender), event list shows "Own fleet"
        $attackerResponse = $this->get('/ajax/fleet/eventlist/fetch');
        $attackerResponse->assertStatus(200);
        $attackerResponse->assertSeeHtml('title="Own fleet | Attack"');
        $attackerResponse->assertDontSeeHtml('title="Hostile fleet | Attack"');
        $attackerResponse->assertSeeHtml('class="friendly textBeefy"');

        // 2. Switch to defender, event list must show "Hostile fleet" and NOT "Own fleet"
        $this->currentUserId = $defenderUser->id;
        $this->actingAs(User::findOrFail($this->currentUserId));
        app()->forgetInstance(PlayerService::class);

        $defenderResponse = $this->get('/ajax/fleet/eventlist/fetch');
        $defenderResponse->assertStatus(200);
        $defenderResponse->assertSeeHtml('title="Hostile fleet | Attack"');
        $defenderResponse->assertDontSeeHtml('title="Own fleet | Attack"');
        $defenderResponse->assertSeeHtml('class="hostile textBeefy"');
        $defenderResponse->assertDontSeeHtml('class="friendly textBeefy"');
    }

    /**
     * Send an attack from the current user to a freshly created defender planet,
     * then fetch the event list as that defender with the given espionage level.
     *
     * Uses a brand-new defender so leftover missions from other tests cannot
     * pollute the event list (e.g. prior attackers reused as foreign targets).
     */
    private function fetchDefenderEventListWithIncomingAttack(int $defenderEspionageLevel, int $shipCount): TestResponse
    {
        $this->basicSetup();

        $defenderUser = User::factory()->create();
        $defenderPlanet = $this->createPlanetAtSafeCoordinate($defenderUser->id);

        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), $shipCount);
        $this->dispatchFleet($defenderPlanet->getPlanetCoordinates(), $unitCollection, new Resources(0, 0, 0, 0), PlanetType::Planet);

        $defenderPlayer = resolve(PlayerServiceFactory::class)->make($defenderUser->id, true);
        $defenderPlayer->setResearchLevel('espionage_technology', $defenderEspionageLevel);

        // Switch auth context to the defender so event list is built for them.
        $this->currentUserId = $defenderUser->id;
        $this->actingAs(User::findOrFail($this->currentUserId));
        app()->forgetInstance(PlayerService::class);

        return $this->get('/ajax/fleet/eventlist/fetch');
    }
}

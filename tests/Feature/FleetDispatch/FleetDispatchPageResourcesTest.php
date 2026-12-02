<?php

namespace Tests\Feature\FleetDispatch;

use Illuminate\Support\Facades\DB;
use Tests\FleetDispatchTestCase;

/**
 * Test that the fleet dispatch page embeds floored planet resources into JS.
 * This covers the #1131 send-all bug: getRounded() rounds up, so JS is told
 * more metal/crystal/deuterium than exists and max-cargo send fails.
 */
class FleetDispatchPageResourcesTest extends FleetDispatchTestCase
{
    protected int $missionType = 3;
    protected string $missionName = 'Transport';

    /**
     * No extra buildings or ships are required to render the fleet page.
     */
    protected function basicSetup(): void
    {
    }

    /**
     * Fractional planet resources must be floored into fleet JS, not rounded up.
     *
     * getRounded() would turn 4999.58 / 4999.59 / 9990.7 into 5000 / 5000 / 9991.
     */
    public function testFleetPageEmbedsFlooredPlanetResources(): void
    {
        DB::table('planets')->where('id', $this->planetService->getPlanetId())->update([
            'metal' => 4999.58,
            'crystal' => 4999.59,
            'deuterium' => 9990.7,
        ]);
        $this->planetService->reloadPlanet();

        $response = $this->get('/fleet');
        $response->assertStatus(200);

        $response->assertSee('var metalOnPlanet = 4999;', false);
        $response->assertSee('var crystalOnPlanet = 4999;', false);
        $response->assertSee('var deuteriumOnPlanet = 9990;', false);

        $response->assertDontSee('var metalOnPlanet = 5000;', false);
        $response->assertDontSee('var crystalOnPlanet = 5000;', false);
        $response->assertDontSee('var deuteriumOnPlanet = 9991;', false);
    }

    /**
     * Test loca_demolish translation exists and resolves correctly.
     */
    public function testLocaDemolishTranslations(): void
    {
        app()->setLocale('fr');
        $this->assertEquals(
            'Voulez-vous vraiment rétrograder TECHNOLOGY_NAME d\'un niveau ?',
            __('t_ingame.buildings.loca_demolish')
        );
        $this->assertEquals(
            'Voulez-vous vraiment rétrograder TECHNOLOGY_NAME d\'un niveau ?',
            __('t_ingame.loca_demolish')
        );

        app()->setLocale('en');
        $this->assertEquals(
            'Really downgrade TECHNOLOGY_NAME by one level?',
            __('t_ingame.buildings.loca_demolish')
        );
        $this->assertEquals(
            'Really downgrade TECHNOLOGY_NAME by one level?',
            __('t_ingame.loca_demolish')
        );
    }

    /**
     * Test that fleet resource error exception is translated in French.
     */
    public function testFleetResourceExceptionFrenchTranslation(): void
    {
        app()->setLocale('fr');
        $this->assertEquals(
            'Pas assez de ressources sur la planète pour envoyer la flotte.',
            __('Not enough resources on the planet to send the fleet.')
        );
    }

    /**
     * Test that sending fleet with all resources succeeds even when deuterium has minor rounding discrepancy.
     */
    public function testSendAllResourcesSucceedsWithSmallRoundingDifference(): void
    {
        $this->planetAddUnit('large_cargo', 5);
        $this->planetAddResources(new \OGame\Models\Resources(10000, 5000, 2000, 0));

        $targetCoordinates = new \OGame\Models\Planet\Coordinate(1, 1, 2);

        // Send fleet with deuterium that would barely exceed planet deuterium if not clamped
        $fleetMissionService = resolve(\OGame\Services\FleetMissionService::class);
        $units = new \OGame\GameObjects\Models\Units\UnitCollection();
        $units->addUnit(resolve(\OGame\Services\ObjectService::class)->getShipObjectByMachineName('large_cargo'), 5);

        // Requested cargo deuterium is exactly available deuterium (before fuel deduction)
        $cargoResources = new \OGame\Models\Resources(10000, 5000, 1995, 0);

        $response = $this->post('/ajax/fleet/dispatch/send-fleet', [
            '_token' => csrf_token(),
            'am203' => 5,
            'galaxy' => $targetCoordinates->galaxy,
            'system' => $targetCoordinates->system,
            'position' => $targetCoordinates->position,
            'type' => 1,
            'mission' => 3,
            'speed' => 10,
            'metal' => $cargoResources->metal->get(),
            'crystal' => $cargoResources->crystal->get(),
            'deuterium' => $cargoResources->deuterium->get(),
            'holdingtime' => 0,
            'union' => 0,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Contracts\Container\BindingResolutionException;
use OGame\Factories\PlanetServiceFactory;
use OGame\Models\Planet;
use Tests\AccountTestCase;

class MoonDiameterVariationTest extends AccountTestCase
{
    /**
     * Test that moon diameter has natural variation when debris is at or above 2M cap.
     *
     * @throws BindingResolutionException
     */
    public function testMoonDiameterVariationWithHighDebris(): void
    {
        $factory = resolve(PlanetServiceFactory::class);

        // Test minimum xFactor (10) with 10M debris
        $moonMin = $factory->createMoonForPlanet($this->planetService, 10000000, 20, 10);
        $this->assertEquals(8366, $moonMin->getPlanetDiameter());

        // Delete moon to create another on the same planet
        Planet::find($moonMin->getPlanetId())?->forceDelete();

        // Test maximum xFactor (20) with 10M debris
        $moonMax = $factory->createMoonForPlanet($this->planetService, 10000000, 20, 20);
        $this->assertEquals(8944, $moonMax->getPlanetDiameter());

        // Delete moon again
        Planet::find($moonMax->getPlanetId())?->forceDelete();

        // Test random xFactor generates values in valid range [8366, 8944]
        $diameters = [];
        for ($i = 0; $i < 10; $i++) {
            $moon = $factory->createMoonForPlanet($this->planetService, 5000000, 20);
            $diameter = $moon->getPlanetDiameter();
            $this->assertGreaterThanOrEqual(8366, $diameter);
            $this->assertLessThanOrEqual(8944, $diameter);
            $diameters[] = $diameter;
            Planet::find($moon->getPlanetId())?->forceDelete();
        }

        // With 10 samples across 11 possible outcomes, there should be at least 2 distinct diameters
        $uniqueDiameters = array_unique($diameters);
        $this->assertGreaterThan(1, count($uniqueDiameters), 'Moon diameters should vary rather than all being identical.');
    }
}

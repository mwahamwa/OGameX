<?php

namespace Tests\Feature;

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use Modules\Bots\Services\BotFleetsaveService;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

/**
 * Tests for Bot Fleetsave Service v2 (Contextual, Emergency & Night-Time).
 */
class BotV2FleetsaveTest extends IsolatedAccountTestCase
{
    public function test_incoming_threat_detection(): void
    {
        $attacker = User::factory()->create();
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();
        $coords = $planet->getPlanetCoordinates();

        $fleetsaveService = resolve(BotFleetsaveService::class);

        // No threats initially
        $initialThreat = $fleetsaveService->getIncomingThreat($planet);
        $this->assertNull($initialThreat);

        // Create an incoming hostile attack arriving in 10 minutes (600s)
        $mission = new FleetMission();
        $mission->user_id = $attacker->id;
        $mission->galaxy_from = 1;
        $mission->system_from = 200;
        $mission->position_from = 1;
        $mission->type_from = 1;
        $mission->galaxy_to = $coords->galaxy;
        $mission->system_to = $coords->system;
        $mission->position_to = $coords->position;
        $mission->planet_id_to = $planet->getPlanetId();
        $mission->type_to = $planet->getPlanetType()->value;
        $mission->mission_type = 1; // Attack
        $mission->time_arrival = time() + 600;
        $mission->time_departure = time();
        $mission->processed = 0;
        $mission->canceled = 0;
        $mission->save();

        $threat = $fleetsaveService->getIncomingThreat($planet);
        $this->assertNotNull($threat);
        $this->assertEquals($mission->id, $threat['mission_id']);
        $this->assertLessThanOrEqual(600, $threat['seconds_until_impact']);
    }

    public function test_ghost_debris_fleetsave_selected_from_moon_with_recycler(): void
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();
        $coords = $planet->getPlanetCoordinates();

        $fleetsaveService = resolve(BotFleetsaveService::class);

        // Ships collection containing a recycler
        $ships = new UnitCollection();
        $ships->addUnit(ObjectService::getUnitObjectByMachineName('recycler'), 2);
        $ships->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 5);

        // 1. When originating from a moon with a recycler: selects ghost debris fleetsave
        $moonMock = $this->createMock(PlanetService::class);
        $moonMock->method('isMoon')->willReturn(true);
        $moonMock->method('getPlanetCoordinates')->willReturn($coords);

        $moonDestination = $fleetsaveService->determineBestFleetsaveDestination(
            $playerService,
            $moonMock,
            $ships,
            true
        );

        $this->assertNotNull($moonDestination);
        $expectedDebrisPos = ($coords->position > 1) ? ($coords->position - 1) : 2;
        $this->assertEquals($expectedDebrisPos, $moonDestination['coordinate']->position);
        $this->assertEquals(PlanetType::DebrisField, $moonDestination['target_type']);
        $this->assertEquals(8, $moonDestination['mission_type']); // Recycle

        // 2. When originating from a standard planet with a second colony: selects Deploy (mission 4)
        $planetDestination = $fleetsaveService->determineBestFleetsaveDestination(
            $playerService,
            $planet,
            $ships,
            true
        );

        $this->assertNotNull($planetDestination);
        $this->assertEquals(4, $planetDestination['mission_type']); // Deploy
    }

    public function test_night_fleetsave_eligibility(): void
    {
        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();
        $fleetsaveService = resolve(BotFleetsaveService::class);

        $ships = new UnitCollection();
        $ships->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 10);

        // Test during night hour: 02:00
        Date::setTestNow(Date::parse('2026-06-15 02:30:00'));
        $this->assertTrue($fleetsaveService->isNightFleetsaveEligible($planet, $ships));

        // Test during day hour: 14:00
        Date::setTestNow(Date::parse('2026-06-15 14:30:00'));
        $this->assertFalse($fleetsaveService->isNightFleetsaveEligible($planet, $ships));

        Date::setTestNow(); // Reset time mock
    }

    /**
     * Test that fleetsave skips expedition fallback cleanly when astrophysics is 0 without logging FLEETSAVE_V2_DISPATCH_ERROR.
     */
    public function testProcessFleetsaveSkipsExpeditionWithoutAstrophysicsWithoutError(): void
    {
        Planet::where('user_id', $this->currentUserId)
            ->where('id', '!=', $this->planetService->getPlanetId())
            ->delete();

        $this->playerSetResearchLevel('astrophysics', 0);
        $this->planetAddUnit('light_fighter', 10);
        $this->planetAddResources(new Resources(0, 0, 50000, 0));

        $playerService = resolve(PlayerServiceFactory::class)->make($this->currentUserId, true);
        $planet = $playerService->planets->current();
        $coords = $planet->getPlanetCoordinates();

        $attacker = User::factory()->create();
        $mission = new FleetMission();
        $mission->user_id = $attacker->id;
        $mission->galaxy_from = 1;
        $mission->system_from = 200;
        $mission->position_from = 1;
        $mission->type_from = 1;
        $mission->galaxy_to = $coords->galaxy;
        $mission->system_to = $coords->system;
        $mission->position_to = $coords->position;
        $mission->planet_id_to = $planet->getPlanetId();
        $mission->type_to = $planet->getPlanetType()->value;
        $mission->mission_type = 1;
        $mission->time_arrival = (int) Date::now()->timestamp + 600;
        $mission->time_departure = (int) Date::now()->timestamp;
        $mission->processed = 0;
        $mission->canceled = 0;
        $mission->save();

        $fleetsaveErrors = [];
        Log::listen(function (MessageLogged $event) use (&$fleetsaveErrors): void {
            if (str_contains($event->message, 'FLEETSAVE_V2_DISPATCH_ERROR')) {
                $fleetsaveErrors[] = $event->message;
            }
        });

        $fleetsaveService = resolve(BotFleetsaveService::class);
        $dispatched = $fleetsaveService->processFleetsave($playerService, $planet);

        $this->assertFalse($dispatched);
        $this->assertSame([], $fleetsaveErrors);
        $expeditionExists = FleetMission::where('user_id', $this->currentUserId)
            ->where('mission_type', 15)
            ->exists();
        $this->assertFalse($expeditionExists);
    }
}

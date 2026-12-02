<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\BattleReport;
use OGame\Models\FleetMission;
use OGame\Models\Message;
use OGame\Models\Resources;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use Tests\FleetDispatchTestCase;

class HonorPointsCombatTest extends FleetDispatchTestCase
{
    protected int $missionType = 1;
    protected string $missionName = 'Attack';

    private function planetPlayer(): PlayerService
    {
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Planet has no player.');
        }

        return $player;
    }

    protected function basicSetup(): void
    {
        $this->planetAddResources(new Resources(100000, 100000, 100000, 0));
        $this->planetAddUnit('cruiser', 10);
        $this->planetAddUnit('large_cargo', 50);
        $this->playerSetResearchLevel('combustion_drive', 5);
        $this->playerSetResearchLevel('impulse_drive', 5);
        $this->playerSetResearchLevel('weapon_technology', 5);
        $this->playerSetResearchLevel('shielding_technology', 5);
        $this->playerSetResearchLevel('armor_technology', 5);
    }

    public function testAttackHonorableTargetAwardsHonorPoints(): void
    {
        $this->basicSetup();

        // Send fleet to attack foreign planet
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('cruiser'), 5);

        $foreignPlanet = $this->sendMissionToOtherPlayerCleanPlanet($unitCollection, new Resources(0, 0, 0, 0));
        $foreignPlayer = $foreignPlanet->getPlayer();
        if ($foreignPlayer === null) {
            $this->fail('Foreign planet has no player.');
        }

        // Set defender as outlaw / bandit to ensure honorable target
        $foreignUser = $foreignPlayer->getUser();
        $foreignUser->honor_points = -600;
        $foreignUser->time = (string) now()->timestamp;
        $foreignUser->save();

        // Give defender some light fighters to destroy
        $foreignPlanet->addUnit('light_fighter', 10);
        $foreignPlanet->save();

        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()]);
        $mission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        $this->assertNotNull($mission);

        // Advance time to arrival
        $this->travelTo(Date::createFromTimestamp($mission->time_arrival + 10));
        $this->get('/overview')->assertStatus(200);

        // Check that attacker gained honor points
        $attackerUser = $this->planetPlayer()->getUser()->fresh();
        $this->assertNotNull($attackerUser);
        $this->assertGreaterThan(0, $attackerUser->honor_points);

        // Check battle report
        $messageAttacker = Message::where('user_id', $this->planetPlayer()->getId())
            ->where('key', 'battle_report')
            ->orderByDesc('id')
            ->first();
        $this->assertNotNull($messageAttacker);

        $battleReport = BattleReport::find($messageAttacker->battle_report_id);
        $this->assertNotNull($battleReport);
        $this->assertNotNull($battleReport->general['honor'] ?? null);
        $this->assertGreaterThan(0, $battleReport->attacker['honor_points'] ?? 0);
    }

    public function testBanditTargetLootIs100Percent(): void
    {
        $this->basicSetup();

        // Send large cargos to carry loot
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 20);

        $foreignPlanet = $this->sendMissionToOtherPlayerCleanPlanet($unitCollection, new Resources(0, 0, 0, 0));
        $foreignPlayer = $foreignPlanet->getPlayer();
        if ($foreignPlayer === null) {
            $this->fail('Foreign planet has no player.');
        }

        // Set defender as outlaw / bandit
        $foreignUser = $foreignPlayer->getUser();
        $foreignUser->honor_points = -600;
        $foreignUser->time = (string) now()->timestamp;
        $foreignUser->save();

        // Put 100,000 metal on defender planet
        DB::table('planets')
            ->where('id', $foreignPlanet->getPlanetId())
            ->update(['metal' => 100000, 'crystal' => 0, 'deuterium' => 0]);

        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()]);
        $mission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        $this->assertNotNull($mission);

        // Advance time to arrival
        $this->travelTo(Date::createFromTimestamp($mission->time_arrival + 10));
        $this->get('/overview')->assertStatus(200);

        // Return mission should have 100% of 100,000 metal = 100,000 metal (bandit loot)
        $returnMission = FleetMission::where('parent_id', $mission->id)
            ->where('canceled', 0)
            ->first();
        $this->assertNotNull($returnMission);
        $this->assertEquals(100000, (int)$returnMission->metal);
    }
}

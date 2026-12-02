<?php

namespace Modules\ProjectOrion\Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Modules\GalacticEvents\Models\GalaxyAnomaly;
use Modules\ProjectOrion\Models\OrionAnomaly;
use Modules\ProjectOrion\Models\OrionControlBuilding;
use Modules\ProjectOrion\Services\ControlCenterService;
use Modules\ProjectOrion\Services\LithiumService;
use Modules\ProjectOrion\Services\OrionAnomalyService;
use Modules\ProjectOrion\Services\OrionGroupService;
use OGame\Models\Planet;
use OGame\Models\User;
use OGame\Models\UserTech;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

class OrionAnomaliesAndGroupsTest extends IsolatedAccountTestCase
{
    public function test_scan_pve_and_pvp_anomalies_apply_double_rewards_and_efficiency_discount(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        $this->planetService->setObjectLevel(38, 2);
        $lithiumService = app(LithiumService::class);
        $lithiumService->creditLithium($player->getId(), 5000.0);

        $anomalyService = app(OrionAnomalyService::class);

        $pve = $anomalyService->scanAnomaly($player, $this->planetService, OrionAnomaly::MODE_PVE, 1);
        $pvp = $anomalyService->scanAnomaly($player, $this->planetService, OrionAnomaly::MODE_PVP, 1);

        $this->assertSame(OrionAnomaly::MODE_PVE, $pve->mode);
        $this->assertSame(OrionAnomaly::MODE_PVP, $pvp->mode);
        $this->assertFalse((bool) ($pve->rewards_payload['pvp_doubled'] ?? true));
        $this->assertTrue((bool) ($pvp->rewards_payload['pvp_doubled'] ?? false));
        $this->assertGreaterThan((int) $pve->rewards_payload['metal'], (int) $pvp->rewards_payload['metal']);

        // Verify Lithium Efficiency Matrix reduces scan cost
        OrionControlBuilding::create([
            'user_id' => $player->getId(),
            'building_key' => 'lithium_efficiency_matrix',
            'level' => 100,
        ]);
        ControlCenterService::clearCache();

        $discountedCost = $anomalyService->getScanLithiumCost($player->getId(), 2);
        $this->assertLessThan(100, $discountedCost);
    }

    public function test_wave_combat_resolves_with_both_php_and_rust_engines_and_claims_rewards(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        $this->planetService->setObjectLevel(38, 1);
        $this->planetService->addUnit('cruiser', 50);
        $this->planetService->addUnit('destroyer', 25);

        $lithiumService = app(LithiumService::class);
        $lithiumService->creditLithium($player->getId(), 5000.0);

        $settings = app(SettingsService::class);

        foreach (['rust', 'php'] as $engine) {
            $settings->set('battle_engine', $engine);
            $anomalyService = app(OrionAnomalyService::class);

            $now = Carbon::parse('2026-11-16 18:00:00');
            Carbon::setTestNow($now);

            $anomaly = $anomalyService->scanAnomaly($player, $this->planetService, OrionAnomaly::MODE_PVE, 1);
            $initialCruisers = $this->planetService->getObjectAmount('cruiser');

            $launch = $this->postJson(route('projectorion.anomalies.launch'), [
                '_token' => csrf_token(),
                'anomaly_id' => $anomaly->id,
                'ships' => ['cruiser' => 20, 'destroyer' => 10],
            ]);
            $launch->assertOk();

            Carbon::setTestNow($now->copy()->addMinutes(5));
            $resolved = $anomalyService->resolveAnomalyWave($anomaly->id);
            $this->assertNotNull($resolved);
            $this->assertSame(OrionAnomaly::STATUS_COMPLETED, $resolved->status);
            $this->assertSame($engine, $resolved->waves_payload[0]['last_engine']);

            // Surviving ships returned to planet
            $this->planetService->reloadPlanet();
            $this->assertGreaterThan($initialCruisers - 20, $this->planetService->getObjectAmount('cruiser'));

            // Claim rewards and verify resources + DM + artifacts credited
            $metalBefore = $this->planetService->metal()->get();
            $dmBefore = $player->getDarkMatter();
            $artifactsBefore = (int) ($player->getUser()->artifacts ?? 0);

            $claim = $this->postJson(route('projectorion.anomalies.claim'), [
                '_token' => csrf_token(),
                'anomaly_id' => $anomaly->id,
            ]);
            $claim->assertOk();

            $this->planetService->reloadPlanet();
            $player->getUser()->refresh();
            $this->assertGreaterThan($metalBefore, $this->planetService->metal()->get());
            $this->assertGreaterThan($dmBefore, $player->getDarkMatter());
            $this->assertGreaterThan($artifactsBefore, (int) $player->getUser()->artifacts);
        }
    }

    public function test_pvp_anomaly_interception_transfers_control_on_victory(): void
    {
        $holder = $this->planetService->getPlayer();
        $this->assertNotNull($holder);

        $this->planetService->setObjectLevel(38, 1);
        $this->planetService->addUnit('light_fighter', 5);
        app(LithiumService::class)->creditLithium($holder->getId(), 5000.0);

        $now = Carbon::parse('2026-11-16 19:00:00');
        Carbon::setTestNow($now);

        $anomalyService = app(OrionAnomalyService::class);
        $pvp = $anomalyService->scanAnomaly($holder, $this->planetService, OrionAnomaly::MODE_PVP, 1);
        $anomalyService->launchWave($holder, $this->planetService, $pvp->id, ['light_fighter' => 5]);

        // Create rival interceptor player with IAS >= 1 and a strong fleet
        $rivalUser = User::factory()->create([
            'username' => 'orion_rival_' . uniqid(),
            'email' => 'orion_rival_' . uniqid() . '@test.com',
        ]);
        UserTech::create(['user_id' => $rivalUser->id, 'weapon_technology' => 4, 'shielding_technology' => 4, 'armor_technology' => 4]);
        $rivalPlanetModel = Planet::factory()->create([
            'user_id' => $rivalUser->id,
            'galaxy' => 1,
            'system' => 410,
            'planet' => 7,
            'interstellar_anomaly_scanner' => 1,
            'battlecruiser' => 30,
        ]);
        $rivalUser->planet_current = $rivalPlanetModel->id;
        $rivalUser->save();

        $rivalPlayer = resolve(PlayerService::class, ['player_id' => $rivalUser->id]);
        $rivalPlanet = $rivalPlayer->planets->current();

        $outcome = $anomalyService->interceptPvpAnomaly($rivalPlayer, $rivalPlanet, $pvp->id, ['battlecruiser' => 25]);
        $this->assertSame('interceptor', $outcome['winner']);
        $this->assertSame($rivalUser->id, $outcome['anomaly']->user_id);
        $this->assertSame($rivalUser->id, $outcome['anomaly']->active_user_id);
    }

    public function test_orion_group_coop_and_alliance_depot_integration(): void
    {
        $leader = $this->planetService->getPlayer();
        $this->assertNotNull($leader);

        $this->planetService->setObjectLevel(38, 2);
        $this->planetService->setObjectLevel(34, 4); // Alliance Depot Lv.4 => 5 max members
        $this->planetService->addUnit('cruiser', 20);
        app(LithiumService::class)->creditLithium($leader->getId(), 5000.0);

        $groupService = app(OrionGroupService::class);
        $this->assertSame(5, $groupService->getMaxGroupMembersForPlanet($this->planetService));

        $group = $groupService->createGroup($leader, $this->planetService, 'Vanguard Alpha');
        $this->assertSame(5, $group->max_members);

        // Alliance Depot overlay shows Orion Group panel
        $depotResponse = $this->get(route('alliance-depot.index'));
        $depotResponse->assertOk();
        $depotResponse->assertSee('id="allianceDepotOrionGroups"', false);
        $depotResponse->assertSee($group->invite_code);

        // Second player joins and commits ships
        $mateUser = User::factory()->create([
            'username' => 'orion_mate_' . uniqid(),
            'email' => 'orion_mate_' . uniqid() . '@test.com',
        ]);
        UserTech::create(['user_id' => $mateUser->id]);
        $matePlanetModel = Planet::factory()->create([
            'user_id' => $mateUser->id,
            'galaxy' => 1,
            'system' => 411,
            'planet' => 7,
            'interstellar_anomaly_scanner' => 1,
            'heavy_fighter' => 40,
        ]);
        $mateUser->planet_current = $matePlanetModel->id;
        $mateUser->save();

        $matePlayer = resolve(PlayerService::class, ['player_id' => $mateUser->id]);
        $matePlanet = $matePlayer->planets->current();

        $groupService->joinGroup($matePlayer, $matePlanet, $group->invite_code);
        $groupService->commitShips($matePlayer, $matePlanet, ['heavy_fighter' => 25]);
        $this->assertSame(15, $matePlanet->getObjectAmount('heavy_fighter'));

        // Coordinated group wave launch & resolution
        $now = Carbon::parse('2026-11-16 20:00:00');
        Carbon::setTestNow($now);

        $anomalyService = app(OrionAnomalyService::class);
        $anomaly = $anomalyService->scanAnomaly($leader, $this->planetService, OrionAnomaly::MODE_PVE, 1);
        $anomalyService->launchWave($leader, $this->planetService, $anomaly->id, ['cruiser' => 15], true);

        Carbon::setTestNow($now->copy()->addMinutes(5));
        $resolved = $anomalyService->resolveAnomalyWave($anomaly->id);
        $this->assertNotNull($resolved);
        $this->assertSame(OrionAnomaly::STATUS_COMPLETED, $resolved->status);

        // Disband refunds any remaining staged ships cleanly
        $groupService->leaveOrDisbandGroup($leader);
        $matePlanet->reloadPlanet();
        $this->assertGreaterThan(15, $matePlanet->getObjectAmount('heavy_fighter'));
    }

    public function test_galaxy_view_exposes_orion_anomalies_alongside_galactic_events(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        $coords = $this->planetService->getPlanetCoordinates();

        GalaxyAnomaly::create([
            'galaxy' => $coords->galaxy,
            'system' => $coords->system,
            'position' => 16,
            'type' => GalaxyAnomaly::TYPE_SOLAR_FLARE,
            'intensity' => 50,
            'properties' => ['energy_bonus_percent' => 50],
            'is_depleted' => false,
            'starts_at' => Date::now()->subMinute(),
            'expires_at' => Date::now()->addHours(2),
        ]);

        OrionAnomaly::create([
            'user_id' => $player->getId(),
            'galaxy' => $coords->galaxy,
            'system' => $coords->system,
            'position' => 16,
            'level' => 1,
            'mode' => OrionAnomaly::MODE_PVP,
            'mission_archetype' => 'pirate_armada',
            'total_waves' => 1,
            'current_wave' => 1,
            'status' => OrionAnomaly::STATUS_IN_PROGRESS,
            'waves_payload' => [['wave' => 1, 'npc_tech' => 0, 'npc_ships' => ['light_fighter' => 6], 'cleared' => false]],
            'rewards_payload' => ['metal' => 30000],
            'scan_lithium_cost' => 75,
            'claim_lithium_cost' => 45,
            'expires_at' => Date::now()->addHours(6),
        ]);

        $res = $this->postJson(route('galaxy.ajax'), [
            '_token' => csrf_token(),
            'galaxy' => $coords->galaxy,
            'system' => $coords->system,
        ]);
        $res->assertOk();
        $res->assertJsonCount(1, 'system.anomalies');
        $res->assertJsonCount(1, 'system.orion_anomalies');
        $res->assertJsonPath('system.orion_anomalies.0.mode', 'pvp');
    }
}

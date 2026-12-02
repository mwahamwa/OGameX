<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use Modules\ProjectOrion\Models\OrionAnomaly;
use Modules\ProjectOrion\Services\ControlCenterService;
use Modules\ProjectOrion\Services\LithiumService;
use Modules\ProjectOrion\Services\OrionAnomalyService;
use OGame\Enums\CharacterClass;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Models\Resources;
use Tests\IsolatedAccountTestCase;

/**
 * Feature tests for Phase 14: Project Orion (Scanner d'AI) official OGame v13 fidelity.
 */
class Phase14OrionFidelityTest extends IsolatedAccountTestCase
{
    public function testFourOfficialTabsAndLithiumStorageBarRender(): void
    {
        $this->planetService->setObjectLevel(38, 5);

        $frResponse = $this->withSession(['locale' => 'fr'])->get(route('projectorion.index'));
        $frResponse->assertOk();
        $frResponse->assertSee('Aperçu des missions');
        $frResponse->assertSee('Production de lithium');
        $frResponse->assertSee('Scanner');
        $frResponse->assertSee('Centre de contrôle');
        $frResponse->assertSee('5 au maximum');
        $frResponse->assertSeeHtml('id="orionCcDetailBanner"');
        $frResponse->assertSee('Centre de collecte intergalactique');
        $frResponse->assertSee('Catalyseur de conversion');

        // Left menu renders Scanner d'AI directly after Installations and before Marchand
        $frResponse->assertSee("Scanner d'AI");
        $html = (string) $frResponse->getContent();
        $menuStart = strpos($html, 'id="menuTable"');
        $this->assertNotFalse($menuStart);
        $menuHtml = substr($html, $menuStart);
        $facilitiesPos = strpos($menuHtml, route('facilities.index'));
        $orionPos = strpos($menuHtml, route('projectorion.index'));
        $merchantPos = strpos($menuHtml, route('merchant.index'));
        $this->assertNotFalse($facilitiesPos);
        $this->assertNotFalse($orionPos);
        $this->assertNotFalse($merchantPos);
        $this->assertGreaterThan($facilitiesPos, $orionPos);
        $this->assertLessThan($merchantPos, $orionPos);
    }

    public function testTotalAnomalyLevelSumsIasAcrossEmpirePlanetsAndControlCenterUnlocks(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        $this->planetService->setObjectLevel(38, 10);

        // Add a second colony at a guaranteed free coordinate with IAS Lv.15 => Empire Anomaly Level = SUM(SAI) = 25
        $coords = $this->planetService->getPlanetCoordinates();
        $freeSystem = 450;
        while (Planet::where('galaxy', $coords->galaxy)->where('system', $freeSystem)->where('planet', 8)->exists()) {
            $freeSystem++;
        }

        Planet::factory()->create([
            'user_id' => $player->getId(),
            'galaxy' => $coords->galaxy,
            'system' => $freeSystem,
            'planet' => 8,
            'planet_type' => 1,
            'interstellar_anomaly_scanner' => 15,
        ]);

        // Reload player planet list so new colony is included
        $player->load($player->getId());

        $ccService = app(ControlCenterService::class);
        $this->assertSame(25, $ccService->getTotalIasLevel($player));
        $this->assertSame(25, $ccService->getMaxIasLevel($player));
        $this->assertSame(3, $ccService->getMaxScanResults($player->getId()));
        $this->assertSame(3, $ccService->getAnomalyDiscoveryLimit($player->getId()));

        $viewData = $ccService->getBuildingsViewData($player, $this->planetService);
        $unlockLevels = array_column($viewData, 'unlock_anomaly_level', 'key');
        $this->assertSame(50, $unlockLevels['ship_reward_enhancer']);
        $this->assertSame(150, $unlockLevels['metal_yield_booster']);
        $this->assertSame(350, $unlockLevels['artifact_collector']);
    }

    public function testBatchScanWithRangeTiersAndDeliveryMissionResolvesWithCargos(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        $this->planetService->setObjectLevel(38, 4);
        $this->planetService->addUnit('large_cargo', 20);
        app(LithiumService::class)->creditLithium($player->getId(), 5000.0);

        $scanRes = $this->postJson(route('projectorion.anomalies.scan'), [
            '_token' => csrf_token(),
            'mode' => 'random',
            'level' => 3,
            'range_systems' => 50,
            'mission_type' => 'any',
            'batch' => 1,
        ]);
        $scanRes->assertOk();
        $scanRes->assertJsonPath('status', 'success');
        $scanRes->assertJsonPath('count', 3);

        /** @var array<int, int> $ids */
        $ids = $scanRes->json('anomaly_ids');
        $this->assertCount(3, $ids);

        $anomalies = OrionAnomaly::whereIn('id', $ids)->get();
        foreach ($anomalies as $item) {
            $this->assertGreaterThanOrEqual(1, $item->position);
            $this->assertLessThanOrEqual(15, $item->position);
            $this->assertGreaterThanOrEqual(1, (int) ($item->rewards_payload['stars'] ?? 0));
            $this->assertLessThanOrEqual(5, (int) ($item->rewards_payload['stars'] ?? 0));
        }

        // Delivery mission resolves safely without losing cargo ships
        $anomalyService = app(OrionAnomalyService::class);
        // Clean up active anomalies so discovery cap allows one more for direct delivery test
        OrionAnomaly::where('user_id', $player->getId())->update(['status' => OrionAnomaly::STATUS_CLAIMED]);

        $now = Date::parse('2026-11-18 14:00:00');
        $this->travelTo($now);

        $delivery = $anomalyService->scanAnomaly($player, $this->planetService, OrionAnomaly::MODE_PVE, 1, 10, 'delivery');
        $this->assertSame('delivery', $delivery->rewards_payload['mission_type']);

        $anomalyService->launchWave($player, $this->planetService, $delivery->id, ['large_cargo' => 10]);

        $this->travelTo($now->copy()->addMinutes(5));
        $resolved = $anomalyService->resolveAnomalyWave($delivery->id);
        $this->assertNotNull($resolved);
        $this->assertSame(OrionAnomaly::STATUS_COMPLETED, $resolved->status);
        $this->assertSame('delivery', $resolved->waves_payload[0]['last_engine']);

        $this->planetService->reloadPlanet();
        $this->assertSame(20, $this->planetService->getObjectAmount('large_cargo'));
    }

    public function testGeneralCharacterClassBoostsPveAndPvpRewardsAndSpyEndpointWorks(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        $this->planetService->setObjectLevel(38, 2);
        $lithiumService = app(LithiumService::class);
        $lithiumService->creditLithium($player->getId(), 5000.0);

        $anomalyService = app(OrionAnomalyService::class);

        // First scan as Explorer/none => 0% General bonus
        $normalPve = $anomalyService->scanAnomaly($player, $this->planetService, OrionAnomaly::MODE_PVE, 2, 10, 'combat');
        $this->assertSame(0, (int) ($normalPve->rewards_payload['general_bonus_percent'] ?? 0));

        // Assign General class => +50% PvE, +100% PvP
        $user = $player->getUser();
        $user->character_class = CharacterClass::GENERAL->value;
        $user->save();

        $generalPve = $anomalyService->scanAnomaly($player, $this->planetService, OrionAnomaly::MODE_PVE, 2, 10, 'combat');
        $this->assertSame(50, (int) ($generalPve->rewards_payload['general_bonus_percent'] ?? 0));

        $generalPvp = $anomalyService->scanAnomaly($player, $this->planetService, OrionAnomaly::MODE_PVP, 2, 10, 'combat');
        $this->assertSame(100, (int) ($generalPvp->rewards_payload['general_bonus_percent'] ?? 0));

        $spyRes = $this->postJson(route('projectorion.anomalies.spy'), [
            '_token' => csrf_token(),
            'anomaly_id' => $generalPvp->id,
        ]);
        $spyRes->assertOk();
        $spyRes->assertJsonPath('status', 'success');
        $spyRes->assertJsonPath('report.anomaly_id', $generalPvp->id);
        $spyRes->assertJsonPath('report.mode', OrionAnomaly::MODE_PVP);
    }

    public function testBulkLithiumConverterAndFacilitiesIasControlCenterPreviewAndGalaxyAjax(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        $this->planetService->setObjectLevel(38, 3);
        $lithiumService = app(LithiumService::class);
        $lithiumService->creditLithium($player->getId(), 5000.0);

        // Bulk start on crystal 100%
        $bulkStart = $this->postJson(route('projectorion.converter.bulk'), [
            '_token' => csrf_token(),
            'conversion_resource' => 'crystal',
            'conversion_rate_percent' => 100,
        ]);
        $bulkStart->assertOk();
        $bulkStart->assertJsonPath('status', 'success');

        // Bulk stop all
        $bulkStop = $this->postJson(route('projectorion.converter.bulk'), [
            '_token' => csrf_token(),
            'conversion_resource' => 'none',
            'conversion_rate_percent' => 0,
        ]);
        $bulkStop->assertOk();

        // Facilities IAS object details include "Ouvrir le panneau de commande" green button
        $facRes = $this->withSession(['locale' => 'fr'])->get(route('facilities.ajax', ['technology' => 38]));
        $facRes->assertOk();
        $facRes->assertSeeHtml('iasControlCenterPreview');
        $facRes->assertSee('Ouvrir le panneau de commande');

        // Research ("Rechercher") activates a discovered candidate into in_progress
        $coords = $this->planetService->getPlanetCoordinates();
        $targetPos = $coords->position === 7 ? 8 : 7;
        $anomaly = OrionAnomaly::create([
            'user_id' => $player->getId(),
            'galaxy' => $coords->galaxy,
            'system' => $coords->system,
            'position' => 7,
            'position' => $targetPos,
            'level' => 3,
            'mode' => OrionAnomaly::MODE_PVP,
            'mission_archetype' => 'rogue_armada',
            'total_waves' => 2,
            'current_wave' => 1,
            'status' => OrionAnomaly::STATUS_DISCOVERED,
            'waves_payload' => [['wave' => 1, 'npc_tech' => 2, 'npc_ships' => ['light_fighter' => 18], 'cleared' => false]],
            'rewards_payload' => ['metal' => 90000, 'stars' => 4, 'mission_type' => 'combat'],
            'scan_lithium_cost' => 125,
            'claim_lithium_cost' => 75,
            'expires_at' => Date::now()->addHours(6),
        ]);

        $researchRes = $this->postJson(route('projectorion.anomalies.research'), [
            '_token' => csrf_token(),
            'anomaly_id' => $anomaly->id,
        ]);
        $researchRes->assertOk();
        $researchRes->assertJsonPath('status', 'success');
        $researchRes->assertJsonPath('anomaly_status', OrionAnomaly::STATUS_IN_PROGRESS);

        // Galaxy view renders MA column & AJAX exposes enriched orion_anomalies metadata
        $galaxyPage = $this->get(route('galaxy.index'));
        $galaxyPage->assertOk();
        $galaxyPage->assertSeeHtml('cellMa');

        $galaxyRes = $this->postJson(route('galaxy.ajax'), [
            '_token' => csrf_token(),
            'galaxy' => $coords->galaxy,
            'system' => $coords->system,
        ]);
        $galaxyRes->assertOk();
        $galaxyRes->assertJsonPath('system.orion_anomalies.0.id', $anomaly->id);
        $galaxyRes->assertJsonPath('system.orion_anomalies.0.position', 7);
        $galaxyRes->assertJsonPath('system.orion_anomalies.0.position', $targetPos);
        $galaxyRes->assertJsonPath('system.orion_anomalies.0.stars', 4);
        $galaxyRes->assertJsonPath('system.orion_anomalies.0.mission_type', 'combat');

        // Normal Fleet Dispatch supports mission 19 ("Visiter anomalie") targeting the anomaly
        $this->planetService->addUnit('light_fighter', 25);
        $this->planetService->addResources(new Resources(0, 0, 5000, 0));
        $checkRes = $this->postJson(route('fleet.dispatch.checktarget'), [
            '_token' => csrf_token(),
            'galaxy' => $coords->galaxy,
            'system' => $coords->system,
            'position' => 7,
            'position' => $targetPos,
            'type' => 1,
            'am204' => 25,
        ]);
        $checkRes->assertOk();
        $checkRes->assertJsonPath('orders.19', true);

        $dispatchRes = $this->postJson(route('fleet.dispatch.sendfleet'), [
            '_token' => csrf_token(),
            'galaxy' => $coords->galaxy,
            'system' => $coords->system,
            'position' => 7,
            'position' => $targetPos,
            'type' => 1,
            'mission' => 19,
            'speed' => 10,
            'holdingtime' => 0,
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
            'am204' => 25,
        ]);
        $dispatchRes->assertOk();
        $dispatchRes->assertJsonPath('success', true);
        $this->assertTrue(FleetMission::where('user_id', $player->getId())->where('mission_type', 19)->exists());
    }
}

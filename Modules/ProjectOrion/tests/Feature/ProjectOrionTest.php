<?php

namespace Modules\ProjectOrion\Tests\Feature;

use Illuminate\Support\Facades\Date;
use Modules\ProjectOrion\Models\OrionControlBuilding;
use Modules\ProjectOrion\Services\ControlCenterService;
use Modules\ProjectOrion\Services\LithiumService;
use OGame\Enums\LifeformType;
use OGame\Facades\AppUtil;
use OGame\Listeners\OctaneResetStateListener;
use OGame\Models\PlanetLifeform;
use OGame\Models\Resources;
use OGame\Services\LifeformService;
use Tests\IsolatedAccountTestCase;

class ProjectOrionTest extends IsolatedAccountTestCase
{
    public function test_orion_hub_and_lithium_header_tile_render(): void
    {
        $response = $this->get(route('projectorion.index'));
        $response->assertOk();
        $response->assertSeeHtml('id="orion"');
        $response->assertSeeHtml('id="orioncomponent"');
        $response->assertSeeHtml('id="tab-orion"');
        $response->assertSeeHtml('id="controlcenter"');
        $response->assertSeeHtml('id="lithiumQuantity"');
    }

    public function test_facilities_and_techtree_include_interstellar_anomaly_scanner(): void
    {
        $facilitiesResponse = $this->get(route('facilities.index'));
        $facilitiesResponse->assertOk();
        $facilitiesResponse->assertSeeHtml('data-technology="38"');

        $techtreeResponse = $this->get(route('techtree.ajax', ['tab' => 2, 'object_id' => 38]));
        $techtreeResponse->assertOk();
        $techtreeResponse->assertSee('220');
        $techtreeResponse->assertSee(AppUtil::formatNumber(12531));
    }

    public function test_ias_construction_consumes_planet_field_and_grants_lithium_bonus(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        // Satisfy IAS prerequisites: Astrophysics 5, Shipyard 5, Combustion Drive 1
        $player->setResearchLevel('astrophysics', 5);
        $player->setResearchLevel('combustion_drive', 1);
        $this->planetService->setObjectLevel(21, 5);
        $this->planetService->addResources(new Resources(500, 500, 500, 0));

        $fieldsBefore = $this->planetService->getBuildingCount();
        $lithiumBefore = app(LithiumService::class)->getLithiumBalance($player->getId());

        $now = Date::parse('2026-11-16 12:00:00');
        $this->travelTo($now);

        $buildResponse = $this->postJson(route('facilities.addbuildrequest.post'), [
            '_token' => csrf_token(),
            'technologyId' => 38,
        ]);
        $buildResponse->assertOk();

        // Advance far enough for IAS Lv.1 to finish
        $this->travelTo($now->copy()->addHours(2));
        $this->planetService->update();

        $this->assertSame(1, $this->planetService->getObjectLevel('interstellar_anomaly_scanner'));
        $this->assertSame($fieldsBefore + 1, $this->planetService->getBuildingCount());
        $this->assertGreaterThan($lithiumBefore, app(LithiumService::class)->getLithiumBalance($player->getId()));
    }

    public function test_lithium_conversion_respects_ratios_and_never_negatives_stockpile(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        $this->planetService->setObjectLevel(38, 1);
        $this->planetService->addResources(new Resources(1000, 0, 0, 0));

        $now = Date::parse('2026-11-16 14:00:00');
        $this->travelTo($now);
        $this->planetService->update();

        $res = $this->postJson(route('projectorion.converter.update'), [
            '_token' => csrf_token(),
            'planet_id' => $this->planetService->getPlanetId(),
            'conversion_resource' => 'metal',
            'conversion_rate_percent' => 100,
        ]);
        $res->assertOk();
        $res->assertJsonPath('status', 'success');

        $lithiumBefore = app(LithiumService::class)->getLithiumBalance($player->getId());

        // Advance 1 hour: IAS Lv.1 produces 220 Lithium/h using 660 Metal (3:1)
        $this->travelTo($now->copy()->addHour());
        $this->planetService->update();

        $lithiumAfter = app(LithiumService::class)->getLithiumBalance($player->getId());
        $this->assertEqualsWithDelta($lithiumBefore + 220.0, $lithiumAfter, 0.5);
        $this->assertGreaterThanOrEqual(0.0, $this->planetService->metal()->get());

        // Now drain metal and advance 5 hours: metal must clamp safely at >= 0
        $this->planetService->deductResources(new Resources($this->planetService->metal()->get(), 0, 0, 0));
        $this->travelTo($now->copy()->addHours(6));
        $this->planetService->update();
        $this->assertGreaterThanOrEqual(0.0, $this->planetService->metal()->get());
    }

    public function test_lithium_conversion_supports_lifeform_food(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        $this->planetService->setObjectLevel(38, 1);
        PlanetLifeform::updateOrCreate(
            ['planet_id' => $this->planetService->getPlanetId()],
            [
                'lifeform_type' => LifeformType::HUMANS->value,
                'population' => 1000,
                'food' => 50000,
                'buildings' => [11107 => 10],
                'xp' => 0,
            ]
        );
        LifeformService::clearCache();

        $now = Date::parse('2026-11-16 15:00:00');
        $this->travelTo($now);
        $this->planetService->update();

        $res = $this->postJson(route('projectorion.converter.update'), [
            '_token' => csrf_token(),
            'planet_id' => $this->planetService->getPlanetId(),
            'conversion_resource' => 'food',
            'conversion_rate_percent' => 100,
        ]);
        $res->assertOk();

        $lithiumBefore = app(LithiumService::class)->getLithiumBalance($player->getId());

        $this->travelTo($now->copy()->addHour());
        $this->planetService->update();

        $lithiumAfter = app(LithiumService::class)->getLithiumBalance($player->getId());
        $this->assertEqualsWithDelta($lithiumBefore + 220.0, $lithiumAfter, 1.0);
    }

    public function test_control_center_upgrade_and_cancel_without_consuming_planet_fields(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        // Cannot upgrade without IAS >= 1
        $blocked = $this->postJson(route('projectorion.controlcenter.upgrade'), [
            '_token' => csrf_token(),
            'building_key' => 'metal_yield_booster',
        ]);
        $blocked->assertStatus(422);

        // Cannot upgrade building locked at Anomaly Level 150 when total IAS level is only 1
        $this->planetService->setObjectLevel(38, 1);
        $this->planetService->addResources(new Resources(500000, 500000, 500000, 0));
        $blockedByUnlockLevel = $this->postJson(route('projectorion.controlcenter.upgrade'), [
            '_token' => csrf_token(),
            'building_key' => 'metal_yield_booster',
        ]);
        $blockedByUnlockLevel->assertStatus(422);

        // Unlock IAS Lv.150 (required for Metal Recycling Station slot 3) and test upgrade/cancel
        $this->planetService->setObjectLevel(38, 150);
        $fieldsBefore = $this->planetService->getBuildingCount();

        $now = Date::parse('2026-11-16 16:00:00');
        $this->travelTo($now);

        $upgrade = $this->postJson(route('projectorion.controlcenter.upgrade'), [
            '_token' => csrf_token(),
            'building_key' => 'metal_yield_booster',
        ]);
        $upgrade->assertOk();
        $upgrade->assertJsonPath('status', 'success');

        // Advance time to complete upgrade
        $this->travelTo($now->copy()->addHours(12));
        $controlCenter = app(ControlCenterService::class);
        ControlCenterService::clearCache();
        $this->assertSame(1, $controlCenter->getBuildingLevel($player->getId(), 'metal_yield_booster'));
        $this->assertEqualsWithDelta(0.002, $controlCenter->getBuildingBonus($player->getId(), 'metal_yield_booster'), 0.00001);
        $this->assertSame($fieldsBefore, $this->planetService->getBuildingCount());

        // Start level 1 of slot 1 (unlock level 50) and cancel -> refunds resources cleanly
        $this->planetService->reloadPlanet();
        $metalBeforeCancelStart = $this->planetService->metal()->get();
        $upgrade2 = $this->postJson(route('projectorion.controlcenter.upgrade'), [
            '_token' => csrf_token(),
            'building_key' => 'ship_reward_enhancer',
        ]);
        $upgrade2->assertOk();

        $cancel = $this->postJson(route('projectorion.controlcenter.cancel'), [
            '_token' => csrf_token(),
            'building_key' => 'ship_reward_enhancer',
        ]);
        $cancel->assertOk();
        $this->planetService->reloadPlanet();
        $this->assertEqualsWithDelta($metalBeforeCancelStart, $this->planetService->metal()->get(), 1.0);

        // Verify OctaneResetStateListener clears Orion caches cleanly
        app(OctaneResetStateListener::class)->handle();
        $this->assertSame(1, $controlCenter->getBuildingLevel($player->getId(), 'metal_yield_booster'));
    }

    public function test_lithium_conversion_discount_reduces_input_cost_without_cutting_output(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        $this->planetService->setObjectLevel(38, 1); // 220 Lithium/h base rate
        $this->planetService->addResources(new Resources(5000, 0, 0, 0));

        // Grant artifact_collector Lv.200 (10% conversion cost discount)
        OrionControlBuilding::updateOrCreate(
            ['user_id' => $player->getId(), 'building_key' => 'artifact_collector'],
            ['level' => 200]
        );
        ControlCenterService::clearCache();

        $now = Date::now()->copy()->addMinutes(5);
        $this->travelTo($now);
        $this->planetService->update();

        $res = $this->postJson(route('projectorion.converter.update'), [
            '_token' => csrf_token(),
            'planet_id' => $this->planetService->getPlanetId(),
            'conversion_resource' => 'metal',
            'conversion_rate_percent' => 100,
        ]);
        $res->assertOk();

        $this->planetService->reloadPlanet();
        $metalBefore = $this->planetService->metal()->get();
        $hourlyMetalProd = $this->planetService->getMetalProductionPerHour();
        $lithiumBefore = app(LithiumService::class)->getLithiumBalance($player->getId());

        $this->travelTo($now->copy()->addHour());
        $this->planetService->update();

        $lithiumAfter = app(LithiumService::class)->getLithiumBalance($player->getId());
        // Must still credit the full 220 Lithium/h even with the conversion cost discount active
        $this->assertEqualsWithDelta($lithiumBefore + 220.0, $lithiumAfter, 1.0);
        // Expected metal spent for 220 Lithium at discounted ratio: 220 * 3 * (1 - discount) < 660
        $discount = app(ControlCenterService::class)->getBuildingBonus($player->getId(), 'artifact_collector');
        $this->assertGreaterThan(0.0, $discount);
        $expectedSpent = 220.0 * 3.0 * max(0.50, 1.0 - $discount);
        $actualSpent = ($metalBefore + $hourlyMetalProd) - $this->planetService->metal()->get();
        $this->assertEqualsWithDelta($expectedSpent, $actualSpent, 5.0);
        $this->assertLessThan(660.0, $actualSpent);
    }
}

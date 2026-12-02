<?php

namespace Modules\DarkMatterMarket\Tests\Feature;

use Modules\DarkMatterMarket\Services\DarkMatterMarketService;
use OGame\Models\Resources;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

class DarkMatterMarketTest extends IsolatedAccountTestCase
{
    public function test_dark_matter_page_loads(): void
    {
        $response = $this->get(route('darkmatter.index'));
        $response->assertOk();
        $response->assertSee('Dark Matter');
    }

    public function test_buy_dark_matter_pack_with_planet_resources(): void
    {
        $service = app(DarkMatterMarketService::class);
        $economySpeed = max(1, resolve(SettingsService::class)->economySpeed());
        $cost = $service->calculateResourceCost(10000, 'metal', $economySpeed);
        $this->planetService->addResources(new Resources($cost['metal'], 0, 0, 0));
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $beforeDm = $player->getDarkMatter();

        $response = $this->postJson(route('premium.buyDarkMatterPack'), [
            '_token' => csrf_token(),
            'pack' => 'discovery',
            'resource_type' => 'metal',
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'success');
        $this->assertGreaterThan($beforeDm, $response->json('dark_matter'));
    }

    public function test_convert_resources_to_dark_matter(): void
    {
        $economySpeed = max(1, resolve(SettingsService::class)->economySpeed());
        $metalCost = 10 * 100 * $economySpeed;
        $this->planetService->addResources(new Resources($metalCost, 0, 0, 0));
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $beforeDm = $player->getDarkMatter();

        $response = $this->postJson(route('premium.convertDarkMatter'), [
            '_token' => csrf_token(),
            'metal' => $metalCost,
            'crystal' => 0,
            'deuterium' => 0,
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'success');
        $this->assertGreaterThan($beforeDm, $response->json('dark_matter'));
    }
}

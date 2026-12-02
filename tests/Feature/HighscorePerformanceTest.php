<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use OGame\Enums\HighscoreTypeEnum;
use OGame\Models\Highscore;
use OGame\Services\HighscoreService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

class HighscorePerformanceTest extends IsolatedAccountTestCase
{
    /**
     * Test highscore service returns all required player data correctly.
     */
    public function testGetHighscorePlayersReturnsCorrectStructure(): void
    {
        // Generate highscores
        Artisan::call('ogamex:scheduler:generate-highscores');
        Artisan::call('ogamex:scheduler:generate-highscore-ranks');

        $highscoreService = app(HighscoreService::class);
        $highscoreService->setHighscoreType(HighscoreTypeEnum::general->value);

        $players = $highscoreService->getHighscorePlayers(100, 1);

        $this->assertNotEmpty($players);

        $firstPlayer = $players[0];
        $this->assertArrayHasKey('id', $firstPlayer);
        $this->assertArrayHasKey('name', $firstPlayer);
        $this->assertArrayHasKey('points', $firstPlayer);
        $this->assertArrayHasKey('points_formatted', $firstPlayer);
        $this->assertArrayHasKey('planet_coords', $firstPlayer);
        $this->assertArrayHasKey('rank', $firstPlayer);
        $this->assertArrayHasKey('is_admin', $firstPlayer);
        $this->assertArrayHasKey('alliance_tag', $firstPlayer);
        $this->assertArrayHasKey('alliance_id', $firstPlayer);
        $this->assertArrayHasKey('total_ships', $firstPlayer);
        $this->assertArrayHasKey('honor_rank_id', $firstPlayer);
        $this->assertArrayHasKey('honor_rank_css', $firstPlayer);
        $this->assertArrayHasKey('honor_rank_title', $firstPlayer);
        $this->assertArrayHasKey('is_outlaw', $firstPlayer);
    }

    /**
     * Test military highscore includes ships.
     */
    public function testMilitaryHighscoreIncludesShips(): void
    {
        $settingsService = app(SettingsService::class);
        $settingsService->set('highscore_admin_visible', 1);

        // Add light fighter to player planet
        $this->planetAddUnit('light_fighter', 25);

        Artisan::call('ogamex:scheduler:generate-highscores');
        Artisan::call('ogamex:scheduler:generate-highscore-ranks');
        Cache::flush();

        $highscore = Highscore::where('player_id', $this->currentUserId)->first();
        $this->assertNotNull($highscore);
        $this->assertGreaterThan(0, $highscore->military_built);

        $highscoreService = app(HighscoreService::class);
        $highscoreService->setHighscoreType(HighscoreTypeEnum::military->value);

        $players = $highscoreService->getHighscorePlayers(500, 1);

        $currentPlayerEntry = collect($players)->firstWhere('id', $this->currentUserId);
        $this->assertNotNull($currentPlayerEntry, 'Current player not found in highscore list. Highscores: ' . json_encode($highscore->toArray()));
        $this->assertEquals(25, $currentPlayerEntry['total_ships']);
    }

    /**
     * Test admin visibility toggle in highscores.
     */
    public function testAdminVisibilityToggle(): void
    {
        $settingsService = app(SettingsService::class);
        $settingsService->set('highscore_admin_visible', 0);

        Artisan::call('ogamex:scheduler:generate-highscores');
        Artisan::call('ogamex:scheduler:generate-highscore-ranks');

        $highscoreService = app(HighscoreService::class);
        $highscoreService->setHighscoreType(HighscoreTypeEnum::general->value);

        $players = $highscoreService->getHighscorePlayers(100, 1);
        $hasAdmin = collect($players)->contains('is_admin', true);
        $this->assertFalse($hasAdmin);

        // Turn setting on
        $settingsService->set('highscore_admin_visible', 1);
        Cache::flush();

        Artisan::call('ogamex:scheduler:generate-highscore-ranks');

        $playersWithAdmin = $highscoreService->getHighscorePlayers(100, 1);
        $hasAdminNow = collect($playersWithAdmin)->contains('is_admin', true);
        $this->assertTrue($hasAdminNow);
    }

    /**
     * Test military subcategories in highscore ajax return corresponding headlines and data.
     */
    public function testMilitarySubcategoriesInHighscoreAjax(): void
    {
        Artisan::call('ogamex:scheduler:generate-highscores');
        Artisan::call('ogamex:scheduler:generate-highscore-ranks');
        Cache::flush();

        // 3 = Military
        $response = $this->post(route('highscore.ajax', ['category' => 1, 'type' => 3]));
        $response->assertStatus(200);
        $response->assertSee(__('t_ingame.highscore.military'));

        // 5 = Military Built
        $response = $this->post(route('highscore.ajax', ['category' => 1, 'type' => 5]));
        $response->assertStatus(200);
        $response->assertSee(__('t_ingame.highscore.military_built'));

        // 6 = Military Destroyed
        $response = $this->post(route('highscore.ajax', ['category' => 1, 'type' => 6]));
        $response->assertStatus(200);
        $response->assertSee(__('t_ingame.highscore.military_destroyed'));

        // 4 = Military Lost
        $response = $this->post(route('highscore.ajax', ['category' => 1, 'type' => 4]));
        $response->assertStatus(200);
        $response->assertSee(__('t_ingame.highscore.military_lost'));

        // 7 = Honour Points
        $response = $this->post(route('highscore.ajax', ['category' => 1, 'type' => 7]));
        $response->assertStatus(200);
        $response->assertSee(__('t_ingame.highscore.honour_points'));
    }
}

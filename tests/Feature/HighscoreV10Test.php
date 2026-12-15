<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use OGame\Enums\AllianceClass;
use OGame\Enums\LifeformType;
use OGame\Models\AllianceHighscore;
use OGame\Models\Highscore;
use OGame\Models\PlanetLifeform;
use OGame\Models\User;
use OGame\Services\AllianceService;
use OGame\Services\LifeformService;
use Tests\IsolatedAccountTestCase;

/**
 * Test OGame v10+ Highscore and Ranking System functionality.
 */
class HighscoreV10Test extends IsolatedAccountTestCase
{
    private function uniqueTag(string $prefix = 'V10'): string
    {
        return $prefix . substr(md5(uniqid((string) mt_rand(), true)), 0, 5);
    }

    private function uniqueName(string $prefix = 'Alliance V10'): string
    {
        return $prefix . ' ' . substr(md5(uniqid((string) mt_rand(), true)), 0, 8);
    }

    /**
     * Test cumulative lifeform building and tech cost calculation.
     * Rule: 1 point = 1,000 resources invested.
     */
    public function testLifeformCumulativeCostAndScoreFormulas(): void
    {
        // Residential Sector (id 11101, Humans): Base: 7 Metal, 2 Crystal. Factor: 1.20
        $costLvl1 = LifeformService::calculateCumulativeBuildingCost(11101, 1);
        $this->assertEquals(9.0, $costLvl1);

        // Level 2 should add level 2 cost: floor(7 * 1.2 * 2) + floor(2 * 1.2 * 2) = floor(16.8) + floor(4.8) = 16 + 4 = 20
        // Cumulative Lvl 2 = 9 + 20 = 29
        $costLvl2 = LifeformService::calculateCumulativeBuildingCost(11101, 2);
        $this->assertEquals(29.0, $costLvl2);

        // Tech: Intergalactic Envoys (id 11201): Base: 5,000 Metal, 2,500 Crystal, 500 Deut. Factor: 1.30
        $techCostLvl1 = LifeformService::calculateCumulativeTechCost(11201, 1);
        $this->assertEquals(8000.0, $techCostLvl1);
    }

    /**
     * Test lifeform score inclusion in GenerateHighscores scheduler command.
     */
    public function testLifeformsInGenerateHighscoresCommand(): void
    {
        $planet = $this->planetService->getPlanet();
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $user = $player->getUser();

        // Setup a lifeform with building and tech on the planet
        PlanetLifeform::updateOrCreate([
            'planet_id' => $planet->id,
        ], [
            'lifeform_type' => LifeformType::HUMANS,
            'buildings' => [
                '11101' => 10, // Residential Sector lvl 10
            ],
            'techs' => [
                1 => ['tech_id' => 11201, 'level' => 5], // Intergalactic Envoys lvl 5
            ],
        ]);

        Artisan::call('ogamex:scheduler:generate-highscores');

        $highscore = Highscore::where('player_id', $user->id)->first();
        $this->assertNotNull($highscore);
        $this->assertGreaterThan(0, $highscore->lifeform);
        $this->assertGreaterThanOrEqual($highscore->lifeform, $highscore->general);
    }

    /**
     * Test alliance highscore aggregation for lifeform points and honor points.
     */
    public function testAllianceHighscoreIncludesLifeformAndHonor(): void
    {
        $allianceService = resolve(AllianceService::class);

        $founder = User::factory()->create();
        $alliance = $allianceService->createAlliance($founder->id, $this->uniqueTag(), $this->uniqueName());

        $member = User::factory()->create();
        $application = $allianceService->applyToAlliance($member->id, $alliance->id);
        $allianceService->acceptApplication($application->id, $founder->id);

        Highscore::updateOrCreate(
            ['player_id' => $founder->id],
            ['general' => 1000, 'economy' => 500, 'research' => 300, 'military_built' => 200, 'lifeform' => 250, 'honor_points' => 100]
        );
        Highscore::updateOrCreate(
            ['player_id' => $member->id],
            ['general' => 800, 'economy' => 400, 'research' => 250, 'military_built' => 150, 'lifeform' => 150, 'honor_points' => 50]
        );

        Artisan::call('ogamex:scheduler:generate-alliance-highscores');
        Artisan::call('ogamex:scheduler:generate-highscore-ranks');

        $alliance->refresh();
        /** @var AllianceHighscore $allianceHighscore */
        $allianceHighscore = $alliance->highscore;

        $this->assertNotNull($allianceHighscore);
        $this->assertEquals(400, $allianceHighscore->lifeform); // 250 + 150
        $this->assertEquals(150, $allianceHighscore->honor_points); // 100 + 50
        $this->assertNotNull($allianceHighscore->lifeform_rank);
        $this->assertGreaterThan(0, $allianceHighscore->lifeform_rank);
    }

    /**
     * Test Alliance Classes enum: values, names, and CSS selectors.
     */
    public function testAllianceClassesEnum(): void
    {
        $this->assertEquals(0, AllianceClass::NONE->value);
        $this->assertEquals('neutral', AllianceClass::NONE->getCssClass());

        $this->assertEquals(1, AllianceClass::WARRIOR->value);
        $this->assertEquals('warrior', AllianceClass::WARRIOR->getCssClass());

        $this->assertEquals(2, AllianceClass::TRADER->value);
        $this->assertEquals('trader', AllianceClass::TRADER->getCssClass());

        $this->assertEquals(3, AllianceClass::RESEARCHER->value);
        $this->assertEquals('explorer', AllianceClass::RESEARCHER->getCssClass());

        // Test model persistence and casting
        $allianceService = resolve(AllianceService::class);
        $alliance = $allianceService->createAlliance($this->currentUserId, $this->uniqueTag('CLS'), $this->uniqueName('Class Ally'));
        $alliance->alliance_class = AllianceClass::WARRIOR;
        $alliance->save();
        $alliance->refresh();

        $this->assertInstanceOf(AllianceClass::class, $alliance->alliance_class);
        $this->assertEquals(AllianceClass::WARRIOR, $alliance->alliance_class);
    }

    /**
     * Test Highscore AJAX endpoints for both player (cat 1) and alliance (cat 2) with lifeforms (type 8).
     */
    public function testHighscoreAjaxEndpointsForLifeformsAndAllianceClass(): void
    {
        $allianceService = resolve(AllianceService::class);
        $alliance = $allianceService->createAlliance($this->currentUserId, $this->uniqueTag('AJX'), $this->uniqueName('Ajax Ally'));
        $alliance->alliance_class = AllianceClass::TRADER;
        $alliance->save();

        Highscore::updateOrCreate(
            ['player_id' => $this->currentUserId],
            ['general' => 1500, 'economy' => 800, 'research' => 400, 'military_built' => 200, 'lifeform' => 300, 'lifeform_rank' => 1]
        );

        Artisan::call('ogamex:scheduler:generate-alliance-highscores');
        Artisan::call('ogamex:scheduler:generate-highscore-ranks');

        // Test Player Highscore Lifeforms AJAX (page 1 guarantees rank 1 icon regardless of live bot count)
        $playerResponse = $this->post(route('highscore.ajax'), ['category' => 1, 'type' => 8, 'page' => 1]);
        $playerResponse->assertStatus(200);
        $playerResponse->assertSee(__('t_ingame.highscore.lifeform'));
        $playerResponse->assertSeeHtml('highscorePositionIcon position1');

        // Test Alliance Highscore Lifeforms AJAX
        $allianceResponse = $this->post(route('highscore.ajax'), ['category' => 2, 'type' => 8]);
        $allianceResponse->assertStatus(200);
        $allianceResponse->assertSee(__('t_ingame.highscore.lifeform'));
        // Verify alliance class icon is rendered in the table
        $allianceResponse->assertSee('allianceclass-icon');
        $allianceResponse->assertSee('trader');
        // Verify member count tooltip container is present
        $allianceResponse->assertSee('tooltipRel');
        $allianceResponse->assertSee('allianceMembers' . $alliance->id);
    }

    /**
     * Test #676: Highscore page initializes auto-scroll and positions Economy/Military tabs on player rank page.
     */
    public function testHighscoreAutoScrollAndPaginationByRank(): void
    {
        $highscorePage = $this->get(route('highscore.index'));
        $highscorePage->assertStatus(200);
        $highscorePage->assertSeeHtml('initHighscoreContent();');

        Highscore::updateOrCreate(
            ['player_id' => $this->currentUserId],
            [
                'general' => 500,
                'general_rank' => 50,
                'economy' => 300,
                'economy_rank' => 105,
                'research' => 100,
                'research_rank' => 15,
                'military' => 200,
                'military_built' => 200,
                'military_built_rank' => 205,
            ]
        );

        // Economy tab (category 1, type 1) with rank 105 -> page 2
        $economyResponse = $this->post(route('highscore.ajax'), [
            '_token' => csrf_token(),
            'category' => 1,
            'type' => 1,
        ]);
        $economyResponse->assertStatus(200);
        $economyResponse->assertSeeHtml('var site = 2;');

        // Military tab (category 1, type 3) with rank 205 -> page 3
        $militaryResponse = $this->post(route('highscore.ajax'), [
            '_token' => csrf_token(),
            'category' => 1,
            'type' => 3,
        ]);
        $militaryResponse->assertStatus(200);
        $militaryResponse->assertSeeHtml('var site = 3;');

        // Alliance tab renders searchPosition & searchRelId for auto-scroll
        $allianceResponse = $this->post(route('highscore.ajax'), [
            '_token' => csrf_token(),
            'category' => 2,
            'type' => 0,
        ]);
        $allianceResponse->assertStatus(200);
        $allianceResponse->assertSeeHtml('var searchPosition =');
        $allianceResponse->assertSeeHtml('var searchRelId =');
    }

    /**
     * Test that Military Honour points (type 7) and Trophies / Achievements (type 20/21)
     * use distinct columns, headlines, scores, and rankings.
     */
    public function testHonorPointsAndTrophiesRankingsAreSeparate(): void
    {
        $user = User::findOrFail($this->currentUserId);
        $user->honor_points = 123;
        $user->achievement_points = 4567;
        $user->save();

        Artisan::call('ogamex:scheduler:generate-highscores');
        Artisan::call('ogamex:scheduler:generate-highscore-ranks');

        $highscore = Highscore::where('player_id', $user->id)->firstOrFail();
        $this->assertSame(123, (int) $highscore->honor_points);
        $this->assertSame(4567, (int) $highscore->achievements);
        $this->assertGreaterThan(0, (int) $highscore->honor_rank);
        $this->assertGreaterThan(0, (int) $highscore->achievements_rank);

        // Military -> Honour points (type 7)
        $honorResponse = $this->post(route('highscore.ajax'), [
            '_token' => csrf_token(),
            'category' => 1,
            'type' => 7,
        ]);
        $honorResponse->assertStatus(200);
        $honorResponse->assertSee(__('t_ingame.highscore.honour_points'));
        $honorResponse->assertSee('123');
        $honorResponse->assertDontSee(__('t_ingame.highscore.show_trophy_points'));

        // Trophies main tab (type 20)
        $trophiesResponse = $this->post(route('highscore.ajax'), [
            '_token' => csrf_token(),
            'category' => 1,
            'type' => 20,
        ]);
        $trophiesResponse->assertStatus(200);
        $trophiesResponse->assertSee(__('t_ingame.highscore.show_trophy_points'));
        $trophiesResponse->assertSee('4,567');

        // Trophies subnav button (type 21)
        $trophiesSubResponse = $this->post(route('highscore.ajax'), [
            '_token' => csrf_token(),
            'category' => 1,
            'type' => 21,
        ]);
        $trophiesSubResponse->assertStatus(200);
        $trophiesSubResponse->assertSee(__('t_ingame.highscore.show_trophy_points'));
        $trophiesSubResponse->assertSee('4,567');
    }
}

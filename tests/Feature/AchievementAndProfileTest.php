<?php

namespace Tests\Feature;

use OGame\Models\User;
use OGame\Services\AchievementService;
use OGame\Services\UserTitleService;
use Tests\IsolatedAccountTestCase;

class AchievementAndProfileTest extends IsolatedAccountTestCase
{
    /**
     * Test profile page loads with 200 OK.
     */
    public function testProfilePageLoadsSuccessfully(): void
    {
        $response = $this->get('/profile');
        $response->assertStatus(200);
        $response->assertSee(__('t_profile.achievements_heading'));
        $response->assertSee(__('t_profile.achievement_points'));
    }

    /**
     * Test achievement multi-tier advancement and title unlocking.
     */
    public function testAchievementProgressionAndTitleReward(): void
    {
        /** @var User $user */
        $user = auth()->user();
        $achievementService = app(AchievementService::class);
        $userTitleService = app(UserTitleService::class);

        // Initial state
        $summary = $achievementService->getSummary($user);
        $this->assertEquals(0, $summary['total_points']);

        // Advance mine builder achievement (cumulative levels)
        $achievementService->setProgress($user, 'mine_builder', 30);
        $user->refresh();

        $achievements = $achievementService->getUserAchievements($user);
        $this->assertEquals(2, $achievements['mine_builder']['current_tier']); // Tier 2 reached (10, 30)
        $this->assertEquals(35, $user->achievement_points); // 10 + 25 = 35 pts

        // Advance mine builder to max tier 5 (150)
        $achievementService->setProgress($user, 'mine_builder', 150);
        $user->refresh();

        $achievements = $achievementService->getUserAchievements($user);
        $this->assertTrue($achievements['mine_builder']['is_completed']);
        $this->assertEquals(5, $achievements['mine_builder']['current_tier']);

        // Check if title 'grand_builder' was awarded
        $titles = $userTitleService->getUserTitles($user);
        $this->assertTrue($titles->contains('title_key', 'grand_builder'));

        // Set active title via HTTP POST
        $titleResponse = $this->postJson('/profile/set-title', [
            'title_key' => 'grand_builder',
        ]);
        $titleResponse->assertStatus(200);
        $titleResponse->assertJson(['success' => true]);

        $activeTitle = $userTitleService->getActiveTitle($user);
        $this->assertNotNull($activeTitle);
        $this->assertEquals('grand_builder', $activeTitle->title_key);

        // Set avatar badge via HTTP POST
        $badgeResponse = $this->postJson('/profile/set-badge', [
            'badge' => 'emperor',
        ]);
        $badgeResponse->assertStatus(200);
        $badgeResponse->assertJson(['success' => true]);

        $user->refresh();
        $this->assertEquals('emperor', $user->avatar_badge);
    }
}

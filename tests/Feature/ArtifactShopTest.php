<?php

namespace Tests\Feature;

use OGame\Models\User;
use Tests\IsolatedAccountTestCase;

class ArtifactShopTest extends IsolatedAccountTestCase
{
    /**
     * Test accessing artifact shop page returns 200 and renders images.
     */
    public function testArtifactShopPageLoadsSuccessfully(): void
    {
        $user = User::findOrFail($this->currentUserId);

        $response = $this->actingAs($user)->get(route('artifactshop.index'));
        $response->assertStatus(200);
        $response->assertSee('js_shopScrollBox', false);
        $response->assertSee('/img/icons/items/d30adc014f454f6af9e14240313969dd.webp', false);
    }

    /**
     * Test buying item without enough artifacts fails.
     */
    public function testArtifactShopBuyItemWithoutEnoughArtifactsFails(): void
    {
        $user = User::findOrFail($this->currentUserId);
        $user->artifacts = 100;
        $user->save();

        $response = $this->actingAs($user)->postJson(route('artifactshop.buy'), [
            'tier_id' => 1,
            'item_id' => 'kraken_platine_lf',
        ]);

        $response->assertStatus(400);
        $response->assertJson(['success' => false]);
    }

    /**
     * Test buying item with enough artifacts succeeds and credits inventory.
     */
    public function testArtifactShopBuyItemWithEnoughArtifactsSucceeds(): void
    {
        $user = User::findOrFail($this->currentUserId);
        $user->artifacts = 500;
        $user->save();

        $response = $this->actingAs($user)->postJson(route('artifactshop.buy'), [
            'tier_id' => 1,
            'item_id' => 'kraken_platine_lf',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'artifacts' => 265, // 500 - 235
        ]);

        $user->refresh();
        $this->assertEquals(265, $user->artifacts);

        // Check inventory has the item
        $this->assertDatabaseHas('user_items', [
            'user_id' => $user->id,
            'item_ref' => 'item_d30adc014f454f6a_200',
            'amount' => 3,
        ]);
    }

    /**
     * Test claiming bonus item without commanding staff fails.
     */
    public function testArtifactShopClaimBonusWithoutOfficersFails(): void
    {
        $user = User::findOrFail($this->currentUserId);
        $user->officer_commander_until = null;
        $user->officer_admiral_until = null;
        $user->officer_engineer_until = null;
        $user->officer_geologist_until = null;
        $user->officer_technocrat_until = null;
        $user->save();

        $response = $this->actingAs($user)->postJson(route('artifactshop.buy'), [
            'tier_id' => 1,
            'item_id' => 'bonus_item',
        ]);

        $response->assertStatus(400);
        $response->assertJson(['success' => false]);
    }

    /**
     * Test claiming bonus item with commanding staff succeeds for free.
     */
    public function testArtifactShopClaimBonusWithOfficersSucceeds(): void
    {
        $user = User::findOrFail($this->currentUserId);
        $future = now()->addDays(7);
        $user->officer_commander_until = $future;
        $user->officer_admiral_until = $future;
        $user->officer_engineer_until = $future;
        $user->officer_geologist_until = $future;
        $user->officer_technocrat_until = $future;
        $user->artifacts = 300;
        $user->save();

        $response = $this->actingAs($user)->postJson(route('artifactshop.buy'), [
            'tier_id' => 1,
            'item_id' => 'bonus_item',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'artifacts' => 300, // free, no deduction
        ]);

        $user->refresh();
        $this->assertEquals(300, $user->artifacts);

        // Check inventory has the bonus item
        $this->assertDatabaseHas('user_items', [
            'user_id' => $user->id,
            'item_ref' => 'item_d6139fe75fe33446_240',
            'amount' => 2,
        ]);

        // Second claim of the same bonus slot must be rejected (no infinite free items)
        $repeat = $this->actingAs($user)->postJson(route('artifactshop.buy'), [
            'tier_id' => 1,
            'item_id' => 'bonus_item',
        ]);
        $repeat->assertStatus(400);
        $repeat->assertJson(['success' => false]);
    }

    /**
     * Security: players cannot skip straight to Tier 7 artifact_pack_2000 or loop it for infinite artifacts.
     */
    public function testArtifactShopEnforcesSequentialTiersAndPreventsArtifactPackLoop(): void
    {
        $user = User::findOrFail($this->currentUserId);
        $user->artifacts = 5000;
        $user->save();

        // Jumping directly to Tier 7 without claiming Tiers 1..6 must fail
        $skip = $this->actingAs($user)->postJson(route('artifactshop.buy'), [
            'tier_id' => 7,
            'item_id' => 'artifact_pack_2000',
        ]);
        $skip->assertStatus(400);
        $skip->assertJson(['success' => false]);

        // Duplicate purchase of Tier 1 standard slot must also fail
        $first = $this->actingAs($user)->postJson(route('artifactshop.buy'), [
            'tier_id' => 1,
            'item_id' => 'kraken_platine_lf',
        ]);
        $first->assertStatus(200);

        $second = $this->actingAs($user)->postJson(route('artifactshop.buy'), [
            'tier_id' => 1,
            'item_id' => 'newtron_platine_lf',
        ]);
        $second->assertStatus(400);
        $second->assertJson(['success' => false]);
    }
}

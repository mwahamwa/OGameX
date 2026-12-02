<?php

namespace Tests\Feature;

use OGame\Models\User;
use OGame\Services\AllianceService;
use OGame\Services\AllianceWarService;
use Tests\IsolatedAccountTestCase;

class AllianceWarTest extends IsolatedAccountTestCase
{
    private function uniqueTag(string $prefix = 'WAR'): string
    {
        return $prefix . substr(md5(uniqid((string) mt_rand(), true)), 0, 4);
    }

    private function uniqueName(string $prefix = 'War Alliance'): string
    {
        return $prefix . ' ' . substr(md5(uniqid((string) mt_rand(), true)), 0, 6);
    }

    public function testDeclareWarAndTrackDamage(): void
    {
        $allianceService = resolve(AllianceService::class);
        $warService = resolve(AllianceWarService::class);

        $ally1 = $allianceService->createAlliance($this->currentUserId, $this->uniqueTag('W1'), $this->uniqueName('Empire Alpha'));
        $otherUser = User::factory()->create();
        $ally2 = $allianceService->createAlliance($otherUser->id, $this->uniqueTag('W2'), $this->uniqueName('Dominion Beta'));

        // Declare War
        $war = $warService->declareWar($ally1, $ally2, 'Casus Belli: Total galactic domination');
        $this->assertEquals('active', $war->status);
        $this->assertEquals($ally1->id, $war->attacker_alliance_id);
        $this->assertEquals($ally2->id, $war->defender_alliance_id);

        // Record battle outcome
        $warService->recordBattleLosses($ally1->id, $ally2->id, 150000, 30000, 50000, 25000, 10000);

        $war->refresh();
        $this->assertEquals(1, $war->battles_count);
        $this->assertEquals(150000, $war->attacker_damage_points);
        $this->assertEquals(30000, $war->defender_damage_points);
        $this->assertEquals(50000, $war->attacker_raided_metal);
        $this->assertEquals(25000, $war->attacker_raided_crystal);
        $this->assertEquals(10000, $war->attacker_raided_deuterium);

        // Request ceasefire and resolve peace
        $warService->requestCeasefire($war, $ally2);
        $war->refresh();
        $this->assertEquals('ceasefire_requested_by_defender', $war->status);

        $warService->requestCeasefire($war, $ally1);
        $war->refresh();
        $this->assertEquals('peace_agreed', $war->status);
        $this->assertEquals($ally1->id, $war->winner_alliance_id);
        $this->assertNotNull($war->ended_at);
    }

    public function testDiplomaticPacts(): void
    {
        $allianceService = resolve(AllianceService::class);
        $warService = resolve(AllianceWarService::class);

        $ally1 = $allianceService->createAlliance($this->currentUserId, $this->uniqueTag('P1'), $this->uniqueName('Federation 1'));
        $otherUser = User::factory()->create();
        $ally2 = $allianceService->createAlliance($otherUser->id, $this->uniqueTag('P2'), $this->uniqueName('Federation 2'));

        // Propose NAP
        $pact = $warService->proposePact($ally1, $ally2, 'nap');
        $this->assertEquals('pending', $pact->status);
        $this->assertEquals($ally1->id, $pact->initiated_by_alliance_id);

        // Accept NAP
        $accepted = $warService->acceptPact($pact, $ally2);
        $this->assertTrue($accepted);
        $pact->refresh();
        $this->assertEquals('active', $pact->status);
        $this->assertNotNull($pact->activated_at);

        // Cancel NAP
        $cancelled = $warService->cancelPact($pact, $ally1);
        $this->assertTrue($cancelled);
        $pact->refresh();
        $this->assertEquals('cancelled', $pact->status);
    }
}

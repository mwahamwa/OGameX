<?php

namespace Tests\Feature;

use OGame\Factories\GameMessageFactory;
use OGame\Models\Alliance;
use OGame\Models\Message;
use OGame\Models\User;
use OGame\Services\AllianceService;
use OGame\Services\AllianceWarService;
use OGame\Services\BbCodeParserService;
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

    /**
     * Security: third-party alliances cannot accept pacts, ended wars are not matched as active,
     * BBCode/URLs block javascript:, and GameMessage escapes user params.
     */
    public function testDiplomacySecurityAndXssSanitization(): void
    {
        $allianceService = resolve(AllianceService::class);
        $warService = resolve(AllianceWarService::class);

        $ally1 = $allianceService->createAlliance($this->currentUserId, $this->uniqueTag('S1'), $this->uniqueName('Sec Alpha'));
        $u2 = User::factory()->create();
        $ally2 = $allianceService->createAlliance($u2->id, $this->uniqueTag('S2'), $this->uniqueName('Sec Beta'));
        $u3 = User::factory()->create();
        $ally3 = $allianceService->createAlliance($u3->id, $this->uniqueTag('S3'), $this->uniqueName('Sec Gamma'));

        // Third-party Alliance C cannot accept a pending pact between A and B
        $pact = $warService->proposePact($ally1, $ally2, 'nap');
        $this->assertFalse($warService->acceptPact($pact, $ally3));
        $pact->refresh();
        $this->assertSame('pending', $pact->status);

        // Ended historical war must NOT be returned by getActiveWarBetween()
        $war = $warService->declareWar($ally1, $ally2, 'History test');
        $warService->endWarWithPeace($war);
        $this->assertNull($warService->getActiveWarBetween($ally1->id, $ally2->id));

        // BBCode rejects javascript: URLs and AllianceService rejects javascript: homepage
        $bbcode = resolve(BbCodeParserService::class);
        $parsed = $bbcode->parse('[url=javascript:alert(1)]Click[/url] <img src=x onerror=alert(1)>');
        $this->assertStringNotContainsString('href="javascript:', $parsed);
        $this->assertStringNotContainsString('<img', $parsed);

        $this->expectExceptionMessage('http://');
        try {
            $allianceService->updateSettings($ally1->id, $this->currentUserId, ['homepage' => 'javascript:alert(1)']);
        } finally {
            // Also verify GameMessage escapes HTML payloads inside user-controlled params
            $msg = new Message();
            $msg->user_id = $this->currentUserId;
            $msg->key = 'alliance_broadcast';
            $msg->params = ['alliance_name' => '<b>Ally</b>', 'sender_name' => 'Eve', 'message' => '<img src=x onerror=alert(1)>'];
            $msg->save();
            $body = GameMessageFactory::createGameMessage($msg)->getBody();
            $this->assertStringNotContainsString('<img', $body);
            $this->assertStringContainsString('&lt;img', $body);
        }
    }
}

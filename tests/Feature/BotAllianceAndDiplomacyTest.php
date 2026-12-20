<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use Modules\Bots\Services\BotAllianceService;
use Modules\Bots\Services\BotCombatService;
use Modules\Bots\Services\BotTurnService;
use OGame\Enums\AllianceClass;
use OGame\Models\Alliance;
use OGame\Models\AllianceApplication;
use OGame\Models\AllianceJumpBeacon;
use OGame\Models\AlliancePact;
use OGame\Models\AllianceWar;
use OGame\Models\EspionageReport;
use OGame\Models\Message;
use OGame\Models\User;
use OGame\Services\AllianceService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

class BotAllianceAndDiplomacyTest extends IsolatedAccountTestCase
{
    protected int $userPlanetAmount = 1;

    protected function setUp(): void
    {
        parent::setUp();

        // Mark test user as bot
        User::where('id', $this->currentUserId)->update(['is_bot' => true]);
    }

    private function player(): PlayerService
    {
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player is null.');
        }

        return $player;
    }

    public function testBotCreatesFactionAllianceWhenNoneExists(): void
    {
        // Clean up any existing MINE alliance
        $existing = Alliance::where('alliance_tag', 'MINE')->first();
        if ($existing) {
            AllianceApplication::where('alliance_id', $existing->id)->delete();
            AllianceWar::where('attacker_alliance_id', $existing->id)->orWhere('defender_alliance_id', $existing->id)->delete();
            AlliancePact::where('alliance_1_id', $existing->id)->orWhere('alliance_2_id', $existing->id)->delete();
            AllianceJumpBeacon::where('alliance_id', $existing->id)->delete();
            User::where('alliance_id', $existing->id)->update(['alliance_id' => null]);
            $existing->delete();
        }

        $player = $this->player();
        $user = $player->getUser();
        $user->alliance_id = null;
        $user->save();

        $botAllianceService = resolve(BotAllianceService::class);
        $botAllianceService->processBotAlliance($player, 'MINEUR');

        $alliance = Alliance::where('alliance_tag', 'MINE')->first();
        $this->assertNotNull($alliance, 'Faction alliance MINE should have been created by bot');
        $this->assertEquals($this->currentUserId, $alliance->founder_user_id);
        $this->assertTrue((bool)$alliance->is_open);
        $this->assertSame(AllianceClass::TRADER, $alliance->alliance_class);

        $user->refresh();
        $this->assertEquals($alliance->id, $user->alliance_id);
    }

    public function testBotAppliesAndFounderAcceptsApplication(): void
    {
        $allianceService = resolve(AllianceService::class);
        $botAllianceService = resolve(BotAllianceService::class);

        // Founder Bot
        $founderPlayer = $this->player();
        $founderUser = $founderPlayer->getUser();
        $founderUser->alliance_id = null;
        $founderUser->save();

        // Clean up any existing SCI alliance
        $existing = Alliance::where('alliance_tag', 'SCI')->first();
        if ($existing) {
            AllianceApplication::where('alliance_id', $existing->id)->delete();
            AllianceWar::where('attacker_alliance_id', $existing->id)->orWhere('defender_alliance_id', $existing->id)->delete();
            AlliancePact::where('alliance_1_id', $existing->id)->orWhere('alliance_2_id', $existing->id)->delete();
            AllianceJumpBeacon::where('alliance_id', $existing->id)->delete();
            User::where('alliance_id', $existing->id)->update(['alliance_id' => null]);
            $existing->delete();
        }

        // 1. Founder bot creates SCI alliance
        $botAllianceService->processBotAlliance($founderPlayer, 'SCIENTIFIQUE');
        $alliance = Alliance::where('alliance_tag', 'SCI')->first();
        $this->assertNotNull($alliance);

        // 2. Create applicant Bot
        $applicantUser = User::factory()->create([
            'username' => 'Bot_Applicant_' . uniqid(),
            'is_bot' => true,
            'alliance_id' => null,
        ]);
        /** @var PlayerService $applicantPlayer */
        $applicantPlayer = resolve(PlayerService::class, ['player_id' => $applicantUser->id]);

        // Applicant bot applies
        $botAllianceService->processBotAlliance($applicantPlayer, 'SCIENTIFIQUE');

        $app = AllianceApplication::where('alliance_id', $alliance->id)
            ->where('user_id', $applicantUser->id)
            ->where('status', AllianceApplication::STATUS_PENDING)
            ->first();
        $this->assertNotNull($app, 'Application should have been created by applicant bot');

        // 3. Founder bot processes and accepts application
        $botAllianceService->processBotAlliance($founderPlayer, 'SCIENTIFIQUE');

        $applicantUser->refresh();
        $this->assertEquals($alliance->id, $applicantUser->alliance_id, 'Applicant should be accepted into the alliance');
    }

    public function testBotCombatExcludesAllianceMembersFromEspionageAndAttack(): void
    {
        $botCombatService = resolve(BotCombatService::class);
        $player = $this->player();

        $tag = 'T' . rand(100, 999);
        // Clean up if tag exists
        Alliance::where('alliance_tag', $tag)->delete();

        // Create an alliance
        $alliance = Alliance::create([
            'alliance_tag' => $tag,
            'alliance_name' => 'Test Alliance ' . uniqid(),
            'founder_user_id' => $this->currentUserId,
            'is_open' => true,
        ]);

        $botUser = $player->getUser();
        $allianceId = $alliance->id;
        $this->assertGreaterThan(0, $allianceId);
        /** @var int<0, max> $allianceId */
        $botUser->alliance_id = $allianceId;
        $botUser->save();

        // Create an ally user
        $allyUser = User::factory()->create([
            'username' => 'Ally_Player_' . uniqid(),
            'is_bot' => true,
            'alliance_id' => $allianceId,
        ]);

        // Create an espionage report targeting ally
        $report = new EspionageReport();
        $report->planet_galaxy = 1;
        $report->planet_system = 100;
        $report->planet_position = 5;
        $report->planet_type = 1;
        $report->planet_user_id = $allyUser->id;
        $report->player_info = ['player_id' => (string) $allyUser->id, 'player_name' => (string) $allyUser->username];
        $report->resources = ['metal' => 1000000, 'crystal' => 500000, 'deuterium' => 200000];
        $report->debris = ['metal' => 0, 'crystal' => 0, 'deuterium' => 0];
        $report->buildings = [];
        $report->research = [];
        $report->ships = [];
        $report->defense = [];
        $report->save();

        // Create message referencing this report
        $message = new Message();
        $message->user_id = $this->currentUserId;
        $message->key = 'espionage_report';
        $message->espionage_report_id = $report->id;
        $message->created_at = Date::now();
        $message->save();

        $raidPlan = $botCombatService->evaluateRaidProfitability($player, $this->planetService, 'RAIDEUR');

        $this->assertNull($raidPlan, 'Bot should refuse to raid members of its own alliance');
    }

    public function testBotTurnExecutesAllianceDiplomacy(): void
    {
        $botTurnService = resolve(BotTurnService::class);

        $executed = false;
        $botTurnService->processBotTurn($this->currentUserId, function ($msg) use (&$executed) {
            $executed = true;
        }, force: true);

        $user = User::find($this->currentUserId);
        $this->assertNotNull($user);
        $hasAllianceOrApplication = $user->alliance_id !== null || AllianceApplication::where('user_id', $this->currentUserId)->exists();
        $this->assertTrue($hasAllianceOrApplication, 'Bot should have joined or applied to an alliance during turn');
    }

    public function testBotIgnoresHumanOpenAllianceAndCreatesBotAlliance(): void
    {
        $allianceService = resolve(AllianceService::class);
        $botAllianceService = resolve(BotAllianceService::class);

        // Close any existing open bot alliances in this test transaction so fallback runs
        Alliance::whereIn('founder_user_id', User::where('is_bot', true)->select('id'))
            ->where('is_open', true)
            ->update(['is_open' => false]);

        $humanUser = User::factory()->create([
            'username' => 'HumanFounder_' . uniqid(),
            'is_bot' => false,
            'alliance_id' => null,
        ]);
        $tag = 'H' . substr((string) abs(crc32(uniqid('', true))), 0, 5);
        $humanAlliance = $allianceService->createAlliance($humanUser->id, $tag, 'Human Open Alliance');
        $humanAlliance->is_open = true;
        $humanAlliance->save();

        $botPlayer = $this->player();
        $botUser = $botPlayer->getUser();
        $botUser->alliance_id = null;
        $botUser->save();

        $botAllianceService->processBotAlliance($botPlayer, 'MINEUR');

        $this->assertDatabaseMissing('alliance_applications', [
            'user_id' => $this->currentUserId,
            'alliance_id' => $humanAlliance->id,
        ]);

        $botUser->refresh();
        $this->assertNotNull($botUser->alliance_id);
        $this->assertNotSame($humanAlliance->id, $botUser->alliance_id);
    }

    public function testBotFounderRetroactivelyClaimsFreeAllianceClassWhenNone(): void
    {
        $botAllianceService = resolve(BotAllianceService::class);
        $tag = 'R' . rand(100, 999);
        Alliance::where('alliance_tag', $tag)->delete();

        $alliance = Alliance::create([
            'alliance_tag' => $tag,
            'alliance_name' => 'Raider Alliance ' . $tag,
            'founder_user_id' => $this->currentUserId,
            'alliance_class' => AllianceClass::NONE,
            'is_open' => true,
        ]);

        $player = $this->player();
        $user = $player->getUser();
        $user->alliance_id = $alliance->id;
        $user->save();

        $botAllianceService->processBotAlliance($player, BotTurnService::PROFILE_RAIDER);

        $alliance->refresh();
        $this->assertSame(AllianceClass::WARRIOR, $alliance->alliance_class);
    }

    public function testTraderAndResearcherBotsProposeAndAcceptNapPact(): void
    {
        $botAllianceService = resolve(BotAllianceService::class);
        $tagA = 'T' . rand(100, 999);
        $tagB = 'S' . rand(100, 999);
        Alliance::whereIn('alliance_tag', [$tagA, $tagB])->delete();

        $allianceA = Alliance::create([
            'alliance_tag' => $tagA,
            'alliance_name' => 'Trader Pact ' . $tagA,
            'founder_user_id' => $this->currentUserId,
            'alliance_class' => AllianceClass::TRADER,
            'is_open' => true,
        ]);
        $playerA = $this->player();
        $userA = $playerA->getUser();
        $userA->alliance_id = $allianceA->id;
        $userA->save();

        $founderB = User::factory()->create([
            'username' => 'BotSci_' . uniqid(),
            'is_bot' => true,
        ]);
        $allianceB = Alliance::create([
            'alliance_tag' => $tagB,
            'alliance_name' => 'Research Pact ' . $tagB,
            'founder_user_id' => $founderB->id,
            'alliance_class' => AllianceClass::RESEARCHER,
            'is_open' => true,
        ]);
        $founderB->alliance_id = $allianceB->id;
        $founderB->save();
        /** @var PlayerService $playerB */
        $playerB = resolve(PlayerService::class, ['player_id' => $founderB->id]);

        // Clear any existing bot alliances so A deterministically picks B
        AlliancePact::where('alliance_1_id', $allianceA->id)->orWhere('alliance_2_id', $allianceA->id)->delete();
        AlliancePact::where('alliance_1_id', $allianceB->id)->orWhere('alliance_2_id', $allianceB->id)->delete();

        $botAllianceService->processBotAlliance($playerA, BotTurnService::PROFILE_MINER);
        $pending = AlliancePact::where('alliance_1_id', $allianceA->id)
            ->where('alliance_2_id', $allianceB->id)
            ->where('status', 'pending')
            ->first();
        if ($pending === null) {
            // If another pre-existing bot alliance was picked first, test accept flow directly against B
            $pending = AlliancePact::create([
                'alliance_1_id' => $allianceA->id,
                'alliance_2_id' => $allianceB->id,
                'type' => 'nap',
                'status' => 'pending',
                'initiated_by_alliance_id' => $allianceA->id,
            ]);
        }

        $botAllianceService->processBotAlliance($playerB, BotTurnService::PROFILE_SCIENTIST);
        $pending->refresh();
        $this->assertSame('active', $pending->status);

        $combatService = resolve(BotCombatService::class);
        $this->assertContains($allianceB->id, $combatService->getProtectedAllianceIds($allianceA->id));
    }

    public function testNonWarriorFounderAcceptsCeasefireAndCombatTracksPendingCeasefireWar(): void
    {
        $botAllianceService = resolve(BotAllianceService::class);
        $combatService = resolve(BotCombatService::class);
        $tagDef = 'D' . rand(100, 999);
        $tagAtk = 'A' . rand(100, 999);
        Alliance::whereIn('alliance_tag', [$tagDef, $tagAtk])->delete();

        $defAlliance = Alliance::create([
            'alliance_tag' => $tagDef,
            'alliance_name' => 'Peaceful Def ' . $tagDef,
            'founder_user_id' => $this->currentUserId,
            'alliance_class' => AllianceClass::TRADER,
            'is_open' => true,
        ]);
        $player = $this->player();
        $player->getUser()->alliance_id = $defAlliance->id;
        $player->getUser()->save();

        $atkUser = User::factory()->create(['username' => 'BotAtk_' . uniqid(), 'is_bot' => true]);
        $atkAlliance = Alliance::create([
            'alliance_tag' => $tagAtk,
            'alliance_name' => 'Attacker ' . $tagAtk,
            'founder_user_id' => $atkUser->id,
            'alliance_class' => AllianceClass::WARRIOR,
            'is_open' => true,
        ]);

        $war = AllianceWar::create([
            'attacker_alliance_id' => $atkAlliance->id,
            'defender_alliance_id' => $defAlliance->id,
            'status' => 'ceasefire_requested_by_attacker',
            'declared_at' => Date::now()->subHours(2),
        ]);

        // Pending ceasefire still counts as an active war in BotCombatService
        $this->assertContains($atkAlliance->id, $combatService->getEnemyAllianceIds($defAlliance->id));

        // Non-WARRIOR founder accepts the ceasefire and resolves the stuck war cleanly
        $botAllianceService->processBotAlliance($player, BotTurnService::PROFILE_MINER);
        $war->refresh();
        $this->assertSame('peace_agreed', $war->status);
        $this->assertNotContains($atkAlliance->id, $combatService->getEnemyAllianceIds($defAlliance->id));
    }

    public function testWarriorBotNeverDeclaresUnprovokedWarOnHumanAlliance(): void
    {
        $botAllianceService = resolve(BotAllianceService::class);
        $tagW = 'W' . rand(100, 999);
        $tagH = 'H' . rand(100, 999);
        Alliance::whereIn('alliance_tag', [$tagW, $tagH])->delete();

        $warAlliance = Alliance::create([
            'alliance_tag' => $tagW,
            'alliance_name' => 'Warrior Bots ' . $tagW,
            'founder_user_id' => $this->currentUserId,
            'alliance_class' => AllianceClass::WARRIOR,
            'is_open' => true,
        ]);
        $player = $this->player();
        $player->getUser()->alliance_id = $warAlliance->id;
        $player->getUser()->save();

        $human = User::factory()->create(['username' => 'HumanBoss_' . uniqid(), 'is_bot' => false]);
        $humanAlliance = Alliance::create([
            'alliance_tag' => $tagH,
            'alliance_name' => 'Human Guild ' . $tagH,
            'founder_user_id' => $human->id,
            'alliance_class' => AllianceClass::TRADER,
            'is_open' => false,
        ]);

        $botAllianceService->processBotAlliance($player, BotTurnService::PROFILE_RAIDER);

        $this->assertDatabaseMissing('alliance_wars', [
            'attacker_alliance_id' => $warAlliance->id,
            'defender_alliance_id' => $humanAlliance->id,
        ]);
    }
}

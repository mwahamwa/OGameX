<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\ProjectOrion\Models\OrionAnomaly;
use Modules\ProjectOrion\Services\OrionAnomalyService;
use OGame\Models\BattleReport;
use OGame\Models\Message;
use OGame\Models\User;
use Tests\IsolatedAccountTestCase;

class PreMepFixesTest extends IsolatedAccountTestCase
{
    public function testOverviewAndDirectivesChapterEightReturnHttp200(): void
    {
        $overview = $this->get('/overview');
        $overview->assertStatus(200);

        $ch8 = $this->get('/directives/layer?chapterId=4008');
        $ch8->assertStatus(200);
        $ch8->assertSee('Directive VIII');
    }

    public function testCleanupBattleReportsDeletesBotReportWhenBotMessageIsNewerThanCutoff(): void
    {
        $humanUserId = $this->currentUserId;

        /** @var User $botUser */
        $botUser = User::factory()->create([
            'username' => '[BOT] CleanupTestBot_' . uniqid(),
            'email' => 'bot_' . uniqid() . '@bot.local',
            'is_bot' => true,
        ]);

        $oldTime = Date::now()->subHours(48);

        $botReport = new BattleReport();
        $botReport->planet_galaxy = 1;
        $botReport->planet_system = 1;
        $botReport->planet_position = 1;
        $botReport->planet_type = 1;
        $botReport->planet_user_id = $botUser->id;
        $botReport->created_at = $oldTime;
        $botReport->updated_at = $oldTime;
        $botReport->save();

        // Bot message referencing old report is NEWER than cutoff (24h), which previously triggered FK 1451
        $botMessage = new Message();
        $botMessage->user_id = $botUser->id;
        $botMessage->key = 'battle_report';
        $botMessage->battle_report_id = $botReport->id;
        $botMessage->created_at = Date::now()->subHour();
        $botMessage->updated_at = Date::now()->subHour();
        $botMessage->save();

        $humanReport = new BattleReport();
        $humanReport->planet_galaxy = 1;
        $humanReport->planet_system = 1;
        $humanReport->planet_position = 2;
        $humanReport->planet_type = 1;
        $humanReport->planet_user_id = $humanUserId;
        $humanReport->created_at = $oldTime;
        $humanReport->updated_at = $oldTime;
        $humanReport->save();

        $humanMessage = new Message();
        $humanMessage->user_id = $humanUserId;
        $humanMessage->key = 'battle_report';
        $humanMessage->battle_report_id = $humanReport->id;
        $humanMessage->created_at = Date::now()->subHour();
        $humanMessage->updated_at = Date::now()->subHour();
        $humanMessage->save();

        $exitCode = Artisan::call('ogamex:scheduler:cleanup-battle-reports', ['--bot-hours' => 24]);
        $this->assertSame(0, $exitCode);

        $this->assertNull(Message::find($botMessage->id));
        $this->assertNull(BattleReport::find($botReport->id));
        $this->assertNotNull(Message::find($humanMessage->id));
        $this->assertNotNull(BattleReport::find($humanReport->id));
    }

    public function testResolveAllDueWavesExpiresOrphanedAnomalyWithoutThrowing(): void
    {
        /** @var User $tempUser */
        $tempUser = User::factory()->create();

        /** @var User $secondUser */
        $secondUser = User::factory()->create();

        $anomalyDeletedOwner = OrionAnomaly::create([
            'user_id' => $tempUser->id,
            'galaxy' => 1,
            'system' => 1,
            'position' => 16,
            'level' => 1,
            'mode' => OrionAnomaly::MODE_PVE,
            'mission_archetype' => 'pirate_armada',
            'total_waves' => 1,
            'current_wave' => 1,
            'status' => OrionAnomaly::STATUS_IN_PROGRESS,
            'waves_payload' => [['ships' => ['light_fighter' => 1]]],
            'rewards_payload' => [],
            'scan_lithium_cost' => 0,
            'claim_lithium_cost' => 0,
            'active_fleet_ships' => ['light_fighter' => 5],
            'active_user_id' => $tempUser->id,
            'wave_resolves_at' => Date::now()->subMinute(),
            'expires_at' => Date::now()->addHour(),
        ]);

        $anomalyValidOwnerDeletedActiveUser = OrionAnomaly::create([
            'user_id' => $this->currentUserId,
            'galaxy' => 1,
            'system' => 2,
            'position' => 16,
            'level' => 1,
            'mode' => OrionAnomaly::MODE_PVP,
            'mission_archetype' => 'pirate_armada',
            'total_waves' => 1,
            'current_wave' => 1,
            'status' => OrionAnomaly::STATUS_IN_PROGRESS,
            'waves_payload' => [['ships' => ['light_fighter' => 1]]],
            'rewards_payload' => [],
            'scan_lithium_cost' => 0,
            'claim_lithium_cost' => 0,
            'active_fleet_ships' => ['light_fighter' => 5],
            'active_user_id' => $secondUser->id,
            'wave_resolves_at' => Date::now()->subMinute(),
            'expires_at' => Date::now()->addHour(),
        ]);

        DB::statement('SET FOREIGN_KEY_CHECKS = 0;');
        try {
            User::whereKey($tempUser->id)->delete();
            User::whereKey($secondUser->id)->delete();
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS = 1;');
        }

        $resolved = app(OrionAnomalyService::class)->resolveAllDueWaves();
        $this->assertSame(0, $resolved);

        $this->assertNull($anomalyDeletedOwner->fresh());

        $fresh2 = $anomalyValidOwnerDeletedActiveUser->fresh();
        $this->assertNotNull($fresh2);
        $this->assertSame(OrionAnomaly::STATUS_EXPIRED, $fresh2->status);
        $this->assertNull($fresh2->wave_resolves_at);
        $this->assertNull($fresh2->active_user_id);
    }
}

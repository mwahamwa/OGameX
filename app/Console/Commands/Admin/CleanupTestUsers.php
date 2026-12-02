<?php

namespace OGame\Console\Commands\Admin;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use OGame\Models\Alliance;
use OGame\Models\AllianceHighscore;
use OGame\Models\BuildingQueue;
use OGame\Models\DarkMatterTransaction;
use OGame\Models\FleetMission;
use OGame\Models\Highscore;
use OGame\Models\Message;
use OGame\Models\Planet;
use OGame\Models\PlanetActiveItem;
use OGame\Models\ResearchQueue;
use OGame\Models\UnitQueue;
use OGame\Models\User;
use OGame\Models\UserTech;

#[Description('Purge all test/seed users and their associated planets, alliances, queues and data.')]
#[Signature('ogamex:admin:cleanup-test-users {--force : Skip confirmation prompt}')]
class CleanupTestUsers extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $testUsers = User::query()
            ->where(function ($q) {
                $q->where('email', 'LIKE', '%@example.com')
                    ->orWhere('email', 'LIKE', '%@test.example.com')
                    ->orWhere('email', 'LIKE', '%@test.com')
                    ->orWhere('email', 'LIKE', '%@ogamex.local')
                    ->orWhere('username', 'LIKE', 'Test_Bot_%')
                    ->orWhere('username', 'LIKE', 'testuser_%');
            })
            ->whereNotIn('id', [1, 2])
            ->whereDoesntHave('roles', function ($q) {
                $q->where('name', 'admin');
            })
            ->where('email', 'NOT LIKE', '%@bot.local')
            ->where('username', 'NOT LIKE', '[BOT]%')
            ->get();

        $userCount = $testUsers->count();
        if ($userCount > 0) {
            $this->warn("Found {$userCount} test users to delete.");

            if (!$this->option('force')) {
                if (!$this->confirm("Are you sure you want to purge {$userCount} test users and all their associated data?")) {
                    $this->info('Operation cancelled.');
                    return self::SUCCESS;
                }
            }
        } else {
            $this->info('No test users found. Checking for test and orphaned alliances/data...');
        }

        $this->info('Starting test users and orphaned alliances cleanup...');
        $startTime = microtime(true);

        $userIds = $testUsers->pluck('id')->all();
        $planetIds = Planet::whereIn('user_id', $userIds)->pluck('id')->all();

        DB::statement('SET FOREIGN_KEY_CHECKS = 0;');

        try {
            // 1. Queues
            $this->line('  - Deleting building, unit and research queues...');
            BuildingQueue::whereIn('planet_id', $planetIds)->delete();
            UnitQueue::whereIn('planet_id', $planetIds)->delete();
            ResearchQueue::whereIn('planet_id', $planetIds)->delete();
            DB::table('custom_ship_queues')->whereIn('planet_id', $planetIds)->delete();

            // 2. Fleet missions
            $this->line('  - Deleting fleet missions...');
            FleetMission::whereIn('user_id', $userIds)
                ->orWhereIn('planet_id_from', $planetIds)
                ->orWhereIn('planet_id_to', $planetIds)
                ->delete();

            // 3. Planet items, lifeforms and moves
            $this->line('  - Deleting planet active items, lifeforms, moves and wreck fields...');
            PlanetActiveItem::whereIn('planet_id', $planetIds)->delete();
            DB::table('planet_lifeforms')->whereIn('planet_id', $planetIds)->delete();
            DB::table('planet_custom_ships')->whereIn('planet_id', $planetIds)->delete();
            DB::table('alliance_jump_beacons')->whereIn('planet_id', $planetIds)->delete();
            DB::table('planet_moves')->whereIn('planet_id', $planetIds)->delete();
            DB::table('wreck_fields')->whereIn('owner_player_id', $userIds)->delete();

            // 4. Fleet unions and templates
            DB::table('fleet_union_invites')->whereIn('user_id', $userIds)->delete();
            DB::table('fleet_unions')->whereIn('user_id', $userIds)->delete();
            DB::table('fleet_templates')->whereIn('user_id', $userIds)->delete();

            // 5. User social, messages and interactions
            $this->line('  - Deleting messages, notes, chat and buddy requests...');
            Message::whereIn('user_id', $userIds)->delete();
            DB::table('notes')->whereIn('user_id', $userIds)->delete();
            DB::table('chat_messages')->whereIn('sender_id', $userIds)->orWhereIn('recipient_id', $userIds)->delete();
            DB::table('buddy_requests')->whereIn('sender_user_id', $userIds)->orWhereIn('receiver_user_id', $userIds)->delete();
            DB::table('ignored_players')->whereIn('user_id', $userIds)->orWhereIn('ignored_user_id', $userIds)->delete();
            DB::table('auction_bids')->whereIn('user_id', $userIds)->delete();
            DB::table('user_items')->whereIn('user_id', $userIds)->delete();
            DB::table('import_exports')->whereIn('user_id', $userIds)->delete();
            DB::table('user_titles')->whereIn('user_id', $userIds)->delete();
            DB::table('tournament_scores')->whereIn('user_id', $userIds)->delete();
            DB::table('lifeform_discovery_logs')->whereIn('user_id', $userIds)->delete();
            DB::table('custom_ship_blueprints')->whereIn('user_id', $userIds)->delete();

            // 6. User tech, highscore, transactions, bans, sessions and roles
            $this->line('  - Deleting user tech, highscores, transactions and roles...');
            UserTech::whereIn('user_id', $userIds)->delete();
            Highscore::whereIn('player_id', $userIds)->delete();
            DarkMatterTransaction::whereIn('user_id', $userIds)->delete();
            DB::table('bans')->whereIn('user_id', $userIds)->delete();
            DB::table('sessions')->whereIn('user_id', $userIds)->delete();
            DB::table('model_has_roles')->whereIn('model_id', $userIds)->where('model_type', User::class)->delete();
            DB::table('model_has_permissions')->whereIn('model_id', $userIds)->where('model_type', User::class)->delete();

            // 7. Alliances & Project Orion
            $this->line('  - Deleting test and orphaned alliances...');
            $existingUserIds = User::whereNotIn('id', $userIds)->pluck('id')->all();

            if (Schema::hasTable('orion_anomalies')) {
                DB::table('orion_anomalies')
                    ->whereIn('user_id', $userIds)
                    ->orWhereIn('active_user_id', $userIds)
                    ->orWhereIn('active_planet_id', $planetIds)
                    ->when(!empty($existingUserIds), function ($q) use ($existingUserIds) {
                        $q->orWhereNotIn('user_id', $existingUserIds)
                            ->orWhere(function ($sub) use ($existingUserIds) {
                                $sub->whereNotNull('active_user_id')
                                    ->whereNotIn('active_user_id', $existingUserIds);
                            });
                    })
                    ->delete();
            }
            if (Schema::hasTable('orion_group_members')) {
                DB::table('orion_group_members')
                    ->whereIn('user_id', $userIds)
                    ->orWhereIn('planet_id', $planetIds)
                    ->when(!empty($existingUserIds), fn ($q) => $q->orWhereNotIn('user_id', $existingUserIds))
                    ->delete();
            }
            if (Schema::hasTable('orion_groups')) {
                DB::table('orion_groups')
                    ->whereIn('leader_user_id', $userIds)
                    ->when(!empty($existingUserIds), fn ($q) => $q->orWhereNotIn('leader_user_id', $existingUserIds))
                    ->delete();
            }
            if (Schema::hasTable('orion_planet_converters')) {
                DB::table('orion_planet_converters')
                    ->whereIn('user_id', $userIds)
                    ->orWhereIn('planet_id', $planetIds)
                    ->when(!empty($existingUserIds), fn ($q) => $q->orWhereNotIn('user_id', $existingUserIds))
                    ->delete();
            }
            if (Schema::hasTable('orion_control_buildings')) {
                DB::table('orion_control_buildings')
                    ->whereIn('user_id', $userIds)
                    ->when(!empty($existingUserIds), fn ($q) => $q->orWhereNotIn('user_id', $existingUserIds))
                    ->delete();
            }
            if (Schema::hasTable('orion_profiles')) {
                DB::table('orion_profiles')
                    ->whereIn('user_id', $userIds)
                    ->when(!empty($existingUserIds), fn ($q) => $q->orWhereNotIn('user_id', $existingUserIds))
                    ->delete();
            }

            $testAllianceIds = Alliance::where(function ($query) use ($userIds, $existingUserIds) {
                $query->whereIn('founder_user_id', $userIds)
                    ->orWhereNotIn('founder_user_id', $existingUserIds)
                    ->orWhere('alliance_name', 'LIKE', 'Test Alliance%')
                    ->orWhere('alliance_name', 'LIKE', 'Mid Alliance%')
                    ->orWhere('alliance_name', 'LIKE', 'Top Alliance%')
                    ->orWhere('alliance_tag', 'LIKE', 'TEST%')
                    ->orWhere('alliance_tag', 'LIKE', 'TAG%');
            })->pluck('id')->all();

            // Also find alliances with 0 real members
            $allAllianceIds = Alliance::pluck('id')->all();
            foreach ($allAllianceIds as $allyId) {
                if (in_array($allyId, $testAllianceIds, true)) {
                    continue;
                }
                $memberCount = DB::table('alliance_members')
                    ->where('alliance_id', $allyId)
                    ->whereIn('user_id', $existingUserIds)
                    ->count();
                if ($memberCount === 0) {
                    $testAllianceIds[] = $allyId;
                }
            }

            $testAllianceIds = array_unique($testAllianceIds);

            if (!empty($testAllianceIds)) {
                AllianceHighscore::whereIn('alliance_id', $testAllianceIds)->delete();
                DB::table('alliance_applications')->whereIn('alliance_id', $testAllianceIds)->delete();
                DB::table('alliance_ranks')->whereIn('alliance_id', $testAllianceIds)->delete();
                DB::table('alliance_members')->whereIn('alliance_id', $testAllianceIds)->delete();
                DB::table('chat_messages')->whereIn('alliance_id', $testAllianceIds)->delete();
                Alliance::whereIn('id', $testAllianceIds)->delete();
            }

            // Cleanup any orphaned alliance records
            $validAllianceIds = Alliance::pluck('id')->all();
            AllianceHighscore::whereNotIn('alliance_id', $validAllianceIds)->delete();
            DB::table('alliance_applications')->whereNotIn('alliance_id', $validAllianceIds)->delete();
            DB::table('alliance_ranks')->whereNotIn('alliance_id', $validAllianceIds)->delete();
            DB::table('alliance_members')->whereNotIn('alliance_id', $validAllianceIds)->delete();

            // Unlink alliance for test users
            DB::table('users')->whereIn('id', $userIds)->update(['alliance_id' => null]);
            DB::table('alliance_applications')->whereIn('user_id', $userIds)->delete();
            DB::table('alliance_members')->whereIn('user_id', $userIds)->delete();

            // 8. Planets & Users
            $this->line('  - Deleting planets and user accounts...');
            DB::table('users')->whereIn('id', $userIds)->update(['planet_current' => null]);
            foreach (array_chunk($planetIds, 25) as $chunkPlanetIds) {
                retry(5, fn () => Planet::whereIn('id', $chunkPlanetIds)->delete(), 100);
            }
            foreach (array_chunk($userIds, 25) as $chunkUserIds) {
                retry(5, fn () => User::whereIn('id', $chunkUserIds)->delete(), 100);
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS = 1;');
        }

        $elapsed = round(microtime(true) - $startTime, 2);
        $this->info("Deleted {$userCount} test users and " . count($planetIds) . " planets in {$elapsed}s.");

        // 9. Regenerate Highscores & Ranks
        $this->info('Regenerating highscores and rankings...');
        Artisan::call('ogamex:scheduler:generate-highscores');
        Artisan::call('ogamex:scheduler:generate-alliance-highscores');
        Artisan::call('ogamex:scheduler:generate-highscore-ranks');
        Cache::flush();

        $this->info('Cleanup completed successfully!');
        return self::SUCCESS;
    }
}

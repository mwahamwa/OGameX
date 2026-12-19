<?php

namespace OGame\Console\Commands\Admin;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use OGame\Models\User;
use OGame\Services\InitialUserDataService;
use OGame\Services\LifeformService;
use OGame\Services\ObjectService;
use Throwable;

#[Description('Reset the entire universe to day 1 (wipe all planets, fleets, buildings, researches, highscores, and re-initialize users homeworlds).')]
#[Signature('ogamex:reset:universe {--confirm= : Double confirmation string. Must be RESET to execute.}')]
class ResetUniverse extends Command
{
    /**
     * Tables to completely truncate on universe reset.
     *
     * @var array<string>
     */
    private const TABLES_TO_TRUNCATE = [
        'planets',
        'planet_lifeforms',
        'users_tech',
        'building_queues',
        'research_queues',
        'unit_queues',
        'fleet_missions',
        'fleet_unions',
        'fleet_union_invites',
        'fleet_templates',
        'messages',
        'chat_messages',
        'battle_reports',
        'espionage_reports',
        'debris_fields',
        'wreck_fields',
        'highscores',
        'alliance_highscores',
        'planet_active_items',
        'user_items',
        'custom_ship_blueprints',
        'planet_custom_ships',
        'custom_ship_queues',
        'lifeform_discovery_logs',
        'notes',
        'auctions',
        'auction_bids',
        'alliance_applications',
        'alliance_members',
        'alliance_ranks',
        'alliances',
        'alliance_wars',
        'alliance_pacts',
        'alliance_jump_beacons',
        'galaxy_anomalies',
        'hall_of_fame_entries',
        'tournament_seasons',
        'user_tournament_scores',
        'planet_moves',
        'dark_matter_transactions',
    ];

    /**
     * Execute the console command.
     */
    public function handle(InitialUserDataService $initialUserDataService): int
    {
        $rawConfirm = $this->option('confirm');
        $confirm = is_string($rawConfirm) ? $rawConfirm : '';

        if ($confirm !== 'RESET') {
            $this->error('Operation aborted! Double confirmation required: you must pass --confirm=RESET to proceed.');
            return self::FAILURE;
        }

        $this->warn('=====================================================');
        $this->warn('        STARTING COMPLETE UNIVERSE RESET             ');
        $this->warn('=====================================================');

        try {
            // 1. Disable foreign keys
            $this->info('1. Disabling foreign key constraints...');
            Schema::disableForeignKeyConstraints();

            // 2. Truncate dynamic universe tables
            $this->info('2. Truncating dynamic universe tables...');
            foreach (self::TABLES_TO_TRUNCATE as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->truncate();
                    $this->line("   - Truncated table: {$table}");
                }
            }

            // 3. Reset user attributes (preserve accounts, credentials and roles)
            $this->info('3. Resetting user runtime attributes...');
            DB::table('users')->update([
                'current_planet' => null,
                'artifacts' => 0,
                'lifeform_discoveries' => null,
                'lifeform_xp' => null,
                'daily_tasks' => null,
                'directives' => null,
                'honor_points' => 0,
                'alliance_id' => null,
            ]);

            // 4. Re-enable foreign keys
            $this->info('4. Re-enabling foreign key constraints...');
            Schema::enableForeignKeyConstraints();

            // 5. Re-initialize homeworld planets & initial user tech for all users
            $this->info('5. Re-initializing homeworld planets for all users...');
            $users = User::all();
            $count = 0;
            foreach ($users as $user) {
                $initialUserDataService->createFor($user);
                $count++;
            }
            $this->info("   - Initialized homeworlds for {$count} users.");

            // 6. Clear caches
            $this->info('6. Flushing all system and static caches...');
            Cache::flush();
            LifeformService::clearCache();
            ObjectService::flushCache();

            // 7. Regenerate highscores and rankings
            $this->info('7. Regenerating highscores and rankings...');
            try {
                Artisan::call('ogamex:generate-highscores');
                Artisan::call('ogamex:generate-highscore-ranks');
                $this->info('   - Highscores regenerated.');
            } catch (Throwable $e) {
                $this->warn('   - Warning while regenerating highscores: ' . $e->getMessage());
            }

            $this->info('=====================================================');
            $this->info('        UNIVERSE RESET COMPLETED SUCCESSFULLY!       ');
            $this->info('=====================================================');

            return self::SUCCESS;
        } catch (Throwable $e) {
            Schema::enableForeignKeyConstraints();
            $this->error('FATAL ERROR DURING UNIVERSE RESET: ' . $e->getMessage());
            $this->error($e->getTraceAsString());
            return self::FAILURE;
        }
    }
}

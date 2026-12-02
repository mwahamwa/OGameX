<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * One-shot cleanup seeder to cap corrupted unit/defense quantities caused by
 * INTEGER overflow before the BIGINT migration.
 *
 * Run with: php artisan db:seed --class=CleanupCorruptedUnitsSeeder
 */
class CleanupCorruptedUnitsSeeder extends Seeder
{
    private const CAP_STANDARD = 500_000;
    private const CAP_UNIQUE = 1;
    private const CAP_RARE = 100;

    public function run(): void
    {
        // 1. Remove unit_queues entries with absurd amounts (pre-BIGINT overflow)
        $deletedQueues = DB::delete('DELETE FROM unit_queues WHERE object_amount > ?', [self::CAP_STANDARD]);
        $this->command->info("Deleted corrupted unit_queues entries: {$deletedQueues}");

        // 2. Cap planet columns to safe values
        $capped = DB::update('
            UPDATE planets SET
                rocket_launcher         = LEAST(rocket_launcher, ?),
                light_laser             = LEAST(light_laser, ?),
                heavy_laser             = LEAST(heavy_laser, ?),
                gauss_cannon            = LEAST(gauss_cannon, ?),
                ion_cannon              = LEAST(ion_cannon, ?),
                plasma_turret           = LEAST(plasma_turret, ?),
                small_shield_dome       = LEAST(small_shield_dome, ?),
                large_shield_dome       = LEAST(large_shield_dome, ?),
                anti_ballistic_missile  = LEAST(anti_ballistic_missile, ?),
                interplanetary_missile  = LEAST(interplanetary_missile, ?),
                light_fighter           = LEAST(light_fighter, ?),
                heavy_fighter           = LEAST(heavy_fighter, ?),
                cruiser                 = LEAST(cruiser, ?),
                battle_ship             = LEAST(battle_ship, ?),
                battlecruiser           = LEAST(battlecruiser, ?),
                bomber                  = LEAST(bomber, ?),
                destroyer               = LEAST(destroyer, ?),
                deathstar               = LEAST(deathstar, ?),
                small_cargo             = LEAST(small_cargo, ?),
                large_cargo             = LEAST(large_cargo, ?),
                colony_ship             = LEAST(colony_ship, ?),
                recycler                = LEAST(recycler, ?),
                espionage_probe         = LEAST(espionage_probe, ?),
                solar_satellite         = LEAST(solar_satellite, ?),
                crawler                 = LEAST(crawler, ?),
                reaper                  = LEAST(reaper, ?),
                pathfinder              = LEAST(pathfinder, ?)
            WHERE (
                rocket_launcher         > ? OR light_laser             > ? OR
                heavy_laser             > ? OR gauss_cannon            > ? OR
                ion_cannon              > ? OR plasma_turret            > ? OR
                small_shield_dome       > ? OR large_shield_dome       > ? OR
                anti_ballistic_missile  > ? OR interplanetary_missile  > ? OR
                light_fighter           > ? OR heavy_fighter           > ? OR
                cruiser                 > ? OR battle_ship             > ? OR
                battlecruiser           > ? OR bomber                  > ? OR
                destroyer               > ? OR deathstar               > ? OR
                small_cargo             > ? OR large_cargo             > ? OR
                colony_ship             > ? OR recycler                > ? OR
                espionage_probe         > ? OR solar_satellite         > ? OR
                crawler                 > ? OR reaper                  > ? OR
                pathfinder              > ?
            )
        ', [
            // SET values
            self::CAP_STANDARD, self::CAP_STANDARD, self::CAP_STANDARD,
            self::CAP_STANDARD, self::CAP_STANDARD, self::CAP_STANDARD,
            self::CAP_UNIQUE,   self::CAP_UNIQUE,
            self::CAP_STANDARD, self::CAP_STANDARD,
            self::CAP_STANDARD, self::CAP_STANDARD, self::CAP_STANDARD,
            self::CAP_STANDARD, self::CAP_STANDARD, self::CAP_STANDARD,
            self::CAP_STANDARD, self::CAP_RARE,
            self::CAP_STANDARD, self::CAP_STANDARD, self::CAP_RARE,
            self::CAP_STANDARD, self::CAP_STANDARD, self::CAP_STANDARD,
            self::CAP_STANDARD, self::CAP_STANDARD, self::CAP_STANDARD,
            // WHERE values (same order)
            self::CAP_STANDARD, self::CAP_STANDARD, self::CAP_STANDARD,
            self::CAP_STANDARD, self::CAP_STANDARD, self::CAP_STANDARD,
            self::CAP_UNIQUE,   self::CAP_UNIQUE,
            self::CAP_STANDARD, self::CAP_STANDARD,
            self::CAP_STANDARD, self::CAP_STANDARD, self::CAP_STANDARD,
            self::CAP_STANDARD, self::CAP_STANDARD, self::CAP_STANDARD,
            self::CAP_STANDARD, self::CAP_RARE,
            self::CAP_STANDARD, self::CAP_STANDARD, self::CAP_RARE,
            self::CAP_STANDARD, self::CAP_STANDARD, self::CAP_STANDARD,
            self::CAP_STANDARD, self::CAP_STANDARD, self::CAP_STANDARD,
        ]);

        $this->command->info("Capped overcrowded planet rows: {$capped}");
        $this->command->info('Cleanup complete.');
    }
}

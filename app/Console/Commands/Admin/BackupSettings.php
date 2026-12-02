<?php

namespace OGame\Console\Commands\Admin;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Description('Backup universe/server settings to a temporary JSON snapshot.')]
#[Signature('ogamex:admin:backup-settings')]
class BackupSettings extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $settings = DB::table('settings')->get()->map(function ($row) {
            return (array) $row;
        })->toArray();

        $path = storage_path('framework/settings_snapshot.json');
        file_put_contents($path, json_encode($settings, JSON_PRETTY_PRINT));

        $this->info('Settings snapshot saved (' . count($settings) . ' settings) to ' . $path);

        return self::SUCCESS;
    }
}

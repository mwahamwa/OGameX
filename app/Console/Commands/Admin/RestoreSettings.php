<?php

namespace OGame\Console\Commands\Admin;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use OGame\Models\Setting;

#[Description('Restore universe/server settings from the temporary JSON snapshot.')]
#[Signature('ogamex:admin:restore-settings')]
class RestoreSettings extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $path = storage_path('framework/settings_snapshot.json');

        if (!file_exists($path)) {
            $this->warn('No settings snapshot found at ' . $path . '. Skipping restore.');
            return self::SUCCESS;
        }

        $content = file_get_contents($path);
        if ($content === false) {
            $this->error('Failed to read settings snapshot from ' . $path);
            return self::FAILURE;
        }

        $settings = json_decode($content, true);
        if (!is_array($settings)) {
            $this->error('Invalid settings snapshot format in ' . $path);
            return self::FAILURE;
        }

        foreach ($settings as $setting) {
            if (isset($setting['key']) && array_key_exists('value', $setting)) {
                Setting::updateOrCreate(
                    ['key' => $setting['key']],
                    ['value' => $setting['value']]
                );
            }
        }

        Cache::flush();

        $this->info('Restored ' . count($settings) . ' settings from snapshot.');

        return self::SUCCESS;
    }
}

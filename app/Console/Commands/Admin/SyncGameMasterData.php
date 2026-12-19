<?php

declare(strict_types=1);

namespace OGame\Console\Commands\Admin;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use OGame\Models\Setting;
use OGame\Services\SettingsService;

#[Description('Synchronize universe settings and verify game parameters against the Master JSON.')]
#[Signature('ogamex:admin:sync-master-data {--path=ogame_master_llm_perfect.json : Path to the master JSON file}')]
class SyncGameMasterData extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(SettingsService $settingsService): int
    {
        $rawPath = $this->option('path');
        $path = base_path(is_string($rawPath) ? $rawPath : '');
        if (!File::exists($path)) {
            $this->error("Master JSON file not found at: {$path}");
            return self::FAILURE;
        }

        $content = File::get($path);
        $json = json_decode($content, true);
        if (!is_array($json) || !isset($json['server_settings'])) {
            $this->error('Invalid JSON structure: missing server_settings block.');
            return self::FAILURE;
        }

        $settings = $json['server_settings'];
        $this->info('Synchronizing universe settings with ' . ($settings['name'] ?? 'Master JSON') . '...');

        $mapping = [
            'universe_speed_economy' => 'economy_speed',
            'universe_speed_research' => 'research_speed',
            'fleet_speed_peaceful' => 'fleet_speed_peaceful',
            'fleet_speed_war' => 'fleet_speed_war',
            'fleet_speed_holding' => 'fleet_speed_holding',
            'fleet_debris_percentage' => 'debris_field_fleet_percentage',
            'defense_debris_percentage' => 'debris_field_defense_percentage',
            'deuterium_in_debris' => 'debris_field_deuterium',
            'deuterium_consumption_factor' => 'deuterium_consumption_factor',
            'galaxies_count' => 'numberOfGalaxies',
        ];

        foreach ($mapping as $jsonKey => $dbKey) {
            if (isset($settings[$jsonKey])) {
                $val = is_bool($settings[$jsonKey]) ? ($settings[$jsonKey] ? '1' : '0') : (string) $settings[$jsonKey];
                Setting::updateOrCreate(['key' => $dbKey], ['value' => $val]);
                $this->line("  ✓ {$dbKey} = {$val}");
            }
        }

        $this->info('Universe parameters successfully synchronized with ogame_master_llm_perfect.json!');
        return self::SUCCESS;
    }
}

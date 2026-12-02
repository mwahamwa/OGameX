<?php

namespace Modules\Bots\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use OGame\Models\Planet;
use OGame\Models\User;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Throwable;

#[Description('Automatically generate bot player accounts and homeworld planets in the galaxy')]
#[Signature('bot:create {count=5 : Number of bots to generate}')]
class CreateBots extends Command
{
    public function handle(PlayerService $playerService): int
    {
        $count = (int) $this->argument('count');

        if ($count <= 0) {
            $this->error('Please specify a count greater than 0.');
            return Command::FAILURE;
        }

        $this->info("--- Starting creation of {$count} bot(s) ---");

        $prefixes = ['Astra', 'Vortex', 'Cyber', 'Nebula', 'Orion', 'Krypton', 'Pulsar', 'Titan', 'Helios', 'Spectra'];
        $suffixes = ['Prime', 'Core', 'Unit', 'X', 'Zero', 'Drone', 'Node', 'V2', 'Alpha'];

        $created = 0;

        $profiles = ['MINEUR', 'RAIDEUR', 'SCIENTIFIQUE'];
        $subTypes = ['DEFENSIF', 'EQUILIBRE', 'OFFENSIF'];

        for ($i = 0; $i < $count; $i++) {
            $rawName = $prefixes[array_rand($prefixes)] . '_' . $suffixes[array_rand($suffixes)] . '_' . rand(10, 99);
            $username = '[BOT] - ' . $rawName;
            $email = strtolower($rawName) . '@bot.local';

            if (User::where('email', $email)->orWhere('username', $username)->exists()) {
                $i--;
                continue;
            }

            $botProfile = $profiles[$i % 3];
            $botSubType = $subTypes[intdiv($i, 3) % 3];

            try {
                // 1. User account creation
                $userData = [
                    'username'     => $username,
                    'email'        => $email,
                    'password'     => Hash::make(Str::random(16)),
                    'lang'         => 'en',
                    'is_bot'       => true,
                    'bot_profile'  => $botProfile,
                    'bot_sub_type' => $botSubType,
                ];

                if (method_exists($playerService, 'register')) {
                    $user = $playerService->register($userData);
                } else {
                    $user = User::create($userData);
                }

                // Ensure is_bot, bot_profile and bot_sub_type are set
                try {
                    $user->is_bot = true;
                    $user->bot_profile = $botProfile;
                    $user->bot_sub_type = $botSubType;
                    $user->save();
                } catch (Throwable $e) {
                    // Ignore if columns are pending migration
                }

                // 2. Homeworld planet creation (scan up to universe galaxies without coordinate collision)
                $settingsService = resolve(SettingsService::class);
                $maxGalaxies = max(1, (int) $settingsService->numberOfGalaxies());
                $galaxy = 1;
                $system = rand(1, 499);
                $position = rand(4, 12);
                for ($attempt = 0; $attempt < 100; $attempt++) {
                    $candGalaxy = rand(1, $maxGalaxies);
                    $candSystem = rand(1, 499);
                    $candPosition = rand(4, 12);
                    if (!Planet::where('galaxy', $candGalaxy)->where('system', $candSystem)->where('planet', $candPosition)->exists()) {
                        $galaxy = $candGalaxy;
                        $system = $candSystem;
                        $position = $candPosition;
                        break;
                    }
                }

                $planet = new Planet();
                $planet->user_id = $user->id;
                $planet->name = 'Homeworld';
                $planet->galaxy = $galaxy;
                $planet->system = $system;
                $planet->planet = $position;
                $planet->planet_type = 1;
                $planet->metal = 500;
                $planet->crystal = 500;
                $planet->deuterium = 0;
                $planet->metal_mine_percent = 10;
                $planet->crystal_mine_percent = 10;
                $planet->deuterium_synthesizer_percent = 10;
                $planet->solar_plant_percent = 10;
                $planet->fusion_plant_percent = 10;
                $planet->solar_satellite_percent = 10;
                $planet->metal_max = 10000;
                $planet->crystal_max = 10000;
                $planet->deuterium_max = 10000;
                $planet->time_last_update = time();
                $planet->diameter = 12800;
                $planet->field_current = 0;
                $planet->field_max = 163;
                $planet->temp_min = -10;
                $planet->temp_max = 30;
                $planet->destroyed = 0;
                $planet->save();

                // Set user's current planet
                $user->planet_current = $planet->id;
                $user->save();

                $this->info(" ✔ Bot #{$user->id} created: {$user->username} [{$botProfile} / {$botSubType}] with homeworld [{$galaxy}:{$system}:{$position}]");
                $created++;
            } catch (Throwable $e) {
                $this->error(" ✘ Failed for {$username}: " . $e->getMessage());
            }
        }

        $this->newLine();
        $this->info("Operation completed: {$created}/{$count} bots created successfully.");

        return Command::SUCCESS;
    }
}

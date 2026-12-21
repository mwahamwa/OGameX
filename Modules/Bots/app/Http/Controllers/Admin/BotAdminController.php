<?php

namespace Modules\Bots\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Modules\Bots\Services\AdminAutopilotService;
use OGame\Factories\PlayerServiceFactory;
use OGame\Http\Controllers\OGameController;
use OGame\Models\Enums\PlanetType;
use OGame\Models\Planet;
use OGame\Models\User;

class BotAdminController extends OGameController
{
    public function index(): View
    {
        $this->setBodyId('admin-bots');

        $bots = User::where('is_bot', true)->get();

        $planetCounts = Planet::whereIn('user_id', $bots->pluck('id'))
            ->where('planet_type', PlanetType::Planet->value)
            ->selectRaw('user_id, count(*) as total')
            ->groupBy('user_id')
            ->pluck('total', 'user_id');

        $moonCounts = Planet::whereIn('user_id', $bots->pluck('id'))
            ->where('planet_type', PlanetType::Moon->value)
            ->selectRaw('user_id, count(*) as total')
            ->groupBy('user_id')
            ->pluck('total', 'user_id');

        $profiles = ['MINEUR', 'RAIDEUR', 'SCIENTIFIQUE'];
        $subTypes = ['DEFENSIF', 'EQUILIBRE', 'OFFENSIF'];

        $bots->transform(function (User $bot) use ($planetCounts, $moonCounts, $profiles, $subTypes) {
            $profile = $bot->bot_profile ?? $profiles[abs((int) $bot->id) % 3];
            $subType = $bot->bot_sub_type ?? $subTypes[intdiv(abs((int) $bot->id), 3) % 3];

            $bot->setAttribute('profile', $profile);
            $bot->setAttribute('sub_type', $subType);
            $bot->setAttribute('planets_count', $planetCounts[$bot->id] ?? 0);
            $bot->setAttribute('moons_count', $moonCounts[$bot->id] ?? 0);
            return $bot;
        });

        $autopilot = app(AdminAutopilotService::class);

        return view('bots::admin.index', [
            'bots' => $bots,
            'autopilotEnabled' => $autopilot->isEnabled(),
            'autopilotUserIds' => $autopilot->getConfiguredUserIds(),
        ]);
    }

    public function toggleAutopilot(AdminAutopilotService $autopilot): RedirectResponse
    {
        $newState = !$autopilot->isEnabled();
        $autopilot->setEnabled($newState);

        return redirect()->route('admin.bots.index')->with(
            'success',
            $newState
                ? 'Autopilote Admin ACTIVÉ (Économie, Bunker, Recherches, FV, Orion, Expés, Recyclage — aucune attaque ni AM).'
                : 'Autopilote Admin DÉSACTIVÉ.'
        );
    }

    public function store(Request $request): RedirectResponse
    {
        // 1. Random name and class
        $prefixes = ['Astra', 'Cyber', 'Nebula', 'Spectra', 'Titan', 'Vortex', 'Chronos', 'Apex', 'Orion', 'Helios'];
        $suffixes = ['Prime', 'Alpha', 'V2', 'Unit', 'Core', 'Zero', 'X', 'Omega'];
        $randomName = '[BOT] - ' . $prefixes[array_rand($prefixes)] . '_' . $suffixes[array_rand($suffixes)] . '_' . rand(10, 99);
        $randomClass = rand(1, 3);

        $profiles = ['MINEUR', 'RAIDEUR', 'SCIENTIFIQUE'];
        $subTypes = ['DEFENSIF', 'EQUILIBRE', 'OFFENSIF'];

        $selectedProfile = (string) $request->input('bot_profile', $profiles[array_rand($profiles)]);
        $selectedSubType = (string) $request->input('bot_sub_type', $subTypes[array_rand($subTypes)]);

        // 2. Create user account
        $bot = User::create([
            'username' => $randomName,
            'is_bot' => true,
            'bot_profile' => $selectedProfile,
            'bot_sub_type' => $selectedSubType,
            'email' => strtolower(str_replace([' ', '-', '[', ']'], '_', $randomName)) . '_' . time() . '@bot.local',
            'password' => bcrypt(uniqid()),
            'dark_matter' => 100000,
            'character_class' => $randomClass,
            'lang' => 'fr',
            'time' => (string) time(),
            'planet_current' => 0,
        ]);

        // 3. Coordinates and full insert into `planets` table
        $galaxy = rand(1, config('ogame.max_galaxies', 5));
        $system = rand(1, config('ogame.max_systems', 499));
        $planetPosition = rand(4, 12);

        $planetId = DB::table('planets')->insertGetId([
            'user_id' => $bot->id,
            'name' => 'Planète mère',
            'galaxy' => $galaxy,
            'system' => $system,
            'planet' => $planetPosition,
            'planet_type' => 1,
            'destroyed' => 0,
            'diameter' => 12800,
            'field_current' => 4,
            'field_max' => 163,
            'temp_min' => -10,
            'temp_max' => 30,
            'metal' => 10000,
            'crystal' => 5000,
            'deuterium' => 2500,
            'metal_mine' => 1,
            'crystal_mine' => 1,
            'deuterium_synthesizer' => 0,
            'solar_plant' => 1,
            'metal_mine_percent' => 10,
            'crystal_mine_percent' => 10,
            'deuterium_synthesizer_percent' => 10,
            'solar_plant_percent' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 4. Initialize row in `users_tech`
        if (Schema::hasTable('users_tech')) {
            DB::table('users_tech')->insertOrIgnore(['user_id' => $bot->id]);
        }

        $bot->planet_current = $planetId;
        $bot->save();

        return redirect()->route('admin.bots.index')->with('success', __('Bot ":name" [:profile / :subtype] generated at position [:coords].', [
            'name' => $randomName,
            'profile' => $selectedProfile,
            'subtype' => $selectedSubType,
            'coords' => "{$galaxy}:{$system}:{$planetPosition}",
        ]));
    }

    public function edit(int|string $id): View
    {
        $this->setBodyId('admin-bots');

        /** @var User $bot */
        $bot = User::where('id', $id)->where('is_bot', true)->firstOrFail();
        $planets = Planet::where('user_id', $bot->id)->get();
        $botResearches = $this->getUserResearches($bot->id);

        return view('bots::admin.edit', ['bot' => $bot, 'planets' => $planets, 'botResearches' => $botResearches]);
    }

    public function update(Request $request, int|string $id): RedirectResponse
    {
        /** @var User $bot */
        $bot = User::where('id', $id)->where('is_bot', true)->firstOrFail();

        $request->validate([
            'username' => 'required|string|max:100',
            'bot_profile' => 'nullable|string|in:MINEUR,RAIDEUR,SCIENTIFIQUE',
            'bot_sub_type' => 'nullable|string|in:DEFENSIF,EQUILIBRE,OFFENSIF',
        ]);

        // 1. Update user
        $bot->username = (string)$request->input('username');
        if ($request->filled('bot_profile')) {
            $bot->bot_profile = (string) $request->input('bot_profile');
        }
        if ($request->filled('bot_sub_type')) {
            $bot->bot_sub_type = (string) $request->input('bot_sub_type');
        }
        if ($request->has('dark_matter')) {
            $bot->dark_matter = (int) $request->input('dark_matter');
        }
        $bot->save();

        // 2. Save research levels
        if ($request->has('research')) {
            $this->saveUserResearches($bot->id, (array)$request->input('research'));
        }

        // 3. Direct planet update
        if ($request->has('planets')) {
            $planetColumns = Schema::getColumnListing('planets');

            foreach ((array)$request->input('planets') as $planetId => $data) {
                $updateData = [];

                foreach ((array)$data as $field => $value) {
                    if (in_array($field, $planetColumns)) {
                        $updateData[$field] = in_array($field, ['metal', 'crystal', 'deuterium'])
                            ? (float) $value
                            : (int) $value;
                    }
                }

                if (!empty($updateData)) {
                    $updateData['updated_at'] = now();
                    DB::table('planets')
                        ->where('id', $planetId)
                        ->where('user_id', $bot->id)
                        ->update($updateData);
                }
            }
        }

        return redirect()->route('admin.bots.index')->with('success', __('Bot ":name" has been updated successfully.', ['name' => $bot->username]));
    }

    public function destroy(int|string $id, PlayerServiceFactory $playerServiceFactory): RedirectResponse
    {
        /** @var User $bot */
        $bot = User::where('id', $id)->where('is_bot', true)->firstOrFail();
        $username = $bot->username;

        $playerServiceFactory->make($bot->id, true)->delete(true);

        return redirect()->route('admin.bots.index')->with('success', __('Bot ":name" has been deleted.', ['name' => $username]));
    }

    public function fetchLogs(): JsonResponse
    {
        $logFile = storage_path('logs/bots.log');
        if (!File::exists($logFile)) {
            $logFile = storage_path('logs/laravel.log');
        }
        $parsedLogs = [];

        if (File::exists($logFile)) {
            $lines = [];
            $fp = @fopen($logFile, 'r');
            if ($fp) {
                $buffer = '';
                $maxLines = 200;
                fseek($fp, 0, SEEK_END);
                $pos = ftell($fp);

                while ($pos > 0 && count($lines) < $maxLines) {
                    $readSize = min(8192, $pos);
                    $pos -= $readSize;
                    fseek($fp, $pos);
                    $chunk = fread($fp, $readSize) . $buffer;
                    $chunkLines = explode("\n", $chunk);
                    $buffer = array_shift($chunkLines);

                    while (!empty($chunkLines)) {
                        $line = array_pop($chunkLines);
                        if (!empty(trim($line))) {
                            $lines[] = $line;
                            if (count($lines) >= $maxLines) {
                                break;
                            }
                        }
                    }
                }
                fclose($fp);
            }

            foreach ($lines as $line) {
                if (preg_match('/\b(?:local|production|\w+)\.INFO:\s*(\{.*\})/', $line, $matches)) {
                    $jsonData = json_decode($matches[1], true);
                    if ($jsonData) {
                        $parsedLogs[] = $jsonData;
                    }
                }
            }
        }

        return response()->json($parsedLogs);
    }

    public function runManual(): RedirectResponse
    {
        Artisan::call('bot:run');
        return redirect()->back()->with('success', __('Bot cycle executed manually.'));
    }

    public function clearLogs(): RedirectResponse
    {
        $botLog = storage_path('logs/bots.log');
        if (File::exists($botLog)) {
            File::put($botLog, '');
        }
        return redirect()->back()->with('success', __('Bot activity logs cleared successfully.'));
    }

    /**
     * Read research levels from OGameX `users_tech` table.
     */
    private function getUserResearches(int $userId): array
    {
        $techMapping = [
            'espionage_technology' => ['espionage_technology', 'tech_106', 106],
            'computer_technology' => ['computer_technology', 'tech_108', 108],
            'weapon_technology' => ['weapon_technology', 'military_tech', 'tech_109', 109],
            'shielding_technology' => ['shielding_technology', 'shield_tech', 'tech_110', 110],
            'armor_technology' => ['armor_technology', 'defence_tech', 'tech_111', 111],
            'energy_technology' => ['energy_technology', 'tech_113', 113],
            'laser_technology' => ['laser_technology', 'tech_120', 120],
            'ion_technology' => ['ion_technology', 'tech_121', 121],
            'hyperspace_technology' => ['hyperspace_technology', 'tech_122', 122],
            'plasma_technology' => ['plasma_technology', 'tech_124', 124],
            'combustion_drive' => ['combustion_drive', 'combustion_drive_tech', 'tech_115', 115],
            'impulse_drive' => ['impulse_drive', 'impulse_drive_tech', 'tech_117', 117],
            'hyperspace_drive' => ['hyperspace_drive', 'hyperspace_drive_tech', 'tech_118', 118],
            'astrophysics' => ['astrophysics', 'tech_114', 114],
            'intergalactic_research_network' => ['intergalactic_research_network', 'irn', 'tech_123', 123],
            'graviton_technology' => ['graviton_technology', 'graviton_tech', 'tech_199', 199],
        ];

        $results = [];

        // 1. Query `users_tech` table
        if (Schema::hasTable('users_tech')) {
            $row = DB::table('users_tech')->where('user_id', $userId)->first();
            if ($row) {
                foreach ($techMapping as $key => $aliases) {
                    foreach ($aliases as $alias) {
                        if (isset($row->$alias)) {
                            $results[$key] = (int) $row->$alias;
                            break;
                        }
                    }
                }
            }
        }

        // 2. Pivot-row lookup (tech_id / level) if applicable
        if (Schema::hasTable('users_tech')) {
            $cols = Schema::getColumnListing('users_tech');
            if (in_array('tech_id', $cols) || in_array('technology_id', $cols)) {
                $keyCol = in_array('tech_id', $cols) ? 'tech_id' : 'technology_id';
                $valCol = in_array('level', $cols) ? 'level' : 'amount';

                $rows = DB::table('users_tech')->where('user_id', $userId)->get();
                foreach ($rows as $r) {
                    foreach ($techMapping as $key => $aliases) {
                        foreach ($aliases as $alias) {
                            if (isset($r->$keyCol) && $r->$keyCol == $alias) {
                                $results[$key] = (int) ($r->$valCol ?? 0);
                            }
                        }
                    }
                }
            }
        }

        // Default to 0 for any missing research
        foreach ($techMapping as $key => $aliases) {
            if (!isset($results[$key])) {
                $results[$key] = 0;
            }
        }

        return $results;
    }

    /**
     * Save research levels into `users_tech` table.
     */
    private function saveUserResearches(int $userId, array $researches): void
    {
        if (!Schema::hasTable('users_tech')) {
            return;
        }

        $cols = Schema::getColumnListing('users_tech');

        if (in_array('tech_id', $cols) || in_array('technology_id', $cols)) {
            $keyCol = in_array('tech_id', $cols) ? 'tech_id' : 'technology_id';
            $valCol = in_array('level', $cols) ? 'level' : 'amount';

            $techIdMap = [
                'espionage_technology' => 106,
                'computer_technology' => 108,
                'weapon_technology' => 109,
                'shielding_technology' => 110,
                'armor_technology' => 111,
                'energy_technology' => 113,
                'laser_technology' => 120,
                'ion_technology' => 121,
                'hyperspace_technology' => 122,
                'plasma_technology' => 124,
                'combustion_drive' => 115,
                'impulse_drive' => 117,
                'hyperspace_drive' => 118,
                'astrophysics' => 114,
                'intergalactic_research_network' => 123,
                'graviton_technology' => 199,
            ];

            foreach ($researches as $key => $level) {
                $id = $techIdMap[$key] ?? null;
                if ($id) {
                    DB::table('users_tech')->updateOrInsert(
                        ['user_id' => $userId, $keyCol => $id],
                        [$valCol => (int) $level]
                    );
                }
            }
        } else {
            $updateData = [];
            foreach ($researches as $key => $level) {
                if (in_array($key, $cols)) {
                    $updateData[$key] = (int) $level;
                }
            }
            if (!empty($updateData)) {
                DB::table('users_tech')->updateOrInsert(
                    ['user_id' => $userId],
                    $updateData
                );
            }
        }
    }
}

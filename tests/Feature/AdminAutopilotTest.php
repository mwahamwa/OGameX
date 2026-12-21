<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Bots\Services\AdminAutopilotService;
use Modules\Bots\Services\BotAction;
use Modules\Bots\Services\BotPlanetNamer;
use OGame\Models\PlanetActiveItem;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\ItemService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

class AdminAutopilotTest extends IsolatedAccountTestCase
{
    public function testWhitelistAllowsEconomyDefenseCivilAndBlocksCombatEspionageAndUnknown(): void
    {
        $service = resolve(AdminAutopilotService::class);

        $this->assertTrue($service->isActionAllowed(new BotAction('build_building', 'metal_mine', 10, 100.0)));
        $this->assertTrue($service->isActionAllowed(new BotAction('launch_research', 'plasma_technology', 5, 100.0)));
        $this->assertTrue($service->isActionAllowed(new BotAction('lifeform', 'econ_building', 1, 100.0)));
        $this->assertTrue($service->isActionAllowed(new BotAction('orion', 'upgrade_ias', 1, 100.0)));
        $this->assertTrue($service->isActionAllowed(new BotAction('build_unit', 'rocket_launcher', 100, 100.0)));
        $this->assertTrue($service->isActionAllowed(new BotAction('build_unit', 'plasma_turret', 5, 100.0)));
        $this->assertTrue($service->isActionAllowed(new BotAction('build_unit', 'large_cargo', 10, 100.0)));
        $this->assertTrue($service->isActionAllowed(new BotAction('build_unit', 'recycler', 5, 100.0)));
        $this->assertTrue($service->isActionAllowed(new BotAction('build_unit', 'solar_satellite', 5, 100.0)));

        $this->assertFalse($service->isActionAllowed(new BotAction('build_unit', 'light_fighter', 10, 100.0)));
        $this->assertFalse($service->isActionAllowed(new BotAction('build_unit', 'deathstar', 1, 100.0)));
        $this->assertFalse($service->isActionAllowed(new BotAction('build_unit', 'espionage_probe', 5, 100.0)));
        $this->assertFalse($service->isActionAllowed(new BotAction('build_unit', 'colony_ship', 1, 100.0)));
        $this->assertFalse($service->isActionAllowed(new BotAction('attack', 'raid', 1, 100.0)));
    }

    public function testAutopilotRefusesBotFlaggedAccountsAndKeepsHumanFlagIntact(): void
    {
        $service = resolve(AdminAutopilotService::class);
        User::where('id', $this->currentUserId)->update(['is_bot' => true]);

        $res = $service->processAccount($this->currentUserId, dryRun: true, force: true);
        $this->assertTrue($res['skipped']);
        $this->assertSame('account_is_bot', $res['reason']);
    }

    public function testAutopilotBuildsBunkerSurplusWithoutExceedingHumanStatus(): void
    {
        $service = resolve(AdminAutopilotService::class);
        User::where('id', $this->currentUserId)->update(['is_bot' => false, 'vacation_mode' => false]);

        $this->planetSetObjectLevel('robot_factory', 2);
        $this->planetSetObjectLevel('shipyard', 4);
        $this->planetSetObjectLevel('solar_plant', 10);
        $this->planetAddResources(new Resources(500000, 300000, 100000, 0));

        $res = $service->processAccount($this->currentUserId, dryRun: false, force: true);
        $this->assertFalse($res['skipped']);
        $this->assertGreaterThan(0, $res['bunker_built']);

        $user = User::find($this->currentUserId);
        $this->assertNotNull($user);
        $this->assertFalse((bool) $user->is_bot);
    }

    public function testAutopilotSkipsBunkerWhenSavingForNextMineBelowStorageCap(): void
    {
        $service = resolve(AdminAutopilotService::class);
        User::where('id', $this->currentUserId)->update(['is_bot' => false, 'vacation_mode' => false]);

        $this->planetSetObjectLevel('robot_factory', 2);
        $this->planetSetObjectLevel('shipyard', 4);
        $this->planetSetObjectLevel('solar_plant', 25);
        $this->planetSetObjectLevel('metal_store', 12);
        $this->planetSetObjectLevel('crystal_store', 12);
        $this->planetSetObjectLevel('deuterium_store', 12);
        $this->planetSetObjectLevel('metal_mine', 30);
        $this->planetSetObjectLevel('crystal_mine', 28);
        $this->planetSetObjectLevel('deuterium_synthesizer', 26);
        $this->planetService->reloadPlanet();
        $this->planetService->updateResourceStorageStats(true);
        $this->planetAddResources(new Resources(5000000, 1000000, 500000, 0));

        // Dry-run isolates Pass 2 Bunker check without mutating queues; with < 85% storage and unaffordable mines,
        // Bunker must hold instead of draining savings earmarked for upcoming buildings/research.
        $res = $service->processAccount($this->currentUserId, dryRun: true, force: true);
        $this->assertFalse($res['skipped']);
        $this->assertSame(0, $res['bunker_built']);
    }

    public function testAutopilotBuysAndRenews90dResourceBoosterEvery89Days(): void
    {
        $itemService = resolve(ItemService::class);
        $item = $itemService->getItemByRef(AdminAutopilotService::RESOURCE_BOOSTER_90D_REF);
        if ($item === null) {
            $this->markTestSkipped('Dynamic catalog booster item_84b1aedd775abad5_162 not present in test catalog.');
        }

        $service = resolve(AdminAutopilotService::class);
        $eco = max(1, (int) resolve(SettingsService::class)->economySpeed());
        $price = $itemService->getItemPrice($item, $eco);
        $playerService = $this->planetService->getPlayer();
        $this->assertNotNull($playerService);
        $planetCount = count($playerService->planets->allPlanets());

        User::where('id', $this->currentUserId)->update([
            'is_bot' => false,
            'vacation_mode' => false,
            'dark_matter' => $price * ($planetCount + 2),
        ]);

        // 1. Missing booster -> buys and activates once (90 days) on every colony.
        $res1 = $service->processAccount($this->currentUserId, dryRun: false, force: true);
        $this->assertFalse($res1['skipped']);
        $active = PlanetActiveItem::where('planet_id', $this->planetService->getPlanetId())
            ->where('item_ref', AdminAutopilotService::RESOURCE_BOOSTER_90D_REF)
            ->first();
        $this->assertNotNull($active);
        $dmAfterFirst = (int) User::where('id', $this->currentUserId)->value('dark_matter');
        $this->assertSame($price * 2, $dmAfterFirst);

        // 2. ~90 days remaining (> 24h left) -> must NOT buy again.
        $service->processAccount($this->currentUserId, dryRun: false, force: true);
        $dmAfterSecond = (int) User::where('id', $this->currentUserId)->value('dark_matter');
        $this->assertSame($dmAfterFirst, $dmAfterSecond);

        // 3. 12 hours remaining on main planet (day 89.5) -> renews automatically for another 90 days.
        $active->time_end = (int) Date::now()->timestamp + 43200;
        $active->save();
        $service->processAccount($this->currentUserId, dryRun: false, force: true);
        $dmAfterRenew = (int) User::where('id', $this->currentUserId)->value('dark_matter');
        $this->assertSame($dmAfterFirst - $price, $dmAfterRenew);
    }

    public function testAutopilotPrunesOnlyOldFleetNoiseMessages(): void
    {
        $service = resolve(AdminAutopilotService::class);
        User::where('id', $this->currentUserId)->update(['is_bot' => false, 'vacation_mode' => false]);

        $old = Date::now()->subDays(2);
        $recent = Date::now()->subHours(2);

        $oldFleetId = DB::table('messages')->insertGetId([
            'user_id' => $this->currentUserId,
            'key' => 'return_of_fleet',
            'params' => '[]',
            'created_at' => $old,
            'updated_at' => $old,
        ]);

        $oldExpeId = DB::table('messages')->insertGetId([
            'user_id' => $this->currentUserId,
            'key' => 'expedition_resources',
            'params' => '[]',
            'created_at' => $old,
            'updated_at' => $old,
        ]);

        $recentFleetId = DB::table('messages')->insertGetId([
            'user_id' => $this->currentUserId,
            'key' => 'return_of_fleet',
            'params' => '[]',
            'created_at' => $recent,
            'updated_at' => $recent,
        ]);

        $oldAlertId = DB::table('messages')->insertGetId([
            'user_id' => $this->currentUserId,
            'key' => 'espionage_detected',
            'params' => '[]',
            'created_at' => $old,
            'updated_at' => $old,
        ]);

        $service->processAccount($this->currentUserId, dryRun: false, force: true);

        $this->assertDatabaseMissing('messages', ['id' => $oldFleetId]);
        $this->assertDatabaseMissing('messages', ['id' => $oldExpeId]);
        $this->assertDatabaseHas('messages', ['id' => $recentFleetId]);
        $this->assertDatabaseHas('messages', ['id' => $oldAlertId]);
    }

    public function testPlanetNamerRenamesOnlyGenericPlanetsUniquelyAndSafely(): void
    {
        $namer = resolve(BotPlanetNamer::class);
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $second = $this->secondPlanetService;
        $this->assertNotNull($second);

        $this->planetService->setPlanetName('Planète mère', true);
        $second->setPlanetName('MonBastionPerso', true);

        $renamed = $namer->renameGenericPlanets($player);
        $this->assertSame(1, $renamed);

        $this->planetService->reloadPlanet();
        $second->reloadPlanet();
        $this->assertFalse($namer->isGenericName($this->planetService->getPlanetName()));
        $this->assertTrue($this->planetService->isValidPlanetName($this->planetService->getPlanetName()));
        $this->assertSame('MonBastionPerso', $second->getPlanetName());

        // Second pass must be a clean no-op
        $this->assertSame(0, $namer->renameGenericPlanets($player));
    }

    public function testAutopilotToggleSettingPersistsCleanly(): void
    {
        $service = resolve(AdminAutopilotService::class);
        $service->setEnabled(true);
        $this->assertTrue($service->isEnabled());
        $service->setEnabled(false);
        $this->assertFalse($service->isEnabled());
    }
}

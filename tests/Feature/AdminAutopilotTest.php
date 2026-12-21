<?php

namespace Tests\Feature;

use Modules\Bots\Services\AdminAutopilotService;
use Modules\Bots\Services\BotAction;
use OGame\Models\Resources;
use OGame\Models\User;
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

    public function testAutopilotToggleSettingPersistsCleanly(): void
    {
        $service = resolve(AdminAutopilotService::class);
        $service->setEnabled(true);
        $this->assertTrue($service->isEnabled());
        $service->setEnabled(false);
        $this->assertFalse($service->isEnabled());
    }
}

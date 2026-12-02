<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use OGame\Models\User;
use Tests\IsolatedAccountTestCase;

class ResetUniverseTest extends IsolatedAccountTestCase
{
    /**
     * Test reset universe command requires explicit RESET confirmation.
     */
    public function testResetUniverseRequiresDoubleConfirmation(): void
    {
        $exitCode = Artisan::call('ogamex:reset:universe');
        $this->assertNotEquals(0, $exitCode);

        $exitCodeWrong = Artisan::call('ogamex:reset:universe', ['--confirm' => 'yes']);
        $this->assertNotEquals(0, $exitCodeWrong);
    }

    /**
     * Test reset universe admin web interface is accessible by admin.
     */
    public function testResetUniverseWebInterface(): void
    {
        $adminUser = User::findOrFail($this->currentUserId);
        $this->artisan('ogamex:admin:assign-role', ['username' => $adminUser->username]);

        $response = $this->actingAs($adminUser)->get(route('admin.reset-universe.index'));
        $response->assertStatus(200);
        $response->assertSee('RESET');
        $response->assertSee('buddylistContent', false);
    }

    /**
     * Test reset universe admin web interface is forbidden for non-admin users.
     */
    public function testResetUniverseWebInterfaceForbiddenForRegularUser(): void
    {
        $regularUser = User::findOrFail($this->currentUserId);

        $response = $this->actingAs($regularUser)->get(route('admin.reset-universe.index'));
        $response->assertRedirect('/overview');
    }
}

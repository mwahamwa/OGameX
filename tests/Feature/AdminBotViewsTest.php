<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Auth;
use OGame\Models\User;
use Tests\IsolatedAccountTestCase;

/**
 * Test Bot Admin views and operations.
 */
class AdminBotViewsTest extends IsolatedAccountTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $authUser = Auth::user();
        if ($authUser) {
            $this->artisan('ogamex:admin:assign-role', ['username' => $authUser->username]);
        }
    }

    /**
     * Verify that Bot Admin index page renders properly with OGameX layout.
     */
    public function testBotAdminIndexRenders(): void
    {
        $response = $this->get(route('admin.bots.index'));
        $response->assertStatus(200);
        $response->assertSee('Bot Management');
        $response->assertSee('Bot Control Center');
        $response->assertSee('Live Bot Decision');
    }

    /**
     * Verify that Bot Admin edit page renders properly.
     */
    public function testBotAdminEditRenders(): void
    {
        $authUser = Auth::user();
        $this->assertNotNull($authUser);

        $response = $this->get(route('admin.bots.edit', $authUser->id));
        $response->assertStatus(200);
        $response->assertSee('Edit Bot');
        $response->assertSee('Research Technologies');
        $response->assertSee('Save All Changes');
    }

    /**
     * Verify that Bot Admin logs page renders properly.
     */
    public function testBotAdminLogsRenders(): void
    {
        $response = $this->get(route('admin.bots.logs'));
        $response->assertStatus(200);
        $response->assertSee('Bot Activity Logs');
        $response->assertSee('Timestamp');
    }

    /**
     * Verify that fetchLogs JSON endpoint works.
     */
    public function testBotAdminFetchLogsJson(): void
    {
        $response = $this->get(route('admin.bots.fetch-logs'));
        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/json');
    }

    /**
     * Verify that creating a bot works.
     */
    public function testBotAdminCreateBot(): void
    {
        $initialCount = User::where('is_bot', true)->count();

        $response = $this->post(route('admin.bots.store'), [
            '_token' => csrf_token(),
        ]);

        $response->assertRedirect(route('admin.bots.index'));
        $this->assertEquals($initialCount + 1, User::where('is_bot', true)->count());
    }
}

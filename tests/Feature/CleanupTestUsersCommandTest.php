<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use OGame\Models\User;
use Tests\IsolatedAccountTestCase;

class CleanupTestUsersCommandTest extends IsolatedAccountTestCase
{
    /**
     * Test cleanup test users command deletes example users while preserving admins and bots.
     */
    public function testCleanupTestUsersCommand(): void
    {
        $currentUser = User::findOrFail($this->currentUserId);
        $currentUser->email = 'admin_preserve@ogamex.local';
        $currentUser->save();
        $this->artisan('ogamex:admin:assign-role', ['username' => $currentUser->username]);

        // Create a test user
        $fakeUser = User::create([
            'username' => 'TestFakeUser',
            'email' => 'fake_test_player@example.com',
            'password' => 'secret123',
            'lang' => 'en',
        ]);

        $this->assertDatabaseHas('users', ['id' => $fakeUser->id]);

        // Run cleanup
        Artisan::call('ogamex:admin:cleanup-test-users', ['--force' => true]);

        // Verify test user was purged
        $this->assertDatabaseMissing('users', ['id' => $fakeUser->id]);

        // Verify admin was NOT purged
        $this->assertDatabaseHas('users', ['id' => $this->currentUserId]);
    }
}

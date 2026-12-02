<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Auth;
use OGame\Models\User;
use Tests\TestCase;

class LocalAdminAutoLoginTest extends TestCase
{
    public function testGuestIsNotAutoLoggedInWhenDisabled(): void
    {
        config([
            'auth.local_admin_auto_login' => false,
            'auth.local_admin_auto_login_user_id' => 2,
        ]);

        $response = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->get('/overview');

        $response->assertRedirect('/login');
        $this->assertFalse(Auth::check());
    }

    public function testLocalAndLanIpsAutoLoginOntoConfiguredAdminAccount(): void
    {
        $admin = User::where('id', 2)->where('is_bot', false)->first();
        if ($admin === null || !$admin->hasRole('admin')) {
            $this->markTestSkipped('Default Admin user (id=2) with admin role not present in test DB.');
        }

        config([
            'auth.local_admin_auto_login' => true,
            'auth.local_admin_auto_login_user_id' => $admin->id,
        ]);

        // Direct loopback IP -> auto-logged in without /login redirect
        $response = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->get('/overview');

        $response->assertStatus(200);
        $this->assertTrue(Auth::check());
        $this->assertSame($admin->id, (int) Auth::id());

        Auth::logout();

        // Docker Nginx proxy peer + verified LAN X-Real-IP -> auto-logged in
        $lanResponse = $this->withServerVariables([
            'REMOTE_ADDR' => '172.18.0.2',
            'HTTP_X_REAL_IP' => '192.168.0.50',
        ])->get('/overview');

        $lanResponse->assertStatus(200);
        $this->assertSame($admin->id, (int) Auth::id());
    }

    public function testPublicIpAndSpoofedForwardedForCannotAutoLogin(): void
    {
        config([
            'auth.local_admin_auto_login' => true,
            'auth.local_admin_auto_login_user_id' => 2,
        ]);

        $response = $this->withServerVariables([
            'REMOTE_ADDR' => '172.18.0.2',
            'HTTP_X_REAL_IP' => '82.64.10.20',
            'HTTP_X_FORWARDED_FOR' => '127.0.0.1',
        ])->get('/overview');

        $response->assertRedirect('/login');
        $this->assertFalse(Auth::check());

        $directPublic = $this->withServerVariables([
            'REMOTE_ADDR' => '8.8.8.8',
            'HTTP_X_REAL_IP' => '127.0.0.1',
        ])->get('/overview');

        $directPublic->assertRedirect('/login');
        $this->assertFalse(Auth::check());
    }
}

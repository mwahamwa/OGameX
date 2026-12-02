<?php

namespace Tests\Feature;

use OGame\Models\Message;
use OGame\Models\User;
use Tests\IsolatedAccountTestCase;

class AdminBroadcastMessageTest extends IsolatedAccountTestCase
{
    public function testNonAdminCannotBroadcastUniverseMessage(): void
    {
        $authUser = auth()->user();
        if ($authUser === null) {
            $this->fail('Not authenticated.');
        }

        $this->artisan('ogamex:admin:remove-role', ['username' => $authUser->username]);

        $response = $this->post(route('admin.server-administration.broadcast'), [
            'broadcast_subject' => 'Unauthorized',
            'broadcast_message' => 'Should not be sent.',
        ]);

        $response->assertRedirect('/overview');
        $this->assertSame(0, Message::where('key', 'universe_broadcast')->count());
    }

    public function testAdminCanBroadcastUniverseMessageToHumanPlayersOnly(): void
    {
        $adminUser = auth()->user();
        if ($adminUser === null) {
            $this->fail('Not authenticated.');
        }

        $this->artisan('ogamex:admin:assign-role', ['username' => $adminUser->username]);

        $humanRecipient = User::factory()->create([
            'is_bot' => false,
        ]);
        $botRecipient = User::factory()->create([
            'is_bot' => true,
        ]);

        $response = $this->post(route('admin.server-administration.broadcast'), [
            'broadcast_subject' => 'Server Maintenance <script>alert(1)</script>',
            'broadcast_message' => "Line 1\n<script>alert('xss')</script>",
        ]);

        $response->assertRedirect(route('admin.server-administration.index'));
        $response->assertSessionHas('status');

        $this->assertSame(1, Message::where('user_id', $adminUser->id)->where('key', 'universe_broadcast')->count());
        $this->assertSame(1, Message::where('user_id', $humanRecipient->id)->where('key', 'universe_broadcast')->count());
        $this->assertSame(0, Message::where('user_id', $botRecipient->id)->where('key', 'universe_broadcast')->count());

        // Verify rendering in Messages -> Universe tab escapes HTML payloads safely.
        $tabResponse = $this->get('/ajax/messages?tab=universe&subtab=universe');
        $tabResponse->assertOk();
        $tabResponse->assertSeeHtml('Server Maintenance &lt;script&gt;alert(1)&lt;/script&gt;');
        $tabResponse->assertSeeHtml('&lt;script&gt;alert(&#039;xss&#039;)&lt;/script&gt;');
        $tabResponse->assertDontSeeHtml('<script>alert(1)</script>');
        $tabResponse->assertDontSeeHtml("<script>alert('xss')</script>");

        // Verify blank subject defaults to "Universe Broadcast".
        $defaultSubjectResponse = $this->post(route('admin.server-administration.broadcast'), [
            'broadcast_subject' => '   ',
            'broadcast_message' => 'Quick announcement.',
        ]);

        $defaultSubjectResponse->assertRedirect(route('admin.server-administration.index'));
        $latestMessage = Message::where('user_id', $humanRecipient->id)
            ->where('key', 'universe_broadcast')
            ->latest('id')
            ->first();

        $this->assertNotNull($latestMessage);
        $this->assertSame('Universe Broadcast', $latestMessage->params['subject'] ?? null);
    }
}

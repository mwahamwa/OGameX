<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use OGame\Actions\Fortify\CreateNewUser;
use OGame\Models\User;
use Tests\TestCase;

/**
 * Tests optional nickname selection at user registration (#978).
 */
class RegistrationNicknameTest extends TestCase
{
    use DatabaseTransactions;

    public function testRegistrationFormDisplaysOptionalUsernameInput(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertSee('name="username"', false);
        $response->assertSee('id="username"', false);
    }

    public function testCreateNewUserUsesCustomUsernameWhenProvided(): void
    {
        $creator = resolve(CreateNewUser::class);
        $nickname = 'Cmdr_' . substr(md5(uniqid((string) mt_rand(), true)), 0, 8);
        $email = 'nick_' . uniqid('', true) . '@example.com';

        $user = $creator->create([
            'username' => $nickname,
            'email' => $email,
            'password' => 'StrongPass123!',
        ]);

        $this->assertSame($nickname, $user->username);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'username' => $nickname,
            'email' => $email,
        ]);
    }

    public function testCreateNewUserGeneratesRandomUsernameWhenBlank(): void
    {
        $creator = resolve(CreateNewUser::class);
        $email = 'blank_' . uniqid('', true) . '@example.com';

        $user = $creator->create([
            'username' => '   ',
            'email' => $email,
            'password' => 'StrongPass123!',
        ]);

        $this->assertNotEmpty(trim($user->username));
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => $email,
        ]);
    }

    public function testCreateNewUserRejectsDuplicateUsername(): void
    {
        $existingUser = User::factory()->create([
            'username' => 'TakenNick_' . random_int(1000, 9999),
        ]);

        $creator = resolve(CreateNewUser::class);

        $this->expectException(ValidationException::class);

        $creator->create([
            'username' => $existingUser->username,
            'email' => 'dup_' . uniqid('', true) . '@example.com',
            'password' => 'StrongPass123!',
        ]);
    }
}

<?php

namespace Tests\Feature;

use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use OGame\Models\User;
use PragmaRX\Google2FA\Google2FA;
use Tests\IsolatedAccountTestCase;

class TwoFactorAuthenticationTest extends IsolatedAccountTestCase
{
    /**
     * Test enabling 2FA returns QR code SVG, secret key, and otpauth URL.
     */
    public function test_user_can_enable_two_factor_authentication(): void
    {
        $response = $this->postJson(route('options.two-factor.enable'));

        $response->assertOk();
        $response->assertJsonStructure([
            'success',
            'svg',
            'secret',
            'url',
        ]);

        $this->assertTrue($response->json('success'));
        $this->assertNotEmpty($response->json('svg'));
        $this->assertNotEmpty($response->json('secret'));

        $user = User::findOrFail($this->currentUserId);
        $this->assertNotNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_confirmed_at);
    }

    /**
     * Test confirming 2FA with an invalid code fails with validation error (422).
     */
    public function test_user_cannot_confirm_two_factor_with_invalid_code(): void
    {
        // Enable first
        $this->postJson(route('options.two-factor.enable'));

        $response = $this->postJson(route('options.two-factor.confirm'), [
            'code' => '000000',
        ]);

        $response->assertStatus(422);
        $response->assertJson([
            'success' => false,
        ]);

        $user = User::findOrFail($this->currentUserId);
        $this->assertNull($user->two_factor_confirmed_at);
    }

    /**
     * Test confirming 2FA with a valid TOTP code activates 2FA and generates recovery codes.
     */
    public function test_user_can_confirm_two_factor_with_valid_totp_code(): void
    {
        $this->postJson(route('options.two-factor.enable'));

        $user = User::findOrFail($this->currentUserId);
        $this->assertNotNull($user->two_factor_secret);
        $secret = (string) decrypt($user->two_factor_secret);

        $google2fa = resolve(Google2FA::class);
        $validCode = $google2fa->getCurrentOtp($secret);

        $response = $this->postJson(route('options.two-factor.confirm'), [
            'code' => $validCode,
        ]);

        $response->assertOk();
        $response->assertJson([
            'success' => true,
        ]);
        $this->assertIsArray($response->json('recovery_codes'));
        $this->assertCount(8, $response->json('recovery_codes'));

        $user->refresh();
        $this->assertNotNull($user->two_factor_confirmed_at);
        $this->assertNotNull($user->two_factor_recovery_codes);
        $this->assertTrue($user->hasEnabledTwoFactorAuthentication());
    }

    /**
     * Test retrieving and regenerating recovery codes.
     */
    public function test_user_can_view_and_regenerate_recovery_codes(): void
    {
        // Enable & confirm 2FA
        $password = 'RecoveryPass123!';
        $user = User::findOrFail($this->currentUserId);
        $user->password = bcrypt($password);
        $user->save();

        $this->postJson(route('options.two-factor.enable'));
        $user->refresh();
        $this->assertNotNull($user->two_factor_secret);
        $validCode = resolve(Google2FA::class)->getCurrentOtp((string) decrypt($user->two_factor_secret));
        $this->postJson(route('options.two-factor.confirm'), ['code' => $validCode]);

        // Without password, recovery codes & regeneration are rejected
        $this->postJson(route('options.two-factor.recovery-codes'))->assertStatus(422);
        $this->postJson(route('options.two-factor.regenerate-recovery-codes'))->assertStatus(422);

        // Get recovery codes with password confirmation
        $getCodesResponse = $this->postJson(route('options.two-factor.recovery-codes'), ['password' => $password]);
        $getCodesResponse->assertOk();
        $initialCodes = $getCodesResponse->json('recovery_codes');
        $this->assertCount(8, $initialCodes);

        // Regenerate recovery codes with password confirmation
        $regenResponse = $this->postJson(route('options.two-factor.regenerate-recovery-codes'), ['password' => $password]);
        $regenResponse->assertOk();
        $newCodes = $regenResponse->json('recovery_codes');
        $this->assertCount(8, $newCodes);
        $this->assertNotEquals($initialCodes, $newCodes);
    }

    /**
     * Test disabling 2FA requires current password and clears secret, recovery codes, and confirmation timestamp.
     */
    public function test_user_can_disable_two_factor_authentication(): void
    {
        $password = 'DisablePass123!';
        $user = User::findOrFail($this->currentUserId);
        $user->password = bcrypt($password);
        $user->save();

        // Enable & confirm 2FA
        $this->postJson(route('options.two-factor.enable'));
        $user->refresh();
        $this->assertNotNull($user->two_factor_secret);
        $validCode = resolve(Google2FA::class)->getCurrentOtp((string) decrypt($user->two_factor_secret));
        $this->postJson(route('options.two-factor.confirm'), ['code' => $validCode]);

        // Disabling without valid password must fail
        $this->postJson(route('options.two-factor.disable'), ['password' => 'wrong'])->assertStatus(422);

        // Disable 2FA with valid password
        $disableResponse = $this->postJson(route('options.two-factor.disable'), ['password' => $password]);
        $disableResponse->assertOk();
        $disableResponse->assertJson(['success' => true]);

        $user->refresh();
        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_recovery_codes);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertFalse($user->hasEnabledTwoFactorAuthentication());
    }

    /**
     * Test login redirect and completion via TOTP code challenge.
     */
    public function test_login_flow_with_two_factor_challenge(): void
    {
        $password = 'SecretPassword123!';
        $user = $this->createUser();
        $user->password = bcrypt($password);
        $user->save();

        // Enable and confirm 2FA on the user
        $provider = resolve(TwoFactorAuthenticationProvider::class);
        $secret = $provider->generateSecretKey();
        $user->two_factor_secret = encrypt($secret);
        $user->two_factor_recovery_codes = encrypt(json_encode(['code-1', 'code-2']));
        $user->two_factor_confirmed_at = now();
        $user->save();

        // Attempt login without 2FA solved
        auth()->logout();
        $loginResponse = $this->post('/login', [
            'email' => $user->email,
            'password' => $password,
        ]);

        $loginResponse->assertRedirect('/two-factor-challenge');
        $this->assertGuest();

        // Visit two factor challenge page
        $challengePageResponse = $this->get('/two-factor-challenge');
        $challengePageResponse->assertOk();

        // Submit valid TOTP code
        $validOtp = resolve(Google2FA::class)->getCurrentOtp($secret);
        $challengeResponse = $this->post('/two-factor-challenge', [
            'code' => $validOtp,
        ]);

        $challengeResponse->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    /**
     * Test login completion using a recovery code.
     */
    public function test_login_flow_with_recovery_code(): void
    {
        $password = 'SecretPassword123!';
        $user = $this->createUser();
        $user->password = bcrypt($password);
        $user->save();

        // Enable and confirm 2FA on the user
        $provider = resolve(TwoFactorAuthenticationProvider::class);
        $secret = $provider->generateSecretKey();
        $user->two_factor_secret = encrypt($secret);
        $user->two_factor_recovery_codes = encrypt(json_encode(['recovery-code-1234', 'recovery-code-5678']));
        $user->two_factor_confirmed_at = now();
        $user->save();

        auth()->logout();
        $this->post('/login', [
            'email' => $user->email,
            'password' => $password,
        ]);

        // Submit recovery code
        $challengeResponse = $this->post('/two-factor-challenge', [
            'recovery_code' => 'recovery-code-1234',
        ]);

        $challengeResponse->assertRedirect();
        $this->assertAuthenticatedAs($user);

        // Assert used recovery code is now consumed
        $user->refresh();
        $remainingCodes = $user->recoveryCodes();
        $this->assertNotContains('recovery-code-1234', $remainingCodes);
        $this->assertContains('recovery-code-5678', $remainingCodes);
    }
}

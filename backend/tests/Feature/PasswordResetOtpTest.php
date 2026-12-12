<?php

namespace Tests\Feature;

use App\Features\Auth\Mail\PasswordResetMail;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PasswordResetOtpTest extends TestCase
{
    use DatabaseTransactions;

    public function test_forgot_password_sends_six_digit_otp_and_resets_password_after_verification(): void
    {
        Mail::fake();

        $user = User::create([
            'first_name' => 'Cassidy',
            'last_name' => 'Tester',
            'username' => 'cassidy_otp_test_'.random_int(1000, 9999),
            'email' => 'cassidyvyojh_'.random_int(1000, 9999).'@gmail.com',
            'phone_number' => '09171234567',
            'password_hash' => Hash::make('OldPass@1234'),
            'account_status' => 'active',
        ]);

        // 1. Request reset using username (no need to re-enter email if typed on login)
        $forgotRes = $this->postJson('/api/auth/password/forgot', [
            'email' => $user->username,
        ]);

        $forgotRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => ['masked_email', 'expiry_minutes', 'cooldown_seconds'],
            ]);

        $masked = (string) $forgotRes->json('data.masked_email');
        $this->assertStringStartsWith('c', $masked);
        $this->assertStringEndsWith('@gmail.com', $masked);
        $this->assertStringContainsString('***', $masked);

        $capturedOtp = null;
        Mail::assertSent(PasswordResetMail::class, function (PasswordResetMail $mail) use ($user, &$capturedOtp) {
            if (! $mail->hasTo($user->email)) {
                return false;
            }
            $capturedOtp = $mail->otpCode;
            $renderedHtml = $mail->render();

            return preg_match('/^\d{6}$/', $mail->otpCode) === 1
                && str_contains($renderedHtml, $mail->otpCode)
                && str_contains($renderedHtml, 'Reset Your Password');
        });

        $this->assertNotNull($capturedOtp);

        // 2. Wrong OTP is rejected
        $wrongOtp = $capturedOtp === '000000' ? '111111' : '000000';
        $this->postJson('/api/auth/password/verify-otp', [
            'email' => $user->username,
            'otp' => $wrongOtp,
        ])->assertStatus(400);

        // 3. Valid OTP returns single-use reset_token
        $verifyRes = $this->postJson('/api/auth/password/verify-otp', [
            'email' => $user->username,
            'otp' => $capturedOtp,
        ]);

        $verifyRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.email', $user->email);

        $resetToken = (string) $verifyRes->json('data.reset_token');
        $this->assertNotSame('', $resetToken);

        // Reusing the same OTP fails
        $this->postJson('/api/auth/password/verify-otp', [
            'email' => $user->username,
            'otp' => $capturedOtp,
        ])->assertStatus(400);

        // 4. Reset password with verified reset_token
        $this->postJson('/api/auth/password/reset', [
            'email' => $user->email,
            'token' => $resetToken,
            'password' => 'NewSecurePass@2026',
            'password_confirmation' => 'NewSecurePass@2026',
        ])->assertOk()
            ->assertJsonPath('success', true);

        $user->refresh();
        $this->assertTrue(Hash::check('NewSecurePass@2026', $user->password_hash));
    }
}

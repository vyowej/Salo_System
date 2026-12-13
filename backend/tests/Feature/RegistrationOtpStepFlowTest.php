<?php

namespace Tests\Feature;

use App\Features\Auth\Mail\EmailOtpMail;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RegistrationOtpStepFlowTest extends TestCase
{
    use DatabaseTransactions;

    public function test_register_creates_unverified_account_auto_sends_otp_and_allows_email_fix_before_verify(): void
    {
        Mail::fake();

        $suffix = random_int(10000, 99999);
        $initialEmail = "typo_user_{$suffix}@gmail.com";
        $correctedEmail = "real_user_{$suffix}@gmail.com";

        // Step 1: Sign up cleanly without pre-verifying OTP
        $regRes = $this->postJson('/api/auth/register', [
            'first_name' => 'Cassidy',
            'middle_initial' => 'H',
            'last_name' => 'Tester',
            'username' => "cassidy_reg_{$suffix}",
            'email' => $initialEmail,
            'password' => 'StrongPass@2026',
            'password_confirmation' => 'StrongPass@2026',
        ]);

        $regRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', $initialEmail)
            ->assertJsonPath('data.user.email_verified_at', null)
            ->assertJsonPath('data.otp.sent', true);

        $maskedInitial = (string) $regRes->json('data.otp.masked_email');
        $this->assertStringContainsString('***', $maskedInitial);
        $this->assertStringEndsWith('@gmail.com', $maskedInitial);

        // OTP was automatically sent to the initial email
        Mail::assertSent(EmailOtpMail::class, fn (EmailOtpMail $mail) => $mail->hasTo($initialEmail));

        $user = User::where('email', $initialEmail)->firstOrFail();
        $this->assertNull($user->email_verified_at);

        // Unverified account is blocked at the backend API layer from checkout/reservations
        $this->actingAs($user)->postJson('/api/customer/checkout', [])
            ->assertStatus(403)
            ->assertJsonPath('errors.code', 'EMAIL_NOT_VERIFIED');
        $this->actingAs($user)->postJson('/api/customer/reservations', [])
            ->assertStatus(403)
            ->assertJsonPath('errors.code', 'EMAIL_NOT_VERIFIED');

        // Step 2a: User realizes they mistyped their email and updates it while unverified
        $capturedNewOtp = null;
        $editRes = $this->actingAs($user)->putJson('/api/auth/email/unverified', [
            'email' => $correctedEmail,
        ]);

        $editRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', $correctedEmail)
            ->assertJsonPath('data.otp.sent', true);

        Mail::assertSent(EmailOtpMail::class, function (EmailOtpMail $mail) use ($correctedEmail, &$capturedNewOtp) {
            if (! $mail->hasTo($correctedEmail)) {
                return false;
            }
            $capturedNewOtp = $mail->otpCode;
            $renderedHtml = $mail->render();

            return preg_match('/^\d{6}$/', $mail->otpCode) === 1
                && str_contains($renderedHtml, $mail->otpCode)
                && str_contains($renderedHtml, 'Your Verification Code');
        });

        $this->assertNotNull($capturedNewOtp);

        // Step 2b: Verify the 6-digit OTP -> marks email_verified_at
        $user->refresh();
        $verifyRes = $this->actingAs($user)->postJson('/api/otp/verify', [
            'email' => $correctedEmail,
            'purpose' => 'email_verification',
            'code' => $capturedNewOtp,
        ]);

        $verifyRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.verified', true);

        $user->refresh();
        $this->assertNotNull($user->email_verified_at);

        // Once verified, PUT /api/auth/email/unverified is rejected (409)
        $this->actingAs($user)->putJson('/api/auth/email/unverified', [
            'email' => "another_{$suffix}@gmail.com",
        ])->assertStatus(409);
    }
}

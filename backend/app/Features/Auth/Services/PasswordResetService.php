<?php

namespace App\Features\Auth\Services;

use App\Features\Auth\Mail\PasswordResetMail;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class PasswordResetService
{
    private const MAX_RESET_ATTEMPTS = 5;

    private const RESET_DECAY_SECONDS = 60;

    private const OTP_EXPIRY_MINUTES = 10;

    private const OTP_COOLDOWN_SECONDS = 60;

    private const TOKEN_EXPIRY_MINUTES = 60;

    private const VERIFIED_RESET_TOKEN_MINUTES = 15;

    /**
     * Handle a password reset request by sending a 6-digit OTP without leaking mail errors.
     *
     * @return array{masked_email: ?string, expiry_minutes: int, cooldown_seconds: int}
     */
    public function requestReset(string $email, Request $request): array
    {
        $normalizedIdentifier = strtolower(trim($email));
        $throttleKey = 'auth:password-reset-request:'.$normalizedIdentifier.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_RESET_ATTEMPTS)) {
            throw new ThrottleRequestsException('Too many password reset attempts. Please try again later.');
        }

        RateLimiter::hit($throttleKey, self::RESET_DECAY_SECONDS);

        $user = $this->findActiveUser($normalizedIdentifier);

        if (! $user) {
            return [
                'masked_email' => str_contains($normalizedIdentifier, '@')
                    ? self::maskEmail($normalizedIdentifier)
                    : null,
                'expiry_minutes' => self::OTP_EXPIRY_MINUTES,
                'cooldown_seconds' => self::OTP_COOLDOWN_SECONDS,
            ];
        }

        $otpCode = $this->createOtpForUser($user, self::OTP_EXPIRY_MINUTES);

        try {
            Mail::to($user->email)->send(new PasswordResetMail(
                user: $user,
                plainToken: $otpCode,
                expiryMinutes: self::OTP_EXPIRY_MINUTES,
            ));
        } catch (\Throwable $e) {
            Log::error('Password reset email delivery failed.', [
                'user_id' => (int) $user->user_id,
                'error' => $e->getMessage(),
            ]);
        }

        return [
            'masked_email' => self::maskEmail((string) $user->email),
            'expiry_minutes' => self::OTP_EXPIRY_MINUTES,
            'cooldown_seconds' => self::OTP_COOLDOWN_SECONDS,
        ];
    }

    /**
     * Verify a 6-digit password reset OTP and issue a short-lived reset token.
     *
     * @return array{reset_token: string, email: string, masked_email: string}
     */
    public function verifyOtp(string $email, string $otp, Request $request): array
    {
        $normalizedIdentifier = strtolower(trim($email));
        $throttleKey = 'auth:password-reset-otp:'.$normalizedIdentifier.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_RESET_ATTEMPTS)) {
            throw new ThrottleRequestsException('Too many verification attempts. Please try again later.');
        }

        $user = $this->findActiveUser($normalizedIdentifier);

        if (! $user) {
            RateLimiter::hit($throttleKey, self::RESET_DECAY_SECONDS);
            throw new HttpException(400, 'Invalid or expired verification code.');
        }

        $nowUtcString = Carbon::now('UTC')->toDateTimeString();
        $trimmedOtp = trim($otp);

        $candidates = DB::table('password_reset_tokens')
            ->where('user_id', $user->user_id)
            ->whereNull('used_at')
            ->where('expires_at', '>', $nowUtcString)
            ->orderByDesc('reset_token_id')
            ->get();

        $matchedToken = null;
        foreach ($candidates as $candidate) {
            if (Hash::check($trimmedOtp, $candidate->token_hash)) {
                $matchedToken = $candidate;
                break;
            }
        }

        if (! $matchedToken) {
            RateLimiter::hit($throttleKey, self::RESET_DECAY_SECONDS);
            throw new HttpException(400, 'Invalid or expired verification code.');
        }

        $resetToken = Str::random(64);
        $nowUtc = Carbon::now('UTC');

        DB::transaction(function () use ($user, $matchedToken, $resetToken, $nowUtc): void {
            $updated = DB::table('password_reset_tokens')
                ->where('reset_token_id', $matchedToken->reset_token_id)
                ->whereNull('used_at')
                ->update(['used_at' => now()]);

            if ($updated !== 1) {
                throw new HttpException(400, 'Invalid or expired verification code.');
            }

            DB::table('password_reset_tokens')
                ->where('user_id', $user->user_id)
                ->whereNull('used_at')
                ->update(['used_at' => now()]);

            DB::table('password_reset_tokens')->insert([
                'user_id' => $user->user_id,
                'token_hash' => Hash::make($resetToken),
                'expires_at' => $nowUtc->copy()->addMinutes(self::VERIFIED_RESET_TOKEN_MINUTES)->toDateTimeString(),
                'used_at' => null,
                'created_at' => now(),
            ]);
        });

        RateLimiter::clear($throttleKey);

        return [
            'reset_token' => $resetToken,
            'email' => (string) $user->email,
            'masked_email' => self::maskEmail((string) $user->email),
        ];
    }

    /**
     * Create a hashed single-use 6-digit OTP in password_reset_tokens (UTC expires_at).
     */
    public function createOtpForUser(User $user, int $ttlMinutes = self::OTP_EXPIRY_MINUTES): string
    {
        $otpCode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->storeTokenForUser($user, $otpCode, $ttlMinutes);

        return $otpCode;
    }

    /**
     * Create a hashed single-use token in password_reset_tokens (UTC expires_at).
     * Never exposed in API responses.
     */
    public function createTokenForUser(User $user, int $ttlMinutes = self::TOKEN_EXPIRY_MINUTES): string
    {
        $plainToken = Str::random(64);
        $this->storeTokenForUser($user, $plainToken, $ttlMinutes);

        return $plainToken;
    }

    private function storeTokenForUser(User $user, string $plainValue, int $ttlMinutes): void
    {
        $nowUtc = Carbon::now('UTC');

        DB::transaction(function () use ($user, $plainValue, $nowUtc, $ttlMinutes): void {
            DB::table('password_reset_tokens')
                ->where('user_id', $user->user_id)
                ->whereNull('used_at')
                ->update(['used_at' => now()]);

            DB::table('password_reset_tokens')->insert([
                'user_id' => $user->user_id,
                'token_hash' => Hash::make($plainValue),
                'expires_at' => $nowUtc->copy()->addMinutes($ttlMinutes)->toDateTimeString(),
                'used_at' => null,
                'created_at' => now(),
            ]);
        });
    }

    /**
     * Confirm a password reset token (single-use, unexpired, active account).
     */
    public function confirmReset(string $email, string $plainToken, string $newPassword, Request $request): void
    {
        $normalizedIdentifier = strtolower(trim($email));
        $throttleKey = 'auth:password-reset-confirm:'.$normalizedIdentifier.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_RESET_ATTEMPTS)) {
            throw new ThrottleRequestsException('Too many password reset attempts. Please try again later.');
        }

        $user = $this->findActiveUser($normalizedIdentifier);

        if (! $user) {
            RateLimiter::hit($throttleKey, self::RESET_DECAY_SECONDS);
            throw new HttpException(400, 'Invalid or expired password reset token.');
        }

        $nowUtcString = Carbon::now('UTC')->toDateTimeString();

        $candidates = DB::table('password_reset_tokens')
            ->where('user_id', $user->user_id)
            ->whereNull('used_at')
            ->where('expires_at', '>', $nowUtcString)
            ->orderByDesc('reset_token_id')
            ->get();

        $matchedToken = null;
        foreach ($candidates as $candidate) {
            if (Hash::check($plainToken, $candidate->token_hash)) {
                $matchedToken = $candidate;
                break;
            }
        }

        if (! $matchedToken) {
            RateLimiter::hit($throttleKey, self::RESET_DECAY_SECONDS);
            throw new HttpException(400, 'Invalid or expired password reset token.');
        }

        DB::transaction(function () use ($user, $matchedToken, $newPassword): void {
            $updated = DB::table('password_reset_tokens')
                ->where('reset_token_id', $matchedToken->reset_token_id)
                ->whereNull('used_at')
                ->update(['used_at' => now()]);

            if ($updated !== 1) {
                throw new HttpException(400, 'Invalid or expired password reset token.');
            }

            $user->forceFill([
                'password_hash' => Hash::make($newPassword),
            ])->save();
        });

        RateLimiter::clear($throttleKey);
    }

    /**
     * Find an active user by email address or username.
     */
    private function findActiveUser(string $normalizedIdentifier): ?User
    {
        if ($normalizedIdentifier === '') {
            return null;
        }

        $user = User::where('email', $normalizedIdentifier)->first();
        if (! $user && ! str_contains($normalizedIdentifier, '@')) {
            $user = User::whereRaw('LOWER(username) = ?', [$normalizedIdentifier])->first();
        }

        if (! $user || ! $user->isActiveAccount()) {
            return null;
        }

        return $user;
    }

    /**
     * Mask an email address for display (e.g., cassidyvyojh@gmail.com -> c*****h@gmail.com).
     */
    public static function maskEmail(string $email): string
    {
        $parts = explode('@', trim($email), 2);
        if (count($parts) !== 2) {
            return $email;
        }

        [$local, $domain] = $parts;
        $len = strlen($local);

        if ($len <= 1) {
            return $local.'***@'.$domain;
        }

        if ($len === 2) {
            return $local[0].'***'.$local[1].'@'.$domain;
        }

        return $local[0].str_repeat('*', min(5, max(3, $len - 2))).$local[$len - 1].'@'.$domain;
    }
}

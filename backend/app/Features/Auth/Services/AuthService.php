<?php

namespace App\Features\Auth\Services;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AuthService
{
    private const MAX_LOGIN_ATTEMPTS = 5;

    private const LOGIN_DECAY_SECONDS = 60;

    /**
     * Register a new customer account (never accepts role or status from input).
     * Creates the account with email_verified_at = null and automatically sends a 6-digit verification OTP.
     *
     * @param  array<string, mixed>  $validated
     * @return array{user: array<string, mixed>, otp: array<string, mixed>}
     */
    public function register(array $validated, Request $request): array
    {
        $email = strtolower(trim((string) $validated['email']));
        $otpService = app(OtpService::class);

        try {
            $user = User::forceCreate([
                'username' => trim((string) $validated['username']),
                'first_name' => trim((string) $validated['first_name']),
                'middle_initial' => isset($validated['middle_initial']) && $validated['middle_initial'] !== ''
                    ? strtoupper(trim((string) $validated['middle_initial']))
                    : null,
                'last_name' => trim((string) $validated['last_name']),
                'email' => $email,
                'email_verified_at' => null,
                'password_hash' => Hash::make((string) $validated['password']),
                'user_role' => 'customer',
                'account_status' => 'active',
            ]);
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000') {
                $msg = strtolower($e->getMessage());
                if (str_contains($msg, 'uk_users_email') || str_contains($msg, 'email')) {
                    throw ValidationException::withMessages([
                        'email' => ['An account with this email already exists.'],
                    ]);
                }
                throw ValidationException::withMessages([
                    'username' => ['This username is already taken. Please choose another one.'],
                ]);
            }
            throw $e;
        }

        Auth::guard('web')->login($user);

        if ($request->hasSession()) {
            $request->session()->regenerate();
            $request->session()->put('auth_issued_at', time());
        }

        $otpSent = false;
        $otpMeta = [];
        try {
            $otpMeta = $otpService->send($email, 'email_verification', $user, $request);
            $otpSent = true;
        } catch (\Throwable $e) {
            Log::error('Auto-send registration verification OTP failed.', [
                'user_id' => (int) $user->user_id,
                'error' => $e->getMessage(),
            ]);
        }

        return [
            'user' => $this->formatUserPayload($user),
            'otp' => [
                'sent' => $otpSent,
                'masked_email' => PasswordResetService::maskEmail($email),
                'cooldown_seconds' => (int) ($otpMeta['cooldown_seconds'] ?? config('salo.otp.resend_cooldown_seconds', 60)),
                'expires_in_seconds' => (int) ($otpMeta['expires_in_seconds'] ?? ((int) config('salo.otp.expiration_minutes', 10) * 60)),
            ],
        ];
    }

    /**
     * Allow an authenticated, still-unverified user to fix an email typo and receive a fresh OTP.
     *
     * @return array{user: array<string, mixed>, otp: array<string, mixed>}
     */
    public function updateUnverifiedEmail(User $user, string $rawEmail, Request $request): array
    {
        if ($user->email_verified_at !== null) {
            throw new HttpException(409, 'Your email address is already verified.');
        }

        $newEmail = strtolower(trim($rawEmail));
        $exists = User::where('email', $newEmail)
            ->where('user_id', '!=', $user->user_id)
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'email' => ['An account with this email already exists.'],
            ]);
        }

        $user->forceFill(['email' => $newEmail])->save();
        $user->refresh();

        $otpService = app(OtpService::class);
        $otpMeta = $otpService->send($newEmail, 'email_verification', $user, $request);

        return [
            'user' => $this->formatUserPayload($user),
            'otp' => [
                'sent' => true,
                'masked_email' => PasswordResetService::maskEmail($newEmail),
                'cooldown_seconds' => (int) ($otpMeta['cooldown_seconds'] ?? config('salo.otp.resend_cooldown_seconds', 60)),
                'expires_in_seconds' => (int) ($otpMeta['expires_in_seconds'] ?? ((int) config('salo.otp.expiration_minutes', 10) * 60)),
            ],
        ];
    }

    /**
     * Check whether a username matches SALO format rules and is available.
     *
     * @return array{valid: bool, available: bool, message: string}
     */
    public function checkUsernameAvailability(string $rawUsername): array
    {
        $username = trim($rawUsername);
        if (preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username) !== 1) {
            return [
                'valid' => false,
                'available' => false,
                'message' => 'Username must be 3–30 characters using only letters, numbers, and underscores.',
            ];
        }

        $exists = User::where('username', $username)->exists();

        return [
            'valid' => true,
            'available' => ! $exists,
            'message' => $exists
                ? 'This username is already taken. Please choose another one.'
                : 'Username is available.',
        ];
    }

    /**
     * Authenticate a user by email or unique username and password with rate limiting and status checks.
     *
     * @return array<string, mixed>
     */
    public function login(string $email, string $password, Request $request): array
    {
        $normalizedIdentifier = strtolower(trim($email));
        $throttleKey = 'auth:login:'.$normalizedIdentifier.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_LOGIN_ATTEMPTS)) {
            throw new ThrottleRequestsException('Too many login attempts. Please try again later.');
        }

        $isEmail = filter_var($normalizedIdentifier, FILTER_VALIDATE_EMAIL) !== false;
        $user = $isEmail
            ? User::where('email', $normalizedIdentifier)->first()
            : User::whereRaw('LOWER(username) = ?', [$normalizedIdentifier])->first();

        if (! $user || ! Hash::check($password, $user->password_hash)) {
            RateLimiter::hit($throttleKey, self::LOGIN_DECAY_SECONDS);
            throw new HttpException(401, 'Invalid credentials.');
        }

        if (! $user->isActiveAccount()) {
            RateLimiter::hit($throttleKey, self::LOGIN_DECAY_SECONDS);
            throw new HttpException(403, 'Account is not active.');
        }

        RateLimiter::clear($throttleKey);

        Auth::guard('web')->login($user);

        if ($request->hasSession()) {
            $request->session()->regenerate();
            $request->session()->put('auth_issued_at', time());
        }

        return $this->formatUserPayload($user);
    }

    public function logout(Request $request): void
    {
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }

    /**
     * Format user profile and derived roles without exposing sensitive fields.
     *
     * @return array<string, mixed>
     */
    public function formatUserPayload(User $user): array
    {
        $roleContext = $user->resolveRoleContext();
        $mustChange = false;

        if ($user->user_role === 'admin' || in_array('admin', $roleContext['roles'], true)) {
            $cachedMustChange = Cache::get("auth:must_change_password:{$user->user_id}");
            if ($cachedMustChange !== null) {
                $mustChange = (bool) $cachedMustChange;
            } else {
                $settingsRow = DB::table('user_settings')
                    ->where('user_id', $user->user_id)
                    ->first(['security_preferences']);
                $secPrefs = $settingsRow && is_string($settingsRow->security_preferences)
                    ? (json_decode($settingsRow->security_preferences, true) ?: [])
                    : [];
                $mustChange = (bool) ($secPrefs['must_change_password'] ?? false);
                Cache::forever("auth:must_change_password:{$user->user_id}", $mustChange);
            }
        }

        return [
            'user_id' => (int) $user->user_id,
            'username' => $user->username,
            'first_name' => $user->first_name,
            'middle_initial' => $user->middle_initial,
            'last_name' => $user->last_name,
            'email' => $user->email,
            'phone_number' => $user->phone_number,
            'date_of_birth' => $user->date_of_birth?->format('Y-m-d'),
            'user_role' => $user->user_role,
            'account_status' => $user->account_status,
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            'must_change_password' => $mustChange,
            'roles' => $roleContext['roles'],
            'capabilities' => $roleContext['capabilities'],
            'restaurant_ownerships' => $roleContext['restaurant_ownerships'],
            'restaurant_staff_assignments' => $roleContext['restaurant_staff_assignments'],
            'order_handler_positions' => $roleContext['order_handler_positions'],
            'rider_profile' => $roleContext['rider_profile'],
            'avatar' => $roleContext['rider_profile']['profile_photo'] ?? null,
        ];
    }
}

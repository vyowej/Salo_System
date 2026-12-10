<?php

namespace App\Features\Auth\Services;

use App\Features\Auth\Mail\EmailOtpMail;
use App\Models\User;
use App\Support\AuditLogService;
use Carbon\Carbon;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class OtpService
{
    public const PURPOSES = [
        'restaurant_application',
        'rider_application',
        'email_verification',
    ];

    private const MAX_HOURLY_SENDS = 10;

    private const HOURLY_DECAY_SECONDS = 3600;

    public function __construct(
        private readonly ?AuditLogService $auditLogService = null,
    ) {}

    /**
     * Generate, store, and email an OTP verification code for an authenticated user.
     *
     * @return array<string, mixed>
     */
    public function send(string $email, string $purpose, User $user, Request $request): array
    {
        return $this->sendInternal($email, $purpose, (int) $user->user_id, $request, recordAudit: true);
    }

    /**
     * Generate, store, and email an OTP verification code before account registration.
     *
     * @return array<string, mixed>
     */
    public function sendForRegistration(string $email, Request $request): array
    {
        return $this->sendInternal($email, 'email_verification', 0, $request, recordAudit: false);
    }

    /**
     * @return array<string, mixed>
     */
    private function sendInternal(string $email, string $purpose, int $userId, Request $request, bool $recordAudit): array
    {
        $normalizedEmail = $this->normalizeEmail($email);
        $cooldownSeconds = max(10, (int) config('salo.otp.resend_cooldown_seconds', 60));
        $expirationMinutes = max(1, (int) config('salo.otp.expiration_minutes', 10));
        $length = max(4, min(8, (int) config('salo.otp.length', 6)));

        $cooldownKey = $this->cooldownKey($purpose, $normalizedEmail, $userId);
        $hourlyKey = "otp:hourly:{$userId}|{$request->ip()}";
        $lockKey = "otp:send-lock:{$purpose}:{$userId}:".sha1($normalizedEmail);
        $lock = Cache::lock($lockKey, 10);

        if (! $lock->get()) {
            throw new ThrottleRequestsException('A verification code request is already in progress. Please wait.');
        }

        try {
            $this->enforceSendLimits($cooldownKey, $hourlyKey);

            $code = $this->storePendingOtp($purpose, $normalizedEmail, $userId, $length, $expirationMinutes);

            Cache::put($cooldownKey, now()->addSeconds($cooldownSeconds)->timestamp, $cooldownSeconds);
            RateLimiter::hit($hourlyKey, self::HOURLY_DECAY_SECONDS);
        } finally {
            $lock->release();
        }

        Mail::to($normalizedEmail)->send(new EmailOtpMail(
            otpCode: $code,
            purpose: $purpose,
            expirationMinutes: $expirationMinutes,
        ));

        if ($recordAudit && $userId > 0) {
            $this->recordOtpAuditLog(
                userId: $userId,
                action: 'email_otp_sent',
                reason: "OTP verification email sent (purpose: {$purpose})",
                request: $request,
            );
        }

        return [
            'email' => $normalizedEmail,
            'purpose' => $purpose,
            'expires_in_seconds' => $expirationMinutes * 60,
            'cooldown_seconds' => $cooldownSeconds,
        ];
    }

    /**
     * Validate a submitted OTP code and persist verification status.
     *
     * @return array<string, mixed>
     */
    public function verify(string $email, string $purpose, string $code, User $user, Request $request): array
    {
        return $this->verifyInternal($email, $purpose, $code, (int) $user->user_id, $user, $request);
    }

    /**
     * Validate a submitted OTP code during pre-registration email verification.
     *
     * @return array<string, mixed>
     */
    public function verifyForRegistration(string $email, string $code, Request $request): array
    {
        return $this->verifyInternal($email, 'email_verification', $code, 0, null, $request);
    }

    /**
     * @return array<string, mixed>
     */
    private function verifyInternal(string $email, string $purpose, string $code, int $userId, ?User $user, Request $request): array
    {
        $normalizedEmail = $this->normalizeEmail($email);
        $maxAttempts = max(1, (int) config('salo.otp.max_attempts', 5));
        $pendingKey = $this->pendingKey($purpose, $normalizedEmail, $userId);

        $record = $this->requirePendingOtp($pendingKey, $maxAttempts);

        if (! Hash::check(trim($code), (string) $record['hash'])) {
            $this->handleFailedAttempt($pendingKey, $record, (int) ($record['attempts'] ?? 0), $maxAttempts);
        }

        [$verifiedAt, $emailVerifiedAtUpdated] = $this->markVerified($purpose, $normalizedEmail, $userId, $user, $pendingKey);
        if ($user !== null && $userId > 0) {
            $this->recordOtpAuditLog(
                userId: $userId,
                action: 'email_otp_verified',
                reason: "Email verified via OTP (purpose: {$purpose})",
                request: $request,
                oldValues: $emailVerifiedAtUpdated ? ['email_verified_at' => null] : null,
                newValues: $emailVerifiedAtUpdated ? ['email_verified_at' => $verifiedAt->toIso8601String()] : null,
            );
        }

        return [
            'email' => $normalizedEmail,
            'purpose' => $purpose,
            'verified' => true,
            'verified_at' => $verifiedAt->toIso8601String(),
        ];
    }

    private function enforceSendLimits(string $cooldownKey, string $hourlyKey): void
    {
        $cooldownExpiresAt = Cache::get($cooldownKey);
        if (is_int($cooldownExpiresAt) && $cooldownExpiresAt > now()->timestamp) {
            $retryAfter = $cooldownExpiresAt - now()->timestamp;
            throw new ThrottleRequestsException("Please wait {$retryAfter} seconds before requesting another code.");
        }

        if (RateLimiter::tooManyAttempts($hourlyKey, self::MAX_HOURLY_SENDS)) {
            throw new ThrottleRequestsException('Too many verification code requests. Please try again later.');
        }
    }

    private function storePendingOtp(
        string $purpose,
        string $normalizedEmail,
        int $userId,
        int $length,
        int $expirationMinutes,
    ): string {
        $maxNumber = (10 ** $length) - 1;
        $code = str_pad((string) random_int(0, $maxNumber), $length, '0', STR_PAD_LEFT);
        $expiresAt = now()->addMinutes($expirationMinutes);

        Cache::put($this->pendingKey($purpose, $normalizedEmail, $userId), [
            'hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => $expiresAt->timestamp,
            'user_id' => $userId,
        ], $expiresAt);

        // Clear any prior verified flag for this email/purpose when a new OTP is requested.
        Cache::forget($this->verifiedKey($purpose, $normalizedEmail, $userId));

        return $code;
    }

    /**
     * @return array<string, mixed>
     */
    private function requirePendingOtp(string $pendingKey, int $maxAttempts): array
    {
        $record = Cache::get($pendingKey);
        if (! is_array($record) || ! isset($record['hash'], $record['expires_at'])) {
            throw ValidationException::withMessages([
                'code' => ['Verification code has expired or was not found. Please request a new code.'],
            ]);
        }

        if ((int) $record['expires_at'] < now()->timestamp) {
            Cache::forget($pendingKey);
            throw ValidationException::withMessages([
                'code' => ['Verification code has expired. Please request a new code.'],
            ]);
        }

        $attempts = (int) ($record['attempts'] ?? 0);
        if ($attempts >= $maxAttempts) {
            Cache::forget($pendingKey);
            throw new ThrottleRequestsException('Maximum verification attempts exceeded. Please request a new code.');
        }

        return $record;
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function handleFailedAttempt(string $pendingKey, array $record, int $attempts, int $maxAttempts): never
    {
        $attempts++;
        if ($attempts >= $maxAttempts) {
            Cache::forget($pendingKey);
            throw new ThrottleRequestsException('Maximum verification attempts exceeded. Please request a new code.');
        }

        $remainingTtl = max(1, (int) $record['expires_at'] - now()->timestamp);
        $record['attempts'] = $attempts;
        Cache::put($pendingKey, $record, $remainingTtl);

        $remainingAttempts = $maxAttempts - $attempts;
        throw ValidationException::withMessages([
            'code' => ["Invalid verification code. {$remainingAttempts} attempt(s) remaining."],
        ]);
    }

    /**
     * @return array{0: Carbon, 1: bool}
     */
    private function markVerified(string $purpose, string $normalizedEmail, int $userId, ?User $user, string $pendingKey): array
    {
        // Single-use: invalidate immediately after successful check.
        Cache::forget($pendingKey);
        Cache::forget($this->cooldownKey($purpose, $normalizedEmail, $userId));

        $verifiedAt = now();
        $verifiedTtlMinutes = max(10, (int) config('salo.otp.verified_ttl_minutes', 120));

        Cache::put($this->verifiedKey($purpose, $normalizedEmail, $userId), [
            'email' => $normalizedEmail,
            'user_id' => $userId,
            'verified_at' => $verifiedAt->toIso8601String(),
        ], now()->addMinutes($verifiedTtlMinutes));

        $emailVerifiedAtUpdated = false;
        if ($user !== null && strtolower((string) $user->email) === $normalizedEmail && $user->email_verified_at === null) {
            $user->email_verified_at = $verifiedAt;
            $user->save();
            $emailVerifiedAtUpdated = true;
        }

        return [$verifiedAt, $emailVerifiedAtUpdated];
    }

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    private function recordOtpAuditLog(
        int $userId,
        string $action,
        string $reason,
        Request $request,
        ?array $oldValues = null,
        ?array $newValues = null,
    ): void {
        if ($this->auditLogService !== null) {
            $this->auditLogService->record(
                actorUserId: $userId,
                action: $action,
                entityType: 'users',
                entityId: $userId,
                oldValues: $oldValues,
                newValues: $newValues,
                reason: $reason,
                request: $request,
            );

            return;
        }

        DB::table('audit_logs')->insert([
            'actor_user_id' => $userId,
            'action' => $action,
            'entity_type' => 'users',
            'entity_id' => (string) $userId,
            'old_values' => $oldValues !== null ? json_encode($oldValues) : null,
            'new_values' => $newValues !== null ? json_encode($newValues) : null,
            'reason' => $reason,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }

    /**
     * Assert that the given email was verified via OTP for this user and purpose.
     */
    public function assertVerified(string $email, string $purpose, int $userId): Carbon
    {
        $normalizedEmail = $this->normalizeEmail($email);
        $record = Cache::get($this->verifiedKey($purpose, $normalizedEmail, $userId));

        if (! is_array($record) || (int) ($record['user_id'] ?? 0) !== $userId || empty($record['verified_at'])) {
            throw ValidationException::withMessages([
                'contact_email' => ['Contact email must be verified via OTP before submitting.'],
            ]);
        }

        return Carbon::parse((string) $record['verified_at']);
    }

    /**
     * Assert that the given email was verified via OTP for pre-registration.
     */
    public function assertRegistrationVerified(string $email): Carbon
    {
        $normalizedEmail = $this->normalizeEmail($email);
        $record = Cache::get($this->verifiedKey('email_verification', $normalizedEmail, 0));

        if (! is_array($record) || (int) ($record['user_id'] ?? -1) !== 0 || empty($record['verified_at'])) {
            throw ValidationException::withMessages([
                'email' => ['Please verify your email address with OTP before signing up.'],
            ]);
        }

        return Carbon::parse((string) $record['verified_at']);
    }

    public function forgetRegistrationVerified(string $email): void
    {
        $this->forgetVerified($email, 'email_verification', 0);
    }

    public function forgetVerified(string $email, string $purpose, int $userId): void
    {
        Cache::forget($this->verifiedKey($purpose, $this->normalizeEmail($email), $userId));
    }

    private function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    private function pendingKey(string $purpose, string $email, int $userId): string
    {
        return "otp:pending:{$purpose}:{$userId}:".sha1($email);
    }

    private function cooldownKey(string $purpose, string $email, int $userId): string
    {
        return "otp:cooldown:{$purpose}:{$userId}:".sha1($email);
    }

    private function verifiedKey(string $purpose, string $email, int $userId): string
    {
        return "otp:verified:{$purpose}:{$userId}:".sha1($email);
    }
}

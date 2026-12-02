<?php

namespace App\Features\Riders\Services;

use RuntimeException;

class VerificationCodeService
{
    public const PURPOSE_PICKUP_CODE = 'salo:pickup_code:v1';

    public const PURPOSE_DELIVERY_PIN = 'salo:delivery_pin:v1';

    public function derivePickupCode(int $orderId): string
    {
        return $this->deriveFourDigitCode($orderId, self::PURPOSE_PICKUP_CODE, $this->primaryKey());
    }

    public function deriveDeliveryPin(int $orderId): string
    {
        return $this->deriveFourDigitCode($orderId, self::PURPOSE_DELIVERY_PIN, $this->primaryKey());
    }

    public function verifyPickupCode(int $orderId, string $candidate): bool
    {
        return $this->verifyAgainstKeys($orderId, self::PURPOSE_PICKUP_CODE, $candidate);
    }

    public function verifyDeliveryPin(int $orderId, string $candidate): bool
    {
        return $this->verifyAgainstKeys($orderId, self::PURPOSE_DELIVERY_PIN, $candidate);
    }

    private function verifyAgainstKeys(int $orderId, string $purpose, string $candidate): bool
    {
        $trimmed = trim($candidate);
        if (preg_match('/^\d{4}$/', $trimmed) !== 1) {
            return false;
        }

        foreach ($this->allVerificationKeys() as $key) {
            $expected = $this->deriveFourDigitCode($orderId, $purpose, $key);
            if (hash_equals($expected, $trimmed)) {
                return true;
            }
        }

        return false;
    }

    private function deriveFourDigitCode(int $orderId, string $purpose, string $key): string
    {
        $hmac = hash_hmac('sha256', "{$purpose}:{$orderId}", $key);
        $num = hexdec(substr($hmac, 0, 8)) % 10000;

        return str_pad((string) $num, 4, '0', STR_PAD_LEFT);
    }

    private function primaryKey(): string
    {
        $raw = (string) config('app.key', '');
        $normalized = $this->normalizeKey($raw);
        if ($normalized === '') {
            throw new RuntimeException('Application key is not configured for verification code derivation.');
        }

        return $normalized;
    }

    /**
     * @return list<string>
     */
    private function allVerificationKeys(): array
    {
        $keys = [$this->primaryKey()];
        $previous = config('app.previous_keys', []);
        if (is_array($previous)) {
            foreach ($previous as $rawPrev) {
                if (is_string($rawPrev)) {
                    $norm = $this->normalizeKey($rawPrev);
                    if ($norm !== '' && ! in_array($norm, $keys, true)) {
                        $keys[] = $norm;
                    }
                }
            }
        }

        return $keys;
    }

    private function normalizeKey(string $rawKey): string
    {
        $trimmed = trim($rawKey);
        if ($trimmed === '') {
            return '';
        }

        if (str_starts_with($trimmed, 'base64:')) {
            $decoded = base64_decode(substr($trimmed, 7), true);

            return $decoded !== false && $decoded !== '' ? $decoded : '';
        }

        return $trimmed;
    }
}

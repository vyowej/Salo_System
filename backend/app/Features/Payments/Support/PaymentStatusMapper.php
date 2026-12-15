<?php

namespace App\Features\Payments\Support;

final class PaymentStatusMapper
{
    /**
     * Authoritative SALO internal payment_status values.
     *
     * @var array<int, string>
     */
    public const INTERNAL_STATUSES = [
        'pending',
        'requires_customer_action',
        'processing',
        'authorized',
        'partially_captured',
        'paid',
        'declined',
        'failed',
        'expired',
        'voided',
        'cancelled',
        'partially_refunded',
        'refunded',
        'disputed',
        'reversed',
    ];

    /**
     * Map sandbox/internal status strings. Unknown statuses return null (fail-closed).
     */
    public static function mapSandboxStatus(string $status): ?string
    {
        $normalized = strtolower(trim($status));

        return in_array($normalized, self::INTERNAL_STATUSES, true) ? $normalized : null;
    }
}

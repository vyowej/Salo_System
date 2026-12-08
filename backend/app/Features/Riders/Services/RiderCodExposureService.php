<?php

namespace App\Features\Riders\Services;

use App\Features\Orders\Support\OrderPaymentSnapshotLoader;
use App\Features\Reviews\Services\PlatformSettingsService;
use App\Features\Riders\Exceptions\DispatchConflictException;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class RiderCodExposureService
{
    private const ACTIVE_DELIVERY_STATUSES = ['accepted', 'picked_up', 'in_transit'];
    private const UNCONFIRMED_REMITTANCE_STATUSES = ['pending', 'submitted', 'discrepancy'];

    public function __construct(
        private readonly PlatformSettingsService $platformSettingsService,
    ) {}

    /**
     * @param  array<string, mixed>|null  $riderOperationsSettings
     */
    public function getMaxCodCashOnHandCents(?array $riderOperationsSettings = null): int
    {
        if ($riderOperationsSettings !== null && isset($riderOperationsSettings['max_cod_cash_on_hand_cents'])) {
            return max(0, (int) $riderOperationsSettings['max_cod_cash_on_hand_cents']);
        }

        $settings = $this->platformSettingsService->getRiderOperationsSettings();

        return max(0, (int) ($settings['max_cod_cash_on_hand_cents'] ?? Money::toCents((string) config('salo.riders.max_cod_cash_on_hand', '3000.00'))));
    }

    /**
     * Calculate a rider's current unconfirmed COD exposure in integer centavos.
     *
     * Bucket A: Active assigned COD deliveries not yet delivered (pending cash payment).
     * Bucket B: Delivered COD deliveries with unconfirmed remittance (pending, submitted, discrepancy).
     *
     * Buckets are strictly disjoint on delivery_status so an order is never double-counted.
     */
    public function calculateRiderExposureCents(int $riderId, ?int $excludeOrderId = null): int
    {
        // Bucket A: active assigned deliveries (accepted, picked_up, in_transit)
        $activeQuery = DB::table('deliveries')
            ->where('rider_id', $riderId)
            ->whereIn('delivery_status', self::ACTIVE_DELIVERY_STATUSES);

        if ($excludeOrderId !== null) {
            $activeQuery->where('order_id', '!=', $excludeOrderId);
        }

        $activeOrderIds = $activeQuery
            ->pluck('order_id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $activeExposureCents = $this->calculateOrdersCodCents($activeOrderIds);

        // Bucket B: delivered orders awaiting remittance confirmation (pending, submitted, discrepancy)
        $remitQuery = DB::table('deliveries')
            ->where('rider_id', $riderId)
            ->where('delivery_status', 'delivered')
            ->whereIn('cod_remittance_status', self::UNCONFIRMED_REMITTANCE_STATUSES);

        if ($excludeOrderId !== null) {
            $remitQuery->where('order_id', '!=', $excludeOrderId);
        }

        $remitRows = $remitQuery->get(['order_id', 'cod_amount_collected']);
        $fallbackOrderIds = [];
        foreach ($remitRows as $row) {
            if ($row->cod_amount_collected === null) {
                $fallbackOrderIds[] = (int) $row->order_id;
            }
        }
        $fallbackPayments = $fallbackOrderIds !== []
            ? OrderPaymentSnapshotLoader::loadByOrderIds(array_values(array_unique($fallbackOrderIds)))
            : collect();

        $remitExposureCents = 0;
        foreach ($remitRows as $row) {
            if ($row->cod_amount_collected !== null) {
                $remitExposureCents += max(0, Money::toCents((string) $row->cod_amount_collected));
            } else {
                $payment = $fallbackPayments->get((int) $row->order_id);
                if ($payment && strtolower((string) $payment->payment_method) === 'cash') {
                    $remitExposureCents += max(0, Money::toCents((string) $payment->amount));
                }
            }
        }

        return $activeExposureCents + $remitExposureCents;
    }

    /**
     * Sum expected COD centavos for a list of order IDs (cash + pending payment only).
     *
     * @param  array<int, int|string>  $orderIds
     */
    public function calculateOrdersCodCents(array $orderIds): int
    {
        $uniqueIds = array_values(array_unique(array_map(static fn ($id): int => (int) $id, $orderIds)));
        if ($uniqueIds === []) {
            return 0;
        }

        $payments = OrderPaymentSnapshotLoader::loadByOrderIds($uniqueIds);
        $totalCents = 0;

        foreach ($uniqueIds as $oid) {
            $payment = $payments->get($oid);
            if (
                $payment
                && strtolower((string) $payment->payment_method) === 'cash'
                && (string) $payment->payment_status === 'pending'
            ) {
                $totalCents += max(0, Money::toCents((string) $payment->amount));
            }
        }

        return $totalCents;
    }

    /**
     * Enforce the per-rider COD cash-on-hand cap inside a locked transaction.
     * Online-only orders (proposed COD = 0) are never blocked.
     *
     * @param  array<int, int|string>  $orderIds
     * @param  array<string, mixed>|null  $riderOperationsSettings
     */
    public function assertWithinCap(
        int $riderId,
        array $orderIds,
        ?int $excludeOrderId = null,
        ?array $riderOperationsSettings = null,
    ): void {
        $proposedCodCents = $this->calculateOrdersCodCents($orderIds);
        if ($proposedCodCents <= 0) {
            return;
        }

        $capCents = $this->getMaxCodCashOnHandCents($riderOperationsSettings);
        $currentExposureCents = $this->calculateRiderExposureCents($riderId, $excludeOrderId);

        if (($currentExposureCents + $proposedCodCents) > $capCents) {
            throw new DispatchConflictException(
                'COD_CASH_CAP_EXCEEDED',
                'Rider unconfirmed COD cash-on-hand exposure would exceed the maximum allowed limit.'
            );
        }
    }
}

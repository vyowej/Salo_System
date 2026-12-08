<?php

namespace App\Features\Admin\Services;

use App\Features\Notifications\Services\NotificationService;
use App\Features\Orders\Support\OrderTimestampFormatter;
use App\Features\Reviews\Services\PlatformSettingsService;
use App\Features\Riders\Exceptions\DispatchConflictException;
use App\Features\Riders\Exceptions\RouteVersionChangedException;
use App\Features\Riders\Services\DispatchOfferService;
use App\Features\Riders\Services\RiderCompensationCalculator;
use App\Features\Riders\Services\RiderCodExposureService;
use App\Features\Riders\Services\RiderService;
use App\Features\Riders\Services\RouteExecutionService;
use App\Features\Riders\Services\RoutePlannerService;
use App\Models\User;
use App\Support\AuditLogService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class AdminDispatchService
{
    public function __construct(
        private readonly DispatchOfferService $dispatchOfferService,
        private readonly RoutePlannerService $routePlannerService,
        private readonly RouteExecutionService $routeExecutionService,
        private readonly RiderService $riderService,
        private readonly RiderCompensationCalculator $compensationCalculator,
        private readonly PlatformSettingsService $platformSettingsService,
        private readonly NotificationService $notificationService,
        private readonly AuditLogService $auditLogService,
        private readonly ?RiderCodExposureService $codExposureService = null,
    ) {}

    /**
     * Retrieve bounded, database-backed Admin Dispatch Board state.
     * Triggers lazy offer expiry and deduplicated stalled-pickup alert detection.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getBoard(array $filters = []): array
    {
        $tz = (string) config('app.timezone', 'Asia/Manila');
        $now = CarbonImmutable::now($tz);
        $zoneCityId = isset($filters['zone_city_id']) ? (int) $filters['zone_city_id'] : null;
        $limit = max(1, min(50, (int) ($filters['per_page'] ?? 25)));

        // Lazy expiry + deduplicated stalled-pickup detection (never creates duplicate alerts on refresh)
        $this->dispatchOfferService->expireOverdueOffers(null, $now);
        try {
            $this->dispatchOfferService->detectAndNotifyStalledPickups($now);
        } catch (\Throwable $e) {
            report($e);
        }

        $thresholdMinutes = max(1, (int) config('salo.dispatch.no_pickup_progress_alert_minutes', 15));
        $stalledCutoff = $now->subMinutes($thresholdMinutes)->toDateTimeString();

        // A. Needs Attention
        $expiredOffersQuery = DB::table('delivery_batches as b')
            ->leftJoin('cities as c', 'c.city_id', '=', 'b.zone_city_id')
            ->where('b.batch_status', 'expired')
            ->orderByDesc('b.updated_at')
            ->limit($limit)
            ->select(['b.batch_id', 'b.zone_city_id', 'c.city_name', 'b.dispatch_state', 'b.dispatch_round', 'b.updated_at']);
        if ($zoneCityId !== null) {
            $expiredOffersQuery->where('b.zone_city_id', $zoneCityId);
        }
        $expiredOffers = $expiredOffersQuery->get()->map(static fn (object $row): array => [
            'batch_id' => (int) $row->batch_id,
            'zone_city_id' => (int) $row->zone_city_id,
            'zone_city_name' => $row->city_name,
            'dispatch_state' => (string) $row->dispatch_state,
            'dispatch_round' => (int) $row->dispatch_round,
            'updated_at' => OrderTimestampFormatter::toManilaIso($row->updated_at),
        ])->all();

        $stalledPickupsQuery = DB::table('delivery_batches as b')
            ->join('deliveries as d', 'd.batch_id', '=', 'b.batch_id')
            ->join('orders as o', 'o.order_id', '=', 'd.order_id')
            ->whereIn('b.batch_status', ['accepted', 'in_progress'])
            ->where('b.dispatch_state', 'assigned')
            ->where('d.delivery_status', 'accepted')
            ->whereNotNull('d.pickup_seq')
            ->whereRaw('COALESCE(d.pickup_arrived_at, d.accepted_at, b.accepted_at) <= ?', [$stalledCutoff])
            ->orderBy('b.batch_id')
            ->limit($limit)
            ->select([
                'b.batch_id',
                'b.rider_id',
                'b.zone_city_id',
                'd.delivery_id',
                'd.order_id',
                'o.order_reference',
                'o.restaurant_name',
                'd.pickup_seq',
                'd.pickup_arrived_at',
                'd.accepted_at',
                'b.accepted_at as batch_accepted_at',
            ]);
        if ($zoneCityId !== null) {
            $stalledPickupsQuery->where('b.zone_city_id', $zoneCityId);
        }
        $stalledPickups = $stalledPickupsQuery->get()->map(static function (object $row) use ($now, $tz): array {
            $progressRaw = $row->pickup_arrived_at ?? $row->accepted_at ?? $row->batch_accepted_at;
            $elapsed = $progressRaw ? max(0, (int) CarbonImmutable::parse((string) $progressRaw, $tz)->diffInMinutes($now)) : 0;

            return [
                'batch_id' => (int) $row->batch_id,
                'rider_id' => $row->rider_id !== null ? (int) $row->rider_id : null,
                'zone_city_id' => (int) $row->zone_city_id,
                'delivery_id' => (int) $row->delivery_id,
                'order_id' => (int) $row->order_id,
                'order_reference' => (string) $row->order_reference,
                'restaurant_name' => (string) $row->restaurant_name,
                'pickup_seq' => (int) $row->pickup_seq,
                'elapsed_minutes' => $elapsed,
                'progress_at' => $progressRaw ? OrderTimestampFormatter::toManilaIso($progressRaw) : null,
            ];
        })->all();

        $pausedQuery = DB::table('delivery_batches as b')
            ->leftJoin('riders as r', 'r.rider_id', '=', 'b.rider_id')
            ->leftJoin('users as u', 'u.user_id', '=', 'r.user_id')
            ->where('b.batch_status', 'paused_emergency')
            ->orderByDesc('b.updated_at')
            ->limit($limit)
            ->select([
                'b.batch_id',
                'b.rider_id',
                'b.zone_city_id',
                'b.route_version',
                'b.current_stop_seq',
                'b.updated_at',
                'u.first_name as rider_first_name',
                'u.last_name as rider_last_name',
            ]);
        if ($zoneCityId !== null) {
            $pausedQuery->where('b.zone_city_id', $zoneCityId);
        }
        $pausedBatches = $pausedQuery->get()->map(static fn (object $row): array => [
            'batch_id' => (int) $row->batch_id,
            'rider_id' => $row->rider_id !== null ? (int) $row->rider_id : null,
            'rider_name' => trim(($row->rider_first_name ?? '').' '.($row->rider_last_name ?? '')),
            'zone_city_id' => (int) $row->zone_city_id,
            'route_version' => (int) $row->route_version,
            'current_stop_seq' => (int) $row->current_stop_seq,
            'paused_at' => OrderTimestampFormatter::toManilaIso($row->updated_at),
        ])->all();

        $failedQuery = DB::table('deliveries as d')
            ->join('orders as o', 'o.order_id', '=', 'd.order_id')
            ->leftJoin('delivery_batches as b', 'b.batch_id', '=', 'd.batch_id')
            ->where('d.delivery_status', 'failed')
            ->whereNotIn('o.order_status', ['cancelled', 'delivered', 'completed'])
            ->orderByDesc('d.failed_at')
            ->limit($limit)
            ->select([
                'd.delivery_id',
                'd.order_id',
                'd.batch_id',
                'd.rider_id',
                'd.failure_reason',
                'd.failed_at',
                'o.order_reference',
                'o.order_status',
                'o.restaurant_name',
            ]);
        if ($zoneCityId !== null) {
            $failedQuery->where('b.zone_city_id', $zoneCityId);
        }
        $failedDeliveries = $failedQuery->get()->map(static fn (object $row): array => [
            'delivery_id' => (int) $row->delivery_id,
            'order_id' => (int) $row->order_id,
            'batch_id' => $row->batch_id !== null ? (int) $row->batch_id : null,
            'rider_id' => $row->rider_id !== null ? (int) $row->rider_id : null,
            'order_reference' => (string) $row->order_reference,
            'order_status' => (string) $row->order_status,
            'restaurant_name' => (string) $row->restaurant_name,
            'failure_reason' => $row->failure_reason,
            'failed_at' => $row->failed_at ? OrderTimestampFormatter::toManilaIso($row->failed_at) : null,
        ])->all();

        // B. Unassigned / Urgent Pool
        $urgentQuery = DB::table('delivery_batches as b')
            ->leftJoin('cities as c', 'c.city_id', '=', 'b.zone_city_id')
            ->where('b.batch_status', 'offered')
            ->where('b.dispatch_state', 'urgent_pool')
            ->whereNull('b.rider_id')
            ->orderBy('b.created_at')
            ->limit($limit)
            ->select(['b.batch_id', 'b.zone_city_id', 'c.city_name', 'b.dispatch_round', 'b.route_version', 'b.created_at']);
        if ($zoneCityId !== null) {
            $urgentQuery->where('b.zone_city_id', $zoneCityId);
        }
        $urgentBatchRows = $urgentQuery->get();
        $urgentBatchIds = $urgentBatchRows->pluck('batch_id')->map(static fn ($id): int => (int) $id)->all();
        $urgentOrdersByBatch = $urgentBatchIds !== []
            ? DB::table('deliveries as d')
                ->join('orders as o', 'o.order_id', '=', 'd.order_id')
                ->whereIn('d.batch_id', $urgentBatchIds)
                ->whereNotIn('d.delivery_status', ['cancelled', 'failed', 'delivered'])
                ->orderBy('d.pickup_seq')
                ->get(['d.batch_id', 'd.order_id', 'o.order_reference', 'o.restaurant_name', 'o.delivery_address_text', 'd.pickup_seq', 'd.dropoff_seq'])
                ->groupBy('batch_id')
            : collect();

        $urgentPoolBatches = $urgentBatchRows->map(static function (object $row) use ($urgentOrdersByBatch): array {
            $orders = ($urgentOrdersByBatch->get((int) $row->batch_id) ?? collect())->map(static fn (object $o): array => [
                'order_id' => (int) $o->order_id,
                'order_reference' => (string) $o->order_reference,
                'restaurant_name' => (string) $o->restaurant_name,
                'delivery_address_text' => (string) ($o->delivery_address_text ?? ''),
                'pickup_seq' => $o->pickup_seq !== null ? (int) $o->pickup_seq : null,
                'dropoff_seq' => $o->dropoff_seq !== null ? (int) $o->dropoff_seq : null,
            ])->values()->all();

            return [
                'batch_id' => (int) $row->batch_id,
                'zone_city_id' => (int) $row->zone_city_id,
                'zone_city_name' => $row->city_name,
                'dispatch_state' => 'urgent_pool',
                'dispatch_round' => (int) $row->dispatch_round,
                'route_version' => (int) $row->route_version,
                'order_count' => count($orders),
                'eligible_for_manual_assign' => count($orders) > 0,
                'created_at' => OrderTimestampFormatter::toManilaIso($row->created_at),
                'orders' => $orders,
            ];
        })->all();

        $unassignedQuery = DB::table('orders as o')
            ->join('restaurants as rest', 'rest.restaurant_id', '=', 'o.restaurant_id')
            ->join('addresses as ra', 'ra.address_id', '=', 'rest.address_id')
            ->join('barangays as rb', 'rb.barangay_id', '=', 'ra.barangay_id')
            ->leftJoin('deliveries as active_d', static function ($join): void {
                $join->on('active_d.order_id', '=', 'o.order_id')
                    ->whereNotIn('active_d.delivery_status', ['cancelled', 'failed']);
            })
            ->where('o.order_type', 'delivery')
            ->where('o.order_status', 'ready')
            ->where(static function ($q): void {
                $q->whereNull('active_d.delivery_id')
                    ->orWhere(static function ($q2): void {
                        $q2->where('active_d.delivery_status', 'pending_assignment')
                            ->whereNull('active_d.batch_id');
                    });
            })
            ->orderBy('o.ready_at')
            ->orderBy('o.order_id')
            ->limit($limit)
            ->select([
                'o.order_id',
                'o.checkout_id',
                'o.order_reference',
                'o.restaurant_id',
                'o.restaurant_name',
                'o.delivery_recipient_name',
                'o.delivery_address_text',
                'o.order_status',
                'o.ready_at',
                'o.placed_at',
                'rb.city_id as zone_city_id',
                'active_d.delivery_id',
                'active_d.delivery_status',
            ]);
        if ($zoneCityId !== null) {
            $unassignedQuery->where('rb.city_id', $zoneCityId);
        }
        $unassignedRows = $unassignedQuery->get();
        $checkoutIds = $unassignedRows->pluck('checkout_id')->filter()->unique()->values()->all();
        $multiCartCounts = $checkoutIds !== []
            ? DB::table('orders')
                ->whereIn('checkout_id', $checkoutIds)
                ->selectRaw('checkout_id, COUNT(*) as cnt')
                ->groupBy('checkout_id')
                ->pluck('cnt', 'checkout_id')
            : collect();

        $unassignedReadyOrders = $unassignedRows->map(static fn (object $row): array => [
            'order_id' => (int) $row->order_id,
            'checkout_id' => $row->checkout_id !== null ? (int) $row->checkout_id : null,
            'is_multi_cart' => ((int) ($multiCartCounts->get($row->checkout_id) ?? 1)) > 1,
            'order_reference' => (string) $row->order_reference,
            'restaurant_id' => (int) $row->restaurant_id,
            'restaurant_name' => (string) $row->restaurant_name,
            'delivery_recipient_name' => (string) ($row->delivery_recipient_name ?? ''),
            'delivery_address_text' => (string) ($row->delivery_address_text ?? ''),
            'order_status' => (string) $row->order_status,
            'delivery_status' => $row->delivery_status ?? 'unassigned',
            'dispatch_state' => 'unassigned',
            'zone_city_id' => (int) $row->zone_city_id,
            'ready_at' => $row->ready_at ? OrderTimestampFormatter::toManilaIso($row->ready_at) : null,
            'placed_at' => $row->placed_at ? OrderTimestampFormatter::toManilaIso($row->placed_at) : null,
            'eligible_for_manual_assign' => true,
        ])->all();

        // C. Live Active Trips (read-only; preserves stop ordering without re-optimizing)
        $activeTripQuery = DB::table('delivery_batches as b')
            ->join('riders as r', 'r.rider_id', '=', 'b.rider_id')
            ->join('users as u', 'u.user_id', '=', 'r.user_id')
            ->leftJoin('cities as c', 'c.city_id', '=', 'b.zone_city_id')
            ->whereIn('b.batch_status', ['accepted', 'in_progress', 'paused_emergency'])
            ->orderByDesc('b.updated_at')
            ->limit($limit)
            ->select([
                'b.batch_id',
                'b.rider_id',
                'b.zone_city_id',
                'c.city_name',
                'b.batch_status',
                'b.dispatch_state',
                'b.route_version',
                'b.current_stop_seq',
                'b.accepted_at',
                'r.vehicle_type',
                'u.first_name as rider_first_name',
                'u.last_name as rider_last_name',
            ]);
        if ($zoneCityId !== null) {
            $activeTripQuery->where('b.zone_city_id', $zoneCityId);
        }
        $activeTrips = $activeTripQuery->get()->map(function (object $row): array {
            $route = $this->routePlannerService->buildRouteForBatch(
                (int) $row->batch_id,
                (int) $row->rider_id,
                (string) ($row->vehicle_type ?? 'motorcycle'),
            );

            return [
                'batch_id' => (int) $row->batch_id,
                'rider_id' => (int) $row->rider_id,
                'rider_name' => trim(($row->rider_first_name ?? '').' '.($row->rider_last_name ?? '')),
                'vehicle_type' => (string) ($row->vehicle_type ?? 'motorcycle'),
                'zone_city_id' => (int) $row->zone_city_id,
                'zone_city_name' => $row->city_name,
                'batch_status' => (string) $row->batch_status,
                'dispatch_state' => (string) $row->dispatch_state,
                'route_version' => (int) $row->route_version,
                'current_stop_seq' => (int) $row->current_stop_seq,
                'accepted_at' => $row->accepted_at ? OrderTimestampFormatter::toManilaIso($row->accepted_at) : null,
                'stops' => $route['stops'] ?? [],
                'orders' => $route['orders'] ?? [],
            ];
        })->all();

        // D. Online Riders
        $ridersQuery = DB::table('riders as r')
            ->join('users as u', 'u.user_id', '=', 'r.user_id')
            ->leftJoin('cities as c', 'c.city_id', '=', 'r.base_city_id')
            ->where('r.rider_status', 'active')
            ->where('u.account_status', 'active')
            ->orderBy('r.rider_id')
            ->limit(100)
            ->select([
                'r.rider_id',
                'r.user_id',
                'r.vehicle_type',
                'r.base_city_id',
                'c.city_name as base_city_name',
                'u.first_name',
                'u.last_name',
            ]);
        $riderRows = $ridersQuery->get();
        $riderIds = $riderRows->pluck('rider_id')->map(static fn ($id): int => (int) $id)->all();

        $latestGpsByRider = $riderIds !== []
            ? DB::table('rider_locations as rl')
                ->whereIn('rl.rider_id', $riderIds)
                ->whereRaw('rl.rider_location_id = (SELECT MAX(rl2.rider_location_id) FROM rider_locations rl2 WHERE rl2.rider_id = rl.rider_id)')
                ->get(['rl.rider_id', 'rl.latitude', 'rl.longitude', 'rl.recorded_at'])
                ->keyBy('rider_id')
            : collect();

        $activeBatchesByRider = $riderIds !== []
            ? DB::table('delivery_batches')
                ->whereIn('rider_id', $riderIds)
                ->whereIn('batch_status', ['offered', 'accepted', 'in_progress', 'paused_emergency'])
                ->get(['batch_id', 'rider_id', 'batch_status', 'dispatch_state', 'current_stop_seq'])
                ->keyBy('rider_id')
            : collect();

        $riderOps = $this->platformSettingsService->getRiderOperationsSettings();
        $codExposureService = $this->codExposureService ?? app(RiderCodExposureService::class);
        $maxCodCapCents = $codExposureService->getMaxCodCashOnHandCents($riderOps);

        $onlineRiders = [];
        foreach ($riderRows as $r) {
            $rid = (int) $r->rider_id;
            $avail = $this->riderService->getAvailabilityState($rid);
            $activeBatch = $activeBatchesByRider->get($rid);

            if ($zoneCityId !== null && (int) ($avail['zone_city_id'] ?? $r->base_city_id) !== $zoneCityId) {
                continue;
            }

            $gps = $latestGpsByRider->get($rid);
            $gpsAgeSeconds = $gps && $gps->recorded_at
                ? max(0, (int) CarbonImmutable::parse((string) $gps->recorded_at, $tz)->diffInSeconds($now))
                : null;

            $isOnline = (bool) ($avail['is_online'] ?? false) && (string) ($avail['status'] ?? '') === 'online';
            $hasPausedOrActiveBatch = $activeBatch !== null;
            $eligible = $isOnline && ! $hasPausedOrActiveBatch;

            if (! $isOnline && ! $hasPausedOrActiveBatch) {
                continue;
            }

            $exposureCents = $codExposureService->calculateRiderExposureCents($rid);
            $remainingCents = max(0, $maxCodCapCents - $exposureCents);

            $onlineRiders[] = [
                'rider_id' => $rid,
                'name' => trim(($r->first_name ?? '').' '.($r->last_name ?? '')),
                'vehicle_type' => (string) ($r->vehicle_type ?? 'motorcycle'),
                'availability_status' => (string) ($avail['status'] ?? 'offline'),
                'is_online' => $isOnline,
                'zone_city_id' => $avail['zone_city_id'] ?? (int) $r->base_city_id,
                'zone_city_name' => $avail['zone_city_name'] ?? $r->base_city_name,
                'last_gps_at' => $gps && $gps->recorded_at ? OrderTimestampFormatter::toManilaIso($gps->recorded_at) : null,
                'gps_age_seconds' => $gpsAgeSeconds,
                'active_batch' => $activeBatch ? [
                    'batch_id' => (int) $activeBatch->batch_id,
                    'batch_status' => (string) $activeBatch->batch_status,
                    'dispatch_state' => (string) $activeBatch->dispatch_state,
                    'current_stop_seq' => (int) $activeBatch->current_stop_seq,
                ] : null,
                'eligible_for_manual_assign' => $eligible,
                'cod_exposure' => [
                    'current_exposure' => round($exposureCents / 100, 2),
                    'current_exposure_formatted' => Money::fromCents($exposureCents),
                    'max_cod_cash_on_hand' => round($maxCodCapCents / 100, 2),
                    'max_cod_cash_on_hand_formatted' => Money::fromCents($maxCodCapCents),
                    'remaining_capacity' => round($remainingCents / 100, 2),
                    'remaining_capacity_formatted' => Money::fromCents($remainingCents),
                    'usage_percentage' => $maxCodCapCents > 0 ? round(($exposureCents / $maxCodCapCents) * 100, 1) : 0.0,
                    'at_limit' => $maxCodCapCents > 0 ? $remainingCents === 0 : $exposureCents > 0,
                    'exceeds_limit' => $exposureCents > $maxCodCapCents,
                ],
            ];
        }

        return [
            'server_now' => $now->toIso8601String(),
            'needs_attention' => [
                'expired_offers' => $expiredOffers,
                'stalled_pickups' => $stalledPickups,
                'paused_emergency_batches' => $pausedBatches,
                'failed_deliveries' => $failedDeliveries,
            ],
            'unassigned_urgent_pool' => [
                'urgent_pool_batches' => $urgentPoolBatches,
                'unassigned_ready_orders' => $unassignedReadyOrders,
            ],
            'live_active_trips' => $activeTrips,
            'online_riders' => $onlineRiders,
        ];
    }

    /**
     * Manually assign an eligible unassigned ready order or an existing urgent-pool/expired/building batch
     * to an eligible online rider.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function assign(User $admin, array $payload, Request $request): array
    {
        $riderId = (int) $payload['rider_id'];
        $batchId = isset($payload['batch_id']) ? (int) $payload['batch_id'] : null;
        $orderId = isset($payload['order_id']) ? (int) $payload['order_id'] : null;
        $reason = isset($payload['reason']) && is_string($payload['reason']) && trim($payload['reason']) !== ''
            ? trim($payload['reason'])
            : 'Manual admin dispatch assignment';

        $tz = (string) config('app.timezone', 'Asia/Manila');
        $now = CarbonImmutable::now($tz);
        $nowStr = $now->toDateTimeString();
        $compSettings = $this->platformSettingsService->getRiderOperationsSettings();

        $txOutcome = DB::transaction(function () use (
            $admin,
            $riderId,
            $batchId,
            $orderId,
            $reason,
            $nowStr,
            $compSettings,
            $request
        ): array {
            // Canonical lock order: riders -> delivery_batches (PK) -> orders ASC -> deliveries ASC
            $rider = $this->lockAndValidateEligibleTargetRider($riderId);
            $vehicleType = (string) ($rider->vehicle_type ?? 'motorcycle');
            $riderAvail = $this->riderService->getAvailabilityState($riderId);
            $riderZoneCityId = (int) ($riderAvail['zone_city_id'] ?? $rider->base_city_id);

            if ($batchId !== null) {
                $batch = DB::table('delivery_batches')
                    ->where('batch_id', $batchId)
                    ->lockForUpdate()
                    ->first();

                if (! $batch) {
                    throw new NotFoundHttpException('Delivery batch not found.');
                }

                if ((string) $batch->batch_status === 'offered' && (string) $batch->dispatch_state === 'offered') {
                    throw new DispatchConflictException(
                        'OFFER_ACTIVE_CONFLICT',
                        'Batch currently has an active automatic rider offer. Wait for expiry or decline before manual assignment.'
                    );
                }

                $isAssignableBatch = (
                    ((string) $batch->batch_status === 'offered' && (string) $batch->dispatch_state === 'urgent_pool' && $batch->rider_id === null)
                    || in_array((string) $batch->batch_status, ['building', 'expired'], true)
                );

                if (! $isAssignableBatch) {
                    throw new DispatchConflictException(
                        'BATCH_NOT_ASSIGNABLE',
                        "Batch #{$batchId} cannot be manually assigned in status '{$batch->batch_status}' / '{$batch->dispatch_state}'."
                    );
                }

                if ((int) $batch->zone_city_id !== $riderZoneCityId) {
                    throw new ConflictHttpException('Rider active zone does not match the batch zone city.');
                }

                $deliveries = DB::table('deliveries')
                    ->where('batch_id', $batchId)
                    ->whereNotIn('delivery_status', ['cancelled', 'failed', 'delivered'])
                    ->orderBy('order_id')
                    ->lockForUpdate()
                    ->get();

                if ($deliveries->isEmpty()) {
                    throw new ConflictHttpException('Batch has no assignable active deliveries.');
                }

                if ($deliveries->count() > $this->routePlannerService->vehicleMaxOrders($vehicleType)) {
                    throw new ConflictHttpException('Batch size exceeds target rider vehicle capacity.');
                }

                $orderIds = $deliveries->pluck('order_id')->map(static fn ($id): int => (int) $id)->sort()->values()->all();
                $orders = DB::table('orders')
                    ->whereIn('order_id', $orderIds)
                    ->orderBy('order_id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('order_id');

                $this->assertOrdersAssignableToRider($orders->all(), $rider);
                $this->assertTotalBatchItemQtyWithinLimit($orderIds);
                ($this->codExposureService ?? app(RiderCodExposureService::class))
                    ->assertWithinCap($riderId, $orderIds, null, $compSettings);

                $restAddresses = $this->loadRestaurantAddresses($orders->pluck('restaurant_id')->unique()->all());
                $dropAddresses = $this->loadAddresses($orders->pluck('delivery_address_id')->filter()->unique()->all());

                $newRouteVersion = (int) $batch->route_version + 1;
                DB::table('delivery_batches')
                    ->where('batch_id', $batchId)
                    ->update([
                        'rider_id' => $riderId,
                        'batch_status' => 'accepted',
                        'dispatch_state' => 'assigned',
                        'route_version' => $newRouteVersion,
                        'offer_expires_at' => null,
                        'accepted_at' => $nowStr,
                        'updated_at' => $nowStr,
                    ]);

                foreach ($deliveries as $deliv) {
                    $ord = $orders->get((int) $deliv->order_id);
                    $rAddr = $restAddresses->get((int) $ord->restaurant_id);
                    $dAddr = $ord->delivery_address_id ? $dropAddresses->get((int) $ord->delivery_address_id) : null;
                    $comp = $this->compensationCalculator->calculate(
                        restaurantLat: $rAddr?->latitude !== null ? (float) $rAddr->latitude : null,
                        restaurantLng: $rAddr?->longitude !== null ? (float) $rAddr->longitude : null,
                        deliveryLat: $dAddr?->latitude !== null ? (float) $dAddr->latitude : null,
                        deliveryLng: $dAddr?->longitude !== null ? (float) $dAddr->longitude : null,
                        settings: $compSettings,
                    );

                    DB::table('deliveries')
                        ->where('delivery_id', (int) $deliv->delivery_id)
                        ->update([
                            'rider_id' => $riderId,
                            'delivery_status' => 'accepted',
                            'rider_compensation' => $comp['compensation'],
                            'assigned_at' => $deliv->assigned_at ?? $nowStr,
                            'accepted_at' => $nowStr,
                            'updated_at' => $nowStr,
                        ]);
                }

                $assignedBatchId = $batchId;
                $assignedOrderIds = $orderIds;
            } else {
                $order = DB::table('orders')
                    ->where('order_id', $orderId)
                    ->lockForUpdate()
                    ->first();

                if (! $order) {
                    throw new NotFoundHttpException('Order not found.');
                }

                $this->assertOrdersAssignableToRider([$order], $rider);
                ($this->codExposureService ?? app(RiderCodExposureService::class))
                    ->assertWithinCap($riderId, [$orderId], null, $compSettings);

                $restAddr = DB::table('restaurants as r')
                    ->join('addresses as a', 'a.address_id', '=', 'r.address_id')
                    ->join('barangays as b', 'b.barangay_id', '=', 'a.barangay_id')
                    ->where('r.restaurant_id', (int) $order->restaurant_id)
                    ->first(['a.latitude', 'a.longitude', 'b.city_id']);

                $orderCityId = $restAddr ? (int) $restAddr->city_id : $riderZoneCityId;
                if ($orderCityId !== $riderZoneCityId) {
                    throw new ConflictHttpException('Rider active zone does not match the restaurant zone city.');
                }

                $existingActiveDelivery = DB::table('deliveries')
                    ->where('order_id', $orderId)
                    ->whereNotIn('delivery_status', ['cancelled', 'failed'])
                    ->lockForUpdate()
                    ->first();

                if ($existingActiveDelivery) {
                    if (
                        (string) $existingActiveDelivery->delivery_status === 'pending_assignment'
                        && $existingActiveDelivery->batch_id === null
                    ) {
                        // Detachable unbatched row -> will be updated into the new batch below
                    } else {
                        throw new DispatchConflictException(
                            'ORDER_ALREADY_ASSIGNED',
                            "Order #{$orderId} is already assigned or in an active offer."
                        );
                    }
                }

                $this->assertTotalBatchItemQtyWithinLimit([$orderId]);

                $dAddr = $order->delivery_address_id
                    ? DB::table('addresses')->where('address_id', (int) $order->delivery_address_id)->first(['latitude', 'longitude'])
                    : null;

                $comp = $this->compensationCalculator->calculate(
                    restaurantLat: $restAddr?->latitude !== null ? (float) $restAddr->latitude : null,
                    restaurantLng: $restAddr?->longitude !== null ? (float) $restAddr->longitude : null,
                    deliveryLat: $dAddr?->latitude !== null ? (float) $dAddr->latitude : null,
                    deliveryLng: $dAddr?->longitude !== null ? (float) $dAddr->longitude : null,
                    settings: $compSettings,
                );

                $assignedBatchId = (int) DB::table('delivery_batches')->insertGetId([
                    'rider_id' => $riderId,
                    'zone_city_id' => $orderCityId,
                    'batch_status' => 'accepted',
                    'dispatch_state' => 'assigned',
                    'dispatch_round' => 1,
                    'route_version' => 1,
                    'current_stop_seq' => 1,
                    'accepted_at' => $nowStr,
                    'created_at' => $nowStr,
                    'updated_at' => $nowStr,
                ]);

                if ($existingActiveDelivery) {
                    DB::table('deliveries')
                        ->where('delivery_id', (int) $existingActiveDelivery->delivery_id)
                        ->update([
                            'batch_id' => $assignedBatchId,
                            'rider_id' => $riderId,
                            'delivery_status' => 'accepted',
                            'pickup_seq' => 1,
                            'dropoff_seq' => 2,
                            'rider_compensation' => $comp['compensation'],
                            'assigned_at' => $existingActiveDelivery->assigned_at ?? $nowStr,
                            'accepted_at' => $nowStr,
                            'updated_at' => $nowStr,
                        ]);
                } else {
                    DB::table('deliveries')->insert([
                        'order_id' => $orderId,
                        'batch_id' => $assignedBatchId,
                        'rider_id' => $riderId,
                        'delivery_status' => 'accepted',
                        'pickup_seq' => 1,
                        'dropoff_seq' => 2,
                        'rider_compensation' => $comp['compensation'],
                        'assigned_at' => $nowStr,
                        'accepted_at' => $nowStr,
                        'created_at' => $nowStr,
                        'updated_at' => $nowStr,
                    ]);
                }

                $assignedOrderIds = [$orderId];
            }

            $this->auditLogService->record(
                actorUserId: (int) $admin->user_id,
                action: 'admin_delivery_assigned',
                entityType: 'delivery_batches',
                entityId: $assignedBatchId,
                oldValues: null,
                newValues: [
                    'batch_id' => $assignedBatchId,
                    'rider_id' => $riderId,
                    'order_ids' => $assignedOrderIds,
                ],
                reason: $reason,
                request: $request,
            );

            $this->notificationService->notifyUser(
                userId: (int) $rider->user_id,
                workspace: 'rider',
                type: 'admin_delivery_assigned',
                title: "New delivery batch #{$assignedBatchId} assigned",
                body: 'An administrator assigned a delivery batch to you. Review your active route.',
                relatedEntityType: 'delivery_batches',
                relatedEntityId: $assignedBatchId,
            );

            return [
                'batch_id' => $assignedBatchId,
                'rider_id' => $riderId,
                'vehicle_type' => $vehicleType,
                'order_ids' => $assignedOrderIds,
            ];
        }, 3);

        $route = $this->routePlannerService->buildRouteForBatch(
            $txOutcome['batch_id'],
            $txOutcome['rider_id'],
            $txOutcome['vehicle_type'],
        );

        return [
            'batch_id' => $txOutcome['batch_id'],
            'rider_id' => $txOutcome['rider_id'],
            'order_ids' => $txOutcome['order_ids'],
            'route' => $route,
        ];
    }

    /**
     * History-preserving admin delivery reassignment via deliveries.active_order_key.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function reassignDelivery(User $admin, int $orderId, array $payload, Request $request): array
    {
        $newRiderId = (int) $payload['rider_id'];
        $reason = trim((string) $payload['reason']);
        $expectedRouteVersion = (int) $payload['expected_route_version'];

        $tz = (string) config('app.timezone', 'Asia/Manila');
        $now = CarbonImmutable::now($tz);
        $nowStr = $now->toDateTimeString();
        $compSettings = $this->platformSettingsService->getRiderOperationsSettings();

        // Pre-read active delivery pointer so we can lock riders in ASC order before delivery_batches (canonical lock order)
        $preDelivery = DB::table('deliveries')
            ->where('order_id', $orderId)
            ->whereNotIn('delivery_status', ['cancelled', 'failed'])
            ->first(['delivery_id', 'batch_id', 'rider_id']);

        $preOldRiderId = $preDelivery && $preDelivery->rider_id !== null ? (int) $preDelivery->rider_id : null;
        $preBatchId = $preDelivery && $preDelivery->batch_id !== null ? (int) $preDelivery->batch_id : null;

        $txOutcome = DB::transaction(function () use (
            $admin,
            $orderId,
            $newRiderId,
            $reason,
            $expectedRouteVersion,
            $preOldRiderId,
            $preBatchId,
            $nowStr,
            $compSettings,
            $request
        ): array {
            // 1. Lock riders in ascending rider_id order
            $riderLockIds = array_values(array_unique(array_filter([$preOldRiderId, $newRiderId])));
            sort($riderLockIds);
            $lockedRiders = DB::table('riders')
                ->whereIn('rider_id', $riderLockIds)
                ->orderBy('rider_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('rider_id');

            $newRider = $this->validateEligibleTargetRiderRow($lockedRiders->get($newRiderId), $newRiderId);
            $newVehicleType = (string) ($newRider->vehicle_type ?? 'motorcycle');
            $newRiderAvail = $this->riderService->getAvailabilityState($newRiderId);
            $newRiderZoneCityId = (int) ($newRiderAvail['zone_city_id'] ?? $newRider->base_city_id);

            // 2. Lock old batch (if pre-read found one)
            $oldBatch = $preBatchId !== null
                ? DB::table('delivery_batches')->where('batch_id', $preBatchId)->lockForUpdate()->first()
                : null;

            // 3. Lock order
            $order = DB::table('orders')->where('order_id', $orderId)->lockForUpdate()->first();
            if (! $order) {
                throw new NotFoundHttpException('Order not found.');
            }
            if (in_array((string) $order->order_status, ['cancelled', 'delivered', 'completed', 'failed'], true)) {
                throw new DispatchConflictException(
                    'ORDER_TERMINAL',
                    "Order #{$orderId} is in terminal status '{$order->order_status}' and cannot be reassigned."
                );
            }

            // 4. Lock active delivery and verify pointer consistency
            $delivery = DB::table('deliveries')
                ->where('order_id', $orderId)
                ->whereNotIn('delivery_status', ['cancelled', 'failed'])
                ->lockForUpdate()
                ->first();

            if (! $delivery) {
                throw new NotFoundHttpException('No active delivery found for this order.');
            }

            $actualBatchId = $delivery->batch_id !== null ? (int) $delivery->batch_id : null;
            $actualOldRiderId = $delivery->rider_id !== null ? (int) $delivery->rider_id : null;

            if ($actualBatchId !== $preBatchId || $actualOldRiderId !== $preOldRiderId) {
                throw new ConflictHttpException('Delivery assignment changed concurrently. Please refresh and retry.');
            }

            if ($actualOldRiderId === $newRiderId) {
                throw new ConflictHttpException('Target rider is already assigned to this delivery.');
            }

            if (in_array((string) $delivery->delivery_status, ['picked_up', 'in_transit'], true)) {
                throw new DispatchConflictException(
                    'PICKED_UP_REASSIGNMENT_UNSUPPORTED',
                    'Deliveries already picked up cannot be reassigned because physical food handoff between riders is unsupported.'
                );
            }

            if ((string) $delivery->delivery_status === 'delivered') {
                throw new DispatchConflictException('DELIVERY_TERMINAL', 'Delivered orders cannot be reassigned.');
            }

            if ($oldBatch) {
                if ((string) $oldBatch->batch_status === 'paused_emergency') {
                    throw new DispatchConflictException(
                        'BATCH_PAUSED_EMERGENCY',
                        'Emergency-paused batches cannot be reassigned until safely resolved.'
                    );
                }
                if (in_array((string) $oldBatch->batch_status, ['completed', 'cancelled', 'expired'], true)) {
                    throw new DispatchConflictException(
                        'BATCH_TERMINAL',
                        "Batch #{$oldBatch->batch_id} is '{$oldBatch->batch_status}' and cannot be reassigned."
                    );
                }
                if ((string) $oldBatch->batch_status === 'offered' && (string) $oldBatch->dispatch_state === 'offered') {
                    throw new DispatchConflictException(
                        'OFFER_ACTIVE_CONFLICT',
                        'Cannot reassign while an active automatic rider offer is pending.'
                    );
                }
                if ((int) $oldBatch->route_version !== $expectedRouteVersion) {
                    throw new RouteVersionChangedException($expectedRouteVersion, (int) $oldBatch->route_version);
                }
            }

            $this->assertOrdersAssignableToRider([$order], $newRider);
            ($this->codExposureService ?? app(RiderCodExposureService::class))
                ->assertWithinCap($newRiderId, [$orderId], $orderId, $compSettings);

            $restAddr = DB::table('restaurants as r')
                ->join('addresses as a', 'a.address_id', '=', 'r.address_id')
                ->join('barangays as b', 'b.barangay_id', '=', 'a.barangay_id')
                ->where('r.restaurant_id', (int) $order->restaurant_id)
                ->first(['a.latitude', 'a.longitude', 'b.city_id']);

            $zoneCityId = $oldBatch ? (int) $oldBatch->zone_city_id : ($restAddr ? (int) $restAddr->city_id : $newRiderZoneCityId);
            if ($zoneCityId !== $newRiderZoneCityId) {
                throw new ConflictHttpException('Target rider active zone does not match the order zone city.');
            }

            // Lock sibling deliveries in old batch to preserve order and avoid races
            if ($oldBatch) {
                DB::table('deliveries')
                    ->where('batch_id', (int) $oldBatch->batch_id)
                    ->orderBy('delivery_id')
                    ->lockForUpdate()
                    ->get(['delivery_id']);
            }

            // Cancel old delivery row (preserves history; active_order_key becomes NULL)
            DB::table('deliveries')
                ->where('delivery_id', (int) $delivery->delivery_id)
                ->update([
                    'delivery_status' => 'cancelled',
                    'failure_reason' => mb_substr("reassigned_by_admin: {$reason}", 0, 255),
                    'updated_at' => $nowStr,
                ]);

            $oldBatchNewVersion = null;
            if ($oldBatch) {
                $this->routeExecutionService->advanceToNextActiveStopOrSyncTerminal((int) $oldBatch->batch_id, true);
                $refreshedOld = DB::table('delivery_batches')
                    ->where('batch_id', (int) $oldBatch->batch_id)
                    ->first(['route_version']);
                $oldBatchNewVersion = $refreshedOld ? (int) $refreshedOld->route_version : ((int) $oldBatch->route_version + 1);

                $this->auditLogService->record(
                    actorUserId: (int) $admin->user_id,
                    action: 'route_version_incremented',
                    entityType: 'delivery_batches',
                    entityId: (int) $oldBatch->batch_id,
                    oldValues: ['route_version' => (int) $oldBatch->route_version],
                    newValues: ['route_version' => $oldBatchNewVersion, 'reassigned_order_id' => $orderId],
                    reason: $reason,
                    request: $request,
                );
            }

            // Create new solo batch & delivery row for new rider
            $dAddr = $order->delivery_address_id
                ? DB::table('addresses')->where('address_id', (int) $order->delivery_address_id)->first(['latitude', 'longitude'])
                : null;
            $comp = $this->compensationCalculator->calculate(
                restaurantLat: $restAddr?->latitude !== null ? (float) $restAddr->latitude : null,
                restaurantLng: $restAddr?->longitude !== null ? (float) $restAddr->longitude : null,
                deliveryLat: $dAddr?->latitude !== null ? (float) $dAddr->latitude : null,
                deliveryLng: $dAddr?->longitude !== null ? (float) $dAddr->longitude : null,
                settings: $compSettings,
            );

            $newBatchId = (int) DB::table('delivery_batches')->insertGetId([
                'rider_id' => $newRiderId,
                'zone_city_id' => $zoneCityId,
                'batch_status' => 'accepted',
                'dispatch_state' => 'assigned',
                'dispatch_round' => 1,
                'route_version' => 1,
                'current_stop_seq' => 1,
                'accepted_at' => $nowStr,
                'created_at' => $nowStr,
                'updated_at' => $nowStr,
            ]);

            $newDeliveryId = (int) DB::table('deliveries')->insertGetId([
                'order_id' => $orderId,
                'batch_id' => $newBatchId,
                'rider_id' => $newRiderId,
                'delivery_status' => 'accepted',
                'pickup_seq' => 1,
                'dropoff_seq' => 2,
                'rider_compensation' => $comp['compensation'],
                'assigned_at' => $nowStr,
                'accepted_at' => $nowStr,
                'created_at' => $nowStr,
                'updated_at' => $nowStr,
            ]);

            $this->auditLogService->record(
                actorUserId: (int) $admin->user_id,
                action: 'admin_delivery_reassigned',
                entityType: 'deliveries',
                entityId: $newDeliveryId,
                oldValues: [
                    'delivery_id' => (int) $delivery->delivery_id,
                    'batch_id' => $actualBatchId,
                    'rider_id' => $actualOldRiderId,
                ],
                newValues: [
                    'delivery_id' => $newDeliveryId,
                    'batch_id' => $newBatchId,
                    'rider_id' => $newRiderId,
                    'order_id' => $orderId,
                ],
                reason: $reason,
                request: $request,
            );

            if ($actualOldRiderId !== null && $lockedRiders->has($actualOldRiderId)) {
                $oldRiderRow = $lockedRiders->get($actualOldRiderId);
                $this->notificationService->notifyUser(
                    userId: (int) $oldRiderRow->user_id,
                    workspace: 'rider',
                    type: 'delivery_reassigned',
                    title: "Order {$order->order_reference} reassigned",
                    body: "Order {$order->order_reference} was reassigned by an administrator.",
                    relatedEntityType: 'order',
                    relatedEntityId: $orderId,
                );
            }

            $this->notificationService->notifyUser(
                userId: (int) $newRider->user_id,
                workspace: 'rider',
                type: 'admin_delivery_assigned',
                title: "Order {$order->order_reference} assigned to you",
                body: "An administrator reassigned order {$order->order_reference} to your active route.",
                relatedEntityType: 'delivery_batches',
                relatedEntityId: $newBatchId,
            );

            return [
                'order_id' => $orderId,
                'old_delivery_id' => (int) $delivery->delivery_id,
                'old_batch_id' => $actualBatchId,
                'old_batch_route_version' => $oldBatchNewVersion,
                'old_rider_id' => $actualOldRiderId,
                'new_delivery_id' => $newDeliveryId,
                'new_batch_id' => $newBatchId,
                'new_rider_id' => $newRiderId,
                'new_vehicle_type' => $newVehicleType,
            ];
        }, 3);

        $newRoute = $this->routePlannerService->buildRouteForBatch(
            $txOutcome['new_batch_id'],
            $txOutcome['new_rider_id'],
            $txOutcome['new_vehicle_type'],
        );

        return [
            'order_id' => $txOutcome['order_id'],
            'old_delivery_id' => $txOutcome['old_delivery_id'],
            'old_batch_id' => $txOutcome['old_batch_id'],
            'old_batch_route_version' => $txOutcome['old_batch_route_version'],
            'old_rider_id' => $txOutcome['old_rider_id'],
            'new_delivery_id' => $txOutcome['new_delivery_id'],
            'new_batch_id' => $txOutcome['new_batch_id'],
            'new_rider_id' => $txOutcome['new_rider_id'],
            'route' => $newRoute,
        ];
    }

    private function lockAndValidateEligibleTargetRider(int $riderId): object
    {
        $rider = DB::table('riders')
            ->where('rider_id', $riderId)
            ->lockForUpdate()
            ->first();

        return $this->validateEligibleTargetRiderRow($rider, $riderId);
    }

    private function validateEligibleTargetRiderRow(?object $rider, int $riderId): object
    {
        if (! $rider) {
            throw new NotFoundHttpException('Target rider not found.');
        }

        if ((string) $rider->rider_status !== 'active') {
            throw new ConflictHttpException('Target rider account is not active.');
        }

        $avail = $this->riderService->getAvailabilityState($riderId);
        if ((string) ($avail['status'] ?? 'offline') !== 'online' || ! (bool) ($avail['is_online'] ?? false)) {
            throw new ConflictHttpException('Target rider is not currently online and available.');
        }

        $hasActiveBatch = DB::table('delivery_batches')
            ->where('rider_id', $riderId)
            ->whereIn('batch_status', ['offered', 'accepted', 'in_progress', 'paused_emergency'])
            ->exists();

        $hasActiveDelivery = DB::table('deliveries')
            ->where('rider_id', $riderId)
            ->whereIn('delivery_status', ['accepted', 'picked_up', 'in_transit'])
            ->exists();

        if ($hasActiveBatch || $hasActiveDelivery) {
            throw new DispatchConflictException(
                'RIDER_BUSY',
                'Target rider already has an active, offered, or emergency-paused delivery batch.'
            );
        }

        return $rider;
    }

    /**
     * @param  array<int, object>  $orders
     */
    private function assertOrdersAssignableToRider(array $orders, object $rider): void
    {
        foreach ($orders as $order) {
            if ((string) $order->order_type !== 'delivery' || (string) $order->order_status !== 'ready') {
                throw new ConflictHttpException("Order #{$order->order_id} is not an eligible ready delivery.");
            }
            if ((int) $order->customer_id === (int) $rider->user_id) {
                throw new ConflictHttpException('Cannot assign an order to the rider who placed it.');
            }
            $isOwnerOrStaff = DB::table('restaurant_owners')
                ->where('restaurant_id', (int) $order->restaurant_id)
                ->where('user_id', (int) $rider->user_id)
                ->exists()
                || DB::table('restaurant_staff')
                    ->where('restaurant_id', (int) $order->restaurant_id)
                    ->where('user_id', (int) $rider->user_id)
                    ->where('staff_status', 'active')
                    ->exists();
            if ($isOwnerOrStaff) {
                throw new ConflictHttpException('Cannot assign an order to a rider who owns or works at that restaurant.');
            }
        }
    }

    /**
     * @param  list<int>  $orderIds
     */
    private function assertTotalBatchItemQtyWithinLimit(array $orderIds): void
    {
        $maxQty = (int) config('salo.dispatch.max_batch_item_qty', 15);
        $totalQty = (int) DB::table('order_items')
            ->whereIn('order_id', $orderIds)
            ->sum('quantity');

        if ($totalQty > $maxQty) {
            throw new ConflictHttpException("Batch item quantity ({$totalQty}) exceeds limit ({$maxQty}).");
        }
    }

    /**
     * @param  array<int, mixed>  $restaurantIds
     * @return \Illuminate\Support\Collection<int|string, object>
     */
    private function loadRestaurantAddresses(array $restaurantIds)
    {
        if ($restaurantIds === []) {
            return collect();
        }

        return DB::table('restaurants as r')
            ->join('addresses as a', 'a.address_id', '=', 'r.address_id')
            ->whereIn('r.restaurant_id', $restaurantIds)
            ->get(['r.restaurant_id', 'a.latitude', 'a.longitude'])
            ->keyBy('restaurant_id');
    }

    /**
     * @param  array<int, mixed>  $addressIds
     * @return \Illuminate\Support\Collection<int|string, object>
     */
    private function loadAddresses(array $addressIds)
    {
        if ($addressIds === []) {
            return collect();
        }

        return DB::table('addresses')
            ->whereIn('address_id', $addressIds)
            ->get(['address_id', 'latitude', 'longitude'])
            ->keyBy('address_id');
    }
}

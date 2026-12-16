<?php

namespace App\Features\Riders\Services;

use App\Features\Notifications\Services\NotificationService;
use App\Features\Orders\Services\DeliveryFeeCalculator;
use App\Features\Orders\Support\OrderTimestampFormatter;
use App\Features\Reviews\Services\PlatformSettingsService;
use App\Features\Riders\Support\RiderScheduleStore;
use App\Features\Riders\Exceptions\DispatchConflictException;
use App\Models\User;
use App\Support\AuditLogService;
use App\Support\WorkspaceAccessResolver;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class DispatchOfferService
{
    public function __construct(
        private readonly WorkspaceAccessResolver $workspaceAccessResolver,
        private readonly BatchBuilderService $batchBuilderService,
        private readonly RoutePlannerService $routePlannerService,
        private readonly RiderService $riderService,
        private readonly RiderCompensationCalculator $compensationCalculator,
        private readonly PlatformSettingsService $platformSettingsService,
        private readonly NotificationService $notificationService,
        private readonly AuditLogService $auditLogService,
        private readonly ?RiderCodExposureService $codExposureService = null,
    ) {}

    public function isAutoBatchEnabled(bool $sharedLock = false): bool
    {
        $query = DB::table('platform_settings')
            ->where('setting_key', 'dispatch.auto_batch_enabled');

        if ($sharedLock) {
            $query->sharedLock();
        }

        $row = $query->first(['setting_value']);
        if ($row !== null) {
            $val = strtolower(trim((string) $row->setting_value));

            return in_array($val, ['1', 'true', 'yes', 'on'], true);
        }

        return (bool) config('salo.dispatch.auto_batch_enabled', false);
    }

    public function offerTimeoutSeconds(): int
    {
        return max(15, (int) config('salo.dispatch.offer_timeout_seconds', 45));
    }

    /**
     * Rider reads their current offer (triggers lazy expiry first).
     *
     * @return array<string, mixed>
     */
    public function getCurrentOfferForRider(User $user, ?CarbonImmutable $now = null): array
    {
        $rider = $this->workspaceAccessResolver->requireActiveRider($user);
        $riderId = (int) $rider->rider_id;
        $tz = (string) config('app.timezone', 'Asia/Manila');
        $currentNow = ($now ?? CarbonImmutable::now($tz))->setTimezone($tz);

        $this->expireOverdueOffers($riderId, $currentNow);

        if (! $this->isAutoBatchEnabled()) {
            return [
                'offer' => null,
                'server_now' => OrderTimestampFormatter::toManilaIso($currentNow),
            ];
        }

        $this->riderService->refreshOnlineTtlIfOnline($riderId);

        $batch = DB::table('delivery_batches as b')
            ->leftJoin('cities as c', 'c.city_id', '=', 'b.zone_city_id')
            ->where('b.rider_id', $riderId)
            ->where('b.batch_status', 'offered')
            ->where('b.dispatch_state', 'offered')
            ->orderByDesc('b.batch_id')
            ->first([
                'b.batch_id',
                'b.rider_id',
                'b.zone_city_id',
                'c.city_name as zone_city_name',
                'b.batch_status',
                'b.dispatch_state',
                'b.dispatch_round',
                'b.route_version',
                'b.current_stop_seq',
                'b.offer_expires_at',
            ]);

        if (! $batch) {
            return [
                'offer' => null,
                'server_now' => OrderTimestampFormatter::toManilaIso($currentNow),
            ];
        }

        $offerPayload = $this->assembleBatchOfferSummary($batch, (string) ($rider->vehicle_type ?? 'motorcycle'));

        return [
            'offer' => $offerPayload,
            'server_now' => OrderTimestampFormatter::toManilaIso($currentNow),
        ];
    }

    /**
     * Build eligible candidate batches (if auto_batch_enabled) and offer each to its best rider.
     *
     * @return array{built: int, offered: int, urgent_pool: int, exhausted: int}
     */
    public function dispatchPendingBatches(?int $zoneCityId = null, ?CarbonImmutable $now = null): array
    {
        if (! $this->isAutoBatchEnabled()) {
            return ['built' => 0, 'offered' => 0, 'urgent_pool' => 0, 'exhausted' => 0];
        }

        $tz = (string) config('app.timezone', 'Asia/Manila');
        $currentNow = ($now ?? CarbonImmutable::now($tz))->setTimezone($tz);

        $built = $this->batchBuilderService->buildCandidateBatches($zoneCityId, 'motorcycle', $currentNow);
        $query = DB::table('delivery_batches')
            ->where('dispatch_state', 'building')
            ->whereIn('batch_status', ['building', 'offered'])
            ->whereNull('rider_id')
            ->orderBy('batch_id');

        if ($zoneCityId !== null) {
            $query->where('zone_city_id', $zoneCityId);
        }

        $buildingIds = $query->pluck('batch_id')->map(static fn ($id): int => (int) $id)->all();
        $offeredCount = 0;
        $urgentCount = 0;
        $exhaustedCount = 0;

        foreach ($buildingIds as $batchId) {
            $outcome = $this->escalateReleasedBatch($batchId, $currentNow);
            if ($outcome === 'offered') {
                $offeredCount++;
            } elseif ($outcome === 'urgent_pool') {
                $urgentCount++;
            } elseif ($outcome === 'exhausted') {
                $exhaustedCount++;
            }
        }

        return [
            'built' => count($built),
            'offered' => $offeredCount,
            'urgent_pool' => $urgentCount,
            'exhausted' => $exhaustedCount,
        ];
    }

    /**
     * Find and deterministically rank eligible riders for a batch.
     *
     * @param  list<object>  $orderRows
     * @return list<array<string, mixed>>
     */
    public function findEligibleRiderCandidates(object $batch, array $orderRows, ?CarbonImmutable $now = null): array
    {
        if ($orderRows === []) {
            return [];
        }

        $tz = (string) config('app.timezone', 'Asia/Manila');
        $currentNow = ($now ?? CarbonImmutable::now($tz))->setTimezone($tz);
        $batchId = (int) $batch->batch_id;
        $round = (int) ($batch->dispatch_round ?? 1);
        $zoneCityId = (int) $batch->zone_city_id;
        $orderCount = count($orderRows);

        $orderIds = array_map(static fn (object $o): int => (int) $o->order_id, $orderRows);
        $customerIds = array_unique(array_map(static fn (object $o): int => (int) $o->customer_id, $orderRows));
        $restaurantIds = array_unique(array_map(static fn (object $o): int => (int) $o->restaurant_id, $orderRows));

        $firstPickupOrder = $this->resolveFirstPickupOrder($orderRows);
        $firstPickupLat = $firstPickupOrder?->pickup_lat !== null ? (float) $firstPickupOrder->pickup_lat : null;
        $firstPickupLng = $firstPickupOrder?->pickup_lng !== null ? (float) $firstPickupOrder->pickup_lng : null;

        $riderOps = $this->platformSettingsService->getRiderOperationsSettings();
        $enforceSchedule = $riderOps['enforce_rider_schedule'] ?? false;
        $codExposure = $this->codExposureService ?? app(RiderCodExposureService::class);
        $proposedCodCents = $codExposure->calculateOrdersCodCents($orderIds);
        $maxCodCapCents = $codExposure->getMaxCodCashOnHandCents($riderOps);
        $freshnessSeconds = (int) config('salo.routing.gps_freshness_seconds', 120);
        $skewSeconds = (int) config('salo.routing.gps_max_future_skew_seconds', 60);
        $walkingMaxKm = (float) config('salo.dispatch.walking_max_trip_km', 1.5);

        $riders = DB::table('riders as r')
            ->join('users as u', 'u.user_id', '=', 'r.user_id')
            ->whereIn('r.rider_status', ['approved', 'active'])
            ->where('u.account_status', 'active')
            ->select([
                'r.rider_id',
                'r.user_id',
                'r.vehicle_type',
            ])
            ->get();

        if ($riders->isEmpty()) {
            return [];
        }

        $scheduleMap = RiderScheduleStore::loadForRiders(
            $riders->pluck('rider_id')->map(static fn ($id): int => (int) $id)->all()
        );
        foreach ($riders as $r) {
            $sched = $scheduleMap[(int) $r->rider_id] ?? ['available_days' => [], 'preferred_shifts' => []];
            $r->available_days = $sched['available_days'];
            $r->preferred_shifts = $sched['preferred_shifts'];
        }

        $attemptedRiderIds = DB::table('batch_offer_attempts')
            ->where('batch_id', $batchId)
            ->where('dispatch_round', $round)
            ->pluck('rider_id')
            ->map(static fn ($id): int => (int) $id)
            ->flip()
            ->all();

        $declinedRiderIds = DB::table('rider_delivery_declines')
            ->whereIn('order_id', $orderIds)
            ->pluck('rider_id')
            ->map(static fn ($id): int => (int) $id)
            ->flip()
            ->all();

        $busyBatchRiderIds = DB::table('delivery_batches')
            ->whereNotNull('rider_id')
            ->whereIn('batch_status', ['offered', 'accepted', 'in_progress', 'paused_emergency'])
            ->pluck('rider_id')
            ->map(static fn ($id): int => (int) $id)
            ->flip()
            ->all();

        $busyDeliveryRiderIds = DB::table('deliveries')
            ->whereNotNull('rider_id')
            ->whereIn('delivery_status', ['accepted', 'picked_up', 'in_transit'])
            ->pluck('rider_id')
            ->map(static fn ($id): int => (int) $id)
            ->flip()
            ->all();

        $ownerUserIds = DB::table('restaurant_owners')
            ->whereIn('restaurant_id', $restaurantIds)
            ->pluck('user_id')
            ->map(static fn ($id): int => (int) $id)
            ->flip()
            ->all();

        $staffUserIds = DB::table('restaurant_staff')
            ->whereIn('restaurant_id', $restaurantIds)
            ->where('staff_status', 'active')
            ->pluck('user_id')
            ->map(static fn ($id): int => (int) $id)
            ->flip()
            ->all();

        $candidates = [];

        foreach ($riders as $rider) {
            $riderId = (int) $rider->rider_id;
            $userId = (int) $rider->user_id;
            $vehicleType = (string) ($rider->vehicle_type ?? 'motorcycle');

            if (isset($attemptedRiderIds[$riderId]) || isset($declinedRiderIds[$riderId])) {
                continue;
            }
            if (isset($busyBatchRiderIds[$riderId]) || isset($busyDeliveryRiderIds[$riderId])) {
                continue;
            }
            if (in_array($userId, $customerIds, true)) {
                continue;
            }
            if (isset($ownerUserIds[$userId]) || isset($staffUserIds[$userId])) {
                continue;
            }

            $availability = $this->riderService->getAvailabilityState($riderId);
            if (($availability['status'] ?? 'offline') !== 'online') {
                continue;
            }
            if ((int) ($availability['zone_city_id'] ?? 0) !== $zoneCityId) {
                continue;
            }

            if ($orderCount > $this->routePlannerService->vehicleMaxOrders($vehicleType)) {
                continue;
            }

            if ($proposedCodCents > 0) {
                $currentExposureCents = $codExposure->calculateRiderExposureCents($riderId);
                if (($currentExposureCents + $proposedCodCents) > $maxCodCapCents) {
                    continue;
                }
            }

            $matchesSchedule = $this->riderService->isRiderOnApprovedSchedule($rider, $currentNow);
            if ($enforceSchedule && ! $matchesSchedule) {
                continue;
            }

            $gps = DB::table('rider_locations')
                ->where('rider_id', $riderId)
                ->orderByDesc('recorded_at')
                ->orderByDesc('rider_location_id')
                ->first(['latitude', 'longitude', 'recorded_at']);

            if (! $gps || $gps->recorded_at === null) {
                continue;
            }

            $recordedAt = CarbonImmutable::parse((string) $gps->recorded_at, $tz);
            if ($recordedAt->greaterThan($currentNow->addSeconds($skewSeconds))) {
                continue;
            }
            $clampedAt = $recordedAt->greaterThan($currentNow) ? $currentNow : $recordedAt;
            $ageSeconds = (int) $clampedAt->diffInSeconds($currentNow);
            if ($ageSeconds > $freshnessSeconds) {
                continue;
            }

            $dPickup1Km = 0.0;
            if ($firstPickupLat !== null && $firstPickupLng !== null) {
                $dPickup1Km = DeliveryFeeCalculator::haversineMeters(
                    (float) $gps->latitude,
                    (float) $gps->longitude,
                    $firstPickupLat,
                    $firstPickupLng,
                ) / 1000.0;
            }

            if ($vehicleType === 'walking') {
                $totalDistKm = $this->estimateBatchRoadDistanceKm($orderRows, (float) $gps->latitude, (float) $gps->longitude);
                if ($totalDistKm > $walkingMaxKm) {
                    continue;
                }
            }

            $idleMinutes = $this->computeRiderIdleMinutes($riderId, $currentNow);
            $score = $this->routePlannerService->scoreRiderCandidate([
                'd_pickup1_km' => $dPickup1Km,
                'idle_minutes' => $idleMinutes,
                'gps_age_seconds' => $ageSeconds,
                'matches_schedule' => $matchesSchedule,
            ]);

            $candidates[] = [
                'rider_id' => $riderId,
                'user_id' => $userId,
                'vehicle_type' => $vehicleType,
                'score' => $score,
                'd_pickup1_km' => $dPickup1Km,
                'idle_minutes' => $idleMinutes,
                'gps_age_seconds' => $ageSeconds,
                'matches_schedule' => $matchesSchedule,
            ];
        }

        usort($candidates, static function (array $a, array $b): int {
            if ($a['score'] !== $b['score']) {
                return $b['score'] <=> $a['score'];
            }
            if ($a['d_pickup1_km'] !== $b['d_pickup1_km']) {
                return $a['d_pickup1_km'] <=> $b['d_pickup1_km'];
            }
            if ($a['idle_minutes'] !== $b['idle_minutes']) {
                return $b['idle_minutes'] <=> $a['idle_minutes'];
            }

            return $a['rider_id'] <=> $b['rider_id'];
        });

        return $candidates;
    }

    /**
     * Atomically offer a building batch to one rider (locks riders -> delivery_batches -> orders ASC -> deliveries ASC).
     *
     * @return array<string, mixed>|null
     */
    public function offerToRider(int $batchId, int $riderId, ?CarbonImmutable $now = null, ?Request $request = null): ?array
    {
        if (! $this->isAutoBatchEnabled()) {
            return null;
        }

        $tz = (string) config('app.timezone', 'Asia/Manila');
        $currentNow = ($now ?? CarbonImmutable::now($tz))->setTimezone($tz);
        $expiresAt = $currentNow->addSeconds($this->offerTimeoutSeconds());

        try {
            return DB::transaction(function () use ($batchId, $riderId, $currentNow, $expiresAt, $request): ?array {
                // 1. Lock rider first
                $rider = DB::table('riders')
                    ->where('rider_id', $riderId)
                    ->lockForUpdate()
                    ->first();

                if (! $rider || ! in_array((string) $rider->rider_status, ['approved', 'active'], true)) {
                    return null;
                }

                // 2. Lock delivery_batches second
                $batch = DB::table('delivery_batches')
                    ->where('batch_id', $batchId)
                    ->lockForUpdate()
                    ->first();

                if (
                    ! $batch
                    || $batch->dispatch_state !== 'building'
                    || ! in_array((string) $batch->batch_status, ['building', 'offered'], true)
                    || $batch->rider_id !== null
                ) {
                    return null;
                }

                // 3. Revalidate rider availability and conflicting assignments under lock
                $availability = $this->riderService->getAvailabilityState($riderId);
                if (($availability['status'] ?? 'offline') !== 'online' || (int) ($availability['zone_city_id'] ?? 0) !== (int) $batch->zone_city_id) {
                    return null;
                }

                $hasConflictingBatch = DB::table('delivery_batches')
                    ->where('rider_id', $riderId)
                    ->whereIn('batch_status', ['offered', 'accepted', 'in_progress', 'paused_emergency'])
                    ->exists();
                $hasLegacyDelivery = DB::table('deliveries')
                    ->where('rider_id', $riderId)
                    ->whereIn('delivery_status', ['accepted', 'picked_up', 'in_transit'])
                    ->exists();
                if ($hasConflictingBatch || $hasLegacyDelivery) {
                    return null;
                }

                $round = (int) $batch->dispatch_round;
                $alreadyAttempted = DB::table('batch_offer_attempts')
                    ->where('batch_id', $batchId)
                    ->where('dispatch_round', $round)
                    ->where('rider_id', $riderId)
                    ->exists();
                if ($alreadyAttempted) {
                    return null;
                }

                // 4. Lock orders ASC then deliveries ASC
                $deliveries = DB::table('deliveries')
                    ->where('batch_id', $batchId)
                    ->whereNotIn('delivery_status', ['cancelled', 'failed', 'delivered'])
                    ->orderBy('order_id')
                    ->lockForUpdate()
                    ->get(['delivery_id', 'order_id', 'delivery_status']);

                if ($deliveries->isEmpty()) {
                    return null;
                }

                $orderIds = $deliveries->pluck('order_id')->map(static fn ($id): int => (int) $id)->sort()->values()->all();
                $orders = DB::table('orders')
                    ->whereIn('order_id', $orderIds)
                    ->orderBy('order_id')
                    ->lockForUpdate()
                    ->get(['order_id', 'order_type', 'order_status', 'customer_id', 'restaurant_id']);

                if ($orders->count() !== count($orderIds)) {
                    return null;
                }

                foreach ($orders as $order) {
                    if ($order->order_type !== 'delivery' || $order->order_status !== 'ready') {
                        return null;
                    }
                    if ((int) $order->customer_id === (int) $rider->user_id) {
                        return null;
                    }
                }

                $deliveryIds = $deliveries->pluck('delivery_id')->map(static fn ($id): int => (int) $id)->sort()->values()->all();
                DB::table('deliveries')
                    ->whereIn('delivery_id', $deliveryIds)
                    ->orderBy('delivery_id')
                    ->lockForUpdate()
                    ->get(['delivery_id']);

                $nowStr = $currentNow->toDateTimeString();
                $expiresStr = $expiresAt->toDateTimeString();

                DB::table('delivery_batches')
                    ->where('batch_id', $batchId)
                    ->update([
                        'rider_id' => $riderId,
                        'batch_status' => 'offered',
                        'dispatch_state' => 'offered',
                        'offer_expires_at' => $expiresStr,
                        'updated_at' => $nowStr,
                    ]);

                DB::table('batch_offer_attempts')->insert([
                    'batch_id' => $batchId,
                    'dispatch_round' => $round,
                    'rider_id' => $riderId,
                    'attempt_status' => 'offered',
                    'offered_at' => $nowStr,
                    'expires_at' => $expiresStr,
                    'responded_at' => null,
                    'created_at' => $nowStr,
                    'updated_at' => $nowStr,
                ]);

                DB::table('deliveries')
                    ->whereIn('delivery_id', $deliveryIds)
                    ->update([
                        'delivery_status' => 'offered',
                        'updated_at' => $nowStr,
                    ]);

                $this->auditLogService->record(
                    actorUserId: (int) $rider->user_id,
                    action: 'rider_batch_offer_created',
                    entityType: 'delivery_batches',
                    entityId: $batchId,
                    oldValues: ['dispatch_state' => $batch->dispatch_state, 'rider_id' => null],
                    newValues: [
                        'dispatch_state' => 'offered',
                        'dispatch_round' => $round,
                        'rider_id' => $riderId,
                        'offer_expires_at' => OrderTimestampFormatter::toManilaIso($expiresAt),
                        'order_ids' => $orderIds,
                    ],
                    request: $request,
                );

                return [
                    'batch_id' => $batchId,
                    'rider_id' => $riderId,
                    'dispatch_round' => $round,
                    'offer_expires_at' => OrderTimestampFormatter::toManilaIso($expiresAt),
                ];
            });
        } catch (QueryException $e) {
            if ($this->isActiveRiderDuplicateKeyException($e) || $this->isDuplicateAttemptKeyException($e)) {
                return null;
            }
            throw $e;
        }
    }

    /**
     * Atomically accept an offered or urgent-pool batch.
     *
     * @return array<string, mixed>
     */
    public function acceptBatch(User $user, int $batchId, Request $request, ?CarbonImmutable $now = null): array
    {
        $rider = $this->workspaceAccessResolver->requireActiveRider($user);
        $riderId = (int) $rider->rider_id;
        $vehicleType = (string) ($rider->vehicle_type ?? 'motorcycle');
        $tz = (string) config('app.timezone', 'Asia/Manila');
        $currentNow = ($now ?? CarbonImmutable::now($tz))->setTimezone($tz);

        $preCheck = DB::table('delivery_batches')
            ->where('batch_id', $batchId)
            ->first(['batch_status', 'dispatch_state', 'rider_id', 'offer_expires_at']);
        if (
            $preCheck
            && $preCheck->batch_status === 'offered'
            && $preCheck->dispatch_state === 'offered'
            && (int) $preCheck->rider_id === $riderId
            && $preCheck->offer_expires_at !== null
            && CarbonImmutable::parse((string) $preCheck->offer_expires_at, $tz)->lessThanOrEqualTo($currentNow)
        ) {
            $this->expireOverdueOffers($riderId, $currentNow);
            throw new DispatchConflictException('OFFER_EXPIRED', 'This batch offer has expired.');
        }

        $this->expireOverdueOffers(null, $currentNow);

        $compSettings = $this->platformSettingsService->getRiderOperationsSettings();
        $enforceSchedule = (bool) ($compSettings['enforce_rider_schedule'] ?? false);

        try {
            $result = DB::transaction(function () use ($user, $rider, $riderId, $vehicleType, $batchId, $currentNow, $compSettings, $enforceSchedule, $request): array {
                // 1. Lock rider row first
                DB::table('riders')
                    ->where('rider_id', $riderId)
                    ->lockForUpdate()
                    ->first();

                // 2. Lock batch second
                $batch = DB::table('delivery_batches')
                    ->where('batch_id', $batchId)
                    ->lockForUpdate()
                    ->first();

                if (! $batch) {
                    throw new NotFoundHttpException('Batch not found.');
                }

                // 3. Serialize with platform_settings toggle (sharedLock never deadlocks with Tx 0)
                if (! $this->isAutoBatchEnabled(sharedLock: true)) {
                    throw new DispatchConflictException('AUTO_BATCH_DISABLED', 'Automatic batching is currently disabled.');
                }

                // 4. Validate batch offer/urgent state
                if ($batch->batch_status !== 'offered') {
                    throw new DispatchConflictException('OFFER_UNAVAILABLE', 'This batch offer is no longer available.');
                }

                $isUrgentClaim = $batch->dispatch_state === 'urgent_pool' && $batch->rider_id === null;
                $isDirectOffer = $batch->dispatch_state === 'offered' && (int) $batch->rider_id === $riderId;

                if (! $isUrgentClaim && ! $isDirectOffer) {
                    throw new DispatchConflictException('OFFER_UNAVAILABLE', 'This batch offer is assigned to another rider.');
                }

                if ($isDirectOffer && $batch->offer_expires_at !== null) {
                    $expiresAt = CarbonImmutable::parse((string) $batch->offer_expires_at, (string) config('app.timezone', 'Asia/Manila'));
                    if ($expiresAt->lessThanOrEqualTo($currentNow)) {
                        throw new DispatchConflictException('OFFER_EXPIRED', 'This batch offer has expired.');
                    }
                }

                // 5. Revalidate rider online, zone, GPS freshness, schedule, and conflicting assignments
                $availability = $this->riderService->getAvailabilityState($riderId);
                if (($availability['status'] ?? 'offline') !== 'online') {
                    abort(403, 'Forbidden: go online before accepting a batch.');
                }
                if ((int) ($availability['zone_city_id'] ?? 0) !== (int) $batch->zone_city_id) {
                    throw new ConflictHttpException('Batch does not belong to your active zone.');
                }
                if ($enforceSchedule && ! $this->riderService->isRiderOnApprovedSchedule($rider, $currentNow)) {
                    abort(403, 'Forbidden: you are outside your approved schedule.');
                }

                $this->assertFreshRiderGps($riderId, $currentNow);

                $hasConflictingBatch = DB::table('delivery_batches')
                    ->where('rider_id', $riderId)
                    ->where('batch_id', '!=', $batchId)
                    ->whereIn('batch_status', ['offered', 'accepted', 'in_progress', 'paused_emergency'])
                    ->exists();
                $hasLegacyDelivery = DB::table('deliveries')
                    ->where('rider_id', $riderId)
                    ->whereIn('delivery_status', ['accepted', 'picked_up', 'in_transit'])
                    ->exists();
                if ($hasConflictingBatch || $hasLegacyDelivery) {
                    throw new ConflictHttpException('You already have an unfinished or offered delivery.');
                }

                // 6. Lock orders ASC then deliveries ASC
                $deliveries = DB::table('deliveries')
                    ->where('batch_id', $batchId)
                    ->whereNotIn('delivery_status', ['cancelled', 'failed', 'delivered'])
                    ->orderBy('order_id')
                    ->lockForUpdate()
                    ->get();

                if ($deliveries->isEmpty()) {
                    throw new ConflictHttpException('This batch has no active orders.');
                }

                if ($deliveries->count() > $this->routePlannerService->vehicleMaxOrders($vehicleType)) {
                    throw new ConflictHttpException('Batch size exceeds your vehicle capacity.');
                }

                $orderIds = $deliveries->pluck('order_id')->map(static fn ($id): int => (int) $id)->sort()->values()->all();
                $orders = DB::table('orders')
                    ->whereIn('order_id', $orderIds)
                    ->orderBy('order_id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('order_id');

                if ($orders->count() !== count($orderIds)) {
                    throw new ConflictHttpException('One or more batch orders are no longer available.');
                }

                foreach ($orderIds as $oid) {
                    $order = $orders->get($oid);
                    if (! $order || $order->order_type !== 'delivery' || $order->order_status !== 'ready') {
                        throw new ConflictHttpException('One or more orders in this batch are no longer ready.');
                    }
                    if ((int) $order->customer_id === (int) $user->user_id) {
                        abort(403, 'Forbidden: riders cannot accept their own orders.');
                    }
                    $isOwnerOrStaff = DB::table('restaurant_owners')
                        ->where('restaurant_id', $order->restaurant_id)
                        ->where('user_id', $user->user_id)
                        ->exists()
                        || DB::table('restaurant_staff')
                            ->where('restaurant_id', $order->restaurant_id)
                            ->where('user_id', $user->user_id)
                            ->where('staff_status', 'active')
                            ->exists();
                    if ($isOwnerOrStaff) {
                        abort(403, 'Forbidden: riders cannot accept deliveries from a restaurant they own or work at.');
                    }
                }

                ($this->codExposureService ?? app(RiderCodExposureService::class))
                    ->assertWithinCap($riderId, $orderIds, null, $compSettings);

                $deliveryIds = $deliveries->pluck('delivery_id')->map(static fn ($id): int => (int) $id)->sort()->values()->all();
                DB::table('deliveries')
                    ->whereIn('delivery_id', $deliveryIds)
                    ->orderBy('delivery_id')
                    ->lockForUpdate()
                    ->get(['delivery_id']);

                $restaurantIds = $orders->pluck('restaurant_id')->unique()->values()->all();
                $restAddresses = DB::table('restaurants as r')
                    ->leftJoin('addresses as a', 'a.address_id', '=', 'r.address_id')
                    ->whereIn('r.restaurant_id', $restaurantIds)
                    ->get(['r.restaurant_id', 'a.latitude', 'a.longitude'])
                    ->keyBy('restaurant_id');

                $nowStr = $currentNow->toDateTimeString();
                $round = (int) $batch->dispatch_round;

                DB::table('delivery_batches')
                    ->where('batch_id', $batchId)
                    ->update([
                        'rider_id' => $riderId,
                        'batch_status' => 'accepted',
                        'dispatch_state' => 'assigned',
                        'offer_expires_at' => null,
                        'accepted_at' => $nowStr,
                        'updated_at' => $nowStr,
                    ]);

                foreach ($deliveries as $deliv) {
                    $ord = $orders->get((int) $deliv->order_id);
                    $rAddr = $restAddresses->get((int) $ord->restaurant_id);
                    $comp = $this->compensationCalculator->calculate(
                        restaurantLat: $rAddr?->latitude !== null ? (float) $rAddr->latitude : null,
                        restaurantLng: $rAddr?->longitude !== null ? (float) $rAddr->longitude : null,
                        deliveryLat: $ord->delivery_latitude !== null ? (float) $ord->delivery_latitude : null,
                        deliveryLng: $ord->delivery_longitude !== null ? (float) $ord->delivery_longitude : null,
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

                if ($isUrgentClaim) {
                    DB::table('batch_offer_attempts')->updateOrInsert(
                        [
                            'batch_id' => $batchId,
                            'dispatch_round' => $round,
                            'rider_id' => $riderId,
                        ],
                        [
                            'attempt_status' => 'urgent_claimed',
                            'offered_at' => $nowStr,
                            'expires_at' => null,
                            'responded_at' => $nowStr,
                            'updated_at' => $nowStr,
                        ]
                    );
                } else {
                    DB::table('batch_offer_attempts')
                        ->where('batch_id', $batchId)
                        ->where('dispatch_round', $round)
                        ->where('rider_id', $riderId)
                        ->update([
                            'attempt_status' => 'accepted',
                            'responded_at' => $nowStr,
                            'updated_at' => $nowStr,
                        ]);
                }

                $this->auditLogService->record(
                    actorUserId: (int) $user->user_id,
                    action: $isUrgentClaim ? 'rider_urgent_batch_claimed' : 'rider_batch_accepted',
                    entityType: 'delivery_batches',
                    entityId: $batchId,
                    oldValues: ['dispatch_state' => $batch->dispatch_state, 'batch_status' => $batch->batch_status],
                    newValues: [
                        'dispatch_state' => 'assigned',
                        'batch_status' => 'accepted',
                        'rider_id' => $riderId,
                        'order_ids' => $orderIds,
                    ],
                    request: $request,
                );

                return [
                    'batch_id' => $batchId,
                    'rider_id' => $riderId,
                    'vehicle_type' => $vehicleType,
                    'order_ids' => $orderIds,
                    'urgent_claimed' => $isUrgentClaim,
                ];
            });
        } catch (QueryException $e) {
            if ($this->isActiveRiderDuplicateKeyException($e)) {
                throw new ConflictHttpException('You already have an unfinished or offered delivery.');
            }
            throw $e;
        }

        return [
            'batch_id' => $result['batch_id'],
            'urgent_claimed' => $result['urgent_claimed'],
            'route' => $this->routePlannerService->buildRouteForBatch($result['batch_id'], $result['rider_id'], $result['vehicle_type']),
        ];
    }

    /**
     * Rider declines an offered batch: Tx 1 releases, Tx 2 escalates to next candidate or urgent pool.
     *
     * @return array<string, mixed>
     */
    public function declineBatch(User $user, int $batchId, Request $request, ?string $reason = null, ?CarbonImmutable $now = null): array
    {
        $rider = $this->workspaceAccessResolver->requireActiveRider($user);
        $riderId = (int) $rider->rider_id;
        $tz = (string) config('app.timezone', 'Asia/Manila');
        $currentNow = ($now ?? CarbonImmutable::now($tz))->setTimezone($tz);

        $released = DB::transaction(function () use ($user, $riderId, $batchId, $reason, $currentNow, $request): bool {
            $batch = DB::table('delivery_batches')
                ->where('batch_id', $batchId)
                ->lockForUpdate()
                ->first();

            if (! $batch) {
                throw new NotFoundHttpException('Batch not found.');
            }

            if ($batch->batch_status !== 'offered' || $batch->dispatch_state !== 'offered' || (int) $batch->rider_id !== $riderId) {
                throw new DispatchConflictException('OFFER_UNAVAILABLE', 'You do not have an active offer for this batch.');
            }

            $deliveries = DB::table('deliveries')
                ->where('batch_id', $batchId)
                ->whereNotIn('delivery_status', ['cancelled', 'failed', 'delivered'])
                ->orderBy('order_id')
                ->lockForUpdate()
                ->get(['delivery_id', 'order_id']);

            $nowStr = $currentNow->toDateTimeString();
            $round = (int) $batch->dispatch_round;

            DB::table('batch_offer_attempts')
                ->where('batch_id', $batchId)
                ->where('dispatch_round', $round)
                ->where('rider_id', $riderId)
                ->update([
                    'attempt_status' => 'declined',
                    'responded_at' => $nowStr,
                    'updated_at' => $nowStr,
                ]);

            DB::table('delivery_batches')
                ->where('batch_id', $batchId)
                ->update([
                    'rider_id' => null,
                    'dispatch_state' => 'building',
                    'offer_expires_at' => null,
                    'updated_at' => $nowStr,
                ]);

            if ($deliveries->isNotEmpty()) {
                $deliveryIds = $deliveries->pluck('delivery_id')->map(static fn ($id): int => (int) $id)->all();
                DB::table('deliveries')
                    ->whereIn('delivery_id', $deliveryIds)
                    ->update([
                        'delivery_status' => 'pending_assignment',
                        'updated_at' => $nowStr,
                    ]);
            }

            $this->auditLogService->record(
                actorUserId: (int) $user->user_id,
                action: 'rider_batch_offer_declined',
                entityType: 'delivery_batches',
                entityId: $batchId,
                oldValues: ['dispatch_state' => 'offered', 'rider_id' => $riderId],
                newValues: ['dispatch_state' => 'building', 'rider_id' => null, 'reason' => $reason],
                request: $request,
            );

            return true;
        });

        $escalation = $released ? $this->escalateReleasedBatch($batchId, $currentNow, $request) : 'noop';

        return [
            'batch_id' => $batchId,
            'declined' => true,
            'escalation' => $escalation,
        ];
    }

    /**
     * Lazy expiry & backup sweep helper: Tx 1 releases overdue offers, Tx 2 escalates each.
     */
    public function expireOverdueOffers(?int $riderId = null, ?CarbonImmutable $now = null): int
    {
        $tz = (string) config('app.timezone', 'Asia/Manila');
        $currentNow = ($now ?? CarbonImmutable::now($tz))->setTimezone($tz);
        $nowStr = $currentNow->toDateTimeString();

        $query = DB::table('delivery_batches')
            ->where('batch_status', 'offered')
            ->where('dispatch_state', 'offered')
            ->whereNotNull('offer_expires_at')
            ->where('offer_expires_at', '<=', $nowStr)
            ->orderBy('batch_id');

        if ($riderId !== null) {
            $query->where('rider_id', $riderId);
        }

        $overdueIds = $query->pluck('batch_id')->map(static fn ($id): int => (int) $id)->all();
        $expiredCount = 0;

        foreach ($overdueIds as $batchId) {
            $wasExpired = DB::transaction(function () use ($batchId, $nowStr): bool {
                $batch = DB::table('delivery_batches')
                    ->where('batch_id', $batchId)
                    ->lockForUpdate()
                    ->first();

                if (
                    ! $batch
                    || $batch->batch_status !== 'offered'
                    || $batch->dispatch_state !== 'offered'
                    || $batch->offer_expires_at === null
                    || CarbonImmutable::parse((string) $batch->offer_expires_at, (string) config('app.timezone', 'Asia/Manila'))
                        ->greaterThan(CarbonImmutable::parse($nowStr, (string) config('app.timezone', 'Asia/Manila')))
                ) {
                    return false;
                }

                $deliveries = DB::table('deliveries')
                    ->where('batch_id', $batchId)
                    ->whereNotIn('delivery_status', ['cancelled', 'failed', 'delivered'])
                    ->orderBy('order_id')
                    ->lockForUpdate()
                    ->get(['delivery_id']);

                $round = (int) $batch->dispatch_round;
                $oldRiderId = (int) $batch->rider_id;

                DB::table('batch_offer_attempts')
                    ->where('batch_id', $batchId)
                    ->where('dispatch_round', $round)
                    ->where('rider_id', $oldRiderId)
                    ->where('attempt_status', 'offered')
                    ->update([
                        'attempt_status' => 'expired',
                        'responded_at' => $nowStr,
                        'updated_at' => $nowStr,
                    ]);

                DB::table('delivery_batches')
                    ->where('batch_id', $batchId)
                    ->update([
                        'rider_id' => null,
                        'dispatch_state' => 'building',
                        'offer_expires_at' => null,
                        'updated_at' => $nowStr,
                    ]);

                if ($deliveries->isNotEmpty()) {
                    $deliveryIds = $deliveries->pluck('delivery_id')->map(static fn ($id): int => (int) $id)->all();
                    DB::table('deliveries')
                        ->whereIn('delivery_id', $deliveryIds)
                        ->update([
                            'delivery_status' => 'pending_assignment',
                            'updated_at' => $nowStr,
                        ]);
                }

                $this->auditLogService->record(
                    actorUserId: null,
                    action: 'rider_batch_offer_expired',
                    entityType: 'delivery_batches',
                    entityId: $batchId,
                    oldValues: ['dispatch_state' => 'offered', 'rider_id' => $oldRiderId],
                    newValues: ['dispatch_state' => 'building', 'rider_id' => null, 'dispatch_round' => $round],
                );

                return true;
            });

            if ($wasExpired) {
                $expiredCount++;
                $this->escalateReleasedBatch($batchId, $currentNow);
            }
        }

        return $expiredCount;
    }

    /**
     * Tx 2 — Select next eligible rider and offer, or move to urgent_pool / exhausted fallback.
     */
    public function escalateReleasedBatch(int $batchId, ?CarbonImmutable $now = null, ?Request $request = null): string
    {
        if (! $this->isAutoBatchEnabled()) {
            return 'auto_batch_disabled';
        }

        $tz = (string) config('app.timezone', 'Asia/Manila');
        $currentNow = ($now ?? CarbonImmutable::now($tz))->setTimezone($tz);

        $batch = DB::table('delivery_batches')->where('batch_id', $batchId)->first();
        if (! $batch || $batch->dispatch_state !== 'building' || ! in_array((string) $batch->batch_status, ['building', 'offered'], true)) {
            return 'noop';
        }

        $orderRows = $this->loadActiveBatchOrderRows($batchId);
        if ($orderRows === []) {
            return $this->closeEmptyOrInvalidBatch($batchId, $currentNow);
        }

        $candidates = $this->findEligibleRiderCandidates($batch, $orderRows, $currentNow);
        foreach ($candidates as $candidate) {
            $offered = $this->offerToRider($batchId, (int) $candidate['rider_id'], $currentNow, $request);
            if ($offered !== null) {
                return 'offered';
            }
        }

        $allowUrgentPool = (bool) config('salo.dispatch.allow_urgent_pool_fallback', true);

        return DB::transaction(function () use ($batchId, $allowUrgentPool, $currentNow, $request): string {
            $locked = DB::table('delivery_batches')
                ->where('batch_id', $batchId)
                ->lockForUpdate()
                ->first();

            if (! $locked || $locked->dispatch_state !== 'building' || $locked->rider_id !== null) {
                return 'noop';
            }

            $nowStr = $currentNow->toDateTimeString();

            if ($allowUrgentPool) {
                DB::table('delivery_batches')
                    ->where('batch_id', $batchId)
                    ->update([
                        'batch_status' => 'offered',
                        'dispatch_state' => 'urgent_pool',
                        'rider_id' => null,
                        'offer_expires_at' => null,
                        'updated_at' => $nowStr,
                    ]);

                $this->auditLogService->record(
                    actorUserId: null,
                    action: 'rider_batch_entered_urgent_pool',
                    entityType: 'delivery_batches',
                    entityId: $batchId,
                    oldValues: ['dispatch_state' => 'building'],
                    newValues: ['dispatch_state' => 'urgent_pool', 'batch_status' => 'offered', 'zone_city_id' => (int) $locked->zone_city_id],
                    request: $request,
                );

                $this->notifyAdminsOfExhaustion($batchId, (int) $locked->zone_city_id, true);

                return 'urgent_pool';
            }

            $deliveries = DB::table('deliveries')
                ->where('batch_id', $batchId)
                ->whereNotIn('delivery_status', ['cancelled', 'failed', 'delivered'])
                ->orderBy('order_id')
                ->lockForUpdate()
                ->get(['delivery_id', 'order_id']);

            DB::table('delivery_batches')
                ->where('batch_id', $batchId)
                ->update([
                    'batch_status' => 'expired',
                    'dispatch_state' => 'closed',
                    'rider_id' => null,
                    'offer_expires_at' => null,
                    'updated_at' => $nowStr,
                ]);

            if ($deliveries->isNotEmpty()) {
                $deliveryIds = $deliveries->pluck('delivery_id')->map(static fn ($id): int => (int) $id)->all();
                DB::table('deliveries')
                    ->whereIn('delivery_id', $deliveryIds)
                    ->update([
                        'batch_id' => null,
                        'rider_id' => null,
                        'delivery_status' => 'pending_assignment',
                        'pickup_seq' => null,
                        'dropoff_seq' => null,
                        'pickup_arrived_at' => null,
                        'rider_pickup_confirmed_at' => null,
                        'restaurant_handoff_confirmed_at' => null,
                        'updated_at' => $nowStr,
                    ]);
            }

            $this->auditLogService->record(
                actorUserId: null,
                action: 'rider_batch_exhausted_detached',
                entityType: 'delivery_batches',
                entityId: $batchId,
                oldValues: ['dispatch_state' => 'building'],
                newValues: ['dispatch_state' => 'closed', 'batch_status' => 'expired', 'zone_city_id' => (int) $locked->zone_city_id],
                request: $request,
            );

            $this->notifyAdminsOfExhaustion($batchId, (int) $locked->zone_city_id, false);

            return 'exhausted';
        });
    }

    /**
     * List whole urgent-pool batches visible to an eligible rider in their active zone.
     *
     * @return array<string, mixed>
     */
    public function listUrgentPoolBatches(User $user, ?CarbonImmutable $now = null): array
    {
        $rider = $this->workspaceAccessResolver->requireActiveRider($user);
        $riderId = (int) $rider->rider_id;
        $tz = (string) config('app.timezone', 'Asia/Manila');
        $currentNow = ($now ?? CarbonImmutable::now($tz))->setTimezone($tz);

        $availability = $this->riderService->getAvailabilityState($riderId);
        if (($availability['status'] ?? 'offline') !== 'online') {
            abort(403, 'Forbidden: go online to view available deliveries.');
        }

        $zoneCityId = (int) ($availability['zone_city_id'] ?? 0);
        $vehicleType = (string) ($rider->vehicle_type ?? 'motorcycle');
        $maxCap = $this->routePlannerService->vehicleMaxOrders($vehicleType);

        $batches = DB::table('delivery_batches as b')
            ->leftJoin('cities as c', 'c.city_id', '=', 'b.zone_city_id')
            ->where('b.batch_status', 'offered')
            ->where('b.dispatch_state', 'urgent_pool')
            ->whereNull('b.rider_id')
            ->where('b.zone_city_id', $zoneCityId)
            ->orderBy('b.batch_id')
            ->get([
                'b.batch_id',
                'b.zone_city_id',
                'c.city_name as zone_city_name',
                'b.batch_status',
                'b.dispatch_state',
                'b.dispatch_round',
                'b.route_version',
                'b.current_stop_seq',
                'b.offer_expires_at',
            ]);

        $items = [];
        foreach ($batches as $batch) {
            $summary = $this->assembleBatchOfferSummary($batch, $vehicleType);
            if ($summary === null || ($summary['order_count'] ?? 0) > $maxCap) {
                continue;
            }
            if ($this->hasRiderConflictWithBatchOrders((int) $rider->user_id, $summary['order_ids'])) {
                continue;
            }
            $items[] = $summary;
        }

        return [
            'mode' => 'urgent_pool',
            'items' => $items,
            'meta' => [
                'current_page' => 1,
                'last_page' => 1,
                'per_page' => max(15, count($items)),
                'total' => count($items),
            ],
            'server_now' => OrderTimestampFormatter::toManilaIso($currentNow),
        ];
    }

    /**
     * Bounded per-batch reconciliation when auto_batch_enabled transitions true -> false.
     */
    public function reconcileAfterAutoBatchDisabled(?User $admin = null, ?Request $request = null): int
    {
        $batchIds = DB::table('delivery_batches')
            ->where(function ($q): void {
                $q->whereIn('dispatch_state', ['building', 'offered', 'urgent_pool'])
                    ->orWhere('batch_status', 'offered');
            })
            ->orderBy('batch_id')
            ->pluck('batch_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $reconciled = 0;

        foreach ($batchIds as $batchId) {
            $didReconcile = DB::transaction(function () use ($batchId, $admin, $request): bool {
                $batch = DB::table('delivery_batches')
                    ->where('batch_id', $batchId)
                    ->lockForUpdate()
                    ->first();

                if (
                    ! $batch
                    || in_array((string) $batch->batch_status, ['accepted', 'in_progress', 'paused_emergency', 'completed', 'cancelled', 'expired'], true)
                    || ! in_array((string) $batch->dispatch_state, ['building', 'offered', 'urgent_pool'], true)
                ) {
                    return false;
                }

                $deliveries = DB::table('deliveries')
                    ->where('batch_id', $batchId)
                    ->whereNotIn('delivery_status', ['cancelled', 'failed', 'delivered'])
                    ->orderBy('order_id')
                    ->lockForUpdate()
                    ->get(['delivery_id', 'order_id']);

                $orderIds = $deliveries->pluck('order_id')->map(static fn ($id): int => (int) $id)->sort()->values()->all();
                if ($orderIds !== []) {
                    DB::table('orders')
                        ->whereIn('order_id', $orderIds)
                        ->orderBy('order_id')
                        ->lockForUpdate()
                        ->get(['order_id']);
                }

                $nowStr = now()->toDateTimeString();

                DB::table('delivery_batches')
                    ->where('batch_id', $batchId)
                    ->update([
                        'batch_status' => 'cancelled',
                        'dispatch_state' => 'closed',
                        'rider_id' => null,
                        'offer_expires_at' => null,
                        'cancelled_at' => $nowStr,
                        'updated_at' => $nowStr,
                    ]);

                DB::table('batch_offer_attempts')
                    ->where('batch_id', $batchId)
                    ->where('attempt_status', 'offered')
                    ->update([
                        'attempt_status' => 'cancelled',
                        'responded_at' => $nowStr,
                        'updated_at' => $nowStr,
                    ]);

                if ($deliveries->isNotEmpty()) {
                    $deliveryIds = $deliveries->pluck('delivery_id')->map(static fn ($id): int => (int) $id)->all();
                    DB::table('deliveries')
                        ->whereIn('delivery_id', $deliveryIds)
                        ->update([
                            'batch_id' => null,
                            'rider_id' => null,
                            'delivery_status' => 'pending_assignment',
                            'pickup_seq' => null,
                            'dropoff_seq' => null,
                            'pickup_arrived_at' => null,
                            'rider_pickup_confirmed_at' => null,
                            'restaurant_handoff_confirmed_at' => null,
                            'updated_at' => $nowStr,
                        ]);
                }

                $this->auditLogService->record(
                    actorUserId: $admin ? (int) $admin->user_id : null,
                    action: 'dispatch_auto_batch_disabled_reconciled',
                    entityType: 'delivery_batches',
                    entityId: $batchId,
                    oldValues: ['batch_status' => $batch->batch_status, 'dispatch_state' => $batch->dispatch_state],
                    newValues: ['batch_status' => 'cancelled', 'dispatch_state' => 'closed', 'detached_order_ids' => $orderIds],
                    request: $request,
                );

                return true;
            });

            if ($didReconcile) {
                $reconciled++;
            }
        }

        return $reconciled;
    }

    /**
     * One-minute backup sweep: expire overdue offers, escalate building batches,
     * discover new ready orders, and emit deduplicated stalled-pickup alerts.
     *
     * @return array<string, int>
     */
    public function runBackupSweep(?CarbonImmutable $now = null): array
    {
        $tz = (string) config('app.timezone', 'Asia/Manila');
        $currentNow = ($now ?? CarbonImmutable::now($tz))->setTimezone($tz);

        $stalledAlerts = 0;
        try {
            $stalledAlerts = $this->detectAndNotifyStalledPickups($currentNow);
        } catch (\Throwable $e) {
            report($e);
        }

        $expired = $this->expireOverdueOffers(null, $currentNow);
        $dispatched = $this->dispatchPendingBatches(null, $currentNow);

        return [
            'expired' => $expired,
            'built' => $dispatched['built'],
            'offered' => $dispatched['offered'],
            'urgent_pool' => $dispatched['urgent_pool'],
            'exhausted' => $dispatched['exhausted'],
            'stalled_alerts' => $stalledAlerts,
        ];
    }

    /**
     * Detect active accepted/in_progress batches whose earliest awaiting pickup has
     * exceeded dispatch.no_pickup_progress_alert_minutes without pickup progress, and
     * emit at most one concurrency-safe admin_dispatch_escalation alert per condition.
     */
    public function detectAndNotifyStalledPickups(?CarbonImmutable $now = null): int
    {
        $tz = (string) config('app.timezone', 'Asia/Manila');
        $currentNow = ($now ?? CarbonImmutable::now($tz))->setTimezone($tz);
        $thresholdMinutes = max(1, (int) config('salo.dispatch.no_pickup_progress_alert_minutes', 15));
        $cutoffStr = $currentNow->subMinutes($thresholdMinutes)->toDateTimeString();

        $candidateBatchIds = DB::table('delivery_batches as b')
            ->join('deliveries as d', 'd.batch_id', '=', 'b.batch_id')
            ->whereIn('b.batch_status', ['accepted', 'in_progress'])
            ->where('b.dispatch_state', 'assigned')
            ->where('d.delivery_status', 'accepted')
            ->whereNotNull('d.pickup_seq')
            ->whereRaw('COALESCE(d.pickup_arrived_at, d.accepted_at, b.accepted_at) <= ?', [$cutoffStr])
            ->orderBy('b.batch_id')
            ->distinct()
            ->limit(100)
            ->pluck('b.batch_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($candidateBatchIds === []) {
            return 0;
        }

        $alertsSent = 0;

        foreach ($candidateBatchIds as $batchId) {
            $sent = DB::transaction(function () use ($batchId, $currentNow, $cutoffStr, $tz): bool {
                // Canonical lock order: delivery_batches (PK) -> deliveries ASC
                $batch = DB::table('delivery_batches')
                    ->where('batch_id', $batchId)
                    ->lockForUpdate()
                    ->first();

                if (
                    ! $batch
                    || ! in_array((string) $batch->batch_status, ['accepted', 'in_progress'], true)
                    || (string) $batch->dispatch_state !== 'assigned'
                ) {
                    return false;
                }

                $deliveries = DB::table('deliveries')
                    ->where('batch_id', $batchId)
                    ->orderBy('delivery_id')
                    ->lockForUpdate()
                    ->get([
                        'delivery_id',
                        'order_id',
                        'rider_id',
                        'delivery_status',
                        'pickup_seq',
                        'pickup_arrived_at',
                        'accepted_at',
                    ]);

                $stalledDelivery = null;
                $stalledAt = null;
                foreach ($deliveries as $deliv) {
                    if ((string) $deliv->delivery_status !== 'accepted' || $deliv->pickup_seq === null) {
                        continue;
                    }
                    $rawTs = $deliv->pickup_arrived_at ?? $deliv->accepted_at ?? $batch->accepted_at;
                    if ($rawTs === null) {
                        continue;
                    }
                    $progressAt = CarbonImmutable::parse((string) $rawTs, $tz);
                    if ($progressAt->toDateTimeString() <= $cutoffStr) {
                        if (
                            $stalledDelivery === null
                            || (int) $deliv->pickup_seq < (int) $stalledDelivery->pickup_seq
                        ) {
                            $stalledDelivery = $deliv;
                            $stalledAt = $progressAt;
                        }
                    }
                }

                if (! $stalledDelivery || ! $stalledAt) {
                    return false;
                }

                $deliveryId = (int) $stalledDelivery->delivery_id;
                $orderId = (int) $stalledDelivery->order_id;
                $riderId = (int) ($stalledDelivery->rider_id ?? $batch->rider_id ?? 0);
                $conditionKey = "stalled_pickup:{$deliveryId}:{$stalledAt->getTimestamp()}";

                $alreadyAlerted = DB::table('audit_logs')
                    ->where('entity_type', 'delivery_batches')
                    ->where('entity_id', (string) $batchId)
                    ->where('action', 'admin_stalled_pickup_alert_sent')
                    ->where('reason', $conditionKey)
                    ->exists();

                if ($alreadyAlerted) {
                    return false;
                }

                $elapsedMinutes = max(1, (int) $stalledAt->diffInMinutes($currentNow));

                $this->auditLogService->record(
                    actorUserId: null,
                    action: 'admin_stalled_pickup_alert_sent',
                    entityType: 'delivery_batches',
                    entityId: $batchId,
                    oldValues: null,
                    newValues: [
                        'batch_id' => $batchId,
                        'order_id' => $orderId,
                        'delivery_id' => $deliveryId,
                        'rider_id' => $riderId,
                        'elapsed_minutes' => $elapsedMinutes,
                        'progress_at' => $stalledAt->toIso8601String(),
                    ],
                    reason: $conditionKey,
                );

                $adminIds = $this->notificationService->resolveActiveAdminUserIds();
                if ($adminIds !== []) {
                    $this->notificationService->notifyUsers(
                        userIds: $adminIds,
                        workspace: 'admin',
                        type: 'admin_dispatch_escalation',
                        title: "Stalled pickup on Batch #{$batchId}",
                        body: "Batch #{$batchId} (Order #{$orderId}, Rider #{$riderId}) has had no pickup progress for {$elapsedMinutes} minutes.",
                        relatedEntityType: 'delivery_batches',
                        relatedEntityId: $batchId,
                    );
                }

                return true;
            }, 3);

            if ($sent) {
                $alertsSent++;
            }
        }

        return $alertsSent;
    }

    /**
     * @param  list<object>  $orderRows
     */
    private function resolveFirstPickupOrder(array $orderRows): ?object
    {
        usort($orderRows, static fn (object $a, object $b): int => ((int) $a->pickup_seq) <=> ((int) $b->pickup_seq));

        return $orderRows[0] ?? null;
    }

    /**
     * @param  list<object>  $orderRows
     */
    private function estimateBatchRoadDistanceKm(array $orderRows, float $originLat, float $originLng): float
    {
        $roadFactor = (float) config('salo.routing.road_factor', 1.35);
        $prevLat = $originLat;
        $prevLng = $originLng;
        $totalKm = 0.0;

        $stops = [];
        foreach ($orderRows as $row) {
            $stops[(int) $row->pickup_seq] = ['lat' => $row->pickup_lat, 'lng' => $row->pickup_lng];
            $stops[(int) $row->dropoff_seq] = ['lat' => $row->dropoff_lat, 'lng' => $row->dropoff_lng];
        }
        ksort($stops);

        foreach ($stops as $stop) {
            if ($stop['lat'] !== null && $stop['lng'] !== null) {
                $totalKm += (DeliveryFeeCalculator::haversineMeters($prevLat, $prevLng, (float) $stop['lat'], (float) $stop['lng']) * $roadFactor) / 1000.0;
                $prevLat = (float) $stop['lat'];
                $prevLng = (float) $stop['lng'];
            }
        }

        return $totalKm;
    }

    private function computeRiderIdleMinutes(int $riderId, CarbonImmutable $now): float
    {
        $lastTerminal = DB::table('deliveries')
            ->where('rider_id', $riderId)
            ->whereIn('delivery_status', ['delivered', 'failed', 'cancelled'])
            ->orderByDesc('updated_at')
            ->value('updated_at');

        if ($lastTerminal === null) {
            return 60.0;
        }

        $lastAt = CarbonImmutable::parse((string) $lastTerminal, (string) config('app.timezone', 'Asia/Manila'));

        return max(0.0, (float) $lastAt->diffInMinutes($now));
    }

    private function assertFreshRiderGps(int $riderId, CarbonImmutable $now): void
    {
        $tz = (string) config('app.timezone', 'Asia/Manila');
        $freshnessSeconds = (int) config('salo.routing.gps_freshness_seconds', 120);
        $skewSeconds = (int) config('salo.routing.gps_max_future_skew_seconds', 60);

        $gps = DB::table('rider_locations')
            ->where('rider_id', $riderId)
            ->orderByDesc('recorded_at')
            ->orderByDesc('rider_location_id')
            ->first(['recorded_at']);

        if (! $gps || $gps->recorded_at === null) {
            throw new ConflictHttpException('Fresh GPS location is required before accepting a batch.');
        }

        $recordedAt = CarbonImmutable::parse((string) $gps->recorded_at, $tz);
        if ($recordedAt->greaterThan($now->addSeconds($skewSeconds))) {
            throw new ConflictHttpException('Invalid future GPS timestamp detected.');
        }

        $clamped = $recordedAt->greaterThan($now) ? $now : $recordedAt;
        if ($clamped->diffInSeconds($now) > $freshnessSeconds) {
            throw new ConflictHttpException('Your GPS location is stale. Refresh GPS before accepting a batch.');
        }
    }

    /**
     * @return list<object>
     */
    private function loadActiveBatchOrderRows(int $batchId): array
    {
        return DB::table('deliveries as d')
            ->join('orders as o', 'o.order_id', '=', 'd.order_id')
            ->join('restaurants as r', 'r.restaurant_id', '=', 'o.restaurant_id')
            ->leftJoin('addresses as ra', 'ra.address_id', '=', 'r.address_id')
            ->leftJoin('addresses as da', 'da.address_id', '=', 'o.delivery_address_id')
            ->where('d.batch_id', $batchId)
            ->whereNotIn('d.delivery_status', ['cancelled', 'failed', 'delivered'])
            ->orderBy('d.pickup_seq')
            ->orderBy('d.order_id')
            ->get([
                'd.delivery_id',
                'd.order_id',
                'd.pickup_seq',
                'd.dropoff_seq',
                'o.order_reference',
                'o.customer_id',
                'o.restaurant_id',
                'o.order_type',
                'o.order_status',
                'o.total_amount',
                'r.restaurant_name',
                'ra.latitude as pickup_lat',
                'ra.longitude as pickup_lng',
                'da.latitude as dropoff_lat',
                'da.longitude as dropoff_lng',
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function assembleBatchOfferSummary(object $batch, string $vehicleType): ?array
    {
        $rows = $this->loadActiveBatchOrderRows((int) $batch->batch_id);
        if ($rows === []) {
            return null;
        }

        $compSettings = $this->platformSettingsService->getRiderOperationsSettings();
        $totalComp = 0.0;
        $totalCod = 0.0;
        $orderIds = [];
        $stopsMap = [];

        $paymentByOrderId = DB::table('orders as o')
            ->leftJoin('payments as p', 'p.checkout_id', '=', 'o.checkout_id')
            ->whereIn('o.order_id', array_map(static fn (object $r): int => (int) $r->order_id, $rows))
            ->get(['o.order_id', 'p.payment_method', 'p.payment_status'])
            ->keyBy('order_id');

        foreach ($rows as $row) {
            $orderIds[] = (int) $row->order_id;
            $comp = $this->compensationCalculator->calculate(
                restaurantLat: $row->pickup_lat !== null ? (float) $row->pickup_lat : null,
                restaurantLng: $row->pickup_lng !== null ? (float) $row->pickup_lng : null,
                deliveryLat: $row->dropoff_lat !== null ? (float) $row->dropoff_lat : null,
                deliveryLng: $row->dropoff_lng !== null ? (float) $row->dropoff_lng : null,
                settings: $compSettings,
            );
            $totalComp += $comp['compensation'];

            $pay = $paymentByOrderId->get((int) $row->order_id);
            if ($pay && $pay->payment_method === 'cash' && $pay->payment_status === 'pending') {
                $totalCod += (float) $row->total_amount;
            }

            $pSeq = (int) $row->pickup_seq;
            $dSeq = (int) $row->dropoff_seq;
            if (! isset($stopsMap[$pSeq])) {
                $stopsMap[$pSeq] = [
                    'seq' => $pSeq,
                    'stop_type' => 'PICKUP',
                    'location_name' => $row->restaurant_name,
                    'order_ids' => [],
                ];
            }
            $stopsMap[$pSeq]['order_ids'][] = (int) $row->order_id;

            if (! isset($stopsMap[$dSeq])) {
                $stopsMap[$dSeq] = [
                    'seq' => $dSeq,
                    'stop_type' => 'DROPOFF',
                    'location_name' => 'Customer Drop-off',
                    'order_ids' => [],
                ];
            }
            $stopsMap[$dSeq]['order_ids'][] = (int) $row->order_id;
        }
        ksort($stopsMap);

        return [
            'batch_id' => (int) $batch->batch_id,
            'zone_city_id' => (int) $batch->zone_city_id,
            'zone_city_name' => $batch->zone_city_name ?? null,
            'batch_status' => (string) $batch->batch_status,
            'dispatch_state' => (string) $batch->dispatch_state,
            'dispatch_round' => (int) $batch->dispatch_round,
            'route_version' => (int) $batch->route_version,
            'offer_expires_at' => $batch->offer_expires_at ? OrderTimestampFormatter::toManilaIso($batch->offer_expires_at) : null,
            'order_count' => count($orderIds),
            'order_ids' => $orderIds,
            'total_compensation' => round($totalComp, 2),
            'total_cod_amount' => round($totalCod, 2),
            'vehicle_type' => $vehicleType,
            'stops' => array_values($stopsMap),
        ];
    }

    /**
     * @param  list<int>  $orderIds
     */
    private function hasRiderConflictWithBatchOrders(int $userId, array $orderIds): bool
    {
        $orders = DB::table('orders')
            ->whereIn('order_id', $orderIds)
            ->get(['customer_id', 'restaurant_id']);

        foreach ($orders as $order) {
            if ((int) $order->customer_id === $userId) {
                return true;
            }
            $isOwnerOrStaff = DB::table('restaurant_owners')
                ->where('restaurant_id', $order->restaurant_id)
                ->where('user_id', $userId)
                ->exists()
                || DB::table('restaurant_staff')
                    ->where('restaurant_id', $order->restaurant_id)
                    ->where('user_id', $userId)
                    ->where('staff_status', 'active')
                    ->exists();
            if ($isOwnerOrStaff) {
                return true;
            }
        }

        return false;
    }

    private function closeEmptyOrInvalidBatch(int $batchId, CarbonImmutable $now): string
    {
        return DB::transaction(function () use ($batchId, $now): string {
            $locked = DB::table('delivery_batches')
                ->where('batch_id', $batchId)
                ->lockForUpdate()
                ->first();

            if (! $locked || $locked->dispatch_state !== 'building') {
                return 'noop';
            }

            $nowStr = $now->toDateTimeString();
            DB::table('delivery_batches')
                ->where('batch_id', $batchId)
                ->update([
                    'batch_status' => 'cancelled',
                    'dispatch_state' => 'closed',
                    'rider_id' => null,
                    'offer_expires_at' => null,
                    'cancelled_at' => $nowStr,
                    'updated_at' => $nowStr,
                ]);

            return 'closed_empty';
        });
    }

    private function notifyAdminsOfExhaustion(int $batchId, int $zoneCityId, bool $enteredUrgentPool): void
    {
        $adminIds = $this->notificationService->resolveActiveAdminUserIds();
        if ($adminIds === []) {
            return;
        }

        $title = $enteredUrgentPool
            ? "Batch #{$batchId} moved to Urgent Unassigned Trips"
            : "Batch #{$batchId} exhausted all riders";
        $body = $enteredUrgentPool
            ? "All eligible riders in zone #{$zoneCityId} declined or timed out for batch #{$batchId}. It is now available in Urgent Unassigned Trips."
            : "All eligible riders in zone #{$zoneCityId} declined or timed out for batch #{$batchId}. Orders were returned to pending assignment.";

        $this->notificationService->notifyUsers(
            userIds: $adminIds,
            type: 'dispatch_batch_exhausted',
            title: $title,
            body: $body,
            relatedEntityType: 'delivery_batches',
            relatedEntityId: $batchId,
            workspace: 'admin',
        );
    }

    private function isActiveRiderDuplicateKeyException(QueryException $e): bool
    {
        return ($e->errorInfo[0] ?? null) === '23000'
            && (int) ($e->errorInfo[1] ?? 0) === 1062
            && str_contains($e->getMessage(), 'uk_delivery_batches_active_rider');
    }

    private function isDuplicateAttemptKeyException(QueryException $e): bool
    {
        return ($e->errorInfo[0] ?? null) === '23000'
            && (int) ($e->errorInfo[1] ?? 0) === 1062
            && str_contains($e->getMessage(), 'uk_batch_round_rider');
    }
}

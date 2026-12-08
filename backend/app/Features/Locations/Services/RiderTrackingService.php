<?php

namespace App\Features\Locations\Services;

use App\Features\Riders\Services\RiderService;
use App\Features\Riders\Services\RoutePlannerService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RiderTrackingService
{
    private const ACTIVE_DELIVERY_STATUSES = ['accepted', 'picked_up', 'in_transit'];
    private const STALE_THRESHOLD_SECONDS = 120;

    public function __construct(
        private readonly ?RiderService $riderService = null,
        private readonly ?RoutePlannerService $routePlannerService = null,
    ) {}

    public static function maxFutureSkewSeconds(): int
    {
        return max(0, (int) config('salo.routing.gps_max_future_skew_seconds', 60));
    }

    public static function normalizeAndValidateRecordedAt(?string $rawRecordedAt, ?CarbonImmutable $now = null): CarbonImmutable
    {
        $tz = (string) config('app.timezone', 'Asia/Manila');
        $serverNow = ($now ?? CarbonImmutable::now($tz))->setTimezone($tz);

        if ($rawRecordedAt === null || trim($rawRecordedAt) === '') {
            return $serverNow;
        }

        $parsed = CarbonImmutable::parse($rawRecordedAt)->setTimezone($tz);
        $skewSeconds = self::maxFutureSkewSeconds();
        if ($parsed->greaterThan($serverNow->addSeconds($skewSeconds))) {
            throw ValidationException::withMessages([
                'recorded_at' => ["The recorded_at timestamp cannot be more than {$skewSeconds} seconds in the future."],
            ]);
        }

        // Clamp minor positive clock skew to server time so future timestamps cannot inflate freshness.
        return $parsed->greaterThan($serverNow) ? $serverNow : $parsed;
    }

    /**
     * Record an actual device GPS update from an authenticated rider.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function recordLocation(User $user, array $data): array
    {
        $rider = $this->requireActiveRider($user);

        $deliveryId = isset($data['delivery_id']) && is_numeric($data['delivery_id'])
            ? (int) $data['delivery_id']
            : null;

        if ($deliveryId !== null) {
            $inactiveResult = $this->verifyActiveRiderDelivery($deliveryId, (int) $rider->rider_id);
            if ($inactiveResult !== null) {
                return $inactiveResult;
            }
        }

        $recordedAt = self::normalizeAndValidateRecordedAt(
            ! empty($data['recorded_at']) ? (string) $data['recorded_at'] : null
        );

        $outOfOrderResult = $this->findOutOfOrderResult((int) $rider->rider_id, $recordedAt);
        if ($outOfOrderResult !== null) {
            return $outOfOrderResult;
        }

        $id = (int) DB::table('rider_locations')->insertGetId([
            'rider_id' => $rider->rider_id,
            'delivery_id' => $deliveryId,
            'latitude' => (float) $data['latitude'],
            'longitude' => (float) $data['longitude'],
            'accuracy_meters' => isset($data['accuracy_meters']) && is_numeric($data['accuracy_meters'])
                ? (float) $data['accuracy_meters']
                : null,
            'heading' => isset($data['heading']) && is_numeric($data['heading'])
                ? (float) $data['heading']
                : null,
            'speed_mps' => isset($data['speed_mps']) && is_numeric($data['speed_mps'])
                ? (float) $data['speed_mps']
                : null,
            'recorded_at' => $recordedAt->toDateTimeString(),
            'created_at' => now(),
        ]);

        ($this->riderService ?? app(RiderService::class))->refreshOnlineTtlIfOnline((int) $rider->rider_id);

        return [
            'recorded' => true,
            'rider_location_id' => $id,
            'rider_id' => (int) $rider->rider_id,
            'delivery_id' => $deliveryId,
            'latitude' => (float) $data['latitude'],
            'longitude' => (float) $data['longitude'],
            'accuracy_meters' => isset($data['accuracy_meters']) ? (float) $data['accuracy_meters'] : null,
            'recorded_at' => $recordedAt->toIso8601String(),
        ];
    }

    /**
     * Retrieve live order tracking for Customer (own order only) or Admin.
     *
     * @return array<string, mixed>
     */
    public function getOrderTracking(int $orderId, User $viewer, bool $isAdmin = false): array
    {
        $order = $this->loadAuthorizedOrderForTracking($orderId, $viewer, $isAdmin);
        $delivery = $this->loadDeliverySummary($orderId);
        $riderLocation = $this->loadLatestActiveRiderLocation($delivery);
        $routeMetrics = $this->computeBatchEtaAndMasking($orderId, $delivery, $isAdmin);

        if ($routeMetrics['rider_location_masked']) {
            $riderLocation = null;
        }

        return $this->formatTrackingPayload($order, $delivery, $riderLocation, $routeMetrics, $isAdmin);
    }

    private function requireActiveRider(User $user): object
    {
        $rider = DB::table('riders')->where('user_id', $user->user_id)->first();
        if (! $rider || ! in_array($rider->rider_status, ['approved', 'active'], true)) {
            abort(403, 'Active approved rider profile required.');
        }

        return $rider;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function verifyActiveRiderDelivery(int $deliveryId, int $riderId): ?array
    {
        $delivery = DB::table('deliveries')
            ->where('delivery_id', $deliveryId)
            ->where('rider_id', $riderId)
            ->first();

        if (! $delivery) {
            abort(403, 'Delivery does not belong to this rider.');
        }

        if (! in_array($delivery->delivery_status, self::ACTIVE_DELIVERY_STATUSES, true)) {
            return [
                'recorded' => false,
                'reason' => 'Tracking stopped because delivery is no longer active.',
            ];
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findOutOfOrderResult(int $riderId, CarbonImmutable $recordedAt): ?array
    {
        // Deduplicate / ignore out-of-order stale updates
        $latest = DB::table('rider_locations')
            ->where('rider_id', $riderId)
            ->orderByDesc('recorded_at')
            ->first();

        if ($latest && CarbonImmutable::parse((string) $latest->recorded_at)->greaterThan($recordedAt)) {
            return [
                'recorded' => false,
                'reason' => 'Ignored out-of-order GPS update.',
                'latest_recorded_at' => $latest->recorded_at,
            ];
        }

        return null;
    }

    private function loadAuthorizedOrderForTracking(int $orderId, User $viewer, bool $isAdmin): object
    {
        $order = DB::table('orders as o')
            ->join('restaurants as r', 'r.restaurant_id', '=', 'o.restaurant_id')
            ->join('addresses as ra', 'ra.address_id', '=', 'r.address_id')
            ->join('barangays as rb', 'rb.barangay_id', '=', 'ra.barangay_id')
            ->join('cities as rc', 'rc.city_id', '=', 'rb.city_id')
            ->join('provinces as rp', 'rp.province_id', '=', 'rc.province_id')
            ->where('o.order_id', $orderId)
            ->select([
                'o.order_id',
                'o.order_reference',
                'o.customer_id',
                'o.order_status',
                'o.order_type',
                'o.delivery_address_text',
                'o.delivery_latitude',
                'o.delivery_longitude',
                'o.delivery_notes',
                'o.delivery_recipient_name',
                'r.restaurant_id',
                'r.restaurant_name',
                'ra.street as restaurant_street',
                'ra.latitude as restaurant_latitude',
                'ra.longitude as restaurant_longitude',
                'rb.barangay_name as restaurant_barangay',
                'rc.city_name as restaurant_city',
                'rp.province_name as restaurant_province',
            ])
            ->first();

        if (! $order) {
            abort(404, 'Order not found.');
        }

        if (! $isAdmin && (int) $order->customer_id !== (int) $viewer->user_id) {
            abort(403, 'You are not authorized to track this order.');
        }

        return $order;
    }

    private function loadDeliverySummary(int $orderId): ?object
    {
        return DB::table('deliveries as d')
            ->leftJoin('delivery_batches as db', 'db.batch_id', '=', 'd.batch_id')
            ->leftJoin('riders as ri', 'ri.rider_id', '=', 'd.rider_id')
            ->leftJoin('users as ru', 'ru.user_id', '=', 'ri.user_id')
            ->where('d.order_id', $orderId)
            ->select([
                'd.delivery_id',
                'd.batch_id',
                'd.rider_id',
                'd.delivery_status',
                'd.pickup_seq',
                'd.dropoff_seq',
                'd.assigned_at',
                'd.accepted_at',
                'd.picked_up_at',
                'd.delivered_at',
                'd.failed_at',
                'db.batch_status',
                'db.current_stop_seq',
                'db.route_version',
                'ri.vehicle_type',
                'ri.plate_number',
                'ru.first_name as rider_first_name',
                'ru.last_name as rider_last_name',
            ])
            ->first();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function loadLatestActiveRiderLocation(?object $delivery): ?array
    {
        if (! $delivery || ! $delivery->rider_id || ! in_array($delivery->delivery_status, self::ACTIVE_DELIVERY_STATUSES, true)) {
            return null;
        }

        $latestGps = DB::table('rider_locations')
            ->where('rider_id', $delivery->rider_id)
            ->orderByDesc('recorded_at')
            ->orderByDesc('rider_location_id')
            ->first();

        if (! $latestGps) {
            return null;
        }

        $tz = (string) config('app.timezone', 'Asia/Manila');
        $now = CarbonImmutable::now($tz);
        $recordedAt = CarbonImmutable::parse((string) $latestGps->recorded_at, $tz);
        $isFuture = $recordedAt->greaterThan($now);
        $ageSeconds = $isFuture ? 0 : (int) $recordedAt->diffInSeconds($now);

        return [
            'latitude' => (float) $latestGps->latitude,
            'longitude' => (float) $latestGps->longitude,
            'accuracy_meters' => $latestGps->accuracy_meters !== null ? (float) $latestGps->accuracy_meters : null,
            'recorded_at' => $recordedAt->toIso8601String(),
            'age_seconds' => $ageSeconds,
            'is_stale' => $isFuture || $ageSeconds > self::STALE_THRESHOLD_SECONDS,
        ];
    }

    /**
     * Compute on-read batch ETA, remaining stops ahead, and upstream-customer GPS masking.
     *
     * @return array{eta_at: ?string, stops_ahead_count: int, batch_status: ?string, rider_location_masked: bool}
     */
    private function computeBatchEtaAndMasking(int $orderId, ?object $delivery, bool $isAdmin): array
    {
        $batchStatus = $delivery?->batch_status !== null ? (string) $delivery->batch_status : null;
        $default = [
            'eta_at' => null,
            'stops_ahead_count' => 0,
            'batch_status' => $batchStatus,
            'rider_location_masked' => false,
        ];

        if (
            ! $delivery
            || ! $delivery->batch_id
            || ! $delivery->rider_id
            || ! in_array((string) $delivery->delivery_status, self::ACTIVE_DELIVERY_STATUSES, true)
            || ! in_array($batchStatus, ['accepted', 'in_progress', 'paused_emergency'], true)
        ) {
            return $default;
        }

        $route = ($this->routePlannerService ?? app(RoutePlannerService::class))->buildRouteForBatch(
            (int) $delivery->batch_id,
            (int) $delivery->rider_id,
            (string) ($delivery->vehicle_type ?? 'motorcycle'),
        );

        if ($route === null) {
            return $default;
        }

        $stops = $route['stops'] ?? [];
        $myDropoffStop = null;
        foreach ($stops as $stop) {
            if ((int) ($stop['order_id'] ?? 0) === $orderId && ($stop['stop_type'] ?? '') === 'DROPOFF') {
                $myDropoffStop = $stop;
                break;
            }
        }

        $myDropoffSeq = $myDropoffStop !== null
            ? (int) $myDropoffStop['seq']
            : ($delivery->dropoff_seq !== null ? (int) $delivery->dropoff_seq : null);

        $stopsAheadCount = 0;
        if ($myDropoffSeq !== null) {
            foreach ($stops as $stop) {
                if (
                    (int) ($stop['seq'] ?? 0) < $myDropoffSeq
                    && ! in_array((string) ($stop['stop_status'] ?? ''), ['completed', 'failed', 'cancelled'], true)
                ) {
                    $stopsAheadCount++;
                }
            }
        }

        $etaAt = null;
        if ($batchStatus !== 'paused_emergency' && $myDropoffStop !== null) {
            $etaAt = $myDropoffStop['eta_at'] ?? null;
        }

        $riderLocationMasked = false;
        if (! $isAdmin && $myDropoffSeq !== null) {
            $currentStopSeq = (int) ($route['current_stop_seq'] ?? 0);
            foreach ($stops as $stop) {
                if ((int) ($stop['seq'] ?? 0) !== $currentStopSeq) {
                    continue;
                }
                if (
                    ($stop['stop_type'] ?? '') === 'DROPOFF'
                    && (int) ($stop['order_id'] ?? 0) !== $orderId
                    && (int) ($stop['seq'] ?? 0) < $myDropoffSeq
                    && ! in_array((string) ($stop['stop_status'] ?? ''), ['completed', 'failed', 'cancelled'], true)
                ) {
                    $riderLocationMasked = true;
                }
                break;
            }
        }

        return [
            'eta_at' => $etaAt,
            'stops_ahead_count' => $stopsAheadCount,
            'batch_status' => $batchStatus,
            'rider_location_masked' => $riderLocationMasked,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $riderLocation
     * @param  array{eta_at: ?string, stops_ahead_count: int, batch_status: ?string, rider_location_masked: bool}  $routeMetrics
     * @return array<string, mixed>
     */
    private function formatTrackingPayload(
        object $order,
        ?object $delivery,
        ?array $riderLocation,
        array $routeMetrics,
        bool $isAdmin = false,
    ): array {
        $riderPayload = null;
        if ($delivery && $delivery->rider_id) {
            $firstName = trim((string) ($delivery->rider_first_name ?? ''));
            $fullName = trim($firstName.' '.($delivery->rider_last_name ?? ''));

            $riderPayload = $isAdmin
                ? [
                    'name' => $fullName !== '' ? $fullName : 'Rider',
                    'first_name' => $firstName !== '' ? $firstName : 'Rider',
                    'vehicle_type' => $delivery->vehicle_type,
                    'plate_number' => $delivery->plate_number,
                ]
                : [
                    'name' => $firstName !== '' ? $firstName : 'Rider',
                    'first_name' => $firstName !== '' ? $firstName : 'Rider',
                    'vehicle_type' => $delivery->vehicle_type,
                ];
        }

        return [
            'order_id' => (int) $order->order_id,
            'order_reference' => $order->order_reference,
            'order_status' => $order->order_status,
            'order_type' => $order->order_type,
            'pickup' => [
                'restaurant_id' => (int) $order->restaurant_id,
                'restaurant_name' => $order->restaurant_name,
                'address' => \App\Support\AddressFormatter::format($order),
                'latitude' => $order->restaurant_latitude !== null ? (float) $order->restaurant_latitude : null,
                'longitude' => $order->restaurant_longitude !== null ? (float) $order->restaurant_longitude : null,
            ],
            'dropoff' => [
                'recipient_name' => $order->delivery_recipient_name,
                'address' => $order->delivery_address_text,
                'latitude' => $order->delivery_latitude !== null ? (float) $order->delivery_latitude : null,
                'longitude' => $order->delivery_longitude !== null ? (float) $order->delivery_longitude : null,
                'notes' => $order->delivery_notes,
            ],
            'delivery' => $delivery ? [
                'delivery_id' => (int) $delivery->delivery_id,
                'status' => $delivery->delivery_status,
                'assigned_at' => $delivery->assigned_at,
                'accepted_at' => $delivery->accepted_at,
                'picked_up_at' => $delivery->picked_up_at,
                'delivered_at' => $delivery->delivered_at,
                'failed_at' => $delivery->failed_at,
            ] : null,
            'rider' => $riderPayload,
            'rider_location' => $riderLocation,
            'eta_at' => $routeMetrics['eta_at'],
            'stops_ahead_count' => $routeMetrics['stops_ahead_count'],
            'batch_status' => $routeMetrics['batch_status'],
            'rider_location_masked' => $routeMetrics['rider_location_masked'],
        ];
    }
}

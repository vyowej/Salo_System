<?php

namespace App\Features\Riders\Services;

use App\Features\Connect\Events\OrderStatusUpdated;
use App\Features\Connect\Services\ConversationService;
use App\Features\Connect\Services\OrderConnectService;
use App\Features\Connect\Services\OrderRealtimeEventDispatcher;
use App\Features\Notifications\Services\NotificationService;
use App\Features\Orders\Services\DeliveryFeeCalculator;
use App\Features\Orders\Support\OrderTimestampFormatter;
use App\Features\Restaurants\Services\OwnerInventoryService;
use App\Features\Reviews\Services\PlatformSettingsService;
use App\Features\Riders\Exceptions\DispatchConflictException;
use App\Features\Riders\Exceptions\RouteVersionChangedException;
use App\Models\User;
use App\Support\AuditLogService;
use App\Support\FileStorageService;
use App\Support\Money;
use App\Support\RestaurantBranchService;
use App\Support\Storage\StoragePurpose;
use App\Support\WorkspaceAccessResolver;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class RiderDeliveryService
{
    public function __construct(
        private readonly RiderService $riderService,
        private readonly AuditLogService $auditLogService,
        private readonly NotificationService $notificationService,
        private readonly WorkspaceAccessResolver $workspaceAccessResolver,
        private readonly FileStorageService $fileStorageService,
        private readonly OwnerInventoryService $ownerInventoryService,
        private readonly OrderConnectService $connectService,
        private readonly ?RiderCompensationCalculator $compensationCalculator = null,
        private readonly ?PlatformSettingsService $platformSettingsService = null,
        private readonly ?RouteExecutionService $routeExecutionService = null,
        private readonly ?OrderRealtimeEventDispatcher $orderRealtimeEventDispatcher = null,
    ) {}

    public function requireActiveRider(User $user): object
    {
        return $this->workspaceAccessResolver->requireActiveRider($user);
    }

    /**
     * List ready, unassigned delivery orders for an active, online rider with no unfinished delivery.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function listAvailable(User $user, array $filters = []): array
    {
        $rider = $this->requireActiveRider($user);
        $riderId = (int) $rider->rider_id;

        if (! $this->riderService->isOnline($riderId)) {
            abort(403, 'Forbidden: go online to view available deliveries.');
        }

        $this->riderService->refreshOnlineTtlIfOnline($riderId);

        $guardRow = DB::selectOne(
            "SELECT
                (EXISTS (SELECT 1 FROM delivery_batches WHERE rider_id = ? AND batch_status IN ('offered','accepted','in_progress','paused_emergency'))
                 OR EXISTS (SELECT 1 FROM deliveries WHERE rider_id = ? AND delivery_status IN ('accepted','picked_up','in_transit'))) AS has_unfinished,
                (SELECT setting_value FROM platform_settings WHERE setting_key = 'dispatch.auto_batch_enabled' LIMIT 1) AS auto_batch_raw",
            [$riderId, $riderId]
        );

        if ((bool) ($guardRow->has_unfinished ?? false)) {
            abort(403, 'Forbidden: finish your current delivery before viewing new deliveries.');
        }

        $autoBatchEnabled = false;

        if ($autoBatchEnabled) {
            $dispatchOfferService = app(DispatchOfferService::class);
            $dispatchOfferService->expireOverdueOffers($riderId);
            if ((bool) config('salo.dispatch.allow_urgent_pool_fallback', true)) {
                return $dispatchOfferService->listUrgentPoolBatches($user);
            }

            return [
                'mode' => 'auto_batch',
                'items' => [],
                'meta' => [
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => 15,
                    'total' => 0,
                ],
            ];
        }

        $perPage = max(1, min(50, (int) ($filters['per_page'] ?? 15)));
        $page = max(1, (int) ($filters['page'] ?? 1));

        $baseQuery = DB::table('orders as o')
            ->leftJoin('deliveries as d', static function ($join): void {
                $join->on('d.order_id', '=', 'o.order_id')
                    ->whereNotIn('d.delivery_status', ['failed', 'cancelled']);
            })
            ->where('o.order_status', 'ready')
            ->where('o.order_type', 'delivery')
            ->where(function ($sub): void {
                $sub->whereNull('d.delivery_id')
                    ->orWhere(function ($unassigned): void {
                        $unassigned->whereNull('d.rider_id')
                            ->whereIn('d.delivery_status', ['pending_assignment', 'offered']);
                    });
            });

        $baseQuery->whereNotExists(function ($sub) use ($riderId): void {
            $sub->select(DB::raw(1))
                ->from('rider_delivery_declines as rdd')
                ->whereColumn('rdd.order_id', 'o.order_id')
                ->where('rdd.rider_id', $riderId);
        });

        $total = (int) (clone $baseQuery)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));

        $rows = $baseQuery
            ->select([
                'o.order_id',
                'o.checkout_id',
                'o.order_reference',
                'o.restaurant_id',
                'o.restaurant_name',
                'o.delivery_fee',
                'o.total_amount',
                'o.delivery_address_text',
                'o.delivery_latitude',
                'o.delivery_longitude',
                'o.placed_at',
            ])
            ->orderByDesc('o.placed_at')
            ->orderByDesc('o.order_id')
            ->forPage($page, $perPage)
            ->get();

        $orderIds = $rows->pluck('order_id')->map(fn ($id) => (int) $id)->all();
        $restaurantIds = $rows->pluck('restaurant_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        $pickupAddressesByRestaurantId = $restaurantIds === []
            ? collect()
            : DB::table('restaurants as r')
                ->leftJoin('addresses as ra', 'ra.address_id', '=', 'r.address_id')
                ->leftJoin('barangays as rb', 'rb.barangay_id', '=', 'ra.barangay_id')
                ->leftJoin('cities as rc', 'rc.city_id', '=', 'rb.city_id')
                ->leftJoin('provinces as rp', 'rp.province_id', '=', 'rc.province_id')
                ->whereIn('r.restaurant_id', $restaurantIds)
                ->select([
                    'r.restaurant_id',
                    'r.restaurant_name as live_restaurant_name',
                    'r.branch_name as live_branch_name',
                    'ra.street as pickup_street',
                    'ra.latitude as pickup_latitude',
                    'ra.longitude as pickup_longitude',
                    'rb.barangay_name as pickup_barangay',
                    'rc.city_name as pickup_city',
                    'rp.province_name as pickup_province',
                ])
                ->get()
                ->keyBy('restaurant_id');

        $itemCounts = $orderIds === []
            ? collect()
            : DB::table('order_items')
                ->whereIn('order_id', $orderIds)
                ->selectRaw('order_id, COUNT(*) as line_count, SUM(quantity) as total_qty')
                ->groupBy('order_id')
                ->get()
                ->keyBy('order_id');

        $checkoutIds = $rows->pluck('checkout_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();

        $paymentsByCheckoutId = $checkoutIds === []
            ? collect()
            : DB::table('payments')
                ->whereIn('checkout_id', $checkoutIds)
                ->where('payment_type', 'payment')
                ->orderByDesc('payment_id')
                ->get(['checkout_id', 'payment_method', 'payment_status', 'amount'])
                ->unique('checkout_id')
                ->keyBy('checkout_id');

        $deliveries = $rows->map(function (object $row) use ($itemCounts, $pickupAddressesByRestaurantId, $paymentsByCheckoutId): array {
            $counts = $itemCounts->get((int) $row->order_id);
            $pickupAddr = $pickupAddressesByRestaurantId->get((int) $row->restaurant_id);
            $payment = $row->checkout_id ? $paymentsByCheckoutId->get((int) $row->checkout_id) : null;
            $restaurantName = $pickupAddr
                ? RestaurantBranchService::formatDisplayName((string) $pickupAddr->live_restaurant_name, $pickupAddr->live_branch_name ?? null)
                : $row->restaurant_name;

            $rawPaymentMethod = $payment?->payment_method ?? null;
            $paymentMethod = $rawPaymentMethod === 'cash' ? 'cod' : $rawPaymentMethod;
            $codAmount = ($rawPaymentMethod === 'cash' && ($payment?->payment_status ?? 'pending') === 'pending')
                ? (float) $row->total_amount
                : null;

            $distanceKm = null;
            if (
                $pickupAddr?->pickup_latitude !== null
                && $pickupAddr?->pickup_longitude !== null
                && $row->delivery_latitude !== null
                && $row->delivery_longitude !== null
            ) {
                $meters = DeliveryFeeCalculator::haversineMeters(
                    (float) $pickupAddr->pickup_latitude,
                    (float) $pickupAddr->pickup_longitude,
                    (float) $row->delivery_latitude,
                    (float) $row->delivery_longitude,
                );
                $distanceKm = round($meters / 1000.0, 1);
            }

            return [
                'order_id' => (int) $row->order_id,
                'order_reference' => $row->order_reference,
                'restaurant_id' => (int) $row->restaurant_id,
                'restaurant_name' => $restaurantName,
                'item_count' => (int) ($counts->total_qty ?? $counts->line_count ?? 0),
                'delivery_fee' => (float) $row->delivery_fee,
                'distance_km' => $distanceKm,
                'order_total' => (float) $row->total_amount,
                'payment_method' => $paymentMethod,
                'cod_amount' => $codAmount,
                'pickup_address_text' => $this->formatAddressText(
                    $pickupAddr?->pickup_street,
                    $pickupAddr?->pickup_barangay,
                    $pickupAddr?->pickup_city,
                    $pickupAddr?->pickup_province,
                    $restaurantName,
                ),
                'dropoff_address_text' => $row->delivery_address_text,
                'placed_at' => OrderTimestampFormatter::toManilaIso($row->placed_at),
            ];
        })->all();

        return [
            'deliveries' => $deliveries,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => $lastPage,
            ],
        ];
    }

    /**
     * Return the active rider's current unfinished delivery (or null if none).
     *
     * @return array<string, mixed>|null
     */
    public function getCurrentDelivery(User $user): ?array
    {
        $rider = $this->requireActiveRider($user);
        $this->riderService->refreshOnlineTtlIfOnline((int) $rider->rider_id);

        $row = $this->baseAssignedDeliveryQuery((int) $rider->rider_id)
            ->whereIn('d.delivery_status', ['accepted', 'picked_up'])
            ->orderByRaw('CASE WHEN dbatch.current_stop_seq IS NOT NULL AND (d.pickup_seq = dbatch.current_stop_seq OR d.dropoff_seq = dbatch.current_stop_seq) THEN 0 ELSE 1 END ASC')
            ->orderByDesc('d.accepted_at')
            ->first();

        if (! $row) {
            return null;
        }

        $this->connectService->syncAndGetConnectState((int) $row->order_id);

        $freshRow = $this->baseAssignedDeliveryQuery((int) $rider->rider_id)
            ->where('d.order_id', (int) $row->order_id)
            ->whereIn('d.delivery_status', ['accepted', 'picked_up'])
            ->first();

        return $freshRow ? $this->formatAssignedDelivery($freshRow) : null;
    }

    /**
     * Return a single order assigned to the authenticated rider (404 if not assigned to them).
     *
     * @return array<string, mixed>
     */
    public function getAssignedOrderDetail(User $user, int $orderId): array
    {
        $rider = $this->requireActiveRider($user);
        $riderId = (int) $rider->rider_id;

        $exists = DB::table('deliveries')
            ->where('order_id', $orderId)
            ->where('rider_id', $riderId)
            ->exists();

        if (! $exists) {
            throw new NotFoundHttpException('Delivery not found.');
        }

        $this->connectService->syncAndGetConnectState($orderId);

        $row = $this->baseAssignedDeliveryQuery($riderId)
            ->where('d.order_id', $orderId)
            ->first();

        if (! $row) {
            throw new NotFoundHttpException('Delivery not found.');
        }

        return $this->formatAssignedDelivery($row);
    }

    /**
     * List past (delivered, failed, cancelled) deliveries for the active rider.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function listHistory(User $user, array $filters = []): array
    {
        $rider = $this->requireActiveRider($user);
        $riderId = (int) $rider->rider_id;

        $perPage = max(1, min(50, (int) ($filters['per_page'] ?? 20)));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $status = trim((string) ($filters['status'] ?? ''));
        $search = trim((string) ($filters['search'] ?? ''));

        $baseQuery = DB::table('deliveries as d')
            ->join('orders as o', 'o.order_id', '=', 'd.order_id')
            ->join('restaurants as r', 'r.restaurant_id', '=', 'o.restaurant_id')
            ->leftJoin('rider_reviews as rr', function ($join): void {
                $join->on('rr.order_id', '=', 'o.order_id')
                    ->where('rr.is_visible', '=', 1);
            })
            ->where('d.rider_id', $riderId)
            ->whereIn('d.delivery_status', ['delivered', 'failed', 'cancelled']);

        if ($status !== '' && $status !== 'all' && in_array($status, ['delivered', 'failed', 'cancelled'], true)) {
            $baseQuery->where('d.delivery_status', $status);
        }

        if ($search !== '') {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
            $baseQuery->where(function ($q) use ($like): void {
                $q->where('o.order_reference', 'like', $like)
                    ->orWhere('r.restaurant_name', 'like', $like);
            });
        }

        $total = (int) (clone $baseQuery)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));

        $rows = $baseQuery
            ->select([
                'd.delivery_id',
                'd.order_id',
                'o.order_reference',
                'o.order_status',
                'd.delivery_status',
                'r.restaurant_name',
                'r.branch_name',
                'o.delivery_address_text',
                'o.total_amount',
                'o.delivery_fee',
                'd.rider_compensation',
                'd.cod_amount_collected',
                'd.cod_remittance_status',
                'd.proof_photo',
                'd.recipient_name',
                'd.failure_reason',
                'd.delivered_at',
                'd.failed_at',
                'o.placed_at',
                'rr.rating as customer_rating',
                'rr.comment as customer_comment',
                'rr.created_at as reviewed_at',
            ])
            ->orderByDesc('d.updated_at')
            ->orderByDesc('d.delivery_id')
            ->forPage($page, $perPage)
            ->get();

        $deliveries = $rows->map(static function (object $row): array {
            $earning = (float) $row->rider_compensation;

            return [
                'delivery_id' => (int) $row->delivery_id,
                'order_id' => (int) $row->order_id,
                'order_reference' => $row->order_reference,
                'order_status' => $row->order_status,
                'delivery_status' => $row->delivery_status,
                'restaurant_name' => RestaurantBranchService::formatDisplayName((string) $row->restaurant_name, $row->branch_name ?? null),
                'dropoff_address_text' => $row->delivery_address_text,
                'order_total' => (float) $row->total_amount,
                'rider_earning' => $row->delivery_status === 'delivered' ? round($earning, 2) : 0.0,
                'cod_amount_collected' => $row->cod_amount_collected !== null ? (float) $row->cod_amount_collected : 0.0,
                'cod_remittance_status' => (string) $row->cod_remittance_status,
                'has_proof_photo' => ! empty($row->proof_photo),
                'recipient_name' => $row->recipient_name,
                'failure_reason' => $row->failure_reason,
                'delivered_at' => OrderTimestampFormatter::toManilaIso($row->delivered_at),
                'failed_at' => OrderTimestampFormatter::toManilaIso($row->failed_at),
                'placed_at' => OrderTimestampFormatter::toManilaIso($row->placed_at),
                'customer_rating' => $row->customer_rating !== null ? (int) $row->customer_rating : null,
                'customer_comment' => $row->customer_comment,
                'reviewed_at' => OrderTimestampFormatter::toManilaIso($row->reviewed_at),
            ];
        })->all();

        return [
            'deliveries' => $deliveries,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => $lastPage,
            ],
        ];
    }

    /**
     * Decline / skip an available delivery offer for the authenticated rider only.
     * Persists a durable decline row and records an audit log without modifying orders/deliveries.
     *
     * @return array<string, mixed>
     */
    public function declineDelivery(User $user, int $orderId, Request $request): array
    {
        $rider = $this->requireActiveRider($user);
        $riderId = (int) $rider->rider_id;

        if (! $this->riderService->isOnline($riderId)) {
            abort(403, 'Forbidden: go online to manage delivery offers.');
        }

        $order = DB::table('orders as o')
            ->leftJoin('deliveries as d', 'd.order_id', '=', 'o.order_id')
            ->where('o.order_id', $orderId)
            ->select([
                'o.order_id',
                'o.order_type',
                'o.order_status',
                'd.delivery_id',
                'd.rider_id',
                'd.delivery_status',
            ])
            ->first();

        if (! $order) {
            throw new NotFoundHttpException('Order not found.');
        }

        $isUnassignedOffer = $order->delivery_id === null
            || ($order->rider_id === null && in_array((string) $order->delivery_status, ['pending_assignment', 'offered'], true));

        if ((string) $order->order_type !== 'delivery' || (string) $order->order_status !== 'ready' || ! $isUnassignedOffer) {
            throw new ConflictHttpException('This delivery offer is no longer available.');
        }

        $alreadyDeclined = DB::table('rider_delivery_declines')
            ->where('rider_id', $riderId)
            ->where('order_id', $orderId)
            ->exists();

        if ($alreadyDeclined) {
            return [
                'order_id' => $orderId,
                'declined' => true,
                'already_declined' => true,
            ];
        }

        $now = now();
        $inserted = DB::table('rider_delivery_declines')->insertOrIgnore([
            'rider_id' => $riderId,
            'order_id' => $orderId,
            'declined_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if ($inserted === 0) {
            return [
                'order_id' => $orderId,
                'declined' => true,
                'already_declined' => true,
            ];
        }

        $this->auditLogService->record(
            actorUserId: (int) $user->user_id,
            action: 'rider_delivery_offer_declined',
            entityType: 'orders',
            entityId: $orderId,
            oldValues: null,
            newValues: [
                'rider_id' => $riderId,
                'order_id' => $orderId,
                'persisted' => true,
            ],
            request: $request,
        );

        return [
            'order_id' => $orderId,
            'declined' => true,
            'already_declined' => false,
        ];
    }

    /**
     * Accept a ready, unassigned delivery order (first rider wins).
     *
     * @return array<string, mixed>
     */
    public function acceptDelivery(User $user, int $orderId, Request $request): array
    {
        $rider = $this->requireActiveRider($user);
        $riderId = (int) $rider->rider_id;

        if (! $this->riderService->isOnline($riderId)) {
            abort(403, 'Forbidden: go online before accepting a delivery.');
        }

        DB::transaction(function () use ($user, $rider, $riderId, $orderId, $request): void {
            // Canonical lock order: riders -> delivery_batches -> orders ASC -> deliveries ASC
            DB::table('riders')
                ->where('rider_id', $riderId)
                ->lockForUpdate()
                ->first();

            $order = DB::table('orders')
                ->where('order_id', $orderId)
                ->lockForUpdate()
                ->first();

            if (! $order) {
                throw new NotFoundHttpException('Order not found.');
            }

            if ((int) $order->customer_id === (int) $user->user_id) {
                abort(403, 'Forbidden: riders cannot accept their own orders.');
            }

            $isOwner = DB::table('restaurant_owners')
                ->where('restaurant_id', $order->restaurant_id)
                ->where('user_id', $user->user_id)
                ->exists();
            $isStaff = DB::table('restaurant_staff')
                ->where('restaurant_id', $order->restaurant_id)
                ->where('user_id', $user->user_id)
                ->where('staff_status', 'active')
                ->exists();

            if ($isOwner || $isStaff) {
                abort(403, 'Forbidden: riders cannot accept deliveries from a restaurant they own or work at.');
            }

            if ($this->hasUnfinishedDelivery($riderId)) {
                throw new ConflictHttpException('You already have an unfinished delivery.');
            }

            if ($order->order_type !== 'delivery' || $order->order_status !== 'ready') {
                throw new ConflictHttpException('Order is not ready for delivery assignment.');
            }

            $restaurantAddr = DB::table('restaurants as r')
                ->leftJoin('addresses as a', 'a.address_id', '=', 'r.address_id')
                ->leftJoin('barangays as b', 'b.barangay_id', '=', 'a.barangay_id')
                ->where('r.restaurant_id', $order->restaurant_id)
                ->first(['a.latitude', 'a.longitude', 'b.city_id']);

            $zoneCityId = (int) ($restaurantAddr?->city_id ?? $rider->base_city_id);

            $compSettings = ($this->platformSettingsService ?? app(PlatformSettingsService::class))->getRiderOperationsSettings();
            $compResult = ($this->compensationCalculator ?? app(RiderCompensationCalculator::class))->calculate(
                restaurantLat: $restaurantAddr?->latitude !== null ? (float) $restaurantAddr->latitude : null,
                restaurantLng: $restaurantAddr?->longitude !== null ? (float) $restaurantAddr->longitude : null,
                deliveryLat: $order->delivery_latitude !== null ? (float) $order->delivery_latitude : null,
                deliveryLng: $order->delivery_longitude !== null ? (float) $order->delivery_longitude : null,
                settings: $compSettings,
            );
            $riderCompensation = $compResult['compensation'];

            $existing = DB::table('deliveries')
                ->where('order_id', $orderId)
                ->whereNotIn('delivery_status', ['failed', 'cancelled'])
                ->orderByDesc('delivery_id')
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (
                    $existing->rider_id !== null
                    || ! in_array($existing->delivery_status, ['pending_assignment', 'offered'], true)
                ) {
                    throw new ConflictHttpException('This delivery has already been assigned to another rider.');
                }

                $now = now();
                $previousStatus = (string) $existing->delivery_status;
                try {
                    $batchId = (int) DB::table('delivery_batches')->insertGetId([
                        'rider_id' => $riderId,
                        'zone_city_id' => $zoneCityId,
                        'batch_status' => 'accepted',
                        'dispatch_state' => 'assigned',
                        'dispatch_round' => 1,
                        'route_version' => 1,
                        'current_stop_seq' => 1,
                        'accepted_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                } catch (QueryException $e) {
                    if ($this->isDuplicateKeyException($e)) {
                        throw new ConflictHttpException('You already have an unfinished delivery.');
                    }
                    throw $e;
                }

                DB::table('deliveries')
                    ->where('delivery_id', $existing->delivery_id)
                    ->update([
                        'batch_id' => $batchId,
                        'rider_id' => $riderId,
                        'delivery_status' => 'accepted',
                        'pickup_seq' => 1,
                        'dropoff_seq' => 2,
                        'rider_compensation' => $riderCompensation,
                        'assigned_at' => $existing->assigned_at ?? $now,
                        'accepted_at' => $now,
                        'updated_at' => $now,
                    ]);

                $this->auditLogService->record(
                    actorUserId: (int) $user->user_id,
                    action: 'rider_delivery_accepted',
                    entityType: 'deliveries',
                    entityId: (int) $existing->delivery_id,
                    oldValues: ['delivery_status' => $previousStatus],
                    newValues: [
                        'delivery_status' => 'accepted',
                        'batch_id' => $batchId,
                        'order_id' => $orderId,
                        'rider_id' => $riderId,
                        'rider_compensation' => $riderCompensation,
                    ],
                    request: $request,
                );

                $this->notifyDeliveryAssigned($order, $user);

                return;
            }

            $now = now();
            try {
                $batchId = (int) DB::table('delivery_batches')->insertGetId([
                    'rider_id' => $riderId,
                    'zone_city_id' => $zoneCityId,
                    'batch_status' => 'accepted',
                    'dispatch_state' => 'assigned',
                    'dispatch_round' => 1,
                    'route_version' => 1,
                    'current_stop_seq' => 1,
                    'accepted_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } catch (QueryException $e) {
                if ($this->isDuplicateKeyException($e)) {
                    throw new ConflictHttpException('You already have an unfinished delivery.');
                }
                throw $e;
            }

            try {
                $deliveryId = (int) DB::table('deliveries')->insertGetId([
                    'order_id' => $orderId,
                    'batch_id' => $batchId,
                    'rider_id' => $riderId,
                    'delivery_status' => 'accepted',
                    'pickup_seq' => 1,
                    'dropoff_seq' => 2,
                    'rider_compensation' => $riderCompensation,
                    'assigned_at' => $now,
                    'accepted_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } catch (QueryException $e) {
                if ($this->isDuplicateKeyException($e)) {
                    throw new ConflictHttpException('This delivery has already been assigned to another rider.');
                }
                throw $e;
            }

            $this->auditLogService->record(
                actorUserId: (int) $user->user_id,
                action: 'rider_delivery_accepted',
                entityType: 'deliveries',
                entityId: $deliveryId,
                oldValues: ['delivery_status' => null],
                newValues: [
                    'delivery_status' => 'accepted',
                    'batch_id' => $batchId,
                    'order_id' => $orderId,
                    'rider_id' => $riderId,
                    'rider_compensation' => $riderCompensation,
                ],
                request: $request,
            );

            $this->notifyDeliveryAssigned($order, $user);
        });

        $row = $this->baseAssignedDeliveryQuery($riderId)
            ->where('d.order_id', $orderId)
            ->first();

        return $this->formatAssignedDelivery($row);
    }

    /**
     * Mark an accepted delivery as picked up (order_status -> out_for_delivery).
     *
     * @return array<string, mixed>
     */
    public function markPickedUp(User $user, int $orderId, Request $request): array
    {
        $rider = $this->requireActiveRider($user);
        $riderId = (int) $rider->rider_id;

        $delivery = DB::table('deliveries')
            ->where('order_id', $orderId)
            ->where('rider_id', $riderId)
            ->first(['delivery_id']);

        if (! $delivery) {
            throw new NotFoundHttpException('Delivery not found.');
        }

        throw new ConflictHttpException(
            'Direct pickup bypass is disabled. Mark arrival at stop 1 (POST /api/rider/route/stops/1/arrive) and verify the pickup code (POST /api/rider/route/stops/1/pickup).'
        );
    }

    /**
     * Mark an out_for_delivery order as delivered, capture POD metadata, and record COD collection.
     *
     * @param  array<string, mixed>  $pod
     * @return array<string, mixed>
     */
    public function markDelivered(
        User $user,
        int $orderId,
        mixed $collectedAmount,
        Request $request,
        array $pod = [],
        ?int $expectedRouteVersion = null,
    ): array
    {
        $rider = $this->requireActiveRider($user);
        $riderId = (int) $rider->rider_id;

        $recipientName = isset($pod['recipient_name']) ? trim((string) $pod['recipient_name']) : null;
        if ($recipientName === '') {
            $recipientName = null;
        }
        if ($recipientName !== null && mb_strlen($recipientName) > 150) {
            throw ValidationException::withMessages([
                'recipient_name' => ['Recipient name must not exceed 150 characters.'],
            ]);
        }

        $deliveryNotes = isset($pod['delivery_notes']) ? trim((string) $pod['delivery_notes']) : null;
        if ($deliveryNotes === '') {
            $deliveryNotes = null;
        }
        if ($deliveryNotes !== null && mb_strlen($deliveryNotes) > 1000) {
            throw ValidationException::withMessages([
                'delivery_notes' => ['Delivery notes must not exceed 1000 characters.'],
            ]);
        }

        $proofLat = isset($pod['proof_latitude']) && is_numeric($pod['proof_latitude'])
            ? (float) $pod['proof_latitude']
            : null;
        $proofLng = isset($pod['proof_longitude']) && is_numeric($pod['proof_longitude'])
            ? (float) $pod['proof_longitude']
            : null;

        $storedProofPath = null;
        $proofPhoto = $pod['proof_photo'] ?? null;
        if (! ($proofPhoto instanceof UploadedFile) && (bool) config('salo.uploads.delivery_proof_required', false)) {
            throw ValidationException::withMessages([
                'proof_photo' => ['Delivery confirmation photo is required.'],
            ]);
        }

        if ($proofPhoto instanceof UploadedFile) {
            $riderName = trim(((string) ($user->first_name ?? '')).' '.((string) ($user->last_name ?? '')));
            $stored = $this->fileStorageService->storePrivateFileForPurpose(
                file: $proofPhoto,
                purpose: StoragePurpose::DELIVERY_CONFIRMATION,
                ownerContext: [
                    'rider_user_id' => (int) $user->user_id,
                    'rider_name' => $riderName !== '' ? $riderName : 'Rider',
                    'month' => now()->format('Y-m'),
                    'order_id' => $orderId,
                ],
                localDirectory: "deliveries/{$orderId}/proof",
                fieldName: 'proof_photo',
                imagesOnly: true,
            );
            $storedProofPath = $stored['path'];
        }

        try {
            DB::transaction(function () use (
                $user,
                $riderId,
                $orderId,
                $collectedAmount,
                $request,
                $recipientName,
                $deliveryNotes,
                $proofLat,
                $proofLng,
                $storedProofPath,
                $expectedRouteVersion,
            ): void {
                $activeBatchId = DB::table('delivery_batches')
                    ->where('rider_id', $riderId)
                    ->whereIn('batch_status', ['accepted', 'in_progress', 'paused_emergency'])
                    ->orderByDesc('batch_id')
                    ->value('batch_id');

                $activeBatch = $activeBatchId !== null
                    ? DB::table('delivery_batches')->where('batch_id', (int) $activeBatchId)->lockForUpdate()->first()
                    : null;
                if (
                    $activeBatch
                    && ((int) $activeBatch->rider_id !== $riderId || ! in_array((string) $activeBatch->batch_status, ['accepted', 'in_progress', 'paused_emergency'], true))
                ) {
                    $activeBatch = null;
                }

                $order = DB::table('orders')->where('order_id', $orderId)->lockForUpdate()->first();
                if (! $order) {
                    throw new NotFoundHttpException('Delivery not found.');
                }

                $delivery = $this->lockActiveDeliveryForOrder($orderId, $riderId);

                if ($activeBatch && (int) $activeBatch->batch_id === (int) $delivery->batch_id) {
                    if ($expectedRouteVersion === null || $expectedRouteVersion < 1) {
                        throw ValidationException::withMessages([
                            'expected_route_version' => ['The expected_route_version field is required for an active route batch.'],
                        ]);
                    }
                    if ((int) $activeBatch->route_version !== $expectedRouteVersion) {
                        throw new RouteVersionChangedException($expectedRouteVersion, (int) $activeBatch->route_version);
                    }
                    if ((string) $activeBatch->batch_status === 'paused_emergency') {
                        throw new DispatchConflictException(
                            'BATCH_PAUSED_EMERGENCY',
                            'This batch is currently paused due to an emergency. Route actions are disabled until an administrator resolves it.'
                        );
                    }
                    if ($delivery->dropoff_seq === null || (int) $activeBatch->current_stop_seq !== (int) $delivery->dropoff_seq) {
                        throw new ConflictHttpException(
                            "Cannot mark delivered for order {$orderId} while current_stop_seq is {$activeBatch->current_stop_seq}."
                        );
                    }
                }

                if ($delivery->delivery_status !== 'picked_up' || $order->order_status !== 'customer_reached') {
                    throw new ConflictHttpException(
                        "Cannot mark delivered from delivery status '{$delivery->delivery_status}' and order status '{$order->order_status}'. Customer must be reached first."
                    );
                }

                $payment = DB::table('payment_allocations as pa')
                    ->join('payments as p', 'p.payment_id', '=', 'pa.payment_id')
                    ->where('pa.order_id', $orderId)
                    ->where('pa.allocation_type', 'order_payment')
                    ->lockForUpdate()
                    ->select(['p.payment_id', 'p.payment_method', 'p.payment_status', 'p.amount'])
                    ->first();

                $now = now();
                $deliveryUpdates = [
                    'delivery_status' => 'delivered',
                    'delivered_at' => $now,
                    'updated_at' => $now,
                ];
                if ($recipientName !== null) {
                    $deliveryUpdates['recipient_name'] = $recipientName;
                }
                if ($deliveryNotes !== null) {
                    $deliveryUpdates['delivery_notes'] = $deliveryNotes;
                }
                if ($storedProofPath !== null) {
                    $deliveryUpdates['proof_photo'] = $storedProofPath;
                }
                if ($proofLat !== null && $proofLng !== null) {
                    $deliveryUpdates['proof_latitude'] = $proofLat;
                    $deliveryUpdates['proof_longitude'] = $proofLng;
                }
                if ($storedProofPath !== null || $recipientName !== null) {
                    $deliveryUpdates['proof_captured_at'] = $now;
                }

                $oldAudit = ['delivery_status' => 'picked_up', 'order_status' => 'out_for_delivery'];
                $newAudit = ['delivery_status' => 'delivered', 'order_status' => 'completed'];
                if ($recipientName !== null) {
                    $newAudit['recipient_name'] = $recipientName;
                }
                if ($storedProofPath !== null) {
                    $newAudit['has_proof_photo'] = true;
                }

                if ($payment && $payment->payment_method === 'cash' && $payment->payment_status === 'pending') {
                    $effectiveCollected = ($collectedAmount === null || $collectedAmount === '' || ! is_numeric($collectedAmount))
                        ? $payment->amount
                        : $collectedAmount;

                    $expectedCents = Money::parseStrictCents((string) $payment->amount);
                    $receivedCents = Money::parseStrictCents((string) $effectiveCollected);
                    if ($receivedCents <= 0 || $receivedCents !== $expectedCents) {
                        throw ValidationException::withMessages([
                            'collected_amount' => [
                                'Collected amount must exactly match the COD payment amount ('
                                .number_format((float) $payment->amount, 2, '.', '')
                                .').',
                            ],
                        ]);
                    }

                    $deliveryUpdates['cod_amount_collected'] = $payment->amount;
                    $deliveryUpdates['cod_collected_at'] = $now;
                    $deliveryUpdates['cod_remittance_status'] = 'confirmed';

                    DB::table('payments')
                        ->where('payment_id', $payment->payment_id)
                        ->where('payment_method', 'cash')
                        ->where('payment_status', 'pending')
                        ->update([
                            'payment_status' => 'paid',
                            'paid_at' => $now,
                            'updated_at' => $now,
                        ]);

                    $oldAudit['payment_status'] = 'pending';
                    $newAudit['payment_status'] = 'paid';
                }

                DB::table('deliveries')
                    ->where('delivery_id', $delivery->delivery_id)
                    ->update($deliveryUpdates);

                DB::table('orders')
                    ->where('order_id', $orderId)
                    ->update([
                        'order_status' => 'completed',
                        'completed_at' => $now,
                        'updated_at' => $now,
                    ]);

                ($this->routeExecutionService ?? app(RouteExecutionService::class))
                    ->advanceToNextActiveStopOrSyncTerminal($delivery->batch_id ? (int) $delivery->batch_id : null, true);

                $this->ownerInventoryService->deductStockForOrderIfConfigured($orderId, (int) $user->user_id);

                $this->auditLogService->record(
                    actorUserId: (int) $user->user_id,
                    action: 'rider_delivery_delivered',
                    entityType: 'deliveries',
                    entityId: (int) $delivery->delivery_id,
                    oldValues: $oldAudit,
                    newValues: $newAudit,
                    request: $request,
                );

                $riderFirstName = trim((string) ($user->first_name ?? '')) ?: 'Your rider';
                $this->notificationService->notifyUser(
                    userId: (int) $order->customer_id,
                    workspace: 'customer',
                    type: 'order_delivered',
                    title: "Order {$order->order_reference} delivered",
                    body: "Your order from {$order->restaurant_name} has been delivered by {$riderFirstName}.",
                    relatedEntityType: 'order',
                    relatedEntityId: $orderId,
                );

                $arrivedIso = OrderTimestampFormatter::toManilaIso($order->arrived_at ?? null);
                $serverNowIso = OrderTimestampFormatter::toManilaIso($now) ?? $now->toIso8601String();
                $eventDispatcher = $this->orderRealtimeEventDispatcher ?? app(OrderRealtimeEventDispatcher::class);
                DB::afterCommit(static function () use ($orderId, $arrivedIso, $serverNowIso, $eventDispatcher): void {
                    $eventDispatcher->dispatch(new OrderStatusUpdated(
                        orderId: $orderId,
                        orderStatus: 'completed',
                        arrivedAt: $arrivedIso,
                        serverNow: $serverNowIso,
                    ), $orderId);
                });
            });
        } catch (\Throwable $e) {
            if ($storedProofPath !== null) {
                $this->fileStorageService->cleanupStoredPaths(privatePaths: [$storedProofPath]);
            }
            throw $e;
        }

        $row = $this->baseAssignedDeliveryQuery($riderId)->where('d.order_id', $orderId)->first();

        return $this->formatAssignedDelivery($row);
    }

    /**
     * Report a delivery as failed (from accepted or picked_up state) with a mandatory failure reason.
     *
     * @return array<string, mixed>
     */
    public function markFailed(
        User $user,
        int $orderId,
        string $failureReason,
        ?string $deliveryNotes,
        Request $request,
        ?int $expectedRouteVersion = null,
    ): array {
        $rider = $this->requireActiveRider($user);
        $riderId = (int) $rider->rider_id;

        $trimmedReason = trim($failureReason);
        if (mb_strlen($trimmedReason) < 5 || mb_strlen($trimmedReason) > 255) {
            throw ValidationException::withMessages([
                'failure_reason' => ['Failure reason must be between 5 and 255 characters.'],
            ]);
        }

        $trimmedNotes = $deliveryNotes !== null ? trim($deliveryNotes) : null;
        if ($trimmedNotes === '') {
            $trimmedNotes = null;
        }
        if ($trimmedNotes !== null && mb_strlen($trimmedNotes) > 1000) {
            throw ValidationException::withMessages([
                'delivery_notes' => ['Delivery notes must not exceed 1000 characters.'],
            ]);
        }

        DB::transaction(function () use ($user, $riderId, $orderId, $trimmedReason, $trimmedNotes, $request, $expectedRouteVersion): void {
            $activeBatchId = DB::table('delivery_batches')
                ->where('rider_id', $riderId)
                ->whereIn('batch_status', ['accepted', 'in_progress', 'paused_emergency'])
                ->orderByDesc('batch_id')
                ->value('batch_id');

            $activeBatch = $activeBatchId !== null
                ? DB::table('delivery_batches')->where('batch_id', (int) $activeBatchId)->lockForUpdate()->first()
                : null;
            if (
                $activeBatch
                && ((int) $activeBatch->rider_id !== $riderId || ! in_array((string) $activeBatch->batch_status, ['accepted', 'in_progress', 'paused_emergency'], true))
            ) {
                $activeBatch = null;
            }

            $order = DB::table('orders')->where('order_id', $orderId)->lockForUpdate()->first();
            if (! $order) {
                throw new NotFoundHttpException('Delivery not found.');
            }

            $delivery = $this->lockActiveDeliveryForOrder($orderId, $riderId);

            if ($activeBatch && (int) $activeBatch->batch_id === (int) $delivery->batch_id) {
                if ($expectedRouteVersion === null || $expectedRouteVersion < 1) {
                    throw ValidationException::withMessages([
                        'expected_route_version' => ['The expected_route_version field is required for an active route batch.'],
                    ]);
                }
                if ((int) $activeBatch->route_version !== $expectedRouteVersion) {
                    throw new RouteVersionChangedException($expectedRouteVersion, (int) $activeBatch->route_version);
                }
                if ((string) $activeBatch->batch_status === 'paused_emergency') {
                    throw new DispatchConflictException(
                        'BATCH_PAUSED_EMERGENCY',
                        'This batch is currently paused due to an emergency. Route actions are disabled until an administrator resolves it.'
                    );
                }
                if (
                    (int) $activeBatch->current_stop_seq !== (int) ($delivery->pickup_seq ?? 0)
                    && (int) $activeBatch->current_stop_seq !== (int) ($delivery->dropoff_seq ?? 0)
                ) {
                    throw new ConflictHttpException(
                        "Cannot mark failed for order {$orderId} while current_stop_seq is {$activeBatch->current_stop_seq}."
                    );
                }
            }

            if (! in_array($delivery->delivery_status, ['accepted', 'picked_up'], true)
                || ! in_array($order->order_status, ['ready', 'out_for_delivery', 'arrived', 'customer_reached'], true)) {
                throw new ConflictHttpException(
                    "Cannot mark failed from delivery status '{$delivery->delivery_status}' and order status '{$order->order_status}'."
                );
            }

            $now = now();
            $oldDeliveryStatus = (string) $delivery->delivery_status;
            $oldOrderStatus = (string) $order->order_status;

            $deliveryUpdates = [
                'delivery_status' => 'failed',
                'failed_at' => $now,
                'failure_reason' => $trimmedReason,
                'cod_remittance_status' => 'not_applicable',
                'updated_at' => $now,
            ];
            if ($trimmedNotes !== null) {
                $deliveryUpdates['delivery_notes'] = $trimmedNotes;
            }

            DB::table('deliveries')
                ->where('delivery_id', $delivery->delivery_id)
                ->update($deliveryUpdates);

            DB::table('orders')
                ->where('order_id', $orderId)
                ->update([
                    'order_status' => 'failed',
                    'updated_at' => $now,
                ]);

            ($this->routeExecutionService ?? app(RouteExecutionService::class))
                ->advanceToNextActiveStopOrSyncTerminal($delivery->batch_id ? (int) $delivery->batch_id : null, true);

            $this->auditLogService->record(
                actorUserId: (int) $user->user_id,
                action: 'rider_delivery_failed',
                entityType: 'deliveries',
                entityId: (int) $delivery->delivery_id,
                oldValues: ['delivery_status' => $oldDeliveryStatus, 'order_status' => $oldOrderStatus],
                newValues: [
                    'delivery_status' => 'failed',
                    'order_status' => 'failed',
                    'failure_reason' => $trimmedReason,
                ],
                reason: $trimmedReason,
                request: $request,
            );

            $this->notificationService->notifyUser(
                userId: (int) $order->customer_id,
                workspace: 'customer',
                type: 'order_delivery_failed',
                title: "Delivery failed for {$order->order_reference}",
                body: "Your delivery could not be completed: {$trimmedReason}",
                relatedEntityType: 'order',
                relatedEntityId: $orderId,
            );

            $recipientIds = $this->notificationService->resolveRestaurantOrderHandlerUserIds((int) $order->restaurant_id);
            $this->notificationService->notifyUsers(
                userIds: $recipientIds,
                workspace: 'restaurant',
                type: 'order_delivery_failed',
                title: "Delivery failed for {$order->order_reference}",
                body: "Rider reported a failed delivery: {$trimmedReason}",
                relatedEntityType: 'order',
                relatedEntityId: $orderId,
            );
        });

        $row = $this->baseAssignedDeliveryQuery($riderId)->where('d.order_id', $orderId)->first();

        return $this->formatAssignedDelivery($row);
    }

    public function streamProofPhoto(User $user, int $orderId): Response
    {
        return $this->streamAuthorizedProof($user, $orderId, 'rider');
    }

    public function streamProofPhotoForCustomer(User $user, int $orderId): Response
    {
        return $this->streamAuthorizedProof($user, $orderId, 'customer');
    }

    public function streamProofPhotoForAdmin(User $user, int $orderId): Response
    {
        return $this->streamAuthorizedProof($user, $orderId, 'admin');
    }

    private function streamAuthorizedProof(User $user, int $orderId, string $roleScope): Response
    {
        $row = DB::table('deliveries as d')
            ->join('orders as o', 'o.order_id', '=', 'd.order_id')
            ->where('d.order_id', $orderId)
            ->first(['d.delivery_id', 'd.rider_id', 'd.proof_photo', 'o.customer_id']);

        if (! $row || empty($row->proof_photo)) {
            throw new NotFoundHttpException('Proof of delivery photo not found.');
        }

        $authorized = false;
        if ($roleScope === 'admin') {
            $authorized = $user->user_role === 'admin';
        } elseif ($roleScope === 'customer') {
            $authorized = (int) $row->customer_id === (int) $user->user_id;
        } elseif ($roleScope === 'rider') {
            $rider = $this->requireActiveRider($user);
            $authorized = (int) $row->rider_id === (int) $rider->rider_id;
        }

        if (! $authorized) {
            $this->auditLogService->recordPrivateFileAccess((int) $user->user_id, 'deliveries', (int) $row->delivery_id, false, request());
            abort(403, 'Forbidden: you do not have access to this delivery confirmation photo.');
        }

        $this->auditLogService->recordPrivateFileAccess((int) $user->user_id, 'deliveries', (int) $row->delivery_id, true, request());

        $path = (string) $row->proof_photo;
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            'jpg', 'jpeg' => 'image/jpeg',
            default => '',
        };

        return $this->fileStorageService->streamPrivateStoredFile($path, basename($path), $mime);
    }

    private function notifyDeliveryAssigned(object $order, User $riderUser): void
    {
        $riderFirstName = trim((string) ($riderUser->first_name ?? '')) ?: 'A rider';
        $orderId = (int) $order->order_id;
        $orderRef = (string) $order->order_reference;
        $restaurantName = (string) $order->restaurant_name;

        $this->notificationService->notifyUser(
            userId: (int) $order->customer_id,
            workspace: 'customer',
            type: 'delivery_rider_assigned',
            title: "Rider assigned to {$orderRef}",
            body: "{$riderFirstName} accepted your delivery from {$restaurantName}.",
            relatedEntityType: 'order',
            relatedEntityId: $orderId,
        );

        $recipientIds = $this->notificationService->resolveRestaurantOrderHandlerUserIds((int) $order->restaurant_id);
        $this->notificationService->notifyUsers(
            userIds: $recipientIds,
            workspace: 'restaurant',
            type: 'delivery_rider_assigned',
            title: "Rider assigned to {$orderRef}",
            body: "{$riderFirstName} accepted delivery for order {$orderRef}.",
            relatedEntityType: 'order',
            relatedEntityId: $orderId,
        );
    }

    private function lockActiveDeliveryForOrder(int $orderId, int $riderId): object
    {
        $activeDeliveries = DB::table('deliveries')
            ->where('order_id', $orderId)
            ->whereNotIn('delivery_status', ['failed', 'cancelled'])
            ->orderByDesc('delivery_id')
            ->lockForUpdate()
            ->get();

        if ($activeDeliveries->count() > 1) {
            throw new ConflictHttpException('Ambiguous active delivery records detected for this order.');
        }

        $delivery = $activeDeliveries->first();
        if (! $delivery) {
            $hadTerminalOwnedDelivery = DB::table('deliveries')
                ->where('order_id', $orderId)
                ->where('rider_id', $riderId)
                ->whereIn('delivery_status', ['failed', 'cancelled'])
                ->lockForUpdate()
                ->exists();

            if ($hadTerminalOwnedDelivery) {
                throw new ConflictHttpException('No active delivery found for this order; delivery is already in a terminal state.');
            }

            throw new NotFoundHttpException('Delivery not found.');
        }

        if ((int) $delivery->rider_id !== $riderId) {
            throw new NotFoundHttpException('Delivery not found.');
        }

        return $delivery;
    }

    private function hasUnfinishedDelivery(int $riderId): bool
    {
        return DB::table('riders')
            ->where('rider_id', $riderId)
            ->where(function ($query) use ($riderId): void {
                $query->whereExists(function ($sub) use ($riderId): void {
                    $sub->select(DB::raw(1))
                        ->from('delivery_batches')
                        ->where('rider_id', $riderId)
                        ->whereIn('batch_status', ['offered', 'accepted', 'in_progress', 'paused_emergency']);
                })->orWhereExists(function ($sub) use ($riderId): void {
                    $sub->select(DB::raw(1))
                        ->from('deliveries')
                        ->where('rider_id', $riderId)
                        ->whereIn('delivery_status', ['accepted', 'picked_up', 'in_transit']);
                });
            })
            ->exists();
    }

    private function baseAssignedDeliveryQuery(int $riderId)
    {
        return DB::table('deliveries as d')
            ->join('orders as o', 'o.order_id', '=', 'd.order_id')
            ->join('restaurants as r', 'r.restaurant_id', '=', 'o.restaurant_id')
            ->leftJoin('delivery_batches as dbatch', 'dbatch.batch_id', '=', 'd.batch_id')
            ->leftJoin('addresses as ra', 'ra.address_id', '=', 'r.address_id')
            ->leftJoin('barangays as rb', 'rb.barangay_id', '=', 'ra.barangay_id')
            ->leftJoin('cities as rc', 'rc.city_id', '=', 'rb.city_id')
            ->leftJoin('provinces as rp', 'rp.province_id', '=', 'rc.province_id')
            ->leftJoin('users as cu', 'cu.user_id', '=', 'o.customer_id')
            ->where('d.rider_id', $riderId)
            ->select([
                'd.delivery_id',
                'd.order_id',
                'd.batch_id',
                'd.pickup_seq',
                'd.dropoff_seq',
                'd.pickup_arrived_at',
                'dbatch.batch_status',
                'dbatch.route_version',
                'dbatch.current_stop_seq',
                'd.rider_id',
                'd.delivery_status',
                'd.rider_compensation',
                'd.cod_amount_collected',
                'd.cod_collected_at',
                'd.cod_remittance_status',
                'd.assigned_at',
                'd.accepted_at',
                'd.picked_up_at',
                'd.delivered_at',
                'd.failed_at',
                'd.failure_reason',
                'd.proof_photo',
                'd.recipient_name',
                'd.proof_captured_at',
                'd.delivery_notes as proof_delivery_notes',
                'o.order_reference',
                'o.order_status',
                'o.order_type',
                'o.restaurant_id',
                'r.restaurant_name',
                'r.branch_name',
                'o.customer_name',
                'o.delivery_phone',
                'cu.phone_number as customer_phone',
                'o.delivery_recipient_name',
                'o.delivery_address_text',
                'o.delivery_latitude as dropoff_latitude',
                'o.delivery_longitude as dropoff_longitude',
                'o.delivery_notes',
                'o.subtotal_amount',
                'o.delivery_fee',
                'o.total_amount',
                'o.placed_at',
                'ra.street as pickup_street',
                'ra.latitude as pickup_latitude',
                'ra.longitude as pickup_longitude',
                'rb.barangay_name as pickup_barangay',
                'rc.city_name as pickup_city',
                'rp.province_name as pickup_province',
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatAssignedDelivery(object $row): array
    {
        $orderId = (int) $row->order_id;
        $items = DB::table('order_items')
            ->where('order_id', $orderId)
            ->orderBy('order_item_id')
            ->get(['order_item_id', 'item_name', 'quantity', 'unit_price', 'line_total'])
            ->map(fn ($it) => [
                'order_item_id' => (int) $it->order_item_id,
                'item_name' => $it->item_name,
                'quantity' => (int) $it->quantity,
                'unit_price' => (float) $it->unit_price,
                'line_total' => (float) $it->line_total,
            ])
            ->values()
            ->all();

        $payment = DB::table('payment_allocations as pa')
            ->join('payments as p', 'p.payment_id', '=', 'pa.payment_id')
            ->where('pa.order_id', $orderId)
            ->where('pa.allocation_type', 'order_payment')
            ->select(['p.payment_method', 'p.payment_status', 'p.amount', 'p.paid_at'])
            ->first();

        $paymentMethod = $payment?->payment_method === 'cash' ? 'cod' : ($payment?->payment_method ?? 'cod');
        $paymentStatus = $payment?->payment_status ?? 'pending';
        $requiresCod = $payment?->payment_method === 'cash' && $paymentStatus === 'pending';

        $restaurantDisplayName = RestaurantBranchService::formatDisplayName((string) $row->restaurant_name, $row->branch_name ?? null);
        $connectState = $this->connectService->getConnectStateForOrder($orderId);
        $orderEnded = in_array((string) $row->order_status, ['delivered', 'completed', 'cancelled', 'failed', 'rejected'], true)
            || in_array((string) $row->delivery_status, ['delivered', 'failed', 'cancelled'], true);
        $riderUserId = (int) (DB::table('riders')->where('rider_id', $row->rider_id)->value('user_id') ?? 0);
        $unreadMessages = $riderUserId > 0
            ? app(ConversationService::class)->countUnreadForUser($orderId, $riderUserId)
            : 0;

        return [
            'delivery_id' => (int) $row->delivery_id,
            'order_id' => $orderId,
            'order_reference' => $row->order_reference,
            'order_status' => $row->order_status,
            'delivery_status' => $row->delivery_status,
            'restaurant_id' => (int) $row->restaurant_id,
            'restaurant_name' => $restaurantDisplayName,
            'pickup_address_text' => $this->formatAddressText(
                $row->pickup_street,
                $row->pickup_barangay,
                $row->pickup_city,
                $row->pickup_province,
                $restaurantDisplayName,
            ),
            'pickup_latitude' => $row->pickup_latitude !== null ? (float) $row->pickup_latitude : null,
            'pickup_longitude' => $row->pickup_longitude !== null ? (float) $row->pickup_longitude : null,
            'dropoff_address_text' => $row->delivery_address_text,
            'dropoff_latitude' => $row->dropoff_latitude !== null ? (float) $row->dropoff_latitude : null,
            'dropoff_longitude' => $row->dropoff_longitude !== null ? (float) $row->dropoff_longitude : null,
            'delivery_notes' => $row->delivery_notes,
            'customer_name' => $row->delivery_recipient_name ?: $row->customer_name,
            'customer_phone' => $orderEnded ? null : ($row->delivery_phone ?: $row->customer_phone),
            'subtotal_amount' => (float) $row->subtotal_amount,
            'delivery_fee' => (float) $row->delivery_fee,
            'rider_compensation' => (float) ($row->rider_compensation ?? 0),
            'order_total' => (float) $row->total_amount,
            'payment_method' => $paymentMethod,
            'payment_status' => $paymentStatus,
            'requires_cod_collection' => $requiresCod,
            'amount_to_collect' => $requiresCod ? (float) $payment->amount : 0.0,
            'cod_amount_collected' => $row->cod_amount_collected !== null ? (float) $row->cod_amount_collected : null,
            'cod_collected_at' => OrderTimestampFormatter::toManilaIso($row->cod_collected_at),
            'cod_remittance_status' => $row->cod_remittance_status,
            'paid_at' => OrderTimestampFormatter::toManilaIso($payment?->paid_at),
            'assigned_at' => OrderTimestampFormatter::toManilaIso($row->assigned_at),
            'accepted_at' => OrderTimestampFormatter::toManilaIso($row->accepted_at),
            'picked_up_at' => OrderTimestampFormatter::toManilaIso($row->picked_up_at),
            'delivered_at' => OrderTimestampFormatter::toManilaIso($row->delivered_at),
            'failed_at' => OrderTimestampFormatter::toManilaIso($row->failed_at ?? null),
            'failure_reason' => $row->failure_reason ?? null,
            'has_proof_photo' => ! empty($row->proof_photo),
            'recipient_name' => $row->recipient_name ?? null,
            'proof_captured_at' => OrderTimestampFormatter::toManilaIso($row->proof_captured_at ?? null),
            'proof_delivery_notes' => $row->proof_delivery_notes ?? null,
            'placed_at' => OrderTimestampFormatter::toManilaIso($row->placed_at),
            'items' => $items,
            'arrived_at' => $connectState['arrived_at'],
            'call_attempts' => $connectState['call_attempts'],
            'max_strikes' => $connectState['max_strikes'],
            'last_call_resolved_at' => $connectState['last_call_resolved_at'],
            'cooldown_ends_at' => $connectState['cooldown_ends_at'],
            'cancel_available_at' => $connectState['cancel_available_at'],
            'cancel_reason' => $connectState['cancel_reason'],
            'pending_call' => $connectState['pending_call'],
            'active_waiting_request' => $connectState['active_waiting_request'],
            'waiting_requests_count' => $connectState['waiting_requests_count'],
            'max_wait_requests' => $connectState['max_wait_requests'],
            'unread_messages_count' => $unreadMessages,
            'server_now' => $connectState['server_now'],
            'batch_summary' => $row->batch_id !== null ? [
                'batch_id' => (int) $row->batch_id,
                'batch_status' => $row->batch_status ?? null,
                'current_stop_seq' => $row->current_stop_seq !== null ? (int) $row->current_stop_seq : 1,
                'total_stops' => max(
                    2,
                    (int) DB::table('deliveries')
                        ->where('batch_id', (int) $row->batch_id)
                        ->whereNotNull('pickup_seq')
                        ->whereNotNull('dropoff_seq')
                        ->count() * 2
                ),
                'route_version' => $row->route_version !== null ? (int) $row->route_version : 1,
            ] : null,
        ];
    }

    private function formatAddressText(
        ?string $street,
        ?string $barangay,
        ?string $city,
        ?string $province,
        string $fallback,
    ): string {
        $formatted = \App\Support\AddressFormatter::format([
            'street' => $street,
            'barangay' => $barangay,
            'city' => $city,
            'province' => $province,
        ]);

        return $formatted !== '' ? $formatted : $fallback;
    }

    private function isDuplicateKeyException(QueryException $e): bool
    {
        $sqlState = $e->errorInfo[0] ?? null;
        $driverCode = $e->errorInfo[1] ?? null;

        return $sqlState === '23000' && (int) $driverCode === 1062;
    }
}

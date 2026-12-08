<?php

namespace App\Features\Riders\Services;

use App\Features\Connect\Events\OrderStatusUpdated;
use App\Features\Connect\Services\OrderConnectService;
use App\Features\Connect\Services\OrderRealtimeEventDispatcher;
use App\Features\Notifications\Services\NotificationService;
use App\Features\Orders\Support\OrderTimestampFormatter;
use App\Features\Riders\Exceptions\RouteVersionChangedException;
use App\Models\User;
use App\Support\AuditLogService;
use App\Support\WorkspaceAccessResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

class RouteExecutionService
{
    private const MAX_CODE_ATTEMPTS_PER_MINUTE = 10;

    public function __construct(
        private readonly WorkspaceAccessResolver $workspaceAccessResolver,
        private readonly RoutePlannerService $routePlannerService,
        private readonly VerificationCodeService $verificationCodeService,
        private readonly OrderConnectService $connectService,
        private readonly AuditLogService $auditLogService,
        private readonly NotificationService $notificationService,
        private readonly OrderRealtimeEventDispatcher $orderRealtimeEventDispatcher,
    ) {}

    /**
     * Record rider arrival at stop 1 (pickup) or stop 2 (drop-off).
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function arriveAtStop(User $user, int $seq, array $payload, Request $request): array
    {
        if (! in_array($seq, [1, 2], true)) {
            throw ValidationException::withMessages([
                'seq' => ['Stop sequence must be 1 (pickup) or 2 (drop-off).'],
            ]);
        }

        $expectedVersion = (int) ($payload['expected_route_version'] ?? 0);
        if ($expectedVersion < 1) {
            throw ValidationException::withMessages([
                'expected_route_version' => ['The expected_route_version field is required and must be at least 1.'],
            ]);
        }

        $rider = $this->workspaceAccessResolver->requireActiveRider($user);
        $riderId = (int) $rider->rider_id;
        $vehicleType = (string) ($rider->vehicle_type ?? 'motorcycle');

        $result = DB::transaction(function () use ($user, $riderId, $seq, $expectedVersion, $payload, $request): array {
            $batch = $this->lockActiveBatchForRider($riderId);
            if (! $batch) {
                throw new NotFoundHttpException('No active route batch found.');
            }

            if ((int) $batch->route_version !== $expectedVersion) {
                throw new RouteVersionChangedException($expectedVersion, (int) $batch->route_version);
            }

            $deliveryOrderId = DB::table('deliveries')
                ->where('batch_id', (int) $batch->batch_id)
                ->where('rider_id', $riderId)
                ->whereIn('delivery_status', ['accepted', 'picked_up'])
                ->orderBy('pickup_seq')
                ->value('order_id');

            $order = $deliveryOrderId !== null
                ? DB::table('orders')->where('order_id', (int) $deliveryOrderId)->lockForUpdate()->first()
                : null;

            $delivery = DB::table('deliveries')
                ->where('batch_id', (int) $batch->batch_id)
                ->where('rider_id', $riderId)
                ->whereIn('delivery_status', ['accepted', 'picked_up'])
                ->orderBy('pickup_seq')
                ->lockForUpdate()
                ->first();

            if (! $delivery) {
                throw new NotFoundHttpException('No active delivery found for this batch.');
            }

            if (! $order) {
                throw new NotFoundHttpException('Order not found.');
            }

            if ((int) $batch->current_stop_seq !== $seq) {
                throw new ConflictHttpException(
                    "Cannot arrive at stop {$seq} while current_stop_seq is {$batch->current_stop_seq}."
                );
            }

            if ($seq === 1) {
                if ($delivery->pickup_arrived_at !== null) {
                    return [
                        'batch_id' => (int) $batch->batch_id,
                        'idempotent_replay' => true,
                    ];
                }

                $now = now();
                DB::table('deliveries')
                    ->where('delivery_id', (int) $delivery->delivery_id)
                    ->update([
                        'pickup_arrived_at' => $now,
                        'updated_at' => $now,
                    ]);

                $this->auditLogService->record(
                    actorUserId: (int) $user->user_id,
                    action: 'rider_pickup_arrived',
                    entityType: 'deliveries',
                    entityId: (int) $delivery->delivery_id,
                    oldValues: ['pickup_arrived_at' => null],
                    newValues: [
                        'batch_id' => (int) $batch->batch_id,
                        'order_id' => (int) $order->order_id,
                        'stop_seq' => 1,
                        'pickup_arrived_at' => $now->toIso8601String(),
                    ],
                    request: $request,
                );

                return [
                    'batch_id' => (int) $batch->batch_id,
                    'idempotent_replay' => false,
                ];
            }

            // Stop 2 (DROPOFF)
            if ($delivery->delivery_status !== 'picked_up') {
                throw new ConflictHttpException('Pickup must be completed before arriving at drop-off.');
            }

            if (in_array((string) $order->order_status, ['arrived', 'customer_reached'], true)) {
                return [
                    'batch_id' => (int) $batch->batch_id,
                    'idempotent_replay' => true,
                ];
            }

            $coordinates = [];
            if (array_key_exists('latitude', $payload)) {
                $coordinates['latitude'] = $payload['latitude'];
            }
            if (array_key_exists('longitude', $payload)) {
                $coordinates['longitude'] = $payload['longitude'];
            }

            $this->connectService->markArrived($user, (int) $order->order_id, $request, $coordinates);

            return [
                'batch_id' => (int) $batch->batch_id,
                'idempotent_replay' => false,
            ];
        });

        return [
            'idempotent_replay' => $result['idempotent_replay'],
            'route' => $this->routePlannerService->buildRouteForBatch($result['batch_id'], $riderId, $vehicleType),
        ];
    }

    /**
     * Verify 4-digit restaurant pickup code and transition stop 1 -> stop 2.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function verifyPickup(User $user, int $seq, array $payload, Request $request): array
    {
        if ($seq !== 1) {
            throw new ConflictHttpException('Pickup verification is only valid at stop 1.');
        }

        $orderId = (int) ($payload['order_id'] ?? 0);
        $pickupCode = trim((string) ($payload['pickup_code'] ?? ''));
        $expectedVersion = (int) ($payload['expected_route_version'] ?? 0);

        if ($orderId < 1 || $expectedVersion < 1 || preg_match('/^\d{4}$/', $pickupCode) !== 1) {
            throw ValidationException::withMessages([
                'pickup_code' => ['order_id, expected_route_version, and a 4-digit pickup_code are required.'],
            ]);
        }

        $rider = $this->workspaceAccessResolver->requireActiveRider($user);
        $riderId = (int) $rider->rider_id;
        $vehicleType = (string) ($rider->vehicle_type ?? 'motorcycle');

        $rateKey = "r2b:pickup:{$riderId}:{$orderId}";
        if (RateLimiter::tooManyAttempts($rateKey, self::MAX_CODE_ATTEMPTS_PER_MINUTE)) {
            $retryAfter = RateLimiter::availableIn($rateKey);
            throw new TooManyRequestsHttpException($retryAfter, 'Too many pickup verification attempts. Please try again shortly.');
        }

        $txOutcome = DB::transaction(function () use ($user, $riderId, $orderId, $pickupCode, $expectedVersion, $rateKey, $request): array {
            $batch = $this->lockActiveBatchForRider($riderId);
            if (! $batch) {
                throw new NotFoundHttpException('No active route batch found.');
            }

            $order = DB::table('orders')
                ->where('order_id', $orderId)
                ->lockForUpdate()
                ->first();

            $delivery = DB::table('deliveries')
                ->where('batch_id', (int) $batch->batch_id)
                ->where('order_id', $orderId)
                ->where('rider_id', $riderId)
                ->lockForUpdate()
                ->first();

            if (! $delivery) {
                throw new NotFoundHttpException('Delivery not found in your active batch.');
            }

            if ((int) $batch->route_version !== $expectedVersion) {
                throw new RouteVersionChangedException($expectedVersion, (int) $batch->route_version);
            }

            if (! $order) {
                throw new NotFoundHttpException('Order not found.');
            }

            if ($delivery->delivery_status === 'picked_up' && (int) $batch->current_stop_seq >= 2) {
                return [
                    'status' => 'idempotent',
                    'batch_id' => (int) $batch->batch_id,
                    'delivery_id' => (int) $delivery->delivery_id,
                ];
            }

            if ((int) $batch->current_stop_seq !== 1) {
                throw new ConflictHttpException("Cannot verify pickup while current_stop_seq is {$batch->current_stop_seq}.");
            }

            if ($delivery->pickup_arrived_at === null) {
                throw new ConflictHttpException('You must mark arrival at the restaurant before verifying pickup.');
            }

            if ($delivery->delivery_status !== 'accepted' || $order->order_status !== 'ready') {
                throw new ConflictHttpException(
                    "Cannot verify pickup from delivery status '{$delivery->delivery_status}' and order status '{$order->order_status}'."
                );
            }

            if (! $this->verificationCodeService->verifyPickupCode($orderId, $pickupCode)) {
                return [
                    'status' => 'invalid_code',
                    'batch_id' => (int) $batch->batch_id,
                    'delivery_id' => (int) $delivery->delivery_id,
                ];
            }

            RateLimiter::clear($rateKey);
            $now = now();

            DB::table('deliveries')
                ->where('delivery_id', (int) $delivery->delivery_id)
                ->update([
                    'delivery_status' => 'picked_up',
                    'picked_up_at' => $now,
                    'updated_at' => $now,
                ]);

            DB::table('orders')
                ->where('order_id', $orderId)
                ->update([
                    'order_status' => 'out_for_delivery',
                    'updated_at' => $now,
                ]);

            DB::table('delivery_batches')
                ->where('batch_id', (int) $batch->batch_id)
                ->update([
                    'batch_status' => 'in_progress',
                    'current_stop_seq' => 2,
                    'route_version' => (int) $batch->route_version + 1,
                    'updated_at' => $now,
                ]);

            $this->auditLogService->record(
                actorUserId: (int) $user->user_id,
                action: 'rider_pickup_verified',
                entityType: 'deliveries',
                entityId: (int) $delivery->delivery_id,
                oldValues: ['delivery_status' => 'accepted', 'order_status' => 'ready', 'current_stop_seq' => 1],
                newValues: [
                    'delivery_status' => 'picked_up',
                    'order_status' => 'out_for_delivery',
                    'batch_id' => (int) $batch->batch_id,
                    'current_stop_seq' => 2,
                ],
                request: $request,
            );

            $riderFirstName = trim((string) ($user->first_name ?? '')) ?: 'Your rider';
            $this->notificationService->notifyUser(
                userId: (int) $order->customer_id,
                workspace: 'customer',
                type: 'order_out_for_delivery',
                title: "Order {$order->order_reference} is out for delivery",
                body: "{$riderFirstName} picked up your order from {$order->restaurant_name} and is on the way.",
                relatedEntityType: 'order',
                relatedEntityId: $orderId,
            );

            return [
                'status' => 'verified',
                'batch_id' => (int) $batch->batch_id,
                'delivery_id' => (int) $delivery->delivery_id,
            ];
        });

        if ($txOutcome['status'] === 'invalid_code') {
            RateLimiter::hit($rateKey, 60);
            $this->auditLogService->record(
                actorUserId: (int) $user->user_id,
                action: 'rider_pickup_code_failed',
                entityType: 'deliveries',
                entityId: $txOutcome['delivery_id'],
                oldValues: null,
                newValues: [
                    'batch_id' => $txOutcome['batch_id'],
                    'order_id' => $orderId,
                    'outcome' => 'invalid_pickup_code',
                ],
                request: $request,
            );

            throw ValidationException::withMessages([
                'pickup_code' => ['Invalid pickup verification code.'],
            ]);
        }

        return [
            'idempotent_replay' => $txOutcome['status'] === 'idempotent',
            'route' => $this->routePlannerService->buildRouteForBatch($txOutcome['batch_id'], $riderId, $vehicleType),
        ];
    }

    /**
     * Verify 4-digit customer delivery PIN and transition arrived -> customer_reached.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function verifyDeliveryPin(User $user, int $orderId, array $payload, Request $request): array
    {
        $deliveryPin = trim((string) ($payload['delivery_pin'] ?? ''));
        $expectedVersion = (int) ($payload['expected_route_version'] ?? 0);

        if ($expectedVersion < 1 || preg_match('/^\d{4}$/', $deliveryPin) !== 1) {
            throw ValidationException::withMessages([
                'delivery_pin' => ['expected_route_version and a 4-digit delivery_pin are required.'],
            ]);
        }

        $rider = $this->workspaceAccessResolver->requireActiveRider($user);
        $riderId = (int) $rider->rider_id;
        $vehicleType = (string) ($rider->vehicle_type ?? 'motorcycle');

        $rateKey = "r2b:pin:{$riderId}:{$orderId}";
        if (RateLimiter::tooManyAttempts($rateKey, self::MAX_CODE_ATTEMPTS_PER_MINUTE)) {
            $retryAfter = RateLimiter::availableIn($rateKey);
            throw new TooManyRequestsHttpException($retryAfter, 'Too many delivery PIN attempts. Please try again shortly.');
        }

        $txOutcome = DB::transaction(function () use ($user, $riderId, $orderId, $deliveryPin, $expectedVersion, $rateKey, $request): array {
            $batch = $this->lockActiveBatchForRider($riderId);
            if (! $batch) {
                throw new NotFoundHttpException('No active route batch found.');
            }

            $order = DB::table('orders')
                ->where('order_id', $orderId)
                ->lockForUpdate()
                ->first();

            $delivery = DB::table('deliveries')
                ->where('batch_id', (int) $batch->batch_id)
                ->where('order_id', $orderId)
                ->where('rider_id', $riderId)
                ->lockForUpdate()
                ->first();

            if (! $delivery) {
                throw new NotFoundHttpException('Delivery not found in your active batch.');
            }

            if ((int) $batch->route_version !== $expectedVersion) {
                throw new RouteVersionChangedException($expectedVersion, (int) $batch->route_version);
            }

            if (! $order) {
                throw new NotFoundHttpException('Order not found.');
            }

            if ((string) $order->order_status === 'customer_reached') {
                return [
                    'status' => 'idempotent',
                    'batch_id' => (int) $batch->batch_id,
                    'delivery_id' => (int) $delivery->delivery_id,
                ];
            }

            if ((int) $batch->current_stop_seq !== 2 || $delivery->delivery_status !== 'picked_up') {
                throw new ConflictHttpException('Pickup must be completed before verifying the customer delivery PIN.');
            }

            if ((string) $order->order_status !== 'arrived') {
                throw new ConflictHttpException('Rider must arrive at the customer drop-off before verifying the delivery PIN.');
            }

            if (! $this->verificationCodeService->verifyDeliveryPin($orderId, $deliveryPin)) {
                return [
                    'status' => 'invalid_pin',
                    'batch_id' => (int) $batch->batch_id,
                    'delivery_id' => (int) $delivery->delivery_id,
                ];
            }

            RateLimiter::clear($rateKey);
            $now = now();

            DB::table('orders')
                ->where('order_id', $orderId)
                ->update([
                    'order_status' => 'customer_reached',
                    'updated_at' => $now,
                ]);

            DB::table('delivery_batches')
                ->where('batch_id', (int) $batch->batch_id)
                ->update([
                    'route_version' => (int) $batch->route_version + 1,
                    'updated_at' => $now,
                ]);

            $this->auditLogService->record(
                actorUserId: (int) $user->user_id,
                action: 'rider_delivery_pin_verified',
                entityType: 'orders',
                entityId: $orderId,
                oldValues: ['order_status' => 'arrived'],
                newValues: [
                    'order_status' => 'customer_reached',
                    'batch_id' => (int) $batch->batch_id,
                    'delivery_id' => (int) $delivery->delivery_id,
                ],
                request: $request,
            );

            $arrivedIso = OrderTimestampFormatter::toManilaIso($order->arrived_at);
            $serverNowIso = OrderTimestampFormatter::toManilaIso($now) ?? $now->toIso8601String();
            $eventDispatcher = $this->orderRealtimeEventDispatcher;
            DB::afterCommit(static function () use ($orderId, $arrivedIso, $serverNowIso, $eventDispatcher): void {
                $eventDispatcher->dispatch(new OrderStatusUpdated(
                    orderId: $orderId,
                    orderStatus: 'customer_reached',
                    arrivedAt: $arrivedIso,
                    serverNow: $serverNowIso,
                ), $orderId);
            });

            return [
                'status' => 'verified',
                'batch_id' => (int) $batch->batch_id,
                'delivery_id' => (int) $delivery->delivery_id,
            ];
        });

        if ($txOutcome['status'] === 'invalid_pin') {
            RateLimiter::hit($rateKey, 60);
            $this->auditLogService->record(
                actorUserId: (int) $user->user_id,
                action: 'rider_delivery_pin_failed',
                entityType: 'orders',
                entityId: $orderId,
                oldValues: null,
                newValues: [
                    'batch_id' => $txOutcome['batch_id'],
                    'delivery_id' => $txOutcome['delivery_id'],
                    'outcome' => 'invalid_delivery_pin',
                ],
                request: $request,
            );

            throw ValidationException::withMessages([
                'delivery_pin' => ['Invalid customer delivery PIN.'],
            ]);
        }

        return [
            'idempotent_replay' => $txOutcome['status'] === 'idempotent',
            'order_id' => $orderId,
            'order_status' => 'customer_reached',
            'route' => $this->routePlannerService->buildRouteForBatch($txOutcome['batch_id'], $riderId, $vehicleType),
        ];
    }

    /**
     * Synchronize batch terminal state when its deliveries reach delivered, failed, or cancelled.
     * Must be called inside the same database transaction as the delivery/order terminal update.
     */
    public function syncBatchTerminalState(?int $batchId): void
    {
        if ($batchId === null || $batchId <= 0) {
            return;
        }

        $batch = DB::table('delivery_batches')
            ->where('batch_id', $batchId)
            ->lockForUpdate()
            ->first();

        if (! $batch || in_array((string) $batch->batch_status, ['completed', 'cancelled', 'expired'], true)) {
            return;
        }

        $hasOpenDelivery = DB::table('deliveries')
            ->where('batch_id', $batchId)
            ->whereNotIn('delivery_status', ['delivered', 'failed', 'cancelled'])
            ->exists();

        if ($hasOpenDelivery) {
            return;
        }

        $hasDelivered = DB::table('deliveries')
            ->where('batch_id', $batchId)
            ->where('delivery_status', 'delivered')
            ->exists();

        $now = now();
        if ($hasDelivered) {
            DB::table('delivery_batches')
                ->where('batch_id', $batchId)
                ->update([
                    'batch_status' => 'completed',
                    'completed_at' => $batch->completed_at ?? $now,
                    'updated_at' => $now,
                ]);
        } else {
            DB::table('delivery_batches')
                ->where('batch_id', $batchId)
                ->update([
                    'batch_status' => 'cancelled',
                    'cancelled_at' => $batch->cancelled_at ?? $now,
                    'updated_at' => $now,
                ]);
        }
    }

    private function lockActiveBatchForRider(int $riderId): ?object
    {
        $batchId = DB::table('delivery_batches')
            ->where('rider_id', $riderId)
            ->whereIn('batch_status', ['accepted', 'in_progress', 'paused_emergency'])
            ->orderByDesc('batch_id')
            ->value('batch_id');

        if ($batchId === null) {
            return null;
        }

        // Lock by PRIMARY KEY to avoid idx_delivery_batches_rider_status <-> PRIMARY deadlock.
        $batch = DB::table('delivery_batches')
            ->where('batch_id', (int) $batchId)
            ->lockForUpdate()
            ->first();

        if (
            ! $batch
            || (int) $batch->rider_id !== $riderId
            || ! in_array((string) $batch->batch_status, ['accepted', 'in_progress', 'paused_emergency'], true)
        ) {
            return null;
        }

        return $batch;
    }
}

<?php

namespace App\Features\Riders\Services;

use App\Features\Connect\Events\OrderStatusUpdated;
use App\Features\Connect\Services\OrderConnectService;
use App\Features\Connect\Services\OrderRealtimeEventDispatcher;
use App\Features\Notifications\Services\NotificationService;
use App\Features\Orders\Support\OrderTimestampFormatter;
use App\Features\Riders\Exceptions\DispatchConflictException;
use App\Features\Riders\Exceptions\RouteVersionChangedException;
use App\Models\User;
use App\Support\AuditLogService;
use App\Support\WorkspaceAccessResolver;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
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
     * Record rider arrival at the current pickup or drop-off stop.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function arriveAtStop(User $user, int $seq, array $payload, Request $request): array
    {
        if ($seq < 1) {
            throw ValidationException::withMessages([
                'seq' => ['Stop sequence must be at least 1.'],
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

            $this->assertBatchNotPausedEmergency($batch);

            $targetLookup = DB::table('deliveries')
                ->where('batch_id', (int) $batch->batch_id)
                ->where('rider_id', $riderId)
                ->where(static function ($q) use ($seq): void {
                    $q->where('pickup_seq', $seq)
                        ->orWhere('dropoff_seq', $seq);
                })
                ->first(['delivery_id', 'order_id']);

            if (! $targetLookup) {
                throw new NotFoundHttpException("Stop {$seq} not found in your active batch.");
            }

            $order = DB::table('orders')
                ->where('order_id', (int) $targetLookup->order_id)
                ->lockForUpdate()
                ->first();

            $delivery = DB::table('deliveries')
                ->where('delivery_id', (int) $targetLookup->delivery_id)
                ->where('batch_id', (int) $batch->batch_id)
                ->where('rider_id', $riderId)
                ->lockForUpdate()
                ->first();

            if (! $delivery) {
                throw new NotFoundHttpException('No active delivery found for this batch.');
            }

            if (! $order) {
                throw new NotFoundHttpException('Order not found.');
            }

            if (in_array((string) $delivery->delivery_status, ['delivered', 'failed', 'cancelled'], true)) {
                throw new ConflictHttpException("Stop {$seq} belongs to a terminal delivery.");
            }

            if ((int) $batch->current_stop_seq !== $seq) {
                throw new ConflictHttpException(
                    "Cannot arrive at stop {$seq} while current_stop_seq is {$batch->current_stop_seq}."
                );
            }

            $isPickupStop = $delivery->pickup_seq !== null && (int) $delivery->pickup_seq === $seq;

            if ($isPickupStop) {
                if ($delivery->delivery_status !== 'accepted') {
                    throw new ConflictHttpException("Pickup stop {$seq} is already completed.");
                }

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
                        'stop_seq' => $seq,
                        'pickup_arrived_at' => $now->toIso8601String(),
                    ],
                    request: $request,
                );

                return [
                    'batch_id' => (int) $batch->batch_id,
                    'idempotent_replay' => false,
                ];
            }

            // Drop-off stop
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
     * Verify 4-digit restaurant pickup code and advance to the next active stop.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function verifyPickup(User $user, int $seq, array $payload, Request $request): array
    {
        if ($seq < 1) {
            throw ValidationException::withMessages([
                'seq' => ['Stop sequence must be at least 1.'],
            ]);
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

        $txOutcome = DB::transaction(function () use ($user, $riderId, $seq, $orderId, $pickupCode, $expectedVersion, $rateKey, $request): array {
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

            $this->assertBatchNotPausedEmergency($batch);

            if (! $order) {
                throw new NotFoundHttpException('Order not found.');
            }

            if ($delivery->pickup_seq === null || (int) $delivery->pickup_seq !== $seq) {
                throw new ConflictHttpException("Stop {$seq} is not the pickup stop for order {$orderId}.");
            }

            if (in_array((string) $delivery->delivery_status, ['delivered', 'failed', 'cancelled'], true)) {
                throw new ConflictHttpException("Stop {$seq} belongs to a terminal delivery.");
            }

            if ((int) $batch->current_stop_seq !== $seq) {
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

            $nextStopSeq = $this->findNextActiveStopSeq((int) $batch->batch_id) ?? ((int) $batch->current_stop_seq + 1);

            DB::table('delivery_batches')
                ->where('batch_id', (int) $batch->batch_id)
                ->update([
                    'batch_status' => 'in_progress',
                    'current_stop_seq' => $nextStopSeq,
                    'route_version' => (int) $batch->route_version + 1,
                    'updated_at' => $now,
                ]);

            $this->auditLogService->record(
                actorUserId: (int) $user->user_id,
                action: 'rider_pickup_verified',
                entityType: 'deliveries',
                entityId: (int) $delivery->delivery_id,
                oldValues: ['delivery_status' => 'accepted', 'order_status' => 'ready', 'current_stop_seq' => $seq],
                newValues: [
                    'delivery_status' => 'picked_up',
                    'order_status' => 'out_for_delivery',
                    'batch_id' => (int) $batch->batch_id,
                    'current_stop_seq' => $nextStopSeq,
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

            $this->assertBatchNotPausedEmergency($batch);

            if (! $order) {
                throw new NotFoundHttpException('Order not found.');
            }

            if ($delivery->dropoff_seq === null || (int) $batch->current_stop_seq !== (int) $delivery->dropoff_seq) {
                throw new ConflictHttpException(
                    "Cannot verify delivery PIN for order {$orderId} while current_stop_seq is {$batch->current_stop_seq}."
                );
            }

            if ((string) $order->order_status === 'customer_reached') {
                return [
                    'status' => 'idempotent',
                    'batch_id' => (int) $batch->batch_id,
                    'delivery_id' => (int) $delivery->delivery_id,
                ];
            }

            if ($delivery->delivery_status !== 'picked_up') {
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
     * Rider-initiated delayed-order unbatch when restaurant wait exceeds threshold
     * and rider already holds at least one picked-up order.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function unbatchDelayedOrder(
        User $user,
        int $seq,
        array $payload,
        Request $request,
        ?CarbonImmutable $now = null,
    ): array {
        if ($seq < 1) {
            throw ValidationException::withMessages([
                'seq' => ['Stop sequence must be at least 1.'],
            ]);
        }

        $orderId = (int) ($payload['order_id'] ?? 0);
        $expectedVersion = (int) ($payload['expected_route_version'] ?? 0);
        $rawNotes = $payload['notes'] ?? null;
        $notes = is_string($rawNotes) && trim($rawNotes) !== '' ? mb_substr(trim($rawNotes), 0, 255) : null;

        if ($orderId < 1 || $expectedVersion < 1) {
            throw ValidationException::withMessages([
                'expected_route_version' => ['order_id and expected_route_version are required.'],
            ]);
        }

        $rider = $this->workspaceAccessResolver->requireActiveRider($user);
        $riderId = (int) $rider->rider_id;
        $vehicleType = (string) ($rider->vehicle_type ?? 'motorcycle');
        $tz = (string) config('app.timezone', 'Asia/Manila');
        $currentNow = ($now ?? CarbonImmutable::now($tz))->setTimezone($tz);
        $thresholdMinutes = max(1, (int) config('salo.dispatch.freshness.max_restaurant_wait_minutes', 10));

        $txOutcome = DB::transaction(function () use (
            $user,
            $riderId,
            $seq,
            $orderId,
            $expectedVersion,
            $notes,
            $currentNow,
            $tz,
            $thresholdMinutes,
            $request
        ): array {
            // Canonical lock hierarchy: riders -> delivery_batches -> orders ASC -> deliveries ASC
            DB::table('riders')
                ->where('rider_id', $riderId)
                ->lockForUpdate()
                ->first();

            $batch = $this->lockActiveBatchForRider($riderId);
            if (! $batch) {
                throw new NotFoundHttpException('No active route batch found.');
            }

            if ((int) $batch->route_version !== $expectedVersion) {
                throw new RouteVersionChangedException($expectedVersion, (int) $batch->route_version);
            }

            $this->assertBatchNotPausedEmergency($batch);

            if ((int) $batch->current_stop_seq !== $seq) {
                throw new ConflictHttpException(
                    "Cannot unbatch stop {$seq} while current_stop_seq is {$batch->current_stop_seq}."
                );
            }

            $batchOrderIds = DB::table('deliveries')
                ->where('batch_id', (int) $batch->batch_id)
                ->orderBy('order_id')
                ->pluck('order_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->sort()
                ->values()
                ->all();

            if ($batchOrderIds === []) {
                throw new NotFoundHttpException('No deliveries found in your active batch.');
            }

            $orders = DB::table('orders')
                ->whereIn('order_id', $batchOrderIds)
                ->orderBy('order_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('order_id');

            $deliveries = DB::table('deliveries')
                ->where('batch_id', (int) $batch->batch_id)
                ->orderBy('delivery_id')
                ->lockForUpdate()
                ->get();

            $targetDelivery = null;
            foreach ($deliveries as $deliv) {
                if ((int) $deliv->order_id === $orderId && (int) $deliv->rider_id === $riderId) {
                    $targetDelivery = $deliv;
                    break;
                }
            }

            if (! $targetDelivery) {
                throw new NotFoundHttpException('Delivery not found in your active batch.');
            }

            if ($targetDelivery->pickup_seq === null || (int) $targetDelivery->pickup_seq !== $seq) {
                throw new ConflictHttpException("Stop {$seq} is not the pickup stop for order {$orderId}.");
            }

            if ($targetDelivery->delivery_status !== 'accepted') {
                throw new ConflictHttpException(
                    "Only pending-pickup deliveries can be unbatched (current status: {$targetDelivery->delivery_status})."
                );
            }

            if ($targetDelivery->pickup_arrived_at === null) {
                throw new ConflictHttpException('You must mark arrival at the restaurant before requesting a delayed unbatch.');
            }

            $arrivedAt = CarbonImmutable::parse((string) $targetDelivery->pickup_arrived_at, $tz);
            $eligibleAfter = $arrivedAt->addMinutes($thresholdMinutes);
            if ($currentNow->lessThanOrEqualTo($eligibleAfter)) {
                throw new ConflictHttpException(
                    "Kitchen delay unbatch is only available after more than {$thresholdMinutes} minutes of waiting."
                );
            }

            $hasOtherPickedUp = false;
            foreach ($deliveries as $deliv) {
                if ((int) $deliv->delivery_id !== (int) $targetDelivery->delivery_id && $deliv->delivery_status === 'picked_up') {
                    $hasOtherPickedUp = true;
                    break;
                }
            }

            if (! $hasOtherPickedUp) {
                throw new ConflictHttpException(
                    'Delayed-order unbatch is only allowed when you already hold at least one picked-up order.'
                );
            }

            $nowStr = $currentNow->toDateTimeString();

            DB::table('deliveries')
                ->where('delivery_id', (int) $targetDelivery->delivery_id)
                ->update([
                    'batch_id' => null,
                    'rider_id' => null,
                    'delivery_status' => 'pending_assignment',
                    'pickup_seq' => null,
                    'dropoff_seq' => null,
                    'pickup_arrived_at' => null,
                    'accepted_at' => null,
                    'updated_at' => $nowStr,
                ]);

            $this->advanceToNextActiveStopOrSyncTerminal((int) $batch->batch_id, true);

            $updatedBatch = DB::table('delivery_batches')
                ->where('batch_id', (int) $batch->batch_id)
                ->first(['route_version', 'current_stop_seq', 'batch_status']);

            $elapsedSeconds = (int) $arrivedAt->diffInSeconds($currentNow);

            $this->auditLogService->record(
                actorUserId: (int) $user->user_id,
                action: 'rider_delayed_order_unbatched',
                entityType: 'deliveries',
                entityId: (int) $targetDelivery->delivery_id,
                oldValues: [
                    'batch_id' => (int) $batch->batch_id,
                    'rider_id' => $riderId,
                    'delivery_status' => 'accepted',
                    'pickup_seq' => (int) $targetDelivery->pickup_seq,
                    'dropoff_seq' => (int) $targetDelivery->dropoff_seq,
                    'route_version' => (int) $batch->route_version,
                ],
                newValues: [
                    'batch_id' => null,
                    'rider_id' => null,
                    'delivery_status' => 'pending_assignment',
                    'elapsed_seconds' => $elapsedSeconds,
                    'notes' => $notes,
                    'remaining_batch_id' => (int) $batch->batch_id,
                    'next_stop_seq' => $updatedBatch ? (int) $updatedBatch->current_stop_seq : null,
                    'new_route_version' => $updatedBatch ? (int) $updatedBatch->route_version : null,
                ],
                reason: $notes,
                request: $request,
            );

            $order = $orders->get($orderId);
            if ($order) {
                $handlerIds = $this->notificationService->resolveRestaurantOrderHandlerUserIds((int) $order->restaurant_id);
                if ($handlerIds !== []) {
                    $this->notificationService->notifyUsers(
                        userIds: $handlerIds,
                        workspace: 'restaurant',
                        type: 'order_unbatched_delayed',
                        title: "Order {$order->order_reference} unassigned due to pickup wait",
                        body: "Rider waited over {$thresholdMinutes} minutes with another picked-up order on board. Order returned to dispatch.",
                        relatedEntityType: 'order',
                        relatedEntityId: $orderId,
                    );
                }
            }

            return [
                'batch_id' => (int) $batch->batch_id,
                'detached_order_id' => $orderId,
                'detached_delivery_id' => (int) $targetDelivery->delivery_id,
                'route_version' => $updatedBatch ? (int) $updatedBatch->route_version : ((int) $batch->route_version + 1),
                'current_stop_seq' => $updatedBatch ? (int) $updatedBatch->current_stop_seq : $seq,
            ];
        }, 3);

        return [
            'detached_order_id' => $txOutcome['detached_order_id'],
            'detached_delivery_id' => $txOutcome['detached_delivery_id'],
            'route_version' => $txOutcome['route_version'],
            'current_stop_seq' => $txOutcome['current_stop_seq'],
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
                    'dispatch_state' => 'closed',
                    'completed_at' => $batch->completed_at ?? $now,
                    'updated_at' => $now,
                ]);
        } else {
            DB::table('delivery_batches')
                ->where('batch_id', $batchId)
                ->update([
                    'batch_status' => 'cancelled',
                    'dispatch_state' => 'closed',
                    'cancelled_at' => $batch->cancelled_at ?? $now,
                    'updated_at' => $now,
                ]);
        }
    }

    /**
     * Advance current_stop_seq and increment route_version when open deliveries remain,
     * or close the batch when all deliveries are terminal.
     * Must be called inside the same database transaction after acquiring delivery_batches lock.
     */
    public function advanceToNextActiveStopOrSyncTerminal(?int $batchId, bool $incrementRouteVersion = true): void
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

        $nextStopSeq = $this->findNextActiveStopSeq($batchId);
        if ($nextStopSeq === null) {
            $this->syncBatchTerminalState($batchId);

            return;
        }

        $updates = [
            'current_stop_seq' => $nextStopSeq,
            'updated_at' => now(),
        ];
        if ($incrementRouteVersion) {
            $updates['route_version'] = (int) $batch->route_version + 1;
        }

        DB::table('delivery_batches')
            ->where('batch_id', $batchId)
            ->update($updates);
    }

    /**
     * Reconcile an unaccepted or active batch after one of its orders is cancelled.
     * Must be called inside the cancellation transaction after acquiring delivery_batches lock.
     */
    public function reconcileBatchAfterOrderCancellation(?int $batchId, int $cancelledOrderId = 0): void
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

        $now = now();

        // Case A: Unaccepted batch (offered / urgent_pool) -> close offer and detach unaffected ready siblings
        if (
            in_array((string) $batch->dispatch_state, ['offered', 'urgent_pool'], true)
            || (string) $batch->batch_status === 'offered'
        ) {
            $deliveries = DB::table('deliveries')
                ->where('batch_id', $batchId)
                ->orderBy('delivery_id')
                ->lockForUpdate()
                ->get(['delivery_id', 'order_id', 'delivery_status']);

            $detachIds = [];
            foreach ($deliveries as $deliv) {
                if (
                    (int) $deliv->order_id !== $cancelledOrderId
                    && in_array((string) $deliv->delivery_status, ['pending_assignment', 'offered'], true)
                ) {
                    $detachIds[] = (int) $deliv->delivery_id;
                }
            }

            if ($detachIds !== []) {
                DB::table('deliveries')
                    ->whereIn('delivery_id', $detachIds)
                    ->update([
                        'batch_id' => null,
                        'rider_id' => null,
                        'delivery_status' => 'pending_assignment',
                        'pickup_seq' => null,
                        'dropoff_seq' => null,
                        'pickup_arrived_at' => null,
                        'accepted_at' => null,
                        'updated_at' => $now,
                    ]);
            }

            DB::table('delivery_batches')
                ->where('batch_id', $batchId)
                ->update([
                    'batch_status' => 'cancelled',
                    'dispatch_state' => 'closed',
                    'rider_id' => null,
                    'offer_expires_at' => null,
                    'cancelled_at' => $batch->cancelled_at ?? $now,
                    'updated_at' => $now,
                ]);

            DB::table('batch_offer_attempts')
                ->where('batch_id', $batchId)
                ->where('attempt_status', 'offered')
                ->update([
                    'attempt_status' => 'cancelled',
                    'responded_at' => $now,
                    'updated_at' => $now,
                ]);

            return;
        }

        // Case B: Accepted / in_progress / paused_emergency -> advance to next active stop or close batch
        $this->advanceToNextActiveStopOrSyncTerminal($batchId, true);
    }

    public function findNextActiveStopSeq(int $batchId): ?int
    {
        $rows = DB::table('deliveries')
            ->where('batch_id', $batchId)
            ->whereIn('delivery_status', ['accepted', 'picked_up'])
            ->get(['delivery_status', 'pickup_seq', 'dropoff_seq']);

        $candidates = [];
        foreach ($rows as $row) {
            if ($row->delivery_status === 'accepted' && $row->pickup_seq !== null) {
                $candidates[] = (int) $row->pickup_seq;
            } elseif ($row->delivery_status === 'picked_up' && $row->dropoff_seq !== null) {
                $candidates[] = (int) $row->dropoff_seq;
            }
        }

        if ($candidates === []) {
            return null;
        }

        return min($candidates);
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

    /**
     * Pause an accepted or in-progress batch due to a rider safety/breakdown emergency.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function reportEmergencyPause(User $user, int $batchId, array $payload, Request $request): array
    {
        $rider = $this->workspaceAccessResolver->requireActiveRider($user);
        $riderId = (int) $rider->rider_id;
        $type = trim((string) ($payload['type'] ?? ''));
        $notes = isset($payload['notes']) && is_string($payload['notes']) && trim($payload['notes']) !== ''
            ? trim($payload['notes'])
            : null;
        $latitude = isset($payload['latitude']) && is_numeric($payload['latitude']) ? (float) $payload['latitude'] : null;
        $longitude = isset($payload['longitude']) && is_numeric($payload['longitude']) ? (float) $payload['longitude'] : null;

        $tz = (string) config('app.timezone', 'Asia/Manila');
        $now = CarbonImmutable::now($tz);
        $nowStr = $now->toDateTimeString();

        $txOutcome = DB::transaction(function () use (
            $user,
            $riderId,
            $batchId,
            $type,
            $notes,
            $latitude,
            $longitude,
            $nowStr,
            $request
        ): array {
            // Canonical lock order: riders -> delivery_batches (PK) -> orders ASC -> deliveries ASC
            DB::table('riders')
                ->where('rider_id', $riderId)
                ->lockForUpdate()
                ->first();

            $batch = DB::table('delivery_batches')
                ->where('batch_id', $batchId)
                ->lockForUpdate()
                ->first();

            if (! $batch) {
                throw new NotFoundHttpException('Delivery batch not found.');
            }

            if ((int) $batch->rider_id !== $riderId) {
                throw new AccessDeniedHttpException('You do not own this delivery batch.');
            }

            if ((string) $batch->batch_status === 'paused_emergency') {
                return [
                    'batch_id' => $batchId,
                    'batch_status' => 'paused_emergency',
                    'route_version' => (int) $batch->route_version,
                    'current_stop_seq' => (int) $batch->current_stop_seq,
                    'already_paused' => true,
                ];
            }

            if (! in_array((string) $batch->batch_status, ['accepted', 'in_progress'], true)) {
                throw new DispatchConflictException(
                    'BATCH_NOT_ACTIVE',
                    'Only accepted or in-progress batches can be paused for an emergency.'
                );
            }

            $batchOrderIds = DB::table('deliveries')
                ->where('batch_id', $batchId)
                ->orderBy('order_id')
                ->pluck('order_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->sort()
                ->values()
                ->all();

            $orders = $batchOrderIds !== []
                ? DB::table('orders')
                    ->whereIn('order_id', $batchOrderIds)
                    ->orderBy('order_id')
                    ->lockForUpdate()
                    ->get(['order_id', 'customer_id', 'order_reference'])
                    ->keyBy('order_id')
                : collect();

            $deliveries = DB::table('deliveries')
                ->where('batch_id', $batchId)
                ->orderBy('delivery_id')
                ->lockForUpdate()
                ->get(['delivery_id', 'order_id', 'delivery_status']);

            $newVersion = (int) $batch->route_version + 1;

            DB::table('delivery_batches')
                ->where('batch_id', $batchId)
                ->update([
                    'batch_status' => 'paused_emergency',
                    'route_version' => $newVersion,
                    'updated_at' => $nowStr,
                ]);

            $activeCount = 0;
            $pickedUpCount = 0;
            $customerNotifications = [];
            foreach ($deliveries as $deliv) {
                $status = (string) $deliv->delivery_status;
                if (in_array($status, ['accepted', 'picked_up', 'in_transit'], true)) {
                    $activeCount++;
                    if ($status === 'picked_up') {
                        $pickedUpCount++;
                    }
                    $order = $orders->get((int) $deliv->order_id);
                    if ($order) {
                        $customerNotifications[] = [
                            'customer_id' => (int) $order->customer_id,
                            'order_id' => (int) $order->order_id,
                            'order_reference' => (string) $order->order_reference,
                        ];
                    }
                }
            }

            $this->auditLogService->record(
                actorUserId: (int) $user->user_id,
                action: 'rider_batch_emergency_paused',
                entityType: 'delivery_batches',
                entityId: $batchId,
                oldValues: [
                    'batch_status' => $batch->batch_status,
                    'route_version' => (int) $batch->route_version,
                ],
                newValues: [
                    'batch_status' => 'paused_emergency',
                    'route_version' => $newVersion,
                    'rider_id' => $riderId,
                    'emergency_type' => $type,
                    'notes' => $notes,
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'active_delivery_count' => $activeCount,
                    'picked_up_count' => $pickedUpCount,
                ],
                reason: $notes ?? $type,
                request: $request,
            );

            $adminIds = $this->notificationService->resolveActiveAdminUserIds();
            if ($adminIds !== []) {
                $this->notificationService->notifyUsers(
                    userIds: $adminIds,
                    workspace: 'admin',
                    type: 'rider_batch_emergency_paused',
                    title: "Emergency pause on Batch #{$batchId}",
                    body: "Rider #{$riderId} reported '{$type}' on Batch #{$batchId} ({$activeCount} active, {$pickedUpCount} picked up).",
                    relatedEntityType: 'delivery_batches',
                    relatedEntityId: $batchId,
                );
            }

            foreach ($customerNotifications as $cn) {
                $this->notificationService->notifyUser(
                    userId: $cn['customer_id'],
                    workspace: 'customer',
                    type: 'delivery_emergency_paused',
                    title: "Delivery delayed for {$cn['order_reference']}",
                    body: 'Your rider reported an emergency and delivery is temporarily paused while support coordinates assistance.',
                    relatedEntityType: 'order',
                    relatedEntityId: $cn['order_id'],
                );
            }

            return [
                'batch_id' => $batchId,
                'batch_status' => 'paused_emergency',
                'route_version' => $newVersion,
                'current_stop_seq' => (int) $batch->current_stop_seq,
                'already_paused' => false,
            ];
        }, 3);

        $availabilityStatus = 'temporarily_unavailable';
        try {
            $state = app(RiderService::class)->markTemporarilyUnavailableAfterEmergency($riderId, $now);
            $availabilityStatus = (string) ($state['status'] ?? 'temporarily_unavailable');
        } catch (\Throwable $e) {
            report($e);
        }

        return array_merge($txOutcome, [
            'availability_status' => $availabilityStatus,
            'emergency_type' => $type,
        ]);
    }

    private function assertBatchNotPausedEmergency(object $batch): void
    {
        if ((string) $batch->batch_status === 'paused_emergency') {
            throw new DispatchConflictException(
                'BATCH_PAUSED_EMERGENCY',
                'This batch is currently paused due to an emergency. Route actions are disabled until an administrator resolves it.'
            );
        }
    }
}

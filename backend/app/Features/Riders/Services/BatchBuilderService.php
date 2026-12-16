<?php

namespace App\Features\Riders\Services;

use App\Features\Orders\Services\DeliveryFeeCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class BatchBuilderService
{
    public function __construct(
        private readonly RoutePlannerService $routePlannerService,
    ) {}

    /**
     * Build and persist non-offered candidate batches (`dispatch_state = 'building'`)
     * for eligible ready delivery orders in the specified city (or all active cities).
     *
     * @return list<array<string, mixed>>
     */
    public function buildCandidateBatches(
        ?int $zoneCityId = null,
        string $vehicleType = 'motorcycle',
        ?CarbonImmutable $now = null,
    ): array {
        $tz = (string) config('app.timezone', 'Asia/Manila');
        $currentNow = ($now ?? CarbonImmutable::now($tz))->setTimezone($tz);

        $eligible = $this->queryEligibleReadyOrders($zoneCityId);
        if ($eligible === []) {
            return [];
        }

        // Partition by zone_city_id; hold orders waiting for a Multi-Cart sibling inside 90s window.
        $byCity = [];
        foreach ($eligible as $order) {
            if ($this->isHeldForMultiCartSibling($order, $currentNow)) {
                continue;
            }
            $byCity[(int) $order['zone_city_id']][] = $order;
        }

        $created = [];
        foreach ($byCity as $cityId => $cityOrders) {
            $groups = $this->partitionOrdersIntoCandidateGroups($cityOrders, $vehicleType, $currentNow);
            foreach ($groups as $group) {
                $persisted = $this->persistCandidateBatch($cityId, $group['orders'], $group['plan']);
                if ($persisted !== null) {
                    $created[] = $persisted;
                }
            }
        }

        return $created;
    }

    /**
     * Lazy 90-second Multi-Cart hold check. Never blocks restaurant readiness.
     *
     * @param  array<string, mixed>  $order
     */
    public function isHeldForMultiCartSibling(array $order, CarbonImmutable $now): bool
    {
        if (empty($order['ready_at']) || empty($order['checkout_id'])) {
            return false;
        }

        if (($order['pickup_lat'] ?? null) === null || ($order['pickup_lng'] ?? null) === null) {
            return false;
        }

        // Missing or fallback customer drop-off coordinates force solo dispatch; never hold for Multi-Cart batching.
        if (
            empty($order['has_verified_dropoff_coords'])
            || ($order['delivery_address_id'] ?? null) === null
            || ! $this->hasValidCoordinates($order['dropoff_lat'] ?? null, $order['dropoff_lng'] ?? null)
        ) {
            return false;
        }

        $holdSeconds = max(0, (int) config('salo.dispatch.same_checkout_hold_seconds', 90));
        if ($holdSeconds === 0) {
            return false;
        }

        $tz = (string) config('app.timezone', 'Asia/Manila');
        $readyAt = CarbonImmutable::parse((string) $order['ready_at'], $tz);
        $holdUntil = $readyAt->addSeconds($holdSeconds);
        if ($now->greaterThanOrEqualTo($holdUntil)) {
            return false;
        }

        $siblings = DB::table('orders as o')
            ->join('restaurants as r', 'r.restaurant_id', '=', 'o.restaurant_id')
            ->leftJoin('addresses as ra', 'ra.address_id', '=', 'r.address_id')
            ->leftJoin('addresses as da', 'da.address_id', '=', 'o.delivery_address_id')
            ->where('o.checkout_id', (int) $order['checkout_id'])
            ->where('o.order_id', '!=', (int) $order['order_id'])
            ->where('o.order_type', 'delivery')
            ->whereIn('o.order_status', ['accepted', 'preparing'])
            ->get([
                'o.order_id',
                'o.delivery_address_id',
                'ra.latitude as pickup_lat',
                'ra.longitude as pickup_lng',
                'da.latitude as dropoff_lat',
                'da.longitude as dropoff_lng',
            ]);

        $maxPickupKm = (float) config('salo.dispatch.max_pickup_spread_km', 1.5);
        $maxDropoffKm = (float) config('salo.dispatch.max_dropoff_spread_km', 3.0);

        foreach ($siblings as $sibling) {
            if (! $this->hasValidCoordinates($sibling->pickup_lat, $sibling->pickup_lng)) {
                continue;
            }

            // Sibling must also have verified, non-fallback customer drop-off coordinates.
            if (
                $sibling->delivery_address_id === null
                || ! $this->hasValidCoordinates($sibling->dropoff_lat, $sibling->dropoff_lng)
            ) {
                continue;
            }

            $pickupKm = DeliveryFeeCalculator::haversineMeters(
                (float) $order['pickup_lat'],
                (float) $order['pickup_lng'],
                (float) $sibling->pickup_lat,
                (float) $sibling->pickup_lng,
            ) / 1000.0;

            if ($pickupKm > $maxPickupKm) {
                continue;
            }

            $dropoffKm = DeliveryFeeCalculator::haversineMeters(
                (float) $order['dropoff_lat'],
                (float) $order['dropoff_lng'],
                (float) $sibling->dropoff_lat,
                (float) $sibling->dropoff_lng,
            ) / 1000.0;

            if ($dropoffKm > $maxDropoffKm) {
                continue;
            }

            return true;
        }

        return false;
    }

    private function hasValidCoordinates(mixed $lat, mixed $lng): bool
    {
        if (! is_numeric($lat) || ! is_numeric($lng)) {
            return false;
        }

        $latF = (float) $lat;
        $lngF = (float) $lng;
        if (! is_finite($latF) || ! is_finite($lngF)) {
            return false;
        }

        if ($latF === 0.0 && $lngF === 0.0) {
            return false;
        }

        return $latF >= -90.0 && $latF <= 90.0 && $lngF >= -180.0 && $lngF <= 180.0;
    }

    /**
     * Query ready delivery orders without an active delivery (`active_order_key IS NULL`).
     *
     * @return list<array<string, mixed>>
     */
    private function queryEligibleReadyOrders(?int $zoneCityId): array
    {
        $query = DB::table('orders as o')
            ->join('restaurants as r', 'r.restaurant_id', '=', 'o.restaurant_id')
            ->leftJoin('addresses as ra', 'ra.address_id', '=', 'r.address_id')
            ->leftJoin('barangays as rb', 'rb.barangay_id', '=', 'ra.barangay_id')
            ->leftJoin('addresses as da', 'da.address_id', '=', 'o.delivery_address_id')
            ->where('o.order_type', 'delivery')
            ->where('o.order_status', 'ready')
            ->whereNotExists(function ($sub): void {
                $sub->select(DB::raw(1))
                    ->from('deliveries as d')
                    ->whereColumn('d.order_id', 'o.order_id')
                    ->where(function ($busy): void {
                        $busy->whereNotNull('d.batch_id')
                            ->orWhereIn('d.delivery_status', ['accepted', 'picked_up', 'in_transit', 'delivered']);
                    });
            });

        if ($zoneCityId !== null) {
            $query->where('rb.city_id', $zoneCityId);
        }

        $rows = $query
            ->orderBy('o.ready_at')
            ->orderBy('o.order_id')
            ->get([
                'o.order_id',
                'o.checkout_id',
                'o.customer_id',
                'o.restaurant_id',
                'o.delivery_address_id',
                'o.ready_at',
                'rb.city_id as zone_city_id',
                'ra.latitude as pickup_lat',
                'ra.longitude as pickup_lng',
                'da.latitude as source_address_lat',
                'da.longitude as source_address_lng',
            ]);

        if ($rows->isEmpty()) {
            return [];
        }

        $orderIds = $rows->pluck('order_id')->map(static fn ($id): int => (int) $id)->all();
        $qtyByOrder = DB::table('order_items')
            ->whereIn('order_id', $orderIds)
            ->groupBy('order_id')
            ->selectRaw('order_id, COALESCE(SUM(quantity), 0) AS total_qty')
            ->pluck('total_qty', 'order_id');

        $result = [];
        foreach ($rows as $row) {
            if ($row->zone_city_id === null) {
                continue;
            }
            $hasVerifiedDropoff = $row->delivery_address_id !== null
                && $this->hasValidCoordinates($row->source_address_lat, $row->source_address_lng);

            $result[] = [
                'order_id' => (int) $row->order_id,
                'checkout_id' => (int) $row->checkout_id,
                'customer_id' => (int) $row->customer_id,
                'restaurant_id' => (int) $row->restaurant_id,
                'delivery_address_id' => $row->delivery_address_id !== null ? (int) $row->delivery_address_id : null,
                'zone_city_id' => (int) $row->zone_city_id,
                'ready_at' => $row->ready_at,
                'pickup_lat' => $row->pickup_lat !== null ? (float) $row->pickup_lat : null,
                'pickup_lng' => $row->pickup_lng !== null ? (float) $row->pickup_lng : null,
                'dropoff_lat' => $hasVerifiedDropoff ? (float) $row->source_address_lat : null,
                'dropoff_lng' => $hasVerifiedDropoff ? (float) $row->source_address_lng : null,
                'has_verified_dropoff_coords' => $hasVerifiedDropoff,
                'total_item_qty' => (int) ($qtyByOrder->get($row->order_id) ?? 0),
            ];
        }

        return $result;
    }

    /**
     * @param  list<array<string, mixed>>  $cityOrders
     * @return list<array{orders: list<array<string, mixed>>, plan: array<string, mixed>}>
     */
    private function partitionOrdersIntoCandidateGroups(
        array $cityOrders,
        string $vehicleType,
        CarbonImmutable $now,
    ): array {
        $maxCap = $this->routePlannerService->vehicleMaxOrders($vehicleType);
        $remaining = $cityOrders;
        $groups = [];

        while ($remaining !== []) {
            $seed = array_shift($remaining);
            $group = [$seed];

            $seedCanBatch = $maxCap > 1
                && $seed['pickup_lat'] !== null
                && $seed['pickup_lng'] !== null
                && $seed['has_verified_dropoff_coords'];

            if ($seedCanBatch) {
                // Prioritize same-checkout siblings first, then closest feasible orders.
                usort($remaining, static function (array $a, array $b) use ($seed): int {
                    $aSame = $a['checkout_id'] === $seed['checkout_id'] ? 0 : 1;
                    $bSame = $b['checkout_id'] === $seed['checkout_id'] ? 0 : 1;
                    if ($aSame !== $bSame) {
                        return $aSame <=> $bSame;
                    }

                    return $a['order_id'] <=> $b['order_id'];
                });

                $kept = [];
                foreach ($remaining as $candidate) {
                    if (count($group) < $maxCap) {
                        $trial = array_merge($group, [$candidate]);
                        if ($this->routePlannerService->planCandidateRoute($trial, $vehicleType, null, $now) !== null) {
                            $group = $trial;
                            continue;
                        }
                    }
                    $kept[] = $candidate;
                }
                $remaining = $kept;
            }

            $plan = $this->routePlannerService->planCandidateRoute($group, $vehicleType, null, $now);
            if ($plan !== null) {
                $groups[] = [
                    'orders' => $group,
                    'plan' => $plan,
                ];
            }
        }

        return $groups;
    }

    /**
     * Persist candidate batch with canonical lock order:
     * orders ASC (FOR UPDATE) -> deliveries ASC (FOR UPDATE) -> INSERT delivery_batches -> INSERT deliveries.
     *
     * @param  list<array<string, mixed>>  $orders
     * @param  array<string, mixed>  $plan
     * @return array<string, mixed>|null
     */
    private function persistCandidateBatch(int $zoneCityId, array $orders, array $plan): ?array
    {
        $orderIds = array_map(static fn (array $o): int => (int) $o['order_id'], $orders);
        sort($orderIds);

        try {
            return DB::transaction(function () use ($zoneCityId, $orderIds, $plan): ?array {
                // 1. Lock orders in ascending order_id order
                $lockedOrders = DB::table('orders')
                    ->whereIn('order_id', $orderIds)
                    ->orderBy('order_id')
                    ->lockForUpdate()
                    ->get(['order_id', 'order_type', 'order_status']);

                if ($lockedOrders->count() !== count($orderIds)) {
                    return null;
                }

                foreach ($lockedOrders as $locked) {
                    if ($locked->order_type !== 'delivery' || $locked->order_status !== 'ready') {
                        return null;
                    }
                }

                // 2. Lock any existing active deliveries for these orders; allow reusing unbatched pending_assignment rows
                $existingActive = DB::table('deliveries')
                    ->whereIn('order_id', $orderIds)
                    ->whereNotNull('active_order_key')
                    ->orderBy('delivery_id')
                    ->lockForUpdate()
                    ->get(['delivery_id', 'order_id', 'batch_id', 'delivery_status'])
                    ->keyBy('order_id');

                foreach ($existingActive as $activeRow) {
                    if ($activeRow->batch_id !== null || $activeRow->delivery_status !== 'pending_assignment') {
                        return null;
                    }
                }

                $now = now();
                $batchId = (int) DB::table('delivery_batches')->insertGetId([
                    'rider_id' => null,
                    'zone_city_id' => $zoneCityId,
                    'batch_status' => 'building',
                    'dispatch_state' => 'building',
                    'dispatch_round' => 1,
                    'route_version' => 1,
                    'current_stop_seq' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                foreach ($orderIds as $orderId) {
                    $seq = $plan['order_sequences'][$orderId] ?? null;
                    if ($seq === null) {
                        throw new \RuntimeException("Missing planned stop sequence for order {$orderId}.");
                    }

                    $reusable = $existingActive->get($orderId);
                    if ($reusable !== null) {
                        DB::table('deliveries')
                            ->where('delivery_id', (int) $reusable->delivery_id)
                            ->update([
                                'batch_id' => $batchId,
                                'rider_id' => null,
                                'delivery_status' => 'pending_assignment',
                                'pickup_seq' => (int) $seq['pickup_seq'],
                                'dropoff_seq' => (int) $seq['dropoff_seq'],
                                'pickup_arrived_at' => null,
                                'rider_pickup_confirmed_at' => null,
                                'restaurant_handoff_confirmed_at' => null,
                                'updated_at' => $now,
                            ]);
                    } else {
                        DB::table('deliveries')->insert([
                            'order_id' => $orderId,
                            'batch_id' => $batchId,
                            'rider_id' => null,
                            'delivery_status' => 'pending_assignment',
                            'pickup_seq' => (int) $seq['pickup_seq'],
                            'dropoff_seq' => (int) $seq['dropoff_seq'],
                            'assigned_at' => null,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }

                return [
                    'batch_id' => $batchId,
                    'zone_city_id' => $zoneCityId,
                    'batch_status' => 'building',
                    'dispatch_state' => 'building',
                    'order_ids' => $orderIds,
                    'plan' => $plan,
                ];
            });
        } catch (QueryException $e) {
            if ($this->isActiveOrderDuplicateKeyException($e)) {
                return null;
            }
            throw $e;
        }
    }

    private function isActiveOrderDuplicateKeyException(QueryException $e): bool
    {
        $sqlState = $e->errorInfo[0] ?? null;
        $driverCode = $e->errorInfo[1] ?? null;

        return $sqlState === '23000'
            && (int) $driverCode === 1062
            && str_contains($e->getMessage(), 'uk_deliveries_active_order');
    }
}

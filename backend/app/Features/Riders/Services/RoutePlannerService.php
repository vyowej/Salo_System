<?php

namespace App\Features\Riders\Services;

use App\Features\Connect\Services\OrderConnectService;
use App\Features\Orders\Services\DeliveryFeeCalculator;
use App\Features\Orders\Support\OrderTimestampFormatter;
use App\Models\User;
use App\Support\RestaurantBranchService;
use App\Support\WorkspaceAccessResolver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class RoutePlannerService
{
    public function __construct(
        private readonly WorkspaceAccessResolver $workspaceAccessResolver,
        private readonly RiderService $riderService,
        private readonly OrderConnectService $connectService,
    ) {}

    /**
     * Build the authenticated rider's current active single-order route.
     *
     * @return array<string, mixed>|null
     */
    public function buildCurrentRoute(User $user): ?array
    {
        $rider = $this->workspaceAccessResolver->requireActiveRider($user);
        $riderId = (int) $rider->rider_id;

        $this->riderService->refreshOnlineTtlIfOnline($riderId);

        $batch = DB::table('delivery_batches as b')
            ->leftJoin('cities as c', 'c.city_id', '=', 'b.zone_city_id')
            ->where('b.rider_id', $riderId)
            ->whereIn('b.batch_status', ['accepted', 'in_progress', 'paused_emergency'])
            ->orderByDesc('b.batch_id')
            ->select([
                'b.batch_id',
                'b.rider_id',
                'b.zone_city_id',
                'c.city_name as zone_city_name',
                'b.batch_status',
                'b.route_version',
                'b.current_stop_seq',
                'b.accepted_at',
            ])
            ->first();

        if (! $batch) {
            return null;
        }

        $rows = $this->loadBatchDeliveryRows((int) $batch->batch_id, $riderId);
        $hasActive = $this->hasActiveDeliveryRows($rows);
        if (! $hasActive) {
            return null;
        }

        // Sync SALO Connect call/wait timers for active deliveries before reading final state.
        foreach ($rows as $row) {
            if (in_array((string) $row->delivery_status, ['accepted', 'picked_up'], true)) {
                $this->connectService->syncAndGetConnectState((int) $row->order_id);
            }
        }

        $freshBatch = DB::table('delivery_batches as b')
            ->leftJoin('cities as c', 'c.city_id', '=', 'b.zone_city_id')
            ->where('b.batch_id', (int) $batch->batch_id)
            ->where('b.rider_id', $riderId)
            ->whereIn('b.batch_status', ['accepted', 'in_progress', 'paused_emergency'])
            ->select([
                'b.batch_id',
                'b.rider_id',
                'b.zone_city_id',
                'c.city_name as zone_city_name',
                'b.batch_status',
                'b.route_version',
                'b.current_stop_seq',
                'b.accepted_at',
            ])
            ->first();

        if (! $freshBatch) {
            return null;
        }

        $freshRows = $this->loadBatchDeliveryRows((int) $freshBatch->batch_id, $riderId);
        if (! $this->hasActiveDeliveryRows($freshRows)) {
            return null;
        }

        return $this->assembleRoutePayload($freshBatch, $freshRows, (string) ($rider->vehicle_type ?? 'motorcycle'));
    }

    /**
     * Build route payload for a known active batch owned by the rider without re-running connect sync.
     *
     * @return array<string, mixed>|null
     */
    public function buildRouteForBatch(int $batchId, int $riderId, string $vehicleType = 'motorcycle'): ?array
    {
        $batch = DB::table('delivery_batches as b')
            ->leftJoin('cities as c', 'c.city_id', '=', 'b.zone_city_id')
            ->where('b.batch_id', $batchId)
            ->where('b.rider_id', $riderId)
            ->select([
                'b.batch_id',
                'b.rider_id',
                'b.zone_city_id',
                'c.city_name as zone_city_name',
                'b.batch_status',
                'b.route_version',
                'b.current_stop_seq',
                'b.accepted_at',
            ])
            ->first();

        if (! $batch) {
            return null;
        }

        $rows = $this->loadBatchDeliveryRows($batchId, $riderId);
        if ($rows === []) {
            return null;
        }

        return $this->assembleRoutePayload($batch, $rows, $vehicleType);
    }

    /**
     * @return list<object>
     */
    private function loadBatchDeliveryRows(int $batchId, int $riderId): array
    {
        return DB::table('deliveries as d')
            ->join('orders as o', 'o.order_id', '=', 'd.order_id')
            ->join('restaurants as r', 'r.restaurant_id', '=', 'o.restaurant_id')
            ->leftJoin('addresses as ra', 'ra.address_id', '=', 'r.address_id')
            ->leftJoin('barangays as rb', 'rb.barangay_id', '=', 'ra.barangay_id')
            ->leftJoin('cities as rc', 'rc.city_id', '=', 'rb.city_id')
            ->leftJoin('provinces as rp', 'rp.province_id', '=', 'rc.province_id')
            ->leftJoin('addresses as da', 'da.address_id', '=', 'o.delivery_address_id')
            ->where('d.batch_id', $batchId)
            ->where('d.rider_id', $riderId)
            ->whereIn('d.delivery_status', ['accepted', 'picked_up', 'delivered', 'failed', 'cancelled'])
            ->whereNotNull('d.pickup_seq')
            ->whereNotNull('d.dropoff_seq')
            ->orderBy('d.pickup_seq')
            ->orderBy('d.delivery_id')
            ->get([
                'd.delivery_id',
                'd.order_id',
                'd.batch_id',
                'd.rider_id',
                'd.delivery_status',
                'd.pickup_seq',
                'd.dropoff_seq',
                'd.rider_compensation',
                'd.pickup_arrived_at',
                'd.rider_pickup_confirmed_at',
                'd.restaurant_handoff_confirmed_at',
                'd.picked_up_at',
                'd.delivered_at',
                'o.order_reference',
                'o.order_status',
                'o.arrived_at as dropoff_arrived_at',
                'o.restaurant_id',
                'r.restaurant_name',
                'r.branch_name',
                'ra.street as pickup_street',
                'ra.latitude as pickup_latitude',
                'ra.longitude as pickup_longitude',
                'rb.barangay_name as pickup_barangay',
                'rc.city_name as pickup_city',
                'rp.province_name as pickup_province',
                'o.delivery_address_id',
                'o.delivery_recipient_name',
                'o.customer_name',
                'o.delivery_address_text',
                'o.delivery_notes',
                'da.latitude as source_address_latitude',
                'da.longitude as source_address_longitude',
            ])
            ->all();
    }

    /**
     * @param  list<object>  $rows
     */
    private function hasActiveDeliveryRows(array $rows): bool
    {
        foreach ($rows as $row) {
            if (in_array((string) $row->delivery_status, ['accepted', 'picked_up'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<object>  $rows
     * @return array<string, mixed>
     */
    private function assembleRoutePayload(object $batch, array $rows, string $vehicleType): array
    {
        $now = CarbonImmutable::now('Asia/Manila');
        $roadFactor = (float) config('salo.routing.road_factor', 1.35);
        $freshnessSeconds = (int) config('salo.routing.gps_freshness_seconds', 120);
        $pickupDwellMinutes = (int) config('salo.routing.pickup_dwell_minutes', 3);
        $dropoffDwellMinutes = (int) config('salo.routing.dropoff_dwell_minutes', 4);
        $speedTiers = (array) config('salo.routing.vehicle_speed_kmh', []);
        $speedKmh = (float) ($speedTiers[$vehicleType] ?? $speedTiers['motorcycle'] ?? 22.0);
        if ($speedKmh <= 0) {
            $speedKmh = 22.0;
        }

        // 1. Fresh GPS safeguard: independently verify rider_locations.recorded_at >= now() - 120s.
        $latestLocation = DB::table('rider_locations')
            ->where('rider_id', (int) $batch->rider_id)
            ->orderByDesc('recorded_at')
            ->orderByDesc('rider_location_id')
            ->first(['latitude', 'longitude', 'recorded_at']);

        $originGpsStale = true;
        $origin = null;
        if ($latestLocation && $latestLocation->recorded_at !== null) {
            $recordedAt = CarbonImmutable::parse((string) $latestLocation->recorded_at, 'Asia/Manila');
            if ($recordedAt->greaterThanOrEqualTo($now->subSeconds($freshnessSeconds)) && $recordedAt->lessThanOrEqualTo($now)) {
                $originGpsStale = false;
                $origin = [
                    'latitude' => (float) $latestLocation->latitude,
                    'longitude' => (float) $latestLocation->longitude,
                    'recorded_at' => OrderTimestampFormatter::toManilaIso($latestLocation->recorded_at),
                ];
            }
        }

        $maxWaitMinutes = max(1, (int) config('salo.dispatch.freshness.max_restaurant_wait_minutes', 10));
        $hasPickedUpOrder = false;
        foreach ($rows as $r) {
            if ((string) $r->delivery_status === 'picked_up') {
                $hasPickedUpOrder = true;
                break;
            }
        }

        $currentStopSeq = (int) $batch->current_stop_seq;
        $stops = [];

        foreach ($rows as $row) {
            $restaurantDisplayName = RestaurantBranchService::formatDisplayName(
                (string) $row->restaurant_name,
                $row->branch_name ?? null
            );
            $pickupAddressText = $this->formatAddressText(
                $row->pickup_street,
                $row->pickup_barangay,
                $row->pickup_city,
                $row->pickup_province,
                $restaurantDisplayName,
            );
            $pickupLat = $row->pickup_latitude !== null ? (float) $row->pickup_latitude : null;
            $pickupLng = $row->pickup_longitude !== null ? (float) $row->pickup_longitude : null;
            $pickupNavUrl = $this->buildNavigationUrl($pickupLat, $pickupLng, $pickupAddressText);

            $hasVerifiedDropoffCoords = $row->delivery_address_id !== null
                && $row->source_address_latitude !== null
                && $row->source_address_longitude !== null;

            $destinationPinIsApproximate = ! $hasVerifiedDropoffCoords;
            $dropoffLat = $hasVerifiedDropoffCoords ? (float) $row->source_address_latitude : null;
            $dropoffLng = $hasVerifiedDropoffCoords ? (float) $row->source_address_longitude : null;
            $dropoffAddressText = (string) ($row->delivery_address_text ?? '');
            $dropoffNavUrl = $this->buildNavigationUrl($dropoffLat, $dropoffLng, $dropoffAddressText);

            $pickupSeq = (int) $row->pickup_seq;
            $dropoffSeq = (int) $row->dropoff_seq;
            $deliveryStatus = (string) $row->delivery_status;
            $isTerminal = in_array($deliveryStatus, ['failed', 'cancelled'], true);

            $pickupCompleted = in_array($deliveryStatus, ['picked_up', 'delivered'], true);
            $pickupStatus = match (true) {
                $isTerminal => $deliveryStatus,
                $pickupCompleted => 'completed',
                $row->pickup_arrived_at !== null => 'arrived',
                $currentStopSeq === $pickupSeq => 'current',
                default => 'pending',
            };

            $dropoffCompleted = $deliveryStatus === 'delivered';
            $dropoffArrived = in_array((string) $row->order_status, ['arrived', 'customer_reached'], true);
            $dropoffStatus = match (true) {
                $isTerminal => $deliveryStatus,
                $dropoffCompleted => 'completed',
                $dropoffArrived => 'arrived',
                $currentStopSeq === $dropoffSeq => 'current',
                default => 'pending',
            };

            $unbatchEligibleAt = null;
            if (! $isTerminal && ! $pickupCompleted && $row->pickup_arrived_at !== null) {
                $unbatchEligibleAt = OrderTimestampFormatter::toManilaIso(
                    CarbonImmutable::parse((string) $row->pickup_arrived_at, 'Asia/Manila')->addMinutes($maxWaitMinutes)
                );
            }

            $stops[] = [
                'seq' => $pickupSeq,
                'stop_type' => 'PICKUP',
                'stop_status' => $pickupStatus,
                'delivery_id' => (int) $row->delivery_id,
                'order_id' => (int) $row->order_id,
                'order_reference' => $row->order_reference,
                'order_status' => $row->order_status,
                'delivery_status' => $deliveryStatus,
                'location_name' => $restaurantDisplayName,
                'address_text' => $pickupAddressText,
                'latitude' => $pickupLat,
                'longitude' => $pickupLng,
                'destination_pin_is_approximate' => false,
                'arrived_at' => OrderTimestampFormatter::toManilaIso($row->pickup_arrived_at),
                'rider_pickup_confirmed_at' => OrderTimestampFormatter::toManilaIso($row->rider_pickup_confirmed_at),
                'restaurant_handoff_confirmed_at' => OrderTimestampFormatter::toManilaIso($row->restaurant_handoff_confirmed_at),
                'unbatch_eligible_at' => $unbatchEligibleAt,
                'completed_at' => OrderTimestampFormatter::toManilaIso($row->picked_up_at),
                'navigation_url' => $pickupNavUrl,
                'distance_meters' => null,
                'estimated_travel_minutes' => null,
                'dwell_minutes' => $pickupDwellMinutes,
                'eta_at' => null,
                'rider_compensation' => (float) ($row->rider_compensation ?? 0),
            ];

            $stops[] = [
                'seq' => $dropoffSeq,
                'stop_type' => 'DROPOFF',
                'stop_status' => $dropoffStatus,
                'delivery_id' => (int) $row->delivery_id,
                'order_id' => (int) $row->order_id,
                'order_reference' => $row->order_reference,
                'order_status' => $row->order_status,
                'delivery_status' => $deliveryStatus,
                'location_name' => (string) ($row->delivery_recipient_name ?: $row->customer_name),
                'address_text' => $dropoffAddressText,
                'delivery_notes' => $row->delivery_notes,
                'latitude' => $dropoffLat,
                'longitude' => $dropoffLng,
                'destination_pin_is_approximate' => $destinationPinIsApproximate,
                'arrived_at' => OrderTimestampFormatter::toManilaIso($row->dropoff_arrived_at),
                'completed_at' => OrderTimestampFormatter::toManilaIso($row->delivered_at),
                'navigation_url' => $dropoffNavUrl,
                'distance_meters' => null,
                'estimated_travel_minutes' => null,
                'dwell_minutes' => $dropoffDwellMinutes,
                'eta_at' => null,
                'rider_compensation' => (float) ($row->rider_compensation ?? 0),
            ];
        }

        usort($stops, static fn (array $a, array $b): int => $a['seq'] <=> $b['seq']);

        // Sequential on-read distance & ETA calculation across active stops
        $prevLat = ! $originGpsStale && $origin !== null ? $origin['latitude'] : null;
        $prevLng = ! $originGpsStale && $origin !== null ? $origin['longitude'] : null;
        $legBaseline = $now;

        foreach ($stops as $idx => $stop) {
            if (in_array($stop['stop_status'], ['completed', 'failed', 'cancelled'], true)) {
                continue;
            }

            $stopLat = $stop['latitude'];
            $stopLng = $stop['longitude'];
            $skipCoords = ($stop['stop_type'] === 'DROPOFF' && $stop['destination_pin_is_approximate'])
                || $stopLat === null
                || $stopLng === null;

            if ($skipCoords) {
                $prevLat = null;
                $prevLng = null;
                continue;
            }

            if ($prevLat !== null && $prevLng !== null) {
                $straight = DeliveryFeeCalculator::haversineMeters($prevLat, $prevLng, $stopLat, $stopLng);
                $distMeters = round($straight * $roadFactor, 1);
                $travelMinutes = round((($distMeters / 1000.0) / $speedKmh) * 60.0, 1);
                $etaAt = $legBaseline->addSeconds((int) round($travelMinutes * 60));

                $stops[$idx]['distance_meters'] = $distMeters;
                $stops[$idx]['estimated_travel_minutes'] = $travelMinutes;
                $stops[$idx]['eta_at'] = OrderTimestampFormatter::toManilaIso($etaAt);

                $legBaseline = $etaAt->addMinutes((int) $stop['dwell_minutes']);
            }

            $prevLat = $stopLat;
            $prevLng = $stopLng;
        }

        return [
            'batch_id' => (int) $batch->batch_id,
            'batch_status' => (string) $batch->batch_status,
            'zone_city' => [
                'city_id' => (int) $batch->zone_city_id,
                'city_name' => $batch->zone_city_name,
            ],
            'route_version' => (int) $batch->route_version,
            'current_stop_seq' => $currentStopSeq,
            'total_stops' => count($stops),
            'has_picked_up_order' => $hasPickedUpOrder,
            'origin_gps_stale' => $originGpsStale,
            'origin' => $origin,
            'vehicle_type' => $vehicleType,
            'server_timestamp' => OrderTimestampFormatter::toManilaIso($now),
            'stops' => $stops,
        ];
    }

    private function buildNavigationUrl(?float $latitude, ?float $longitude, string $addressText): ?string
    {
        if ($latitude !== null && $longitude !== null) {
            return 'https://www.google.com/maps/dir/?api=1&destination='.$latitude.','.$longitude;
        }

        $trimmed = trim($addressText);
        if ($trimmed === '') {
            return null;
        }

        return 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($trimmed);
    }

    private function formatAddressText(
        ?string $street,
        ?string $barangay,
        ?string $city,
        ?string $province,
        string $fallback,
    ): string {
        $parts = array_values(array_filter([
            $street ? trim($street) : null,
            $barangay ? trim($barangay) : null,
            $city ? trim($city) : null,
            $province ? trim($province) : null,
        ]));

        return $parts !== [] ? implode(', ', $parts) : $fallback;
    }

    /**
     * Approved vehicle batch size caps (1-3 orders; never exceeds 3 in R3).
     */
    public function vehicleMaxOrders(string $vehicleType): int
    {
        return match ($vehicleType) {
            'motorcycle' => min(3, max(1, (int) config('salo.dispatch.max_orders_motorcycle', 3))),
            'e_bike', 'e_scooter', 'bicycle' => min(3, max(1, (int) config('salo.dispatch.max_orders_light_vehicle', 2))),
            'walking' => 1,
            default => 1,
        };
    }

    /**
     * Exact precedence-constrained route optimization for 1-3 ready orders.
     *
     * @param  list<array<string, mixed>>  $orders
     * @param  array{latitude: float, longitude: float, age_seconds?: int}|null  $riderOrigin
     * @return array<string, mixed>|null
     */
    public function planCandidateRoute(
        array $orders,
        string $vehicleType = 'motorcycle',
        ?array $riderOrigin = null,
        ?CarbonImmutable $now = null,
    ): ?array {
        $count = count($orders);
        if ($count < 1 || $count > 3 || $count > $this->vehicleMaxOrders($vehicleType)) {
            return null;
        }

        $maxItemQty = (int) config('salo.dispatch.max_batch_item_qty', 15);
        $totalQty = 0;
        foreach ($orders as $order) {
            $totalQty += max(0, (int) ($order['total_item_qty'] ?? 0));
        }
        if ($totalQty > $maxItemQty) {
            return null;
        }

        if ($count > 1) {
            foreach ($orders as $order) {
                $hasPickupCoords = ($order['pickup_lat'] ?? null) !== null && ($order['pickup_lng'] ?? null) !== null;
                $hasDropoffIdentity = ($order['delivery_address_id'] ?? null) !== null
                    && ($order['customer_id'] ?? null) !== null;
                $hasVerifiedDropoff = (bool) ($order['has_verified_dropoff_coords'] ?? false)
                    && ($order['dropoff_lat'] ?? null) !== null
                    && ($order['dropoff_lng'] ?? null) !== null;

                if (! $hasPickupCoords || ! $hasDropoffIdentity || ! $hasVerifiedDropoff) {
                    return null;
                }
            }

            $maxPickupSpreadKm = (float) config('salo.dispatch.max_pickup_spread_km', 1.5);
            $maxDropoffSpreadKm = (float) config('salo.dispatch.max_dropoff_spread_km', 3.0);
            for ($i = 0; $i < $count; $i++) {
                for ($j = $i + 1; $j < $count; $j++) {
                    $pickupKm = DeliveryFeeCalculator::haversineMeters(
                        (float) $orders[$i]['pickup_lat'],
                        (float) $orders[$i]['pickup_lng'],
                        (float) $orders[$j]['pickup_lat'],
                        (float) $orders[$j]['pickup_lng'],
                    ) / 1000.0;
                    if ($pickupKm > $maxPickupSpreadKm) {
                        return null;
                    }

                    $dropoffKm = DeliveryFeeCalculator::haversineMeters(
                        (float) $orders[$i]['dropoff_lat'],
                        (float) $orders[$i]['dropoff_lng'],
                        (float) $orders[$j]['dropoff_lat'],
                        (float) $orders[$j]['dropoff_lng'],
                    ) / 1000.0;
                    if ($dropoffKm > $maxDropoffSpreadKm) {
                        return null;
                    }
                }
            }
        }

        $permutations = $this->generatePrecedencePermutations($count);
        $best = null;
        $evaluated = 0;

        foreach ($permutations as $perm) {
            $evaluated++;
            $candidate = $this->evaluateRoutePermutation($orders, $perm, $vehicleType, $riderOrigin, $now);
            if ($candidate === null) {
                continue;
            }

            if ($best === null || $candidate['objective_minutes'] < $best['objective_minutes']) {
                $best = $candidate;
            }
        }

        if ($best === null) {
            return null;
        }

        $best['permutations_evaluated'] = $evaluated;

        return $best;
    }

    /**
     * Deterministic rider ranking score per RIDER_DELIVERY_PLAN.md §9.2 #7.
     *
     * @param  array<string, mixed>  $candidate
     */
    public function scoreRiderCandidate(array $candidate): float
    {
        $wDist = (float) config('salo.dispatch.scoring.w_dist', 10.0);
        $wIdle = (float) config('salo.dispatch.scoring.w_idle', 1.0);
        $idleCap = (int) config('salo.dispatch.scoring.idle_cap_minutes', 60);
        $gpsBonus60 = (float) config('salo.dispatch.scoring.gps_bonus_60s', 15);
        $gpsBonus120 = (float) config('salo.dispatch.scoring.gps_bonus_120s', 5);
        $scheduleBonusVal = (float) config('salo.dispatch.scoring.schedule_bonus', 15);

        $dPickup1Km = max(0.0, (float) ($candidate['d_pickup1_km'] ?? 0.0));
        $idleMinutes = min($idleCap, max(0.0, (float) ($candidate['idle_minutes'] ?? 0.0)));

        $gpsAge = $candidate['gps_age_seconds'] ?? null;
        $gpsBonus = 0.0;
        if ($gpsAge !== null && (int) $gpsAge >= 0) {
            if ((int) $gpsAge <= 60) {
                $gpsBonus = $gpsBonus60;
            } elseif ((int) $gpsAge <= 120) {
                $gpsBonus = $gpsBonus120;
            }
        }

        $schedBonus = ! empty($candidate['matches_schedule']) ? $scheduleBonusVal : 0.0;

        return round(-($wDist * $dPickup1Km) + ($wIdle * $idleMinutes) + $gpsBonus + $schedBonus, 4);
    }

    /**
     * Generate all valid pickup-before-dropoff event sequences for N orders (1, 6, 90).
     *
     * @return list<list<array{order_idx: int, type: string}>>
     */
    public function generatePrecedencePermutations(int $orderCount): array
    {
        $results = [];
        $picked = array_fill(0, $orderCount, false);
        $dropped = array_fill(0, $orderCount, false);
        $current = [];

        $backtrack = function () use ($orderCount, &$picked, &$dropped, &$current, &$results, &$backtrack): void {
            if (count($current) === $orderCount * 2) {
                $results[] = $current;
                return;
            }

            for ($i = 0; $i < $orderCount; $i++) {
                if (! $picked[$i]) {
                    $picked[$i] = true;
                    $current[] = ['order_idx' => $i, 'type' => 'PICKUP'];
                    $backtrack();
                    array_pop($current);
                    $picked[$i] = false;
                }
                if ($picked[$i] && ! $dropped[$i]) {
                    $dropped[$i] = true;
                    $current[] = ['order_idx' => $i, 'type' => 'DROPOFF'];
                    $backtrack();
                    array_pop($current);
                    $dropped[$i] = false;
                }
            }
        };

        $backtrack();

        return $results;
    }

    /**
     * @param  list<array<string, mixed>>  $orders
     * @param  list<array{order_idx: int, type: string}>  $perm
     * @param  array{latitude: float, longitude: float, age_seconds?: int}|null  $riderOrigin
     * @return array<string, mixed>|null
     */
    private function evaluateRoutePermutation(
        array $orders,
        array $perm,
        string $vehicleType,
        ?array $riderOrigin,
        ?CarbonImmutable $now,
    ): ?array {
        $roadFactor = (float) config('salo.routing.road_factor', 1.35);
        $speedTiers = (array) config('salo.routing.vehicle_speed_kmh', []);
        $speedKmh = (float) ($speedTiers[$vehicleType] ?? $speedTiers['motorcycle'] ?? 22.0);
        if ($speedKmh <= 0) {
            $speedKmh = 22.0;
        }
        $pickupDwell = (float) config('salo.routing.pickup_dwell_minutes', 3);
        $dropoffDwell = (float) config('salo.routing.dropoff_dwell_minutes', 4);
        $maxWaitMin = (float) config('salo.dispatch.freshness.max_restaurant_wait_minutes', 10);
        $maxInBagMin = (float) config('salo.dispatch.freshness.max_in_bag_minutes', 25);
        $maxTripMin = (float) config('salo.dispatch.freshness.max_total_trip_minutes', 45);
        $maxDetourMin = (float) config('salo.dispatch.max_dropoff_detour_minutes', 12);
        $walkingMaxKm = (float) config('salo.dispatch.walking_max_trip_km', 1.5);

        // Collapse consecutive identical physical stops and reject split visits to the same physical stop.
        $stops = [];
        $seenStopKeys = [];
        foreach ($perm as $step) {
            $order = $orders[$step['order_idx']];
            $isPickup = $step['type'] === 'PICKUP';
            $physicalKey = $isPickup
                ? 'P:'.$order['restaurant_id']
                : 'D:'.($order['customer_id'] ?? 'x').':'.($order['delivery_address_id'] ?? 'solo_'.$order['order_id']);

            $lastIdx = count($stops) - 1;
            if ($lastIdx >= 0 && $stops[$lastIdx]['physical_key'] === $physicalKey) {
                $stops[$lastIdx]['order_indices'][] = $step['order_idx'];
                continue;
            }

            if (isset($seenStopKeys[$physicalKey])) {
                return null;
            }
            $seenStopKeys[$physicalKey] = true;

            $stops[] = [
                'seq' => count($stops) + 1,
                'stop_type' => $step['type'],
                'physical_key' => $physicalKey,
                'latitude' => $isPickup ? $order['pickup_lat'] : $order['dropoff_lat'],
                'longitude' => $isPickup ? $order['pickup_lng'] : $order['dropoff_lng'],
                'order_indices' => [$step['order_idx']],
            ];
        }

        $orderSeqs = [];
        foreach ($stops as $stop) {
            foreach ($stop['order_indices'] as $idx) {
                $oid = (int) $orders[$idx]['order_id'];
                if ($stop['stop_type'] === 'PICKUP') {
                    $orderSeqs[$oid]['pickup_seq'] = $stop['seq'];
                } else {
                    $orderSeqs[$oid]['dropoff_seq'] = $stop['seq'];
                }
            }
        }

        // Simulate distances & times along the physical stop sequence.
        $freshnessLimit = (int) config('salo.routing.gps_freshness_seconds', 120);
        $useOrigin = $riderOrigin !== null
            && ($riderOrigin['age_seconds'] ?? 0) <= $freshnessLimit
            && ($riderOrigin['latitude'] ?? null) !== null
            && ($riderOrigin['longitude'] ?? null) !== null;

        $prevLat = $useOrigin ? (float) $riderOrigin['latitude'] : null;
        $prevLng = $useOrigin ? (float) $riderOrigin['longitude'] : null;
        $elapsedMin = 0.0;
        $totalDistanceKm = 0.0;
        $pickupDepartMin = [];
        $dropoffArriveMin = [];

        foreach ($stops as $stop) {
            $lat = $stop['latitude'] !== null ? (float) $stop['latitude'] : null;
            $lng = $stop['longitude'] !== null ? (float) $stop['longitude'] : null;

            if ($prevLat !== null && $prevLng !== null && $lat !== null && $lng !== null) {
                $legKm = (DeliveryFeeCalculator::haversineMeters($prevLat, $prevLng, $lat, $lng) * $roadFactor) / 1000.0;
                $totalDistanceKm += $legKm;
                $elapsedMin += ($legKm / $speedKmh) * 60.0;
            }

            if ($stop['stop_type'] === 'PICKUP') {
                if ($elapsedMin > $maxWaitMin && count($orders) > 1) {
                    return null;
                }
                $elapsedMin += $pickupDwell;
                foreach ($stop['order_indices'] as $idx) {
                    $pickupDepartMin[$idx] = $elapsedMin;
                }
            } else {
                foreach ($stop['order_indices'] as $idx) {
                    $dropoffArriveMin[$idx] = $elapsedMin;
                }
                $elapsedMin += $dropoffDwell;
            }

            if ($lat !== null && $lng !== null) {
                $prevLat = $lat;
                $prevLng = $lng;
            }
        }

        if ($vehicleType === 'walking' && $totalDistanceKm > $walkingMaxKm) {
            return null;
        }

        if (count($orders) > 1) {
            if ($elapsedMin > $maxTripMin) {
                return null;
            }

            foreach ($orders as $idx => $order) {
                $inBag = ($dropoffArriveMin[$idx] ?? 0.0) - ($pickupDepartMin[$idx] ?? 0.0);
                if ($inBag > $maxInBagMin) {
                    return null;
                }

                // Direct solo trip from pickup -> dropoff (plus origin -> pickup if available)
                $directKm = (DeliveryFeeCalculator::haversineMeters(
                    (float) $order['pickup_lat'],
                    (float) $order['pickup_lng'],
                    (float) $order['dropoff_lat'],
                    (float) $order['dropoff_lng'],
                ) * $roadFactor) / 1000.0;
                $originToPickupKm = ($useOrigin)
                    ? (DeliveryFeeCalculator::haversineMeters(
                        (float) $riderOrigin['latitude'],
                        (float) $riderOrigin['longitude'],
                        (float) $order['pickup_lat'],
                        (float) $order['pickup_lng'],
                    ) * $roadFactor) / 1000.0
                    : 0.0;
                $directArriveMin = (($originToPickupKm + $directKm) / $speedKmh) * 60.0 + $pickupDwell;
                $detour = ($dropoffArriveMin[$idx] ?? 0.0) - $directArriveMin;
                if ($detour > $maxDetourMin) {
                    return null;
                }
            }
        }

        // Apply -8 min Multi-Cart affinity bonus when >= 2 orders share the same checkout_id.
        $checkoutCounts = [];
        foreach ($orders as $order) {
            $cid = (int) ($order['checkout_id'] ?? 0);
            if ($cid > 0) {
                $checkoutCounts[$cid] = ($checkoutCounts[$cid] ?? 0) + 1;
            }
        }
        $hasMultiCartAffinity = count(array_filter($checkoutCounts, static fn (int $c): bool => $c >= 2)) > 0;
        $affinityBonus = $hasMultiCartAffinity ? 8.0 : 0.0;

        return [
            'stops' => $stops,
            'order_sequences' => $orderSeqs,
            'total_distance_km' => round($totalDistanceKm, 3),
            'total_trip_minutes' => round($elapsedMin, 2),
            'objective_minutes' => round($elapsedMin - $affinityBonus, 2),
            'has_multi_cart_affinity' => $hasMultiCartAffinity,
        ];
    }
}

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

        $row = $this->loadBatchDeliveryRow((int) $batch->batch_id, $riderId);
        if (! $row) {
            return null;
        }

        // Sync SALO Connect call/wait timers before reading final state.
        $this->connectService->syncAndGetConnectState((int) $row->order_id);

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

        $freshRow = $this->loadBatchDeliveryRow((int) $freshBatch->batch_id, $riderId);
        if (! $freshRow) {
            return null;
        }

        return $this->assembleRoutePayload($freshBatch, $freshRow, (string) ($rider->vehicle_type ?? 'motorcycle'));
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

        $row = $this->loadBatchDeliveryRow($batchId, $riderId);
        if (! $row) {
            return null;
        }

        return $this->assembleRoutePayload($batch, $row, $vehicleType);
    }

    private function loadBatchDeliveryRow(int $batchId, int $riderId): ?object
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
            ->whereIn('d.delivery_status', ['accepted', 'picked_up'])
            ->orderBy('d.pickup_seq')
            ->first([
                'd.delivery_id',
                'd.order_id',
                'd.batch_id',
                'd.rider_id',
                'd.delivery_status',
                'd.pickup_seq',
                'd.dropoff_seq',
                'd.rider_compensation',
                'd.pickup_arrived_at',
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
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function assembleRoutePayload(object $batch, object $row, string $vehicleType): array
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

        // 2. Pickup coordinates & address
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

        // 3. Legacy destination-coordinate safeguard via original orders.delivery_address_id
        $hasVerifiedDropoffCoords = $row->delivery_address_id !== null
            && $row->source_address_latitude !== null
            && $row->source_address_longitude !== null;

        $destinationPinIsApproximate = ! $hasVerifiedDropoffCoords;
        $dropoffLat = $hasVerifiedDropoffCoords ? (float) $row->source_address_latitude : null;
        $dropoffLng = $hasVerifiedDropoffCoords ? (float) $row->source_address_longitude : null;
        $dropoffAddressText = (string) ($row->delivery_address_text ?? '');
        $dropoffNavUrl = $this->buildNavigationUrl($dropoffLat, $dropoffLng, $dropoffAddressText);

        // 4. Stop statuses
        $currentStopSeq = (int) $batch->current_stop_seq;
        $pickupCompleted = in_array((string) $row->delivery_status, ['picked_up', 'delivered'], true);
        $pickupStatus = match (true) {
            $pickupCompleted => 'completed',
            $row->pickup_arrived_at !== null => 'arrived',
            $currentStopSeq === 1 => 'current',
            default => 'pending',
        };

        $dropoffCompleted = (string) $row->delivery_status === 'delivered';
        $dropoffArrived = in_array((string) $row->order_status, ['arrived', 'customer_reached'], true);
        $dropoffStatus = match (true) {
            $dropoffCompleted => 'completed',
            $dropoffArrived => 'arrived',
            $currentStopSeq === 2 => 'current',
            default => 'pending',
        };

        // 5. On-read distance & ETA calculation (no persisted ETA columns)
        $pickupDistanceMeters = null;
        $pickupTravelMinutes = null;
        $pickupEtaAt = null;
        $leg2Baseline = $now;

        if (! $pickupCompleted && ! $originGpsStale && $origin !== null && $pickupLat !== null && $pickupLng !== null) {
            $straight = DeliveryFeeCalculator::haversineMeters(
                $origin['latitude'],
                $origin['longitude'],
                $pickupLat,
                $pickupLng
            );
            $pickupDistanceMeters = round($straight * $roadFactor, 1);
            $pickupTravelMinutes = round((($pickupDistanceMeters / 1000.0) / $speedKmh) * 60.0, 1);
            $pickupEtaAt = $now->addSeconds((int) round($pickupTravelMinutes * 60));
            $leg2Baseline = $pickupEtaAt->addMinutes($pickupDwellMinutes);
        } elseif ($pickupCompleted) {
            $leg2Baseline = $now;
        }

        $dropoffDistanceMeters = null;
        $dropoffTravelMinutes = null;
        $dropoffEtaAt = null;

        if (! $dropoffCompleted && ! $destinationPinIsApproximate && $dropoffLat !== null && $dropoffLng !== null) {
            if ($pickupCompleted && ! $originGpsStale && $origin !== null) {
                $straight = DeliveryFeeCalculator::haversineMeters(
                    $origin['latitude'],
                    $origin['longitude'],
                    $dropoffLat,
                    $dropoffLng
                );
                $dropoffDistanceMeters = round($straight * $roadFactor, 1);
                $dropoffTravelMinutes = round((($dropoffDistanceMeters / 1000.0) / $speedKmh) * 60.0, 1);
                $dropoffEtaAt = $now->addSeconds((int) round($dropoffTravelMinutes * 60));
            } elseif (! $pickupCompleted && ! $originGpsStale && $pickupLat !== null && $pickupLng !== null) {
                $straight = DeliveryFeeCalculator::haversineMeters(
                    $pickupLat,
                    $pickupLng,
                    $dropoffLat,
                    $dropoffLng
                );
                $dropoffDistanceMeters = round($straight * $roadFactor, 1);
                $dropoffTravelMinutes = round((($dropoffDistanceMeters / 1000.0) / $speedKmh) * 60.0, 1);
                $dropoffEtaAt = $leg2Baseline->addSeconds((int) round($dropoffTravelMinutes * 60));
            }
        }

        $stops = [
            [
                'seq' => (int) ($row->pickup_seq ?? 1),
                'stop_type' => 'PICKUP',
                'stop_status' => $pickupStatus,
                'order_id' => (int) $row->order_id,
                'order_reference' => $row->order_reference,
                'order_status' => $row->order_status,
                'delivery_status' => $row->delivery_status,
                'location_name' => $restaurantDisplayName,
                'address_text' => $pickupAddressText,
                'latitude' => $pickupLat,
                'longitude' => $pickupLng,
                'arrived_at' => OrderTimestampFormatter::toManilaIso($row->pickup_arrived_at),
                'completed_at' => OrderTimestampFormatter::toManilaIso($row->picked_up_at),
                'navigation_url' => $pickupNavUrl,
                'distance_meters' => $pickupDistanceMeters,
                'estimated_travel_minutes' => $pickupTravelMinutes,
                'dwell_minutes' => $pickupDwellMinutes,
                'eta_at' => $pickupEtaAt ? OrderTimestampFormatter::toManilaIso($pickupEtaAt) : null,
                'rider_compensation' => (float) ($row->rider_compensation ?? 0),
            ],
            [
                'seq' => (int) ($row->dropoff_seq ?? 2),
                'stop_type' => 'DROPOFF',
                'stop_status' => $dropoffStatus,
                'order_id' => (int) $row->order_id,
                'order_reference' => $row->order_reference,
                'order_status' => $row->order_status,
                'delivery_status' => $row->delivery_status,
                'location_name' => (string) ($row->delivery_recipient_name ?: $row->customer_name),
                'address_text' => $dropoffAddressText,
                'delivery_notes' => $row->delivery_notes,
                'latitude' => $dropoffLat,
                'longitude' => $dropoffLng,
                'destination_pin_is_approximate' => $destinationPinIsApproximate,
                'arrived_at' => OrderTimestampFormatter::toManilaIso($row->dropoff_arrived_at),
                'completed_at' => OrderTimestampFormatter::toManilaIso($row->delivered_at),
                'navigation_url' => $dropoffNavUrl,
                'distance_meters' => $dropoffDistanceMeters,
                'estimated_travel_minutes' => $dropoffTravelMinutes,
                'dwell_minutes' => $dropoffDwellMinutes,
                'eta_at' => $dropoffEtaAt ? OrderTimestampFormatter::toManilaIso($dropoffEtaAt) : null,
                'rider_compensation' => (float) ($row->rider_compensation ?? 0),
            ],
        ];

        return [
            'batch_id' => (int) $batch->batch_id,
            'batch_status' => (string) $batch->batch_status,
            'zone_city' => [
                'city_id' => (int) $batch->zone_city_id,
                'city_name' => $batch->zone_city_name,
            ],
            'route_version' => (int) $batch->route_version,
            'current_stop_seq' => $currentStopSeq,
            'total_stops' => 2,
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
}

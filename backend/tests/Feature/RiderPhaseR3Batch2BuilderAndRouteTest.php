<?php

namespace Tests\Feature;

use App\Features\Riders\Services\BatchBuilderService;
use App\Features\Riders\Services\RoutePlannerService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RiderPhaseR3Batch2BuilderAndRouteTest extends TestCase
{
    private array $cleanup = [
        'order_items_order_ids' => [],
        'delivery_ids' => [],
        'order_ids' => [],
        'checkout_ids' => [],
        'batch_ids' => [],
        'restaurant_ids' => [],
        'address_ids' => [],
        'user_ids' => [],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('salo_test', DB::connection()->getDatabaseName());
    }

    protected function tearDown(): void
    {
        if ($this->cleanup['order_items_order_ids'] !== []) {
            DB::table('order_items')->whereIn('order_id', $this->cleanup['order_items_order_ids'])->delete();
        }
        if ($this->cleanup['delivery_ids'] !== []) {
            DB::table('deliveries')->whereIn('delivery_id', $this->cleanup['delivery_ids'])->delete();
        }
        if ($this->cleanup['order_ids'] !== []) {
            DB::table('deliveries')->whereIn('order_id', $this->cleanup['order_ids'])->delete();
            DB::table('orders')->whereIn('order_id', $this->cleanup['order_ids'])->delete();
        }
        if ($this->cleanup['batch_ids'] !== []) {
            DB::table('delivery_batches')->whereIn('batch_id', $this->cleanup['batch_ids'])->delete();
        }
        if ($this->cleanup['checkout_ids'] !== []) {
            DB::table('checkouts')->whereIn('checkout_id', $this->cleanup['checkout_ids'])->delete();
        }
        if ($this->cleanup['restaurant_ids'] !== []) {
            DB::table('restaurants')->whereIn('restaurant_id', $this->cleanup['restaurant_ids'])->delete();
        }
        if ($this->cleanup['user_ids'] !== []) {
            DB::table('users')->whereIn('user_id', $this->cleanup['user_ids'])->delete();
        }
        if ($this->cleanup['address_ids'] !== []) {
            DB::table('addresses')->whereIn('address_id', $this->cleanup['address_ids'])->delete();
        }

        parent::tearDown();
    }

    public function test_route_planner_exact_permutations_vehicle_caps_qty_spread_and_time_bounds(): void
    {
        $planner = app(RoutePlannerService::class);

        $this->assertCount(1, $planner->generatePrecedencePermutations(1));
        $this->assertCount(6, $planner->generatePrecedencePermutations(2));
        $this->assertCount(90, $planner->generatePrecedencePermutations(3));

        $this->assertSame(3, $planner->vehicleMaxOrders('motorcycle'));
        $this->assertSame(2, $planner->vehicleMaxOrders('e_bike'));
        $this->assertSame(2, $planner->vehicleMaxOrders('bicycle'));
        $this->assertSame(1, $planner->vehicleMaxOrders('walking'));

        $baseOrders = [
            $this->makeOrderSpec(1, 10, 100, 1000, 8.4800, 124.6350, 8.4850, 124.6400, 3),
            $this->makeOrderSpec(2, 11, 100, 1001, 8.4800, 124.6350, 8.4860, 124.6410, 3),
            $this->makeOrderSpec(3, 12, 101, 1002, 8.4810, 124.6360, 8.4870, 124.6420, 3),
        ];

        // 1-order, 2-order, 3-order plans
        $p1 = $planner->planCandidateRoute([$baseOrders[0]], 'motorcycle');
        $this->assertNotNull($p1);
        $this->assertSame(1, $p1['permutations_evaluated']);

        $p2 = $planner->planCandidateRoute([$baseOrders[0], $baseOrders[1]], 'e_bike');
        $this->assertNotNull($p2);
        $this->assertSame(6, $p2['permutations_evaluated']);

        $p3 = $planner->planCandidateRoute($baseOrders, 'motorcycle');
        $this->assertNotNull($p3);
        $this->assertSame(90, $p3['permutations_evaluated']);
        foreach ($p3['order_sequences'] as $seq) {
            $this->assertLessThan($seq['dropoff_seq'], $seq['pickup_seq']);
        }

        // Vehicle cap rejected (3 orders on e_bike)
        $this->assertNull($planner->planCandidateRoute($baseOrders, 'e_bike'));

        // Walking > 1.5 km rejected, <= 1.5 km accepted
        $farWalk = [$this->makeOrderSpec(1, 10, 100, 1000, 8.4800, 124.6350, 8.5000, 124.6550, 1)];
        $this->assertNull($planner->planCandidateRoute($farWalk, 'walking'));
        $shortWalk = [$this->makeOrderSpec(1, 10, 100, 1000, 8.4800, 124.6350, 8.4820, 124.6360, 1)];
        $this->assertNotNull($planner->planCandidateRoute($shortWalk, 'walking'));

        // Combined item quantity > 15 rejected
        $heavy = [
            $this->makeOrderSpec(1, 10, 100, 1000, 8.4800, 124.6350, 8.4850, 124.6400, 10),
            $this->makeOrderSpec(2, 11, 101, 1001, 8.4810, 124.6360, 8.4860, 124.6410, 6),
        ];
        $this->assertNull($planner->planCandidateRoute($heavy, 'motorcycle'));

        // Pickup spread > 1.5 km rejected
        $farPickup = [
            $this->makeOrderSpec(1, 10, 100, 1000, 8.4800, 124.6350, 8.4850, 124.6400, 1),
            $this->makeOrderSpec(2, 11, 101, 1001, 8.5050, 124.6350, 8.4860, 124.6410, 1),
        ];
        $this->assertNull($planner->planCandidateRoute($farPickup, 'motorcycle'));

        // Dropoff spread > 3.0 km rejected
        $farDropoff = [
            $this->makeOrderSpec(1, 10, 100, 1000, 8.4800, 124.6350, 8.4850, 124.6400, 1),
            $this->makeOrderSpec(2, 11, 101, 1001, 8.4810, 124.6360, 8.5250, 124.6400, 1),
        ];
        $this->assertNull($planner->planCandidateRoute($farDropoff, 'motorcycle'));

        // Restaurant wait > 10m from distant rider origin rejected for multi-order
        $distantOrigin = ['latitude' => 8.5300, 'longitude' => 124.6350, 'age_seconds' => 10];
        $this->assertNull($planner->planCandidateRoute([$baseOrders[0], $baseOrders[1]], 'motorcycle', $distantOrigin));

        // Scoring formula verification
        $score = $planner->scoreRiderCandidate([
            'd_pickup1_km' => 1.5,
            'idle_minutes' => 90, // capped at 60
            'gps_age_seconds' => 45, // +15
            'matches_schedule' => true, // +15
        ]);
        $this->assertSame(75.0, $score); // -(10*1.5) + 60 + 15 + 15 = 75
    }

    public function test_shared_physical_stop_grouping_and_missing_coords_solo_dispatch(): void
    {
        $planner = app(RoutePlannerService::class);

        // Same restaurant_id (100) + same (customer_id=10, delivery_address_id=1000) -> 2 physical stops total
        $shared = [
            $this->makeOrderSpec(1, 10, 100, 1000, 8.4800, 124.6350, 8.4850, 124.6400, 2, 555),
            $this->makeOrderSpec(2, 10, 100, 1000, 8.4800, 124.6350, 8.4850, 124.6400, 2, 555),
        ];
        $plan = $planner->planCandidateRoute($shared, 'motorcycle');
        $this->assertNotNull($plan);
        $this->assertTrue($plan['has_multi_cart_affinity']);
        $this->assertCount(2, $plan['stops']);
        $this->assertSame($plan['order_sequences'][1]['pickup_seq'], $plan['order_sequences'][2]['pickup_seq']);
        $this->assertSame($plan['order_sequences'][1]['dropoff_seq'], $plan['order_sequences'][2]['dropoff_seq']);

        // Missing/fallback coordinates prevent multi-order batching
        $missingDropoff = [
            $this->makeOrderSpec(1, 10, 100, 1000, 8.4800, 124.6350, 8.4850, 124.6400, 1),
            $this->makeOrderSpec(2, 11, 101, null, 8.4810, 124.6360, null, null, 1, null, false),
        ];
        $this->assertNull($planner->planCandidateRoute($missingDropoff, 'motorcycle'));
        $this->assertNotNull($planner->planCandidateRoute([$missingDropoff[1]], 'motorcycle'));
    }

    public function test_batch_builder_persists_building_candidates_handles_multicart_hold_and_concurrency(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $customer = $this->createUser('customer');
        $owner = $this->createUser('customer');
        $restA = $this->createRestaurant($owner->user_id, $barangayId, 8.4800, 124.6350);
        $restB = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $custAddrId = $this->createAddress($barangayId, 8.4850, 124.6400);

        $now = CarbonImmutable::now('Asia/Manila');
        $checkoutId = $this->createCheckout($customer->user_id);

        // Multi-Cart: Order A is ready, sibling Order B (same checkout_id) is preparing -> A is held inside 90s
        $orderA = $this->createOrder($checkoutId, $customer->user_id, $restA, $custAddrId, 'ready', $now->subSeconds(30), 2);
        $orderB = $this->createOrder($checkoutId, $customer->user_id, $restB, $custAddrId, 'preparing', null, 2);

        $builder = app(BatchBuilderService::class);
        $heldResult = $builder->buildCandidateBatches($cityId, 'motorcycle', $now);
        $this->assertCount(0, $heldResult);

        // After 90s hold expires (ready_at + 91s), Order A is released and built as a building candidate
        $afterHold = $now->addSeconds(65); // 30 + 65 = 95s since ready_at
        $released = $builder->buildCandidateBatches($cityId, 'motorcycle', $afterHold);
        $this->assertCount(1, $released);
        $batchId = $released[0]['batch_id'];
        $this->cleanup['batch_ids'][] = $batchId;

        $batchRow = DB::table('delivery_batches')->where('batch_id', $batchId)->first();
        $this->assertSame('building', $batchRow->batch_status);
        $this->assertSame('building', $batchRow->dispatch_state);
        $this->assertNull($batchRow->rider_id);
        $this->assertNull($batchRow->active_rider_key);
        $this->assertSame(0, (int) DB::table('batch_offer_attempts')->where('batch_id', $batchId)->count());

        // Second build call does not double-batch Order A
        $secondRun = $builder->buildCandidateBatches($cityId, 'motorcycle', $afterHold);
        $this->assertCount(0, $secondRun);

        // Make Order B ready + add Order C -> builder creates 2-order candidate batch, and revalidation skips cancelled order
        DB::table('orders')->where('order_id', $orderB)->update(['order_status' => 'ready', 'ready_at' => $afterHold]);
        $checkout2 = $this->createCheckout($customer->user_id);
        $orderC = $this->createOrder($checkout2, $customer->user_id, $restA, $custAddrId, 'ready', $afterHold, 2);
        $orderCancelled = $this->createOrder($checkout2, $customer->user_id, $restB, $custAddrId, 'cancelled', $afterHold, 2);

        $multi = $builder->buildCandidateBatches($cityId, 'motorcycle', $afterHold->addSecond());
        $this->assertCount(1, $multi);
        $this->cleanup['batch_ids'][] = $multi[0]['batch_id'];
        $this->assertEqualsCanonicalizing([$orderB, $orderC], $multi[0]['order_ids']);
        $this->assertNotContains($orderCancelled, $multi[0]['order_ids']);
        $this->assertFalse((bool) config('salo.dispatch.auto_batch_enabled'));
    }

    public function test_multicart_hold_requires_verified_coordinates_and_respects_spread_and_90s_boundary(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $customer = $this->createUser('customer');
        $owner = $this->createUser('customer');
        $restA = $this->createRestaurant($owner->user_id, $barangayId, 8.4800, 124.6350);
        $restB = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $validAddr = $this->createAddress($barangayId, 8.4850, 124.6400);
        $farAddr = $this->createAddress($barangayId, 8.5250, 124.6400); // > 3 km from validAddr
        $zeroAddr = $this->createAddress($barangayId, 0.0, 0.0);

        $builder = app(BatchBuilderService::class);
        $readyAt = CarbonImmutable::now('Asia/Manila');

        // 1. Ready order missing dropoff coords -> never held
        $chk1 = $this->createCheckout($customer->user_id);
        $o1Ready = $this->createOrder($chk1, $customer->user_id, $restA, $validAddr, 'ready', $readyAt, 1);
        DB::table('orders')->where('order_id', $o1Ready)->update(['delivery_address_id' => null]);
        $this->createOrder($chk1, $customer->user_id, $restB, $validAddr, 'preparing', null, 1);
        $this->assertFalse($builder->isHeldForMultiCartSibling([
            'order_id' => $o1Ready,
            'checkout_id' => $chk1,
            'ready_at' => $readyAt->toDateTimeString(),
            'pickup_lat' => 8.4800,
            'pickup_lng' => 124.6350,
            'delivery_address_id' => null,
            'dropoff_lat' => null,
            'dropoff_lng' => null,
            'has_verified_dropoff_coords' => false,
        ], $readyAt->addSeconds(30)));

        // 2. Sibling missing dropoff coords -> never held
        $chk2 = $this->createCheckout($customer->user_id);
        $o2Ready = $this->createOrder($chk2, $customer->user_id, $restA, $validAddr, 'ready', $readyAt, 1);
        $o2Sib = $this->createOrder($chk2, $customer->user_id, $restB, $validAddr, 'preparing', null, 1);
        DB::table('orders')->where('order_id', $o2Sib)->update(['delivery_address_id' => null]);
        $this->assertFalse($builder->isHeldForMultiCartSibling([
            'order_id' => $o2Ready,
            'checkout_id' => $chk2,
            'ready_at' => $readyAt->toDateTimeString(),
            'pickup_lat' => 8.4800,
            'pickup_lng' => 124.6350,
            'delivery_address_id' => $validAddr,
            'dropoff_lat' => 8.4850,
            'dropoff_lng' => 124.6400,
            'has_verified_dropoff_coords' => true,
        ], $readyAt->addSeconds(30)));

        // 3. Fallback/zero (0,0) coordinates -> never held
        $chk3 = $this->createCheckout($customer->user_id);
        $o3Ready = $this->createOrder($chk3, $customer->user_id, $restA, $validAddr, 'ready', $readyAt, 1);
        $this->createOrder($chk3, $customer->user_id, $restB, $zeroAddr, 'preparing', null, 1);
        $this->assertFalse($builder->isHeldForMultiCartSibling([
            'order_id' => $o3Ready,
            'checkout_id' => $chk3,
            'ready_at' => $readyAt->toDateTimeString(),
            'pickup_lat' => 8.4800,
            'pickup_lng' => 124.6350,
            'delivery_address_id' => $validAddr,
            'dropoff_lat' => 8.4850,
            'dropoff_lng' => 124.6400,
            'has_verified_dropoff_coords' => true,
        ], $readyAt->addSeconds(30)));

        // 4. Sibling dropoff spread > 3.0 km -> never held
        $chk4 = $this->createCheckout($customer->user_id);
        $o4Ready = $this->createOrder($chk4, $customer->user_id, $restA, $validAddr, 'ready', $readyAt, 1);
        $this->createOrder($chk4, $customer->user_id, $restB, $farAddr, 'preparing', null, 1);
        $this->assertFalse($builder->isHeldForMultiCartSibling([
            'order_id' => $o4Ready,
            'checkout_id' => $chk4,
            'ready_at' => $readyAt->toDateTimeString(),
            'pickup_lat' => 8.4800,
            'pickup_lng' => 124.6350,
            'delivery_address_id' => $validAddr,
            'dropoff_lat' => 8.4850,
            'dropoff_lng' => 124.6400,
            'has_verified_dropoff_coords' => true,
        ], $readyAt->addSeconds(30)));

        // 5. Valid coords within bounds -> held at +89s, released at +90s and +91s
        $chk5 = $this->createCheckout($customer->user_id);
        $o5Ready = $this->createOrder($chk5, $customer->user_id, $restA, $validAddr, 'ready', $readyAt, 1);
        $this->createOrder($chk5, $customer->user_id, $restB, $validAddr, 'accepted', null, 1);
        $spec5 = [
            'order_id' => $o5Ready,
            'checkout_id' => $chk5,
            'ready_at' => $readyAt->toDateTimeString(),
            'pickup_lat' => 8.4800,
            'pickup_lng' => 124.6350,
            'delivery_address_id' => $validAddr,
            'dropoff_lat' => 8.4850,
            'dropoff_lng' => 124.6400,
            'has_verified_dropoff_coords' => true,
        ];
        $this->assertTrue($builder->isHeldForMultiCartSibling($spec5, $readyAt->addSeconds(89)));
        $this->assertFalse($builder->isHeldForMultiCartSibling($spec5, $readyAt->addSeconds(90)));
        $this->assertFalse($builder->isHeldForMultiCartSibling($spec5, $readyAt->addSeconds(91)));
    }

    public function test_isolated_route_time_boundaries_detour_in_bag_and_total_trip(): void
    {
        $planner = app(RoutePlannerService::class);

        // 1. Dropoff detour > 12m (3 orders, same restaurant P1, 3 dropoffs ~0.9 km apart on motorcycle)
        // Total trip ~24.9m <= 45m, in-bag ~17.9m <= 25m, wait 0m <= 10m, dropoff spread ~1.8 km <= 3.0 km, detour ~14.6m > 12m
        $detourExceeded = [
            $this->makeOrderSpec(1, 10, 100, 1000, 8.4800, 124.6350, 8.4880, 124.6350, 1),
            $this->makeOrderSpec(2, 11, 100, 1001, 8.4800, 124.6350, 8.4960, 124.6350, 1),
            $this->makeOrderSpec(3, 12, 100, 1002, 8.4800, 124.6350, 8.4720, 124.6350, 1),
        ];
        $this->assertNull($planner->planCandidateRoute($detourExceeded, 'motorcycle'));

        // 2. In-bag time > 25m (2 orders on bicycle 12 km/h: P1 -> P2 = 1.2 km (~8.1m + 3m dwell = 11.1m detour <= 12m),
        // P2 -> shared D1 = 3.6 km (24.3m), total trip = 42.4m <= 45m, in-bag(Order 1) = 35.4m > 25m)
        $inBagExceeded = [
            $this->makeOrderSpec(1, 10, 100, 1000, 8.4800, 124.6350, 8.5232, 124.6350, 1, 888),
            $this->makeOrderSpec(2, 10, 101, 1000, 8.4908, 124.6350, 8.5232, 124.6350, 1, 888),
        ];
        $this->assertNull($planner->planCandidateRoute($inBagExceeded, 'bicycle'));

        // 3. Total trip time > 45m (2 orders on bicycle 12 km/h, riderOrigin ~9.5m from P1 so wait <= 10m,
        // P1 -> D1 = 24.0m so in-bag <= 25m, D1 -> D2 = 5.0m so detour(D2) <= 12m, total trip = 49.5m > 45m)
        $riderOrigin = ['latitude' => 8.4629, 'longitude' => 124.6350, 'age_seconds' => 10]; // ~1.9 km -> 9.5m wait
        $totalTripExceeded = [
            $this->makeOrderSpec(1, 10, 100, 1000, 8.4800, 124.6350, 8.5120, 124.6350, 1), // ~3.55 km -> 24.0m
            $this->makeOrderSpec(2, 11, 100, 1001, 8.4800, 124.6350, 8.5187, 124.6350, 1), // +0.74 km -> +5.0m
        ];
        $this->assertNull($planner->planCandidateRoute($totalTripExceeded, 'bicycle', $riderOrigin));
    }

    public function test_two_connection_concurrent_batch_builder_prevents_duplicate_and_orphan_batches(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $customer = $this->createUser('customer');
        $owner = $this->createUser('customer');
        $restA = $this->createRestaurant($owner->user_id, $barangayId, 8.4800, 124.6350);
        $custAddrId = $this->createAddress($barangayId, 8.4850, 124.6400);
        $checkoutId = $this->createCheckout($customer->user_id);
        $orderId = $this->createOrder($checkoutId, $customer->user_id, $restA, $custAddrId, 'ready', CarbonImmutable::now('Asia/Manila')->subMinutes(5), 2);

        $cfg = config('database.connections.mysql');
        $pdo = new \PDO(
            "mysql:host={$cfg['host']};port={$cfg['port']};dbname=salo_test;charset=utf8mb4",
            $cfg['username'],
            $cfg['password'],
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
        );
        $activeDb = $pdo->query('SELECT DATABASE()')->fetchColumn();
        $this->assertSame('salo_test', $activeDb);

        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT order_id FROM orders WHERE order_id = ? FOR UPDATE');
        $stmt->execute([$orderId]);
        $stmt->fetch();

        $workerScript = <<<'PHP'
require getcwd() . '/vendor/autoload.php';
putenv('APP_ENV=testing');
putenv('DB_DATABASE=salo_test');
$app = require getcwd() . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (\Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== 'salo_test') {
    fwrite(STDERR, 'Wrong DB');
    exit(2);
}
$cityId = (int) $argv[1];
$batches = app(\App\Features\Riders\Services\BatchBuilderService::class)->buildCandidateBatches($cityId, 'motorcycle');
echo 'CREATED:' . count($batches) . "\n";
PHP;
        $tmpScript = sys_get_temp_dir().DIRECTORY_SEPARATOR.'r3_b2_conc_'.uniqid().'.php';
        file_put_contents($tmpScript, "<?php\n".$workerScript);

        $proc = new \Symfony\Component\Process\Process([PHP_BINARY, $tmpScript, (string) $cityId], base_path(), [
            'APP_ENV' => 'testing',
            'DB_DATABASE' => 'salo_test',
        ]);
        $proc->start();

        usleep(400000);
        if (! $proc->isRunning()) {
            $pdo->rollBack();
            @unlink($tmpScript);
            $this->fail('Child BatchBuilderService exited early: '.$proc->getOutput().' ERR: '.$proc->getErrorOutput());
        }

        // Holding connection creates the sole candidate batch for $orderId and commits
        $now = now()->toDateTimeString();
        $insBatch = $pdo->prepare("INSERT INTO delivery_batches (rider_id, zone_city_id, batch_status, dispatch_state, dispatch_round, route_version, current_stop_seq, created_at, updated_at) VALUES (NULL, ?, 'building', 'building', 1, 1, 1, ?, ?)");
        $insBatch->execute([$cityId, $now, $now]);
        $wonBatchId = (int) $pdo->lastInsertId();
        $this->cleanup['batch_ids'][] = $wonBatchId;

        $insDeliv = $pdo->prepare("INSERT INTO deliveries (order_id, batch_id, rider_id, delivery_status, pickup_seq, dropoff_seq, created_at, updated_at) VALUES (?, ?, NULL, 'pending_assignment', 1, 2, ?, ?)");
        $insDeliv->execute([$orderId, $wonBatchId, $now, $now]);
        $this->cleanup['delivery_ids'][] = (int) $pdo->lastInsertId();

        $pdo->commit();
        $proc->wait();
        @unlink($tmpScript);

        $this->assertSame(0, $proc->getExitCode());
        $this->assertSame('CREATED:0', trim($proc->getOutput()));
        $this->assertSame(1, (int) DB::table('deliveries')->where('order_id', $orderId)->whereNotNull('active_order_key')->count());
        $this->assertSame(1, (int) DB::table('deliveries')->where('order_id', $orderId)->count());
        $this->assertSame(0, (int) DB::table('delivery_batches')->where('batch_status', 'building')->whereNotExists(function ($q): void {
            $q->select(DB::raw(1))->from('deliveries')->whereColumn('deliveries.batch_id', 'delivery_batches.batch_id');
        })->count());
        $this->assertSame(0, (int) DB::table('batch_offer_attempts')->count());
    }

    /**
     * @return array<string, mixed>
     */
    private function makeOrderSpec(
        int $orderId,
        int $customerId,
        int $restaurantId,
        ?int $deliveryAddressId,
        ?float $pickupLat,
        ?float $pickupLng,
        ?float $dropoffLat,
        ?float $dropoffLng,
        int $qty,
        ?int $checkoutId = null,
        bool $verifiedDropoff = true,
    ): array {
        return [
            'order_id' => $orderId,
            'checkout_id' => $checkoutId ?? ($orderId * 10),
            'customer_id' => $customerId,
            'restaurant_id' => $restaurantId,
            'delivery_address_id' => $deliveryAddressId,
            'pickup_lat' => $pickupLat,
            'pickup_lng' => $pickupLng,
            'dropoff_lat' => $dropoffLat,
            'dropoff_lng' => $dropoffLng,
            'has_verified_dropoff_coords' => $verifiedDropoff,
            'total_item_qty' => $qty,
        ];
    }

    /**
     * @return array{int, int}
     */
    private function resolveCityAndBarangay(): array
    {
        $row = DB::table('barangays as b')
            ->join('cities as c', 'c.city_id', '=', 'b.city_id')
            ->join('platform_service_areas as psa', 'psa.city_id', '=', 'c.city_id')
            ->where('psa.is_active', 1)
            ->first(['c.city_id', 'b.barangay_id']);

        if ($row) {
            return [(int) $row->city_id, (int) $row->barangay_id];
        }

        $b = DB::table('barangays')->first(['city_id', 'barangay_id']);

        return [(int) $b->city_id, (int) $b->barangay_id];
    }

    private function createUser(string $role): User
    {
        $id = (int) DB::table('users')->insertGetId([
            'username' => 'r3b2_'.uniqid(),
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => 'r3b2_'.uniqid().'@example.com',
            'password_hash' => Hash::make('Secret123!'),
            'user_role' => $role,
            'account_status' => 'active',
        ]);
        $this->cleanup['user_ids'][] = $id;

        return User::query()->findOrFail($id);
    }

    private function createAddress(int $barangayId, float $lat, float $lng): int
    {
        $addrId = (int) DB::table('addresses')->insertGetId([
            'barangay_id' => $barangayId,
            'street' => '123 R3B2 St',
            'latitude' => $lat,
            'longitude' => $lng,
        ]);
        $this->cleanup['address_ids'][] = $addrId;

        return $addrId;
    }

    private function createRestaurant(int $ownerUserId, int $barangayId, float $lat, float $lng): int
    {
        $addrId = $this->createAddress($barangayId, $lat, $lng);
        $restId = (int) DB::table('restaurants')->insertGetId([
            'restaurant_name' => 'R3B2 Kitchen '.uniqid(),
            'business_type' => 'restaurant',
            'ownership_structure' => 'sole_proprietorship',
            'contact_phone' => '09171112222',
            'business_email' => 'r3b2_biz_'.uniqid().'@example.com',
            'address_id' => $addrId,
            'restaurant_status' => 'active',
            'accepting_orders' => 1,
        ]);
        $this->cleanup['restaurant_ids'][] = $restId;

        return $restId;
    }

    private function createCheckout(int $customerId): int
    {
        $cid = (int) DB::table('checkouts')->insertGetId([
            'customer_id' => $customerId,
            'idempotency_key' => 'CHK-R3B2-'.uniqid(),
            'total_amount' => 200.00,
        ]);
        $this->cleanup['checkout_ids'][] = $cid;

        return $cid;
    }

    private function createOrder(
        int $checkoutId,
        int $customerId,
        int $restaurantId,
        int $addressId,
        string $status,
        ?CarbonImmutable $readyAt,
        int $qty,
    ): int {
        $oid = (int) DB::table('orders')->insertGetId([
            'checkout_id' => $checkoutId,
            'restaurant_id' => $restaurantId,
            'customer_id' => $customerId,
            'restaurant_name' => 'R3B2 Kitchen',
            'customer_name' => 'Customer',
            'order_reference' => 'ORD-R3B2-'.uniqid(),
            'order_type' => 'delivery',
            'order_status' => $status,
            'ready_at' => $readyAt?->toDateTimeString(),
            'delivery_address_id' => $addressId,
            'delivery_phone' => '+639171234567',
            'delivery_address_text' => 'Carmen, CDO',
            'delivery_recipient_name' => 'Customer',
            'subtotal_amount' => 160.00,
            'delivery_fee' => 40.00,
            'total_amount' => 200.00,
            'placed_at' => now(),
        ]);
        $this->cleanup['order_ids'][] = $oid;
        $this->cleanup['order_items_order_ids'][] = $oid;

        DB::table('order_items')->insert([
            'order_id' => $oid,
            'menu_item_id' => null,
            'item_name' => 'Test Dish',
            'unit_price' => 80.00,
            'quantity' => $qty,
            'line_total' => 80.00 * $qty,
        ]);

        return $oid;
    }
}

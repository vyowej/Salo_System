<?php

namespace Tests\Feature;

use App\Features\Riders\Services\RiderService;
use App\Features\Riders\Services\VerificationCodeService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RiderPhaseR3Batch4RouteProgressionTest extends TestCase
{
    private array $cleanup = [
        'order_items_order_ids' => [],
        'delivery_ids' => [],
        'order_ids' => [],
        'checkout_ids' => [],
        'batch_ids' => [],
        'restaurant_ids' => [],
        'address_ids' => [],
        'rider_ids' => [],
        'user_ids' => [],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('salo_test', DB::selectOne('SELECT DATABASE() AS db')->db);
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
            DB::table('payment_allocations')->whereIn('order_id', $this->cleanup['order_ids'])->delete();
            DB::table('deliveries')->whereIn('order_id', $this->cleanup['order_ids'])->delete();
            DB::table('orders')->whereIn('order_id', $this->cleanup['order_ids'])->delete();
        }
        if ($this->cleanup['batch_ids'] !== []) {
            DB::table('notifications')->where('related_entity_type', 'delivery_batches')->whereIn('related_entity_id', $this->cleanup['batch_ids'])->delete();
            DB::table('audit_logs')->where('entity_type', 'delivery_batches')->whereIn('entity_id', array_map('strval', $this->cleanup['batch_ids']))->delete();
            DB::table('batch_offer_attempts')->whereIn('batch_id', $this->cleanup['batch_ids'])->delete();
            DB::table('delivery_batches')->whereIn('batch_id', $this->cleanup['batch_ids'])->delete();
        }
        if ($this->cleanup['checkout_ids'] !== []) {
            DB::table('payments')->whereIn('checkout_id', $this->cleanup['checkout_ids'])->delete();
            DB::table('checkouts')->whereIn('checkout_id', $this->cleanup['checkout_ids'])->delete();
        }
        if ($this->cleanup['restaurant_ids'] !== []) {
            DB::table('restaurant_owners')->whereIn('restaurant_id', $this->cleanup['restaurant_ids'])->delete();
            DB::table('restaurants')->whereIn('restaurant_id', $this->cleanup['restaurant_ids'])->delete();
        }
        if ($this->cleanup['rider_ids'] !== []) {
            foreach ($this->cleanup['rider_ids'] as $rid) {
                Cache::forget("rider:online:{$rid}");
            }
            $riderBatches = DB::table('delivery_batches')->whereIn('rider_id', $this->cleanup['rider_ids'])->pluck('batch_id')->all();
            if ($riderBatches !== []) {
                DB::table('batch_offer_attempts')->whereIn('batch_id', $riderBatches)->delete();
                DB::table('deliveries')->whereIn('batch_id', $riderBatches)->delete();
                DB::table('delivery_batches')->whereIn('batch_id', $riderBatches)->delete();
            }
            DB::table('rider_locations')->whereIn('rider_id', $this->cleanup['rider_ids'])->delete();
            DB::table('riders')->whereIn('rider_id', $this->cleanup['rider_ids'])->delete();
        }
        if ($this->cleanup['user_ids'] !== []) {
            DB::table('notifications')->whereIn('user_id', $this->cleanup['user_ids'])->delete();
            DB::table('audit_logs')->whereIn('actor_user_id', $this->cleanup['user_ids'])->delete();
            DB::table('users')->whereIn('user_id', $this->cleanup['user_ids'])->delete();
        }
        if ($this->cleanup['address_ids'] !== []) {
            DB::table('addresses')->whereIn('address_id', $this->cleanup['address_ids'])->delete();
        }

        parent::tearDown();
    }

    public function test_two_order_interleaved_route_progression_and_completion_closes_batch(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');
        $riderUser = $this->createUser('customer');
        $riderId = $this->createOnlineRiderWithGps($riderUser, $cityId, 8.4800, 124.6350, $now);

        $owner = $this->createUser('customer');
        $rest1 = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $rest2 = $this->createRestaurant($owner->user_id, $barangayId, 8.4820, 124.6370);

        $cust1 = $this->createUser('customer');
        $cust2 = $this->createUser('customer');
        $addr1 = $this->createAddress($barangayId, 8.4850, 124.6400);
        $addr2 = $this->createAddress($barangayId, 8.4880, 124.6430);

        $order1 = $this->createReadyOrder($cust1->user_id, $rest1, $addr1, $now->subMinutes(5));
        $order2 = $this->createReadyOrder($cust2->user_id, $rest2, $addr2, $now->subMinutes(4));

        // Interleaved plan: P1=1, P2=2, D1=3, D2=4
        $batchId = $this->createAcceptedBatch($cityId, $riderId, [
            ['order_id' => $order1, 'pickup_seq' => 1, 'dropoff_seq' => 3],
            ['order_id' => $order2, 'pickup_seq' => 2, 'dropoff_seq' => 4],
        ]);

        // GET /api/rider/route/current returns all 4 stops in planned order
        $routeResp = $this->actingAs($riderUser)->getJson('/api/rider/route/current')
            ->assertOk()
            ->assertJsonPath('data.route.total_stops', 4)
            ->assertJsonPath('data.route.current_stop_seq', 1)
            ->assertJsonPath('data.route.route_version', 1)
            ->assertJsonPath('data.route.stops.0.seq', 1)
            ->assertJsonPath('data.route.stops.0.stop_type', 'PICKUP')
            ->assertJsonPath('data.route.stops.0.order_id', $order1)
            ->assertJsonPath('data.route.stops.1.seq', 2)
            ->assertJsonPath('data.route.stops.1.stop_type', 'PICKUP')
            ->assertJsonPath('data.route.stops.1.order_id', $order2)
            ->assertJsonPath('data.route.stops.2.seq', 3)
            ->assertJsonPath('data.route.stops.2.stop_type', 'DROPOFF')
            ->assertJsonPath('data.route.stops.3.seq', 4)
            ->assertJsonPath('data.route.stops.3.stop_type', 'DROPOFF');
        $this->assertCount(4, $routeResp->json('data.route.stops'));

        // Compatibility adapter /api/rider/deliveries/current returns order1 at stop 1
        $this->actingAs($riderUser)->getJson('/api/rider/deliveries/current')
            ->assertOk()
            ->assertJsonPath('data.delivery.order_id', $order1)
            ->assertJsonPath('data.delivery.batch_summary.total_stops', 4)
            ->assertJsonPath('data.delivery.batch_summary.current_stop_seq', 1);

        $codes = app(VerificationCodeService::class);

        // Guard checks at stop 1: cannot arrive at stop 2, cannot pickup without arrival, cannot pickup at stop 3
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/2/arrive', ['expected_route_version' => 1])
            ->assertStatus(409);
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/1/pickup', [
            'order_id' => $order1,
            'pickup_code' => $codes->derivePickupCode($order1),
            'expected_route_version' => 1,
        ])->assertStatus(409);
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/3/pickup', [
            'order_id' => $order1,
            'pickup_code' => $codes->derivePickupCode($order1),
            'expected_route_version' => 1,
        ])->assertStatus(409);

        // Stop 1: arrive + pickup -> advances to stop 2, route_version = 2
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/1/arrive', ['expected_route_version' => 1])
            ->assertOk()
            ->assertJsonPath('data.route.stops.0.stop_status', 'arrived');

        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/1/pickup', [
            'order_id' => $order1,
            'pickup_code' => $codes->derivePickupCode($order1),
            'expected_route_version' => 1,
        ])->assertOk()
            ->assertJsonPath('data.route.current_stop_seq', 2)
            ->assertJsonPath('data.route.route_version', 2);

        // Stale route_version=1 rejected with 409; completed stop 1 rejected with 409
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/2/arrive', ['expected_route_version' => 1])
            ->assertStatus(409)
            ->assertJsonPath('code', 'ROUTE_VERSION_CHANGED');
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/1/pickup', [
            'order_id' => $order1,
            'pickup_code' => $codes->derivePickupCode($order1),
            'expected_route_version' => 2,
        ])->assertStatus(409);

        // Stop 2: arrive + pickup order2 -> advances to stop 3 (dropoff order1), route_version = 3
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/2/arrive', ['expected_route_version' => 2])
            ->assertOk();
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/2/pickup', [
            'order_id' => $order2,
            'pickup_code' => $codes->derivePickupCode($order2),
            'expected_route_version' => 2,
        ])->assertOk()
            ->assertJsonPath('data.route.current_stop_seq', 3)
            ->assertJsonPath('data.route.route_version', 3);

        // Cannot verify PIN for order2 while current_stop_seq is 3 (order1 dropoff)
        $this->actingAs($riderUser)->postJson("/api/rider/orders/{$order2}/verify-pin", [
            'delivery_pin' => $codes->deriveDeliveryPin($order2),
            'expected_route_version' => 3,
        ])->assertStatus(409);

        // Stop 3: arrive + verify PIN + deliver order1 -> advances to stop 4, route_version = 5
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/3/arrive', ['expected_route_version' => 3])
            ->assertOk();
        $this->actingAs($riderUser)->postJson("/api/rider/orders/{$order1}/verify-pin", [
            'delivery_pin' => $codes->deriveDeliveryPin($order1),
            'expected_route_version' => 3,
        ])->assertOk()
            ->assertJsonPath('data.route.route_version', 4);

        $this->actingAs($riderUser)->post('/api/rider/deliveries/'.$order1.'/delivered', [
            'expected_route_version' => 4,
            'collected_amount' => 200.00,
            'proof_photo' => UploadedFile::fake()->image('pod1.jpg'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.delivery.delivery_status', 'delivered');

        $batchAfter1 = DB::table('delivery_batches')->where('batch_id', $batchId)->first();
        $this->assertSame('in_progress', $batchAfter1->batch_status);
        $this->assertSame('assigned', $batchAfter1->dispatch_state);
        $this->assertSame(4, (int) $batchAfter1->current_stop_seq);
        $this->assertSame(5, (int) $batchAfter1->route_version);

        // Compatibility adapter now returns order2
        $this->actingAs($riderUser)->getJson('/api/rider/deliveries/current')
            ->assertOk()
            ->assertJsonPath('data.delivery.order_id', $order2)
            ->assertJsonPath('data.delivery.batch_summary.current_stop_seq', 4);

        // Stop 4: arrive + verify PIN + deliver order2 -> closes batch (completed / closed)
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/4/arrive', ['expected_route_version' => 5])
            ->assertOk();
        $this->actingAs($riderUser)->postJson("/api/rider/orders/{$order2}/verify-pin", [
            'delivery_pin' => $codes->deriveDeliveryPin($order2),
            'expected_route_version' => 5,
        ])->assertOk()
            ->assertJsonPath('data.route.route_version', 6);

        $this->actingAs($riderUser)->post('/api/rider/deliveries/'.$order2.'/delivered', [
            'expected_route_version' => 6,
            'collected_amount' => 200.00,
            'proof_photo' => UploadedFile::fake()->image('pod2.jpg'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.delivery.delivery_status', 'delivered');

        $finalBatch = DB::table('delivery_batches')->where('batch_id', $batchId)->first();
        $this->assertSame('completed', $finalBatch->batch_status);
        $this->assertSame('closed', $finalBatch->dispatch_state);
        $this->assertNull($finalBatch->active_rider_key);
    }

    public function test_three_order_shared_restaurant_six_stops_and_failure_advances_route(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');
        $riderUser = $this->createUser('customer');
        $riderId = $this->createOnlineRiderWithGps($riderUser, $cityId, 8.4800, 124.6350, $now);

        $owner = $this->createUser('customer');
        $sharedRest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $rest3 = $this->createRestaurant($owner->user_id, $barangayId, 8.4820, 124.6370);

        $cust1 = $this->createUser('customer');
        $cust2 = $this->createUser('customer');
        $cust3 = $this->createUser('customer');
        $addr1 = $this->createAddress($barangayId, 8.4840, 124.6390);
        $addr2 = $this->createAddress($barangayId, 8.4860, 124.6410);
        $addr3 = $this->createAddress($barangayId, 8.4880, 124.6430);

        $order1 = $this->createReadyOrder($cust1->user_id, $sharedRest, $addr1, $now->subMinutes(6));
        $order2 = $this->createReadyOrder($cust2->user_id, $sharedRest, $addr2, $now->subMinutes(5));
        $order3 = $this->createReadyOrder($cust3->user_id, $rest3, $addr3, $now->subMinutes(4));

        // 3 orders -> 6 stops: P1=1, P2=2, P3=3, D1=4, D2=5, D3=6
        $batchId = $this->createAcceptedBatch($cityId, $riderId, [
            ['order_id' => $order1, 'pickup_seq' => 1, 'dropoff_seq' => 4],
            ['order_id' => $order2, 'pickup_seq' => 2, 'dropoff_seq' => 5],
            ['order_id' => $order3, 'pickup_seq' => 3, 'dropoff_seq' => 6],
        ]);

        $this->actingAs($riderUser)->getJson('/api/rider/route/current')
            ->assertOk()
            ->assertJsonPath('data.route.total_stops', 6)
            ->assertJsonPath('data.route.stops.0.seq', 1)
            ->assertJsonPath('data.route.stops.5.seq', 6);

        $codes = app(VerificationCodeService::class);

        // Pick up all 3 orders (including shared restaurant orders 1 and 2)
        foreach ([1 => $order1, 2 => $order2, 3 => $order3] as $seq => $oid) {
            $ver = $seq;
            $this->actingAs($riderUser)->postJson("/api/rider/route/stops/{$seq}/arrive", ['expected_route_version' => $ver])
                ->assertOk();
            $this->actingAs($riderUser)->postJson("/api/rider/route/stops/{$seq}/pickup", [
                'order_id' => $oid,
                'pickup_code' => $codes->derivePickupCode($oid),
                'expected_route_version' => $ver,
            ])->assertOk()
                ->assertJsonPath('data.route.current_stop_seq', $seq + 1)
                ->assertJsonPath('data.route.route_version', $ver + 1);
        }

        // Fail order1 at stop 4 -> advances current_stop_seq to 5 (order2 dropoff), route_version = 5
        $this->actingAs($riderUser)->postJson("/api/rider/deliveries/{$order1}/fail", [
            'failure_reason' => 'Customer unreachable',
            'expected_route_version' => 4,
        ])->assertOk()
            ->assertJsonPath('data.delivery.delivery_status', 'failed');

        $batchMid = DB::table('delivery_batches')->where('batch_id', $batchId)->first();
        $this->assertSame('in_progress', $batchMid->batch_status);
        $this->assertSame('assigned', $batchMid->dispatch_state);
        $this->assertSame(5, (int) $batchMid->current_stop_seq);
        $this->assertSame(5, (int) $batchMid->route_version);

        // Cannot progress failed stop 4 again
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/4/arrive', ['expected_route_version' => 5])
            ->assertStatus(409);

        // Fail order2 (stop 5) and order3 (stop 6) -> closes batch as cancelled / closed (no delivered orders)
        $this->actingAs($riderUser)->postJson("/api/rider/deliveries/{$order2}/fail", [
            'failure_reason' => 'Wrong address',
            'expected_route_version' => 5,
        ])->assertOk();
        $this->actingAs($riderUser)->postJson("/api/rider/deliveries/{$order3}/fail", [
            'failure_reason' => 'COD refused',
            'expected_route_version' => 6,
        ])->assertOk();

        $finalBatch = DB::table('delivery_batches')->where('batch_id', $batchId)->first();
        $this->assertSame('cancelled', $finalBatch->batch_status);
        $this->assertSame('closed', $finalBatch->dispatch_state);
        $this->assertNull($finalBatch->active_rider_key);
    }

    /**
     * @param  list<array{order_id: int, pickup_seq: int, dropoff_seq: int}>  $assignments
     */
    private function createAcceptedBatch(int $cityId, int $riderId, array $assignments): int
    {
        $now = now();
        $batchId = (int) DB::table('delivery_batches')->insertGetId([
            'rider_id' => $riderId,
            'zone_city_id' => $cityId,
            'batch_status' => 'accepted',
            'dispatch_state' => 'assigned',
            'dispatch_round' => 1,
            'route_version' => 1,
            'current_stop_seq' => 1,
            'accepted_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->cleanup['batch_ids'][] = $batchId;

        foreach ($assignments as $item) {
            $did = (int) DB::table('deliveries')->insertGetId([
                'order_id' => $item['order_id'],
                'batch_id' => $batchId,
                'rider_id' => $riderId,
                'delivery_status' => 'accepted',
                'pickup_seq' => $item['pickup_seq'],
                'dropoff_seq' => $item['dropoff_seq'],
                'rider_compensation' => 45.00,
                'assigned_at' => $now,
                'accepted_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->cleanup['delivery_ids'][] = $did;
        }

        return $batchId;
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
            'username' => 'r3b4a_'.uniqid(),
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => 'r3b4a_'.uniqid().'@example.com',
            'password_hash' => Hash::make('Secret123!'),
            'user_role' => $role,
            'account_status' => 'active',
        ]);
        $this->cleanup['user_ids'][] = $id;

        return User::query()->findOrFail($id);
    }

    private function createOnlineRiderWithGps(User $user, int $cityId, float $lat, float $lng, CarbonImmutable $now): int
    {
        $rid = (int) DB::table('riders')->insertGetId([
            'user_id' => $user->user_id,
            'vehicle_type' => 'bicycle',
            'emergency_contact_name' => 'Contact',
            'emergency_contact_relationship' => 'parent',
            'emergency_contact_phone' => '09170000044',
            'base_city_id' => $cityId,
            'rider_status' => 'active',
        ]);
        $this->cleanup['rider_ids'][] = $rid;

        $at = $now->toDateTimeString();
        DB::table('rider_locations')->insert([
            'rider_id' => $rid,
            'latitude' => $lat,
            'longitude' => $lng,
            'recorded_at' => $at,
            'created_at' => $at,
        ]);

        app(RiderService::class)->updateAvailability($user, 'online', Request::create('/api/rider/availability', 'PATCH'), $cityId);

        return $rid;
    }

    private function createAddress(int $barangayId, float $lat, float $lng): int
    {
        $addrId = (int) DB::table('addresses')->insertGetId([
            'barangay_id' => $barangayId,
            'street' => '123 R3B4A St',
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
            'restaurant_name' => 'R3B4A Kitchen '.uniqid(),
            'business_type' => 'restaurant',
            'ownership_structure' => 'sole_proprietorship',
            'contact_phone' => '09171112244',
            'business_email' => 'r3b4a_biz_'.uniqid().'@example.com',
            'address_id' => $addrId,
            'restaurant_status' => 'active',
            'accepting_orders' => 1,
        ]);
        $this->cleanup['restaurant_ids'][] = $restId;

        DB::table('restaurant_owners')->insert([
            'restaurant_id' => $restId,
            'user_id' => $ownerUserId,
            'joined_at' => now(),
        ]);

        return $restId;
    }

    private function createReadyOrder(int $customerId, int $restaurantId, int $addressId, CarbonImmutable $readyAt): int
    {
        $checkoutId = (int) DB::table('checkouts')->insertGetId([
            'customer_id' => $customerId,
            'idempotency_key' => 'CHK-R3B4A-'.uniqid(),
            'total_amount' => 200.00,
        ]);
        $this->cleanup['checkout_ids'][] = $checkoutId;

        $paymentId = (int) DB::table('payments')->insertGetId([
            'checkout_id' => $checkoutId,
            'customer_id' => $customerId,
            'payment_method' => 'cash',
            'payment_status' => 'pending',
            'amount' => 200.00,
        ]);

        $oid = (int) DB::table('orders')->insertGetId([
            'checkout_id' => $checkoutId,
            'restaurant_id' => $restaurantId,
            'customer_id' => $customerId,
            'restaurant_name' => 'R3B4A Kitchen',
            'customer_name' => 'Customer',
            'order_reference' => 'ORD-R3B4A-'.uniqid(),
            'order_type' => 'delivery',
            'order_status' => 'ready',
            'ready_at' => $readyAt->toDateTimeString(),
            'delivery_address_id' => $addressId,
            'delivery_phone' => '+639171234567',
            'delivery_address_text' => 'Carmen, CDO',
            'delivery_recipient_name' => 'Customer',
            'subtotal_amount' => 160.00,
            'delivery_fee' => 40.00,
            'total_amount' => 200.00,
            'placed_at' => $readyAt->subMinutes(10)->toDateTimeString(),
        ]);
        $this->cleanup['order_ids'][] = $oid;
        $this->cleanup['order_items_order_ids'][] = $oid;

        DB::table('payment_allocations')->insert([
            'payment_id' => $paymentId,
            'order_id' => $oid,
            'allocation_type' => 'order_payment',
            'amount' => 200.00,
        ]);

        DB::table('order_items')->insert([
            'order_id' => $oid,
            'menu_item_id' => null,
            'item_name' => 'Test Dish',
            'unit_price' => 160.00,
            'quantity' => 1,
            'line_total' => 160.00,
        ]);

        return $oid;
    }
}

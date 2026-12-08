<?php

namespace Tests\Feature;

use App\Features\Riders\Services\BatchBuilderService;
use App\Features\Riders\Services\RiderService;
use App\Features\Riders\Services\VerificationCodeService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RiderPhaseR3Batch4BDelayedUnbatchTest extends TestCase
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
        CarbonImmutable::setTestNow();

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

    public function test_delayed_unbatch_guards_boundary_detachment_rediscovery_and_remaining_route(): void
    {
        $baseNow = CarbonImmutable::parse('2026-12-08 13:00:00', 'Asia/Manila');
        CarbonImmutable::setTestNow($baseNow);

        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $riderUser = $this->createUser('customer');
        $riderId = $this->createOnlineRiderWithGps($riderUser, $cityId, 8.4800, 124.6350, $baseNow);
        $otherRiderUser = $this->createUser('customer');
        $this->createOnlineRiderWithGps($otherRiderUser, $cityId, 8.4805, 124.6355, $baseNow);

        $owner = $this->createUser('customer');
        $rest1 = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $rest2 = $this->createRestaurant($owner->user_id, $barangayId, 8.4820, 124.6370);
        $rest3 = $this->createRestaurant($owner->user_id, $barangayId, 8.4830, 124.6380);

        $cust1 = $this->createUser('customer');
        $cust2 = $this->createUser('customer');
        $cust3 = $this->createUser('customer');
        $addr1 = $this->createAddress($barangayId, 8.4840, 124.6390);
        $addr2 = $this->createAddress($barangayId, 8.4860, 124.6410);
        $addr3 = $this->createAddress($barangayId, 8.4880, 124.6430);

        $order1 = $this->createReadyOrder($cust1->user_id, $rest1, $addr1, $baseNow->subMinutes(5));
        $order2 = $this->createReadyOrder($cust2->user_id, $rest2, $addr2, $baseNow->subMinutes(4));
        $order3 = $this->createReadyOrder($cust3->user_id, $rest3, $addr3, $baseNow->subMinutes(3));

        // 3 orders -> 6 stops: P1=1, P2=2, P3=3, D1=4, D2=5, D3=6
        $batchId = $this->createAcceptedBatch($cityId, $riderId, [
            ['order_id' => $order1, 'pickup_seq' => 1, 'dropoff_seq' => 4],
            ['order_id' => $order2, 'pickup_seq' => 2, 'dropoff_seq' => 5],
            ['order_id' => $order3, 'pickup_seq' => 3, 'dropoff_seq' => 6],
        ]);

        // Guard 1: Cannot unbatch order1 at stop 1 when no other delivery is picked_up (even if arrived > 10m ago)
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/1/arrive', ['expected_route_version' => 1])
            ->assertOk();
        CarbonImmutable::setTestNow($baseNow->addMinutes(11));
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/1/unbatch-delayed', [
            'order_id' => $order1,
            'expected_route_version' => 1,
        ])->assertStatus(409);

        // Pick up order1 -> current_stop_seq = 2, route_version = 2
        CarbonImmutable::setTestNow($baseNow->addMinutes(1));
        $codes = app(VerificationCodeService::class);
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/1/pickup', [
            'order_id' => $order1,
            'pickup_code' => $codes->derivePickupCode($order1),
            'expected_route_version' => 1,
        ])->assertOk()
            ->assertJsonPath('data.route.current_stop_seq', 2)
            ->assertJsonPath('data.route.route_version', 2)
            ->assertJsonPath('data.route.has_picked_up_order', true);

        // Guard 2: Missing pickup_arrived_at on stop 2 is rejected
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/2/unbatch-delayed', [
            'order_id' => $order2,
            'expected_route_version' => 2,
        ])->assertStatus(409);

        // Guard 3: Non-current pickup stop (stop 3) is rejected
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/3/unbatch-delayed', [
            'order_id' => $order3,
            'expected_route_version' => 2,
        ])->assertStatus(409);

        // Arrive at stop 2 at t = 13:02:00
        $arrivedAt2 = $baseNow->addMinutes(2);
        CarbonImmutable::setTestNow($arrivedAt2);
        $arriveResp = $this->actingAs($riderUser)->postJson('/api/rider/route/stops/2/arrive', ['expected_route_version' => 2])
            ->assertOk();
        $this->assertNotNull($arriveResp->json('data.route.stops.1.unbatch_eligible_at'));

        // Guard 4: Exactly 10 minutes elapsed is REJECTED (must be > 10 minutes)
        CarbonImmutable::setTestNow($arrivedAt2->addMinutes(10));
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/2/unbatch-delayed', [
            'order_id' => $order2,
            'expected_route_version' => 2,
        ])->assertStatus(409);

        // Guard 5: Wrong rider cannot unbatch
        CarbonImmutable::setTestNow($arrivedAt2->addMinutes(10)->addSecond());
        $this->actingAs($otherRiderUser)->postJson('/api/rider/route/stops/2/unbatch-delayed', [
            'order_id' => $order2,
            'expected_route_version' => 2,
        ])->assertStatus(404);

        // Guard 6: Stale route_version returns 409 ROUTE_VERSION_CHANGED
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/2/unbatch-delayed', [
            'order_id' => $order2,
            'expected_route_version' => 1,
        ])->assertStatus(409)
            ->assertJsonPath('code', 'ROUTE_VERSION_CHANGED');

        // Guard 7: Already picked-up order1 cannot be unbatched at stop 2
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/2/unbatch-delayed', [
            'order_id' => $order1,
            'expected_route_version' => 2,
        ])->assertStatus(409);

        // Snapshot unrelated payment, order2, and original assigned_at before unbatch
        $order2Before = DB::table('orders')->where('order_id', $order2)->first();
        $delivery2Before = DB::table('deliveries')->where('order_id', $order2)->first(['assigned_at', 'accepted_at']);
        $this->assertNotNull($delivery2Before->assigned_at);
        $this->assertNotNull($delivery2Before->accepted_at);
        $payment2Before = DB::table('payment_allocations as pa')
            ->join('payments as p', 'p.payment_id', '=', 'pa.payment_id')
            ->where('pa.order_id', $order2)
            ->first(['p.payment_status', 'p.amount']);

        // > 10 minutes elapsed (10m 1s) -> SUCCEEDS
        $unbatchResp = $this->actingAs($riderUser)->postJson('/api/rider/route/stops/2/unbatch-delayed', [
            'order_id' => $order2,
            'expected_route_version' => 2,
            'notes' => 'Kitchen still preparing after 10+ minutes',
        ])->assertOk()
            ->assertJsonPath('data.detached_order_id', $order2)
            ->assertJsonPath('data.route_version', 3)
            ->assertJsonPath('data.current_stop_seq', 3)
            ->assertJsonPath('data.route.total_stops', 4)
            ->assertJsonPath('data.route.route_version', 3)
            ->assertJsonPath('data.route.current_stop_seq', 3);

        // Verify detached delivery fields cleared, accepted_at cleared for next rider, and original assigned_at preserved
        $detachedDeliv = DB::table('deliveries')->where('order_id', $order2)->first();
        $this->assertNull($detachedDeliv->batch_id);
        $this->assertNull($detachedDeliv->rider_id);
        $this->assertSame('pending_assignment', $detachedDeliv->delivery_status);
        $this->assertNull($detachedDeliv->pickup_seq);
        $this->assertNull($detachedDeliv->dropoff_seq);
        $this->assertNull($detachedDeliv->pickup_arrived_at);
        $this->assertNull($detachedDeliv->accepted_at);
        $this->assertSame($delivery2Before->assigned_at, $detachedDeliv->assigned_at);
        $this->assertSame($order2, (int) $detachedDeliv->active_order_key);

        // Unrelated order2 and payment state unchanged
        $order2After = DB::table('orders')->where('order_id', $order2)->first();
        $this->assertSame($order2Before->order_status, $order2After->order_status);
        $payment2After = DB::table('payment_allocations as pa')
            ->join('payments as p', 'p.payment_id', '=', 'pa.payment_id')
            ->where('pa.order_id', $order2)
            ->first(['p.payment_status', 'p.amount']);
        $this->assertSame($payment2Before->payment_status, $payment2After->payment_status);
        $this->assertSame($payment2Before->amount, $payment2After->amount);

        // Remaining batch stays in_progress / assigned, preserves completed stop 1 and relative order (P1=1, P3=3, D1=4, D3=6)
        $remainingBatch = DB::table('delivery_batches')->where('batch_id', $batchId)->first();
        $this->assertSame('in_progress', $remainingBatch->batch_status);
        $this->assertSame('assigned', $remainingBatch->dispatch_state);
        $this->assertSame($riderId, (int) $remainingBatch->rider_id);
        $this->assertSame(3, (int) $remainingBatch->current_stop_seq);
        $this->assertSame(3, (int) $remainingBatch->route_version);

        $stops = $unbatchResp->json('data.route.stops');
        $this->assertSame([1, 3, 4, 6], array_column($stops, 'seq'));
        $this->assertSame('completed', $stops[0]['stop_status']);

        // Repeated unbatch attempt with old or new route_version is rejected
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/2/unbatch-delayed', [
            'order_id' => $order2,
            'expected_route_version' => 2,
        ])->assertStatus(409)
            ->assertJsonPath('code', 'ROUTE_VERSION_CHANGED');
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/2/unbatch-delayed', [
            'order_id' => $order2,
            'expected_route_version' => 3,
        ])->assertStatus(409);

        // Detached order2 is rediscovered by BatchBuilderService into a new building batch
        $built = app(BatchBuilderService::class)->buildCandidateBatches($cityId, 'motorcycle', $arrivedAt2->addMinutes(12));
        $rediscoveredDelivery = DB::table('deliveries')->where('order_id', $order2)->first();
        $this->assertNotNull($rediscoveredDelivery->batch_id);
        $this->assertNotSame($batchId, (int) $rediscoveredDelivery->batch_id);
        $this->cleanup['batch_ids'][] = (int) $rediscoveredDelivery->batch_id;
        $this->assertGreaterThanOrEqual(1, count($built));
    }

    public function test_future_pickup_arrived_at_rejected_and_mid_transaction_exception_rolls_back_all_changes(): void
    {
        $baseNow = CarbonImmutable::parse('2026-12-08 14:00:00', 'Asia/Manila');
        CarbonImmutable::setTestNow($baseNow);

        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $riderUser = $this->createUser('customer');
        $riderId = $this->createOnlineRiderWithGps($riderUser, $cityId, 8.4800, 124.6350, $baseNow);

        $owner = $this->createUser('customer');
        $rest1 = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $rest2 = $this->createRestaurant($owner->user_id, $barangayId, 8.4820, 124.6370);

        $cust1 = $this->createUser('customer');
        $cust2 = $this->createUser('customer');
        $addr1 = $this->createAddress($barangayId, 8.4840, 124.6390);
        $addr2 = $this->createAddress($barangayId, 8.4860, 124.6410);

        $order1 = $this->createReadyOrder($cust1->user_id, $rest1, $addr1, $baseNow->subMinutes(5));
        $order2 = $this->createReadyOrder($cust2->user_id, $rest2, $addr2, $baseNow->subMinutes(4));

        $batchId = $this->createAcceptedBatch($cityId, $riderId, [
            ['order_id' => $order1, 'pickup_seq' => 1, 'dropoff_seq' => 3],
            ['order_id' => $order2, 'pickup_seq' => 2, 'dropoff_seq' => 4],
        ]);

        $codes = app(VerificationCodeService::class);
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/1/arrive', ['expected_route_version' => 1])->assertOk();
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/1/pickup', [
            'order_id' => $order1,
            'pickup_code' => $codes->derivePickupCode($order1),
            'expected_route_version' => 1,
        ])->assertOk();

        // 1. Future pickup_arrived_at timestamp must be rejected without mutating batch or delivery
        $futureArrived = $baseNow->addMinutes(5)->toDateTimeString();
        DB::table('deliveries')->where('order_id', $order2)->update(['pickup_arrived_at' => $futureArrived]);

        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/2/unbatch-delayed', [
            'order_id' => $order2,
            'expected_route_version' => 2,
        ])->assertStatus(409);

        $batchAfterFuture = DB::table('delivery_batches')->where('batch_id', $batchId)->first();
        $delivAfterFuture = DB::table('deliveries')->where('order_id', $order2)->first();
        $this->assertSame(2, (int) $batchAfterFuture->route_version);
        $this->assertSame(2, (int) $batchAfterFuture->current_stop_seq);
        $this->assertSame($batchId, (int) $delivAfterFuture->batch_id);
        $this->assertSame('accepted', $delivAfterFuture->delivery_status);

        // 2. Simulated exception after detachment + audit log (on notifications insert) rolls back all DB changes
        $pastArrived = $baseNow->subMinutes(15)->toDateTimeString();
        DB::table('deliveries')->where('order_id', $order2)->update(['pickup_arrived_at' => $pastArrived]);

        $shouldFail = true;
        DB::listen(static function ($query) use (&$shouldFail): void {
            $sql = strtolower($query->sql);
            if ($shouldFail && str_contains($sql, 'insert into `notifications`')) {
                $shouldFail = false;
                throw new \RuntimeException('Simulated post-detachment failure');
            }
        });

        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/2/unbatch-delayed', [
            'order_id' => $order2,
            'expected_route_version' => 2,
        ])->assertStatus(500);

        $batchAfterRollback = DB::table('delivery_batches')->where('batch_id', $batchId)->first();
        $delivAfterRollback = DB::table('deliveries')->where('order_id', $order2)->first();
        $this->assertSame(2, (int) $batchAfterRollback->route_version);
        $this->assertSame(2, (int) $batchAfterRollback->current_stop_seq);
        $this->assertSame($batchId, (int) $delivAfterRollback->batch_id);
        $this->assertSame($riderId, (int) $delivAfterRollback->rider_id);
        $this->assertSame('accepted', $delivAfterRollback->delivery_status);
        $this->assertSame($pastArrived, $delivAfterRollback->pickup_arrived_at);

        $this->assertSame(0, DB::table('audit_logs')
            ->where('entity_type', 'deliveries')
            ->where('entity_id', (string) $delivAfterRollback->delivery_id)
            ->where('action', 'rider_delayed_order_unbatched')
            ->count());
        $this->assertSame(0, DB::table('notifications')
            ->where('related_entity_type', 'order')
            ->where('related_entity_id', $order2)
            ->where('type', 'order_unbatched_delayed')
            ->count());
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
            'username' => 'r3b4b_'.uniqid(),
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => 'r3b4b_'.uniqid().'@example.com',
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
            'emergency_contact_phone' => '09170000045',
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
            'street' => '123 R3B4B St',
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
            'restaurant_name' => 'R3B4B Kitchen '.uniqid(),
            'business_type' => 'restaurant',
            'ownership_structure' => 'sole_proprietorship',
            'contact_phone' => '09171112245',
            'business_email' => 'r3b4b_biz_'.uniqid().'@example.com',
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
            'idempotency_key' => 'CHK-R3B4B-'.uniqid(),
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
            'restaurant_name' => 'R3B4B Kitchen',
            'customer_name' => 'Customer',
            'order_reference' => 'ORD-R3B4B-'.uniqid(),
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

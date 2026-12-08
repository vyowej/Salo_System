<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RiderPhaseR5TrackingAndEtaTest extends TestCase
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

    public function test_customer_receives_batch_eta_for_own_dropoff_and_stops_ahead_excludes_completed_stops(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');

        $riderUser = $this->createUser('customer', 'Pedro');
        $riderId = $this->createOnlineRiderWithGps($riderUser, $cityId, 8.4800, 124.6350, $now);

        $owner = $this->createUser('customer', 'Owner');
        $rest1 = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $rest2 = $this->createRestaurant($owner->user_id, $barangayId, 8.4820, 124.6370);

        $cust1 = $this->createUser('customer', 'BuyerOne');
        $cust2 = $this->createUser('customer', 'BuyerTwo');

        $order1 = $this->createOrderWithAddress($cust1->user_id, $rest1, $barangayId, 8.4850, 124.6400, 'out_for_delivery');
        $order2 = $this->createOrderWithAddress($cust2->user_id, $rest2, $barangayId, 8.4920, 124.6480, 'ready');

        $batchId = $this->createBatch($riderId, $cityId, 'accepted', 1, 1, $now);
        $this->createDelivery($order1, $batchId, $riderId, 'accepted', 1, 3);
        $this->createDelivery($order2, $batchId, $riderId, 'accepted', 2, 4);

        $res1 = $this->actingAs($cust1)->getJson("/api/customer/orders/{$order1}/tracking")
            ->assertOk()
            ->assertJsonPath('data.batch_status', 'accepted')
            ->assertJsonPath('data.stops_ahead_count', 2)
            ->assertJsonPath('data.rider_location_masked', false)
            ->json('data');

        $res2 = $this->actingAs($cust2)->getJson("/api/customer/orders/{$order2}/tracking")
            ->assertOk()
            ->assertJsonPath('data.batch_status', 'accepted')
            ->assertJsonPath('data.stops_ahead_count', 3)
            ->assertJsonPath('data.rider_location_masked', false)
            ->json('data');

        $this->assertNotNull($res1['eta_at']);
        $this->assertNotNull($res2['eta_at']);
        $this->assertTrue(
            CarbonImmutable::parse($res2['eta_at'])->greaterThan(CarbonImmutable::parse($res1['eta_at'])),
            'Order 2 ETA must target its own D2 dropoff after Order 1 D1 dropoff.'
        );

        // Complete Stop 1 (Pickup 1) and advance batch to Stop 2
        DB::table('deliveries')->where('order_id', $order1)->update([
            'delivery_status' => 'picked_up',
            'picked_up_at' => $now,
        ]);
        DB::table('delivery_batches')->where('batch_id', $batchId)->update([
            'batch_status' => 'in_progress',
            'current_stop_seq' => 2,
        ]);

        $this->actingAs($cust1)->getJson("/api/customer/orders/{$order1}/tracking")
            ->assertOk()
            ->assertJsonPath('data.batch_status', 'in_progress')
            ->assertJsonPath('data.stops_ahead_count', 1);

        $this->actingAs($cust2)->getJson("/api/customer/orders/{$order2}/tracking")
            ->assertOk()
            ->assertJsonPath('data.batch_status', 'in_progress')
            ->assertJsonPath('data.stops_ahead_count', 2);
    }

    public function test_gps_masking_during_earlier_customer_dropoff_and_unmasking_on_own_stop(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');

        $riderLat = 8.48512;
        $riderLng = 124.64034;
        $riderUser = $this->createUser('customer', 'Pedro');
        $riderId = $this->createOnlineRiderWithGps($riderUser, $cityId, $riderLat, $riderLng, $now);

        $admin = $this->createUser('admin', 'DispatchAdmin');
        $owner = $this->createUser('customer', 'Owner');
        $rest1 = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $rest2 = $this->createRestaurant($owner->user_id, $barangayId, 8.4820, 124.6370);

        $cust1 = $this->createUser('customer', 'BuyerOne');
        $cust2 = $this->createUser('customer', 'BuyerTwo');

        $order1 = $this->createOrderWithAddress($cust1->user_id, $rest1, $barangayId, 8.4850, 124.6400, 'out_for_delivery', 'Customer1 Private Lane 99');
        $order2 = $this->createOrderWithAddress($cust2->user_id, $rest2, $barangayId, 8.4920, 124.6480, 'out_for_delivery', 'Customer2 Avenue 10');

        // Both picked up; rider is currently serving Stop 3 (Customer 1's DROPOFF)
        $batchId = $this->createBatch($riderId, $cityId, 'in_progress', 3, 1, $now);
        $this->createDelivery($order1, $batchId, $riderId, 'picked_up', 1, 3);
        $this->createDelivery($order2, $batchId, $riderId, 'picked_up', 2, 4);

        // Customer 1 (currently served stop D1=3) receives exact GPS
        $this->actingAs($cust1)->getJson("/api/customer/orders/{$order1}/tracking")
            ->assertOk()
            ->assertJsonPath('data.rider_location_masked', false)
            ->assertJsonPath('data.stops_ahead_count', 0)
            ->assertJsonPath('data.rider_location.latitude', $riderLat)
            ->assertJsonPath('data.rider_location.longitude', $riderLng);

        // Customer 2 (later stop D2=4) receives masked null GPS, no leaked coords/address, but valid ETA & stops_ahead_count
        $maskedRes = $this->actingAs($cust2)->getJson("/api/customer/orders/{$order2}/tracking")
            ->assertOk()
            ->assertJsonPath('data.rider_location_masked', true)
            ->assertJsonPath('data.rider_location', null)
            ->assertJsonPath('data.stops_ahead_count', 1);

        $maskedData = $maskedRes->json('data');
        $this->assertNotNull($maskedData['eta_at']);
        $rawJson = (string) $maskedRes->getContent();
        $this->assertStringNotContainsString((string) $riderLat, $rawJson);
        $this->assertStringNotContainsString((string) $riderLng, $rawJson);
        $this->assertStringNotContainsString('Customer1 Private Lane 99', $rawJson);

        // Admin retains exact rider GPS during the same upstream stop
        $this->actingAs($admin)->getJson("/api/admin/orders/{$order2}/tracking")
            ->assertOk()
            ->assertJsonPath('data.rider_location_masked', false)
            ->assertJsonPath('data.rider_location.latitude', $riderLat)
            ->assertJsonPath('data.rider_location.longitude', $riderLng);

        // Rider retains exact route & origin GPS
        $this->actingAs($riderUser)->getJson('/api/rider/route/current')
            ->assertOk()
            ->assertJsonPath('data.route.origin.latitude', $riderLat)
            ->assertJsonPath('data.route.origin.longitude', $riderLng);

        // Complete D1 and advance current_stop_seq to 4 (Customer 2's DROPOFF) -> unmasked!
        DB::table('deliveries')->where('order_id', $order1)->update([
            'delivery_status' => 'delivered',
            'delivered_at' => $now,
        ]);
        DB::table('orders')->where('order_id', $order1)->update([
            'order_status' => 'delivered',
        ]);
        DB::table('delivery_batches')->where('batch_id', $batchId)->update([
            'current_stop_seq' => 4,
        ]);

        $this->actingAs($cust2)->getJson("/api/customer/orders/{$order2}/tracking")
            ->assertOk()
            ->assertJsonPath('data.rider_location_masked', false)
            ->assertJsonPath('data.stops_ahead_count', 0)
            ->assertJsonPath('data.rider_location.latitude', $riderLat)
            ->assertJsonPath('data.rider_location.longitude', $riderLng);
    }

    public function test_tracking_authorization_remains_strict_for_customers_and_admins(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');

        $riderUser = $this->createUser('customer', 'Pedro');
        $riderId = $this->createOnlineRiderWithGps($riderUser, $cityId, 8.4850, 124.6400, $now);

        $owner = $this->createUser('customer', 'Owner');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);

        $buyer = $this->createUser('customer', 'Buyer');
        $outsider = $this->createUser('customer', 'Outsider');

        $orderId = $this->createOrderWithAddress($buyer->user_id, $rest, $barangayId, 8.4890, 124.6440, 'out_for_delivery');
        $batchId = $this->createBatch($riderId, $cityId, 'in_progress', 2, 1, $now);
        $this->createDelivery($orderId, $batchId, $riderId, 'picked_up', 1, 2);

        $this->getJson("/api/customer/orders/{$orderId}/tracking")->assertStatus(401);
        $this->actingAs($outsider)->getJson("/api/customer/orders/{$orderId}/tracking")->assertStatus(403);
        $this->actingAs($buyer)->getJson("/api/admin/orders/{$orderId}/tracking")->assertStatus(403);
    }

    public function test_emergency_pause_returns_null_eta_and_exposes_batch_status(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');

        $riderUser = $this->createUser('customer', 'Pedro');
        $riderId = $this->createOnlineRiderWithGps($riderUser, $cityId, 8.4850, 124.6400, $now);

        $owner = $this->createUser('customer', 'Owner');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $cust1 = $this->createUser('customer', 'BuyerOne');
        $cust2 = $this->createUser('customer', 'BuyerTwo');

        $order1 = $this->createOrderWithAddress($cust1->user_id, $rest, $barangayId, 8.4860, 124.6410, 'out_for_delivery');
        $order2 = $this->createOrderWithAddress($cust2->user_id, $rest, $barangayId, 8.4900, 124.6450, 'out_for_delivery');

        // Paused while rider is at Stop 3 (D1)
        $batchId = $this->createBatch($riderId, $cityId, 'paused_emergency', 3, 2, $now);
        $this->createDelivery($order1, $batchId, $riderId, 'picked_up', 1, 3);
        $this->createDelivery($order2, $batchId, $riderId, 'picked_up', 2, 4);

        $this->actingAs($cust1)->getJson("/api/customer/orders/{$order1}/tracking")
            ->assertOk()
            ->assertJsonPath('data.batch_status', 'paused_emergency')
            ->assertJsonPath('data.eta_at', null);

        // Customer 2 also gets null ETA and stays GPS-masked during upstream D1 pause
        $this->actingAs($cust2)->getJson("/api/customer/orders/{$order2}/tracking")
            ->assertOk()
            ->assertJsonPath('data.batch_status', 'paused_emergency')
            ->assertJsonPath('data.eta_at', null)
            ->assertJsonPath('data.rider_location_masked', true)
            ->assertJsonPath('data.rider_location', null);
    }

    public function test_missing_stale_approximate_and_unassigned_deliveries_return_null_eta(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');

        $owner = $this->createUser('customer', 'Owner');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $buyer = $this->createUser('customer', 'Buyer');

        // 1. Unassigned delivery (no batch, no rider)
        $unassignedOrder = $this->createOrderWithAddress($buyer->user_id, $rest, $barangayId, 8.4890, 124.6440, 'ready');
        $this->actingAs($buyer)->getJson("/api/customer/orders/{$unassignedOrder}/tracking")
            ->assertOk()
            ->assertJsonPath('data.eta_at', null)
            ->assertJsonPath('data.stops_ahead_count', 0)
            ->assertJsonPath('data.batch_status', null)
            ->assertJsonPath('data.rider_location', null)
            ->assertJsonPath('data.rider_location_masked', false);

        // 2. Active batch with missing rider GPS
        $riderUser = $this->createUser('customer', 'NoGpsRider');
        $riderId = $this->createRiderRecord($riderUser, $cityId);
        $assignedOrder = $this->createOrderWithAddress($buyer->user_id, $rest, $barangayId, 8.4890, 124.6440, 'out_for_delivery');
        $batchId = $this->createBatch($riderId, $cityId, 'in_progress', 2, 1, $now);
        $this->createDelivery($assignedOrder, $batchId, $riderId, 'picked_up', 1, 2);

        $this->actingAs($buyer)->getJson("/api/customer/orders/{$assignedOrder}/tracking")
            ->assertOk()
            ->assertJsonPath('data.eta_at', null)
            ->assertJsonPath('data.rider_location', null);

        // 3. Stale rider GPS (> 120s old) must not fabricate ETA
        DB::table('rider_locations')->insert([
            'rider_id' => $riderId,
            'latitude' => 8.4830,
            'longitude' => 124.6380,
            'accuracy_meters' => 10.0,
            'recorded_at' => $now->subSeconds(180)->toDateTimeString(),
            'created_at' => $now->subSeconds(180),
        ]);

        $this->actingAs($buyer)->getJson("/api/customer/orders/{$assignedOrder}/tracking")
            ->assertOk()
            ->assertJsonPath('data.eta_at', null)
            ->assertJsonPath('data.rider_location.is_stale', true);

        // 4. Fresh GPS but approximate destination (delivery_address_id = null) -> eta_at null
        DB::table('rider_locations')->insert([
            'rider_id' => $riderId,
            'latitude' => 8.4835,
            'longitude' => 124.6385,
            'accuracy_meters' => 10.0,
            'recorded_at' => $now->toDateTimeString(),
            'created_at' => $now,
        ]);
        DB::table('orders')->where('order_id', $assignedOrder)->update([
            'delivery_address_id' => null,
        ]);

        $this->actingAs($buyer)->getJson("/api/customer/orders/{$assignedOrder}/tracking")
            ->assertOk()
            ->assertJsonPath('data.eta_at', null);
    }

    public function test_resequencing_and_cancellation_update_eta_and_stops_ahead_on_next_read(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');

        $riderUser = $this->createUser('customer', 'Pedro');
        $riderId = $this->createOnlineRiderWithGps($riderUser, $cityId, 8.4800, 124.6350, $now);

        $owner = $this->createUser('customer', 'Owner');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);

        $cust1 = $this->createUser('customer', 'BuyerOne');
        $cust2 = $this->createUser('customer', 'BuyerTwo');

        $order1 = $this->createOrderWithAddress($cust1->user_id, $rest, $barangayId, 8.4850, 124.6400, 'out_for_delivery');
        $order2 = $this->createOrderWithAddress($cust2->user_id, $rest, $barangayId, 8.4920, 124.6480, 'out_for_delivery');

        // Initially: P1=1 (done), P2=2 (done), D1=3 (current), D2=4
        $batchId = $this->createBatch($riderId, $cityId, 'in_progress', 3, 1, $now);
        $this->createDelivery($order1, $batchId, $riderId, 'picked_up', 1, 3);
        $this->createDelivery($order2, $batchId, $riderId, 'picked_up', 2, 4);

        $beforeData = $this->actingAs($cust2)->getJson("/api/customer/orders/{$order2}/tracking")
            ->assertOk()
            ->assertJsonPath('data.stops_ahead_count', 1)
            ->assertJsonPath('data.rider_location_masked', true)
            ->json('data');
        $this->assertNotNull($beforeData['eta_at']);

        // Simulate resequencing D2 before D1 (route_version = 2, D2=3, D1=4)
        DB::table('deliveries')->where('order_id', $order2)->update(['dropoff_seq' => 3]);
        DB::table('deliveries')->where('order_id', $order1)->update(['dropoff_seq' => 4]);
        DB::table('delivery_batches')->where('batch_id', $batchId)->update(['route_version' => 2]);

        $reseqData = $this->actingAs($cust2)->getJson("/api/customer/orders/{$order2}/tracking")
            ->assertOk()
            ->assertJsonPath('data.stops_ahead_count', 0)
            ->assertJsonPath('data.rider_location_masked', false)
            ->json('data');
        $this->assertTrue(
            CarbonImmutable::parse($reseqData['eta_at'])->lessThan(CarbonImmutable::parse($beforeData['eta_at'])),
            'Resequencing D2 earlier must reduce ETA on next read.'
        );

        // Order 1 (now D1=4 behind D2=3) sees 1 stop ahead before cancellation
        $this->actingAs($cust1)->getJson("/api/customer/orders/{$order1}/tracking")
            ->assertOk()
            ->assertJsonPath('data.stops_ahead_count', 1);

        // Simulate cancelling Order 2 -> Order 1 sees 0 stops ahead (cancelled stop excluded)
        DB::table('deliveries')->where('order_id', $order2)->update(['delivery_status' => 'cancelled']);
        DB::table('orders')->where('order_id', $order2)->update(['order_status' => 'cancelled']);

        $this->actingAs($cust1)->getJson("/api/customer/orders/{$order1}/tracking")
            ->assertOk()
            ->assertJsonPath('data.stops_ahead_count', 0);
    }

    /**
     * @return array{int, int}
     */
    private function resolveCityAndBarangay(): array
    {
        $row = DB::table('barangays as b')
            ->join('cities as c', 'c.city_id', '=', 'b.city_id')
            ->select(['c.city_id', 'b.barangay_id'])
            ->first();

        $this->assertNotNull($row, 'Expected at least one city/barangay in salo_test.');

        return [(int) $row->city_id, (int) $row->barangay_id];
    }

    private function createUser(string $role, string $firstName): User
    {
        $suffix = uniqid('', true);
        $userId = DB::table('users')->insertGetId([
            'username' => 'r5t_'.uniqid(),
            'first_name' => $firstName,
            'last_name' => 'TestUser',
            'email' => "r5_track_{$suffix}@example.com",
            'phone_number' => '0917'.random_int(1000000, 9999999),
            'password_hash' => Hash::make('password123'),
            'user_role' => $role,
            'account_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->cleanup['user_ids'][] = $userId;

        return User::findOrFail($userId);
    }

    private function createRiderRecord(User $user, int $cityId): int
    {
        $riderId = DB::table('riders')->insertGetId([
            'user_id' => $user->user_id,
            'vehicle_type' => 'bicycle',
            'emergency_contact_name' => 'Contact',
            'emergency_contact_relationship' => 'parent',
            'emergency_contact_phone' => '09170000055',
            'rider_status' => 'active',
            'base_city_id' => $cityId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->cleanup['rider_ids'][] = $riderId;

        return $riderId;
    }

    private function createOnlineRiderWithGps(User $user, int $cityId, float $lat, float $lng, CarbonImmutable $now): int
    {
        $riderId = $this->createRiderRecord($user, $cityId);

        DB::table('rider_locations')->insert([
            'rider_id' => $riderId,
            'latitude' => $lat,
            'longitude' => $lng,
            'accuracy_meters' => 10.0,
            'recorded_at' => $now->toDateTimeString(),
            'created_at' => $now,
        ]);

        Cache::put("rider:online:{$riderId}", [
            'rider_id' => $riderId,
            'zone_city_id' => $cityId,
            'last_seen_at' => $now->toIso8601String(),
        ], 600);

        return $riderId;
    }

    private function createRestaurant(int $ownerUserId, int $barangayId, float $lat, float $lng): int
    {
        $addrId = DB::table('addresses')->insertGetId([
            'barangay_id' => $barangayId,
            'street' => 'Resto St '.random_int(1, 999),
            'latitude' => $lat,
            'longitude' => $lng,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->cleanup['address_ids'][] = $addrId;

        $restId = DB::table('restaurants')->insertGetId([
            'restaurant_name' => 'R5 Resto '.random_int(100, 999),
            'business_type' => 'restaurant',
            'ownership_structure' => 'sole_proprietorship',
            'contact_phone' => '09171112255',
            'business_email' => 'r5resto_'.uniqid().'@example.com',
            'address_id' => $addrId,
            'offers_delivery' => 1,
            'offers_pickup' => 1,
            'offers_dine_in' => 0,
            'accepting_orders' => 1,
            'restaurant_status' => 'active',
            'is_published' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->cleanup['restaurant_ids'][] = $restId;

        DB::table('restaurant_owners')->insert([
            'restaurant_id' => $restId,
            'user_id' => $ownerUserId,
            'joined_at' => now(),
        ]);

        return $restId;
    }

    private function createOrderWithAddress(
        int $customerId,
        int $restaurantId,
        int $barangayId,
        float $lat,
        float $lng,
        string $status,
        string $street = 'Delivery St 10',
    ): int {
        $addrId = DB::table('addresses')->insertGetId([
            'barangay_id' => $barangayId,
            'street' => $street,
            'latitude' => $lat,
            'longitude' => $lng,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->cleanup['address_ids'][] = $addrId;

        $checkoutId = DB::table('checkouts')->insertGetId([
            'customer_id' => $customerId,
            'checkout_status' => 'pending',
            'total_amount' => 249.00,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->cleanup['checkout_ids'][] = $checkoutId;

        $orderId = DB::table('orders')->insertGetId([
            'checkout_id' => $checkoutId,
            'restaurant_id' => $restaurantId,
            'customer_id' => $customerId,
            'restaurant_name' => 'R5 Resto',
            'customer_name' => 'Customer',
            'order_reference' => 'ORD-R5A-'.uniqid(),
            'order_type' => 'delivery',
            'order_status' => $status,
            'delivery_address_id' => $addrId,
            'delivery_address_text' => $street.', Test City',
            'delivery_latitude' => $lat,
            'delivery_longitude' => $lng,
            'subtotal_amount' => 200.00,
            'delivery_fee' => 49.00,
            'total_amount' => 249.00,
            'placed_at' => now(),
            'ready_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->cleanup['order_ids'][] = $orderId;
        $this->cleanup['order_items_order_ids'][] = $orderId;

        return $orderId;
    }

    private function createBatch(
        int $riderId,
        int $cityId,
        string $status,
        int $currentStopSeq,
        int $routeVersion,
        CarbonImmutable $now,
    ): int {
        $batchId = DB::table('delivery_batches')->insertGetId([
            'rider_id' => $riderId,
            'zone_city_id' => $cityId,
            'batch_status' => $status,
            'dispatch_state' => 'assigned',
            'dispatch_round' => 1,
            'current_stop_seq' => $currentStopSeq,
            'route_version' => $routeVersion,
            'accepted_at' => $now->subMinutes(5),
            'created_at' => $now->subMinutes(6),
            'updated_at' => $now,
        ]);
        $this->cleanup['batch_ids'][] = $batchId;

        return $batchId;
    }

    private function createDelivery(
        int $orderId,
        int $batchId,
        int $riderId,
        string $status,
        int $pickupSeq,
        int $dropoffSeq,
    ): int {
        $deliveryId = DB::table('deliveries')->insertGetId([
            'order_id' => $orderId,
            'batch_id' => $batchId,
            'rider_id' => $riderId,
            'delivery_status' => $status,
            'pickup_seq' => $pickupSeq,
            'dropoff_seq' => $dropoffSeq,
            'rider_compensation' => 35.00,
            'assigned_at' => now()->subMinutes(5),
            'accepted_at' => now()->subMinutes(5),
            'picked_up_at' => $status === 'picked_up' ? now()->subMinutes(2) : null,
            'created_at' => now()->subMinutes(5),
            'updated_at' => now(),
        ]);
        $this->cleanup['delivery_ids'][] = $deliveryId;

        return $deliveryId;
    }
}

<?php

namespace Tests\Feature;

use App\Features\Connect\Services\OrderConnectService;
use App\Features\Orders\Services\DeliveryFeeCalculator;
use App\Features\Riders\Services\VerificationCodeService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class RiderPhaseR2BRouteExecutionTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function createUser(string $role = 'customer', string $prefix = 'r2b'): User
    {
        return User::forceCreate([
            'username' => "{$prefix}_".random_int(10000, 99999),
            'first_name' => ucfirst($prefix),
            'last_name' => 'Tester',
            'phone_number' => '+639171234567',
            'email' => "{$prefix}_".random_int(10000, 99999).'@example.com',
            'password_hash' => Hash::make('SecretPass123!'),
            'user_role' => $role,
            'account_status' => 'active',
        ]);
    }

    private function ensureServiceArea(): array
    {
        $provinceId = (int) (DB::table('provinces')->where('province_name', 'Metro Manila')->value('province_id')
            ?? DB::table('provinces')->insertGetId(['province_name' => 'Metro Manila']));

        $cityId = (int) (DB::table('cities')->where('province_id', $provinceId)->where('city_name', 'Quezon City')->value('city_id')
            ?? DB::table('cities')->insertGetId(['province_id' => $provinceId, 'city_name' => 'Quezon City']));

        $barangayId = (int) (DB::table('barangays')->where('city_id', $cityId)->where('barangay_name', 'Diliman')->value('barangay_id')
            ?? DB::table('barangays')->insertGetId(['city_id' => $cityId, 'barangay_name' => 'Diliman']));

        if (! DB::table('platform_service_areas')->where('city_id', $cityId)->where('barangay_id', $barangayId)->exists()) {
            DB::table('platform_service_areas')->insert([
                'province_id' => $provinceId,
                'city_id' => $cityId,
                'barangay_id' => $barangayId,
                'area_level' => 'barangay',
                'is_active' => 1,
                'center_latitude' => 14.6549,
                'center_longitude' => 121.0645,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return ['province_id' => $provinceId, 'city_id' => $cityId, 'barangay_id' => $barangayId];
    }

    private function createRider(User $user, int $cityId, string $vehicleType = 'motorcycle'): int
    {
        $isWalking = $vehicleType === 'walking';

        return (int) DB::table('riders')->insertGetId([
            'user_id' => $user->user_id,
            'vehicle_type' => $vehicleType,
            'vehicle_year' => $isWalking ? null : 2023,
            'plate_number' => $isWalking ? null : 'R2B'.random_int(100, 999),
            'vehicle_ownership' => $isWalking ? null : 'personally_owned',
            'emergency_contact_name' => 'Emergency Contact',
            'emergency_contact_relationship' => 'sibling',
            'emergency_contact_phone' => '09171112222',
            'base_city_id' => $cityId,
            'rider_status' => 'active',
            'approved_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createReadyOrder(
        User $owner,
        User $customer,
        bool $withVerifiedDropoffAddress = true,
        string $paymentMethod = 'cash',
        string $paymentStatus = 'pending',
    ): array {
        $area = $this->ensureServiceArea();

        $restAddrId = app(\App\Support\AddressService::class)->createAddress([
            'province' => 'Metro Manila',
            'city' => 'Quezon City',
            'barangay' => 'Diliman',
            'street' => '100 Kitchen Ave',
            'latitude' => 14.6510,
            'longitude' => 121.0500,
        ]);

        $restaurantId = (int) DB::table('restaurants')->insertGetId([
            'restaurant_name' => 'R2B Bistro '.random_int(10, 99),
            'business_type' => 'restaurant',
            'ownership_structure' => 'sole_proprietorship',
            'contact_phone' => '09171112222',
            'business_email' => 'r2b_'.random_int(1000, 9999).'@example.com',
            'address_id' => $restAddrId,
            'offers_delivery' => 1,
            'offers_pickup' => 1,
            'offers_dine_in' => 1,
            'accepting_orders' => 1,
            'restaurant_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('restaurant_owners')->insert([
            'restaurant_id' => $restaurantId,
            'user_id' => $owner->user_id,
            'joined_at' => now(),
        ]);

        $deliveryAddressId = null;
        if ($withVerifiedDropoffAddress) {
            $deliveryAddressId = app(\App\Support\AddressService::class)->createAddress([
                'province' => 'Metro Manila',
                'city' => 'Quezon City',
                'barangay' => 'Diliman',
                'street' => '456 Customer St',
                'latitude' => 14.6610,
                'longitude' => 121.0650,
            ]);
        } else {
            // Legacy address with NULL coordinates
            $deliveryAddressId = (int) DB::table('addresses')->insertGetId([
                'barangay_id' => $area['barangay_id'],
                'street' => '789 Legacy No-Pin St',
                'latitude' => null,
                'longitude' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $checkoutId = (int) DB::table('checkouts')->insertGetId([
            'customer_id' => $customer->user_id,
            'idempotency_key' => 'r2b-'.random_int(100000, 999999),
            'checkout_status' => 'pending',
            'total_amount' => 299.00,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $orderId = (int) DB::table('orders')->insertGetId([
            'checkout_id' => $checkoutId,
            'customer_id' => $customer->user_id,
            'restaurant_id' => $restaurantId,
            'restaurant_name' => 'R2B Bistro',
            'order_reference' => 'SALO-R2B-'.random_int(100000, 999999),
            'order_type' => 'delivery',
            'order_priority' => 'standard',
            'order_status' => 'ready',
            'customer_name' => $customer->first_name.' '.$customer->last_name,
            'delivery_address_id' => $deliveryAddressId,
            'delivery_recipient_name' => 'Juan Customer',
            'delivery_phone' => '+639171234567',
            'delivery_address_text' => '456 Customer St, Diliman, Quezon City, Metro Manila',
            'delivery_latitude' => $withVerifiedDropoffAddress ? 14.6610 : 14.6549,
            'delivery_longitude' => $withVerifiedDropoffAddress ? 121.0650 : 121.0645,
            'subtotal_amount' => 250.00,
            'delivery_fee' => 49.00,
            'total_amount' => 299.00,
            'placed_at' => now(),
            'ready_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $paymentId = (int) DB::table('payments')->insertGetId([
            'checkout_id' => $checkoutId,
            'customer_id' => $customer->user_id,
            'payment_method' => $paymentMethod,
            'payment_status' => $paymentStatus,
            'amount' => 299.00,
            'paid_at' => $paymentStatus === 'paid' ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('payment_allocations')->insert([
            'payment_id' => $paymentId,
            'order_id' => $orderId,
            'allocation_type' => 'order_payment',
            'amount' => 299.00,
            'created_at' => now(),
        ]);

        return [$restaurantId, $orderId, $paymentId];
    }

    public function test_route_planning_gps_freshness_legacy_address_and_eta_tiers(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-02 12:00:00', 'Asia/Manila'));

        $area = $this->ensureServiceArea();
        $owner = $this->createUser('customer', 'own');
        $customer = $this->createUser('customer', 'cus');
        $riderUser = $this->createUser('customer', 'rid');
        $riderId = $this->createRider($riderUser, $area['city_id'], 'walking');

        [, $orderId] = $this->createReadyOrder($owner, $customer, withVerifiedDropoffAddress: false);

        $this->actingAs($riderUser)->patchJson('/api/rider/availability', ['status' => 'online'])->assertOk();
        $this->actingAs($riderUser)->postJson("/api/rider/deliveries/{$orderId}/accept")->assertOk();

        // Stale GPS (180 seconds old) while rider is still online -> origin_gps_stale = true, origin = null
        DB::table('rider_locations')->insert([
            'rider_id' => $riderId,
            'latitude' => 14.6480,
            'longitude' => 121.0450,
            'recorded_at' => CarbonImmutable::now('Asia/Manila')->subSeconds(180)->toDateTimeString(),
            'created_at' => now(),
        ]);

        $staleRes = $this->actingAs($riderUser)
            ->getJson('/api/rider/route/current')
            ->assertOk()
            ->assertJsonPath('data.route.origin_gps_stale', true)
            ->assertJsonPath('data.route.origin', null)
            ->assertJsonPath('data.route.stops.1.destination_pin_is_approximate', true)
            ->assertJsonPath('data.route.stops.1.latitude', null)
            ->assertJsonPath('data.route.stops.1.longitude', null);

        $this->assertStringContainsString(
            'google.com/maps/search/?api=1&query=',
            (string) $staleRes->json('data.route.stops.1.navigation_url')
        );
        $this->assertNull($staleRes->json('data.route.stops.0.distance_meters'));

        // Fresh GPS (30 seconds old) -> origin_gps_stale = false, haversine * 1.35 & walking 4.5 km/h ETA calculated
        DB::table('rider_locations')->insert([
            'rider_id' => $riderId,
            'latitude' => 14.6480,
            'longitude' => 121.0450,
            'recorded_at' => CarbonImmutable::now('Asia/Manila')->subSeconds(30)->toDateTimeString(),
            'created_at' => now(),
        ]);

        $freshRes = $this->actingAs($riderUser)
            ->getJson('/api/rider/route/current')
            ->assertOk()
            ->assertJsonPath('data.route.origin_gps_stale', false)
            ->assertJsonPath('data.route.vehicle_type', 'walking')
            ->assertJsonPath('data.route.stops.0.dwell_minutes', 3)
            ->assertJsonPath('data.route.stops.1.dwell_minutes', 4);

        $expectedRoadMeters = round(DeliveryFeeCalculator::haversineMeters(14.6480, 121.0450, 14.6510, 121.0500) * 1.35, 1);
        $expectedTravelMin = round((($expectedRoadMeters / 1000.0) / 4.5) * 60.0, 1);

        $this->assertSame($expectedRoadMeters, (float) $freshRes->json('data.route.stops.0.distance_meters'));
        $this->assertSame($expectedTravelMin, (float) $freshRes->json('data.route.stops.0.estimated_travel_minutes'));
        $this->assertNotNull($freshRes->json('data.route.stops.0.eta_at'));
        // Legacy approximate destination keeps ETA/coords null
        $this->assertNull($freshRes->json('data.route.stops.1.eta_at'));
    }

    public function test_complete_single_order_route_execution_idempotency_throttling_and_concurrency(): void
    {
        $area = $this->ensureServiceArea();
        $owner = $this->createUser('customer', 'own');
        $customer = $this->createUser('customer', 'cus');
        $rider1 = $this->createUser('customer', 'r1');
        $rider2 = $this->createUser('customer', 'r2');
        $rider1Id = $this->createRider($rider1, $area['city_id'], 'motorcycle');
        $this->createRider($rider2, $area['city_id'], 'motorcycle');

        [$restaurantId, $orderId] = $this->createReadyOrder($owner, $customer, withVerifiedDropoffAddress: true);
        [, $secondOrderId] = $this->createReadyOrder($owner, $customer, withVerifiedDropoffAddress: true);

        $this->actingAs($rider1)->patchJson('/api/rider/availability', ['status' => 'online'])->assertOk();
        $this->actingAs($rider2)->patchJson('/api/rider/availability', ['status' => 'online'])->assertOk();

        // Non-rider roles blocked from rider route endpoints
        $this->actingAs($customer)->getJson('/api/rider/route/current')->assertForbidden();
        $this->actingAs($owner)->postJson('/api/rider/route/stops/1/arrive', ['expected_route_version' => 1])->assertForbidden();

        // Accept order -> creates 1 batch (seq 1, 2; version 1; current_stop_seq 1)
        $this->actingAs($rider1)->postJson("/api/rider/deliveries/{$orderId}/accept")->assertOk();

        $batch = DB::table('delivery_batches')->where('rider_id', $rider1Id)->first();
        $delivery = DB::table('deliveries')->where('order_id', $orderId)->first();
        $this->assertNotNull($batch);
        $this->assertSame('accepted', $batch->batch_status);
        $this->assertSame(1, (int) $batch->route_version);
        $this->assertSame(1, (int) $batch->current_stop_seq);
        $this->assertSame((int) $batch->batch_id, (int) $delivery->batch_id);
        $this->assertSame(1, (int) $delivery->pickup_seq);
        $this->assertSame(2, (int) $delivery->dropoff_seq);
        $this->assertGreaterThan(0, (float) $delivery->rider_compensation);

        // Rider cannot accept a second unfinished delivery
        $this->actingAs($rider1)->postJson("/api/rider/deliveries/{$secondOrderId}/accept")->assertStatus(409);

        // Backward-compatible /deliveries/current includes batch_summary
        $this->actingAs($rider1)->getJson('/api/rider/deliveries/current')
            ->assertOk()
            ->assertJsonPath('data.batch_summary.batch_id', (int) $batch->batch_id)
            ->assertJsonPath('data.batch_summary.current_stop_seq', 1)
            ->assertJsonPath('data.batch_summary.total_stops', 2)
            ->assertJsonPath('data.batch_summary.route_version', 1);

        // Route current exposes coordinate Maps URL for verified address and never exposes codes
        $codes = app(VerificationCodeService::class);
        $pickupCode = $codes->derivePickupCode($orderId);
        $deliveryPin = $codes->deriveDeliveryPin($orderId);

        $routeRes = $this->actingAs($rider1)->getJson('/api/rider/route/current')->assertOk();
        $this->assertStringContainsString('google.com/maps/dir/?api=1&destination=14.661,121.065', (string) $routeRes->json('data.route.stops.1.navigation_url'));
        $this->assertStringNotContainsString($pickupCode, (string) $routeRes->getContent());
        $this->assertStringNotContainsString($deliveryPin, (string) $routeRes->getContent());

        // Another rider cannot mutate or probe the batch
        $this->actingAs($rider2)->postJson('/api/rider/route/stops/1/arrive', ['expected_route_version' => 1])->assertNotFound();

        // Cannot arrive at stop 2 while current_stop_seq = 1
        $this->actingAs($rider1)->postJson('/api/rider/route/stops/2/arrive', ['expected_route_version' => 1])->assertStatus(409);

        // Cannot pickup before arrival
        $this->actingAs($rider1)->postJson('/api/rider/route/stops/1/pickup', [
            'order_id' => $orderId,
            'pickup_code' => $pickupCode,
            'expected_route_version' => 1,
        ])->assertStatus(409);

        // Stale route_version returns 409 ROUTE_VERSION_CHANGED
        $this->actingAs($rider1)->postJson('/api/rider/route/stops/1/arrive', ['expected_route_version' => 99])
            ->assertStatus(409)
            ->assertJsonPath('code', 'ROUTE_VERSION_CHANGED');

        // Stop 1 arrive succeeds, idempotent replay works, and restaurant sees pickup_arrived_at
        $this->actingAs($rider1)->postJson('/api/rider/route/stops/1/arrive', ['expected_route_version' => 1])
            ->assertOk()
            ->assertJsonPath('data.idempotent_replay', false)
            ->assertJsonPath('data.route.stops.0.stop_status', 'arrived');

        $this->actingAs($rider1)->postJson('/api/rider/route/stops/1/arrive', ['expected_route_version' => 1])
            ->assertOk()
            ->assertJsonPath('data.idempotent_replay', true);

        $restDetail = $this->actingAs($owner)
            ->getJson("/api/restaurant/orders/{$orderId}?restaurant_id={$restaurantId}")
            ->assertOk();
        $this->assertNotNull($restDetail->json('data.order.pickup_arrived_at'));

        // Legacy /picked-up bypass is blocked
        $this->actingAs($rider1)->postJson("/api/rider/deliveries/{$orderId}/picked-up")->assertStatus(409);

        // Wrong pickup code -> 422 + audited without logging code
        $wrongPickup = $pickupCode === '0000' ? '0001' : '0000';
        $this->actingAs($rider1)->postJson('/api/rider/route/stops/1/pickup', [
            'order_id' => $orderId,
            'pickup_code' => $wrongPickup,
            'expected_route_version' => 1,
        ])->assertStatus(422);

        $failAudit = DB::table('audit_logs')->where('action', 'rider_pickup_code_failed')->orderByDesc('created_at')->first();
        $this->assertNotNull($failAudit);
        $this->assertStringNotContainsString($wrongPickup, (string) $failAudit->new_values);

        // Rate limit check (10/min): simulate 10 hits then 11th returns 429
        $pickupRateKey = "r2b:pickup:{$rider1Id}:{$orderId}";
        RateLimiter::clear($pickupRateKey);
        for ($i = 0; $i < 10; $i++) {
            RateLimiter::hit($pickupRateKey, 60);
        }
        $this->actingAs($rider1)->postJson('/api/rider/route/stops/1/pickup', [
            'order_id' => $orderId,
            'pickup_code' => $pickupCode,
            'expected_route_version' => 1,
        ])->assertStatus(429);
        RateLimiter::clear($pickupRateKey);

        // Delivery PIN rejected before dropoff arrival
        $this->actingAs($rider1)->postJson("/api/rider/orders/{$orderId}/verify-pin", [
            'delivery_pin' => $deliveryPin,
            'expected_route_version' => 1,
        ])->assertStatus(409);

        // Correct pickup code succeeds -> transitions to out_for_delivery, current_stop_seq = 2, route_version = 2
        $this->actingAs($rider1)->postJson('/api/rider/route/stops/1/pickup', [
            'order_id' => $orderId,
            'pickup_code' => $pickupCode,
            'expected_route_version' => 1,
        ])->assertOk()
            ->assertJsonPath('data.idempotent_replay', false)
            ->assertJsonPath('data.route.batch_status', 'in_progress')
            ->assertJsonPath('data.route.current_stop_seq', 2)
            ->assertJsonPath('data.route.route_version', 2)
            ->assertJsonPath('data.route.stops.0.stop_status', 'completed')
            ->assertJsonPath('data.route.stops.1.stop_status', 'current');

        // Stale route_version = 1 on stop 2 arrive -> 409 ROUTE_VERSION_CHANGED
        $this->actingAs($rider1)->postJson('/api/rider/route/stops/2/arrive', ['expected_route_version' => 1])
            ->assertStatus(409)
            ->assertJsonPath('code', 'ROUTE_VERSION_CHANGED');

        // Stop 2 arrive delegates to OrderConnectService::markArrived and idempotent replay works
        $this->actingAs($rider1)->postJson('/api/rider/route/stops/2/arrive', ['expected_route_version' => 2])
            ->assertOk()
            ->assertJsonPath('data.idempotent_replay', false)
            ->assertJsonPath('data.route.stops.1.stop_status', 'arrived');

        $this->actingAs($rider1)->postJson('/api/rider/route/stops/2/arrive', ['expected_route_version' => 2])
            ->assertOk()
            ->assertJsonPath('data.idempotent_replay', true);

        // Invalid PIN fails & audited; missing expected_route_version fails 422; valid PIN transitions arrived -> customer_reached
        $this->actingAs($rider1)->postJson("/api/rider/orders/{$orderId}/verify-pin", [
            'delivery_pin' => $deliveryPin,
        ])->assertStatus(422);

        $wrongPin = $deliveryPin === '9999' ? '9998' : '9999';
        $this->actingAs($rider1)->postJson("/api/rider/orders/{$orderId}/verify-pin", [
            'delivery_pin' => $wrongPin,
            'expected_route_version' => 2,
        ])->assertStatus(422);

        $this->actingAs($rider1)->postJson("/api/rider/orders/{$orderId}/verify-pin", [
            'delivery_pin' => $deliveryPin,
            'expected_route_version' => 2,
        ])->assertOk()
            ->assertJsonPath('data.idempotent_replay', false)
            ->assertJsonPath('data.order_status', 'customer_reached')
            ->assertJsonPath('data.route.route_version', 3);

        // Repeated PIN verification is idempotent
        $this->actingAs($rider1)->postJson("/api/rider/orders/{$orderId}/verify-pin", [
            'delivery_pin' => $deliveryPin,
            'expected_route_version' => 3,
        ])->assertOk()
            ->assertJsonPath('data.idempotent_replay', true);

        // Delivery completion requires expected_route_version on active batch & rejects stale version
        $this->actingAs($rider1)->postJson("/api/rider/deliveries/{$orderId}/delivered", [
            'collected_amount' => 299.00,
        ])->assertStatus(422);

        $this->actingAs($rider1)->postJson("/api/rider/deliveries/{$orderId}/delivered", [
            'collected_amount' => 299.00,
            'expected_route_version' => 2,
        ])->assertStatus(409)->assertJsonPath('code', 'ROUTE_VERSION_CHANGED');

        // Complete delivery -> batch_status = completed, completed_at set, rider released
        $this->actingAs($rider1)->postJson("/api/rider/deliveries/{$orderId}/delivered", [
            'collected_amount' => 299.00,
            'expected_route_version' => 3,
        ])->assertOk();

        $completedBatch = DB::table('delivery_batches')->where('batch_id', $batch->batch_id)->first();
        $this->assertSame('completed', $completedBatch->batch_status);
        $this->assertNotNull($completedBatch->completed_at);

        // Rider can now accept the second order
        $this->actingAs($rider1)->postJson("/api/rider/deliveries/{$secondOrderId}/accept")->assertOk();
    }

    public function test_failure_admin_cancel_and_unreachable_cancel_synchronize_batch_terminal_state(): void
    {
        $area = $this->ensureServiceArea();
        $owner = $this->createUser('customer', 'own');
        $customer = $this->createUser('customer', 'cus');
        $admin = $this->createUser('admin', 'adm');
        $rider = $this->createUser('customer', 'rid');
        $this->createRider($rider, $area['city_id'], 'motorcycle');
        $this->actingAs($rider)->patchJson('/api/rider/availability', ['status' => 'online'])->assertOk();

        // 1. Rider failure synchronizes batch -> cancelled & preserves compensation
        [, $failOrderId] = $this->createReadyOrder($owner, $customer);
        $this->actingAs($rider)->postJson("/api/rider/deliveries/{$failOrderId}/accept")->assertOk();
        $failBatchId = (int) DB::table('deliveries')->where('order_id', $failOrderId)->value('batch_id');
        $compBefore = (float) DB::table('deliveries')->where('order_id', $failOrderId)->value('rider_compensation');

        // Fail requires expected_route_version on active batch and rejects stale version
        $this->actingAs($rider)->postJson("/api/rider/deliveries/{$failOrderId}/fail", [
            'failure_reason' => 'Flat tire en route to restaurant',
        ])->assertStatus(422);

        $this->actingAs($rider)->postJson("/api/rider/deliveries/{$failOrderId}/fail", [
            'failure_reason' => 'Flat tire en route to restaurant',
            'expected_route_version' => 99,
        ])->assertStatus(409)->assertJsonPath('code', 'ROUTE_VERSION_CHANGED');

        $this->actingAs($rider)->postJson("/api/rider/deliveries/{$failOrderId}/fail", [
            'failure_reason' => 'Flat tire en route to restaurant',
            'expected_route_version' => 1,
        ])->assertOk();

        $failBatch = DB::table('delivery_batches')->where('batch_id', $failBatchId)->first();
        $this->assertSame('cancelled', $failBatch->batch_status);
        $this->assertNotNull($failBatch->cancelled_at);
        $this->assertSame($compBefore, (float) DB::table('deliveries')->where('order_id', $failOrderId)->value('rider_compensation'));

        // 2. Admin cancel synchronizes batch -> cancelled
        [, $adminCancelOrderId] = $this->createReadyOrder($owner, $customer);
        $this->actingAs($rider)->postJson("/api/rider/deliveries/{$adminCancelOrderId}/accept")->assertOk();
        $adminCancelBatchId = (int) DB::table('deliveries')->where('order_id', $adminCancelOrderId)->value('batch_id');

        $this->actingAs($admin)->postJson("/api/admin/orders/{$adminCancelOrderId}/cancel", [
            'reason' => 'Merchant closed unexpectedly',
        ])->assertOk();

        $adminBatch = DB::table('delivery_batches')->where('batch_id', $adminCancelBatchId)->first();
        $this->assertSame('cancelled', $adminBatch->batch_status);
        $this->assertNotNull($adminBatch->cancelled_at);

        // 3. SALO Connect unreachable cancellation synchronizes batch -> cancelled
        [, $unreachableOrderId] = $this->createReadyOrder($owner, $customer);
        $this->actingAs($rider)->postJson("/api/rider/deliveries/{$unreachableOrderId}/accept")->assertOk();
        $unreachableBatchId = (int) DB::table('deliveries')->where('order_id', $unreachableOrderId)->value('batch_id');

        $pickupCode = app(VerificationCodeService::class)->derivePickupCode($unreachableOrderId);
        $this->actingAs($rider)->postJson('/api/rider/route/stops/1/arrive', ['expected_route_version' => 1])->assertOk();
        $this->actingAs($rider)->postJson('/api/rider/route/stops/1/pickup', [
            'order_id' => $unreachableOrderId,
            'pickup_code' => $pickupCode,
            'expected_route_version' => 1,
        ])->assertOk();
        $this->actingAs($rider)->postJson('/api/rider/route/stops/2/arrive', ['expected_route_version' => 2])->assertOk();

        DB::table('orders')->where('order_id', $unreachableOrderId)->update([
            'arrived_at' => now()->subMinutes(10),
            'call_attempts' => (int) config('salo.connect.max_strikes', 3),
        ]);

        $cancelled = app(OrderConnectService::class)->evaluateUnreachableCancellation($unreachableOrderId);
        $this->assertTrue($cancelled);

        $unreachableBatch = DB::table('delivery_batches')->where('batch_id', $unreachableBatchId)->first();
        $this->assertSame('cancelled', $unreachableBatch->batch_status);
        $this->assertNotNull($unreachableBatch->cancelled_at);
    }

    public function test_active_delivery_selection_excludes_terminal_history_and_rejects_no_active_delivery(): void
    {
        $area = $this->ensureServiceArea();
        $owner = $this->createUser('customer', 'own');
        $customer = $this->createUser('customer', 'cus');
        $rider = $this->createUser('customer', 'rid');
        $riderId = $this->createRider($rider, $area['city_id'], 'motorcycle');
        $this->actingAs($rider)->patchJson('/api/rider/availability', ['status' => 'online'])->assertOk();

        [, $orderId] = $this->createReadyOrder($owner, $customer);

        // Insert historical failed & cancelled deliveries for the same order_id
        DB::table('deliveries')->insert([
            'order_id' => $orderId,
            'rider_id' => $riderId,
            'delivery_status' => 'failed',
            'failed_at' => now()->subMinutes(10),
            'failure_reason' => 'Earlier failed attempt',
            'created_at' => now()->subMinutes(15),
            'updated_at' => now()->subMinutes(10),
        ]);
        DB::table('deliveries')->insert([
            'order_id' => $orderId,
            'rider_id' => $riderId,
            'delivery_status' => 'cancelled',
            'created_at' => now()->subMinutes(8),
            'updated_at' => now()->subMinutes(5),
        ]);

        // No eligible active delivery -> controlled 409 conflict on /delivered and /fail
        $this->actingAs($rider)->postJson("/api/rider/deliveries/{$orderId}/delivered", [
            'collected_amount' => 299.00,
        ])->assertStatus(409);

        $this->actingAs($rider)->postJson("/api/rider/deliveries/{$orderId}/fail", [
            'failure_reason' => 'Cannot fail historical row',
        ])->assertStatus(409);

        // Accept creates an active delivery coexisting with the 2 historical rows
        $this->actingAs($rider)->postJson("/api/rider/deliveries/{$orderId}/accept")->assertOk();
        $pickupCode = app(VerificationCodeService::class)->derivePickupCode($orderId);
        $deliveryPin = app(VerificationCodeService::class)->deriveDeliveryPin($orderId);

        $this->actingAs($rider)->postJson('/api/rider/route/stops/1/arrive', ['expected_route_version' => 1])->assertOk();
        $this->actingAs($rider)->postJson('/api/rider/route/stops/1/pickup', [
            'order_id' => $orderId,
            'pickup_code' => $pickupCode,
            'expected_route_version' => 1,
        ])->assertOk();
        $this->actingAs($rider)->postJson('/api/rider/route/stops/2/arrive', ['expected_route_version' => 2])->assertOk();
        $this->actingAs($rider)->postJson("/api/rider/orders/{$orderId}/verify-pin", [
            'delivery_pin' => $deliveryPin,
            'expected_route_version' => 2,
        ])->assertOk();

        // Completion selects and completes the active delivery while leaving historical rows untouched
        $this->actingAs($rider)->postJson("/api/rider/deliveries/{$orderId}/delivered", [
            'collected_amount' => 299.00,
            'expected_route_version' => 3,
        ])->assertOk();

        $this->assertSame(3, DB::table('deliveries')->where('order_id', $orderId)->count());
        $this->assertSame(1, DB::table('deliveries')->where('order_id', $orderId)->where('delivery_status', 'delivered')->count());
        $this->assertSame(1, DB::table('deliveries')->where('order_id', $orderId)->where('delivery_status', 'failed')->count());
        $this->assertSame(1, DB::table('deliveries')->where('order_id', $orderId)->where('delivery_status', 'cancelled')->count());
    }
}

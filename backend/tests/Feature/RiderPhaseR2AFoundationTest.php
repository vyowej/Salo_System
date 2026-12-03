<?php

namespace Tests\Feature;

use App\Features\Riders\Services\VerificationCodeService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class RiderPhaseR2AFoundationTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function createUser(string $role = 'customer', string $prefix = 'r2a'): User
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

    private function ensureCityId(): int
    {
        $provinceId = (int) (DB::table('provinces')->where('province_name', 'Metro Manila')->value('province_id')
            ?? DB::table('provinces')->insertGetId(['province_name' => 'Metro Manila']));

        return (int) (DB::table('cities')->where('province_id', $provinceId)->where('city_name', 'Quezon City')->value('city_id')
            ?? DB::table('cities')->insertGetId(['province_id' => $provinceId, 'city_name' => 'Quezon City']));
    }

    private function createRestaurant(User $owner, string $name = 'R2A Kitchen'): int
    {
        $addrId = app(\App\Support\AddressService::class)->createAddress([
            'province' => 'Metro Manila',
            'city' => 'Quezon City',
            'barangay' => 'Diliman',
            'street' => '200 R2A St',
        ]);

        $restaurantId = (int) DB::table('restaurants')->insertGetId([
            'restaurant_name' => $name,
            'business_type' => 'restaurant',
            'ownership_structure' => 'sole_proprietorship',
            'contact_phone' => '09171112222',
            'business_email' => 'r2a_'.random_int(1000, 9999).'@example.com',
            'address_id' => $addrId,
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

        return $restaurantId;
    }

    private function createOrder(
        int $restaurantId,
        User $customer,
        string $orderType = 'delivery',
        string $orderStatus = 'pending',
    ): int {
        $checkoutId = (int) DB::table('checkouts')->insertGetId([
            'customer_id' => $customer->user_id,
            'idempotency_key' => 'r2a-'.random_int(100000, 999999),
            'checkout_status' => 'pending',
            'total_amount' => $orderType === 'delivery' ? 299.00 : 250.00,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int) DB::table('orders')->insertGetId([
            'checkout_id' => $checkoutId,
            'customer_id' => $customer->user_id,
            'restaurant_id' => $restaurantId,
            'restaurant_name' => 'R2A Kitchen',
            'order_reference' => 'SALO-R2A-'.random_int(100000, 999999),
            'order_type' => $orderType,
            'order_priority' => 'standard',
            'order_status' => $orderStatus,
            'customer_name' => $customer->first_name.' '.$customer->last_name,
            'delivery_recipient_name' => $orderType === 'delivery' ? 'Recipient Name' : null,
            'delivery_phone' => $orderType === 'delivery' ? '+639171234567' : null,
            'delivery_address_text' => $orderType === 'delivery' ? '123 Katipunan Ave, Quezon City' : null,
            'subtotal_amount' => 250.00,
            'delivery_fee' => $orderType === 'delivery' ? 49.00 : 0.00,
            'total_amount' => $orderType === 'delivery' ? 299.00 : 250.00,
            'placed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createRider(User $user, int $cityId): int
    {
        return (int) DB::table('riders')->insertGetId([
            'user_id' => $user->user_id,
            'vehicle_type' => 'motorcycle',
            'vehicle_year' => 2023,
            'plate_number' => 'R2A'.random_int(100, 999),
            'vehicle_ownership' => 'personally_owned',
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

    public function test_r2a_schema_columns_indexes_and_constraints_are_present(): void
    {
        $this->assertTrue(Schema::hasTable('delivery_batches'));
        $this->assertTrue(Schema::hasColumns('delivery_batches', [
            'batch_id',
            'rider_id',
            'zone_city_id',
            'batch_status',
            'route_version',
            'current_stop_seq',
            'offer_expires_at',
            'accepted_at',
            'completed_at',
            'cancelled_at',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasColumns('deliveries', [
            'batch_id',
            'pickup_seq',
            'dropoff_seq',
            'pickup_arrived_at',
            'active_order_key',
        ]));

        $this->assertTrue(Schema::hasColumn('orders', 'ready_at'));
        $this->assertFalse(Schema::hasColumn('orders', 'pickup_code'));
        $this->assertFalse(Schema::hasColumn('orders', 'delivery_pin'));
        $this->assertFalse(Schema::hasColumn('deliveries', 'pickup_code'));
        $this->assertFalse(Schema::hasColumn('deliveries', 'delivery_pin'));

        $createRow = DB::selectOne('SHOW CREATE TABLE deliveries');
        $ddl = $createRow->{'Create Table'} ?? '';

        $this->assertStringContainsString('idx_deliveries_order', $ddl);
        $this->assertStringContainsString('uk_deliveries_active_order', $ddl);
        $this->assertStringContainsString('idx_deliveries_batch_seq', $ddl);
        $this->assertStringContainsString('fk_deliveries_batch', $ddl);
        $this->assertStringContainsString('chk_deliveries_stop_precedence', $ddl);
        $this->assertStringNotContainsString('uk_deliveries_order', $ddl);
    }

    public function test_deliveries_active_order_key_and_stop_precedence_and_rollback_guard(): void
    {
        $owner = $this->createUser('customer', 'own');
        $customer = $this->createUser('customer', 'cus');
        $restaurantId = $this->createRestaurant($owner);
        $orderId = $this->createOrder($restaurantId, $customer, 'delivery', 'ready');

        DB::table('deliveries')->insert([
            'order_id' => $orderId,
            'delivery_status' => 'failed',
            'failed_at' => now(),
            'failure_reason' => 'no_show',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('deliveries')->insert([
            'order_id' => $orderId,
            'delivery_status' => 'cancelled',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activeId = (int) DB::table('deliveries')->insertGetId([
            'order_id' => $orderId,
            'delivery_status' => 'pending_assignment',
            'pickup_seq' => 1,
            'dropoff_seq' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame($orderId, (int) DB::table('deliveries')->where('delivery_id', $activeId)->value('active_order_key'));

        try {
            DB::table('deliveries')->insert([
                'order_id' => $orderId,
                'delivery_status' => 'accepted',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('Expected duplicate active delivery for same order_id to fail.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('uk_deliveries_active_order', $e->getMessage());
        }

        // Stop precedence check: dropoff_seq <= pickup_seq must fail when both are non-null.
        $orderId2 = $this->createOrder($restaurantId, $customer, 'delivery', 'ready');
        try {
            DB::table('deliveries')->insert([
                'order_id' => $orderId2,
                'delivery_status' => 'pending_assignment',
                'pickup_seq' => 2,
                'dropoff_seq' => 2,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('Expected chk_deliveries_stop_precedence to reject dropoff_seq <= pickup_seq.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('chk_deliveries_stop_precedence', $e->getMessage());
        }

        // Rollback guard: refuses to drop active_order_key / restore uk_deliveries_order when duplicate history exists.
        $migration = require database_path('migrations/2026_12_02_000001_add_r2_route_batches_and_ready_at.php');
        try {
            $migration->down();
            $this->fail('Expected migration down() to refuse rollback when duplicate order_id rows exist in deliveries.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('multiple delivery history rows', $e->getMessage());
        }
    }

    public function test_verification_code_service_derivation_and_key_rotation(): void
    {
        $service = app(VerificationCodeService::class);

        $pickup1 = $service->derivePickupCode(101);
        $pickup1Again = $service->derivePickupCode(101);
        $pin1 = $service->deriveDeliveryPin(101);

        $this->assertSame($pickup1, $pickup1Again);
        $this->assertMatchesRegularExpression('/^\d{4}$/', $pickup1);
        $this->assertMatchesRegularExpression('/^\d{4}$/', $pin1);
        $this->assertNotSame($pickup1, $pin1);

        $this->assertTrue($service->verifyPickupCode(101, $pickup1));
        $this->assertTrue($service->verifyDeliveryPin(101, $pin1));
        $this->assertFalse($service->verifyPickupCode(101, $pin1));
        $this->assertFalse($service->verifyDeliveryPin(101, $pickup1));
        $this->assertFalse($service->verifyPickupCode(101, '123'));
        $this->assertFalse($service->verifyPickupCode(101, 'abcd'));

        // Find an orderId whose pickup_code starts with '0' to verify leading zero preservation.
        $zeroPrefixedOrderId = null;
        for ($id = 1; $id <= 200; $id++) {
            if (str_starts_with($service->derivePickupCode($id), '0')) {
                $zeroPrefixedOrderId = $id;
                break;
            }
        }
        $this->assertNotNull($zeroPrefixedOrderId);
        $zeroCode = $service->derivePickupCode($zeroPrefixedOrderId);
        $this->assertSame(4, strlen($zeroCode));
        $this->assertTrue($service->verifyPickupCode($zeroPrefixedOrderId, $zeroCode));

        // Key rotation fallback using app.previous_keys.
        $originalKey = (string) config('app.key');
        $oldKey = 'base64:'.base64_encode(random_bytes(32));
        $newKey = 'base64:'.base64_encode(random_bytes(32));

        Config::set('app.key', $oldKey);
        Config::set('app.previous_keys', []);
        $oldPickup = $service->derivePickupCode(555);
        $oldPin = $service->deriveDeliveryPin(555);

        Config::set('app.key', $newKey);
        Config::set('app.previous_keys', [$oldKey]);
        $this->assertTrue($service->verifyPickupCode(555, $oldPickup));
        $this->assertTrue($service->verifyDeliveryPin(555, $oldPin));
        $this->assertFalse($service->verifyPickupCode(555, '9999' === $oldPickup ? '9998' : '9999'));

        Config::set('app.key', $originalKey);
        Config::set('app.previous_keys', []);
    }

    public function test_ready_at_timestamp_and_role_scoped_verification_code_exposure(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-02 11:00:00', 'Asia/Manila'));

        $cityId = $this->ensureCityId();
        $owner = $this->createUser('customer', 'owner');
        $otherOwner = $this->createUser('customer', 'other_owner');
        $customer = $this->createUser('customer', 'cust');
        $otherCustomer = $this->createUser('customer', 'other_cust');
        $admin = $this->createUser('admin', 'adm');
        $riderUser = $this->createUser('customer', 'rid');
        $riderId = $this->createRider($riderUser, $cityId);

        $restaurantId = $this->createRestaurant($owner);
        $this->createRestaurant($otherOwner, 'Other Bistro');

        $codes = app(VerificationCodeService::class);

        // 1. Delivery order transitions preparing -> ready sets ready_at once and exposes pickup_code in accepted/preparing/ready.
        $deliveryOrderId = $this->createOrder($restaurantId, $customer, 'delivery', 'preparing');
        $this->actingAs($owner)
            ->postJson("/api/restaurant/orders/{$deliveryOrderId}/ready", ['restaurant_id' => $restaurantId])
            ->assertOk()
            ->assertJsonPath('data.order.order_status', 'ready');

        $firstReadyAt = DB::table('orders')->where('order_id', $deliveryOrderId)->value('ready_at');
        $this->assertNotNull($firstReadyAt);

        // Calling ready_at preservation check on an already-ready timestamp.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-02 11:15:00', 'Asia/Manila'));
        DB::table('orders')->where('order_id', $deliveryOrderId)->update(['order_status' => 'preparing']);
        $this->actingAs($owner)
            ->postJson("/api/restaurant/orders/{$deliveryOrderId}/ready", ['restaurant_id' => $restaurantId])
            ->assertOk();
        $this->assertSame($firstReadyAt, DB::table('orders')->where('order_id', $deliveryOrderId)->value('ready_at'));

        $expectedPickupCode = $codes->derivePickupCode($deliveryOrderId);
        $expectedDeliveryPin = $codes->deriveDeliveryPin($deliveryOrderId);

        // Restaurant owner sees pickup_code in list and detail while ready; customer does NOT see delivery_pin while ready.
        $this->actingAs($owner)
            ->getJson("/api/restaurant/orders/{$deliveryOrderId}?restaurant_id={$restaurantId}")
            ->assertOk()
            ->assertJsonPath('data.order.pickup_code', $expectedPickupCode)
            ->assertJsonMissingPath('data.order.delivery_pin');

        $listResp = $this->actingAs($owner)
            ->getJson("/api/restaurant/orders?restaurant_id={$restaurantId}")
            ->assertOk();
        $foundOrder = collect($listResp->json('data.orders'))->firstWhere('order_id', $deliveryOrderId);
        $this->assertSame($expectedPickupCode, $foundOrder['pickup_code'] ?? null);
        $this->assertNotNull($foundOrder['ready_at'] ?? null);

        // Admin sees pickup_code while ready.
        $this->actingAs($admin)
            ->getJson("/api/admin/orders/{$deliveryOrderId}")
            ->assertOk()
            ->assertJsonPath('data.order.pickup_code', $expectedPickupCode)
            ->assertJsonMissingPath('data.order.delivery_pin');

        // Unauthorized restaurant owner cannot access order detail or pickup_code.
        $this->actingAs($otherOwner)
            ->getJson("/api/restaurant/orders/{$deliveryOrderId}?restaurant_id={$restaurantId}")
            ->assertForbidden();

        // Customer does NOT see delivery_pin while order is still ready.
        $this->actingAs($customer)
            ->getJson("/api/customer/orders/{$deliveryOrderId}")
            ->assertOk()
            ->assertJsonPath('data.order.delivery_pin', null)
            ->assertJsonMissingPath('data.order.pickup_code');

        // 2. Dine-in and pickup orders never expose pickup_code or delivery_pin.
        $pickupOrderId = $this->createOrder($restaurantId, $customer, 'pickup', 'ready');
        $dineInOrderId = $this->createOrder($restaurantId, $customer, 'dine_in', 'ready');

        $this->actingAs($owner)
            ->getJson("/api/restaurant/orders/{$pickupOrderId}?restaurant_id={$restaurantId}")
            ->assertOk()
            ->assertJsonPath('data.order.pickup_code', null);

        $this->actingAs($admin)
            ->getJson("/api/admin/orders/{$dineInOrderId}")
            ->assertOk()
            ->assertJsonPath('data.order.pickup_code', null);

        // 3. Assign delivery to rider & transition to out_for_delivery: customer sees delivery_pin, restaurant/admin stop seeing pickup_code, rider NEVER sees either code.
        DB::table('orders')->where('order_id', $deliveryOrderId)->update(['order_status' => 'out_for_delivery']);
        DB::table('deliveries')->insert([
            'order_id' => $deliveryOrderId,
            'rider_id' => $riderId,
            'delivery_status' => 'picked_up',
            'assigned_at' => now(),
            'picked_up_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($customer)
            ->getJson("/api/customer/orders/{$deliveryOrderId}")
            ->assertOk()
            ->assertJsonPath('data.order.delivery_pin', $expectedDeliveryPin)
            ->assertJsonMissingPath('data.order.pickup_code');

        // Another customer gets 404.
        $this->actingAs($otherCustomer)
            ->getJson("/api/customer/orders/{$deliveryOrderId}")
            ->assertNotFound();

        $this->actingAs($owner)
            ->getJson("/api/restaurant/orders/{$deliveryOrderId}?restaurant_id={$restaurantId}")
            ->assertOk()
            ->assertJsonPath('data.order.pickup_code', null);

        $this->actingAs($admin)
            ->getJson("/api/admin/orders/{$deliveryOrderId}")
            ->assertOk()
            ->assertJsonPath('data.order.pickup_code', null);

        $riderCurrent = $this->actingAs($riderUser)
            ->getJson('/api/rider/deliveries/current')
            ->assertOk();
        $this->assertStringNotContainsString($expectedPickupCode, (string) $riderCurrent->getContent());
        $this->assertStringNotContainsString($expectedDeliveryPin, (string) $riderCurrent->getContent());

        $riderOrder = $this->actingAs($riderUser)
            ->getJson("/api/rider/orders/{$deliveryOrderId}")
            ->assertOk();
        $this->assertJsonMissingPathOrNull($riderOrder->json('data'), 'pickup_code');
        $this->assertJsonMissingPathOrNull($riderOrder->json('data'), 'delivery_pin');

        // 4. Delivered state hides delivery_pin again.
        DB::table('orders')->where('order_id', $deliveryOrderId)->update(['order_status' => 'delivered']);
        DB::table('deliveries')->where('order_id', $deliveryOrderId)->update([
            'delivery_status' => 'delivered',
            'delivered_at' => now(),
        ]);

        $this->actingAs($customer)
            ->getJson("/api/customer/orders/{$deliveryOrderId}")
            ->assertOk()
            ->assertJsonPath('data.order.delivery_pin', null);

        // 5. Restaurant owner cannot access customer order endpoint; unauthenticated requests get 401.
        $this->actingAs($owner)
            ->getJson("/api/customer/orders/{$deliveryOrderId}")
            ->assertNotFound();

        auth()->logout();
        $this->getJson("/api/restaurant/orders/{$deliveryOrderId}?restaurant_id={$restaurantId}")->assertUnauthorized();
        $this->getJson("/api/customer/orders/{$deliveryOrderId}")->assertUnauthorized();

        // 6. Cancelled and failed orders do not expose pickup_code or delivery_pin.
        foreach (['cancelled', 'failed'] as $terminalStatus) {
            $termOrderId = $this->createOrder($restaurantId, $customer, 'delivery', $terminalStatus);
            $this->actingAs($owner)
                ->getJson("/api/restaurant/orders/{$termOrderId}?restaurant_id={$restaurantId}")
                ->assertOk()
                ->assertJsonPath('data.order.pickup_code', null);

            $this->actingAs($customer)
                ->getJson("/api/customer/orders/{$termOrderId}")
                ->assertOk()
                ->assertJsonPath('data.order.delivery_pin', null);
        }
    }

    private function assertJsonMissingPathOrNull(?array $data, string $key): void
    {
        $this->assertTrue(! is_array($data) || ! array_key_exists($key, $data) || $data[$key] === null);
    }
}

<?php

namespace Tests\Feature;

use App\Features\Riders\Services\RiderCompensationCalculator;
use App\Features\Riders\Services\RiderService;
use App\Features\Riders\Support\RiderScheduleStore;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RiderPhaseR1FoundationsTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function createUser(string $role = 'customer', string $prefix = 'r1', string $firstName = 'Juan', string $lastName = 'DelaCruz'): User
    {
        return User::forceCreate([
            'username' => "{$prefix}_".random_int(10000, 99999),
            'first_name' => $firstName,
            'last_name' => $lastName,
            'phone_number' => '+639171234567',
            'email' => "{$prefix}_".random_int(10000, 99999).'@example.com',
            'password_hash' => Hash::make('SecretPass123!'),
            'user_role' => $role,
            'account_status' => 'active',
        ]);
    }

    private function ensureServiceArea(string $province = 'Metro Manila', string $city = 'Quezon City', ?string $barangay = 'Diliman'): array
    {
        $provinceId = (int) (DB::table('provinces')->where('province_name', $province)->value('province_id')
            ?? DB::table('provinces')->insertGetId(['province_name' => $province]));

        $cityId = (int) (DB::table('cities')->where('province_id', $provinceId)->where('city_name', $city)->value('city_id')
            ?? DB::table('cities')->insertGetId(['province_id' => $provinceId, 'city_name' => $city]));

        $barangayId = null;
        if ($barangay !== null) {
            $barangayId = (int) (DB::table('barangays')->where('city_id', $cityId)->where('barangay_name', $barangay)->value('barangay_id')
                ?? DB::table('barangays')->insertGetId(['city_id' => $cityId, 'barangay_name' => $barangay]));
        }

        $exists = DB::table('platform_service_areas')
            ->where('province_id', $provinceId)
            ->where('city_id', $cityId)
            ->where('barangay_id', $barangayId)
            ->exists();

        if (! $exists) {
            DB::table('platform_service_areas')->insert([
                'province_id' => $provinceId,
                'city_id' => $cityId,
                'barangay_id' => $barangayId,
                'area_level' => $barangayId ? 'barangay' : 'city',
                'is_active' => 1,
                'center_latitude' => 14.6549,
                'center_longitude' => 121.0645,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return ['province_id' => $provinceId, 'city_id' => $cityId, 'barangay_id' => $barangayId];
    }

    private function createRiderRecord(User $user, int $baseCityId, array $overrides = []): int
    {
        $availableDays = $overrides['available_days'] ?? null;
        $preferredShifts = $overrides['preferred_shifts'] ?? null;
        $preferredHubs = $overrides['preferred_hubs'] ?? null;
        unset($overrides['available_days'], $overrides['preferred_shifts'], $overrides['preferred_hubs']);

        $riderId = (int) DB::table('riders')->insertGetId(array_merge([
            'user_id' => $user->user_id,
            'vehicle_type' => 'motorcycle',
            'vehicle_year' => 2023,
            'plate_number' => 'ABC'.random_int(100, 999),
            'vehicle_ownership' => 'personally_owned',
            'emergency_contact_name' => 'Contact Person',
            'emergency_contact_relationship' => 'sibling',
            'emergency_contact_phone' => '09171112222',
            'base_city_id' => $baseCityId,
            'rider_status' => 'active',
            'approved_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));

        if ($availableDays !== null || $preferredShifts !== null || $preferredHubs !== null) {
            RiderScheduleStore::syncRider(
                riderId: $riderId,
                availableDays: is_array($availableDays) ? $availableDays : ($availableDays !== null ? explode(',', (string) $availableDays) : null),
                preferredShifts: is_array($preferredShifts) ? $preferredShifts : ($preferredShifts !== null ? explode(',', (string) $preferredShifts) : null),
                preferredHubs: $preferredHubs,
                syncDays: $availableDays !== null,
                syncShifts: $preferredShifts !== null,
                syncHubs: $preferredHubs !== null,
            );
        }

        return $riderId;
    }

    public function test_rider_location_rejects_invalid_zero_and_unauthorized_inputs_and_refreshes_ttl(): void
    {
        $area = $this->ensureServiceArea();
        $riderUser = $this->createUser('customer', 'r1loc');
        $riderId = $this->createRiderRecord($riderUser, $area['city_id']);
        $customer = $this->createUser('customer', 'r1cust');

        $this->postJson('/api/rider/location', ['latitude' => 14.65, 'longitude' => 121.06])
            ->assertStatus(401);

        $this->actingAs($customer)->postJson('/api/rider/location', ['latitude' => 14.65, 'longitude' => 121.06])
            ->assertStatus(403);

        $this->actingAs($riderUser)->postJson('/api/rider/location', ['latitude' => 0, 'longitude' => 0])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['latitude']);

        $this->actingAs($riderUser)->postJson('/api/rider/location', ['latitude' => 95, 'longitude' => 185])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['latitude', 'longitude']);

        $this->actingAs($riderUser)->patchJson('/api/rider/availability', [
            'status' => 'online',
            'zone_city_id' => $area['city_id'],
        ])->assertOk();

        $beforeExpiry = Cache::get("rider:availability:{$riderId}")['expires_at'];

        CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinutes(5));

        $this->actingAs($riderUser)->postJson('/api/rider/location', [
            'latitude' => 14.6549,
            'longitude' => 121.0645,
            'accuracy_meters' => 12.5,
        ])->assertOk()
            ->assertJsonPath('data.recorded', true);

        $afterExpiry = Cache::get("rider:availability:{$riderId}")['expires_at'];
        $this->assertTrue(CarbonImmutable::parse($afterExpiry)->gt(CarbonImmutable::parse($beforeExpiry)));
    }

    public function test_availability_zone_validation_10_minute_ttl_expiry_and_soft_vs_hard_schedule(): void
    {
        $area = $this->ensureServiceArea();
        $unsupportedCityId = (int) DB::table('cities')->insertGetId([
            'province_id' => $area['province_id'],
            'city_name' => 'Unsupported City '.random_int(100, 999),
        ]);

        $admin = $this->createUser('admin', 'r1adm');
        $riderUser = $this->createUser('customer', 'r1avail');
        // Set schedule to a day that is NOT today in Asia/Manila
        $todayManila = strtolower(CarbonImmutable::now('Asia/Manila')->format('D'));
        $otherDay = $todayManila === 'mon' ? 'tue' : 'mon';
        $riderId = $this->createRiderRecord($riderUser, $area['city_id'], [
            'available_days' => $otherDay,
            'preferred_shifts' => 'breakfast',
        ]);

        // Unsupported zone city rejected
        $this->actingAs($riderUser)->patchJson('/api/rider/availability', [
            'status' => 'online',
            'zone_city_id' => $unsupportedCityId,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['zone_city_id']);

        // Soft schedule enforcement (default false): off-schedule rider can go online
        $onlineRes = $this->actingAs($riderUser)->patchJson('/api/rider/availability', [
            'status' => 'online',
            'zone_city_id' => $area['city_id'],
        ])->assertOk()
            ->assertJsonPath('data.availability.is_online', true)
            ->assertJsonPath('data.availability.zone_city_id', $area['city_id']);

        $this->assertNotNull($onlineRes->json('data.availability.expires_at'));

        // Verify TTL expires after > 10 minutes
        CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinutes(11));
        $this->assertFalse(app(RiderService::class)->isOnline($riderId));

        // Admin enables hard schedule enforcement -> off-schedule rider blocked (403)
        CarbonImmutable::setTestNow();
        $this->actingAs($admin)->putJson('/api/admin/config/rider-operations', [
            'enforce_rider_schedule' => true,
            'reason' => 'Enforce rider shifts for peak testing.',
        ])->assertOk()
            ->assertJsonPath('data.enforce_rider_schedule', true);

        $this->actingAs($riderUser)->patchJson('/api/rider/availability', [
            'status' => 'online',
            'zone_city_id' => $area['city_id'],
        ])->assertStatus(403);
    }

    public function test_compensation_calculator_and_delivery_snapshot_are_independent_of_delivery_fee(): void
    {
        $calc = app(RiderCompensationCalculator::class);

        $base = $calc->calculate(14.6500, 121.0500, 14.6550, 121.0550);
        $this->assertSame('35.00', $base['compensation']);
        $this->assertFalse($base['used_fallback']);

        // ~3.3 km -> 2 extra km rounded up -> 35 + (2 * 8) = 51.00
        $extra = $calc->calculate(14.6500, 121.0500, 14.6800, 121.0500);
        $this->assertSame('51.00', $extra['compensation']);

        // Very far -> capped at 120.00
        $capped = $calc->calculate(14.6500, 121.0500, 15.1000, 121.0500);
        $this->assertSame('120.00', $capped['compensation']);

        // Missing coordinates -> base fallback 35.00
        $fallback = $calc->calculate(null, null, 14.6500, 121.0500);
        $this->assertSame('35.00', $fallback['compensation']);
        $this->assertTrue($fallback['used_fallback']);
    }

    public function test_restaurant_cannot_enable_accepting_orders_without_coordinates(): void
    {
        $area = $this->ensureServiceArea();
        $owner = $this->createUser('customer', 'r1own');

        $addrId = DB::table('addresses')->insertGetId([
            'barangay_id' => $area['barangay_id'],
            'street' => 'No Pin St',
            'latitude' => null,
            'longitude' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $restId = DB::table('restaurants')->insertGetId([
            'restaurant_name' => 'No Pin Resto '.random_int(100, 999),
            'business_type' => 'restaurant',
            'ownership_structure' => 'sole_proprietorship',
            'business_email' => 'nopin_'.random_int(100, 999).'@example.com',
            'address_id' => $addrId,
            'offers_delivery' => 1,
            'offers_pickup' => 1,
            'offers_dine_in' => 0,
            'accepting_orders' => 0,
            'restaurant_status' => 'active',
            'is_published' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('restaurant_owners')->insert([
            'restaurant_id' => $restId,
            'user_id' => $owner->user_id,
            'joined_at' => now(),
        ]);

        $this->actingAs($owner)
            ->withHeader('X-Restaurant-Id', (string) $restId)
            ->patchJson('/api/restaurant/accepting-status', [
                'accepting_orders' => true,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['accepting_orders']);

        DB::table('addresses')->where('address_id', $addrId)->update([
            'latitude' => 14.6549,
            'longitude' => 121.0645,
        ]);

        $this->actingAs($owner)
            ->withHeader('X-Restaurant-Id', (string) $restId)
            ->patchJson('/api/restaurant/accepting-status', [
                'accepting_orders' => true,
            ])
            ->assertOk();

        $this->assertSame(1, (int) DB::table('restaurants')->where('restaurant_id', $restId)->value('accepting_orders'));
    }

    public function test_customer_tracking_hides_rider_last_name_and_plate_number_while_admin_sees_them(): void
    {
        $area = $this->ensureServiceArea();
        $admin = $this->createUser('admin', 'r1tadm');
        $owner = $this->createUser('customer', 'r1town');
        $buyer = $this->createUser('customer', 'r1tbuy');
        $otherCustomer = $this->createUser('customer', 'r1toth');
        $riderUser = $this->createUser('customer', 'r1trid', 'Pedro', 'SecretSurname');
        $riderId = $this->createRiderRecord($riderUser, $area['city_id'], ['plate_number' => 'XYZ999']);

        $addrId = DB::table('addresses')->insertGetId([
            'barangay_id' => $area['barangay_id'],
            'street' => '100 Main St',
            'latitude' => 14.6500,
            'longitude' => 121.0500,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $restId = DB::table('restaurants')->insertGetId([
            'restaurant_name' => 'Privacy Resto '.random_int(100, 999),
            'business_type' => 'restaurant',
            'ownership_structure' => 'sole_proprietorship',
            'business_email' => 'priv_'.random_int(100, 999).'@example.com',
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

        $checkoutId = DB::table('checkouts')->insertGetId([
            'customer_id' => $buyer->user_id,
            'checkout_status' => 'pending',
            'total_amount' => 249.00,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $orderId = DB::table('orders')->insertGetId([
            'checkout_id' => $checkoutId,
            'restaurant_id' => $restId,
            'customer_id' => $buyer->user_id,
            'restaurant_name' => 'Privacy Resto',
            'customer_name' => 'Juan Buyer',
            'order_reference' => 'SALO-R1-'.random_int(10000, 99999),
            'order_type' => 'delivery',
            'order_status' => 'out_for_delivery',
            'delivery_address_text' => 'Diliman, Quezon City',
            'delivery_latitude' => 14.6600,
            'delivery_longitude' => 121.0600,
            'subtotal_amount' => 200.00,
            'delivery_fee' => 49.00,
            'total_amount' => 249.00,
            'placed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('deliveries')->insert([
            'order_id' => $orderId,
            'rider_id' => $riderId,
            'delivery_status' => 'picked_up',
            'rider_compensation' => 35.00,
            'assigned_at' => now(),
            'accepted_at' => now(),
            'picked_up_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Unrelated customer cannot access tracking
        $this->actingAs($otherCustomer)->getJson("/api/customer/orders/{$orderId}/tracking")
            ->assertStatus(403);

        // Owner customer sees first_name only, never last name or plate number
        $custRes = $this->actingAs($buyer)->getJson("/api/customer/orders/{$orderId}/tracking")
            ->assertOk()
            ->assertJsonPath('data.rider.name', 'Pedro')
            ->assertJsonPath('data.rider.first_name', 'Pedro')
            ->assertJsonMissingPath('data.rider.plate_number');
        $this->assertStringNotContainsString('SecretSurname', (string) $custRes->getContent());

        // Admin sees full name and plate number
        $this->actingAs($admin)->getJson("/api/admin/orders/{$orderId}/tracking")
            ->assertOk()
            ->assertJsonPath('data.rider.name', 'Pedro SecretSurname')
            ->assertJsonPath('data.rider.plate_number', 'XYZ999');
    }

    public function test_admin_rider_operations_settings_authorization_and_validation(): void
    {
        $customer = $this->createUser('customer', 'r1cfgc');
        $admin = $this->createUser('admin', 'r1cfga');

        $this->actingAs($customer)->getJson('/api/admin/config/rider-operations')->assertStatus(403);
        $this->actingAs($customer)->putJson('/api/admin/config/rider-operations', [
            'base_pay' => 40,
            'reason' => 'Unauthorized attempt',
        ])->assertStatus(403);

        $this->actingAs($admin)->putJson('/api/admin/config/rider-operations', [
            'base_pay' => 80,
            'max_pay' => 50,
            'reason' => 'Invalid max below base',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['max_pay']);

        $this->actingAs($admin)->putJson('/api/admin/config/rider-operations', [
            'base_pay' => 40,
            'base_distance_km' => 2.5,
            'per_extra_km_pay' => 10,
            'max_pay' => 150,
            'enforce_rider_schedule' => false,
            'reason' => 'Adjust rider base pay for fuel cost.',
        ])->assertOk()
            ->assertJsonPath('data.base_pay', 40)
            ->assertJsonPath('data.per_extra_km_pay', 10)
            ->assertJsonPath('data.max_pay', 150)
            ->assertJsonPath('data.source', 'platform_settings');
    }
}

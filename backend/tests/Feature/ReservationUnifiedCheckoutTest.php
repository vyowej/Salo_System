<?php

namespace Tests\Feature;

use App\Features\Reservations\Services\ReservationExpiryService;
use App\Features\Reservations\Support\ReservationStatus;
use App\Features\Reviews\Services\PlatformSettingsService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReservationUnifiedCheckoutTest extends TestCase
{
    use DatabaseTransactions;

    private function createUser(string $role = 'customer', string $prefix = 'ruchk'): User
    {
        return User::forceCreate([
            'username' => "{$prefix}_".random_int(10000, 99999),
            'first_name' => 'Unified',
            'last_name' => 'Tester',
            'phone_number' => '+639171234567',
            'email' => "{$prefix}_".random_int(10000, 99999).'@example.com',
            'password_hash' => Hash::make('SecretPass123!'),
            'user_role' => $role,
            'account_status' => 'active',
        ]);
    }

    private function seedRestaurantWithMenu(
        bool $depositRequired = true,
        string $depositAmount = '200.00',
        string $menuPrice = '350.00',
        bool $autoConfirm = false,
    ): array {
        $owner = $this->createUser('customer', 'ruchkown');
        $customer = $this->createUser('customer', 'ruchkcust');
        $admin = $this->createUser('admin', 'ruchkadm');

        $addrId = app(\App\Support\AddressService::class)->createAddress([
            'province' => 'Metro Manila',
            'city' => 'Makati',
            'barangay' => 'Poblacion',
            'street' => '100 Kalayaan Ave',
        ]);

        $restaurantId = (int) DB::table('restaurants')->insertGetId([
            'restaurant_name' => 'Unified Checkout Bistro',
            'business_type' => 'restaurant',
            'ownership_structure' => 'sole_proprietorship',
            'contact_phone' => '09172223333',
            'business_email' => 'uchk_'.random_int(1000, 9999).'@example.com',
            'address_id' => $addrId,
            'offers_delivery' => 1,
            'offers_pickup' => 1,
            'offers_dine_in' => 1,
            'accepting_orders' => 1,
            'accepts_reservations' => 1,
            'accepting_reservations' => 1,
            'reservation_auto_confirm' => $autoConfirm ? 1 : 0,
            'reservation_deposit_required' => $depositRequired ? 1 : 0,
            'reservation_deposit_amount' => $depositAmount,
            'reservation_service_fee' => '0.00',
            'reservation_cancellation_cutoff_minutes' => 120,
            'restaurant_status' => 'active',
            'is_published' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('restaurant_owners')->insert([
            'restaurant_id' => $restaurantId,
            'user_id' => $owner->user_id,
        ]);

        for ($day = 0; $day < 7; $day++) {
            DB::table('operating_hours')->insert([
                'restaurant_id' => $restaurantId,
                'day_of_week' => $day,
                'opening_time' => '10:00:00',
                'closing_time' => '23:00:00',
                'closes_next_day' => 0,
                'is_closed' => 0,
            ]);
        }

        $tableId = (int) DB::table('restaurant_tables')->insertGetId([
            'restaurant_id' => $restaurantId,
            'table_name' => 'U1',
            'dining_area' => 'Main Dining',
            'seating_capacity' => 4,
            'min_party_size' => 1,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $catId = (int) DB::table('menu_categories')->insertGetId([
            'restaurant_id' => $restaurantId,
            'category_name' => 'Mains',
            'is_active' => 1,
            'sort_order' => 1,
            'draft_state' => 'clean',
            'is_published' => 1,
            'published_category_name' => 'Mains',
            'published_is_active' => 1,
        ]);

        $menuItemId = (int) DB::table('menu_items')->insertGetId([
            'restaurant_id' => $restaurantId,
            'menu_category_id' => $catId,
            'item_name' => 'Grilled Sisig Platter',
            'base_price' => $menuPrice,
            'availability_status' => 'available',
            'approval_status' => 'approved',
            'draft_state' => 'clean',
            'is_published' => 1,
            'published_menu_category_id' => $catId,
            'published_item_name' => 'Grilled Sisig Platter',
            'published_base_price' => $menuPrice,
            'published_at' => now(),
        ]);

        return [$owner, $customer, $admin, $restaurantId, $tableId, $menuItemId];
    }

    private function setBookingFee(User $admin, string $fee = '40.00', int $holdMinutes = 15): void
    {
        app(PlatformSettingsService::class)->updateReservationPricingSettings($admin, [
            'reservation_booking_fee' => $fee,
            'reservation_payment_hold_minutes' => $holdMinutes,
        ], 'Test setup');
    }

    public function test_unified_pricing_breakdown_ignores_client_tampering_and_freezes_snapshot(): void
    {
        [, $customer, $admin, $restaurantId, $tableId, $menuItemId] = $this->seedRestaurantWithMenu(true, '200.00', '350.00');
        $this->setBookingFee($admin, '40.00', 15);

        $start = now('Asia/Manila')->addDays(2)->setTime(18, 0, 0)->toIso8601String();

        $res = $this->actingAs($customer)->postJson('/api/customer/reservations', [
            'restaurant_id' => $restaurantId,
            'start' => $start,
            'party_size' => 2,
            'table_id' => $tableId,
            'contact_name' => 'Tamper Tester',
            'contact_phone' => '09171234567',
            'idempotency_key' => 'idem-uchk-1',
            // Attempted client tampering
            'booking_fee_amount' => 1.00,
            'deposit_amount' => 1.00,
            'checkout_total_amount' => 5.00,
            'pre_order' => [
                'items' => [
                    ['menu_item_id' => $menuItemId, 'quantity' => 2],
                ],
            ],
        ])->assertStatus(201);

        $data = $res->json('data.reservation');
        $resId = (int) $data['reservation_id'];

        $this->assertSame('awaiting_payment', $data['reservation_status']);
        $this->assertSame('40.00', $data['booking_fee_amount']);
        $this->assertSame('200.00', $data['deposit_amount']);
        $this->assertSame('700.00', $data['preorder_amount']);
        $this->assertSame('940.00', $data['checkout_total_amount']);
        $this->assertNotNull($data['checkout_id']);
        $this->assertNotNull($data['hold_expires_at']);
        $this->assertSame('940.00', $data['pricing_snapshot']['checkout_total_amount']);

        // Change platform fee and restaurant deposit AFTER creation -> snapshot remains frozen
        $this->setBookingFee($admin, '99.00', 30);
        DB::table('restaurants')->where('restaurant_id', $restaurantId)->update([
            'reservation_deposit_amount' => '500.00',
        ]);

        $summary = $this->actingAs($customer)
            ->getJson("/api/customer/reservations/{$resId}/checkout")
            ->assertOk()
            ->json('data.checkout');

        $this->assertSame('40.00', $summary['booking_fee_amount']);
        $this->assertSame('200.00', $summary['deposit_amount']);
        $this->assertSame('700.00', $summary['preorder_amount']);
        $this->assertSame('940.00', $summary['checkout_total_amount']);
    }

    public function test_unified_pricing_without_preorder_computes_booking_fee_plus_deposit(): void
    {
        [, $customer, $admin, $restaurantId, $tableId] = $this->seedRestaurantWithMenu(true, '250.00', '350.00');
        $this->setBookingFee($admin, '40.00', 15);

        $start = now('Asia/Manila')->addDays(2)->setTime(19, 0, 0)->toIso8601String();

        $res = $this->actingAs($customer)->postJson('/api/customer/reservations', [
            'restaurant_id' => $restaurantId,
            'start' => $start,
            'party_size' => 2,
            'table_id' => $tableId,
            'contact_name' => 'No Preorder',
            'contact_phone' => '09171234567',
            'idempotency_key' => 'idem-uchk-nopreorder',
        ])->assertStatus(201);

        $data = $res->json('data.reservation');
        $this->assertSame('40.00', $data['booking_fee_amount']);
        $this->assertSame('250.00', $data['deposit_amount']);
        $this->assertSame('0.00', $data['preorder_amount']);
        $this->assertSame('290.00', $data['checkout_total_amount']);
    }

    public function test_online_only_enforcement_rejects_cash_and_unverified_channels_by_default(): void
    {
        config(['salo.reservations.allowed_payment_channels' => []]);

        [, $customer, $admin, $restaurantId, $tableId, $menuItemId] = $this->seedRestaurantWithMenu(true, '200.00', '350.00');
        $this->setBookingFee($admin, '40.00', 15);
        $start = now('Asia/Manila')->addDays(2)->setTime(18, 0, 0)->toIso8601String();

        $res = $this->actingAs($customer)->postJson('/api/customer/reservations', [
            'restaurant_id' => $restaurantId,
            'start' => $start,
            'party_size' => 2,
            'table_id' => $tableId,
            'contact_name' => 'Bank Blocker',
            'contact_phone' => '09171234567',
            'idempotency_key' => 'idem-uchk-bank',
            'pre_order' => ['items' => [['menu_item_id' => $menuItemId, 'quantity' => 1]]],
        ])->assertStatus(201);

        $resId = (int) $res->json('data.reservation.reservation_id');

        foreach (['cash', 'cod', 'gcash', 'maya', 'card', 'bank_transfer'] as $channel) {
            $this->actingAs($customer)->postJson("/api/customer/reservations/{$resId}/checkout/initiate", [
                'payment_method' => $channel,
                'idempotency_key' => "idem-init-{$channel}",
            ])->assertStatus(422);
        }
    }


    public function test_legacy_deposit_initiation_is_rejected_for_unified_checkout_reservations(): void
    {
        [, $customer, $admin, $restaurantId, $tableId, $menuItemId] = $this->seedRestaurantWithMenu(true, '200.00', '350.00');
        $this->setBookingFee($admin, '40.00', 15);
        $start = now('Asia/Manila')->addDays(2)->setTime(18, 0, 0)->toIso8601String();

        $res = $this->actingAs($customer)->postJson('/api/customer/reservations', [
            'restaurant_id' => $restaurantId,
            'start' => $start,
            'party_size' => 2,
            'table_id' => $tableId,
            'contact_name' => 'Legacy Bypass Test',
            'contact_phone' => '09171234567',
            'idempotency_key' => 'idem-uchk-leg-bypass',
            'pre_order' => ['items' => [['menu_item_id' => $menuItemId, 'quantity' => 1]]],
        ])->assertStatus(201);

        $resId = (int) $res->json('data.reservation.reservation_id');

        $this->actingAs($customer)->postJson("/api/customer/reservations/{$resId}/deposit/initiate", [
            'payment_method' => 'gcash',
            'idempotency_key' => 'idem-leg-bypass-1',
        ])->assertStatus(409);
    }


    public function test_legacy_deposit_route_respects_configured_allowed_payment_channels(): void
    {
        config(['salo.reservations.allowed_payment_channels' => ['maya']]);
        [, $customer, , $restaurantId, $tableId] = $this->seedRestaurantWithMenu(true, '200.00', '350.00');
        $start = now('Asia/Manila')->addDays(2)->setTime(18, 0, 0)->toIso8601String();

        $res = $this->actingAs($customer)->postJson('/api/customer/reservations', [
            'restaurant_id' => $restaurantId,
            'start' => $start,
            'party_size' => 2,
            'table_id' => $tableId,
            'contact_name' => 'Legacy Channel Guard',
            'contact_phone' => '09171234567',
            'idempotency_key' => 'idem-uchk-legchan',
        ])->assertStatus(201);

        $resId = (int) $res->json('data.reservation.reservation_id');
        DB::table('reservations')->where('reservation_id', $resId)->update([
            'reservation_status' => ReservationStatus::AWAITING_PAYMENT,
            'checkout_id' => null,
            'checkout_total_amount' => '0.00',
        ]);

        $this->actingAs($customer)->postJson("/api/customer/reservations/{$resId}/deposit/initiate", [
            'payment_method' => 'gcash',
            'idempotency_key' => 'idem-legchan-1',
        ])->assertStatus(422);
    }

}

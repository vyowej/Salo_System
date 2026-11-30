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

    public function test_preorder_edit_updates_checkout_total_and_voids_stale_pending_payments(): void
    {
        config([
            'salo.reservations.allowed_payment_channels' => ['gcash'],
            'salo.payments.driver' => 'xendit',
            'services.xendit.mode' => 'test',
            'services.xendit.base_url' => 'https://api.xendit.co',
            'services.xendit.secret_key' => 'xnd_development_test_key',
            'services.xendit.webhook_token' => 'test-webhook-token-123',
        ]);

        Http::fake([
            'https://api.xendit.co/v2/invoices' => Http::response([
                'id' => 'inv_uchk_edit_1',
                'status' => 'PENDING',
                'invoice_url' => 'https://checkout.xendit.co/web/inv_uchk_edit_1',
                'expiry_date' => now()->addHours(1)->toIso8601String(),
            ], 200),
        ]);

        [, $customer, $admin, $restaurantId, $tableId, $menuItemId] = $this->seedRestaurantWithMenu(true, '200.00', '350.00');
        $this->setBookingFee($admin, '40.00', 15);
        $start = now('Asia/Manila')->addDays(2)->setTime(18, 0, 0)->toIso8601String();

        $res = $this->actingAs($customer)->postJson('/api/customer/reservations', [
            'restaurant_id' => $restaurantId,
            'start' => $start,
            'party_size' => 2,
            'table_id' => $tableId,
            'contact_name' => 'Edit Tester',
            'contact_phone' => '09171234567',
            'idempotency_key' => 'idem-uchk-edit',
            'pre_order' => ['items' => [['menu_item_id' => $menuItemId, 'quantity' => 1]]],
        ])->assertStatus(201);

        $resId = (int) $res->json('data.reservation.reservation_id');

        $init = $this->actingAs($customer)->postJson("/api/customer/reservations/{$resId}/checkout/initiate", [
            'payment_method' => 'gcash',
            'idempotency_key' => 'idem-pay-edit-1',
        ])->assertStatus(201);

        $paymentId = (int) $init->json('data.payment.payment_id');

        // Edit pre-order from 1x350 to 2x350 -> total changes from 590 to 940 and voids pending payment
        $this->actingAs($customer)->putJson("/api/customer/reservations/{$resId}/pre-order", [
            'items' => [['menu_item_id' => $menuItemId, 'quantity' => 2]],
        ])->assertOk();

        $this->assertSame('voided', DB::table('payments')->where('payment_id', $paymentId)->value('payment_status'));

        $updatedRes = DB::table('reservations')->where('reservation_id', $resId)->first();
        $this->assertSame('700.00', (string) $updatedRes->preorder_amount);
        $this->assertSame('940.00', (string) $updatedRes->checkout_total_amount);
        $this->assertSame('940.00', (string) DB::table('checkouts')->where('checkout_id', $updatedRes->checkout_id)->value('total_amount'));
    }

    public function test_unified_checkout_initiation_webhook_confirmation_allocations_and_idempotency(): void
    {
        config([
            'salo.reservations.allowed_payment_channels' => ['gcash'],
            'salo.payments.driver' => 'xendit',
            'services.xendit.mode' => 'test',
            'services.xendit.base_url' => 'https://api.xendit.co',
            'services.xendit.secret_key' => 'xnd_development_test_key',
            'services.xendit.webhook_token' => 'test-webhook-token-123',
        ]);

        Http::fake([
            'https://api.xendit.co/v2/invoices' => Http::response([
                'id' => 'inv_uchk_paid_1',
                'status' => 'PENDING',
                'invoice_url' => 'https://checkout.xendit.co/web/inv_uchk_paid_1',
                'expiry_date' => now()->addHours(1)->toIso8601String(),
            ], 200),
        ]);

        [, $customer, $admin, $restaurantId, $tableId, $menuItemId] = $this->seedRestaurantWithMenu(true, '200.00', '350.00');
        $this->setBookingFee($admin, '40.00', 15);
        $start = now('Asia/Manila')->addDays(2)->setTime(18, 0, 0)->toIso8601String();

        $res = $this->actingAs($customer)->postJson('/api/customer/reservations', [
            'restaurant_id' => $restaurantId,
            'start' => $start,
            'party_size' => 2,
            'table_id' => $tableId,
            'contact_name' => 'Happy Path',
            'contact_phone' => '09171234567',
            'idempotency_key' => 'idem-uchk-happy',
            'pre_order' => ['items' => [['menu_item_id' => $menuItemId, 'quantity' => 1]]],
        ])->assertStatus(201);

        $resId = (int) $res->json('data.reservation.reservation_id');
        $checkoutId = (int) $res->json('data.reservation.checkout_id');

        $init1 = $this->actingAs($customer)->postJson("/api/customer/reservations/{$resId}/checkout/initiate", [
            'payment_method' => 'gcash',
            'idempotency_key' => 'idem-pay-happy-1',
        ])->assertStatus(201);

        // Idempotent retry returns same payment
        $init2 = $this->actingAs($customer)->postJson("/api/customer/reservations/{$resId}/checkout/initiate", [
            'payment_method' => 'gcash',
            'idempotency_key' => 'idem-pay-happy-1',
        ])->assertStatus(201);

        $paymentId = (int) $init1->json('data.payment.payment_id');
        $paymentRef = (string) $init1->json('data.payment.payment_reference');
        $this->assertSame($paymentId, (int) $init2->json('data.payment.payment_id'));
        $this->assertSame('590.00', number_format((float) $init1->json('data.payment.amount'), 2, '.', ''));

        // Verify itemized payment allocations
        $allocs = DB::table('payment_allocations')
            ->where('payment_id', $paymentId)
            ->pluck('amount', 'allocation_type')
            ->all();
        $this->assertSame('40.00', $allocs['reservation_booking_fee'] ?? null);
        $this->assertSame('200.00', $allocs['reservation_payment'] ?? null);
        $this->assertSame('350.00', $allocs['order_payment'] ?? null);

        // Invalid webhook token -> 403
        $this->postJson('/api/payments/xendit/webhook', [
            'id' => 'inv_uchk_paid_1',
            'external_id' => $paymentRef,
            'status' => 'PAID',
            'amount' => 590.00,
            'currency' => 'PHP',
        ], ['x-callback-token' => 'wrong-token'])->assertStatus(403);

        // Amount mismatch -> 422
        $this->postJson('/api/payments/xendit/webhook', [
            'id' => 'inv_uchk_paid_1',
            'external_id' => $paymentRef,
            'status' => 'PAID',
            'amount' => 200.00,
            'currency' => 'PHP',
        ], ['x-callback-token' => 'test-webhook-token-123'])->assertStatus(422);

        // Valid webhook confirms reservation + checkout + payment
        $this->postJson('/api/payments/xendit/webhook', [
            'id' => 'inv_uchk_paid_1',
            'external_id' => $paymentRef,
            'status' => 'PAID',
            'amount' => 590.00,
            'currency' => 'PHP',
        ], ['x-callback-token' => 'test-webhook-token-123'])->assertOk();

        // Duplicate webhook is idempotent
        $this->postJson('/api/payments/xendit/webhook', [
            'id' => 'inv_uchk_paid_1',
            'external_id' => $paymentRef,
            'status' => 'PAID',
            'amount' => 590.00,
            'currency' => 'PHP',
        ], ['x-callback-token' => 'test-webhook-token-123'])->assertOk();

        $this->assertSame(1, DB::table('payment_events')->where('payment_id', $paymentId)->count());
        $this->assertSame(ReservationStatus::CONFIRMED, DB::table('reservations')->where('reservation_id', $resId)->value('reservation_status'));
        $this->assertSame('paid', DB::table('reservations')->where('reservation_id', $resId)->value('deposit_status'));
        $this->assertSame('paid', DB::table('checkouts')->where('checkout_id', $checkoutId)->value('checkout_status'));
        $this->assertSame('paid', DB::table('payments')->where('payment_id', $paymentId)->value('payment_status'));
    }

    public function test_hold_expiry_cancels_checkout_voids_payment_and_late_payment_triggers_review_not_confirm(): void
    {
        config([
            'salo.reservations.allowed_payment_channels' => ['gcash'],
            'salo.payments.driver' => 'xendit',
            'services.xendit.mode' => 'test',
            'services.xendit.base_url' => 'https://api.xendit.co',
            'services.xendit.secret_key' => 'xnd_development_test_key',
            'services.xendit.webhook_token' => 'test-webhook-token-123',
        ]);

        Http::fake([
            'https://api.xendit.co/v2/invoices' => Http::response([
                'id' => 'inv_uchk_late_1',
                'status' => 'PENDING',
                'invoice_url' => 'https://checkout.xendit.co/web/inv_uchk_late_1',
                'expiry_date' => now()->addHours(1)->toIso8601String(),
            ], 200),
            'https://api.xendit.co/refunds' => Http::response([
                'id' => 'rfd_uchk_late_1',
                'status' => 'SUCCEEDED',
            ], 200),
        ]);

        [, $customer, $admin, $restaurantId, $tableId, $menuItemId] = $this->seedRestaurantWithMenu(true, '200.00', '350.00');
        $this->setBookingFee($admin, '40.00', 15);
        $start = now('Asia/Manila')->addDays(2)->setTime(18, 0, 0)->toIso8601String();

        $res = $this->actingAs($customer)->postJson('/api/customer/reservations', [
            'restaurant_id' => $restaurantId,
            'start' => $start,
            'party_size' => 2,
            'table_id' => $tableId,
            'contact_name' => 'Expiry Tester',
            'contact_phone' => '09171234567',
            'idempotency_key' => 'idem-uchk-expire',
            'pre_order' => ['items' => [['menu_item_id' => $menuItemId, 'quantity' => 1]]],
        ])->assertStatus(201);

        $resId = (int) $res->json('data.reservation.reservation_id');
        $checkoutId = (int) $res->json('data.reservation.checkout_id');

        $init = $this->actingAs($customer)->postJson("/api/customer/reservations/{$resId}/checkout/initiate", [
            'payment_method' => 'gcash',
            'idempotency_key' => 'idem-pay-expire-1',
        ])->assertStatus(201);

        $paymentId = (int) $init->json('data.payment.payment_id');
        $paymentRef = (string) $init->json('data.payment.payment_reference');

        // Run expiry service after hold window passes
        $future = CarbonImmutable::now('Asia/Manila')->addMinutes(20);
        $expireResult = app(ReservationExpiryService::class)->expireDue($future, $restaurantId);
        $this->assertSame(1, $expireResult['expired']);

        $this->assertSame(ReservationStatus::EXPIRED, DB::table('reservations')->where('reservation_id', $resId)->value('reservation_status'));
        $this->assertSame('cancelled', DB::table('checkouts')->where('checkout_id', $checkoutId)->value('checkout_status'));
        $this->assertSame('voided', DB::table('payments')->where('payment_id', $paymentId)->value('payment_status'));
        $this->assertSame('cancelled', DB::table('orders')->where('reservation_id', $resId)->value('order_status'));

        // Late payment webhook arrives after expiry -> must NOT confirm reservation
        $this->postJson('/api/payments/xendit/webhook', [
            'id' => 'inv_uchk_late_1',
            'external_id' => $paymentRef,
            'status' => 'PAID',
            'amount' => 590.00,
            'currency' => 'PHP',
        ], ['x-callback-token' => 'test-webhook-token-123'])->assertOk();

        $this->assertSame(ReservationStatus::EXPIRED, DB::table('reservations')->where('reservation_id', $resId)->value('reservation_status'));
        $this->assertSame(
            1,
            DB::table('audit_logs')
                ->where('entity_type', 'reservations')
                ->where('entity_id', $resId)
                ->where('action', 'reservation_late_payment_review')
                ->count()
        );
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

    public function test_deposit_only_payment_cannot_confirm_partially_unpaid_unified_checkout(): void
    {
        config([
            'salo.payments.driver' => 'xendit',
            'services.xendit.mode' => 'test',
            'services.xendit.webhook_token' => 'test-webhook-token-123',
        ]);

        [, $customer, $admin, $restaurantId, $tableId, $menuItemId] = $this->seedRestaurantWithMenu(true, '200.00', '350.00');
        $this->setBookingFee($admin, '40.00', 15);
        $start = now('Asia/Manila')->addDays(2)->setTime(18, 0, 0)->toIso8601String();

        $res = $this->actingAs($customer)->postJson('/api/customer/reservations', [
            'restaurant_id' => $restaurantId,
            'start' => $start,
            'party_size' => 2,
            'table_id' => $tableId,
            'contact_name' => 'Partial Pay Test',
            'contact_phone' => '09171234567',
            'idempotency_key' => 'idem-uchk-partial',
            'pre_order' => ['items' => [['menu_item_id' => $menuItemId, 'quantity' => 1]]],
        ])->assertStatus(201);

        $resId = (int) $res->json('data.reservation.reservation_id');
        $checkoutId = (int) $res->json('data.reservation.checkout_id');

        // Simulate a stale/crafted deposit-only payment row for 200.00 on a 590.00 unified checkout
        $payRef = 'RESPAY-PARTIAL-'.random_int(10000, 99999);
        $paymentId = (int) DB::table('payments')->insertGetId([
            'payment_reference' => $payRef,
            'checkout_id' => null,
            'customer_id' => $customer->user_id,
            'payment_method' => 'e_wallet',
            'payment_type' => 'payment',
            'payment_status' => 'pending',
            'amount' => '200.00',
            'provider_name' => 'xendit',
            'payment_channel' => 'gcash',
            'provider_payment_id' => 'inv_partial_200',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('payment_allocations')->insert([
            'payment_id' => $paymentId,
            'order_id' => null,
            'reservation_id' => $resId,
            'allocation_type' => 'reservation_payment',
            'amount' => '200.00',
            'created_at' => now(),
        ]);

        $this->postJson('/api/payments/xendit/webhook', [
            'id' => 'inv_partial_200',
            'external_id' => $payRef,
            'status' => 'PAID',
            'amount' => 200.00,
            'currency' => 'PHP',
        ], ['x-callback-token' => 'test-webhook-token-123'])->assertOk();

        $this->assertSame(ReservationStatus::AWAITING_PAYMENT, DB::table('reservations')->where('reservation_id', $resId)->value('reservation_status'));
        $this->assertSame('pending', DB::table('checkouts')->where('checkout_id', $checkoutId)->value('checkout_status'));
        $this->assertSame(
            1,
            DB::table('audit_logs')
                ->where('entity_type', 'reservations')
                ->where('entity_id', $resId)
                ->where('action', 'reservation_late_payment_review')
                ->count()
        );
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

    public function test_late_payment_after_hold_expiry_before_cron_does_not_mark_checkout_paid_or_post_confirmation_ledger(): void
    {
        config([
            'salo.reservations.allowed_payment_channels' => ['gcash'],
            'salo.payments.driver' => 'xendit',
            'services.xendit.mode' => 'test',
            'services.xendit.base_url' => 'https://api.xendit.co',
            'services.xendit.secret_key' => 'xnd_development_test_key',
            'services.xendit.webhook_token' => 'test-webhook-token-123',
        ]);

        Http::fake([
            'https://api.xendit.co/v2/invoices' => Http::response([
                'id' => 'inv_uchk_holdrace_1',
                'status' => 'PENDING',
                'invoice_url' => 'https://checkout.xendit.co/web/inv_uchk_holdrace_1',
                'expiry_date' => now()->addHours(1)->toIso8601String(),
            ], 200),
        ]);

        [, $customer, $admin, $restaurantId, $tableId, $menuItemId] = $this->seedRestaurantWithMenu(true, '200.00', '350.00');
        $this->setBookingFee($admin, '40.00', 15);
        $start = now('Asia/Manila')->addDays(2)->setTime(18, 0, 0)->toIso8601String();

        $res = $this->actingAs($customer)->postJson('/api/customer/reservations', [
            'restaurant_id' => $restaurantId,
            'start' => $start,
            'party_size' => 2,
            'table_id' => $tableId,
            'contact_name' => 'Hold Race Tester',
            'contact_phone' => '09171234567',
            'idempotency_key' => 'idem-uchk-holdrace',
            'pre_order' => ['items' => [['menu_item_id' => $menuItemId, 'quantity' => 1]]],
        ])->assertStatus(201);

        $resId = (int) $res->json('data.reservation.reservation_id');
        $checkoutId = (int) $res->json('data.reservation.checkout_id');

        $init = $this->actingAs($customer)->postJson("/api/customer/reservations/{$resId}/checkout/initiate", [
            'payment_method' => 'gcash',
            'idempotency_key' => 'idem-pay-holdrace-1',
        ])->assertStatus(201);

        $paymentId = (int) $init->json('data.payment.payment_id');
        $paymentRef = (string) $init->json('data.payment.payment_reference');

        // Simulate hold_expires_at passing BEFORE cron runs (reservation still awaiting_payment, checkout still pending)
        DB::table('reservations')->where('reservation_id', $resId)->update([
            'hold_expires_at' => now('Asia/Manila')->subMinutes(2)->format('Y-m-d H:i:s'),
        ]);

        $this->postJson('/api/payments/xendit/webhook', [
            'id' => 'inv_uchk_holdrace_1',
            'external_id' => $paymentRef,
            'status' => 'PAID',
            'amount' => 590.00,
            'currency' => 'PHP',
        ], ['x-callback-token' => 'test-webhook-token-123'])->assertOk();

        // Duplicate late webhook is idempotent
        $this->postJson('/api/payments/xendit/webhook', [
            'id' => 'inv_uchk_holdrace_1',
            'external_id' => $paymentRef,
            'status' => 'PAID',
            'amount' => 590.00,
            'currency' => 'PHP',
        ], ['x-callback-token' => 'test-webhook-token-123'])->assertOk();

        // Reservation NOT confirmed, checkout NOT marked paid, normal confirmation ledger NOT posted
        $this->assertSame(ReservationStatus::AWAITING_PAYMENT, DB::table('reservations')->where('reservation_id', $resId)->value('reservation_status'));
        $this->assertSame('pending', DB::table('checkouts')->where('checkout_id', $checkoutId)->value('checkout_status'));
        $this->assertSame(0, DB::table('ledger_journals')->where('payment_id', $paymentId)->count());

        // Provider payment remains traceable and not falsely marked refunded
        $paymentRow = DB::table('payments')->where('payment_id', $paymentId)->first();
        $this->assertSame('paid', $paymentRow->payment_status);
        $this->assertNull($paymentRow->refund_status);
        $this->assertSame(1, DB::table('payment_events')->where('payment_id', $paymentId)->count());
        $this->assertSame(
            1,
            DB::table('audit_logs')
                ->where('entity_type', 'reservations')
                ->where('entity_id', $resId)
                ->where('action', 'reservation_late_payment_review')
                ->count()
        );
    }
}

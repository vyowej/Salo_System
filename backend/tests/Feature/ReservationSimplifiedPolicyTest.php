<?php

namespace Tests\Feature;

use App\Features\Reservations\Services\OwnerReservationService;
use App\Features\Reservations\Services\ReservationReminderService;
use App\Models\User;
use App\Support\AddressService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ReservationSimplifiedPolicyTest extends TestCase
{
    use DatabaseTransactions;

    private function seedRestaurantWithTable(array $overrides = []): array
    {
        $owner = User::create([
            'username' => 'owner_' . uniqid(),
            'first_name' => 'Owner',
            'last_name' => 'Test',
            'email' => 'owner_' . uniqid() . '@example.com',
            'password_hash' => Hash::make('Password123!'),
            'user_role' => 'customer',
            'account_status' => 'active',
        ]);

        $customer = User::forceCreate([
            'username' => 'cust_' . uniqid(),
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'email' => 'cust_' . uniqid() . '@example.com',
            'email_verified_at' => now(),
            'phone_number' => '09171234567',
            'password_hash' => Hash::make('Password123!'),
            'user_role' => 'customer',
            'account_status' => 'active',
        ]);

        $addressId = app(AddressService::class)->createAddress([
            'province' => 'Metro Manila',
            'city' => 'Quezon City',
            'barangay' => 'Diliman',
            'street' => '123 Katipunan Ave',
        ]);

        $restaurantId = (int) DB::table('restaurants')->insertGetId(array_merge([
            'restaurant_name' => 'Salo Test Bistro ' . uniqid(),
            'business_type' => 'restaurant',
            'ownership_structure' => 'sole_proprietorship',
            'contact_phone' => '09170001111',
            'business_email' => 'biz_' . uniqid() . '@example.com',
            'address_id' => $addressId,
            'restaurant_status' => 'active',
            'is_published' => 1,
            'offers_dine_in' => 1,
            'accepts_reservations' => 1,
            'accepting_reservations' => 1,
            'reservation_min_notice_hours' => 0,
            'reservation_max_party_size' => 10,
            'reservation_deposit_required' => 1,
            'reservation_deposit_amount' => '150.00',
            'reservation_overtime_fee_per_hour' => '120.00',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));

        DB::table('restaurant_owners')->insert([
            'restaurant_id' => $restaurantId,
            'user_id' => $owner->user_id,
            'joined_at' => now(),
        ]);

        for ($day = 0; $day <= 6; $day++) {
            DB::table('operating_hours')->insert([
                'restaurant_id' => $restaurantId,
                'day_of_week' => $day,
                'opening_time' => '08:00:00',
                'closing_time' => '23:00:00',
                'closes_next_day' => 0,
                'is_closed' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $tableId = (int) DB::table('restaurant_tables')->insertGetId([
            'restaurant_id' => $restaurantId,
            'table_name' => 'T1',
            'seating_capacity' => 6,
            'min_party_size' => 1,
            'dining_area' => 'Indoor',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $catId = (int) DB::table('menu_categories')->insertGetId([
            'restaurant_id' => $restaurantId,
            'category_name' => 'Mains',
            'published_category_name' => 'Mains',
            'is_published' => 1,
            'published_is_active' => 1,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $menuItemId = (int) DB::table('menu_items')->insertGetId([
            'restaurant_id' => $restaurantId,
            'menu_category_id' => $catId,
            'published_menu_category_id' => $catId,
            'item_name' => 'Chicken Inasal',
            'published_item_name' => 'Chicken Inasal',
            'base_price' => '250.00',
            'published_base_price' => '250.00',
            'availability_status' => 'available',
            'approval_status' => 'approved',
            'is_published' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return compact('owner', 'customer', 'restaurantId', 'tableId', 'menuItemId');
    }

    public function test_booking_is_immediately_confirmed_with_pay_at_restaurant_preorder_and_custom_duration(): void
    {
        $ctx = $this->seedRestaurantWithTable();
        $start = CarbonImmutable::now('Asia/Manila')->addDays(2)->setTime(18, 0, 0);

        // Reject invalid duration (e.g. 240 mins > 3 hrs max)
        $this->actingAs($ctx['customer'])->postJson('/api/customer/reservations', [
            'restaurant_id' => $ctx['restaurantId'],
            'start' => $start->format('Y-m-d\TH:i'),
            'party_size' => 4,
            'duration_minutes' => 240,
            'idempotency_key' => 'invalid-dur-' . uniqid(),
        ])->assertStatus(422);

        // Valid 3-hour (180m) booking with pre-order
        $res = $this->actingAs($ctx['customer'])->postJson('/api/customer/reservations', [
            'restaurant_id' => $ctx['restaurantId'],
            'start' => $start->format('Y-m-d\TH:i'),
            'party_size' => 4,
            'duration_minutes' => 180,
            'idempotency_key' => 'valid-3hr-' . uniqid(),
            'pre_order' => [
                'items' => [
                    ['menu_item_id' => $ctx['menuItemId'], 'quantity' => 2],
                ],
            ],
        ]);

        $res->assertStatus(201);
        $data = $res->json('data.reservation');

        $this->assertSame('confirmed', $data['reservation_status']);
        $this->assertSame(180, $data['duration_minutes']);
        $this->assertSame('150.00', $data['deposit_amount']);
        $this->assertSame('500.00', $data['preorder_amount']);
        // Upfront checkout excludes pre-order (paid at restaurant)
        $this->assertSame('150.00', $data['checkout_total_amount']);
        $this->assertSame('pay_at_restaurant', $data['pre_order_payment_mode']);
        $this->assertSame('120.00', $data['overtime_fee_per_hour_snapshot']);
    }

    public function test_two_hour_prompt_confirm_and_one_hour_autoconfirm_and_cutoff(): void
    {
        $ctx = $this->seedRestaurantWithTable();
        $start = CarbonImmutable::now('Asia/Manila')->addDays(2)->setTime(12, 0, 0);

        $res = $this->actingAs($ctx['customer'])->postJson('/api/customer/reservations', [
            'restaurant_id' => $ctx['restaurantId'],
            'start' => $start->format('Y-m-d\TH:i'),
            'party_size' => 2,
            'duration_minutes' => 60,
            'idempotency_key' => 'prompt-test-' . uniqid(),
        ])->assertStatus(201);

        $resId = (int) $res->json('data.reservation.reservation_id');

        // 1. At 2 hours before (start - 110m): sends confirmation prompt
        $reminderSvc = app(ReservationReminderService::class);
        $promptOut = $reminderSvc->sendDue($start->subMinutes(110), $ctx['restaurantId']);
        $this->assertContains($resId, $promptOut['ids']);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $ctx['customer']->user_id,
            'type' => 'reservation_confirmation_prompt',
            'related_entity_id' => $resId,
        ]);

        // 2. Customer clicks Confirm I'm Coming -> gets 15-min early arrival reminder
        $confirmRes = $this->actingAs($ctx['customer'])
            ->postJson("/api/customer/reservations/{$resId}/confirm-attendance")
            ->assertStatus(200);
        $this->assertSame('confirmed', $confirmRes->json('data.reservation.attendance_status'));
        $this->assertDatabaseHas('notifications', [
            'user_id' => $ctx['customer']->user_id,
            'type' => 'reservation_arrival_reminder',
            'related_entity_id' => $resId,
        ]);

        // 3. Second booking: customer does NOT confirm or cancel before 1-hour cutoff -> auto-confirmed
        $start2 = $start->addHours(3);
        $res2 = $this->actingAs($ctx['customer'])->postJson('/api/customer/reservations', [
            'restaurant_id' => $ctx['restaurantId'],
            'start' => $start2->format('Y-m-d\TH:i'),
            'party_size' => 2,
            'duration_minutes' => 60,
            'idempotency_key' => 'autoconfirm-' . uniqid(),
        ])->assertStatus(201);
        $resId2 = (int) $res2->json('data.reservation.reservation_id');

        $reminderSvc->sendDue($start2->subMinutes(50), $ctx['restaurantId']);
        $this->assertDatabaseHas('reservations', [
            'reservation_id' => $resId2,
            'attendance_status' => 'auto_confirmed',
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $ctx['customer']->user_id,
            'type' => 'reservation_arrival_reminder',
            'related_entity_id' => $resId2,
        ]);

        // 4. Customer can cancel up to 1 hr before, freeing the slot
        $start3 = $start->addHours(6);
        $res3 = $this->actingAs($ctx['customer'])->postJson('/api/customer/reservations', [
            'restaurant_id' => $ctx['restaurantId'],
            'start' => $start3->format('Y-m-d\TH:i'),
            'party_size' => 2,
            'duration_minutes' => 60,
            'idempotency_key' => 'cancel-free-' . uniqid(),
        ])->assertStatus(201);
        $resId3 = (int) $res3->json('data.reservation.reservation_id');

        $this->actingAs($ctx['customer'])
            ->postJson("/api/customer/reservations/{$resId3}/cancel", ['reason' => 'Change of plans'])
            ->assertStatus(200);

        $this->assertDatabaseHas('reservations', [
            'reservation_id' => $resId3,
            'reservation_status' => 'cancelled',
            'attendance_status' => 'cancelled',
        ]);
    }

    public function test_no_show_flags_account_and_records_unpaid_preorder_legal_notice_and_overtime_on_complete(): void
    {
        $ctx = $this->seedRestaurantWithTable();
        $start = CarbonImmutable::now('Asia/Manila')->addDays(2)->setTime(14, 0, 0);

        $res = $this->actingAs($ctx['customer'])->postJson('/api/customer/reservations', [
            'restaurant_id' => $ctx['restaurantId'],
            'start' => $start->format('Y-m-d\TH:i'),
            'party_size' => 2,
            'duration_minutes' => 60,
            'idempotency_key' => 'noshow-legal-' . uniqid(),
            'pre_order' => [
                'items' => [
                    ['menu_item_id' => $ctx['menuItemId'], 'quantity' => 1],
                ],
            ],
        ])->assertStatus(201);
        $resId = (int) $res->json('data.reservation.reservation_id');

        $ownerSvc = app(OwnerReservationService::class);
        $req = request();

        // Mark no-show 65 minutes after start
        $noShowOut = $ownerSvc->markNoShow(
            user: $ctx['owner'],
            reservationId: $resId,
            note: 'Did not arrive',
            restaurantId: $ctx['restaurantId'],
            request: $req,
            now: $start->addMinutes(65),
        );

        $this->assertSame('no_show', $noShowOut['reservation_status']);
        $this->assertTrue($noShowOut['has_unpaid_preorder_default']);
        $this->assertDatabaseHas('users', [
            'user_id' => $ctx['customer']->user_id,
            'is_reservation_flagged' => 1,
            'no_show_flag_count' => 1,
        ]);

        // Second booking: test overtime fee on late complete (30 mins over 60m stay => 1 hr * 120 = 120.00)
        $start2 = $start->addHours(3);
        $res2 = $this->actingAs($ctx['customer'])->postJson('/api/customer/reservations', [
            'restaurant_id' => $ctx['restaurantId'],
            'start' => $start2->format('Y-m-d\TH:i'),
            'party_size' => 2,
            'duration_minutes' => 60,
            'idempotency_key' => 'overtime-test-' . uniqid(),
        ])->assertStatus(201);
        $resId2 = (int) $res2->json('data.reservation.reservation_id');

        $completedOut = $ownerSvc->complete(
            user: $ctx['owner'],
            reservationId: $resId2,
            note: 'Completed with overtime',
            restaurantId: $ctx['restaurantId'],
            request: $req,
            now: $start2->addMinutes(90),
        );

        $this->assertSame('completed', $completedOut['reservation_status']);
        $this->assertSame(30, $completedOut['overtime_minutes']);
        $this->assertSame('120.00', $completedOut['overtime_fee']);
    }
}

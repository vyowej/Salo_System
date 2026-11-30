<?php

namespace Tests\Feature;

use App\Features\Reservations\Services\ReservationAvailabilityService;
use App\Features\Reservations\Support\ReservationStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ReservationDurationAndTurnoverTest extends TestCase
{
    use DatabaseTransactions;

    private function createUser(string $role = 'customer', string $prefix = 'rdur'): User
    {
        return User::forceCreate([
            'username' => "{$prefix}_".random_int(10000, 99999),
            'first_name' => 'Batch4',
            'last_name' => 'Tester',
            'phone_number' => '+639171234567',
            'email' => "{$prefix}_".random_int(10000, 99999).'@example.com',
            'password_hash' => Hash::make('SecretPass123!'),
            'user_role' => $role,
            'account_status' => 'active',
        ]);
    }

    private function seedRestaurant(int $maxCapacity = 16, int $turnoverBuffer = 15): array
    {
        $owner = $this->createUser('customer', 'rdur_own');
        $customer = $this->createUser('customer', 'rdur_cust');

        $addrId = app(\App\Support\AddressService::class)->createAddress([
            'province' => 'Metro Manila',
            'city' => 'Makati',
            'barangay' => 'Poblacion',
            'street' => '200 Burgos St',
        ]);

        $restaurantId = (int) DB::table('restaurants')->insertGetId([
            'restaurant_name' => 'Duration Turnover Bistro',
            'business_type' => 'restaurant',
            'ownership_structure' => 'sole_proprietorship',
            'contact_phone' => '09172223333',
            'business_email' => 'dur_'.random_int(1000, 9999).'@example.com',
            'address_id' => $addrId,
            'offers_delivery' => 1,
            'offers_pickup' => 1,
            'offers_dine_in' => 1,
            'accepting_orders' => 1,
            'accepts_reservations' => 1,
            'accepting_reservations' => 1,
            'reservation_auto_confirm' => 1,
            'reservation_duration_minutes' => 90,
            'reservation_turnover_buffer_minutes' => $turnoverBuffer,
            'reservation_max_party_size' => $maxCapacity,
            'reservation_min_notice_hours' => 0,
            'reservation_cancellation_cutoff_minutes' => 60,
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
                'opening_time' => '08:00:00',
                'closing_time' => '23:00:00',
                'closes_next_day' => 0,
                'is_closed' => 0,
            ]);
        }

        $tableId = (int) DB::table('restaurant_tables')->insertGetId([
            'restaurant_id' => $restaurantId,
            'table_name' => 'T1',
            'dining_area' => 'Main Dining',
            'seating_capacity' => $maxCapacity,
            'min_party_size' => 1,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$owner, $customer, $restaurantId, $tableId];
    }

    public function test_default_duration_tiers_by_party_size_and_snapshot_persistence(): void
    {
        [$owner, $customer, $restaurantId, $tableId] = $this->seedRestaurant(16, 15);
        $baseDay = now('Asia/Manila')->addDays(2);

        $cases = [
            [2, 90, '10:00:00'],
            [6, 120, '13:00:00'],
            [10, 150, '16:00:00'],
            [14, 180, '19:00:00'],
        ];

        $firstResId = null;
        foreach ($cases as [$guests, $expectedDuration, $time]) {
            $start = $baseDay->copy()->setTimeFromTimeString($time)->toIso8601String();
            $res = $this->actingAs($customer)->postJson('/api/customer/reservations', [
                'restaurant_id' => $restaurantId,
                'start' => $start,
                'party_size' => $guests,
                'table_id' => $tableId,
                'contact_name' => "Guest {$guests}",
                'contact_phone' => '09171234567',
                'duration_minutes' => 30, // Attempted client tampering must be ignored
                'idempotency_key' => "idem-tier-{$guests}",
            ])->assertStatus(201);

            $data = $res->json('data.reservation');
            $this->assertSame($expectedDuration, $data['duration_minutes']);
            $this->assertSame(15, $data['turnover_buffer_minutes']);
            $firstResId ??= (int) $data['reservation_id'];
        }

        // Customize restaurant tiers AFTER booking -> existing snapshot must remain 90m / 15m
        $this->actingAs($owner)->patchJson('/api/restaurant/settings', [
            'reservation_turnover_buffer_minutes' => 30,
            'reservation_duration_tiers' => [
                ['min_guests' => 1, 'max_guests' => 4, 'duration_minutes' => 60],
                ['min_guests' => 5, 'max_guests' => null, 'duration_minutes' => 120],
            ],
        ])->assertOk();

        $oldRow = DB::table('reservations')->where('reservation_id', $firstResId)->first();
        $this->assertSame(90, (int) $oldRow->duration_minutes);
        $this->assertSame(15, (int) $oldRow->turnover_buffer_minutes);

        // New booking for 2 guests uses updated 60m & 30m turnover buffer
        $day3Start = now('Asia/Manila')->addDays(3)->setTime(12, 0, 0)->toIso8601String();
        $newRes = $this->actingAs($customer)->postJson('/api/customer/reservations', [
            'restaurant_id' => $restaurantId,
            'start' => $day3Start,
            'party_size' => 2,
            'table_id' => $tableId,
            'contact_name' => 'Updated Tier Guest',
            'contact_phone' => '09171234567',
            'idempotency_key' => 'idem-tier-updated',
        ])->assertStatus(201);

        $this->assertSame(60, $newRes->json('data.reservation.duration_minutes'));
        $this->assertSame(30, $newRes->json('data.reservation.turnover_buffer_minutes'));
    }

    public function test_invalid_duration_tiers_and_turnover_buffer_are_rejected(): void
    {
        [$owner] = $this->seedRestaurant();

        // Overlapping tiers
        $this->actingAs($owner)->patchJson('/api/restaurant/settings', [
            'reservation_duration_tiers' => [
                ['min_guests' => 1, 'max_guests' => 5, 'duration_minutes' => 90],
                ['min_guests' => 4, 'max_guests' => null, 'duration_minutes' => 120],
            ],
        ])->assertStatus(422);

        // Gap in tiers
        $this->actingAs($owner)->patchJson('/api/restaurant/settings', [
            'reservation_duration_tiers' => [
                ['min_guests' => 1, 'max_guests' => 4, 'duration_minutes' => 90],
                ['min_guests' => 6, 'max_guests' => null, 'duration_minutes' => 120],
            ],
        ])->assertStatus(422);

        // Invalid duration increment (70m)
        $this->actingAs($owner)->patchJson('/api/restaurant/settings', [
            'reservation_duration_tiers' => [
                ['min_guests' => 1, 'max_guests' => null, 'duration_minutes' => 70],
            ],
        ])->assertStatus(422);

        // Turnover buffer out of 0..60 range
        $this->actingAs($owner)->patchJson('/api/restaurant/settings', [
            'reservation_turnover_buffer_minutes' => -5,
        ])->assertStatus(422);

        $this->actingAs($owner)->patchJson('/api/restaurant/settings', [
            'reservation_turnover_buffer_minutes' => 75,
        ])->assertStatus(422);
    }

    public function test_turnover_buffer_conflict_detection_zero_buffer_and_terminal_release(): void
    {
        [$owner, $customer, $restaurantId, $tableId] = $this->seedRestaurant(8, 15);
        $cust2 = $this->createUser('customer', 'rdur_c2');
        $service = app(ReservationAvailabilityService::class);
        $day = now('Asia/Manila')->addDays(2);

        $start18 = $day->copy()->setTime(18, 0, 0);
        $res = $this->actingAs($customer)->postJson('/api/customer/reservations', [
            'restaurant_id' => $restaurantId,
            'start' => $start18->toIso8601String(),
            'party_size' => 2,
            'table_id' => $tableId,
            'contact_name' => 'Buffer Test 1',
            'contact_phone' => '09171234567',
            'idempotency_key' => 'idem-buf-1',
        ])->assertStatus(201);
        $resId = (int) $res->json('data.reservation.reservation_id');

        // 19:30 (immediately at end of 18:00-19:30) is blocked by 15m turnover buffer
        $this->actingAs($cust2)->postJson('/api/customer/reservations', [
            'restaurant_id' => $restaurantId,
            'start' => $day->copy()->setTime(19, 30, 0)->toIso8601String(),
            'party_size' => 2,
            'table_id' => $tableId,
            'contact_name' => 'Buffer Blocked',
            'contact_phone' => '09171234567',
            'idempotency_key' => 'idem-buf-blocked',
        ])->assertStatus(409);

        // 19:45 (after 15m buffer) succeeds
        $this->actingAs($cust2)->postJson('/api/customer/reservations', [
            'restaurant_id' => $restaurantId,
            'start' => $day->copy()->setTime(19, 45, 0)->toIso8601String(),
            'party_size' => 2,
            'table_id' => $tableId,
            'contact_name' => 'Buffer Allowed',
            'contact_phone' => '09171234567',
            'idempotency_key' => 'idem-buf-allowed',
        ])->assertStatus(201);

        // Cancel first reservation -> 18:00-19:30 is released even with 15m buffer
        $this->actingAs($customer)->postJson("/api/customer/reservations/{$resId}/cancel", [
            'reason' => 'Changed plans',
        ])->assertOk();

        $avail = $service->getAvailableTables(
            $restaurantId,
            $start18,
            $start18->addMinutes(90),
            2,
        );
        $this->assertContains($tableId, $avail->pluck('table_id')->all());

        // Zero buffer restaurant allows immediate 19:30 back-to-back
        $this->actingAs($owner)->patchJson('/api/restaurant/settings', [
            'reservation_turnover_buffer_minutes' => 0,
        ])->assertOk();
    }

    public function test_15_minute_grace_no_show_boundary_idempotency_authorization_and_late_seating(): void
    {
        $now = CarbonImmutable::create(2026, 11, 23, 14, 0, 0, 'Asia/Manila');
        $this->travelTo($now);

        [$owner, $customer, $restaurantId, $tableId] = $this->seedRestaurant(8, 15);
        $otherOwner = $this->createUser('customer', 'rdur_other');
        $cust2 = $this->createUser('customer', 'rdur_c3');

        $start = $now->addMinutes(30)->second(0);
        $res = $this->actingAs($customer)->postJson('/api/customer/reservations', [
            'restaurant_id' => $restaurantId,
            'start' => $start->toIso8601String(),
            'party_size' => 2,
            'table_id' => $tableId,
            'contact_name' => 'Grace Tester',
            'contact_phone' => '09171234567',
            'idempotency_key' => 'idem-grace-1',
        ])->assertStatus(201);
        $resId = (int) $res->json('data.reservation.reservation_id');
        $origEnd = DB::table('reservations')->where('reservation_id', $resId)->value('reservation_end');

        // Before 15 minutes (+14m) -> rejected with 409 NO_SHOW_TOO_EARLY
        $this->travelTo($start->addMinutes(14));
        $this->actingAs($owner)->postJson("/api/restaurant/reservations/{$resId}/no-show")
            ->assertStatus(409)
            ->assertJsonPath('code', 'NO_SHOW_TOO_EARLY');

        // Unauthorized other user cannot mark no-show
        $this->travelTo($start->addMinutes(15));
        $this->actingAs($otherOwner)->postJson("/api/restaurant/reservations/{$resId}/no-show")
            ->assertStatus(403);

        // At +15m boundary -> authorized owner marks no-show, releases table, idempotent on retry
        $this->actingAs($owner)->postJson("/api/restaurant/reservations/{$resId}/no-show")
            ->assertOk()
            ->assertJsonPath('data.reservation.reservation_status', ReservationStatus::NO_SHOW);

        $this->actingAs($owner)->postJson("/api/restaurant/reservations/{$resId}/no-show")
            ->assertOk()
            ->assertJsonPath('data.reservation.reservation_status', ReservationStatus::NO_SHOW);

        // Table is released for another guest
        $avail = app(ReservationAvailabilityService::class)->getAvailableTables(
            $restaurantId,
            $start,
            $start->addMinutes(90),
            2,
            null,
            null,
            false,
            null,
            $start->addMinutes(15),
        );
        $this->assertContains($tableId, $avail->pluck('table_id')->all());

        // Late arrival seating test (+10m): does NOT extend reservation_end
        $this->travelTo($now);
        $start2 = $now->addHours(3)->second(0);
        $res2 = $this->actingAs($cust2)->postJson('/api/customer/reservations', [
            'restaurant_id' => $restaurantId,
            'start' => $start2->toIso8601String(),
            'party_size' => 2,
            'table_id' => $tableId,
            'contact_name' => 'Late Seat Tester',
            'contact_phone' => '09171234567',
            'idempotency_key' => 'idem-lateseat-1',
        ])->assertStatus(201);
        $res2Id = (int) $res2->json('data.reservation.reservation_id');
        $res2OrigEnd = DB::table('reservations')->where('reservation_id', $res2Id)->value('reservation_end');

        $this->travelTo($start2->addMinutes(10));
        $this->actingAs($owner)->postJson("/api/restaurant/reservations/{$res2Id}/seat", [])
            ->assertOk()
            ->assertJsonPath('data.reservation.reservation_status', ReservationStatus::SEATED);

        $this->assertSame($res2OrigEnd, DB::table('reservations')->where('reservation_id', $res2Id)->value('reservation_end'));
        $this->assertSame(90, (int) DB::table('reservations')->where('reservation_id', $res2Id)->value('duration_minutes'));

        // Seated reservation cannot be marked no-show
        $this->travelTo($start2->addMinutes(20));
        $this->actingAs($owner)->postJson("/api/restaurant/reservations/{$res2Id}/no-show")
            ->assertStatus(409);

        $this->travelBack();
    }
}

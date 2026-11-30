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

class ReservationTableCombinationTest extends TestCase
{
    use DatabaseTransactions;

    private function createUser(string $role = 'customer', string $prefix = 'rcomb'): User
    {
        return User::forceCreate([
            'username' => "{$prefix}_".random_int(10000, 99999),
            'first_name' => 'Combo',
            'last_name' => 'Tester',
            'phone_number' => '+639171234567',
            'email' => "{$prefix}_".random_int(10000, 99999).'@example.com',
            'password_hash' => Hash::make('SecretPass123!'),
            'user_role' => $role,
            'account_status' => 'active',
        ]);
    }

    private function seedRestaurantWithTables(): array
    {
        $owner = $this->createUser('customer', 'rcomb_own');
        $customer = $this->createUser('customer', 'rcomb_cust');
        $customer2 = $this->createUser('customer', 'rcomb_cust2');

        $addrId = app(\App\Support\AddressService::class)->createAddress([
            'province' => 'Metro Manila',
            'city' => 'Makati',
            'barangay' => 'Poblacion',
            'street' => '300 Kalayaan Ave',
        ]);

        $restaurantId = (int) DB::table('restaurants')->insertGetId([
            'restaurant_name' => 'Combo Bistro',
            'business_type' => 'restaurant',
            'ownership_structure' => 'sole_proprietorship',
            'contact_phone' => '09172223333',
            'business_email' => 'comb_'.random_int(1000, 9999).'@example.com',
            'address_id' => $addrId,
            'offers_delivery' => 1,
            'offers_pickup' => 1,
            'offers_dine_in' => 1,
            'accepting_orders' => 1,
            'accepts_reservations' => 1,
            'accepting_reservations' => 1,
            'reservation_auto_confirm' => 1,
            'reservation_duration_minutes' => 90,
            'reservation_turnover_buffer_minutes' => 15,
            'reservation_max_party_size' => 12,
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

        $t2 = (int) DB::table('restaurant_tables')->insertGetId([
            'restaurant_id' => $restaurantId,
            'table_name' => 'T2',
            'dining_area' => 'Main Dining',
            'seating_capacity' => 2,
            'min_party_size' => 1,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $t4 = (int) DB::table('restaurant_tables')->insertGetId([
            'restaurant_id' => $restaurantId,
            'table_name' => 'T4',
            'dining_area' => 'Main Dining',
            'seating_capacity' => 4,
            'min_party_size' => 1,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $t6 = (int) DB::table('restaurant_tables')->insertGetId([
            'restaurant_id' => $restaurantId,
            'table_name' => 'T6',
            'dining_area' => 'Main Dining',
            'seating_capacity' => 6,
            'min_party_size' => 1,
            'is_active' => 0, // inactive for validation test
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $t4b = (int) DB::table('restaurant_tables')->insertGetId([
            'restaurant_id' => $restaurantId,
            'table_name' => 'T4-B',
            'dining_area' => 'Main Dining',
            'seating_capacity' => 4,
            'min_party_size' => 1,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$owner, $customer, $customer2, $restaurantId, $t2, $t4, $t4b, $t6];
    }

    public function test_combination_configuration_validation_duplicates_and_cross_restaurant(): void
    {
        [$owner, , , $restaurantId, $t2, $t4, $t4b, $tInactive] = $this->seedRestaurantWithTables();

        // Valid combination T2 + T4 = 6 seats
        $created = $this->actingAs($owner)->postJson('/api/restaurant/table-combinations', [
            'combination_name' => 'Join T2 & T4',
            'table_ids' => [$t2, $t4],
        ])->assertStatus(201);

        $combId = (int) $created->json('data.combination.combination_id');
        $this->assertSame(6, $created->json('data.combination.combined_capacity'));

        // Duplicate exact set rejected -> 422
        $this->actingAs($owner)->postJson('/api/restaurant/table-combinations', [
            'table_ids' => [$t4, $t2],
        ])->assertStatus(422);

        // Single table rejected -> 422
        $this->actingAs($owner)->postJson('/api/restaurant/table-combinations', [
            'table_ids' => [$t2],
        ])->assertStatus(422);

        // Inactive table rejected -> 422
        $this->actingAs($owner)->postJson('/api/restaurant/table-combinations', [
            'table_ids' => [$t2, $tInactive],
        ])->assertStatus(422);

        // Cross-restaurant table rejected -> 422
        $otherRestId = (int) DB::table('restaurants')->insertGetId([
            'restaurant_name' => 'Other Rest',
            'business_type' => 'restaurant',
            'ownership_structure' => 'sole_proprietorship',
            'contact_phone' => '09172223334',
            'business_email' => 'other_'.random_int(1000, 9999).'@example.com',
            'address_id' => DB::table('restaurants')->where('restaurant_id', $restaurantId)->value('address_id'),
            'restaurant_status' => 'active',
            'is_published' => 1,
        ]);
        $foreignTable = (int) DB::table('restaurant_tables')->insertGetId([
            'restaurant_id' => $otherRestId,
            'table_name' => 'F1',
            'seating_capacity' => 4,
            'min_party_size' => 1,
            'is_active' => 1,
        ]);
        $this->actingAs($owner)->postJson('/api/restaurant/table-combinations', [
            'table_ids' => [$t2, $foreignTable],
        ])->assertStatus(422);

        // Update & delete
        $this->actingAs($owner)->patchJson("/api/restaurant/table-combinations/{$combId}", [
            'table_ids' => [$t2, $t4, $t4b],
            'combination_name' => 'Grand 10',
        ])->assertOk()->assertJsonPath('data.combination.combined_capacity', 10);

        $this->actingAs($owner)->deleteJson("/api/restaurant/table-combinations/{$combId}")
            ->assertOk();
    }

    public function test_capacity_based_selection_prefers_smaller_combination_and_blocks_all_member_tables(): void
    {
        [$owner, $customer, $customer2, $restaurantId, $t2, $t4, $t4b] = $this->seedRestaurantWithTables();

        // Create two combinations:
        // Small: T2 + T4 = 6 seats
        // Large: T2 + T4 + T4b = 10 seats
        $this->actingAs($owner)->postJson('/api/restaurant/table-combinations', [
            'combination_name' => 'Join 6',
            'table_ids' => [$t2, $t4],
        ])->assertStatus(201);

        $this->actingAs($owner)->postJson('/api/restaurant/table-combinations', [
            'combination_name' => 'Join 10',
            'table_ids' => [$t2, $t4, $t4b],
        ])->assertStatus(201);

        $start = now('Asia/Manila')->addDays(2)->setTime(18, 0, 0);

        // Availability for 6 guests reports available slots
        $avail = app(ReservationAvailabilityService::class)->getAvailabilityForDate(
            $restaurantId,
            $start->format('Y-m-d'),
            6,
        );
        $this->assertGreaterThan(0, $avail['available_slots']);

        // Book for 6 guests -> prefers smaller compatible combination (T2 + T4 = 6), leaves T4-B free!
        $res = $this->actingAs($customer)->postJson('/api/customer/reservations', [
            'restaurant_id' => $restaurantId,
            'start' => $start->toIso8601String(),
            'party_size' => 6,
            'contact_name' => 'Party of Six',
            'contact_phone' => '09171234567',
            'idempotency_key' => 'idem-comb-6',
        ])->assertStatus(201);

        $data = $res->json('data.reservation');
        $resId = (int) $data['reservation_id'];
        $this->assertNotNull($data['table_combination_id']);
        $this->assertEqualsCanonicalizing([$t2, $t4], $data['table_ids']);
        $this->assertSame('T2 + T4', $data['table']['table_name']);
        $this->assertSame(6, $data['table']['seating_capacity']);

        // Another customer booking 2 guests for same slot CANNOT get T2 (occupied by T2+T4), gets T4-B (4 seats)
        $res2 = $this->actingAs($customer2)->postJson('/api/customer/reservations', [
            'restaurant_id' => $restaurantId,
            'start' => $start->toIso8601String(),
            'party_size' => 2,
            'contact_name' => 'Party of Two',
            'contact_phone' => '09171234568',
            'idempotency_key' => 'idem-comb-2',
        ])->assertStatus(201);
        $this->assertSame([$t4b], $res2->json('data.reservation.table_ids'));

        // Party of 11 exceeds largest configured combination (10) -> 422 NO_FIT
        $this->actingAs($customer)->postJson('/api/customer/reservations', [
            'restaurant_id' => $restaurantId,
            'start' => $start->addDays(1)->toIso8601String(),
            'party_size' => 11,
            'contact_name' => 'Too Big',
            'contact_phone' => '09171234567',
            'idempotency_key' => 'idem-comb-11',
        ])->assertStatus(422);

        // Cancel multi-table reservation -> BOTH T2 and T4 are released
        $this->actingAs($customer)->postJson("/api/customer/reservations/{$resId}/cancel", [
            'reason' => 'Cancel combo',
        ])->assertOk();

        $free = app(ReservationAvailabilityService::class)->getAvailableTables(
            $restaurantId,
            $start,
            $start->addMinutes(120),
            1,
        )->pluck('table_id')->all();
        $this->assertContains($t2, $free);
        $this->assertContains($t4, $free);
    }

    public function test_lifecycle_reassignment_seating_and_no_show_with_multi_table_assignment(): void
    {
        $now = CarbonImmutable::create(2026, 11, 23, 14, 0, 0, 'Asia/Manila');
        $this->travelTo($now);

        [$owner, $customer, $customer2, $restaurantId, $t2, $t4, $t4b] = $this->seedRestaurantWithTables();

        $comb1Res = $this->actingAs($owner)->postJson('/api/restaurant/table-combinations', [
            'combination_name' => 'Join A',
            'table_ids' => [$t2, $t4],
        ])->assertStatus(201);
        $comb1Id = (int) $comb1Res->json('data.combination.combination_id');

        $comb2Res = $this->actingAs($owner)->postJson('/api/restaurant/table-combinations', [
            'combination_name' => 'Join B',
            'table_ids' => [$t4, $t4b],
        ])->assertStatus(201);
        $comb2Id = (int) $comb2Res->json('data.combination.combination_id');

        $start = $now->addMinutes(30)->second(0);
        $res = $this->actingAs($customer)->postJson('/api/customer/reservations', [
            'restaurant_id' => $restaurantId,
            'start' => $start->toIso8601String(),
            'party_size' => 6,
            'contact_name' => 'Lifecycle Combo',
            'contact_phone' => '09171234567',
            'idempotency_key' => 'idem-comb-life',
        ])->assertStatus(201);
        $resId = (int) $res->json('data.reservation.reservation_id');

        // Reassign to Join B (T4 + T4-B)
        $reassigned = $this->actingAs($owner)->patchJson("/api/restaurant/reservations/{$resId}/table", [
            'combination_id' => $comb2Id,
        ])->assertOk();
        $this->assertEqualsCanonicalizing([$t4, $t4b], $reassigned->json('data.reservation.table_ids'));

        // Seat multi-table reservation -> succeeds and preserves reservation_end
        $origEnd = DB::table('reservations')->where('reservation_id', $resId)->value('reservation_end');
        $this->travelTo($start->addMinutes(5));
        $this->actingAs($owner)->postJson("/api/restaurant/reservations/{$resId}/seat", [])
            ->assertOk()
            ->assertJsonPath('data.reservation.reservation_status', ReservationStatus::SEATED);
        $this->assertSame($origEnd, DB::table('reservations')->where('reservation_id', $resId)->value('reservation_end'));
        $this->travelTo($now);

        // Second multi-table booking at another time -> mark no-show after 15m grace -> releases T2 and T4
        $start2 = $now->addHours(4)->second(0);
        $res2 = $this->actingAs($customer2)->postJson('/api/customer/reservations', [
            'restaurant_id' => $restaurantId,
            'start' => $start2->toIso8601String(),
            'party_size' => 6,
            'contact_name' => 'NoShow Combo',
            'contact_phone' => '09171234569',
            'idempotency_key' => 'idem-comb-ns',
        ])->assertStatus(201);
        $res2Id = (int) $res2->json('data.reservation.reservation_id');

        $this->travelTo($start2->addMinutes(16));
        $this->actingAs($owner)->postJson("/api/restaurant/reservations/{$res2Id}/no-show")
            ->assertOk()
            ->assertJsonPath('data.reservation.reservation_status', ReservationStatus::NO_SHOW);

        $freeAfterNs = app(ReservationAvailabilityService::class)->getAvailableTables(
            $restaurantId,
            $start2,
            $start2->addMinutes(120),
            1,
            null,
            null,
            false,
            null,
            $start2->addMinutes(16),
        )->pluck('table_id')->all();
        $this->assertContains($t2, $freeAfterNs);
        $this->assertContains($t4, $freeAfterNs);
        $this->travelBack();
    }
}

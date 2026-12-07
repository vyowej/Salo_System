<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AddressService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OwnerActivityLogsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_owner_activity_logs_are_scoped_and_return_actor_and_change_details(): void
    {
        [$owner, $restaurantId] = $this->createOwnerAndRestaurant();
        [, $otherRestaurantId] = $this->createOwnerAndRestaurant();

        $this->insertAuditLog($owner, $restaurantId, 'owner_profile_updated', 'restaurants', (string) $restaurantId, [
            'restaurant_id' => $restaurantId,
            'restaurant_name' => 'Updated Bistro',
        ], ['restaurant_name' => 'Old Bistro']);
        $this->insertAuditLog($owner, $otherRestaurantId, 'owner_profile_updated', 'restaurants', (string) $otherRestaurantId, [
            'restaurant_id' => $otherRestaurantId,
            'restaurant_name' => 'Other Bistro',
        ]);

        $this->actingAs($owner)
            ->getJson("/api/restaurant/activity-logs?restaurant_id={$restaurantId}&module=business&action=owner_profile_updated")
            ->assertOk()
            ->assertJsonPath('data.restaurant.restaurant_id', $restaurantId)
            ->assertJsonCount(1, 'data.activities')
            ->assertJsonPath('data.activities.0.restaurant_id', $restaurantId)
            ->assertJsonPath('data.activities.0.actor_user_id', $owner->user_id)
            ->assertJsonPath('data.activities.0.actor_name', 'Activity Owner')
            ->assertJsonPath('data.activities.0.actor_position', 'Owner')
            ->assertJsonPath('data.activities.0.new_values.restaurant_name', 'Updated Bistro')
            ->assertJsonPath('data.activities.0.old_values.restaurant_name', 'Old Bistro')
            ->assertJsonPath('data.activities.0.module', 'business');
    }

    public function test_owner_cannot_read_activity_for_another_restaurant(): void
    {
        [$owner] = $this->createOwnerAndRestaurant();
        [, $otherRestaurantId] = $this->createOwnerAndRestaurant();

        $this->actingAs($owner)
            ->getJson("/api/restaurant/activity-logs?restaurant_id={$otherRestaurantId}")
            ->assertForbidden();
    }

    /**
     * @return array{0: User, 1: int}
     */
    private function createOwnerAndRestaurant(): array
    {
        $suffix = bin2hex(random_bytes(5));
        $owner = User::forceCreate([
            'username' => 'activity_'.$suffix,
            'email' => 'activity_'.$suffix.'@salo.local',
            'password_hash' => Hash::make('Password123!'),
            'first_name' => 'Activity',
            'last_name' => 'Owner',
            'user_role' => 'customer',
            'account_status' => 'active',
            'email_verified_at' => now(),
        ]);

        $addressId = app(AddressService::class)->createAddress([
            'province' => 'Metro Manila',
            'city' => 'Quezon City',
            'barangay' => 'Diliman',
            'street' => '123 Test Avenue',
        ]);

        $restaurantId = (int) DB::table('restaurants')->insertGetId([
            'restaurant_name' => 'Activity Bistro '.$suffix,
            'business_type' => 'restaurant',
            'ownership_structure' => 'sole_proprietorship',
            'business_email' => 'activity_bistro_'.$suffix.'@salo.local',
            'address_id' => $addressId,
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

        return [$owner, $restaurantId];
    }

    /**
     * @param  array<string, mixed>  $newValues
     * @param  array<string, mixed>|null  $oldValues
     */
    private function insertAuditLog(
        User $actor,
        int $restaurantId,
        string $action,
        string $entityType,
        string $entityId,
        array $newValues,
        ?array $oldValues = null,
    ): void {
        DB::table('audit_logs')->insert([
            'actor_user_id' => $actor->user_id,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_values' => $oldValues === null ? null : json_encode($oldValues, JSON_THROW_ON_ERROR),
            'new_values' => json_encode($newValues + ['restaurant_id' => $restaurantId], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}

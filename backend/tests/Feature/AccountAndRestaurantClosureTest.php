<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountAndRestaurantClosureTest extends TestCase
{
    use DatabaseTransactions;

    private function createUser(string $role = 'customer', string $password = 'Password123!'): User
    {
        $unique = uniqid($role.'_', true);
        $userId = (int) DB::table('users')->insertGetId([
            'username' => substr($unique, 0, 45),
            'first_name' => ucfirst($role),
            'last_name' => 'Tester',
            'email' => $unique.'@example.com',
            'phone_number' => '09'.random_int(100000000, 999999999),
            'password_hash' => Hash::make($password),
            'user_role' => $role,
            'account_status' => 'active',
        ]);

        return User::findOrFail($userId);
    }

    private function createRestaurantForOwner(User $owner, string $name = 'Nori House'): int
    {
        $suffix = (string) mt_rand(100000, 999999);
        $provinceId = (int) DB::table('provinces')->insertGetId([
            'province_name' => 'Test Province '.$suffix,
        ]);
        $cityId = (int) DB::table('cities')->insertGetId([
            'province_id' => $provinceId,
            'city_name' => 'Test City '.$suffix,
        ]);
        $barangayId = (int) DB::table('barangays')->insertGetId([
            'city_id' => $cityId,
            'barangay_name' => 'Test Brgy '.$suffix,
        ]);
        $addressId = (int) DB::table('addresses')->insertGetId([
            'barangay_id' => $barangayId,
            'street' => '123 Test St',
            'postal_code' => '1000',
        ]);

        $restaurantId = (int) DB::table('restaurants')->insertGetId([
            'restaurant_name' => $name,
            'business_type' => 'restaurant',
            'ownership_structure' => 'sole_proprietorship',
            'business_email' => uniqid('biz_').'@example.com',
            'address_id' => $addressId,
            'restaurant_status' => 'active',
            'is_published' => 1,
            'accepting_orders' => 1,
        ]);

        DB::table('restaurant_owners')->insert([
            'restaurant_id' => $restaurantId,
            'user_id' => $owner->user_id,
        ]);

        return $restaurantId;
    }

    public function test_customer_deactivation_requires_valid_password_and_blocks_active_orders(): void
    {
        $customer = $this->createUser('customer');
        $owner = $this->createUser('customer');
        $restaurantId = $this->createRestaurantForOwner($owner, 'Active Order Grill');

        $checkoutId = (int) DB::table('checkouts')->insertGetId([
            'customer_id' => $customer->user_id,
            'total_amount' => 300.00,
        ]);
        $orderId = (int) DB::table('orders')->insertGetId([
            'checkout_id' => $checkoutId,
            'customer_id' => $customer->user_id,
            'restaurant_id' => $restaurantId,
            'restaurant_name' => 'Active Order Grill',
            'customer_name' => 'Customer Tester',
            'order_reference' => 'ORD-'.uniqid(),
            'order_type' => 'delivery',
            'order_status' => 'preparing',
            'subtotal_amount' => 250.00,
            'delivery_fee' => 50.00,
            'total_amount' => 300.00,
        ]);

        // Wrong password rejected (422)
        $this->actingAs($customer)
            ->postJson('/api/account/deactivate', [
                'current_password' => 'WrongPass999!',
                'reason' => 'Break',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['current_password']);

        // Correct password but active order exists -> blocked (409)
        $this->actingAs($customer)
            ->postJson('/api/account/deactivate', [
                'current_password' => 'Password123!',
                'reason' => 'Break',
            ])
            ->assertStatus(409);

        // Complete order -> deactivation succeeds
        DB::table('orders')->where('order_id', $orderId)->update(['order_status' => 'completed']);

        $this->actingAs($customer)
            ->postJson('/api/account/deactivate', [
                'current_password' => 'Password123!',
                'reason' => 'Done ordering',
            ])
            ->assertOk()
            ->assertJsonPath('data.account_status', 'inactive');
    }

    public function test_owner_can_permanently_close_restaurant_with_safeguards(): void
    {
        $owner = $this->createUser('customer');
        $nonOwner = $this->createUser('customer');
        $customer = $this->createUser('customer');
        $restaurantId = $this->createRestaurantForOwner($owner, 'Sunset Ramen');

        // Non-owner cannot permanently close (403)
        $this->actingAs($nonOwner)
            ->postJson('/api/restaurant/profile/close-permanently', [
                'restaurant_id' => $restaurantId,
                'current_password' => 'Password123!',
                'confirm_restaurant_name' => 'Sunset Ramen',
                'reason' => 'Unauthorized attempt',
            ])
            ->assertStatus(403);

        // Wrong password rejected (422)
        $this->actingAs($owner)
            ->postJson('/api/restaurant/profile/close-permanently', [
                'restaurant_id' => $restaurantId,
                'current_password' => 'WrongPassword!',
                'confirm_restaurant_name' => 'Sunset Ramen',
                'reason' => 'Lease ended',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['current_password']);

        // Wrong confirmation name rejected (422)
        $this->actingAs($owner)
            ->postJson('/api/restaurant/profile/close-permanently', [
                'restaurant_id' => $restaurantId,
                'current_password' => 'Password123!',
                'confirm_restaurant_name' => 'Wrong Name',
                'reason' => 'Lease ended',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['confirm_restaurant_name']);

        // Active order blocks permanent closure (409)
        $checkoutId = (int) DB::table('checkouts')->insertGetId([
            'customer_id' => $customer->user_id,
            'total_amount' => 200.00,
        ]);
        $orderId = (int) DB::table('orders')->insertGetId([
            'checkout_id' => $checkoutId,
            'customer_id' => $customer->user_id,
            'restaurant_id' => $restaurantId,
            'restaurant_name' => 'Sunset Ramen',
            'customer_name' => 'Customer Tester',
            'order_reference' => 'ORD-'.uniqid(),
            'order_type' => 'pickup',
            'order_status' => 'preparing',
            'subtotal_amount' => 200.00,
            'delivery_fee' => 0.00,
            'total_amount' => 200.00,
        ]);

        $this->actingAs($owner)
            ->postJson('/api/restaurant/profile/close-permanently', [
                'restaurant_id' => $restaurantId,
                'current_password' => 'Password123!',
                'confirm_restaurant_name' => 'Sunset Ramen',
                'reason' => 'Lease ended',
            ])
            ->assertStatus(409);

        // Complete order -> permanent closure succeeds (200)
        DB::table('orders')->where('order_id', $orderId)->update(['order_status' => 'completed']);

        $this->actingAs($owner)
            ->postJson('/api/restaurant/profile/close-permanently', [
                'restaurant_id' => $restaurantId,
                'current_password' => 'Password123!',
                'confirm_restaurant_name' => 'Sunset Ramen',
                'reason' => 'Lease ended',
            ])
            ->assertOk()
            ->assertJsonPath('data.restaurant_status', 'inactive')
            ->assertJsonPath('data.is_published', false);

        $row = DB::table('restaurants')->where('restaurant_id', $restaurantId)->first();
        $this->assertSame('inactive', $row->restaurant_status);
        $this->assertSame(0, (int) $row->is_published);
        $this->assertSame(0, (int) $row->accepting_orders);
        $this->assertNotNull($row->permanently_closed_at);
        $this->assertSame('Lease ended', $row->permanent_closure_reason);
        $this->assertSame((int) $owner->user_id, (int) $row->closed_by_user_id);
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RoleDerivationAndAccessTest extends TestCase
{
    use DatabaseTransactions;

    private function createUser(string $userRole = 'customer', string $prefix = 'role'): User
    {
        return User::forceCreate([
            'username' => "{$prefix}_".random_int(100000, 999999),
            'first_name' => ucfirst($prefix),
            'last_name' => 'Tester',
            'email' => "{$prefix}_".random_int(100000, 999999).'@example.com',
            'password_hash' => Hash::make('SecretPass123!'),
            'user_role' => $userRole,
            'account_status' => 'active',
            'email_verified_at' => now(),
        ]);
    }

    private function createRestaurant(User $owner): int
    {
        $addressId = app(\App\Support\AddressService::class)->createAddress([
            'province' => 'Metro Manila',
            'city' => 'Quezon City',
            'barangay' => 'Diliman',
            'street' => '101 Role Ave',
        ]);

        $restaurantId = (int) DB::table('restaurants')->insertGetId([
            'restaurant_name' => 'Role Test Resto '.random_int(100, 999),
            'business_type' => 'restaurant',
            'ownership_structure' => 'sole_proprietorship',
            'contact_phone' => '09171234567',
            'business_email' => $owner->email,
            'address_id' => $addressId,
            'offers_delivery' => 1,
            'offers_pickup' => 1,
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

    public function test_role_check_endpoints_enforce_derived_roles_and_deny_unauthorized_access(): void
    {
        $customer = $this->createUser('customer', 'cust');
        $owner = $this->createUser('customer', 'own');
        $staff = $this->createUser('customer', 'stf');
        $rider = $this->createUser('customer', 'rid');
        $admin = $this->createUser('admin', 'adm');

        $restaurantId = $this->createRestaurant($owner);

        DB::table('restaurant_staff')->insert([
            'restaurant_id' => $restaurantId,
            'user_id' => $staff->user_id,
            'invited_by' => $owner->user_id,
            'staff_position' => 'Order Handler',
            'staff_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cityId = DB::table('cities')->value('city_id');
        DB::table('riders')->insert([
            'user_id' => $rider->user_id,
            'vehicle_type' => 'bicycle',
            'emergency_contact_name' => 'Emergency Contact',
            'emergency_contact_relationship' => 'parent',
            'emergency_contact_phone' => '09170000001',
            'base_city_id' => $cityId,
            'rider_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $matrix = [
            'customer' => [
                'user' => $customer,
                'expectedRoles' => ['customer'],
                'allow' => ['customer'],
                'deny' => ['owner', 'staff', 'rider', 'admin'],
            ],
            'owner' => [
                'user' => $owner,
                'expectedRoles' => ['customer', 'owner'],
                'allow' => ['customer', 'owner'],
                'deny' => ['staff', 'rider', 'admin'],
            ],
            'staff' => [
                'user' => $staff,
                'expectedRoles' => ['customer', 'staff'],
                'allow' => ['customer', 'staff'],
                'deny' => ['owner', 'rider', 'admin'],
            ],
            'rider' => [
                'user' => $rider,
                'expectedRoles' => ['customer', 'rider'],
                'allow' => ['customer', 'rider'],
                'deny' => ['owner', 'staff', 'admin'],
            ],
            'admin' => [
                'user' => $admin,
                'expectedRoles' => ['customer', 'admin'],
                'allow' => ['customer', 'admin'],
                'deny' => ['owner', 'staff', 'rider'],
            ],
        ];

        foreach ($matrix as $label => $case) {
            /** @var User $actor */
            $actor = $case['user'];
            $me = $this->actingAs($actor, 'web')->getJson('/api/auth/me');
            $me->assertOk();
            $this->assertSame($case['expectedRoles'], $me->json('data.user.roles'), "Mismatch for {$label} /api/auth/me roles");

            foreach ($case['allow'] as $allowedRole) {
                $this->actingAs($actor, 'web')
                    ->getJson("/api/test/role-check/{$allowedRole}")
                    ->assertOk();
            }

            foreach ($case['deny'] as $deniedRole) {
                $this->actingAs($actor, 'web')
                    ->getJson("/api/test/role-check/{$deniedRole}")
                    ->assertStatus(403);
            }
        }
    }

    public function test_admin_users_endpoint_returns_derived_roles_and_supports_derived_role_filters(): void
    {
        $owner = $this->createUser('customer', 'flt_own');
        $staff = $this->createUser('customer', 'flt_stf');
        $rider = $this->createUser('customer', 'flt_rid');
        $admin = $this->createUser('admin', 'flt_adm');

        $restaurantId = $this->createRestaurant($owner);

        DB::table('restaurant_staff')->insert([
            'restaurant_id' => $restaurantId,
            'user_id' => $staff->user_id,
            'invited_by' => $owner->user_id,
            'staff_position' => 'Inventory Manager',
            'staff_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cityId = DB::table('cities')->value('city_id');
        DB::table('riders')->insert([
            'user_id' => $rider->user_id,
            'vehicle_type' => 'bicycle',
            'emergency_contact_name' => 'Emergency Contact',
            'emergency_contact_relationship' => 'parent',
            'emergency_contact_phone' => '09170000001',
            'base_city_id' => $cityId,
            'rider_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Non-admin is denied access to /api/admin/users
        $this->actingAs($owner, 'web')->getJson('/api/admin/users')->assertStatus(403);

        // Filter by derived owner role
        $ownerRes = $this->actingAs($admin, 'web')->getJson("/api/admin/users?role=owner&search={$owner->username}");
        $ownerRes->assertOk();
        $ownerItem = collect($ownerRes->json('data.items'))->firstWhere('user_id', $owner->user_id);
        $this->assertNotNull($ownerItem);
        $this->assertSame(['customer', 'owner'], $ownerItem['roles']);
        $this->assertSame(['Customer', 'Restaurant Owner'], $ownerItem['capabilities']);

        // Filter by derived staff role
        $staffRes = $this->actingAs($admin, 'web')->getJson("/api/admin/users?role=staff&search={$staff->username}");
        $staffRes->assertOk();
        $staffItem = collect($staffRes->json('data.items'))->firstWhere('user_id', $staff->user_id);
        $this->assertNotNull($staffItem);
        $this->assertSame(['customer', 'staff'], $staffItem['roles']);
        $this->assertSame(['Customer', 'Restaurant Staff'], $staffItem['capabilities']);

        // Filter by derived rider role
        $riderRes = $this->actingAs($admin, 'web')->getJson("/api/admin/users?role=rider&search={$rider->username}");
        $riderRes->assertOk();
        $riderItem = collect($riderRes->json('data.items'))->firstWhere('user_id', $rider->user_id);
        $this->assertNotNull($riderItem);
        $this->assertSame(['customer', 'rider'], $riderItem['roles']);
        $this->assertSame(['Customer', 'Rider'], $riderItem['capabilities']);
    }
}

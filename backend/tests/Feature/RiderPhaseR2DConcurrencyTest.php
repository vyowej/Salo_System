<?php

namespace Tests\Feature;

use App\Features\Riders\Services\VerificationCodeService;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class RiderPhaseR2DConcurrencyTest extends TestCase
{
    private array $cleanup = [
        'order_ids' => [],
        'checkout_ids' => [],
        'batch_ids' => [],
        'restaurant_ids' => [],
        'address_ids' => [],
        'rider_ids' => [],
        'user_ids' => [],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('salo_test', DB::connection()->getDatabaseName());
    }

    protected function tearDown(): void
    {
        $orderIds = $this->cleanup['order_ids'];
        $checkoutIds = $this->cleanup['checkout_ids'];
        $batchIds = $this->cleanup['batch_ids'];
        $restaurantIds = $this->cleanup['restaurant_ids'];
        $addressIds = $this->cleanup['address_ids'];
        $riderIds = $this->cleanup['rider_ids'];
        $userIds = $this->cleanup['user_ids'];

        if ($orderIds !== []) {
            $batchIds = array_values(array_unique(array_merge(
                $batchIds,
                DB::table('deliveries')->whereIn('order_id', $orderIds)->whereNotNull('batch_id')->pluck('batch_id')->map(fn ($v) => (int) $v)->all()
            )));
            DB::table('customer_incidents')->whereIn('order_id', $orderIds)->delete();
            DB::table('notifications')->where('related_entity_type', 'order')->whereIn('related_entity_id', $orderIds)->delete();
            DB::table('audit_logs')->whereIn('entity_id', array_map('strval', $orderIds))->whereIn('entity_type', ['orders', 'deliveries'])->delete();
            DB::table('payment_allocations')->whereIn('order_id', $orderIds)->delete();
            DB::table('deliveries')->whereIn('order_id', $orderIds)->delete();
            DB::table('orders')->whereIn('order_id', $orderIds)->delete();
        }
        if ($batchIds !== []) {
            DB::table('delivery_batches')->whereIn('batch_id', $batchIds)->delete();
        }
        if ($checkoutIds !== []) {
            DB::table('payments')->whereIn('checkout_id', $checkoutIds)->delete();
            DB::table('checkouts')->whereIn('checkout_id', $checkoutIds)->delete();
        }
        if ($restaurantIds !== []) {
            DB::table('restaurant_owners')->whereIn('restaurant_id', $restaurantIds)->delete();
            DB::table('restaurants')->whereIn('restaurant_id', $restaurantIds)->delete();
        }
        if ($riderIds !== []) {
            foreach ($riderIds as $rid) {
                Cache::forget("rider:online:{$rid}");
            }
            DB::table('riders')->whereIn('rider_id', $riderIds)->delete();
        }
        if ($userIds !== []) {
            DB::table('audit_logs')->whereIn('actor_user_id', $userIds)->delete();
            DB::table('users')->whereIn('user_id', $userIds)->delete();
        }
        if ($addressIds !== []) {
            DB::table('addresses')->whereIn('address_id', $addressIds)->delete();
        }

        parent::tearDown();
    }

    private function createCommittedFixture(string $orderStatus = 'ready', bool $withAcceptedDelivery = false): array
    {
        $suffix = random_int(100000, 999999);
        $provinceId = (int) (DB::table('provinces')->where('province_name', 'Metro Manila')->value('province_id')
            ?? DB::table('provinces')->insertGetId(['province_name' => 'Metro Manila']));
        $cityId = (int) (DB::table('cities')->where('province_id', $provinceId)->where('city_name', 'Quezon City')->value('city_id')
            ?? DB::table('cities')->insertGetId(['province_id' => $provinceId, 'city_name' => 'Quezon City']));

        $makeUser = function (string $role, string $prefix) use ($suffix): User {
            $u = User::forceCreate([
                'username' => "{$prefix}_{$suffix}_".random_int(10, 99),
                'first_name' => ucfirst($prefix),
                'last_name' => 'Conc',
                'phone_number' => '+639171234567',
                'email' => "{$prefix}_{$suffix}_".random_int(10, 99).'@example.com',
                'password_hash' => Hash::make('SecretPass123!'),
                'user_role' => $role,
                'account_status' => 'active',
            ]);
            $this->cleanup['user_ids'][] = (int) $u->user_id;

            return $u;
        };

        $owner = $makeUser('customer', 'cown');
        $customer = $makeUser('customer', 'ccus');
        $admin = $makeUser('admin', 'cadm');
        $riderUser = $makeUser('customer', 'crid');

        $riderId = (int) DB::table('riders')->insertGetId([
            'user_id' => $riderUser->user_id,
            'vehicle_type' => 'motorcycle',
            'vehicle_year' => 2023,
            'plate_number' => 'CON'.random_int(100, 999),
            'vehicle_ownership' => 'personally_owned',
            'emergency_contact_name' => 'Contact',
            'emergency_contact_relationship' => 'sibling',
            'emergency_contact_phone' => '09171112222',
            'base_city_id' => $cityId,
            'rider_status' => 'active',
            'approved_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->cleanup['rider_ids'][] = $riderId;
        Cache::put("rider:online:{$riderId}", true, now()->addMinutes(10));

        $restAddrId = app(\App\Support\AddressService::class)->createAddress([
            'province' => 'Metro Manila',
            'city' => 'Quezon City',
            'barangay' => 'Diliman',
            'street' => '100 Conc Ave',
            'latitude' => 14.6510,
            'longitude' => 121.0500,
        ]);
        $this->cleanup['address_ids'][] = $restAddrId;

        $restaurantId = (int) DB::table('restaurants')->insertGetId([
            'restaurant_name' => "Conc Bistro {$suffix}",
            'business_type' => 'restaurant',
            'ownership_structure' => 'sole_proprietorship',
            'contact_phone' => '09171112222',
            'business_email' => "conc_{$suffix}@example.com",
            'address_id' => $restAddrId,
            'offers_delivery' => 1,
            'offers_pickup' => 1,
            'offers_dine_in' => 1,
            'accepting_orders' => 1,
            'restaurant_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->cleanup['restaurant_ids'][] = $restaurantId;
        DB::table('restaurant_owners')->insert(['restaurant_id' => $restaurantId, 'user_id' => $owner->user_id, 'joined_at' => now()]);

        $checkoutId = (int) DB::table('checkouts')->insertGetId([
            'customer_id' => $customer->user_id,
            'idempotency_key' => "conc-{$suffix}",
            'checkout_status' => 'pending',
            'total_amount' => 299.00,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->cleanup['checkout_ids'][] = $checkoutId;

        $orderId = (int) DB::table('orders')->insertGetId([
            'checkout_id' => $checkoutId,
            'customer_id' => $customer->user_id,
            'restaurant_id' => $restaurantId,
            'restaurant_name' => "Conc Bistro {$suffix}",
            'order_reference' => "SALO-CONC-{$suffix}",
            'order_type' => 'delivery',
            'order_priority' => 'standard',
            'order_status' => $orderStatus,
            'customer_name' => 'Customer Conc',
            'delivery_recipient_name' => 'Customer Conc',
            'delivery_phone' => '+639171234567',
            'delivery_address_text' => '456 Conc St, Diliman, Quezon City',
            'delivery_latitude' => 14.6610,
            'delivery_longitude' => 121.0650,
            'subtotal_amount' => 250.00,
            'delivery_fee' => 49.00,
            'total_amount' => 299.00,
            'placed_at' => now(),
            'ready_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->cleanup['order_ids'][] = $orderId;

        $paymentId = (int) DB::table('payments')->insertGetId([
            'checkout_id' => $checkoutId,
            'customer_id' => $customer->user_id,
            'payment_method' => 'cash',
            'payment_status' => 'pending',
            'amount' => 299.00,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('payment_allocations')->insert([
            'payment_id' => $paymentId,
            'order_id' => $orderId,
            'allocation_type' => 'order_payment',
            'amount' => 299.00,
            'created_at' => now(),
        ]);

        $batchId = null;
        if ($withAcceptedDelivery) {
            $batchId = (int) DB::table('delivery_batches')->insertGetId([
                'rider_id' => $riderId,
                'zone_city_id' => $cityId,
                'batch_status' => 'in_progress',
                'route_version' => 2,
                'current_stop_seq' => 2,
                'accepted_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->cleanup['batch_ids'][] = $batchId;

            DB::table('deliveries')->insert([
                'order_id' => $orderId,
                'batch_id' => $batchId,
                'rider_id' => $riderId,
                'delivery_status' => 'picked_up',
                'pickup_seq' => 1,
                'dropoff_seq' => 2,
                'rider_compensation' => 45.00,
                'assigned_at' => now(),
                'accepted_at' => now(),
                'picked_up_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return compact('orderId', 'admin', 'riderUser', 'riderId', 'paymentId', 'batchId');
    }

    private function runConcurrentWorkers(array $payloadA, array $payloadB): array
    {
        $tmpDir = sys_get_temp_dir();
        $id = uniqid('r2d_conc_', true);
        $readyA = "{$tmpDir}/{$id}_readyA";
        $readyB = "{$tmpDir}/{$id}_readyB";
        $goFile = "{$tmpDir}/{$id}_go";

        $workerPath = base_path('tests/Fixtures/r2d_concurrency_worker.php');
        $env = ['APP_ENV' => 'testing', 'DB_DATABASE' => 'salo_test'];

        $procA = new Process([PHP_BINARY, $workerPath, json_encode(array_merge($payloadA, ['ready_file' => $readyA, 'go_file' => $goFile]))], base_path(), $env);
        $procB = new Process([PHP_BINARY, $workerPath, json_encode(array_merge($payloadB, ['ready_file' => $readyB, 'go_file' => $goFile]))], base_path(), $env);

        $procA->start();
        $procB->start();

        $deadline = microtime(true) + 10.0;
        while ((! file_exists($readyA) || ! file_exists($readyB)) && microtime(true) < $deadline) {
            usleep(5000);
        }
        file_put_contents($goFile, '1');

        $procA->wait();
        $procB->wait();

        @unlink($readyA);
        @unlink($readyB);
        @unlink($goFile);

        $resA = json_decode(trim($procA->getOutput()), true);
        $resB = json_decode(trim($procB->getOutput()), true);

        $this->assertNotNull($resA, 'Worker A output: '.$procA->getOutput().' '.$procA->getErrorOutput());
        $this->assertNotNull($resB, 'Worker B output: '.$procB->getOutput().' '.$procB->getErrorOutput());

        return [$resA, $resB];
    }

    public function test_concurrent_accept_vs_admin_cancel_both_orderings(): void
    {
        // Ordering 1: accept slightly ahead of admin cancel -> cancel discovers new batch & cancels cleanly
        $fx1 = $this->createCommittedFixture('ready', false);
        [$resA1, $resB1] = $this->runConcurrentWorkers(
            ['action' => 'accept', 'order_id' => $fx1['orderId'], 'user_id' => $fx1['riderUser']->user_id, 'delay_ms' => 0],
            ['action' => 'admin_cancel', 'order_id' => $fx1['orderId'], 'user_id' => $fx1['admin']->user_id, 'delay_ms' => 15],
        );
        $this->assertNotSame(500, $resA1['status'], $resA1['error'] ?? '');
        $this->assertNotSame(500, $resB1['status'], $resB1['error'] ?? '');

        $order1 = DB::table('orders')->where('order_id', $fx1['orderId'])->first();
        $this->assertSame('cancelled', $order1->order_status);
        $openDeliveries1 = DB::table('deliveries')->where('order_id', $fx1['orderId'])->whereNotIn('delivery_status', ['delivered', 'failed', 'cancelled'])->count();
        $this->assertSame(0, $openDeliveries1);
        $openBatches1 = DB::table('deliveries as d')->join('delivery_batches as b', 'b.batch_id', '=', 'd.batch_id')->where('d.order_id', $fx1['orderId'])->whereIn('b.batch_status', ['accepted', 'in_progress', 'paused_emergency'])->count();
        $this->assertSame(0, $openBatches1);

        // Ordering 2: admin cancel slightly ahead of accept -> accept sees cancelled order & returns 409
        $fx2 = $this->createCommittedFixture('ready', false);
        [$resA2, $resB2] = $this->runConcurrentWorkers(
            ['action' => 'admin_cancel', 'order_id' => $fx2['orderId'], 'user_id' => $fx2['admin']->user_id, 'delay_ms' => 0],
            ['action' => 'accept', 'order_id' => $fx2['orderId'], 'user_id' => $fx2['riderUser']->user_id, 'delay_ms' => 15],
        );
        $this->assertNotSame(500, $resA2['status'], $resA2['error'] ?? '');
        $this->assertNotSame(500, $resB2['status'], $resB2['error'] ?? '');

        $order2 = DB::table('orders')->where('order_id', $fx2['orderId'])->first();
        $this->assertSame('cancelled', $order2->order_status);
        $this->assertSame(0, DB::table('deliveries')->where('order_id', $fx2['orderId'])->whereNotIn('delivery_status', ['delivered', 'failed', 'cancelled'])->count());
    }

    public function test_concurrent_completion_vs_admin_cancel_prevents_double_terminal_or_cod(): void
    {
        $fx = $this->createCommittedFixture('customer_reached', true);

        [$resDeliver, $resCancel] = $this->runConcurrentWorkers(
            ['action' => 'deliver', 'order_id' => $fx['orderId'], 'user_id' => $fx['riderUser']->user_id, 'expected_route_version' => 2],
            ['action' => 'admin_cancel', 'order_id' => $fx['orderId'], 'user_id' => $fx['admin']->user_id],
        );

        $this->assertNotSame(500, $resDeliver['status'], $resDeliver['error'] ?? '');
        $this->assertNotSame(500, $resCancel['status'], $resCancel['error'] ?? '');
        // Exactly one succeeds (200) and the other gets a controlled 409 conflict
        $statuses = [$resDeliver['status'], $resCancel['status']];
        sort($statuses);
        $this->assertSame([200, 409], $statuses);

        $order = DB::table('orders')->where('order_id', $fx['orderId'])->first();
        $delivery = DB::table('deliveries')->where('order_id', $fx['orderId'])->first();
        $batch = DB::table('delivery_batches')->where('batch_id', $fx['batchId'])->first();
        $payment = DB::table('payments')->where('payment_id', $fx['paymentId'])->first();

        if ($resDeliver['status'] === 200) {
            $this->assertSame('delivered', $order->order_status);
            $this->assertSame('delivered', $delivery->delivery_status);
            $this->assertSame('completed', $batch->batch_status);
            $this->assertSame('paid', $payment->payment_status);
            $this->assertSame('pending', $delivery->cod_remittance_status);
        } else {
            $this->assertSame('cancelled', $order->order_status);
            $this->assertSame('cancelled', $delivery->delivery_status);
            $this->assertSame('cancelled', $batch->batch_status);
            $this->assertNull($delivery->cod_amount_collected);
        }
    }

    public function test_concurrent_failure_vs_admin_cancel_and_unreachable_cancel_race(): void
    {
        // Failure vs Admin Cancel
        $fx1 = $this->createCommittedFixture('arrived', true);
        [$resFail, $resCancel] = $this->runConcurrentWorkers(
            ['action' => 'fail', 'order_id' => $fx1['orderId'], 'user_id' => $fx1['riderUser']->user_id, 'expected_route_version' => 2],
            ['action' => 'admin_cancel', 'order_id' => $fx1['orderId'], 'user_id' => $fx1['admin']->user_id],
        );
        $this->assertNotSame(500, $resFail['status'], $resFail['error'] ?? '');
        $this->assertNotSame(500, $resCancel['status'], $resCancel['error'] ?? '');
        $statuses1 = [$resFail['status'], $resCancel['status']];
        sort($statuses1);
        $this->assertSame([200, 409], $statuses1);

        $batch1 = DB::table('delivery_batches')->where('batch_id', $fx1['batchId'])->first();
        $this->assertSame('cancelled', $batch1->batch_status);
        $this->assertSame('45.00', (string) DB::table('deliveries')->where('order_id', $fx1['orderId'])->value('rider_compensation'));

        // Failure vs SALO Connect Unreachable Cancel
        $fx2 = $this->createCommittedFixture('arrived', true);
        DB::table('orders')->where('order_id', $fx2['orderId'])->update([
            'arrived_at' => now()->subMinutes(10),
            'call_attempts' => (int) config('salo.connect.max_strikes', 3),
        ]);

        [$resFail2, $resUnreach] = $this->runConcurrentWorkers(
            ['action' => 'fail', 'order_id' => $fx2['orderId'], 'user_id' => $fx2['riderUser']->user_id, 'expected_route_version' => 2],
            ['action' => 'unreachable_cancel', 'order_id' => $fx2['orderId']],
        );
        $this->assertNotSame(500, $resFail2['status'], $resFail2['error'] ?? '');
        $this->assertNotSame(500, $resUnreach['status'], $resUnreach['error'] ?? '');

        $batch2 = DB::table('delivery_batches')->where('batch_id', $fx2['batchId'])->first();
        $this->assertSame('cancelled', $batch2->batch_status);
        $this->assertSame(1, DB::table('deliveries')->where('order_id', $fx2['orderId'])->count());
    }
}

<?php

namespace Tests\Feature;

use App\Features\Reviews\Services\PlatformSettingsService;
use App\Features\Riders\Services\DispatchOfferService;
use App\Features\Riders\Services\RiderService;
use App\Features\Riders\Services\VerificationCodeService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class RiderPhaseR3Batch4EConcurrencyClosureTest extends TestCase
{
    private array $cleanup = [
        'order_items_order_ids' => [],
        'delivery_ids' => [],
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
        $this->assertSame('salo_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::table('platform_settings')->whereIn('setting_key', [
            'dispatch.auto_batch_enabled',
            'dispatch.enforce_rider_schedule',
        ])->delete();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        DB::table('platform_settings')->whereIn('setting_key', [
            'dispatch.auto_batch_enabled',
            'dispatch.enforce_rider_schedule',
        ])->delete();

        if ($this->cleanup['order_items_order_ids'] !== []) {
            DB::table('order_items')->whereIn('order_id', $this->cleanup['order_items_order_ids'])->delete();
        }
        if ($this->cleanup['delivery_ids'] !== []) {
            DB::table('deliveries')->whereIn('delivery_id', $this->cleanup['delivery_ids'])->delete();
        }
        if ($this->cleanup['order_ids'] !== []) {
            DB::table('payment_allocations')->whereIn('order_id', $this->cleanup['order_ids'])->delete();
            DB::table('deliveries')->whereIn('order_id', $this->cleanup['order_ids'])->delete();
            DB::table('orders')->whereIn('order_id', $this->cleanup['order_ids'])->delete();
        }
        if ($this->cleanup['batch_ids'] !== []) {
            DB::table('notifications')->where('related_entity_type', 'delivery_batches')->whereIn('related_entity_id', $this->cleanup['batch_ids'])->delete();
            DB::table('audit_logs')->where('entity_type', 'delivery_batches')->whereIn('entity_id', array_map('strval', $this->cleanup['batch_ids']))->delete();
            DB::table('batch_offer_attempts')->whereIn('batch_id', $this->cleanup['batch_ids'])->delete();
            DB::table('delivery_batches')->whereIn('batch_id', $this->cleanup['batch_ids'])->delete();
        }
        if ($this->cleanup['checkout_ids'] !== []) {
            DB::table('payments')->whereIn('checkout_id', $this->cleanup['checkout_ids'])->delete();
            DB::table('checkouts')->whereIn('checkout_id', $this->cleanup['checkout_ids'])->delete();
        }
        if ($this->cleanup['restaurant_ids'] !== []) {
            DB::table('restaurant_owners')->whereIn('restaurant_id', $this->cleanup['restaurant_ids'])->delete();
            DB::table('restaurants')->whereIn('restaurant_id', $this->cleanup['restaurant_ids'])->delete();
        }
        if ($this->cleanup['rider_ids'] !== []) {
            foreach ($this->cleanup['rider_ids'] as $rid) {
                Cache::forget("rider:online:{$rid}");
            }
            $riderBatches = DB::table('delivery_batches')->whereIn('rider_id', $this->cleanup['rider_ids'])->pluck('batch_id')->all();
            if ($riderBatches !== []) {
                DB::table('batch_offer_attempts')->whereIn('batch_id', $riderBatches)->delete();
                DB::table('deliveries')->whereIn('batch_id', $riderBatches)->delete();
                DB::table('delivery_batches')->whereIn('batch_id', $riderBatches)->delete();
            }
            DB::table('rider_locations')->whereIn('rider_id', $this->cleanup['rider_ids'])->delete();
            DB::table('riders')->whereIn('rider_id', $this->cleanup['rider_ids'])->delete();
        }
        if ($this->cleanup['user_ids'] !== []) {
            DB::table('notifications')->whereIn('user_id', $this->cleanup['user_ids'])->delete();
            DB::table('audit_logs')->whereIn('actor_user_id', $this->cleanup['user_ids'])->delete();
            DB::table('users')->whereIn('user_id', $this->cleanup['user_ids'])->delete();
        }
        if ($this->cleanup['address_ids'] !== []) {
            DB::table('addresses')->whereIn('address_id', $this->cleanup['address_ids'])->delete();
        }

        parent::tearDown();
    }

    public function test_scenario_a_two_connection_accept_vs_offer_expiry(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');
        $admin = $this->createUser('admin');
        app(PlatformSettingsService::class)->updateRiderOperationsSettings($admin, ['auto_batch_enabled' => true], 'Batch 4E Scenario A');

        $riderUser = $this->createUser('customer');
        $riderId = $this->createOnlineRiderWithGps($riderUser, $cityId, 8.4800, 124.6350, $now, true);
        $owner = $this->createUser('customer');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $cust = $this->createUser('customer');
        $addr = $this->createAddress($barangayId, 8.4840, 124.6390);
        $orderId = $this->createReadyOrder($cust->user_id, $rest, $addr, $now->subMinutes(4));

        $dispatched = app(DispatchOfferService::class)->dispatchPendingBatches($cityId, $now);
        $this->assertSame(1, $dispatched['offered']);
        $batchId = (int) DB::table('delivery_batches')->where('zone_city_id', $cityId)->orderByDesc('batch_id')->value('batch_id');
        $this->cleanup['batch_ids'][] = $batchId;

        $codeA = <<<'PHP'
$user = \App\Models\User::findOrFail((int) $argv[3]);
$batchId = (int) $argv[4];
$nowIso = $argv[5];
$acq = $argv[1];
$rel = $argv[2];
$held = false;
\Illuminate\Support\Facades\DB::listen(function ($q) use (&$held, $acq, $rel, $cid): void {
    $s = strtolower($q->sql);
    if (! $held && str_contains($s, 'delivery_batches') && str_contains($s, 'for update')) {
        $held = true;
        file_put_contents($acq, json_encode(['mysql_thread_id' => $cid]));
        $dl = microtime(true) + 20.0;
        while (! file_exists($rel)) {
            if (microtime(true) > $dl) { throw new \RuntimeException('Timeout waiting for release'); }
            usleep(20000);
        }
    }
});
$res = app(\App\Features\Riders\Services\DispatchOfferService::class)->acceptBatch(
    $user,
    $batchId,
    \Illuminate\Http\Request::create("/api/rider/batches/{$batchId}/accept", 'POST'),
    \Carbon\CarbonImmutable::parse($nowIso, 'Asia/Manila')
);
echo 'WIN_ACCEPT:' . ($res['batch_id'] ?? '') . "\n";
PHP;

        $codeB = <<<'PHP'
$expireIso = $argv[2];
file_put_contents($argv[1], json_encode(['mysql_thread_id' => $cid]));
$expired = app(\App\Features\Riders\Services\DispatchOfferService::class)
    ->expireOverdueOffers(null, \Carbon\CarbonImmutable::parse($expireIso, 'Asia/Manila'));
echo 'EXPIRED_COUNT:' . $expired . "\n";
PHP;

        [$outA, $outB] = $this->runTwoConnectionLockRace(
            $codeA,
            [(string) $riderUser->user_id, (string) $batchId, $now->toIso8601String()],
            $codeB,
            [$now->addSeconds(60)->toIso8601String()]
        );

        $this->assertStringStartsWith('WIN_ACCEPT:', trim($outA));
        $this->assertSame('EXPIRED_COUNT:0', trim($outB));

        $batch = DB::table('delivery_batches')->where('batch_id', $batchId)->first();
        $this->assertSame('accepted', $batch->batch_status);
        $this->assertSame('assigned', $batch->dispatch_state);
        $this->assertSame($riderId, (int) $batch->rider_id);
        $this->assertSame(1, DB::table('delivery_batches')->where('active_rider_key', $riderId)->count());
        $this->assertSame('accepted', DB::table('deliveries')->where('order_id', $orderId)->value('delivery_status'));
        $this->assertSame('accepted', DB::table('batch_offer_attempts')->where('batch_id', $batchId)->value('attempt_status'));
        $this->assertSame(0, DB::table('batch_offer_attempts')->where('batch_id', $batchId)->where('attempt_status', 'offered')->count());
    }

    public function test_scenario_b_two_connection_admin_cancel_vs_pickup_verification(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');
        $admin = $this->createUser('admin');
        $riderUser = $this->createUser('customer');
        $riderId = $this->createOnlineRiderWithGps($riderUser, $cityId, 8.4800, 124.6350, $now);

        $owner = $this->createUser('customer');
        $rest1 = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $rest2 = $this->createRestaurant($owner->user_id, $barangayId, 8.4820, 124.6370);
        $cust1 = $this->createUser('customer');
        $cust2 = $this->createUser('customer');
        $addr1 = $this->createAddress($barangayId, 8.4840, 124.6390);
        $addr2 = $this->createAddress($barangayId, 8.4860, 124.6410);

        $order1 = $this->createReadyOrder($cust1->user_id, $rest1, $addr1, $now->subMinutes(5));
        $order2 = $this->createReadyOrder($cust2->user_id, $rest2, $addr2, $now->subMinutes(4));

        $batchId = $this->createAcceptedBatch($cityId, $riderId, [
            ['order_id' => $order1, 'pickup_seq' => 1, 'dropoff_seq' => 3],
            ['order_id' => $order2, 'pickup_seq' => 2, 'dropoff_seq' => 4],
        ]);
        DB::table('deliveries')->where('order_id', $order1)->update(['pickup_arrived_at' => $now->subMinute()->toDateTimeString()]);
        $pickupCode1 = app(VerificationCodeService::class)->derivePickupCode($order1);

        $codeA = <<<'PHP'
$user = \App\Models\User::findOrFail((int) $argv[3]);
$orderId = (int) $argv[4];
$pickupCode = $argv[5];
$acq = $argv[1];
$rel = $argv[2];
$held = false;
\Illuminate\Support\Facades\DB::listen(function ($q) use (&$held, $acq, $rel, $cid): void {
    $s = strtolower($q->sql);
    if (! $held && str_contains($s, 'delivery_batches') && str_contains($s, 'for update')) {
        $held = true;
        file_put_contents($acq, json_encode(['mysql_thread_id' => $cid]));
        $dl = microtime(true) + 20.0;
        while (! file_exists($rel)) {
            if (microtime(true) > $dl) { throw new \RuntimeException('Timeout waiting for release'); }
            usleep(20000);
        }
    }
});
app(\App\Features\Riders\Services\RouteExecutionService::class)->verifyPickup(
    $user,
    1,
    ['order_id' => $orderId, 'pickup_code' => $pickupCode, 'expected_route_version' => 1],
    \Illuminate\Http\Request::create('/api/rider/route/stops/1/pickup', 'POST')
);
echo "PICKED_UP\n";
PHP;

        $codeB = <<<'PHP'
$admin = \App\Models\User::findOrFail((int) $argv[2]);
$orderId = (int) $argv[3];
file_put_contents($argv[1], json_encode(['mysql_thread_id' => $cid]));
app(\App\Features\Admin\Services\AdminOrderService::class)->cancelOrder(
    $orderId,
    'Scenario B cancel vs pickup',
    '4e-scen-b-' . $orderId,
    $admin,
    \Illuminate\Http\Request::create("/api/admin/orders/{$orderId}/cancel", 'POST')
);
echo "CANCELLED\n";
PHP;

        [$outA, $outB] = $this->runTwoConnectionLockRace(
            $codeA,
            [(string) $riderUser->user_id, (string) $order1, $pickupCode1],
            $codeB,
            [(string) $admin->user_id, (string) $order1]
        );

        $this->assertSame('PICKED_UP', trim($outA));
        $this->assertSame('CANCELLED', trim($outB));

        $this->assertSame('cancelled', DB::table('orders')->where('order_id', $order1)->value('order_status'));
        $this->assertSame('cancelled', DB::table('deliveries')->where('order_id', $order1)->value('delivery_status'));
        $this->assertSame('accepted', DB::table('deliveries')->where('order_id', $order2)->value('delivery_status'));
        $batch = DB::table('delivery_batches')->where('batch_id', $batchId)->first();
        $this->assertSame('in_progress', $batch->batch_status);
        $this->assertSame('assigned', $batch->dispatch_state);
        $this->assertSame(2, (int) $batch->current_stop_seq);
        $this->assertSame(3, (int) $batch->route_version);
    }

    public function test_scenario_c_two_connection_delayed_unbatch_vs_admin_cancel(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');
        $admin = $this->createUser('admin');
        $riderUser = $this->createUser('customer');
        $riderId = $this->createOnlineRiderWithGps($riderUser, $cityId, 8.4800, 124.6350, $now);

        $owner = $this->createUser('customer');
        $rest1 = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $rest2 = $this->createRestaurant($owner->user_id, $barangayId, 8.4820, 124.6370);
        $rest3 = $this->createRestaurant($owner->user_id, $barangayId, 8.4830, 124.6380);
        $cust1 = $this->createUser('customer');
        $cust2 = $this->createUser('customer');
        $cust3 = $this->createUser('customer');
        $addr1 = $this->createAddress($barangayId, 8.4840, 124.6390);
        $addr2 = $this->createAddress($barangayId, 8.4860, 124.6410);
        $addr3 = $this->createAddress($barangayId, 8.4880, 124.6430);

        $order1 = $this->createReadyOrder($cust1->user_id, $rest1, $addr1, $now->subMinutes(20));
        $order2 = $this->createReadyOrder($cust2->user_id, $rest2, $addr2, $now->subMinutes(18));
        $order3 = $this->createReadyOrder($cust3->user_id, $rest3, $addr3, $now->subMinutes(16));

        $batchId = $this->createAcceptedBatch($cityId, $riderId, [
            ['order_id' => $order1, 'pickup_seq' => 1, 'dropoff_seq' => 4],
            ['order_id' => $order2, 'pickup_seq' => 2, 'dropoff_seq' => 5],
            ['order_id' => $order3, 'pickup_seq' => 3, 'dropoff_seq' => 6],
        ]);
        // Mark order1 as already picked_up; order2 arrived 15 mins ago and is current_stop_seq = 2
        DB::table('deliveries')->where('order_id', $order1)->update([
            'delivery_status' => 'picked_up',
            'pickup_arrived_at' => $now->subMinutes(17)->toDateTimeString(),
            'picked_up_at' => $now->subMinutes(16)->toDateTimeString(),
        ]);
        DB::table('orders')->where('order_id', $order1)->update(['order_status' => 'out_for_delivery']);
        DB::table('deliveries')->where('order_id', $order2)->update(['pickup_arrived_at' => $now->subMinutes(15)->toDateTimeString()]);
        DB::table('delivery_batches')->where('batch_id', $batchId)->update([
            'batch_status' => 'in_progress',
            'current_stop_seq' => 2,
            'route_version' => 2,
        ]);

        $codeA = <<<'PHP'
$user = \App\Models\User::findOrFail((int) $argv[3]);
$orderId = (int) $argv[4];
$acq = $argv[1];
$rel = $argv[2];
$held = false;
\Illuminate\Support\Facades\DB::listen(function ($q) use (&$held, $acq, $rel, $cid): void {
    $s = strtolower($q->sql);
    if (! $held && str_contains($s, 'delivery_batches') && str_contains($s, 'for update')) {
        $held = true;
        file_put_contents($acq, json_encode(['mysql_thread_id' => $cid]));
        $dl = microtime(true) + 20.0;
        while (! file_exists($rel)) {
            if (microtime(true) > $dl) { throw new \RuntimeException('Timeout waiting for release'); }
            usleep(20000);
        }
    }
});
app(\App\Features\Riders\Services\RouteExecutionService::class)->unbatchDelayedOrder(
    $user,
    2,
    ['order_id' => $orderId, 'expected_route_version' => 2, 'notes' => '4E unbatch'],
    \Illuminate\Http\Request::create('/api/rider/route/stops/2/unbatch-delayed', 'POST')
);
echo "UNBATCHED\n";
PHP;

        $codeB = <<<'PHP'
$admin = \App\Models\User::findOrFail((int) $argv[2]);
$orderId = (int) $argv[3];
file_put_contents($argv[1], json_encode(['mysql_thread_id' => $cid]));
app(\App\Features\Admin\Services\AdminOrderService::class)->cancelOrder(
    $orderId,
    'Scenario C cancel vs unbatch',
    '4e-scen-c-' . $orderId,
    $admin,
    \Illuminate\Http\Request::create("/api/admin/orders/{$orderId}/cancel", 'POST')
);
echo "CANCELLED\n";
PHP;

        [$outA, $outB] = $this->runTwoConnectionLockRace(
            $codeA,
            [(string) $riderUser->user_id, (string) $order2],
            $codeB,
            [(string) $admin->user_id, (string) $order2]
        );

        $this->assertSame('UNBATCHED', trim($outA));
        $this->assertSame('CANCELLED', trim($outB));

        // Picked-up sibling order1 and pending order3 remain untouched on batch; order2 is cancelled & detached
        $this->assertSame('picked_up', DB::table('deliveries')->where('order_id', $order1)->value('delivery_status'));
        $this->assertSame($batchId, (int) DB::table('deliveries')->where('order_id', $order1)->value('batch_id'));
        $this->assertSame('accepted', DB::table('deliveries')->where('order_id', $order3)->value('delivery_status'));
        $this->assertSame('cancelled', DB::table('orders')->where('order_id', $order2)->value('order_status'));
        $this->assertSame('cancelled', DB::table('deliveries')->where('order_id', $order2)->value('delivery_status'));
        $this->assertNull(DB::table('deliveries')->where('order_id', $order2)->value('batch_id'));

        $batch = DB::table('delivery_batches')->where('batch_id', $batchId)->first();
        $this->assertSame('in_progress', $batch->batch_status);
        $this->assertSame(3, (int) $batch->current_stop_seq);
        $this->assertSame(3, (int) $batch->route_version);
    }

    public function test_scenario_d_two_connection_simultaneous_stop_actions_same_route_version(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');
        $riderUser = $this->createUser('customer');
        $riderId = $this->createOnlineRiderWithGps($riderUser, $cityId, 8.4800, 124.6350, $now);

        $owner = $this->createUser('customer');
        $rest1 = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $rest2 = $this->createRestaurant($owner->user_id, $barangayId, 8.4820, 124.6370);
        $cust1 = $this->createUser('customer');
        $cust2 = $this->createUser('customer');
        $addr1 = $this->createAddress($barangayId, 8.4840, 124.6390);
        $addr2 = $this->createAddress($barangayId, 8.4860, 124.6410);

        $order1 = $this->createReadyOrder($cust1->user_id, $rest1, $addr1, $now->subMinutes(5));
        $order2 = $this->createReadyOrder($cust2->user_id, $rest2, $addr2, $now->subMinutes(4));

        $batchId = $this->createAcceptedBatch($cityId, $riderId, [
            ['order_id' => $order1, 'pickup_seq' => 1, 'dropoff_seq' => 3],
            ['order_id' => $order2, 'pickup_seq' => 2, 'dropoff_seq' => 4],
        ]);
        DB::table('deliveries')->where('order_id', $order1)->update(['pickup_arrived_at' => $now->subMinute()->toDateTimeString()]);
        $pickupCode1 = app(VerificationCodeService::class)->derivePickupCode($order1);

        $codeA = <<<'PHP'
$user = \App\Models\User::findOrFail((int) $argv[3]);
$orderId = (int) $argv[4];
$pickupCode = $argv[5];
$acq = $argv[1];
$rel = $argv[2];
$held = false;
\Illuminate\Support\Facades\DB::listen(function ($q) use (&$held, $acq, $rel, $cid): void {
    $s = strtolower($q->sql);
    if (! $held && str_contains($s, 'delivery_batches') && str_contains($s, 'for update')) {
        $held = true;
        file_put_contents($acq, json_encode(['mysql_thread_id' => $cid]));
        $dl = microtime(true) + 20.0;
        while (! file_exists($rel)) {
            if (microtime(true) > $dl) { throw new \RuntimeException('Timeout waiting for release'); }
            usleep(20000);
        }
    }
});
app(\App\Features\Riders\Services\RouteExecutionService::class)->verifyPickup(
    $user,
    1,
    ['order_id' => $orderId, 'pickup_code' => $pickupCode, 'expected_route_version' => 1],
    \Illuminate\Http\Request::create('/api/rider/route/stops/1/pickup', 'POST')
);
echo "PICKUP_WIN\n";
PHP;

        $codeB = <<<'PHP'
$user = \App\Models\User::findOrFail((int) $argv[2]);
$orderId = (int) $argv[3];
$pickupCode = $argv[4];
file_put_contents($argv[1], json_encode(['mysql_thread_id' => $cid]));
try {
    app(\App\Features\Riders\Services\RouteExecutionService::class)->verifyPickup(
        $user,
        1,
        ['order_id' => $orderId, 'pickup_code' => $pickupCode, 'expected_route_version' => 1],
        \Illuminate\Http\Request::create('/api/rider/route/stops/1/pickup', 'POST')
    );
    echo "PICKUP_DUP\n";
} catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
    $resp = $e->getResponse();
    $payload = json_decode((string) $resp->getContent(), true);
    echo 'REJECTED:' . $resp->getStatusCode() . ':' . ($payload['code'] ?? 'UNKNOWN') . "\n";
}
PHP;

        [$outA, $outB] = $this->runTwoConnectionLockRace(
            $codeA,
            [(string) $riderUser->user_id, (string) $order1, $pickupCode1],
            $codeB,
            [(string) $riderUser->user_id, (string) $order1, $pickupCode1]
        );

        $this->assertSame('PICKUP_WIN', trim($outA));
        $this->assertSame('REJECTED:409:ROUTE_VERSION_CHANGED', trim($outB));

        $batch = DB::table('delivery_batches')->where('batch_id', $batchId)->first();
        $this->assertSame(2, (int) $batch->current_stop_seq);
        $this->assertSame(2, (int) $batch->route_version);
        $this->assertSame('picked_up', DB::table('deliveries')->where('order_id', $order1)->value('delivery_status'));
    }

    public function test_scenario_e_two_connection_concurrent_cancellations_same_batch(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');
        $admin = $this->createUser('admin');
        $riderUser = $this->createUser('customer');
        $riderId = $this->createOnlineRiderWithGps($riderUser, $cityId, 8.4800, 124.6350, $now);

        $owner = $this->createUser('customer');
        $rest1 = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $rest2 = $this->createRestaurant($owner->user_id, $barangayId, 8.4820, 124.6370);
        $cust1 = $this->createUser('customer');
        $cust2 = $this->createUser('customer');
        $addr1 = $this->createAddress($barangayId, 8.4840, 124.6390);
        $addr2 = $this->createAddress($barangayId, 8.4860, 124.6410);

        $order1 = $this->createReadyOrder($cust1->user_id, $rest1, $addr1, $now->subMinutes(5));
        $order2 = $this->createReadyOrder($cust2->user_id, $rest2, $addr2, $now->subMinutes(4));

        $batchId = $this->createAcceptedBatch($cityId, $riderId, [
            ['order_id' => $order1, 'pickup_seq' => 1, 'dropoff_seq' => 3],
            ['order_id' => $order2, 'pickup_seq' => 2, 'dropoff_seq' => 4],
        ]);

        $codeA = <<<'PHP'
$admin = \App\Models\User::findOrFail((int) $argv[3]);
$orderId = (int) $argv[4];
$acq = $argv[1];
$rel = $argv[2];
$held = false;
\Illuminate\Support\Facades\DB::listen(function ($q) use (&$held, $acq, $rel, $cid): void {
    $s = strtolower($q->sql);
    if (! $held && str_contains($s, 'delivery_batches') && str_contains($s, 'for update')) {
        $held = true;
        file_put_contents($acq, json_encode(['mysql_thread_id' => $cid]));
        $dl = microtime(true) + 20.0;
        while (! file_exists($rel)) {
            if (microtime(true) > $dl) { throw new \RuntimeException('Timeout waiting for release'); }
            usleep(20000);
        }
    }
});
app(\App\Features\Admin\Services\AdminOrderService::class)->cancelOrder(
    $orderId,
    'Scenario E cancel order1',
    '4e-scen-e1-' . $orderId,
    $admin,
    \Illuminate\Http\Request::create("/api/admin/orders/{$orderId}/cancel", 'POST')
);
echo "CANCEL1\n";
PHP;

        $codeB = <<<'PHP'
$admin = \App\Models\User::findOrFail((int) $argv[2]);
$orderId = (int) $argv[3];
file_put_contents($argv[1], json_encode(['mysql_thread_id' => $cid]));
app(\App\Features\Admin\Services\AdminOrderService::class)->cancelOrder(
    $orderId,
    'Scenario E cancel order2',
    '4e-scen-e2-' . $orderId,
    $admin,
    \Illuminate\Http\Request::create("/api/admin/orders/{$orderId}/cancel", 'POST')
);
echo "CANCEL2\n";
PHP;

        [$outA, $outB] = $this->runTwoConnectionLockRace(
            $codeA,
            [(string) $admin->user_id, (string) $order1],
            $codeB,
            [(string) $admin->user_id, (string) $order2]
        );

        $this->assertSame('CANCEL1', trim($outA));
        $this->assertSame('CANCEL2', trim($outB));

        $this->assertSame('cancelled', DB::table('orders')->where('order_id', $order1)->value('order_status'));
        $this->assertSame('cancelled', DB::table('orders')->where('order_id', $order2)->value('order_status'));
        $this->assertSame('cancelled', DB::table('deliveries')->where('order_id', $order1)->value('delivery_status'));
        $this->assertSame('cancelled', DB::table('deliveries')->where('order_id', $order2)->value('delivery_status'));

        $batch = DB::table('delivery_batches')->where('batch_id', $batchId)->first();
        $this->assertSame('cancelled', $batch->batch_status);
        $this->assertSame('closed', $batch->dispatch_state);
        $this->assertNull($batch->active_rider_key);
        $this->assertSame(0, DB::table('delivery_batches')->where('active_rider_key', $riderId)->count());
    }

    /**
     * Spawn two independent PHP subprocesses / MariaDB connections, prove Connection B enters
     * InnoDB LOCK WAIT behind Connection A's lock, release A, and return [stdoutA, stdoutB].
     *
     * @param  list<string>  $argsA
     * @param  list<string>  $argsB
     * @return array{string, string}
     */
    private function runTwoConnectionLockRace(string $bodyA, array $argsA, string $bodyB, array $argsB): array
    {
        $uid = uniqid('r3b4e_', true);
        $acqFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.$uid.'_acq.json';
        $relFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.$uid.'_rel.flag';
        $bStartFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.$uid.'_bstart.json';
        $scriptA = sys_get_temp_dir().DIRECTORY_SEPARATOR.$uid.'_a.php';
        $scriptB = sys_get_temp_dir().DIRECTORY_SEPARATOR.$uid.'_b.php';

        $bootstrap = <<<'PHP'
require getcwd() . '/vendor/autoload.php';
putenv('APP_ENV=testing');
putenv('DB_DATABASE=salo_test');
putenv('CACHE_STORE=file');
$app = require getcwd() . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['cache.default' => 'file']);
$dbName = \Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS db')->db;
if ($dbName !== 'salo_test') {
    fwrite(STDERR, 'Wrong DB: ' . $dbName);
    exit(2);
}
$cid = (int) \Illuminate\Support\Facades\DB::selectOne('SELECT CONNECTION_ID() AS cid')->cid;
PHP;

        file_put_contents($scriptA, "<?php\n".$bootstrap."\n".$bodyA."\n");
        file_put_contents($scriptB, "<?php\n".$bootstrap."\n".$bodyB."\n");

        $env = ['APP_ENV' => 'testing', 'DB_DATABASE' => 'salo_test', 'CACHE_STORE' => 'file'];
        $procA = new Process(array_merge([PHP_BINARY, $scriptA, $acqFile, $relFile], $argsA), base_path(), $env);
        $procB = new Process(array_merge([PHP_BINARY, $scriptB, $bStartFile], $argsB), base_path(), $env);

        try {
            $t0 = microtime(true);
            $procA->start();
            $dlA = microtime(true) + 10.0;
            while (! file_exists($acqFile) && $procA->isRunning() && microtime(true) < $dlA) {
                usleep(20000);
            }
            $tA = microtime(true);
            $this->assertFileExists(
                $acqFile,
                'Connection A did not acquire lock in time. stderr='.$procA->getErrorOutput().' stdout='.$procA->getOutput()
            );
            $threadA = (int) (json_decode((string) file_get_contents($acqFile), true)['mysql_thread_id'] ?? 0);
            $parentCid = (int) DB::selectOne('SELECT CONNECTION_ID() AS cid')->cid;
            $this->assertNotSame($parentCid, $threadA);

            $procB->start();
            $dlB = microtime(true) + 10.0;
            while (! file_exists($bStartFile) && $procB->isRunning() && microtime(true) < $dlB) {
                usleep(20000);
            }
            $tB = microtime(true);
            $this->assertFileExists(
                $bStartFile,
                'Connection B did not start in time. stderr='.$procB->getErrorOutput().' stdout='.$procB->getOutput()
            );
            $threadB = (int) (json_decode((string) file_get_contents($bStartFile), true)['mysql_thread_id'] ?? 0);
            $this->assertNotSame($threadA, $threadB);

            $sawLockWait = false;
            $wDl = microtime(true) + 12.0;
            while (microtime(true) < $wDl) {
                if (! $procB->isRunning()) {
                    break;
                }
                $trx = DB::selectOne(
                    'SELECT trx_state FROM INFORMATION_SCHEMA.INNODB_TRX WHERE trx_mysql_thread_id = ?',
                    [$threadB]
                );
                if ($trx && $trx->trx_state === 'LOCK WAIT') {
                    $sawLockWait = true;
                    break;
                }
                usleep(20000);
            }
            $tW = microtime(true);
            if (! $sawLockWait) {
                $allTrx = json_encode(DB::select('SELECT trx_id, trx_state, trx_mysql_thread_id, trx_query FROM INFORMATION_SCHEMA.INNODB_TRX'));
                $procList = json_encode(DB::select('SELECT ID, COMMAND, TIME, STATE, INFO FROM INFORMATION_SCHEMA.PROCESSLIST WHERE ID IN (?, ?)', [$threadA, $threadB]));
                $this->fail(
                    'Expected Connection B to enter InnoDB LOCK WAIT behind Connection A. '
                    .'timings='.round($tA - $t0, 2).'/'.round($tB - $tA, 2).'/'.round($tW - $tB, 2)
                    .' threadA='.$threadA.' threadB='.$threadB
                    .' allTrx='.$allTrx
                    .' procList='.$procList
                    .' ProcB running='.($procB->isRunning() ? 'true' : 'false')
                    .' exit='.$procB->getExitCode()
                    .' stderr='.$procB->getErrorOutput()
                    .' stdout='.$procB->getOutput()
                );
            }

            file_put_contents($relFile, '1');
            $procA->wait();
            $procB->wait();

            $this->assertSame(0, $procA->getExitCode(), 'Connection A failed: '.$procA->getErrorOutput().' '.$procA->getOutput());
            $this->assertSame(0, $procB->getExitCode(), 'Connection B failed: '.$procB->getErrorOutput().' '.$procB->getOutput());

            return [$procA->getOutput(), $procB->getOutput()];
        } finally {
            if ($procA->isRunning()) {
                @file_put_contents($relFile, '1');
                $procA->stop(1);
            }
            if ($procB->isRunning()) {
                $procB->stop(1);
            }
            @unlink($acqFile);
            @unlink($relFile);
            @unlink($bStartFile);
            @unlink($scriptA);
            @unlink($scriptB);
        }
    }

    /**
     * @param  list<array{order_id: int, pickup_seq: int, dropoff_seq: int}>  $assignments
     */
    private function createAcceptedBatch(int $cityId, int $riderId, array $assignments): int
    {
        $now = now();
        $batchId = (int) DB::table('delivery_batches')->insertGetId([
            'rider_id' => $riderId,
            'zone_city_id' => $cityId,
            'batch_status' => 'accepted',
            'dispatch_state' => 'assigned',
            'dispatch_round' => 1,
            'route_version' => 1,
            'current_stop_seq' => 1,
            'accepted_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->cleanup['batch_ids'][] = $batchId;

        foreach ($assignments as $item) {
            $did = (int) DB::table('deliveries')->insertGetId([
                'order_id' => $item['order_id'],
                'batch_id' => $batchId,
                'rider_id' => $riderId,
                'delivery_status' => 'accepted',
                'pickup_seq' => $item['pickup_seq'],
                'dropoff_seq' => $item['dropoff_seq'],
                'rider_compensation' => 45.00,
                'assigned_at' => $now,
                'accepted_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->cleanup['delivery_ids'][] = $did;
        }

        return $batchId;
    }

    /**
     * @return array{int, int}
     */
    private function resolveCityAndBarangay(): array
    {
        $row = DB::table('barangays as b')
            ->join('cities as c', 'c.city_id', '=', 'b.city_id')
            ->join('platform_service_areas as psa', 'psa.city_id', '=', 'c.city_id')
            ->where('psa.is_active', 1)
            ->first(['c.city_id', 'b.barangay_id']);

        if ($row) {
            return [(int) $row->city_id, (int) $row->barangay_id];
        }

        $b = DB::table('barangays')->first(['city_id', 'barangay_id']);

        return [(int) $b->city_id, (int) $b->barangay_id];
    }

    private function createUser(string $role): User
    {
        $id = (int) DB::table('users')->insertGetId([
            'username' => 'r3b4e_'.uniqid(),
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => 'r3b4e_'.uniqid().'@example.com',
            'password_hash' => Hash::make('Secret123!'),
            'user_role' => $role,
            'account_status' => 'active',
        ]);
        $this->cleanup['user_ids'][] = $id;

        return User::query()->findOrFail($id);
    }

    private function createOnlineRiderWithGps(User $user, int $cityId, float $lat, float $lng, CarbonImmutable $now, bool $useFileCache = false): int
    {
        $rid = (int) DB::table('riders')->insertGetId([
            'user_id' => $user->user_id,
            'vehicle_type' => 'bicycle',
            'emergency_contact_name' => 'Contact',
            'emergency_contact_relationship' => 'parent',
            'emergency_contact_phone' => '09170000048',
            'base_city_id' => $cityId,
            'rider_status' => 'active',
        ]);
        $this->cleanup['rider_ids'][] = $rid;

        $at = $now->toDateTimeString();
        DB::table('rider_locations')->insert([
            'rider_id' => $rid,
            'latitude' => $lat,
            'longitude' => $lng,
            'recorded_at' => $at,
            'created_at' => $at,
        ]);

        if ($useFileCache) {
            config(['cache.default' => 'file']);
        }
        app(RiderService::class)->updateAvailability($user, 'online', Request::create('/api/rider/availability', 'PATCH'), $cityId);

        return $rid;
    }

    private function createAddress(int $barangayId, float $lat, float $lng): int
    {
        $addrId = (int) DB::table('addresses')->insertGetId([
            'barangay_id' => $barangayId,
            'street' => '123 R3B4E St',
            'latitude' => $lat,
            'longitude' => $lng,
        ]);
        $this->cleanup['address_ids'][] = $addrId;

        return $addrId;
    }

    private function createRestaurant(int $ownerUserId, int $barangayId, float $lat, float $lng): int
    {
        $addrId = $this->createAddress($barangayId, $lat, $lng);
        $restId = (int) DB::table('restaurants')->insertGetId([
            'restaurant_name' => 'R3B4E Kitchen '.uniqid(),
            'business_type' => 'restaurant',
            'ownership_structure' => 'sole_proprietorship',
            'contact_phone' => '09171112248',
            'business_email' => 'r3b4e_biz_'.uniqid().'@example.com',
            'address_id' => $addrId,
            'restaurant_status' => 'active',
            'accepting_orders' => 1,
        ]);
        $this->cleanup['restaurant_ids'][] = $restId;

        DB::table('restaurant_owners')->insert([
            'restaurant_id' => $restId,
            'user_id' => $ownerUserId,
            'joined_at' => now(),
        ]);

        return $restId;
    }

    private function createReadyOrder(int $customerId, int $restaurantId, int $addressId, CarbonImmutable $readyAt): int
    {
        $checkoutId = (int) DB::table('checkouts')->insertGetId([
            'customer_id' => $customerId,
            'idempotency_key' => 'CHK-R3B4E-'.uniqid(),
            'total_amount' => 200.00,
        ]);
        $this->cleanup['checkout_ids'][] = $checkoutId;

        $paymentId = (int) DB::table('payments')->insertGetId([
            'checkout_id' => $checkoutId,
            'customer_id' => $customerId,
            'payment_method' => 'cash',
            'payment_status' => 'pending',
            'amount' => 200.00,
        ]);

        $oid = (int) DB::table('orders')->insertGetId([
            'checkout_id' => $checkoutId,
            'restaurant_id' => $restaurantId,
            'customer_id' => $customerId,
            'restaurant_name' => 'R3B4E Kitchen',
            'customer_name' => 'Customer',
            'order_reference' => 'ORD-R3B4E-'.uniqid(),
            'order_type' => 'delivery',
            'order_status' => 'ready',
            'ready_at' => $readyAt->toDateTimeString(),
            'delivery_address_id' => $addressId,
            'delivery_phone' => '+639171234567',
            'delivery_address_text' => 'Carmen, CDO',
            'delivery_recipient_name' => 'Customer',
            'subtotal_amount' => 160.00,
            'delivery_fee' => 40.00,
            'total_amount' => 200.00,
            'placed_at' => $readyAt->subMinutes(10)->toDateTimeString(),
        ]);
        $this->cleanup['order_ids'][] = $oid;
        $this->cleanup['order_items_order_ids'][] = $oid;

        DB::table('payment_allocations')->insert([
            'payment_id' => $paymentId,
            'order_id' => $oid,
            'allocation_type' => 'order_payment',
            'amount' => 200.00,
        ]);

        DB::table('order_items')->insert([
            'order_id' => $oid,
            'menu_item_id' => null,
            'item_name' => 'Test Dish',
            'unit_price' => 160.00,
            'quantity' => 1,
            'line_total' => 160.00,
        ]);

        return $oid;
    }
}

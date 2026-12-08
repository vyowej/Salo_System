<?php

namespace Tests\Feature;

use App\Features\Admin\Services\AdminOrderService;
use App\Features\Reviews\Services\PlatformSettingsService;
use App\Features\Riders\Services\BatchBuilderService;
use App\Features\Riders\Services\DispatchOfferService;
use App\Features\Riders\Services\RiderService;
use App\Features\Riders\Services\VerificationCodeService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Process\Process;
use Tests\Concerns\RunsTwoConnectionLockRace;
use Tests\TestCase;

class RiderPhaseR3Batch4CPartialCancellationTest extends TestCase
{
    use RunsTwoConnectionLockRace;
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
            DB::table('call_logs')->whereIn('order_id', $this->cleanup['order_ids'])->delete();
            DB::table('customer_incidents')->whereIn('order_id', $this->cleanup['order_ids'])->delete();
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

    public function test_admin_partial_cancellation_before_and_after_pickup_and_terminal_completion(): void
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

        // Multi-cart siblings for order1 & order2 sharing checkout_id
        $cust = $this->createUser('customer');
        $addr1 = $this->createAddress($barangayId, 8.4840, 124.6390);
        $addr2 = $this->createAddress($barangayId, 8.4860, 124.6410);
        $addr3 = $this->createAddress($barangayId, 8.4880, 124.6430);

        [$order1, $order2] = $this->createSiblingOrders($cust->user_id, $rest1, $rest2, $addr1, $addr2, $now->subMinutes(6));
        $order3 = $this->createReadyOrder($cust->user_id, $rest3, $addr3, $now->subMinutes(4));

        // 3 orders -> P1=1, P2=2, P3=3, D1=4, D2=5, D3=6
        $batchId = $this->createAcceptedBatch($cityId, $riderId, [
            ['order_id' => $order1, 'pickup_seq' => 1, 'dropoff_seq' => 4],
            ['order_id' => $order2, 'pickup_seq' => 2, 'dropoff_seq' => 5],
            ['order_id' => $order3, 'pickup_seq' => 3, 'dropoff_seq' => 6],
        ]);

        // 1. Admin cancels order1 BEFORE pickup (stop 1) -> sibling order2 untouched, current_stop_seq advances 1 -> 2, route_version 1 -> 2
        $cancelRes1 = $this->actingAs($admin)->postJson("/api/admin/orders/{$order1}/cancel", [
            'reason' => 'Kitchen out of stock',
            'idempotency_key' => 'idem-c1-'.$order1,
        ])->assertOk();
        $this->assertFalse((bool) $cancelRes1->json('data.already_cancelled'));

        $this->assertSame('cancelled', DB::table('orders')->where('order_id', $order1)->value('order_status'));
        $this->assertSame('ready', DB::table('orders')->where('order_id', $order2)->value('order_status'));

        $batch1 = DB::table('delivery_batches')->where('batch_id', $batchId)->first();
        $this->assertSame('accepted', $batch1->batch_status);
        $this->assertSame('assigned', $batch1->dispatch_state);
        $this->assertSame(2, (int) $batch1->current_stop_seq);
        $this->assertSame(2, (int) $batch1->route_version);

        // Rider notified that order1 was removed while remaining stops continue
        $riderNotif1 = DB::table('notifications')
            ->where('user_id', $riderUser->user_id)
            ->where('workspace', 'rider')
            ->where('related_entity_id', $order1)
            ->first();
        $this->assertNotNull($riderNotif1);
        $this->assertStringContainsString('Do not deliver', $riderNotif1->body);
        $this->assertStringContainsString('remaining stops', $riderNotif1->body);

        // Repeated cancellation with same idempotency_key does not increment route_version
        $this->actingAs($admin)->postJson("/api/admin/orders/{$order1}/cancel", [
            'reason' => 'Kitchen out of stock',
            'idempotency_key' => 'idem-c1-'.$order1,
        ])->assertOk()
            ->assertJsonPath('data.already_cancelled', true);
        $this->assertSame(2, (int) DB::table('delivery_batches')->where('batch_id', $batchId)->value('route_version'));

        // Stale route_version=1 rejected with 409 ROUTE_VERSION_CHANGED; cancelled stop 1 rejected with 409
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/2/arrive', ['expected_route_version' => 1])
            ->assertStatus(409)
            ->assertJsonPath('code', 'ROUTE_VERSION_CHANGED');
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/1/arrive', ['expected_route_version' => 2])
            ->assertStatus(409);

        // Pick up order2 (stop 2) and order3 (stop 3) -> current_stop_seq = 5 (skips cancelled order1 dropoff stop 4!)
        $codes = app(VerificationCodeService::class);
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/2/arrive', ['expected_route_version' => 2])->assertOk();
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/2/pickup', [
            'order_id' => $order2,
            'pickup_code' => $codes->derivePickupCode($order2),
            'expected_route_version' => 2,
        ])->assertOk()
            ->assertJsonPath('data.route.current_stop_seq', 3)
            ->assertJsonPath('data.route.route_version', 3);

        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/3/arrive', ['expected_route_version' => 3])->assertOk();
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/3/pickup', [
            'order_id' => $order3,
            'pickup_code' => $codes->derivePickupCode($order3),
            'expected_route_version' => 3,
        ])->assertOk()
            ->assertJsonPath('data.route.current_stop_seq', 5)
            ->assertJsonPath('data.route.route_version', 4);

        // 2. Deliver order2 (stop 5) -> advances to stop 6, route_version = 6
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/5/arrive', ['expected_route_version' => 4])->assertOk();
        $this->actingAs($riderUser)->postJson("/api/rider/orders/{$order2}/verify-pin", [
            'delivery_pin' => $codes->deriveDeliveryPin($order2),
            'expected_route_version' => 4,
        ])->assertOk();
        $this->actingAs($riderUser)->post('/api/rider/deliveries/'.$order2.'/delivered', [
            'expected_route_version' => 5,
            'collected_amount' => 400.00,
            'proof_photo' => UploadedFile::fake()->image('pod2.jpg'),
        ], ['Accept' => 'application/json'])->assertOk();

        // 3. Admin cancels ALREADY PICKED-UP order3 (last active order) -> batch becomes completed / closed!
        $this->actingAs($admin)->postJson("/api/admin/orders/{$order3}/cancel", [
            'reason' => 'Customer requested emergency cancel',
        ])->assertOk();

        $finalBatch = DB::table('delivery_batches')->where('batch_id', $batchId)->first();
        $this->assertSame('completed', $finalBatch->batch_status);
        $this->assertSame('closed', $finalBatch->dispatch_state);
        $this->assertNull($finalBatch->active_rider_key);

        $riderNotif3 = DB::table('notifications')
            ->where('user_id', $riderUser->user_id)
            ->where('workspace', 'rider')
            ->where('related_entity_id', $order3)
            ->first();
        $this->assertNotNull($riderNotif3);
        $this->assertStringContainsString('route is now closed', $riderNotif3->body);
    }

    public function test_offered_and_urgent_pool_partial_cancellation_closes_offer_and_detaches_ready_sibling(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');
        $admin = $this->createUser('admin');
        app(PlatformSettingsService::class)->updateRiderOperationsSettings($admin, ['auto_batch_enabled' => true], 'Batch 4C test');

        $riderUser = $this->createUser('customer');
        $riderId = $this->createOnlineRiderWithGps($riderUser, $cityId, 8.4800, 124.6350, $now);

        $owner = $this->createUser('customer');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $cust1 = $this->createUser('customer');
        $cust2 = $this->createUser('customer');
        $addr1 = $this->createAddress($barangayId, 8.4840, 124.6390);
        $addr2 = $this->createAddress($barangayId, 8.4845, 124.6395);

        $order1 = $this->createReadyOrder($cust1->user_id, $rest, $addr1, $now->subMinutes(5));
        $order2 = $this->createReadyOrder($cust2->user_id, $rest, $addr2, $now->subMinutes(4));

        // A. Offered batch partial cancel
        $offerResult = app(DispatchOfferService::class)->dispatchPendingBatches($cityId, $now);
        $this->assertSame(1, $offerResult['offered']);
        $batchId1 = (int) DB::table('delivery_batches')->where('zone_city_id', $cityId)->orderByDesc('batch_id')->value('batch_id');
        $this->cleanup['batch_ids'][] = $batchId1;

        $this->actingAs($admin)->postJson("/api/admin/orders/{$order1}/cancel", ['reason' => 'Cancel offered item'])
            ->assertOk();

        $b1 = DB::table('delivery_batches')->where('batch_id', $batchId1)->first();
        $this->assertSame('cancelled', $b1->batch_status);
        $this->assertSame('closed', $b1->dispatch_state);
        $this->assertNull($b1->rider_id);
        $this->assertSame('cancelled', DB::table('batch_offer_attempts')->where('batch_id', $batchId1)->value('attempt_status'));

        $d1 = DB::table('deliveries')->where('order_id', $order1)->first();
        $d2 = DB::table('deliveries')->where('order_id', $order2)->first();
        $this->assertSame('cancelled', $d1->delivery_status);
        $this->assertNull($d2->batch_id);
        $this->assertSame('pending_assignment', $d2->delivery_status);

        // B. Urgent pool partial cancel: order2 + new order3 batched into urgent_pool (rider goes offline first)
        app(RiderService::class)->updateAvailability($riderUser, 'offline', Request::create('/api/rider/availability', 'PATCH'));
        $order3 = $this->createReadyOrder($cust1->user_id, $rest, $addr1, $now->subMinutes(2));
        $urgentResult = app(DispatchOfferService::class)->dispatchPendingBatches($cityId, $now);
        $this->assertSame(1, $urgentResult['urgent_pool']);
        $batchId2 = (int) DB::table('delivery_batches')->where('zone_city_id', $cityId)->orderByDesc('batch_id')->value('batch_id');
        $this->cleanup['batch_ids'][] = $batchId2;
        $this->assertSame('urgent_pool', DB::table('delivery_batches')->where('batch_id', $batchId2)->value('dispatch_state'));

        $this->actingAs($admin)->postJson("/api/admin/orders/{$order2}/cancel", ['reason' => 'Cancel urgent pool item'])
            ->assertOk();

        $b2 = DB::table('delivery_batches')->where('batch_id', $batchId2)->first();
        $this->assertSame('cancelled', $b2->batch_status);
        $this->assertSame('closed', $b2->dispatch_state);

        $d3 = DB::table('deliveries')->where('order_id', $order3)->first();
        $this->assertNull($d3->batch_id);
        $this->assertSame('pending_assignment', $d3->delivery_status);
    }

    public function test_connect_third_strike_unreachable_cancellation_reconciles_multi_order_batch_and_rollback_atomicity(): void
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

        $order1 = $this->createReadyOrder($cust1->user_id, $rest1, $addr1, $now->subMinutes(10));
        $order2 = $this->createReadyOrder($cust2->user_id, $rest2, $addr2, $now->subMinutes(8));

        // P1=1, P2=2, D1=3, D2=4
        $batchId = $this->createAcceptedBatch($cityId, $riderId, [
            ['order_id' => $order1, 'pickup_seq' => 1, 'dropoff_seq' => 3],
            ['order_id' => $order2, 'pickup_seq' => 2, 'dropoff_seq' => 4],
        ]);

        $codes = app(VerificationCodeService::class);
        foreach ([1 => $order1, 2 => $order2] as $seq => $oid) {
            $this->actingAs($riderUser)->postJson("/api/rider/route/stops/{$seq}/arrive", ['expected_route_version' => $seq])->assertOk();
            $this->actingAs($riderUser)->postJson("/api/rider/route/stops/{$seq}/pickup", [
                'order_id' => $oid,
                'pickup_code' => $codes->derivePickupCode($oid),
                'expected_route_version' => $seq,
            ])->assertOk();
        }

        // Arrive at stop 3 (order1 dropoff) 6 minutes ago with 2 prior strikes and a pending 3rd call
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/3/arrive', ['expected_route_version' => 3])->assertOk();
        DB::table('orders')->where('order_id', $order1)->update([
            'arrived_at' => $now->subMinutes(6)->toDateTimeString(),
            'call_attempts' => 2,
        ]);
        DB::table('call_logs')->insert([
            'order_id' => $order1,
            'rider_id' => $riderId,
            'customer_id' => $cust1->user_id,
            'attempt_no' => 3,
            'status' => 'pending',
            'counted_as_strike' => true,
            'expires_at' => $now->addSeconds(20)->toDateTimeString(),
            'created_at' => $now->toDateTimeString(),
        ]);

        // Customer declines 3rd call -> triggers unreachable cancellation & reconciles batch to stop 4, route_version 4
        $this->actingAs($cust1)->postJson("/api/customer/orders/{$order1}/call/respond", ['action' => 'decline'])
            ->assertOk();

        $this->assertSame('cancelled', DB::table('orders')->where('order_id', $order1)->value('order_status'));
        $batchAfter = DB::table('delivery_batches')->where('batch_id', $batchId)->first();
        $this->assertSame('in_progress', $batchAfter->batch_status);
        $this->assertSame('assigned', $batchAfter->dispatch_state);
        $this->assertSame(4, (int) $batchAfter->current_stop_seq);
        $this->assertSame(4, (int) $batchAfter->route_version);

        $riderNotif = DB::table('notifications')
            ->where('user_id', $riderUser->user_id)
            ->where('workspace', 'rider')
            ->where('related_entity_id', $order1)
            ->first();
        $this->assertNotNull($riderNotif);
        $this->assertStringContainsString('continue to your remaining stops', $riderNotif->body);
        $this->assertStringNotContainsString('available for new deliveries', $riderNotif->body);

        // Simulated exception on notifications insert during Admin cancel rolls back order, delivery, batch, and audit
        $admin = $this->createUser('admin');
        $shouldFail = true;
        DB::listen(static function ($query) use (&$shouldFail): void {
            if ($shouldFail && str_contains(strtolower($query->sql), 'insert into `notifications`')) {
                $shouldFail = false;
                throw new \RuntimeException('Simulated rollback in Admin cancel');
            }
        });

        $this->actingAs($admin)->postJson("/api/admin/orders/{$order2}/cancel", ['reason' => 'Rollback test'])
            ->assertStatus(500);

        $this->assertSame('out_for_delivery', DB::table('orders')->where('order_id', $order2)->value('order_status'));
        $this->assertSame('picked_up', DB::table('deliveries')->where('order_id', $order2)->value('delivery_status'));
        $this->assertSame(4, (int) DB::table('delivery_batches')->where('batch_id', $batchId)->value('route_version'));
        $this->assertSame(0, DB::table('audit_logs')->where('entity_type', 'orders')->where('entity_id', (string) $order2)->where('action', 'order_cancelled_by_admin')->count());
    }

    public function test_two_connection_admin_cancel_vs_rider_accept_and_stop_progression(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');
        $admin = $this->createUser('admin');
        app(PlatformSettingsService::class)->updateRiderOperationsSettings($admin, ['auto_batch_enabled' => true], '2-conn 4C');

        $riderUser = $this->createUser('customer');
        $riderId = $this->createOnlineRiderWithGps($riderUser, $cityId, 8.4800, 124.6350, $now, true);
        $owner = $this->createUser('customer');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $cust1 = $this->createUser('customer');
        $cust2 = $this->createUser('customer');
        $addr1 = $this->createAddress($barangayId, 8.4840, 124.6390);
        $addr2 = $this->createAddress($barangayId, 8.4845, 124.6395);

        $order1 = $this->createReadyOrder($cust1->user_id, $rest, $addr1, $now->subMinutes(5));
        $order2 = $this->createReadyOrder($cust2->user_id, $rest, $addr2, $now->subMinutes(4));

        // Case 1: Offered batch — Connection A holds delivery_batches FOR UPDATE inside acceptBatch() while Connection B runs Admin cancel
        app(DispatchOfferService::class)->dispatchPendingBatches($cityId, $now);
        $offeredBatchId = (int) DB::table('delivery_batches')->where('zone_city_id', $cityId)->orderByDesc('batch_id')->value('batch_id');
        $this->cleanup['batch_ids'][] = $offeredBatchId;

        $uid = uniqid('r3b4c_', true);
        $acquiredFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.$uid.'_acq.flag';
        $releaseFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.$uid.'_rel.flag';
        $bStartFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.$uid.'_bstart.json';
        $scriptA = sys_get_temp_dir().DIRECTORY_SEPARATOR.$uid.'_accept.php';
        $scriptB = sys_get_temp_dir().DIRECTORY_SEPARATOR.$uid.'_cancel.php';

        $acceptCode = <<<'PHP'
require getcwd() . '/vendor/autoload.php';
putenv('APP_ENV=testing');
putenv('DB_DATABASE=salo_test');
putenv('CACHE_STORE=file');
$app = require getcwd() . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['cache.default' => 'file']);
if (\Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS db')->db !== 'salo_test') { exit(2); }
$connId = (int) \Illuminate\Support\Facades\DB::selectOne('SELECT CONNECTION_ID() AS cid')->cid;
$user = \App\Models\User::findOrFail((int) $argv[1]);
$batchId = (int) $argv[2];
$acq = $argv[3];
$rel = $argv[4];
$held = false;
\Illuminate\Support\Facades\DB::listen(function ($q) use (&$held, $acq, $rel, $connId): void {
    $s = strtolower($q->sql);
    if (! $held && str_contains($s, 'delivery_batches') && str_contains($s, 'for update')) {
        $held = true;
        file_put_contents($acq, json_encode(['mysql_thread_id' => $connId]));
        $dl = microtime(true) + 35.0;
        while (! file_exists($rel)) { if (microtime(true) > $dl) exit(3); usleep(20000); }
    }
});
app(\App\Features\Riders\Services\DispatchOfferService::class)
    ->acceptBatch($user, $batchId, \Illuminate\Http\Request::create("/api/rider/batches/{$batchId}/accept", 'POST'));
echo "ACCEPTED\n";
PHP;

        $cancelCode = <<<'PHP'
require getcwd() . '/vendor/autoload.php';
putenv('APP_ENV=testing');
putenv('DB_DATABASE=salo_test');
putenv('CACHE_STORE=file');
$app = require getcwd() . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['cache.default' => 'file']);
if (\Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS db')->db !== 'salo_test') { exit(2); }
$cid = (int) \Illuminate\Support\Facades\DB::selectOne('SELECT CONNECTION_ID() AS cid')->cid;
$admin = \App\Models\User::findOrFail((int) $argv[1]);
$orderId = (int) $argv[2];
file_put_contents($argv[3], json_encode(['mysql_thread_id' => $cid]));
app(\App\Features\Admin\Services\AdminOrderService::class)
    ->cancelOrder($orderId, '2-conn cancel race', '2conn-'.$orderId, $admin, \Illuminate\Http\Request::create("/api/admin/orders/{$orderId}/cancel", 'POST'));
echo "CANCELLED\n";
PHP;

        file_put_contents($scriptA, "<?php\n".$acceptCode);
        file_put_contents($scriptB, "<?php\n".$cancelCode);
        $env = ['APP_ENV' => 'testing', 'DB_DATABASE' => 'salo_test', 'CACHE_STORE' => 'file'];
        $procA = new Process([PHP_BINARY, $scriptA, (string) $riderUser->user_id, (string) $offeredBatchId, $acquiredFile, $releaseFile], base_path(), $env);
        $procB = new Process([PHP_BINARY, $scriptB, (string) $admin->user_id, (string) $order1, $bStartFile], base_path(), $env);

        try {
            $procA->start();
            $dl = microtime(true) + 8.0;
            while (! file_exists($acquiredFile) && $procA->isRunning() && microtime(true) < $dl) {
                usleep(20000);
            }
            $this->assertFileExists($acquiredFile);

            $procB->start();
            $dlB = microtime(true) + 8.0;
            while (! file_exists($bStartFile) && $procB->isRunning() && microtime(true) < $dlB) {
                usleep(20000);
            }
            $this->assertFileExists($bStartFile);
            $threadB = (int) (json_decode((string) file_get_contents($bStartFile), true)['mysql_thread_id'] ?? 0);

            $threadA = (int) (json_decode((string) file_get_contents($acquiredFile), true)['mysql_thread_id'] ?? 0);
            $sawLockWait = false;
            $wDl = microtime(true) + 12.0;
            while (microtime(true) < $wDl) {
                if (! $procB->isRunning()) {
                    break;
                }
                if ($this->isThreadWaitingOnConnectionLock($threadA, $threadB)) {
                    $sawLockWait = true;
                    break;
                }
                usleep(20000);
            }
            $this->assertTrue($sawLockWait, 'Admin cancel must block on delivery_batches PK lock held by acceptBatch.');

            file_put_contents($releaseFile, '1');
            $procA->wait();
            $procB->wait();

            $this->assertSame(0, $procA->getExitCode(), $procA->getErrorOutput().$procA->getOutput());
            $this->assertSame(0, $procB->getExitCode(), $procB->getErrorOutput().$procB->getOutput());

            // Both serialized cleanly: acceptBatch committed first, then Admin cancel reconciled the accepted batch to order2's pickup_seq, route_version 2!
            $expectedStopSeq = (int) DB::table('deliveries')->where('order_id', $order2)->value('pickup_seq');
            $batchRow = DB::table('delivery_batches')->where('batch_id', $offeredBatchId)->first();
            $this->assertSame('accepted', $batchRow->batch_status);
            $this->assertSame('cancelled', DB::table('orders')->where('order_id', $order1)->value('order_status'));
            $this->assertSame('ready', DB::table('orders')->where('order_id', $order2)->value('order_status'));
            $this->assertSame(2, (int) $batchRow->route_version);
            $this->assertSame($expectedStopSeq, (int) $batchRow->current_stop_seq);
        } finally {
            if ($procA->isRunning()) {
                @file_put_contents($releaseFile, '1');
                $procA->stop(1);
            }
            if ($procB->isRunning()) {
                $procB->stop(1);
            }
            @unlink($acquiredFile);
            @unlink($releaseFile);
            @unlink($bStartFile);
            @unlink($scriptA);
            @unlink($scriptB);
        }

        // Case 2: Active batch — Admin cancel (Conn B) vs Rider stop progression (Conn A) on remaining order2
        $scriptC = sys_get_temp_dir().DIRECTORY_SEPARATOR.$uid.'_cancel2.php';
        $scriptProg = sys_get_temp_dir().DIRECTORY_SEPARATOR.$uid.'_prog.php';
        $progCode = <<<'PHP'
require getcwd() . '/vendor/autoload.php';
putenv('APP_ENV=testing');
putenv('DB_DATABASE=salo_test');
putenv('CACHE_STORE=file');
$app = require getcwd() . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['cache.default' => 'file']);
if (\Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS db')->db !== 'salo_test') { exit(2); }
$user = \App\Models\User::findOrFail((int) $argv[1]);
$seq = (int) $argv[2];
try {
    app(\App\Features\Riders\Services\RouteExecutionService::class)
        ->arriveAtStop($user, $seq, ['expected_route_version' => 2], \Illuminate\Http\Request::create("/api/rider/route/stops/{$seq}/arrive", 'POST'));
    echo "ARRIVED\n";
} catch (\Throwable $e) {
    echo "ERR:" . get_class($e) . ":" . $e->getMessage() . "\n";
}
PHP;
        file_put_contents($scriptC, "<?php\n".$cancelCode);
        file_put_contents($scriptProg, "<?php\n".$progCode);
        $procP = new Process([PHP_BINARY, $scriptProg, (string) $riderUser->user_id, (string) $expectedStopSeq], base_path(), $env);
        $procC = new Process([PHP_BINARY, $scriptC, (string) $admin->user_id, (string) $order2, $bStartFile], base_path(), $env);

        try {
            $procC->start();
            $procP->start();
            $procC->wait();
            $procP->wait();
            $this->assertSame(0, $procC->getExitCode(), $procC->getErrorOutput().$procC->getOutput());
            $this->assertSame(0, $procP->getExitCode(), $procP->getErrorOutput().$procP->getOutput());

            // Either Admin cancel won (batch closed) or arrive won first then Admin cancel closed batch; either way batch is closed & no 500/deadlock!
            $endBatch = DB::table('delivery_batches')->where('batch_id', $offeredBatchId)->first();
            $this->assertSame('cancelled', $endBatch->batch_status);
            $this->assertSame('closed', $endBatch->dispatch_state);
            $this->assertNull($endBatch->active_rider_key);
        } finally {
            if ($procC->isRunning()) {
                $procC->stop(1);
            }
            if ($procP->isRunning()) {
                $procP->stop(1);
            }
            @unlink($bStartFile);
            @unlink($scriptC);
            @unlink($scriptProg);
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
            'username' => 'r3b4c_'.uniqid(),
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => 'r3b4c_'.uniqid().'@example.com',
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
            'emergency_contact_phone' => '09170000046',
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
            'street' => '123 R3B4C St',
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
            'restaurant_name' => 'R3B4C Kitchen '.uniqid(),
            'business_type' => 'restaurant',
            'ownership_structure' => 'sole_proprietorship',
            'contact_phone' => '09171112246',
            'business_email' => 'r3b4c_biz_'.uniqid().'@example.com',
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

    /**
     * @return array{int, int}
     */
    private function createSiblingOrders(
        int $customerId,
        int $rest1,
        int $rest2,
        int $addr1,
        int $addr2,
        CarbonImmutable $readyAt,
    ): array {
        $checkoutId = (int) DB::table('checkouts')->insertGetId([
            'customer_id' => $customerId,
            'idempotency_key' => 'CHK-R3B4C-SIB-'.uniqid(),
            'total_amount' => 400.00,
        ]);
        $this->cleanup['checkout_ids'][] = $checkoutId;

        $paymentId = (int) DB::table('payments')->insertGetId([
            'checkout_id' => $checkoutId,
            'customer_id' => $customerId,
            'payment_method' => 'cash',
            'payment_status' => 'pending',
            'amount' => 400.00,
        ]);

        $ids = [];
        foreach ([[$rest1, $addr1], [$rest2, $addr2]] as [$restId, $addrId]) {
            $oid = (int) DB::table('orders')->insertGetId([
                'checkout_id' => $checkoutId,
                'restaurant_id' => $restId,
                'customer_id' => $customerId,
                'restaurant_name' => 'R3B4C Kitchen',
                'customer_name' => 'Customer',
                'order_reference' => 'ORD-R3B4C-'.uniqid(),
                'order_type' => 'delivery',
                'order_status' => 'ready',
                'ready_at' => $readyAt->toDateTimeString(),
                'delivery_address_id' => $addrId,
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
            $ids[] = $oid;
        }

        return [$ids[0], $ids[1]];
    }

    private function createReadyOrder(int $customerId, int $restaurantId, int $addressId, CarbonImmutable $readyAt): int
    {
        $checkoutId = (int) DB::table('checkouts')->insertGetId([
            'customer_id' => $customerId,
            'idempotency_key' => 'CHK-R3B4C-'.uniqid(),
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
            'restaurant_name' => 'R3B4C Kitchen',
            'customer_name' => 'Customer',
            'order_reference' => 'ORD-R3B4C-'.uniqid(),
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

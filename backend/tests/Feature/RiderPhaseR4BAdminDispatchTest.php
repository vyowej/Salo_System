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

class RiderPhaseR4BAdminDispatchTest extends TestCase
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
            $orderBatches = DB::table('deliveries')->whereIn('order_id', $this->cleanup['order_ids'])->whereNotNull('batch_id')->pluck('batch_id')->all();
            if ($orderBatches !== []) {
                $this->cleanup['batch_ids'] = array_values(array_unique(array_merge($this->cleanup['batch_ids'], $orderBatches)));
            }
            DB::table('notifications')->where('related_entity_type', 'order')->whereIn('related_entity_id', $this->cleanup['order_ids'])->delete();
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
                DB::table('notifications')->where('related_entity_type', 'delivery_batches')->whereIn('related_entity_id', $riderBatches)->delete();
                DB::table('audit_logs')->where('entity_type', 'delivery_batches')->whereIn('entity_id', array_map('strval', $riderBatches))->delete();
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

    public function test_admin_board_auth_sections_dedupe_and_bounds(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');
        $admin = $this->createUser('admin');
        $customer = $this->createUser('customer');

        $this->getJson('/api/admin/dispatch/board')->assertStatus(401);
        $this->actingAs($customer)->getJson('/api/admin/dispatch/board')->assertStatus(403);

        $owner = $this->createUser('customer');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $addr = $this->createAddress($barangayId, 8.4840, 124.6390);

        // 1. Paused emergency batch (even if rider cache is stale 'online', must not be eligible)
        $rPausedUser = $this->createUser('customer');
        $rPausedId = $this->createOnlineRiderWithGps($rPausedUser, $cityId, 8.4800, 124.6350, $now);
        $oPaused = $this->createReadyOrder($customer->user_id, $rest, $addr, $now->subMinutes(10));
        $bPaused = $this->createAcceptedBatch($cityId, $rPausedId, [['order_id' => $oPaused, 'pickup_seq' => 1, 'dropoff_seq' => 2]]);
        DB::table('delivery_batches')->where('batch_id', $bPaused)->update(['batch_status' => 'paused_emergency']);

        // 2. Stalled pickup batch (20m old)
        $rStalledUser = $this->createUser('customer');
        $rStalledId = $this->createOnlineRiderWithGps($rStalledUser, $cityId, 8.4801, 124.6351, $now);
        $oStalled = $this->createReadyOrder($customer->user_id, $rest, $addr, $now->subMinutes(25));
        $bStalled = $this->createAcceptedBatch($cityId, $rStalledId, [['order_id' => $oStalled, 'pickup_seq' => 1, 'dropoff_seq' => 2]]);
        DB::table('deliveries')->where('order_id', $oStalled)->update(['pickup_arrived_at' => $now->subMinutes(20)->toDateTimeString()]);

        // 3. Unassigned ready order + eligible online rider
        $rFreeUser = $this->createUser('customer');
        $rFreeId = $this->createOnlineRiderWithGps($rFreeUser, $cityId, 8.4802, 124.6352, $now);
        $oFree = $this->createReadyOrder($customer->user_id, $rest, $addr, $now->subMinutes(3));

        // 4. Completed batch (excluded from active trips)
        $rDoneUser = $this->createUser('customer');
        $rDoneId = $this->createOnlineRiderWithGps($rDoneUser, $cityId, 8.4803, 124.6353, $now);
        $oDone = $this->createReadyOrder($customer->user_id, $rest, $addr, $now->subMinutes(30));
        $bDone = $this->createAcceptedBatch($cityId, $rDoneId, [['order_id' => $oDone, 'pickup_seq' => 1, 'dropoff_seq' => 2]]);
        DB::table('deliveries')->where('order_id', $oDone)->update(['delivery_status' => 'delivered']);
        DB::table('orders')->where('order_id', $oDone)->update(['order_status' => 'delivered']);
        DB::table('delivery_batches')->where('batch_id', $bDone)->update(['batch_status' => 'completed', 'dispatch_state' => 'closed']);

        $res1 = $this->actingAs($admin)->getJson("/api/admin/dispatch/board?zone_city_id={$cityId}&per_page=10");
        $res1->assertStatus(200)->assertJsonPath('success', true);
        $data = $res1->json('data');

        $this->assertContains($bPaused, array_column($data['needs_attention']['paused_emergency_batches'], 'batch_id'));
        $this->assertContains($bStalled, array_column($data['needs_attention']['stalled_pickups'], 'batch_id'));
        $this->assertContains($oFree, array_column($data['unassigned_urgent_pool']['unassigned_ready_orders'], 'order_id'));

        $activeIds = array_column($data['live_active_trips'], 'batch_id');
        $this->assertContains($bPaused, $activeIds);
        $this->assertContains($bStalled, $activeIds);
        $this->assertNotContains($bDone, $activeIds);

        $ridersById = collect($data['online_riders'])->keyBy('rider_id');
        $this->assertFalse((bool) $ridersById[$rPausedId]['eligible_for_manual_assign']);
        $this->assertTrue((bool) $ridersById[$rFreeId]['eligible_for_manual_assign']);

        // Refreshing board must not duplicate stalled-pickup notifications
        $this->actingAs($admin)->getJson("/api/admin/dispatch/board?zone_city_id={$cityId}")->assertStatus(200);
        $this->assertSame(1, DB::table('notifications')
            ->where('user_id', $admin->user_id)
            ->where('type', 'admin_dispatch_escalation')
            ->where('related_entity_id', $bStalled)
            ->count());
    }

    public function test_manual_assignment_validation_constraints_and_audit(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');
        $admin = $this->createUser('admin');
        $owner = $this->createUser('customer');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $cust = $this->createUser('customer');
        $addr = $this->createAddress($barangayId, 8.4840, 124.6390);

        $rOnlineUser = $this->createUser('customer');
        $rOnlineId = $this->createOnlineRiderWithGps($rOnlineUser, $cityId, 8.4800, 124.6350, $now);
        $rOfflineUser = $this->createUser('customer');
        $rOfflineId = $this->createRiderOnly($rOfflineUser, $cityId, 'bicycle');

        $order1 = $this->createReadyOrder($cust->user_id, $rest, $addr, $now->subMinutes(5));
        $orderCancelled = $this->createReadyOrder($cust->user_id, $rest, $addr, $now->subMinutes(5));
        DB::table('orders')->where('order_id', $orderCancelled)->update(['order_status' => 'cancelled']);

        // Reject invalid / offline / terminal
        $this->actingAs($admin)->postJson('/api/admin/dispatch/assign', ['rider_id' => 9999999, 'order_id' => $order1])->assertStatus(404);
        $this->actingAs($admin)->postJson('/api/admin/dispatch/assign', ['rider_id' => $rOfflineId, 'order_id' => $order1])->assertStatus(409);
        $this->actingAs($admin)->postJson('/api/admin/dispatch/assign', ['rider_id' => $rOnlineId, 'order_id' => $orderCancelled])->assertStatus(409);

        // Reject active automatic offer conflict
        $rOfferUser = $this->createUser('customer');
        $rOfferId = $this->createOnlineRiderWithGps($rOfferUser, $cityId, 8.4801, 124.6351, $now);
        $orderOffered = $this->createReadyOrder($cust->user_id, $rest, $addr, $now->subMinutes(4));
        $bOffered = (int) DB::table('delivery_batches')->insertGetId([
            'rider_id' => $rOfferId,
            'zone_city_id' => $cityId,
            'batch_status' => 'offered',
            'dispatch_state' => 'offered',
            'dispatch_round' => 1,
            'route_version' => 1,
            'current_stop_seq' => 1,
            'offer_expires_at' => $now->addSeconds(40)->toDateTimeString(),
            'created_at' => $now->toDateTimeString(),
            'updated_at' => $now->toDateTimeString(),
        ]);
        $this->cleanup['batch_ids'][] = $bOffered;
        $this->cleanup['delivery_ids'][] = (int) DB::table('deliveries')->insertGetId([
            'order_id' => $orderOffered,
            'batch_id' => $bOffered,
            'rider_id' => null,
            'delivery_status' => 'offered',
            'pickup_seq' => 1,
            'dropoff_seq' => 2,
            'rider_compensation' => 45.00,
            'assigned_at' => $now->toDateTimeString(),
            'created_at' => $now->toDateTimeString(),
            'updated_at' => $now->toDateTimeString(),
        ]);

        $this->actingAs($admin)->postJson('/api/admin/dispatch/assign', [
            'rider_id' => $rOnlineId,
            'batch_id' => $bOffered,
        ])->assertStatus(409)->assertJsonPath('code', 'OFFER_ACTIVE_CONFLICT');

        // Valid single-order assignment succeeds
        $assignRes = $this->actingAs($admin)->postJson('/api/admin/dispatch/assign', [
            'rider_id' => $rOnlineId,
            'order_id' => $order1,
            'reason' => 'Manual dispatch test',
        ]);
        $assignRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.rider_id', $rOnlineId);

        $assignedBatchId = (int) $assignRes->json('data.batch_id');
        $this->cleanup['batch_ids'][] = $assignedBatchId;

        $this->assertSame('accepted', DB::table('deliveries')->where('order_id', $order1)->value('delivery_status'));
        $this->assertSame($rOnlineId, (int) DB::table('deliveries')->where('order_id', $order1)->value('rider_id'));
        $this->assertSame(1, DB::table('audit_logs')->where('entity_type', 'delivery_batches')->where('entity_id', (string) $assignedBatchId)->where('action', 'admin_delivery_assigned')->count());
        $this->assertSame(1, DB::table('notifications')->where('user_id', $rOnlineUser->user_id)->where('type', 'admin_delivery_assigned')->where('related_entity_id', $assignedBatchId)->count());

        // Duplicate assignment to same busy rider or same order fails
        $order2 = $this->createReadyOrder($cust->user_id, $rest, $addr, $now->subMinutes(2));
        $this->actingAs($admin)->postJson('/api/admin/dispatch/assign', ['rider_id' => $rOnlineId, 'order_id' => $order2])->assertStatus(409)->assertJsonPath('code', 'RIDER_BUSY');

        $r2User = $this->createUser('customer');
        $r2Id = $this->createOnlineRiderWithGps($r2User, $cityId, 8.4802, 124.6352, $now);
        $this->actingAs($admin)->postJson('/api/admin/dispatch/assign', ['rider_id' => $r2Id, 'order_id' => $order1])->assertStatus(409)->assertJsonPath('code', 'ORDER_ALREADY_ASSIGNED');
    }

    public function test_delivery_reassignment_history_siblings_picked_up_and_version(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');
        $admin = $this->createUser('admin');
        $owner = $this->createUser('customer');
        $rest1 = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $rest2 = $this->createRestaurant($owner->user_id, $barangayId, 8.4820, 124.6370);
        $cust = $this->createUser('customer');
        $addr = $this->createAddress($barangayId, 8.4840, 124.6390);

        $r1User = $this->createUser('customer');
        $r1Id = $this->createOnlineRiderWithGps($r1User, $cityId, 8.4800, 124.6350, $now);
        $r2User = $this->createUser('customer');
        $r2Id = $this->createOnlineRiderWithGps($r2User, $cityId, 8.4805, 124.6355, $now);

        $order1 = $this->createReadyOrder($cust->user_id, $rest1, $addr, $now->subMinutes(8));
        $order2 = $this->createReadyOrder($cust->user_id, $rest2, $addr, $now->subMinutes(7));
        $oldBatchId = $this->createAcceptedBatch($cityId, $r1Id, [
            ['order_id' => $order1, 'pickup_seq' => 1, 'dropoff_seq' => 3],
            ['order_id' => $order2, 'pickup_seq' => 2, 'dropoff_seq' => 4],
        ]);

        // Stale route version rejected
        $this->actingAs($admin)->postJson("/api/admin/dispatch/deliveries/{$order1}/reassign", [
            'rider_id' => $r2Id,
            'reason' => 'Stale check',
            'expected_route_version' => 99,
        ])->assertStatus(409)->assertJsonPath('code', 'ROUTE_VERSION_CHANGED');

        // Reassign order1 to r2 -> preserves old delivery as cancelled history, keeps order2 on oldBatchId
        $res = $this->actingAs($admin)->postJson("/api/admin/dispatch/deliveries/{$order1}/reassign", [
            'rider_id' => $r2Id,
            'reason' => 'Rebalance workload',
            'expected_route_version' => 1,
        ]);
        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.old_batch_id', $oldBatchId)
            ->assertJsonPath('data.old_batch_route_version', 2)
            ->assertJsonPath('data.new_rider_id', $r2Id);

        $newBatchId = (int) $res->json('data.new_batch_id');
        $this->cleanup['batch_ids'][] = $newBatchId;

        $this->assertSame(2, DB::table('deliveries')->where('order_id', $order1)->count());
        $this->assertSame('cancelled', DB::table('deliveries')->where('order_id', $order1)->where('batch_id', $oldBatchId)->value('delivery_status'));
        $this->assertSame('accepted', DB::table('deliveries')->where('order_id', $order1)->where('batch_id', $newBatchId)->value('delivery_status'));
        $this->assertSame('accepted', DB::table('deliveries')->where('order_id', $order2)->where('batch_id', $oldBatchId)->value('delivery_status'));
        $this->assertSame(2, (int) DB::table('delivery_batches')->where('batch_id', $oldBatchId)->value('current_stop_seq'));
        $this->assertSame(2, (int) DB::table('delivery_batches')->where('batch_id', $oldBatchId)->value('route_version'));

        $this->assertSame(1, DB::table('notifications')->where('user_id', $r1User->user_id)->where('type', 'delivery_reassigned')->where('related_entity_id', $order1)->count());
        $this->assertSame(1, DB::table('notifications')->where('user_id', $r2User->user_id)->where('type', 'admin_delivery_assigned')->where('related_entity_id', $newBatchId)->count());

        // Picked-up delivery reassignment rejected
        $r3User = $this->createUser('customer');
        $r3Id = $this->createOnlineRiderWithGps($r3User, $cityId, 8.4809, 124.6359, $now);
        DB::table('deliveries')->where('order_id', $order1)->where('batch_id', $newBatchId)->update(['delivery_status' => 'picked_up']);
        $this->actingAs($admin)->postJson("/api/admin/dispatch/deliveries/{$order1}/reassign", [
            'rider_id' => $r3Id,
            'reason' => 'Cannot move hot food',
            'expected_route_version' => 1,
        ])->assertStatus(409)->assertJsonPath('code', 'PICKED_UP_REASSIGNMENT_UNSUPPORTED');

        // Emergency-paused batch reassignment rejected
        DB::table('delivery_batches')->where('batch_id', $oldBatchId)->update(['batch_status' => 'paused_emergency']);
        $this->actingAs($admin)->postJson("/api/admin/dispatch/deliveries/{$order2}/reassign", [
            'rider_id' => $r3Id,
            'reason' => 'Paused test',
            'expected_route_version' => 2,
        ])->assertStatus(409)->assertJsonPath('code', 'BATCH_PAUSED_EMERGENCY');
    }

    public function test_concurrency_two_admins_assign_same_delivery(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');
        $admin = $this->createUser('admin');
        $owner = $this->createUser('customer');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $cust = $this->createUser('customer');
        $addr = $this->createAddress($barangayId, 8.4840, 124.6390);
        $orderId = $this->createReadyOrder($cust->user_id, $rest, $addr, $now->subMinutes(4));

        $r1User = $this->createUser('customer');
        $r1Id = $this->createOnlineRiderWithGps($r1User, $cityId, 8.4800, 124.6350, $now, true);
        $r2User = $this->createUser('customer');
        $r2Id = $this->createOnlineRiderWithGps($r2User, $cityId, 8.4805, 124.6355, $now, true);

        $codeA = <<<'PHP'
$admin = \App\Models\User::findOrFail((int) $argv[3]);
$riderId = (int) $argv[4];
$orderId = (int) $argv[5];
$acq = $argv[1];
$rel = $argv[2];
$held = false;
\Illuminate\Support\Facades\DB::listen(function ($q) use (&$held, $acq, $rel, $cid): void {
    $s = strtolower($q->sql);
    if (! $held && str_contains($s, 'orders') && str_contains($s, 'for update')) {
        $held = true;
        file_put_contents($acq, json_encode(['mysql_thread_id' => $cid]));
        $dl = microtime(true) + 20.0;
        while (! file_exists($rel)) {
            if (microtime(true) > $dl) { throw new \RuntimeException('Timeout'); }
            usleep(20000);
        }
    }
});
$res = app(\App\Features\Admin\Services\AdminDispatchService::class)->assign(
    $admin,
    ['rider_id' => $riderId, 'order_id' => $orderId],
    \Illuminate\Http\Request::create('/api/admin/dispatch/assign', 'POST')
);
echo 'ASSIGN_A:' . $res['batch_id'] . "\n";
PHP;

        $codeB = <<<'PHP'
$admin = \App\Models\User::findOrFail((int) $argv[2]);
$riderId = (int) $argv[3];
$orderId = (int) $argv[4];
file_put_contents($argv[1], json_encode(['mysql_thread_id' => $cid]));
try {
    app(\App\Features\Admin\Services\AdminDispatchService::class)->assign(
        $admin,
        ['rider_id' => $riderId, 'order_id' => $orderId],
        \Illuminate\Http\Request::create('/api/admin/dispatch/assign', 'POST')
    );
    echo "ASSIGN_B_OK\n";
} catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
    $p = json_decode((string) $e->getResponse()->getContent(), true);
    echo 'REJECT_B:' . $e->getResponse()->getStatusCode() . ':' . ($p['code'] ?? 'ERR') . "\n";
}
PHP;

        [$outA, $outB] = $this->runTwoConnectionLockRace(
            $codeA,
            [(string) $admin->user_id, (string) $r1Id, (string) $orderId],
            $codeB,
            [(string) $admin->user_id, (string) $r2Id, (string) $orderId]
        );

        $this->assertStringStartsWith('ASSIGN_A:', trim($outA));
        $this->assertSame('REJECT_B:409:ORDER_ALREADY_ASSIGNED', trim($outB));
        $this->assertSame(1, DB::table('deliveries')->where('order_id', $orderId)->where('delivery_status', 'accepted')->count());
    }

    public function test_concurrency_two_admins_assign_same_rider(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');
        $admin = $this->createUser('admin');
        $owner = $this->createUser('customer');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $cust = $this->createUser('customer');
        $addr = $this->createAddress($barangayId, 8.4840, 124.6390);
        $order1 = $this->createReadyOrder($cust->user_id, $rest, $addr, $now->subMinutes(5));
        $order2 = $this->createReadyOrder($cust->user_id, $rest, $addr, $now->subMinutes(4));

        $r1User = $this->createUser('customer');
        $r1Id = $this->createOnlineRiderWithGps($r1User, $cityId, 8.4800, 124.6350, $now, true);

        $codeA = <<<'PHP'
$admin = \App\Models\User::findOrFail((int) $argv[3]);
$riderId = (int) $argv[4];
$orderId = (int) $argv[5];
$acq = $argv[1];
$rel = $argv[2];
$held = false;
\Illuminate\Support\Facades\DB::listen(function ($q) use (&$held, $acq, $rel, $cid): void {
    $s = strtolower($q->sql);
    if (! $held && str_contains($s, 'riders') && str_contains($s, 'for update')) {
        $held = true;
        file_put_contents($acq, json_encode(['mysql_thread_id' => $cid]));
        $dl = microtime(true) + 20.0;
        while (! file_exists($rel)) {
            if (microtime(true) > $dl) { throw new \RuntimeException('Timeout'); }
            usleep(20000);
        }
    }
});
$res = app(\App\Features\Admin\Services\AdminDispatchService::class)->assign(
    $admin,
    ['rider_id' => $riderId, 'order_id' => $orderId],
    \Illuminate\Http\Request::create('/api/admin/dispatch/assign', 'POST')
);
echo 'ASSIGN_A:' . $res['batch_id'] . "\n";
PHP;

        $codeB = <<<'PHP'
$admin = \App\Models\User::findOrFail((int) $argv[2]);
$riderId = (int) $argv[3];
$orderId = (int) $argv[4];
file_put_contents($argv[1], json_encode(['mysql_thread_id' => $cid]));
try {
    app(\App\Features\Admin\Services\AdminDispatchService::class)->assign(
        $admin,
        ['rider_id' => $riderId, 'order_id' => $orderId],
        \Illuminate\Http\Request::create('/api/admin/dispatch/assign', 'POST')
    );
    echo "ASSIGN_B_OK\n";
} catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
    $p = json_decode((string) $e->getResponse()->getContent(), true);
    echo 'REJECT_B:' . $e->getResponse()->getStatusCode() . ':' . ($p['code'] ?? 'ERR') . "\n";
}
PHP;

        [$outA, $outB] = $this->runTwoConnectionLockRace(
            $codeA,
            [(string) $admin->user_id, (string) $r1Id, (string) $order1],
            $codeB,
            [(string) $admin->user_id, (string) $r1Id, (string) $order2]
        );

        $this->assertStringStartsWith('ASSIGN_A:', trim($outA));
        $this->assertSame('REJECT_B:409:RIDER_BUSY', trim($outB));
        $this->assertSame(1, DB::table('delivery_batches')->where('active_rider_key', $r1Id)->count());
    }

    public function test_concurrency_manual_assign_vs_offer_acceptance(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');
        $admin = $this->createUser('admin');
        app(PlatformSettingsService::class)->updateRiderOperationsSettings($admin, ['auto_batch_enabled' => true], 'R4B offer race');

        $rOfferUser = $this->createUser('customer');
        $rOfferId = $this->createOnlineRiderWithGps($rOfferUser, $cityId, 8.4809, 124.6359, $now, true);
        $rAdminUser = $this->createUser('customer');
        $rAdminId = $this->createOnlineRiderWithGps($rAdminUser, $cityId, 8.4700, 124.6250, $now, true);

        $owner = $this->createUser('customer');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $cust = $this->createUser('customer');
        $addr = $this->createAddress($barangayId, 8.4840, 124.6390);
        $this->createReadyOrder($cust->user_id, $rest, $addr, $now->subMinutes(4));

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
            if (microtime(true) > $dl) { throw new \RuntimeException('Timeout'); }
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
echo 'WIN_ACCEPT:' . $res['batch_id'] . "\n";
PHP;

        $codeB = <<<'PHP'
$admin = \App\Models\User::findOrFail((int) $argv[2]);
$riderId = (int) $argv[3];
$batchId = (int) $argv[4];
file_put_contents($argv[1], json_encode(['mysql_thread_id' => $cid]));
try {
    app(\App\Features\Admin\Services\AdminDispatchService::class)->assign(
        $admin,
        ['rider_id' => $riderId, 'batch_id' => $batchId],
        \Illuminate\Http\Request::create('/api/admin/dispatch/assign', 'POST')
    );
    echo "ASSIGN_B_OK\n";
} catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
    $p = json_decode((string) $e->getResponse()->getContent(), true);
    echo 'REJECT_B:' . $e->getResponse()->getStatusCode() . ':' . ($p['code'] ?? 'ERR') . "\n";
}
PHP;

        [$outA, $outB] = $this->runTwoConnectionLockRace(
            $codeA,
            [(string) $rOfferUser->user_id, (string) $batchId, $now->toIso8601String()],
            $codeB,
            [(string) $admin->user_id, (string) $rAdminId, (string) $batchId]
        );

        $this->assertStringStartsWith('WIN_ACCEPT:', trim($outA));
        $this->assertSame('REJECT_B:409:BATCH_NOT_ASSIGNABLE', trim($outB));
        $this->assertSame($rOfferId, (int) DB::table('delivery_batches')->where('batch_id', $batchId)->value('rider_id'));
    }

    public function test_concurrency_reassign_vs_pickup_verification(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');
        $admin = $this->createUser('admin');
        $r1User = $this->createUser('customer');
        $r1Id = $this->createOnlineRiderWithGps($r1User, $cityId, 8.4800, 124.6350, $now, true);
        $r2User = $this->createUser('customer');
        $r2Id = $this->createOnlineRiderWithGps($r2User, $cityId, 8.4805, 124.6355, $now, true);

        $owner = $this->createUser('customer');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $cust = $this->createUser('customer');
        $addr = $this->createAddress($barangayId, 8.4840, 124.6390);
        $orderId = $this->createReadyOrder($cust->user_id, $rest, $addr, $now->subMinutes(5));
        $batchId = $this->createAcceptedBatch($cityId, $r1Id, [['order_id' => $orderId, 'pickup_seq' => 1, 'dropoff_seq' => 2]]);
        DB::table('deliveries')->where('order_id', $orderId)->update(['pickup_arrived_at' => $now->subMinute()->toDateTimeString()]);
        $pickupCode = app(VerificationCodeService::class)->derivePickupCode($orderId);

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
            if (microtime(true) > $dl) { throw new \RuntimeException('Timeout'); }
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
$newRiderId = (int) $argv[4];
file_put_contents($argv[1], json_encode(['mysql_thread_id' => $cid]));
try {
    app(\App\Features\Admin\Services\AdminDispatchService::class)->reassignDelivery(
        $admin,
        $orderId,
        ['rider_id' => $newRiderId, 'reason' => 'Race test', 'expected_route_version' => 1],
        \Illuminate\Http\Request::create("/api/admin/dispatch/deliveries/{$orderId}/reassign", 'POST')
    );
    echo "REASSIGN_OK\n";
} catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
    $p = json_decode((string) $e->getResponse()->getContent(), true);
    echo 'REJECT_B:' . $e->getResponse()->getStatusCode() . ':' . ($p['code'] ?? 'ERR') . "\n";
}
PHP;

        [$outA, $outB] = $this->runTwoConnectionLockRace(
            $codeA,
            [(string) $r1User->user_id, (string) $orderId, $pickupCode],
            $codeB,
            [(string) $admin->user_id, (string) $orderId, (string) $r2Id]
        );

        $this->assertSame('PICKED_UP', trim($outA));
        $this->assertSame('REJECT_B:409:PICKED_UP_REASSIGNMENT_UNSUPPORTED', trim($outB));
        $this->assertSame('picked_up', DB::table('deliveries')->where('order_id', $orderId)->value('delivery_status'));
    }

    public function test_concurrency_reassign_vs_admin_cancellation(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');
        $admin = $this->createUser('admin');
        $r1User = $this->createUser('customer');
        $r1Id = $this->createOnlineRiderWithGps($r1User, $cityId, 8.4800, 124.6350, $now, true);
        $r2User = $this->createUser('customer');
        $r2Id = $this->createOnlineRiderWithGps($r2User, $cityId, 8.4805, 124.6355, $now, true);

        $owner = $this->createUser('customer');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $cust = $this->createUser('customer');
        $addr = $this->createAddress($barangayId, 8.4840, 124.6390);
        $orderId = $this->createReadyOrder($cust->user_id, $rest, $addr, $now->subMinutes(5));
        $this->createAcceptedBatch($cityId, $r1Id, [['order_id' => $orderId, 'pickup_seq' => 1, 'dropoff_seq' => 2]]);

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
            if (microtime(true) > $dl) { throw new \RuntimeException('Timeout'); }
            usleep(20000);
        }
    }
});
app(\App\Features\Admin\Services\AdminOrderService::class)->cancelOrder(
    $orderId,
    'R4B cancel vs reassign',
    'r4b-cancel-' . $orderId,
    $admin,
    \Illuminate\Http\Request::create("/api/admin/orders/{$orderId}/cancel", 'POST')
);
echo "CANCELLED\n";
PHP;

        $codeB = <<<'PHP'
$admin = \App\Models\User::findOrFail((int) $argv[2]);
$orderId = (int) $argv[3];
$newRiderId = (int) $argv[4];
file_put_contents($argv[1], json_encode(['mysql_thread_id' => $cid]));
try {
    app(\App\Features\Admin\Services\AdminDispatchService::class)->reassignDelivery(
        $admin,
        $orderId,
        ['rider_id' => $newRiderId, 'reason' => 'Race cancel', 'expected_route_version' => 1],
        \Illuminate\Http\Request::create("/api/admin/dispatch/deliveries/{$orderId}/reassign", 'POST')
    );
    echo "REASSIGN_OK\n";
} catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
    $p = json_decode((string) $e->getResponse()->getContent(), true);
    echo 'REJECT_B:' . $e->getResponse()->getStatusCode() . ':' . ($p['code'] ?? 'ERR') . "\n";
}
PHP;

        [$outA, $outB] = $this->runTwoConnectionLockRace(
            $codeA,
            [(string) $admin->user_id, (string) $orderId],
            $codeB,
            [(string) $admin->user_id, (string) $orderId, (string) $r2Id]
        );

        $this->assertSame('CANCELLED', trim($outA));
        $this->assertSame('REJECT_B:409:ORDER_TERMINAL', trim($outB));
        $this->assertSame('cancelled', DB::table('orders')->where('order_id', $orderId)->value('order_status'));
        $this->assertSame(0, DB::table('delivery_batches')->where('active_rider_key', $r2Id)->count());
    }

    /**
     * @param  list<string>  $argsA
     * @param  list<string>  $argsB
     * @return array{string, string}
     */
    private function runTwoConnectionLockRace(string $bodyA, array $argsA, string $bodyB, array $argsB): array
    {
        $uid = uniqid('r4b_', true);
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
            $wDl = microtime(true) + 18.0;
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
            'username' => 'r4b_'.uniqid(),
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => 'r4b_'.uniqid().'@example.com',
            'password_hash' => Hash::make('Secret123!'),
            'user_role' => $role,
            'account_status' => 'active',
        ]);
        $this->cleanup['user_ids'][] = $id;

        return User::query()->findOrFail($id);
    }

    private function createRiderOnly(User $user, int $cityId, string $vehicleType = 'bicycle'): int
    {
        $rid = (int) DB::table('riders')->insertGetId([
            'user_id' => $user->user_id,
            'vehicle_type' => $vehicleType,
            'emergency_contact_name' => 'Contact',
            'emergency_contact_relationship' => 'parent',
            'emergency_contact_phone' => '09170000048',
            'base_city_id' => $cityId,
            'rider_status' => 'active',
        ]);
        $this->cleanup['rider_ids'][] = $rid;

        return $rid;
    }

    private function createOnlineRiderWithGps(User $user, int $cityId, float $lat, float $lng, CarbonImmutable $now, bool $useFileCache = false): int
    {
        $rid = $this->createRiderOnly($user, $cityId, 'bicycle');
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
            'street' => '123 R4B St',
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
            'restaurant_name' => 'R4B Kitchen '.uniqid(),
            'business_type' => 'restaurant',
            'ownership_structure' => 'sole_proprietorship',
            'contact_phone' => '09171112248',
            'business_email' => 'r4b_biz_'.uniqid().'@example.com',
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
            'idempotency_key' => 'CHK-R4B-'.uniqid(),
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
            'restaurant_name' => 'R4B Kitchen',
            'customer_name' => 'Customer',
            'order_reference' => 'ORD-R4B-'.uniqid(),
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

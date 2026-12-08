<?php

namespace Tests\Feature;

use App\Features\Reviews\Services\PlatformSettingsService;
use App\Features\Riders\Exceptions\DispatchConflictException;
use App\Features\Riders\Services\AdminDispatchService;
use App\Features\Riders\Services\DispatchOfferService;
use App\Features\Riders\Services\RiderCodExposureService;
use App\Features\Riders\Services\RiderService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Process\Process;
use Tests\Concerns\RunsTwoConnectionLockRace;
use Tests\TestCase;

class RiderPhaseR5CodExposureCapTest extends TestCase
{
    use RunsTwoConnectionLockRace;

    private array $cleanup = [
        'order_items_order_ids' => [],
        'delivery_ids' => [],
        'order_ids' => [],
        'payment_ids' => [],
        'checkout_ids' => [],
        'batch_ids' => [],
        'restaurant_ids' => [],
        'address_ids' => [],
        'rider_ids' => [],
        'user_ids' => [],
    ];

    /** @var array<string, mixed> */
    private array $originalSettings = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('salo_test', DB::selectOne('SELECT DATABASE() AS db')->db);

        $keys = [
            'riders.base_pay',
            'riders.base_distance_km',
            'riders.per_extra_km_pay',
            'riders.max_pay',
            'riders.max_cod_cash_on_hand',
            'dispatch.enforce_rider_schedule',
            'dispatch.auto_batch_enabled',
        ];
        $existing = DB::table('platform_settings')->whereIn('setting_key', $keys)->get()->keyBy('setting_key');
        foreach ($keys as $k) {
            $this->originalSettings[$k] = $existing->get($k);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->originalSettings as $key => $row) {
            if ($row === null) {
                DB::table('platform_settings')->where('setting_key', $key)->delete();
            } else {
                DB::table('platform_settings')->updateOrInsert(
                    ['setting_key' => $key],
                    [
                        'setting_value' => $row->setting_value,
                        'value_type' => $row->value_type,
                        'setting_group' => $row->setting_group,
                        'description' => $row->description,
                        'updated_by' => $row->updated_by,
                        'updated_at' => $row->updated_at,
                    ]
                );
            }
        }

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
        if ($this->cleanup['payment_ids'] !== []) {
            DB::table('payment_allocations')->whereIn('payment_id', $this->cleanup['payment_ids'])->delete();
            DB::table('payments')->whereIn('payment_id', $this->cleanup['payment_ids'])->delete();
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

    public function test_default_and_configured_cod_cap_settings_and_authorization(): void
    {
        $admin = $this->createUser('admin');
        $customer = $this->createUser('customer');

        DB::table('platform_settings')->where('setting_key', 'riders.max_cod_cash_on_hand')->delete();

        $this->actingAs($admin)->getJson('/api/admin/config/rider-operations')
            ->assertOk()
            ->assertJsonPath('data.max_cod_cash_on_hand', 3000)
            ->assertJsonPath('data.max_cod_cash_on_hand_formatted', '3000.00');

        $this->actingAs($customer)->putJson('/api/admin/config/rider-operations', [
            'max_cod_cash_on_hand' => '5000.00',
            'reason' => 'Unauthorized attempt',
        ])->assertStatus(403);

        $this->actingAs($admin)->putJson('/api/admin/config/rider-operations', [
            'max_cod_cash_on_hand' => '-10.00',
            'reason' => 'Invalid negative cap',
        ])->assertStatus(422);

        $this->actingAs($admin)->putJson('/api/admin/config/rider-operations', [
            'max_cod_cash_on_hand' => '4500.50',
            'reason' => 'Raise COD cap for holiday weekend',
        ])->assertOk()
            ->assertJsonPath('data.max_cod_cash_on_hand', 4500.5)
            ->assertJsonPath('data.max_cod_cash_on_hand_formatted', '4500.50');

        $this->assertSame(
            '4500.50',
            DB::table('platform_settings')->where('setting_key', 'riders.max_cod_cash_on_hand')->value('setting_value')
        );
        $this->assertSame(450050, app(RiderCodExposureService::class)->getMaxCodCashOnHandCents());
    }

    public function test_cod_exposure_accounting_across_all_delivery_and_remittance_states(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');

        $riderUser = $this->createUser('customer');
        $riderId = $this->createOnlineRiderWithGps($riderUser, $cityId, 8.4800, 124.6350, $now);
        $otherRiderUser = $this->createUser('customer');
        $otherRiderId = $this->createOnlineRiderWithGps($otherRiderUser, $cityId, 8.4800, 124.6350, $now);

        $owner = $this->createUser('customer');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $cust = $this->createUser('customer');

        // 1. Active uncollected COD delivery (accepted, cash, pending) -> +500.25
        $oActive = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 500.25, 'cash', 'pending', 'out_for_delivery');
        $this->createDeliveryRow($oActive, null, $riderId, 'accepted');

        // 2. Delivered pending remittance -> +400.00
        $oPendingRemit = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 400.00, 'cash', 'paid', 'delivered');
        $this->createDeliveryRow($oPendingRemit, null, $riderId, 'delivered', 400.00, 'pending');

        // 3. Delivered submitted remittance -> +300.50
        $oSubmitted = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 300.50, 'cash', 'paid', 'delivered');
        $this->createDeliveryRow($oSubmitted, null, $riderId, 'delivered', 300.50, 'submitted');

        // 4. Delivered discrepancy remittance -> +200.25
        $oDiscrepancy = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 200.25, 'cash', 'paid', 'delivered');
        $this->createDeliveryRow($oDiscrepancy, null, $riderId, 'delivered', 200.25, 'discrepancy');

        // 5. Delivered confirmed remittance -> +0.00 (excluded)
        $oConfirmed = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 900.00, 'cash', 'paid', 'delivered');
        $this->createDeliveryRow($oConfirmed, null, $riderId, 'delivered', 900.00, 'confirmed');

        // 6. Online-paid (gcash / e_wallet) active and delivered -> +0.00
        $oOnlineActive = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 1200.00, 'e_wallet', 'paid', 'out_for_delivery', 'gcash');
        $this->createDeliveryRow($oOnlineActive, null, $riderId, 'picked_up', null, 'not_applicable');

        // 7. Cancelled & failed COD deliveries -> +0.00
        $oCancelled = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 750.00, 'cash', 'pending', 'cancelled');
        $this->createDeliveryRow($oCancelled, null, $riderId, 'cancelled');
        $oFailed = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 650.00, 'cash', 'pending', 'failed');
        $this->createDeliveryRow($oFailed, null, $riderId, 'failed');

        // 8. Reassigned away (cancelled row on rider 1, active on rider 2) -> +0.00 on rider 1
        $oReassigned = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 800.00, 'cash', 'pending', 'ready');
        $this->createDeliveryRow($oReassigned, null, $riderId, 'cancelled');
        $this->createDeliveryRow($oReassigned, null, $otherRiderId, 'accepted');

        $svc = app(RiderCodExposureService::class);
        // Expected: 500.25 + 400.00 + 300.50 + 200.25 = 1401.00 (140100 cents)
        $this->assertSame(140100, $svc->calculateRiderExposureCents($riderId));
        $this->assertSame(80000, $svc->calculateRiderExposureCents($otherRiderId));

        // Mixed COD + online batch sums COD only
        $this->assertSame(50025, $svc->calculateOrdersCodCents([$oActive, $oOnlineActive]));
    }

    public function test_candidate_filtering_excludes_over_cap_riders_but_keeps_online_batches_eligible(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');

        $rider1User = $this->createUser('customer');
        $rider1Id = $this->createOnlineRiderWithGps($rider1User, $cityId, 8.4800, 124.6350, $now);
        $rider2User = $this->createUser('customer');
        $rider2Id = $this->createOnlineRiderWithGps($rider2User, $cityId, 8.4805, 124.6355, $now);

        $owner = $this->createUser('customer');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $cust = $this->createUser('customer');

        // Put rider1 at 2,600.00 unconfirmed COD exposure (default cap 3,000.00)
        $oExisting = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 2600.00, 'cash', 'paid', 'delivered');
        $this->createDeliveryRow($oExisting, null, $rider1Id, 'delivered', 2600.00, 'pending');

        $codOrder = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 500.00, 'cash', 'pending', 'ready');
        $onlineOrder = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 1500.00, 'e_wallet', 'paid', 'ready', 'gcash');

        $batchCodId = $this->createBatchRow(null, $cityId, 'building', 'building', $now);
        $batchCod = DB::table('delivery_batches')->where('batch_id', $batchCodId)->first();
        $codRow = DB::table('orders as o')
            ->join('restaurants as r', 'r.restaurant_id', '=', 'o.restaurant_id')
            ->join('addresses as ra', 'ra.address_id', '=', 'r.address_id')
            ->join('addresses as da', 'da.address_id', '=', 'o.delivery_address_id')
            ->where('o.order_id', $codOrder)
            ->select(['o.*', 'ra.latitude as pickup_lat', 'ra.longitude as pickup_lng', 'da.latitude as dropoff_lat', 'da.longitude as dropoff_lng'])
            ->first();

        $dispatch = app(DispatchOfferService::class);
        $codCandidates = $dispatch->findEligibleRiderCandidates($batchCod, [$codRow], $now);
        $codRiderIds = array_column($codCandidates, 'rider_id');
        $this->assertNotContains($rider1Id, $codRiderIds);
        $this->assertContains($rider2Id, $codRiderIds);

        // Online-only order keeps rider1 eligible
        $batchOnlineId = $this->createBatchRow(null, $cityId, 'building', 'building', $now);
        $batchOnline = DB::table('delivery_batches')->where('batch_id', $batchOnlineId)->first();
        $onlineRow = DB::table('orders as o')
            ->join('restaurants as r', 'r.restaurant_id', '=', 'o.restaurant_id')
            ->join('addresses as ra', 'ra.address_id', '=', 'r.address_id')
            ->join('addresses as da', 'da.address_id', '=', 'o.delivery_address_id')
            ->where('o.order_id', $onlineOrder)
            ->select(['o.*', 'ra.latitude as pickup_lat', 'ra.longitude as pickup_lng', 'da.latitude as dropoff_lat', 'da.longitude as dropoff_lng'])
            ->first();

        $onlineCandidates = $dispatch->findEligibleRiderCandidates($batchOnline, [$onlineRow], $now);
        $onlineRiderIds = array_column($onlineCandidates, 'rider_id');
        $this->assertContains($rider1Id, $onlineRiderIds);
        $this->assertContains($rider2Id, $onlineRiderIds);
    }

    public function test_normal_and_urgent_pool_acceptance_enforce_exact_cap_and_one_centavo_over(): void
    {
        $admin = $this->createUser('admin');
        app(PlatformSettingsService::class)->updateRiderOperationsSettings(
            $admin,
            ['auto_batch_enabled' => true],
            'Enable auto batch for R5B test'
        );

        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');

        $rider1User = $this->createUser('customer');
        $rider1Id = $this->createOnlineRiderWithGps($rider1User, $cityId, 8.4800, 124.6350, $now);
        $rider2User = $this->createUser('customer');
        $rider2Id = $this->createOnlineRiderWithGps($rider2User, $cityId, 8.4800, 124.6350, $now);

        $owner = $this->createUser('customer');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $cust = $this->createUser('customer');

        // Rider 1 at 2,500.00 exposure
        $r1Prev = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 2500.00, 'cash', 'paid', 'delivered');
        $this->createDeliveryRow($r1Prev, null, $rider1Id, 'delivered', 2500.00, 'submitted');

        // Direct offer 500.01 -> 1 centavo over 3,000.00 -> 409 COD_CASH_CAP_EXCEEDED
        $overOrder = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 500.01, 'cash', 'pending', 'ready');
        $overBatchId = $this->createBatchRow($rider1Id, $cityId, 'offered', 'offered', $now, $now->addSeconds(45));
        $this->createDeliveryRow($overOrder, $overBatchId, $rider1Id, 'offered', null, 'not_applicable', 1, 2);

        $this->actingAs($rider1User)->postJson("/api/rider/batches/{$overBatchId}/accept")
            ->assertStatus(409)
            ->assertJsonPath('code', 'COD_CASH_CAP_EXCEEDED');

        // Release overBatchId so rider1 can receive the next offered batch (uk_delivery_batches_active_rider)
        DB::table('delivery_batches')->where('batch_id', $overBatchId)->update([
            'batch_status' => 'cancelled',
            'dispatch_state' => 'closed',
            'rider_id' => null,
        ]);

        // Exact 500.00 -> 2,500 + 500 = 3,000.00 -> succeeds
        $exactOrder = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 500.00, 'cash', 'pending', 'ready');
        $exactBatchId = $this->createBatchRow($rider1Id, $cityId, 'offered', 'offered', $now, $now->addSeconds(45));
        $this->createDeliveryRow($exactOrder, $exactBatchId, $rider1Id, 'offered', null, 'not_applicable', 1, 2);

        $this->actingAs($rider1User)->postJson("/api/rider/batches/{$exactBatchId}/accept")
            ->assertOk();

        // Rider 2 at 2,600.00 exposure -> urgent pool 500.00 fails, 400.00 succeeds
        $r2Prev = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 2600.00, 'cash', 'paid', 'delivered');
        $this->createDeliveryRow($r2Prev, null, $rider2Id, 'delivered', 2600.00, 'discrepancy');

        $urgentOverOrder = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 500.00, 'cash', 'pending', 'ready');
        $urgentOverBatch = $this->createBatchRow(null, $cityId, 'offered', 'urgent_pool', $now);
        $this->createDeliveryRow($urgentOverOrder, $urgentOverBatch, null, 'pending_assignment', null, 'not_applicable', 1, 2);

        $this->actingAs($rider2User)->postJson("/api/rider/batches/{$urgentOverBatch}/accept")
            ->assertStatus(409)
            ->assertJsonPath('code', 'COD_CASH_CAP_EXCEEDED');

        $urgentOkOrder = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 400.00, 'cash', 'pending', 'ready');
        $urgentOkBatch = $this->createBatchRow(null, $cityId, 'offered', 'urgent_pool', $now);
        $this->createDeliveryRow($urgentOkOrder, $urgentOkBatch, null, 'pending_assignment', null, 'not_applicable', 1, 2);

        $this->actingAs($rider2User)->postJson("/api/rider/batches/{$urgentOkBatch}/accept")
            ->assertOk();
    }

    public function test_admin_assign_and_reassign_enforce_cap_without_override_and_without_double_count(): void
    {
        $admin = $this->createUser('admin');
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');

        $rider1User = $this->createUser('customer');
        $rider1Id = $this->createOnlineRiderWithGps($rider1User, $cityId, 8.4800, 124.6350, $now);
        $rider2User = $this->createUser('customer');
        $rider2Id = $this->createOnlineRiderWithGps($rider2User, $cityId, 8.4800, 124.6350, $now);

        $owner = $this->createUser('customer');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $cust = $this->createUser('customer');

        // Rider 1 at 2,600.00 exposure
        $r1Prev = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 2600.00, 'cash', 'paid', 'delivered');
        $this->createDeliveryRow($r1Prev, null, $rider1Id, 'delivered', 2600.00, 'pending');

        // 1. Admin manual batch assign (500.00 COD -> 3,100 > 3,000) rejected
        $batchOrder = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 500.00, 'cash', 'pending', 'ready');
        $buildingBatch = $this->createBatchRow(null, $cityId, 'building', 'building', $now);
        $this->createDeliveryRow($batchOrder, $buildingBatch, null, 'pending_assignment', null, 'not_applicable', 1, 2);

        $this->actingAs($admin)->postJson('/api/admin/dispatch/assign', [
            'batch_id' => $buildingBatch,
            'rider_id' => $rider1Id,
            'reason' => 'Manual batch assign over COD cap',
        ])->assertStatus(409)->assertJsonPath('code', 'COD_CASH_CAP_EXCEEDED');

        // 2. Admin manual single-order assign (500.00 COD) rejected
        $singleOrder = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 500.00, 'cash', 'pending', 'ready');
        $this->actingAs($admin)->postJson('/api/admin/dispatch/assign', [
            'order_id' => $singleOrder,
            'rider_id' => $rider1Id,
            'reason' => 'Manual single assign over COD cap',
        ])->assertStatus(409)->assertJsonPath('code', 'COD_CASH_CAP_EXCEEDED');

        // 3. Reassignment from Rider 2 (500.00 COD) to Rider 1 (2,600.00) rejected
        $r2Batch = $this->createBatchRow($rider2Id, $cityId, 'accepted', 'assigned', $now);
        $this->createDeliveryRow($singleOrder, $r2Batch, $rider2Id, 'accepted', null, 'not_applicable', 1, 2);

        $this->actingAs($admin)->postJson("/api/admin/dispatch/deliveries/{$singleOrder}/reassign", [
            'rider_id' => $rider1Id,
            'expected_route_version' => 1,
            'reason' => 'Reassign over COD cap',
        ])->assertStatus(409)->assertJsonPath('code', 'COD_CASH_CAP_EXCEEDED');

        // 4. Rider 1 reduces exposure to 2,500.00 and had a prior cancelled row for singleOrder -> reassign succeeds (no double-count)
        DB::table('deliveries')->where('order_id', $r1Prev)->update(['cod_amount_collected' => 2500.00]);
        $this->createDeliveryRow($singleOrder, null, $rider1Id, 'cancelled');

        $this->actingAs($admin)->postJson("/api/admin/dispatch/deliveries/{$singleOrder}/reassign", [
            'rider_id' => $rider1Id,
            'expected_route_version' => 1,
            'reason' => 'Reassign within exact COD cap',
        ])->assertOk();

        $svc = app(RiderCodExposureService::class);
        $this->assertSame(0, $svc->calculateRiderExposureCents($rider2Id));
        $this->assertSame(300000, $svc->calculateRiderExposureCents($rider1Id));
    }

    public function test_two_connection_concurrent_cap_checks_serialize_on_rider_lock(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');

        $riderUser = $this->createUser('customer');
        $riderId = $this->createOnlineRiderWithGps($riderUser, $cityId, 8.4800, 124.6350, $now);

        $owner = $this->createUser('customer');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $cust = $this->createUser('customer');

        // Rider at 2,000.00 exposure; two 600.00 orders individually pass (2,600 <= 3,000) but jointly exceed (3,200 > 3,000)
        $prevOrder = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 2000.00, 'cash', 'paid', 'delivered');
        $this->createDeliveryRow($prevOrder, null, $riderId, 'delivered', 2000.00, 'pending');

        $order1 = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 600.00, 'cash', 'pending', 'ready');
        $order2 = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 600.00, 'cash', 'pending', 'ready');

        $bodyA = <<<'PHP'
$riderId = (int) $argv[3];
$orderId = (int) $argv[4];
$acq = $argv[1];
$rel = $argv[2];
\Illuminate\Support\Facades\DB::transaction(function () use ($riderId, $orderId, $acq, $rel, $cid): void {
    \Illuminate\Support\Facades\DB::table('riders')->where('rider_id', $riderId)->lockForUpdate()->first();
    file_put_contents($acq, json_encode(['mysql_thread_id' => $cid]));
    $dl = microtime(true) + 35.0;
    while (! file_exists($rel)) {
        if (microtime(true) > $dl) { throw new \RuntimeException('Timeout waiting for release'); }
        usleep(20000);
    }
    app(\App\Features\Riders\Services\RiderCodExposureService::class)->assertWithinCap($riderId, [$orderId]);
    \Illuminate\Support\Facades\DB::table('deliveries')->insert([
        'order_id' => $orderId,
        'rider_id' => $riderId,
        'delivery_status' => 'accepted',
        'rider_compensation' => 35.00,
        'assigned_at' => now(),
        'accepted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
});
echo "A_ACCEPTED\n";
PHP;

        $bodyB = <<<'PHP'
$riderId = (int) $argv[2];
$orderId = (int) $argv[3];
file_put_contents($argv[1], json_encode(['mysql_thread_id' => $cid]));
try {
    \Illuminate\Support\Facades\DB::transaction(function () use ($riderId, $orderId): void {
        \Illuminate\Support\Facades\DB::table('riders')->where('rider_id', $riderId)->lockForUpdate()->first();
        app(\App\Features\Riders\Services\RiderCodExposureService::class)->assertWithinCap($riderId, [$orderId]);
        \Illuminate\Support\Facades\DB::table('deliveries')->insert([
            'order_id' => $orderId,
            'rider_id' => $riderId,
            'delivery_status' => 'accepted',
            'rider_compensation' => 35.00,
            'assigned_at' => now(),
            'accepted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });
    echo "B_ACCEPTED\n";
} catch (\App\Features\Riders\Exceptions\DispatchConflictException $e) {
    $data = $e->getResponse()->getData(true);
    echo 'B_REJECTED:'.($data['code'] ?? 'ERR')."\n";
}
PHP;

        [$outA, $outB] = $this->runTwoConnectionLockRace(
            $bodyA,
            [(string) $riderId, (string) $order1],
            $bodyB,
            [(string) $riderId, (string) $order2],
        );

        $this->assertStringContainsString('A_ACCEPTED', $outA);
        $this->assertStringContainsString('B_REJECTED:COD_CASH_CAP_EXCEEDED', $outB);
        $this->assertSame(260000, app(RiderCodExposureService::class)->calculateRiderExposureCents($riderId));
    }

    public function test_rider_dashboard_exposes_authenticated_rider_cod_exposure_and_cap_without_cross_rider_leak(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');

        $rider1User = $this->createUser('customer');
        $rider1Id = $this->createOnlineRiderWithGps($rider1User, $cityId, 8.4800, 124.6350, $now);
        $rider2User = $this->createUser('customer');
        $rider2Id = $this->createOnlineRiderWithGps($rider2User, $cityId, 8.4800, 124.6350, $now);

        $owner = $this->createUser('customer');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $cust = $this->createUser('customer');

        // Rider 1 has 1,250.00 exposure (active 500 + delivered pending 750)
        $r1Active = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 500.00, 'cash', 'pending', 'out_for_delivery');
        $this->createDeliveryRow($r1Active, null, $rider1Id, 'accepted');
        $r1Delivered = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 750.00, 'cash', 'paid', 'delivered');
        $this->createDeliveryRow($r1Delivered, null, $rider1Id, 'delivered', 750.00, 'pending');

        // Rider 2 has 2,900.00 exposure (must not leak into Rider 1's dashboard)
        $r2Delivered = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 2900.00, 'cash', 'paid', 'delivered');
        $this->createDeliveryRow($r2Delivered, null, $rider2Id, 'delivered', 2900.00, 'submitted');

        $this->actingAs($rider1User)->getJson('/api/rider/dashboard')
            ->assertOk()
            ->assertJsonPath('data.cod_exposure.current_exposure', 1250)
            ->assertJsonPath('data.cod_exposure.current_exposure_formatted', '1250.00')
            ->assertJsonPath('data.cod_exposure.max_cod_cash_on_hand', 3000)
            ->assertJsonPath('data.cod_exposure.remaining_capacity', 1750)
            ->assertJsonPath('data.cod_exposure.at_limit', false);

        $this->actingAs($rider2User)->getJson('/api/rider/dashboard')
            ->assertOk()
            ->assertJsonPath('data.cod_exposure.current_exposure', 2900)
            ->assertJsonPath('data.cod_exposure.remaining_capacity', 100);
    }

    public function test_admin_dispatch_board_exposes_per_rider_cod_exposure_without_cross_rider_leak(): void
    {
        $admin = $this->createUser('admin');
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');

        $rider1User = $this->createUser('customer');
        $rider1Id = $this->createOnlineRiderWithGps($rider1User, $cityId, 8.4800, 124.6350, $now);
        $rider2User = $this->createUser('customer');
        $rider2Id = $this->createOnlineRiderWithGps($rider2User, $cityId, 8.4800, 124.6350, $now);

        $owner = $this->createUser('customer');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $cust = $this->createUser('customer');

        $r1Order = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 950.00, 'cash', 'paid', 'delivered');
        $this->createDeliveryRow($r1Order, null, $rider1Id, 'delivered', 950.00, 'pending');

        $r2Order = $this->createOrderWithPayment($cust->user_id, $rest, $barangayId, 3000.00, 'cash', 'paid', 'delivered');
        $this->createDeliveryRow($r2Order, null, $rider2Id, 'delivered', 3000.00, 'submitted');

        $board = $this->actingAs($admin)->getJson("/api/admin/dispatch/board?zone_city_id={$cityId}")
            ->assertOk()
            ->json('data.online_riders');

        $byRider = collect($board)->keyBy('rider_id');
        $this->assertSame(950, $byRider[$rider1Id]['cod_exposure']['current_exposure']);
        $this->assertSame(2050, $byRider[$rider1Id]['cod_exposure']['remaining_capacity']);
        $this->assertFalse($byRider[$rider1Id]['cod_exposure']['at_limit']);

        $this->assertSame(3000, $byRider[$rider2Id]['cod_exposure']['current_exposure']);
        $this->assertSame(0, $byRider[$rider2Id]['cod_exposure']['remaining_capacity']);
        $this->assertTrue($byRider[$rider2Id]['cod_exposure']['at_limit']);
    }

    /**
     * @return array{int, int}
     */
    private function resolveCityAndBarangay(): array
    {
        $row = DB::table('barangays as b')
            ->join('cities as c', 'c.city_id', '=', 'b.city_id')
            ->select(['c.city_id', 'b.barangay_id'])
            ->first();

        $this->assertNotNull($row);

        return [(int) $row->city_id, (int) $row->barangay_id];
    }

    private function createUser(string $role): User
    {
        $userId = DB::table('users')->insertGetId([
            'username' => 'r5b_'.uniqid(),
            'first_name' => 'R5B',
            'last_name' => 'User',
            'email' => 'r5b_'.uniqid('', true).'@example.com',
            'phone_number' => '0917'.random_int(1000000, 9999999),
            'password_hash' => Hash::make('password123'),
            'user_role' => $role,
            'account_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->cleanup['user_ids'][] = $userId;

        return User::findOrFail($userId);
    }

    private function createOnlineRiderWithGps(User $user, int $cityId, float $lat, float $lng, CarbonImmutable $now): int
    {
        $riderId = DB::table('riders')->insertGetId([
            'user_id' => $user->user_id,
            'vehicle_type' => 'bicycle',
            'emergency_contact_name' => 'Contact',
            'emergency_contact_relationship' => 'parent',
            'emergency_contact_phone' => '09170000066',
            'rider_status' => 'active',
            'base_city_id' => $cityId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->cleanup['rider_ids'][] = $riderId;

        DB::table('rider_locations')->insert([
            'rider_id' => $riderId,
            'latitude' => $lat,
            'longitude' => $lng,
            'accuracy_meters' => 10.0,
            'recorded_at' => $now->toDateTimeString(),
            'created_at' => $now,
        ]);

        app(RiderService::class)->updateAvailability(
            $user,
            'online',
            Request::create('/api/rider/availability', 'PATCH'),
            $cityId
        );

        return $riderId;
    }

    private function createRestaurant(int $ownerUserId, int $barangayId, float $lat, float $lng): int
    {
        $addrId = DB::table('addresses')->insertGetId([
            'barangay_id' => $barangayId,
            'street' => 'Resto St '.random_int(1, 999),
            'latitude' => $lat,
            'longitude' => $lng,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->cleanup['address_ids'][] = $addrId;

        $restId = DB::table('restaurants')->insertGetId([
            'restaurant_name' => 'R5B Resto '.random_int(100, 999),
            'business_type' => 'restaurant',
            'ownership_structure' => 'sole_proprietorship',
            'contact_phone' => '09171112266',
            'business_email' => 'r5bresto_'.uniqid().'@example.com',
            'address_id' => $addrId,
            'offers_delivery' => 1,
            'offers_pickup' => 1,
            'offers_dine_in' => 0,
            'accepting_orders' => 1,
            'restaurant_status' => 'active',
            'is_published' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->cleanup['restaurant_ids'][] = $restId;

        DB::table('restaurant_owners')->insert([
            'restaurant_id' => $restId,
            'user_id' => $ownerUserId,
            'joined_at' => now(),
        ]);

        return $restId;
    }

    private function createOrderWithPayment(
        int $customerId,
        int $restaurantId,
        int $barangayId,
        float $amount,
        string $paymentMethod,
        string $paymentStatus,
        string $orderStatus,
        ?string $paymentChannel = null,
    ): int {
        $addrId = DB::table('addresses')->insertGetId([
            'barangay_id' => $barangayId,
            'street' => 'Drop St '.random_int(1, 999),
            'latitude' => 8.4850,
            'longitude' => 124.6400,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->cleanup['address_ids'][] = $addrId;

        $checkoutId = DB::table('checkouts')->insertGetId([
            'customer_id' => $customerId,
            'checkout_status' => 'pending',
            'total_amount' => $amount,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->cleanup['checkout_ids'][] = $checkoutId;

        $orderId = DB::table('orders')->insertGetId([
            'checkout_id' => $checkoutId,
            'restaurant_id' => $restaurantId,
            'customer_id' => $customerId,
            'restaurant_name' => 'R5B Resto',
            'customer_name' => 'R5B Customer',
            'order_reference' => 'ORD-R5B-'.uniqid(),
            'order_type' => 'delivery',
            'order_status' => $orderStatus,
            'delivery_address_id' => $addrId,
            'delivery_address_text' => 'Drop St, Test City',
            'delivery_latitude' => 8.4850,
            'delivery_longitude' => 124.6400,
            'subtotal_amount' => max(0, $amount - 49.00),
            'delivery_fee' => min($amount, 49.00),
            'total_amount' => $amount,
            'placed_at' => now(),
            'ready_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->cleanup['order_ids'][] = $orderId;
        $this->cleanup['order_items_order_ids'][] = $orderId;

        $paymentId = DB::table('payments')->insertGetId([
            'checkout_id' => $checkoutId,
            'customer_id' => $customerId,
            'payment_reference' => 'PAY-R5B-'.uniqid(),
            'payment_type' => 'payment',
            'payment_method' => $paymentMethod,
            'payment_channel' => $paymentChannel ?? ($paymentMethod === 'cash' ? 'cod' : $paymentMethod),
            'payment_status' => $paymentStatus,
            'amount' => $amount,
            'paid_at' => $paymentStatus === 'paid' ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->cleanup['payment_ids'][] = $paymentId;

        DB::table('payment_allocations')->insert([
            'payment_id' => $paymentId,
            'order_id' => $orderId,
            'allocation_type' => 'order_payment',
            'amount' => $amount,
            'created_at' => now(),
        ]);

        return $orderId;
    }

    private function createBatchRow(
        ?int $riderId,
        int $cityId,
        string $batchStatus,
        string $dispatchState,
        CarbonImmutable $now,
        ?CarbonImmutable $offerExpiresAt = null,
    ): int {
        $batchId = DB::table('delivery_batches')->insertGetId([
            'rider_id' => $riderId,
            'zone_city_id' => $cityId,
            'batch_status' => $batchStatus,
            'dispatch_state' => $dispatchState,
            'dispatch_round' => 1,
            'current_stop_seq' => 1,
            'route_version' => 1,
            'offer_expires_at' => $offerExpiresAt?->toDateTimeString(),
            'accepted_at' => $batchStatus === 'accepted' ? $now->toDateTimeString() : null,
            'created_at' => $now->toDateTimeString(),
            'updated_at' => $now->toDateTimeString(),
        ]);
        $this->cleanup['batch_ids'][] = $batchId;

        return $batchId;
    }

    private function createDeliveryRow(
        int $orderId,
        ?int $batchId,
        ?int $riderId,
        string $deliveryStatus,
        ?float $codCollected = null,
        string $remittanceStatus = 'not_applicable',
        ?int $pickupSeq = null,
        ?int $dropoffSeq = null,
    ): int {
        $deliveryId = DB::table('deliveries')->insertGetId([
            'order_id' => $orderId,
            'batch_id' => $batchId,
            'rider_id' => $riderId,
            'delivery_status' => $deliveryStatus,
            'pickup_seq' => $pickupSeq,
            'dropoff_seq' => $dropoffSeq,
            'rider_compensation' => 35.00,
            'cod_amount_collected' => $codCollected,
            'cod_collected_at' => $codCollected !== null ? now() : null,
            'cod_remittance_status' => $remittanceStatus,
            'assigned_at' => $riderId ? now() : null,
            'accepted_at' => in_array($deliveryStatus, ['accepted', 'picked_up', 'delivered'], true) ? now() : null,
            'delivered_at' => $deliveryStatus === 'delivered' ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->cleanup['delivery_ids'][] = $deliveryId;

        return $deliveryId;
    }
}

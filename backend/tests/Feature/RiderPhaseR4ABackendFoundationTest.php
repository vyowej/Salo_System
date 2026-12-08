<?php

namespace Tests\Feature;

use App\Features\Reviews\Services\PlatformSettingsService;
use App\Features\Riders\Services\DispatchOfferService;
use App\Features\Riders\Services\RiderDeliveryService;
use App\Features\Riders\Services\RiderService;
use App\Features\Riders\Services\RouteExecutionService;
use App\Features\Riders\Services\VerificationCodeService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class RiderPhaseR4ABackendFoundationTest extends TestCase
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

    public function test_emergency_pause_succeeds_preserves_picked_up_and_blocks_progression(): void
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

        $order1 = $this->createReadyOrder($cust1->user_id, $rest1, $addr1, $now->subMinutes(10));
        $order2 = $this->createReadyOrder($cust2->user_id, $rest2, $addr2, $now->subMinutes(9));

        $batchId = $this->createAcceptedBatch($cityId, $riderId, [
            ['order_id' => $order1, 'pickup_seq' => 1, 'dropoff_seq' => 3],
            ['order_id' => $order2, 'pickup_seq' => 2, 'dropoff_seq' => 4],
        ]);
        DB::table('deliveries')->where('order_id', $order1)->update([
            'delivery_status' => 'picked_up',
            'pickup_arrived_at' => $now->subMinutes(6)->toDateTimeString(),
            'picked_up_at' => $now->subMinutes(5)->toDateTimeString(),
        ]);
        DB::table('orders')->where('order_id', $order1)->update(['order_status' => 'out_for_delivery']);
        DB::table('delivery_batches')->where('batch_id', $batchId)->update([
            'batch_status' => 'in_progress',
            'current_stop_seq' => 2,
            'route_version' => 2,
        ]);

        // Unrelated second batch to confirm rider cannot accept another batch while paused
        $otherCust = $this->createUser('customer');
        $otherOrder = $this->createReadyOrder($otherCust->user_id, $rest1, $addr1, $now->subMinutes(2));
        $offeredBatchId = (int) DB::table('delivery_batches')->insertGetId([
            'rider_id' => null,
            'zone_city_id' => $cityId,
            'batch_status' => 'offered',
            'dispatch_state' => 'urgent_pool',
            'dispatch_round' => 1,
            'route_version' => 1,
            'current_stop_seq' => 1,
            'created_at' => $now->toDateTimeString(),
            'updated_at' => $now->toDateTimeString(),
        ]);
        $this->cleanup['batch_ids'][] = $offeredBatchId;
        $this->cleanup['delivery_ids'][] = (int) DB::table('deliveries')->insertGetId([
            'order_id' => $otherOrder,
            'batch_id' => $offeredBatchId,
            'rider_id' => null,
            'delivery_status' => 'offered',
            'pickup_seq' => 1,
            'dropoff_seq' => 2,
            'rider_compensation' => 45.00,
            'assigned_at' => $now->toDateTimeString(),
            'created_at' => $now->toDateTimeString(),
            'updated_at' => $now->toDateTimeString(),
        ]);

        $resp = $this->actingAs($riderUser)->postJson("/api/rider/batches/{$batchId}/emergency", [
            'type' => 'breakdown',
            'notes' => 'Flat tire near Carmen',
            'latitude' => 8.4815,
            'longitude' => 124.6365,
        ]);

        $resp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.batch_id', $batchId)
            ->assertJsonPath('data.batch_status', 'paused_emergency')
            ->assertJsonPath('data.route_version', 3)
            ->assertJsonPath('data.availability_status', 'temporarily_unavailable')
            ->assertJsonPath('data.already_paused', false);

        $batch = DB::table('delivery_batches')->where('batch_id', $batchId)->first();
        $this->assertSame('paused_emergency', $batch->batch_status);
        $this->assertSame('assigned', $batch->dispatch_state);
        $this->assertSame(3, (int) $batch->route_version);
        $this->assertSame(2, (int) $batch->current_stop_seq);
        $this->assertSame($riderId, (int) $batch->active_rider_key);

        // Picked-up delivery and stop history preserved
        $d1 = DB::table('deliveries')->where('order_id', $order1)->first();
        $this->assertSame('picked_up', $d1->delivery_status);
        $this->assertSame($batchId, (int) $d1->batch_id);
        $this->assertSame($riderId, (int) $d1->rider_id);
        $this->assertSame(1, (int) $d1->pickup_seq);
        $this->assertSame(3, (int) $d1->dropoff_seq);
        $this->assertSame('out_for_delivery', DB::table('orders')->where('order_id', $order1)->value('order_status'));

        // Audit log & notifications recorded
        $this->assertSame(1, DB::table('audit_logs')
            ->where('entity_type', 'delivery_batches')
            ->where('entity_id', (string) $batchId)
            ->where('action', 'rider_batch_emergency_paused')
            ->count());
        $this->assertGreaterThanOrEqual(1, DB::table('notifications')
            ->where('user_id', $admin->user_id)
            ->where('workspace', 'admin')
            ->where('type', 'rider_batch_emergency_paused')
            ->where('related_entity_id', $batchId)
            ->count());

        // Rider cache is temporarily_unavailable and cannot go back online
        $avail = app(RiderService::class)->getAvailabilityState($riderId);
        $this->assertSame('temporarily_unavailable', $avail['status']);
        $this->assertFalse((bool) $avail['is_online']);

        $this->actingAs($riderUser)->patchJson('/api/rider/availability', [
            'status' => 'online',
            'zone_city_id' => $cityId,
        ])->assertStatus(409);

        // Rider cannot accept another batch while paused
        app(PlatformSettingsService::class)->updateRiderOperationsSettings($admin, ['auto_batch_enabled' => true], 'R4A accept guard');
        $acceptResp = $this->actingAs($riderUser)->postJson("/api/rider/batches/{$offeredBatchId}/accept");
        $this->assertContains($acceptResp->getStatusCode(), [403, 409]);

        // Repeated emergency report is idempotent (route_version stays 3, no duplicate audit/notification)
        $repeat = $this->actingAs($riderUser)->postJson("/api/rider/batches/{$batchId}/emergency", [
            'type' => 'breakdown',
            'notes' => 'Duplicate tap',
        ]);
        $repeat->assertStatus(200)
            ->assertJsonPath('data.already_paused', true)
            ->assertJsonPath('data.route_version', 3);
        $this->assertSame(1, DB::table('audit_logs')
            ->where('entity_type', 'delivery_batches')
            ->where('entity_id', (string) $batchId)
            ->where('action', 'rider_batch_emergency_paused')
            ->count());

        // Route actions cannot progress a paused batch
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/2/arrive', [
            'expected_route_version' => 3,
        ])->assertStatus(409)->assertJsonPath('code', 'BATCH_PAUSED_EMERGENCY');

        $pickupCode2 = app(VerificationCodeService::class)->derivePickupCode($order2);
        $this->actingAs($riderUser)->postJson('/api/rider/route/stops/2/pickup', [
            'order_id' => $order2,
            'pickup_code' => $pickupCode2,
            'expected_route_version' => 3,
        ])->assertStatus(409)->assertJsonPath('code', 'BATCH_PAUSED_EMERGENCY');

        try {
            app(RouteExecutionService::class)->verifyDeliveryPin(
                $riderUser,
                $order1,
                ['delivery_pin' => '0000', 'expected_route_version' => 3],
                Request::create("/api/rider/orders/{$order1}/verify-pin", 'POST')
            );
            $this->fail('Expected BATCH_PAUSED_EMERGENCY on verifyDeliveryPin');
        } catch (HttpResponseException $e) {
            $this->assertSame(409, $e->getResponse()->getStatusCode());
        }

        try {
            app(RouteExecutionService::class)->unbatchDelayedOrder(
                $riderUser,
                2,
                ['order_id' => $order2, 'expected_route_version' => 3],
                Request::create('/api/rider/route/stops/2/unbatch-delayed', 'POST')
            );
            $this->fail('Expected BATCH_PAUSED_EMERGENCY on unbatchDelayedOrder');
        } catch (HttpResponseException $e) {
            $this->assertSame(409, $e->getResponse()->getStatusCode());
        }

        try {
            app(RiderDeliveryService::class)->markFailed(
                $riderUser,
                $order2,
                'customer_unreachable',
                'Paused test',
                Request::create("/api/rider/deliveries/{$order2}/fail", 'POST'),
                3
            );
            $this->fail('Expected BATCH_PAUSED_EMERGENCY on markFailed');
        } catch (HttpResponseException $e) {
            $this->assertSame(409, $e->getResponse()->getStatusCode());
        }
    }

    public function test_emergency_pause_rejects_other_rider_and_invalid_batch_states(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');
        $riderUser1 = $this->createUser('customer');
        $riderUser2 = $this->createUser('customer');
        $riderId1 = $this->createOnlineRiderWithGps($riderUser1, $cityId, 8.4800, 124.6350, $now);
        $this->createOnlineRiderWithGps($riderUser2, $cityId, 8.4805, 124.6355, $now);

        $owner = $this->createUser('customer');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $cust = $this->createUser('customer');
        $addr = $this->createAddress($barangayId, 8.4840, 124.6390);
        $orderId = $this->createReadyOrder($cust->user_id, $rest, $addr, $now->subMinutes(5));

        $batchId = $this->createAcceptedBatch($cityId, $riderId1, [
            ['order_id' => $orderId, 'pickup_seq' => 1, 'dropoff_seq' => 2],
        ]);

        // Another rider cannot pause the batch
        $this->actingAs($riderUser2)->postJson("/api/rider/batches/{$batchId}/emergency", [
            'type' => 'breakdown',
        ])->assertStatus(403);

        // Terminal / non-active states are rejected
        foreach (['offered', 'completed', 'cancelled', 'expired'] as $badStatus) {
            DB::table('delivery_batches')->where('batch_id', $batchId)->update([
                'batch_status' => $badStatus,
                'dispatch_state' => $badStatus === 'offered' ? 'offered' : 'closed',
            ]);
            $this->actingAs($riderUser1)->postJson("/api/rider/batches/{$batchId}/emergency", [
                'type' => 'accident',
            ])->assertStatus(409)->assertJsonPath('code', 'BATCH_NOT_ACTIVE');
        }
    }

    public function test_stalled_pickup_alerts_threshold_dedupe_exclusions_and_offer_expiry(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');
        $admin = $this->createUser('admin');
        app(PlatformSettingsService::class)->updateRiderOperationsSettings($admin, ['auto_batch_enabled' => true], 'R4A stalled pickup');

        $owner = $this->createUser('customer');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $addr = $this->createAddress($barangayId, 8.4840, 124.6390);

        // 1. Batch below 15m threshold (13m ago; still 14m at +1m sweep) -> no alert
        $r1User = $this->createUser('customer');
        $r1Id = $this->createOnlineRiderWithGps($r1User, $cityId, 8.4800, 124.6350, $now);
        $c1 = $this->createUser('customer');
        $o1 = $this->createReadyOrder($c1->user_id, $rest, $addr, $now->subMinutes(20));
        $b1 = $this->createAcceptedBatch($cityId, $r1Id, [['order_id' => $o1, 'pickup_seq' => 1, 'dropoff_seq' => 2]]);
        DB::table('deliveries')->where('order_id', $o1)->update(['accepted_at' => $now->subMinutes(13)->toDateTimeString()]);

        $this->assertSame(0, app(DispatchOfferService::class)->detectAndNotifyStalledPickups($now));

        // 2. Two eligible stalled batches (16m and 18m ago) -> independent alerts; repeated sweep does not duplicate
        $r2User = $this->createUser('customer');
        $r2Id = $this->createOnlineRiderWithGps($r2User, $cityId, 8.4801, 124.6351, $now);
        $c2 = $this->createUser('customer');
        $o2 = $this->createReadyOrder($c2->user_id, $rest, $addr, $now->subMinutes(25));
        $b2 = $this->createAcceptedBatch($cityId, $r2Id, [['order_id' => $o2, 'pickup_seq' => 1, 'dropoff_seq' => 2]]);
        DB::table('deliveries')->where('order_id', $o2)->update(['pickup_arrived_at' => $now->subMinutes(16)->toDateTimeString()]);

        $r3User = $this->createUser('customer');
        $r3Id = $this->createOnlineRiderWithGps($r3User, $cityId, 8.4802, 124.6352, $now);
        $c3 = $this->createUser('customer');
        $o3 = $this->createReadyOrder($c3->user_id, $rest, $addr, $now->subMinutes(25));
        $b3 = $this->createAcceptedBatch($cityId, $r3Id, [['order_id' => $o3, 'pickup_seq' => 1, 'dropoff_seq' => 2]]);
        DB::table('deliveries')->where('order_id', $o3)->update(['accepted_at' => $now->subMinutes(18)->toDateTimeString()]);

        // 3. Excluded batches: already picked_up, paused_emergency, cancelled
        $r4User = $this->createUser('customer');
        $r4Id = $this->createOnlineRiderWithGps($r4User, $cityId, 8.4803, 124.6353, $now);
        $c4 = $this->createUser('customer');
        $o4 = $this->createReadyOrder($c4->user_id, $rest, $addr, $now->subMinutes(25));
        $b4 = $this->createAcceptedBatch($cityId, $r4Id, [['order_id' => $o4, 'pickup_seq' => 1, 'dropoff_seq' => 2]]);
        DB::table('deliveries')->where('order_id', $o4)->update([
            'delivery_status' => 'picked_up',
            'pickup_arrived_at' => $now->subMinutes(20)->toDateTimeString(),
            'picked_up_at' => $now->subMinutes(2)->toDateTimeString(),
        ]);

        $r5User = $this->createUser('customer');
        $r5Id = $this->createOnlineRiderWithGps($r5User, $cityId, 8.4804, 124.6354, $now);
        $c5 = $this->createUser('customer');
        $o5 = $this->createReadyOrder($c5->user_id, $rest, $addr, $now->subMinutes(25));
        $b5 = $this->createAcceptedBatch($cityId, $r5Id, [['order_id' => $o5, 'pickup_seq' => 1, 'dropoff_seq' => 2]]);
        DB::table('delivery_batches')->where('batch_id', $b5)->update(['batch_status' => 'paused_emergency']);
        DB::table('deliveries')->where('order_id', $o5)->update(['pickup_arrived_at' => $now->subMinutes(20)->toDateTimeString()]);

        $r6User = $this->createUser('customer');
        $r6Id = $this->createOnlineRiderWithGps($r6User, $cityId, 8.4805, 124.6355, $now);
        $c6 = $this->createUser('customer');
        $o6 = $this->createReadyOrder($c6->user_id, $rest, $addr, $now->subMinutes(25));
        $b6 = $this->createAcceptedBatch($cityId, $r6Id, [['order_id' => $o6, 'pickup_seq' => 1, 'dropoff_seq' => 2]]);
        DB::table('delivery_batches')->where('batch_id', $b6)->update(['batch_status' => 'cancelled', 'dispatch_state' => 'closed']);
        DB::table('deliveries')->where('order_id', $o6)->update(['pickup_arrived_at' => $now->subMinutes(20)->toDateTimeString()]);

        // Overdue offer to confirm runBackupSweep still expires offers alongside stalled-alert detection
        $r7User = $this->createUser('customer');
        $r7Id = $this->createOnlineRiderWithGps($r7User, $cityId, 8.4806, 124.6356, $now, true);
        $c7 = $this->createUser('customer');
        $o7 = $this->createReadyOrder($c7->user_id, $rest, $addr, $now->subMinutes(3));
        $b7 = (int) DB::table('delivery_batches')->insertGetId([
            'rider_id' => $r7Id,
            'zone_city_id' => $cityId,
            'batch_status' => 'offered',
            'dispatch_state' => 'offered',
            'dispatch_round' => 1,
            'route_version' => 1,
            'current_stop_seq' => 1,
            'offer_expires_at' => $now->subSeconds(5)->toDateTimeString(),
            'created_at' => $now->subMinutes(2)->toDateTimeString(),
            'updated_at' => $now->subMinutes(2)->toDateTimeString(),
        ]);
        $this->cleanup['batch_ids'][] = $b7;
        $this->cleanup['delivery_ids'][] = (int) DB::table('deliveries')->insertGetId([
            'order_id' => $o7,
            'batch_id' => $b7,
            'rider_id' => $r7Id,
            'delivery_status' => 'offered',
            'pickup_seq' => 1,
            'dropoff_seq' => 2,
            'rider_compensation' => 45.00,
            'assigned_at' => $now->subMinutes(2)->toDateTimeString(),
            'created_at' => $now->subMinutes(2)->toDateTimeString(),
            'updated_at' => $now->subMinutes(2)->toDateTimeString(),
        ]);
        DB::table('batch_offer_attempts')->insert([
            'batch_id' => $b7,
            'dispatch_round' => 1,
            'rider_id' => $r7Id,
            'attempt_status' => 'offered',
            'offered_at' => $now->subMinutes(2)->toDateTimeString(),
            'expires_at' => $now->subSeconds(5)->toDateTimeString(),
        ]);

        $sweep1 = app(DispatchOfferService::class)->runBackupSweep($now);
        $this->assertSame(2, $sweep1['stalled_alerts']);
        $this->assertSame(1, $sweep1['expired']);

        $this->assertSame(1, DB::table('notifications')
            ->where('user_id', $admin->user_id)
            ->where('type', 'admin_dispatch_escalation')
            ->where('related_entity_id', $b2)
            ->count());
        $this->assertSame(1, DB::table('notifications')
            ->where('user_id', $admin->user_id)
            ->where('type', 'admin_dispatch_escalation')
            ->where('related_entity_id', $b3)
            ->count());
        $this->assertSame(0, DB::table('notifications')
            ->where('user_id', $admin->user_id)
            ->where('type', 'admin_dispatch_escalation')
            ->whereIn('related_entity_id', [$b1, $b4, $b5, $b6])
            ->count());

        // Repeated sweep must not duplicate
        $sweep2 = app(DispatchOfferService::class)->runBackupSweep($now->addMinute());
        $this->assertSame(0, $sweep2['stalled_alerts']);
        $this->assertSame(1, DB::table('notifications')
            ->where('user_id', $admin->user_id)
            ->where('type', 'admin_dispatch_escalation')
            ->where('related_entity_id', $b2)
            ->count());

        // Pickup progress on b1 before 15m suppresses future alert even at +20m
        app(RouteExecutionService::class)->arriveAtStop(
            $r1User,
            1,
            ['expected_route_version' => 1],
            Request::create('/api/rider/route/stops/1/arrive', 'POST')
        );
        $code1 = app(VerificationCodeService::class)->derivePickupCode($o1);
        app(RouteExecutionService::class)->verifyPickup(
            $r1User,
            1,
            ['order_id' => $o1, 'pickup_code' => $code1, 'expected_route_version' => 1],
            Request::create('/api/rider/route/stops/1/pickup', 'POST')
        );
        $this->assertSame(0, app(DispatchOfferService::class)->detectAndNotifyStalledPickups($now->addMinutes(20)));

        // Configured threshold respected
        config(['salo.dispatch.no_pickup_progress_alert_minutes' => 30]);
        $r8User = $this->createUser('customer');
        $r8Id = $this->createOnlineRiderWithGps($r8User, $cityId, 8.4807, 124.6357, $now);
        $c8 = $this->createUser('customer');
        $o8 = $this->createReadyOrder($c8->user_id, $rest, $addr, $now->subMinutes(30));
        $b8 = $this->createAcceptedBatch($cityId, $r8Id, [['order_id' => $o8, 'pickup_seq' => 1, 'dropoff_seq' => 2]]);
        DB::table('deliveries')->where('order_id', $o8)->update(['pickup_arrived_at' => $now->subMinutes(20)->toDateTimeString()]);
        $this->assertSame(0, app(DispatchOfferService::class)->detectAndNotifyStalledPickups($now));
    }

    public function test_concurrency_emergency_pause_vs_pickup_verification(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');
        $riderUser = $this->createUser('customer');
        $riderId = $this->createOnlineRiderWithGps($riderUser, $cityId, 8.4800, 124.6350, $now);
        $owner = $this->createUser('customer');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $cust = $this->createUser('customer');
        $addr = $this->createAddress($barangayId, 8.4840, 124.6390);
        $orderId = $this->createReadyOrder($cust->user_id, $rest, $addr, $now->subMinutes(5));
        $batchId = $this->createAcceptedBatch($cityId, $riderId, [['order_id' => $orderId, 'pickup_seq' => 1, 'dropoff_seq' => 2]]);
        $pickupCode = app(VerificationCodeService::class)->derivePickupCode($orderId);

        $codeA = <<<'PHP'
$user = \App\Models\User::findOrFail((int) $argv[3]);
$batchId = (int) $argv[4];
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
app(\App\Features\Riders\Services\RouteExecutionService::class)->reportEmergencyPause(
    $user,
    $batchId,
    ['type' => 'breakdown', 'notes' => 'R4A race'],
    \Illuminate\Http\Request::create("/api/rider/batches/{$batchId}/emergency", 'POST')
);
echo "PAUSED\n";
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
    echo "PICKUP_OK\n";
} catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
    $resp = $e->getResponse();
    $payload = json_decode((string) $resp->getContent(), true);
    echo 'REJECTED:' . $resp->getStatusCode() . ':' . ($payload['code'] ?? 'UNKNOWN') . "\n";
}
PHP;

        [$outA, $outB] = $this->runTwoConnectionLockRace(
            $codeA,
            [(string) $riderUser->user_id, (string) $batchId],
            $codeB,
            [(string) $riderUser->user_id, (string) $orderId, $pickupCode]
        );

        $this->assertSame('PAUSED', trim($outA));
        $this->assertSame('REJECTED:409:ROUTE_VERSION_CHANGED', trim($outB));
        $this->assertSame('paused_emergency', DB::table('delivery_batches')->where('batch_id', $batchId)->value('batch_status'));
        $this->assertSame('accepted', DB::table('deliveries')->where('order_id', $orderId)->value('delivery_status'));
    }

    public function test_concurrency_emergency_pause_vs_admin_cancellation(): void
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
$user = \App\Models\User::findOrFail((int) $argv[3]);
$batchId = (int) $argv[4];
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
app(\App\Features\Riders\Services\RouteExecutionService::class)->reportEmergencyPause(
    $user,
    $batchId,
    ['type' => 'accident', 'notes' => 'R4A cancel race'],
    \Illuminate\Http\Request::create("/api/rider/batches/{$batchId}/emergency", 'POST')
);
echo "PAUSED\n";
PHP;

        $codeB = <<<'PHP'
$admin = \App\Models\User::findOrFail((int) $argv[2]);
$orderId = (int) $argv[3];
file_put_contents($argv[1], json_encode(['mysql_thread_id' => $cid]));
app(\App\Features\Admin\Services\AdminOrderService::class)->cancelOrder(
    $orderId,
    'R4A cancel during emergency pause',
    'r4a-cancel-' . $orderId,
    $admin,
    \Illuminate\Http\Request::create("/api/admin/orders/{$orderId}/cancel", 'POST')
);
echo "CANCELLED\n";
PHP;

        [$outA, $outB] = $this->runTwoConnectionLockRace(
            $codeA,
            [(string) $riderUser->user_id, (string) $batchId],
            $codeB,
            [(string) $admin->user_id, (string) $order1]
        );

        $this->assertSame('PAUSED', trim($outA));
        $this->assertSame('CANCELLED', trim($outB));
        $this->assertSame('cancelled', DB::table('orders')->where('order_id', $order1)->value('order_status'));
        $this->assertSame('cancelled', DB::table('deliveries')->where('order_id', $order1)->value('delivery_status'));
        $this->assertSame('accepted', DB::table('deliveries')->where('order_id', $order2)->value('delivery_status'));
        $batch = DB::table('delivery_batches')->where('batch_id', $batchId)->first();
        $this->assertSame('paused_emergency', $batch->batch_status);
        $this->assertSame(2, (int) $batch->current_stop_seq);
        $this->assertSame(3, (int) $batch->route_version);
    }

    public function test_concurrency_stalled_alert_sweep_vs_pickup_completion(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');
        $admin = $this->createUser('admin');
        $riderUser = $this->createUser('customer');
        $riderId = $this->createOnlineRiderWithGps($riderUser, $cityId, 8.4800, 124.6350, $now);
        $owner = $this->createUser('customer');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $cust = $this->createUser('customer');
        $addr = $this->createAddress($barangayId, 8.4840, 124.6390);
        $orderId = $this->createReadyOrder($cust->user_id, $rest, $addr, $now->subMinutes(20));
        $batchId = $this->createAcceptedBatch($cityId, $riderId, [['order_id' => $orderId, 'pickup_seq' => 1, 'dropoff_seq' => 2]]);
        DB::table('deliveries')->where('order_id', $orderId)->update(['pickup_arrived_at' => $now->subMinutes(17)->toDateTimeString()]);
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
$nowIso = $argv[2];
file_put_contents($argv[1], json_encode(['mysql_thread_id' => $cid]));
$alerts = app(\App\Features\Riders\Services\DispatchOfferService::class)
    ->detectAndNotifyStalledPickups(\Carbon\CarbonImmutable::parse($nowIso, 'Asia/Manila'));
echo 'ALERTS:' . $alerts . "\n";
PHP;

        [$outA, $outB] = $this->runTwoConnectionLockRace(
            $codeA,
            [(string) $riderUser->user_id, (string) $orderId, $pickupCode],
            $codeB,
            [$now->toIso8601String()]
        );

        $this->assertSame('PICKED_UP', trim($outA));
        $this->assertSame('ALERTS:0', trim($outB));
        $this->assertSame(0, DB::table('notifications')
            ->where('user_id', $admin->user_id)
            ->where('type', 'admin_dispatch_escalation')
            ->where('related_entity_id', $batchId)
            ->count());
    }

    public function test_concurrency_repeated_stalled_alert_sweeps_same_batch(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $now = CarbonImmutable::now('Asia/Manila');
        $admin = $this->createUser('admin');
        $riderUser = $this->createUser('customer');
        $riderId = $this->createOnlineRiderWithGps($riderUser, $cityId, 8.4800, 124.6350, $now);
        $owner = $this->createUser('customer');
        $rest = $this->createRestaurant($owner->user_id, $barangayId, 8.4810, 124.6360);
        $cust = $this->createUser('customer');
        $addr = $this->createAddress($barangayId, 8.4840, 124.6390);
        $orderId = $this->createReadyOrder($cust->user_id, $rest, $addr, $now->subMinutes(20));
        $batchId = $this->createAcceptedBatch($cityId, $riderId, [['order_id' => $orderId, 'pickup_seq' => 1, 'dropoff_seq' => 2]]);
        DB::table('deliveries')->where('order_id', $orderId)->update(['pickup_arrived_at' => $now->subMinutes(17)->toDateTimeString()]);

        $codeA = <<<'PHP'
$nowIso = $argv[3];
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
$alerts = app(\App\Features\Riders\Services\DispatchOfferService::class)
    ->detectAndNotifyStalledPickups(\Carbon\CarbonImmutable::parse($nowIso, 'Asia/Manila'));
echo 'ALERTS_A:' . $alerts . "\n";
PHP;

        $codeB = <<<'PHP'
$nowIso = $argv[2];
file_put_contents($argv[1], json_encode(['mysql_thread_id' => $cid]));
$alerts = app(\App\Features\Riders\Services\DispatchOfferService::class)
    ->detectAndNotifyStalledPickups(\Carbon\CarbonImmutable::parse($nowIso, 'Asia/Manila'));
echo 'ALERTS_B:' . $alerts . "\n";
PHP;

        [$outA, $outB] = $this->runTwoConnectionLockRace(
            $codeA,
            [$now->toIso8601String()],
            $codeB,
            [$now->toIso8601String()]
        );

        $this->assertSame('ALERTS_A:1', trim($outA));
        $this->assertSame('ALERTS_B:0', trim($outB));
        $this->assertSame(1, DB::table('notifications')
            ->where('user_id', $admin->user_id)
            ->where('type', 'admin_dispatch_escalation')
            ->where('related_entity_id', $batchId)
            ->count());
        $this->assertSame(1, DB::table('audit_logs')
            ->where('entity_type', 'delivery_batches')
            ->where('entity_id', (string) $batchId)
            ->where('action', 'admin_stalled_pickup_alert_sent')
            ->count());
    }

    /**
     * @param  list<string>  $argsA
     * @param  list<string>  $argsB
     * @return array{string, string}
     */
    private function runTwoConnectionLockRace(string $bodyA, array $argsA, string $bodyB, array $argsB): array
    {
        $uid = uniqid('r4a_', true);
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
            'username' => 'r4a_'.uniqid(),
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => 'r4a_'.uniqid().'@example.com',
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
            'street' => '123 R4A St',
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
            'restaurant_name' => 'R4A Kitchen '.uniqid(),
            'business_type' => 'restaurant',
            'ownership_structure' => 'sole_proprietorship',
            'contact_phone' => '09171112248',
            'business_email' => 'r4a_biz_'.uniqid().'@example.com',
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
            'idempotency_key' => 'CHK-R4A-'.uniqid(),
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
            'restaurant_name' => 'R4A Kitchen',
            'customer_name' => 'Customer',
            'order_reference' => 'ORD-R4A-'.uniqid(),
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

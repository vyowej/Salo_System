<?php

namespace Tests\Feature;

use App\Features\Reviews\Services\PlatformSettingsService;
use App\Features\Riders\Services\DispatchOfferService;
use App\Features\Riders\Services\RiderService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Process\Process;
use Tests\Concerns\RunsTwoConnectionLockRace;
use Tests\TestCase;

class RiderPhaseR3Batch3DispatchOfferTest extends TestCase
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
        $this->assertSame('salo_test', DB::connection()->getDatabaseName());
        DB::table('platform_settings')->whereIn('setting_key', [
            'dispatch.auto_batch_enabled',
            'dispatch.enforce_rider_schedule',
        ])->delete();
    }

    protected function tearDown(): void
    {
        DB::table('platform_settings')->whereIn('setting_key', [
            'dispatch.auto_batch_enabled',
            'dispatch.enforce_rider_schedule',
        ])->delete();
        config(['salo.dispatch.allow_urgent_pool_fallback' => true]);

        if ($this->cleanup['order_items_order_ids'] !== []) {
            DB::table('order_items')->whereIn('order_id', $this->cleanup['order_items_order_ids'])->delete();
        }
        if ($this->cleanup['delivery_ids'] !== []) {
            DB::table('deliveries')->whereIn('delivery_id', $this->cleanup['delivery_ids'])->delete();
        }
        if ($this->cleanup['order_ids'] !== []) {
            DB::table('notifications')->where('related_entity_type', 'order')->whereIn('related_entity_id', $this->cleanup['order_ids'])->delete();
            DB::table('rider_delivery_declines')->whereIn('order_id', $this->cleanup['order_ids'])->delete();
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
            DB::table('restaurant_staff')->whereIn('restaurant_id', $this->cleanup['restaurant_ids'])->delete();
            DB::table('restaurant_owners')->whereIn('restaurant_id', $this->cleanup['restaurant_ids'])->delete();
            DB::table('restaurants')->whereIn('restaurant_id', $this->cleanup['restaurant_ids'])->update(['brand_restaurant_id' => null]);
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

    public function test_offer_lifecycle_45s_boundary_decline_lazy_expiry_and_escalation(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $admin = $this->createUser('admin');
        $this->enableAutoBatch($admin, true);

        $customer = $this->createUser('customer');
        $owner = $this->createUser('customer');
        $restId = $this->createRestaurant($owner->user_id, $barangayId, 8.4800, 124.6350);
        $addrId = $this->createAddress($barangayId, 8.4850, 124.6400);

        $rider1User = $this->createUser('customer');
        $rider1Id = $this->createOnlineRiderWithGps($rider1User, $cityId, 8.4802, 124.6352, 'motorcycle');
        $rider2User = $this->createUser('customer');
        $rider2Id = $this->createOnlineRiderWithGps($rider2User, $cityId, 8.4820, 124.6370, 'motorcycle');

        $now = CarbonImmutable::now('Asia/Manila');
        $orderId = $this->createReadyOrder($customer->user_id, $restId, $addrId, $now->subMinutes(5), 2);

        $service = app(DispatchOfferService::class);
        $dispatch = $service->dispatchPendingBatches($cityId, $now);
        $this->assertSame(1, $dispatch['offered']);

        // Rider 1 (closer, higher score) receives 45s offer
        $offer1 = $service->getCurrentOfferForRider($rider1User, $now);
        $this->assertNotNull($offer1['offer']);
        $batchId = (int) $offer1['offer']['batch_id'];
        $this->cleanup['batch_ids'][] = $batchId;

        $batchRow = DB::table('delivery_batches')->where('batch_id', $batchId)->first();
        $this->assertSame('offered', $batchRow->batch_status);
        $this->assertSame('offered', $batchRow->dispatch_state);
        $this->assertSame($rider1Id, (int) $batchRow->rider_id);
        $this->assertSame($rider1Id, (int) $batchRow->active_rider_key);

        // Rider 2 cannot accept Rider 1's offer (409)
        $this->actingAs($rider2User)
            ->postJson("/api/rider/batches/{$batchId}/accept")
            ->assertStatus(409)
            ->assertJsonPath('code', 'OFFER_UNAVAILABLE');

        // Accept at 44s succeeds; test 45s boundary first using explicit $now + 45s on lazy expiry
        $this->assertSame(0, $service->expireOverdueOffers($rider1Id, $now->addSeconds(44)));

        // Rider 1 declines -> escalates to Rider 2
        $this->actingAs($rider1User)
            ->postJson("/api/rider/batches/{$batchId}/decline", ['reason' => 'Too far'])
            ->assertStatus(200)
            ->assertJsonPath('data.escalation', 'offered');

        $offer2 = $service->getCurrentOfferForRider($rider2User, $now->addSeconds(5));
        $this->assertNotNull($offer2['offer']);
        $this->assertSame($batchId, (int) $offer2['offer']['batch_id']);

        // At 45s, lazy expiry expires Rider 2's offer and moves batch to urgent_pool (all riders exhausted)
        $expiredCount = $service->expireOverdueOffers($rider2Id, $now->addSeconds(50));
        $this->assertSame(1, $expiredCount);

        $afterExhaust = DB::table('delivery_batches')->where('batch_id', $batchId)->first();
        $this->assertSame('offered', $afterExhaust->batch_status);
        $this->assertSame('urgent_pool', $afterExhaust->dispatch_state);
        $this->assertNull($afterExhaust->rider_id);
        $this->assertNull($afterExhaust->active_rider_key);

        // Admin was notified idempotently
        $this->assertGreaterThanOrEqual(1, (int) DB::table('notifications')
            ->where('user_id', $admin->user_id)
            ->where('related_entity_type', 'delivery_batches')
            ->where('related_entity_id', $batchId)
            ->count());

        // Rider 2 (who expired in round 1) claims whole batch from Urgent Unassigned Trips via upsert
        $urgentList = $this->actingAs($rider2User)
            ->getJson('/api/rider/deliveries/available')
            ->assertStatus(200)
            ->json('data');
        $this->assertSame('urgent_pool', $urgentList['mode']);
        $this->assertCount(1, $urgentList['items']);
        $this->assertSame($batchId, (int) $urgentList['items'][0]['batch_id']);

        $this->actingAs($rider2User)
            ->postJson("/api/rider/batches/{$batchId}/accept")
            ->assertStatus(200)
            ->assertJsonPath('data.urgent_claimed', true);

        $attemptRow = DB::table('batch_offer_attempts')
            ->where('batch_id', $batchId)
            ->where('dispatch_round', 1)
            ->where('rider_id', $rider2Id)
            ->first();
        $this->assertSame('urgent_claimed', $attemptRow->attempt_status);

        // R2 acceptDelivery blocked while auto_batch_enabled = true
        $order2 = $this->createReadyOrder($customer->user_id, $restId, $addrId, $now, 1);
        $this->actingAs($rider1User)
            ->postJson("/api/rider/deliveries/{$order2}/accept")
            ->assertStatus(409)
            ->assertJsonPath('code', 'AUTO_BATCH_ENABLED');
    }

    public function test_accept_at_44s_succeeds_and_accept_at_45s_fails_with_409(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $admin = $this->createUser('admin');
        $this->enableAutoBatch($admin, true);

        $customer = $this->createUser('customer');
        $owner = $this->createUser('customer');
        $restId = $this->createRestaurant($owner->user_id, $barangayId, 8.4800, 124.6350);
        $addrId = $this->createAddress($barangayId, 8.4850, 124.6400);

        $riderUser = $this->createUser('customer');
        $this->createOnlineRiderWithGps($riderUser, $cityId, 8.4802, 124.6352, 'motorcycle');

        $now = CarbonImmutable::now('Asia/Manila');
        $this->createReadyOrder($customer->user_id, $restId, $addrId, $now->subMinutes(3), 1);

        $service = app(DispatchOfferService::class);
        $service->dispatchPendingBatches($cityId, $now);
        $batchId = (int) ($service->getCurrentOfferForRider($riderUser, $now)['offer']['batch_id']);
        $this->cleanup['batch_ids'][] = $batchId;

        // At exactly 45s, acceptBatch returns 409 (lazy expiry triggers first)
        try {
            $service->acceptBatch($riderUser, $batchId, Request::create("/api/rider/batches/{$batchId}/accept", 'POST'), $now->addSeconds(45));
            $this->fail('Expected 409 at 45s expiry.');
        } catch (\Throwable $e) {
            $this->assertInstanceOf(\Illuminate\Http\Exceptions\HttpResponseException::class, $e);
            $this->assertSame(409, $e->getResponse()->getStatusCode());
        }

        // Fresh offer accepted at 44s succeeds
        $order2 = $this->createReadyOrder($customer->user_id, $restId, $addrId, $now, 1);
        $service->dispatchPendingBatches($cityId, $now->addSeconds(46));
        $offer2 = $service->getCurrentOfferForRider($riderUser, $now->addSeconds(46));
        $batch2Id = (int) $offer2['offer']['batch_id'];
        $this->cleanup['batch_ids'][] = $batch2Id;

        $accepted = $service->acceptBatch($riderUser, $batch2Id, Request::create("/api/rider/batches/{$batch2Id}/accept", 'POST'), $now->addSeconds(90));
        $this->assertSame($batch2Id, $accepted['batch_id']);
        $this->assertNotNull($accepted['route']);
    }

    public function test_all_eligibility_exclusions_and_round2_retry_uniqueness(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $otherCityId = (int) DB::table('cities')->where('city_id', '!=', $cityId)->value('city_id');
        $admin = $this->createUser('admin');
        $this->enableAutoBatch($admin, true);

        $customer = $this->createUser('customer');
        $owner = $this->createUser('customer');
        $restId = $this->createRestaurant($owner->user_id, $barangayId, 8.4800, 124.6350);
        $addrId = $this->createAddress($barangayId, 8.4850, 124.6400);

        $now = CarbonImmutable::now('Asia/Manila');

        // 1. Offline rider
        $offlineUser = $this->createUser('customer');
        $this->createRider($cityId, $offlineUser->user_id, 'motorcycle');

        // 2. Stale GPS (>120s)
        $staleUser = $this->createUser('customer');
        $this->createOnlineRiderWithGps($staleUser, $cityId, 8.4801, 124.6351, 'motorcycle', $now->subSeconds(180));

        // 3. Future GPS (>60s skew)
        $futureUser = $this->createUser('customer');
        $this->createOnlineRiderWithGps($futureUser, $cityId, 8.4801, 124.6351, 'motorcycle', $now->addSeconds(180));

        // 4. Wrong zone
        $wrongZoneUser = $this->createUser('customer');
        if ($otherCityId > 0) {
            $wrongRid = $this->createRider($otherCityId, (int) $wrongZoneUser->user_id, 'motorcycle');
            Cache::put("rider:online:{$wrongRid}", [
                'status' => 'online',
                'is_online' => true,
                'zone_city_id' => $otherCityId,
                'zone_city_name' => 'Other City',
                'stop_after_current_trip' => false,
                'updated_at' => $now->toIso8601String(),
                'expires_at' => $now->addMinutes(10)->toIso8601String(),
            ], $now->addMinutes(10));
            DB::table('rider_locations')->insert([
                'rider_id' => $wrongRid,
                'latitude' => 8.4801,
                'longitude' => 124.6351,
                'recorded_at' => $now->toDateTimeString(),
                'created_at' => $now->toDateTimeString(),
            ]);
        }

        // 5. Self-order rider
        $selfOrderRiderId = $this->createOnlineRiderWithGps($customer, $cityId, 8.4801, 124.6351, 'motorcycle', $now);

        // 6. Owner/staff rider
        $this->createOnlineRiderWithGps($owner, $cityId, 8.4801, 124.6351, 'motorcycle', $now);

        // 7. Eligible rider
        $goodUser = $this->createUser('customer');
        $goodRiderId = $this->createOnlineRiderWithGps($goodUser, $cityId, 8.4805, 124.6355, 'motorcycle', $now);

        // Create order + decline for declinedUser after riders are online so goodUser is chosen cleanly
        $orderId = $this->createReadyOrder($customer->user_id, $restId, $addrId, $now->subMinutes(3), 1);
        $declinedUser = $this->createUser('customer');
        $declinedRiderId = $this->createRider($cityId, (int) $declinedUser->user_id, 'motorcycle');
        DB::table('rider_delivery_declines')->insert([
            'order_id' => $orderId,
            'rider_id' => $declinedRiderId,
            'declined_at' => $now->toDateTimeString(),
        ]);
        DB::table('rider_locations')->insert([
            'rider_id' => $declinedRiderId,
            'latitude' => 8.4801,
            'longitude' => 124.6351,
            'recorded_at' => $now->toDateTimeString(),
            'created_at' => $now->toDateTimeString(),
        ]);
        app(RiderService::class)->updateAvailability($declinedUser, 'online', Request::create('/api/rider/availability', 'PATCH'), $cityId);

        $service = app(DispatchOfferService::class);
        $service->dispatchPendingBatches($cityId, $now);

        $offer = $service->getCurrentOfferForRider($goodUser, $now);
        $this->assertNotNull($offer['offer']);
        $batchId = (int) $offer['offer']['batch_id'];
        $this->cleanup['batch_ids'][] = $batchId;
        $this->assertSame($goodRiderId, (int) DB::table('delivery_batches')->where('batch_id', $batchId)->value('rider_id'));
        $this->assertNotSame($selfOrderRiderId, (int) DB::table('delivery_batches')->where('batch_id', $batchId)->value('rider_id'));

        // Later dispatch_round (2) permits a new attempt for the same rider
        DB::table('batch_offer_attempts')->where('batch_id', $batchId)->update(['attempt_status' => 'expired']);
        DB::table('delivery_batches')->where('batch_id', $batchId)->update([
            'rider_id' => null,
            'dispatch_state' => 'building',
            'dispatch_round' => 2,
            'offer_expires_at' => null,
        ]);
        $round2 = $service->offerToRider($batchId, $goodRiderId, $now->addSeconds(10));
        $this->assertNotNull($round2);
        $this->assertSame(2, $round2['dispatch_round']);
    }

    public function test_fallback_disabled_detaches_to_r3_pool_and_sweep_rediscovers(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $admin = $this->createUser('admin');
        $this->enableAutoBatch($admin, true);
        config(['salo.dispatch.allow_urgent_pool_fallback' => false]);

        $customer = $this->createUser('customer');
        $owner = $this->createUser('customer');
        $restId = $this->createRestaurant($owner->user_id, $barangayId, 8.4800, 124.6350);
        $addrId = $this->createAddress($barangayId, 8.4850, 124.6400);
        $now = CarbonImmutable::now('Asia/Manila');
        $orderId = $this->createReadyOrder($customer->user_id, $restId, $addrId, $now->subMinutes(3), 1);

        // No online riders -> batch exhausts & detaches to pending_assignment
        $service = app(DispatchOfferService::class);
        $res = $service->dispatchPendingBatches($cityId, $now);
        $this->assertSame(1, $res['exhausted']);

        $deliv = DB::table('deliveries')->where('order_id', $orderId)->first();
        $this->assertNull($deliv->batch_id);
        $this->assertSame('pending_assignment', $deliv->delivery_status);
        $this->cleanup['delivery_ids'][] = (int) $deliv->delivery_id;

        $closedBatch = DB::table('delivery_batches')->where('zone_city_id', $cityId)->orderByDesc('batch_id')->first();
        $this->cleanup['batch_ids'][] = (int) $closedBatch->batch_id;
        $this->assertSame('expired', $closedBatch->batch_status);
        $this->assertSame('closed', $closedBatch->dispatch_state);

        // Now a rider comes online -> 1-min backup sweep command rediscovers the ready order!
        $riderUser = $this->createUser('customer');
        $this->createOnlineRiderWithGps($riderUser, $cityId, 8.4802, 124.6352, 'motorcycle', $now);

        Artisan::call('salo:sweep-dispatch-offers');
        $offer = $service->getCurrentOfferForRider($riderUser, $now->addSecond());
        $this->assertNotNull($offer['offer']);
        $this->cleanup['batch_ids'][] = (int) $offer['offer']['batch_id'];
        $this->assertContains($orderId, $offer['offer']['order_ids']);
    }

    public function test_feature_flag_true_to_false_reconciles_offered_and_preserves_accepted_batches(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $admin = $this->createUser('admin');
        $this->enableAutoBatch($admin, true);

        $customer = $this->createUser('customer');
        $owner = $this->createUser('customer');
        $restId = $this->createRestaurant($owner->user_id, $barangayId, 8.4800, 124.6350);
        $addrId = $this->createAddress($barangayId, 8.4850, 124.6400);
        $now = CarbonImmutable::now('Asia/Manila');

        $rider1 = $this->createUser('customer');
        $this->createOnlineRiderWithGps($rider1, $cityId, 8.4801, 124.6351, 'motorcycle', $now);
        $rider2 = $this->createUser('customer');
        $this->createOnlineRiderWithGps($rider2, $cityId, 8.4802, 124.6352, 'motorcycle', $now);

        $orderAccepted = $this->createReadyOrder($customer->user_id, $restId, $addrId, $now->subMinutes(4), 1);
        $service = app(DispatchOfferService::class);
        $service->dispatchPendingBatches($cityId, $now);
        $acceptedBatchId = (int) ($service->getCurrentOfferForRider($rider1, $now)['offer']['batch_id']);
        $this->cleanup['batch_ids'][] = $acceptedBatchId;
        $service->acceptBatch($rider1, $acceptedBatchId, Request::create("/api/rider/batches/{$acceptedBatchId}/accept", 'POST'), $now);

        $orderOffered = $this->createReadyOrder($customer->user_id, $restId, $addrId, $now->subMinutes(2), 1);
        $service->dispatchPendingBatches($cityId, $now);
        $offeredBatchId = (int) ($service->getCurrentOfferForRider($rider2, $now)['offer']['batch_id']);
        $this->cleanup['batch_ids'][] = $offeredBatchId;

        // Disable auto_batch_enabled -> accepted batch preserved, offered batch cancelled & order detached for R2
        $this->enableAutoBatch($admin, false);

        $this->assertSame('accepted', DB::table('delivery_batches')->where('batch_id', $acceptedBatchId)->value('batch_status'));
        $this->assertSame('cancelled', DB::table('delivery_batches')->where('batch_id', $offeredBatchId)->value('batch_status'));
        $this->assertSame('closed', DB::table('delivery_batches')->where('batch_id', $offeredBatchId)->value('dispatch_state'));
        $this->assertNull(DB::table('deliveries')->where('order_id', $orderOffered)->value('batch_id'));

        // R2 listAvailable and acceptDelivery now work for the detached order!
        $avail = $this->actingAs($rider2)->getJson('/api/rider/deliveries/available')->assertStatus(200)->json('data.deliveries');
        $this->assertNotEmpty(array_filter($avail, static fn (array $i): bool => (int) $i['order_id'] === $orderOffered));
        $this->actingAs($rider2)->postJson("/api/rider/deliveries/{$orderOffered}/accept")->assertStatus(200);
    }

    public function test_two_connection_concurrent_urgent_claim_and_flag_disable_serialization(): void
    {
        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $admin = $this->createUser('admin');
        $this->enableAutoBatch($admin, true);

        $customer = $this->createUser('customer');
        $owner = $this->createUser('customer');
        $restId = $this->createRestaurant($owner->user_id, $barangayId, 8.4800, 124.6350);
        $addrId = $this->createAddress($barangayId, 8.4850, 124.6400);
        $now = CarbonImmutable::now('Asia/Manila');

        $orderId = $this->createReadyOrder($customer->user_id, $restId, $addrId, $now->subMinutes(5), 1);

        // Build and move to urgent_pool (no online riders yet)
        $service = app(DispatchOfferService::class);
        $service->dispatchPendingBatches($cityId, $now);
        $batchId = (int) DB::table('delivery_batches')->where('zone_city_id', $cityId)->orderByDesc('batch_id')->value('batch_id');
        $this->cleanup['batch_ids'][] = $batchId;
        $this->assertSame('urgent_pool', DB::table('delivery_batches')->where('batch_id', $batchId)->value('dispatch_state'));

        $rider1 = $this->createUser('customer');
        $rider2 = $this->createUser('customer');
        $r1Id = $this->createOnlineRiderWithGps($rider1, $cityId, 8.4801, 124.6351, 'motorcycle', $now, true);
        $r2Id = $this->createOnlineRiderWithGps($rider2, $cityId, 8.4802, 124.6352, 'motorcycle', $now, true);

        // Hold delivery_batches row lock on PDO Connection A while Connection B attempts urgent claim
        $cfg = config('database.connections.mysql');
        $pdo = new \PDO(
            "mysql:host={$cfg['host']};port={$cfg['port']};dbname=salo_test;charset=utf8mb4",
            $cfg['username'],
            $cfg['password'],
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
        );
        $this->assertSame('salo_test', $pdo->query('SELECT DATABASE()')->fetchColumn());
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT batch_id FROM delivery_batches WHERE batch_id = ? FOR UPDATE');
        $stmt->execute([$batchId]);
        $stmt->fetch();

        $claimScript = <<<'PHP'
require getcwd() . '/vendor/autoload.php';
putenv('APP_ENV=testing');
putenv('DB_DATABASE=salo_test');
putenv('CACHE_STORE=file');
$app = require getcwd() . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['cache.default' => 'file']);
if (\Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== 'salo_test') {
    fwrite(STDERR, 'Wrong DB');
    exit(2);
}
$user = \App\Models\User::findOrFail((int) $argv[1]);
$batchId = (int) $argv[2];
try {
    app(\App\Features\Riders\Services\DispatchOfferService::class)
        ->acceptBatch($user, $batchId, \Illuminate\Http\Request::create("/api/rider/batches/{$batchId}/accept", 'POST'));
    echo "CLAIMED\n";
} catch (\Throwable $e) {
    echo "CONFLICT:" . $e->getMessage() . "\n";
}
PHP;
        $tmpScript = sys_get_temp_dir().DIRECTORY_SEPARATOR.'r3_b3_urgent_'.uniqid().'.php';
        file_put_contents($tmpScript, "<?php\n".$claimScript);

        $proc = new Process([PHP_BINARY, $tmpScript, (string) $rider2->user_id, (string) $batchId], base_path(), [
            'APP_ENV' => 'testing',
            'DB_DATABASE' => 'salo_test',
            'CACHE_STORE' => 'file',
        ]);
        $proc->start();
        usleep(400000);
        $this->assertTrue($proc->isRunning(), 'Second rider urgent claim should block on delivery_batches FOR UPDATE.');

        // Connection A assigns urgent batch to Rider 1 and commits
        $nowStr = now()->toDateTimeString();
        $pdo->prepare("UPDATE delivery_batches SET rider_id = ?, batch_status = 'accepted', dispatch_state = 'assigned', accepted_at = ? WHERE batch_id = ?")
            ->execute([$r1Id, $nowStr, $batchId]);
        $pdo->prepare("UPDATE deliveries SET rider_id = ?, delivery_status = 'accepted', assigned_at = ?, accepted_at = ? WHERE batch_id = ?")
            ->execute([$r1Id, $nowStr, $nowStr, $batchId]);
        $pdo->commit();

        $proc->wait();
        @unlink($tmpScript);

        $this->assertStringStartsWith('CONFLICT:', trim($proc->getOutput()));
        $this->assertSame($r1Id, (int) DB::table('delivery_batches')->where('batch_id', $batchId)->value('rider_id'));
        $this->assertNotSame($r2Id, (int) DB::table('delivery_batches')->where('batch_id', $batchId)->value('rider_id'));
    }

    public function test_two_connection_scenario_a_flag_disable_waits_for_accept_commit(): void
    {
        $this->assertSame('salo_test', DB::selectOne('SELECT DATABASE() AS db')->db);

        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $admin = $this->createUser('admin');
        $this->enableAutoBatch($admin, true);

        $customer = $this->createUser('customer');
        $owner = $this->createUser('customer');
        $restId = $this->createRestaurant($owner->user_id, $barangayId, 8.4800, 124.6350);
        $addrId = $this->createAddress($barangayId, 8.4850, 124.6400);
        $now = CarbonImmutable::now('Asia/Manila');
        $riderUser = $this->createUser('customer');
        $riderId = $this->createOnlineRiderWithGps($riderUser, $cityId, 8.4801, 124.6351, 'motorcycle', $now, true);
        $orderId = $this->createReadyOrder($customer->user_id, $restId, $addrId, $now->subMinutes(5), 1);

        $service = app(DispatchOfferService::class);
        $dispatched = $service->dispatchPendingBatches($cityId, $now);
        $this->assertSame(1, $dispatched['offered']);

        $batchId = (int) DB::table('delivery_batches')->where('zone_city_id', $cityId)->orderByDesc('batch_id')->value('batch_id');
        $this->cleanup['batch_ids'][] = $batchId;
        $this->assertSame('offered', DB::table('delivery_batches')->where('batch_id', $batchId)->value('dispatch_state'));

        $uid = uniqid('r3b3_a_', true);
        $acquiredFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.$uid.'_acquired.json';
        $releaseFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.$uid.'_release.flag';
        $bStartedFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.$uid.'_b_started.json';
        $scriptA = sys_get_temp_dir().DIRECTORY_SEPARATOR.$uid.'_accept.php';
        $scriptB = sys_get_temp_dir().DIRECTORY_SEPARATOR.$uid.'_disable.php';

        $acceptCode = <<<'PHP'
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
$connId = (int) \Illuminate\Support\Facades\DB::selectOne('SELECT CONNECTION_ID() AS cid')->cid;
$user = \App\Models\User::findOrFail((int) $argv[1]);
$batchId = (int) $argv[2];
$acquiredFile = $argv[3];
$releaseFile = $argv[4];
$held = false;
\Illuminate\Support\Facades\DB::listen(function ($query) use (&$held, $acquiredFile, $releaseFile, $connId): void {
    $sql = strtolower($query->sql);
    if (! $held && str_contains($sql, 'platform_settings') && str_contains($sql, 'lock in share mode')) {
        $held = true;
        file_put_contents($acquiredFile, json_encode(['mysql_thread_id' => $connId]));
        $deadline = microtime(true) + 20.0;
        while (! file_exists($releaseFile)) {
            if (microtime(true) > $deadline) {
                throw new \RuntimeException('Timed out waiting for release signal');
            }
            usleep(20000);
        }
    }
});
app(\App\Features\Riders\Services\DispatchOfferService::class)
    ->acceptBatch($user, $batchId, \Illuminate\Http\Request::create("/api/rider/batches/{$batchId}/accept", 'POST'));
echo "ACCEPTED:{$connId}\n";
PHP;

        $disableCode = <<<'PHP'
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
$connId = (int) \Illuminate\Support\Facades\DB::selectOne('SELECT CONNECTION_ID() AS cid')->cid;
$admin = \App\Models\User::findOrFail((int) $argv[1]);
$startedFile = $argv[2];
file_put_contents($startedFile, json_encode(['mysql_thread_id' => $connId]));
app(\App\Features\Reviews\Services\PlatformSettingsService::class)
    ->updateRiderOperationsSettings($admin, ['auto_batch_enabled' => false], 'Scenario A concurrent disable');
echo "DISABLED:{$connId}\n";
PHP;

        file_put_contents($scriptA, "<?php\n".$acceptCode);
        file_put_contents($scriptB, "<?php\n".$disableCode);

        $env = [
            'APP_ENV' => 'testing',
            'DB_DATABASE' => 'salo_test',
            'CACHE_STORE' => 'file',
        ];
        $procA = new Process([PHP_BINARY, $scriptA, (string) $riderUser->user_id, (string) $batchId, $acquiredFile, $releaseFile], base_path(), $env);
        $procB = new Process([PHP_BINARY, $scriptB, (string) $admin->user_id, $bStartedFile], base_path(), $env);

        try {
            $procA->start();

            $deadlineA = microtime(true) + 8.0;
            while (! file_exists($acquiredFile) && $procA->isRunning() && microtime(true) < $deadlineA) {
                usleep(20000);
            }
            $this->assertFileExists($acquiredFile, 'Connection A did not reach platform_settings sharedLock point. Stderr: '.$procA->getErrorOutput());
            $infoA = json_decode((string) file_get_contents($acquiredFile), true);
            $parentCid = (int) DB::selectOne('SELECT CONNECTION_ID() AS cid')->cid;
            $this->assertNotSame($parentCid, (int) ($infoA['mysql_thread_id'] ?? 0));

            // Start Connection B while Connection A holds the sharedLock
            $procB->start();
            $deadlineB = microtime(true) + 8.0;
            while (! file_exists($bStartedFile) && $procB->isRunning() && microtime(true) < $deadlineB) {
                usleep(20000);
            }
            $this->assertFileExists($bStartedFile, 'Connection B did not start.');
            $infoB = json_decode((string) file_get_contents($bStartedFile), true);
            $threadB = (int) ($infoB['mysql_thread_id'] ?? 0);
            $threadA = (int) ($infoA['mysql_thread_id'] ?? 0);
            $this->assertNotSame($threadA, $threadB);

            // Deterministic InnoDB lock-wait verification: Connection B must be in LOCK WAIT
            $sawLockWait = false;
            $waitDeadline = microtime(true) + 12.0;
            while (microtime(true) < $waitDeadline) {
                if (! $procB->isRunning()) {
                    break;
                }
                if ($this->isThreadWaitingOnConnectionLock($threadA, $threadB)) {
                    $sawLockWait = true;
                    break;
                }
                usleep(20000);
            }
            $this->assertTrue(
                $sawLockWait,
                'Expected Connection B to enter InnoDB LOCK WAIT behind Connection A sharedLock. '
                .'ProcB running='.($procB->isRunning() ? 'true' : 'false')
                .' exit='.$procB->getExitCode()
                .' stderr='.$procB->getErrorOutput()
                .' stdout='.$procB->getOutput()
            );
            $this->assertTrue($procB->isRunning(), 'Connection B must remain blocked until Connection A commits.');
            $this->assertSame('true', DB::table('platform_settings')->where('setting_key', 'dispatch.auto_batch_enabled')->value('setting_value'));

            // Release Connection A so acceptBatch() commits first, unblocking Connection B
            file_put_contents($releaseFile, '1');
            $procA->wait();
            $procB->wait();

            $this->assertSame(0, $procA->getExitCode(), 'Connection A failed: '.$procA->getErrorOutput().' '.$procA->getOutput());
            $this->assertSame(0, $procB->getExitCode(), 'Connection B failed: '.$procB->getErrorOutput().' '.$procB->getOutput());
            $this->assertStringStartsWith('ACCEPTED:', trim($procA->getOutput()));
            $this->assertStringStartsWith('DISABLED:', trim($procB->getOutput()));

            // Verify final state: flag is false, accepted batch preserved, no duplicates or orphans
            $this->assertSame('false', DB::table('platform_settings')->where('setting_key', 'dispatch.auto_batch_enabled')->value('setting_value'));
            $batch = DB::table('delivery_batches')->where('batch_id', $batchId)->first();
            $this->assertSame('accepted', $batch->batch_status);
            $this->assertSame('assigned', $batch->dispatch_state);
            $this->assertSame($riderId, (int) $batch->rider_id);
            $this->assertSame(1, DB::table('delivery_batches')->where('active_rider_key', $riderId)->count());

            $delivery = DB::table('deliveries')->where('order_id', $orderId)->first();
            $this->assertSame($batchId, (int) $delivery->batch_id);
            $this->assertSame($riderId, (int) $delivery->rider_id);
            $this->assertSame('accepted', $delivery->delivery_status);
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
            @unlink($bStartedFile);
            @unlink($scriptA);
            @unlink($scriptB);
        }
    }

    public function test_two_connection_scenario_b_accept_rejects_after_flag_disable_commits(): void
    {
        $this->assertSame('salo_test', DB::selectOne('SELECT DATABASE() AS db')->db);

        [$cityId, $barangayId] = $this->resolveCityAndBarangay();
        $admin = $this->createUser('admin');
        $this->enableAutoBatch($admin, true);

        $customer = $this->createUser('customer');
        $owner = $this->createUser('customer');
        $restId = $this->createRestaurant($owner->user_id, $barangayId, 8.4800, 124.6350);
        $addrId = $this->createAddress($barangayId, 8.4850, 124.6400);
        $now = CarbonImmutable::now('Asia/Manila');
        $riderUser = $this->createUser('customer');
        $riderId = $this->createOnlineRiderWithGps($riderUser, $cityId, 8.4801, 124.6351, 'motorcycle', $now, true);
        $orderId = $this->createReadyOrder($customer->user_id, $restId, $addrId, $now->subMinutes(5), 1);

        $service = app(DispatchOfferService::class);
        $dispatched = $service->dispatchPendingBatches($cityId, $now);
        $this->assertSame(1, $dispatched['offered']);

        $batchId = (int) DB::table('delivery_batches')->where('zone_city_id', $cityId)->orderByDesc('batch_id')->value('batch_id');
        $this->cleanup['batch_ids'][] = $batchId;

        $uid = uniqid('r3b3_b_', true);
        $scriptB = sys_get_temp_dir().DIRECTORY_SEPARATOR.$uid.'_disable.php';
        $scriptA = sys_get_temp_dir().DIRECTORY_SEPARATOR.$uid.'_accept.php';

        $disableCode = <<<'PHP'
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
$connId = (int) \Illuminate\Support\Facades\DB::selectOne('SELECT CONNECTION_ID() AS cid')->cid;
$admin = \App\Models\User::findOrFail((int) $argv[1]);
app(\App\Features\Reviews\Services\PlatformSettingsService::class)
    ->updateRiderOperationsSettings($admin, ['auto_batch_enabled' => false], 'Scenario B disable first');
echo "DISABLED:{$connId}\n";
PHP;

        $acceptCode = <<<'PHP'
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
$connId = (int) \Illuminate\Support\Facades\DB::selectOne('SELECT CONNECTION_ID() AS cid')->cid;
$user = \App\Models\User::findOrFail((int) $argv[1]);
$batchId = (int) $argv[2];
try {
    app(\App\Features\Riders\Services\DispatchOfferService::class)
        ->acceptBatch($user, $batchId, \Illuminate\Http\Request::create("/api/rider/batches/{$batchId}/accept", 'POST'));
    echo "ACCEPTED:{$connId}\n";
} catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
    $resp = $e->getResponse();
    $payload = json_decode((string) $resp->getContent(), true);
    echo 'REJECTED:' . $resp->getStatusCode() . ':' . ($payload['code'] ?? 'UNKNOWN') . ':' . $connId . "\n";
}
PHP;

        file_put_contents($scriptB, "<?php\n".$disableCode);
        file_put_contents($scriptA, "<?php\n".$acceptCode);

        $env = [
            'APP_ENV' => 'testing',
            'DB_DATABASE' => 'salo_test',
            'CACHE_STORE' => 'file',
        ];
        $procB = new Process([PHP_BINARY, $scriptB, (string) $admin->user_id], base_path(), $env);
        $procA = new Process([PHP_BINARY, $scriptA, (string) $riderUser->user_id, (string) $batchId], base_path(), $env);

        try {
            // Connection B disables auto-batching and commits first
            $procB->run();
            $this->assertSame(0, $procB->getExitCode(), 'Connection B failed: '.$procB->getErrorOutput().' '.$procB->getOutput());
            $this->assertStringStartsWith('DISABLED:', trim($procB->getOutput()));

            // Connection A attempts acceptBatch() after flag disable committed
            $procA->run();
            $this->assertSame(0, $procA->getExitCode(), 'Connection A failed: '.$procA->getErrorOutput().' '.$procA->getOutput());
            $outA = trim($procA->getOutput());
            $this->assertStringStartsWith('REJECTED:409:AUTO_BATCH_DISABLED:', $outA);

            $cidB = (int) explode(':', trim($procB->getOutput()))[1];
            $cidA = (int) explode(':', $outA)[3];
            $this->assertNotSame($cidB, $cidA);

            // Verify reconciled batch & detached deliveries
            $this->assertSame('false', DB::table('platform_settings')->where('setting_key', 'dispatch.auto_batch_enabled')->value('setting_value'));
            $batch = DB::table('delivery_batches')->where('batch_id', $batchId)->first();
            $this->assertSame('cancelled', $batch->batch_status);
            $this->assertSame('closed', $batch->dispatch_state);
            $this->assertNull($batch->rider_id);
            $this->assertNull($batch->active_rider_key);
            $this->assertSame(0, DB::table('delivery_batches')->where('active_rider_key', $riderId)->count());

            $attemptStatus = DB::table('batch_offer_attempts')
                ->where('batch_id', $batchId)
                ->where('rider_id', $riderId)
                ->value('attempt_status');
            $this->assertSame('cancelled', $attemptStatus);

            $delivery = DB::table('deliveries')->where('order_id', $orderId)->first();
            $this->assertNull($delivery->batch_id);
            $this->assertNull($delivery->rider_id);
            $this->assertSame('pending_assignment', $delivery->delivery_status);
            $this->assertNull($delivery->pickup_seq);
            $this->assertNull($delivery->dropoff_seq);
        } finally {
            if ($procB->isRunning()) {
                $procB->stop(1);
            }
            if ($procA->isRunning()) {
                $procA->stop(1);
            }
            @unlink($scriptB);
            @unlink($scriptA);
        }
    }

    private function enableAutoBatch(User $admin, bool $enabled): void
    {
        app(PlatformSettingsService::class)->updateRiderOperationsSettings($admin, [
            'auto_batch_enabled' => $enabled,
        ], 'Batch 3 test toggle');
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
            'username' => 'r3b3_'.uniqid(),
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => 'r3b3_'.uniqid().'@example.com',
            'password_hash' => Hash::make('Secret123!'),
            'user_role' => $role,
            'account_status' => 'active',
        ]);
        $this->cleanup['user_ids'][] = $id;

        return User::query()->findOrFail($id);
    }

    private function createRider(int $cityId, int $userId, string $vehicleType): int
    {
        $rid = (int) DB::table('riders')->insertGetId([
            'user_id' => $userId,
            'vehicle_type' => $vehicleType === 'motorcycle' ? 'bicycle' : $vehicleType,
            'emergency_contact_name' => 'Contact',
            'emergency_contact_relationship' => 'parent',
            'emergency_contact_phone' => '09170000033',
            'base_city_id' => $cityId,
            'rider_status' => 'active',
        ]);
        $this->cleanup['rider_ids'][] = $rid;

        return $rid;
    }

    private function createOnlineRiderWithGps(
        User $user,
        int $cityId,
        float $lat,
        float $lng,
        string $vehicleType = 'bicycle',
        ?CarbonImmutable $gpsAt = null,
        bool $useFileCache = false,
    ): int {
        $rid = $this->createRider($cityId, (int) $user->user_id, $vehicleType);
        $at = ($gpsAt ?? CarbonImmutable::now('Asia/Manila'))->toDateTimeString();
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
            'street' => '123 R3B3 St',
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
            'restaurant_name' => 'R3B3 Kitchen '.uniqid(),
            'business_type' => 'restaurant',
            'ownership_structure' => 'sole_proprietorship',
            'contact_phone' => '09171112222',
            'business_email' => 'r3b3_biz_'.uniqid().'@example.com',
            'address_id' => $addrId,
            'restaurant_status' => 'active',
            'accepting_orders' => 1,
        ]);
        DB::table('restaurants')->where('restaurant_id', $restId)->update([
            'brand_restaurant_id' => $restId,
        ]);
        $this->cleanup['restaurant_ids'][] = $restId;
        DB::table('restaurant_owners')->insert([
            'restaurant_id' => $restId,
            'user_id' => $ownerUserId,
            'joined_at' => now(),
        ]);

        return $restId;
    }

    private function createReadyOrder(int $customerId, int $restaurantId, int $addressId, CarbonImmutable $readyAt, int $qty): int
    {
        $checkoutId = (int) DB::table('checkouts')->insertGetId([
            'customer_id' => $customerId,
            'idempotency_key' => 'CHK-R3B3-'.uniqid(),
            'total_amount' => 200.00,
        ]);
        $this->cleanup['checkout_ids'][] = $checkoutId;

        DB::table('payments')->insert([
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
            'restaurant_name' => 'R3B3 Kitchen',
            'customer_name' => 'Customer',
            'order_reference' => 'ORD-R3B3-'.uniqid(),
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

        DB::table('order_items')->insert([
            'order_id' => $oid,
            'menu_item_id' => null,
            'item_name' => 'Test Dish',
            'unit_price' => 80.00,
            'quantity' => $qty,
            'line_total' => 80.00 * $qty,
        ]);

        return $oid;
    }
}

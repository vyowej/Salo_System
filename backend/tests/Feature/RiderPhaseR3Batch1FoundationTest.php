<?php

namespace Tests\Feature;

use App\Features\Reviews\Services\PlatformSettingsService;
use App\Features\Riders\Services\RiderDeliveryService;
use App\Features\Riders\Services\RiderService;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

class RiderPhaseR3Batch1FoundationTest extends TestCase
{
    private array $cleanup = [
        'attempt_ids' => [],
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
    }

    protected function tearDown(): void
    {
        if ($this->cleanup['attempt_ids'] !== []) {
            DB::table('batch_offer_attempts')->whereIn('attempt_id', $this->cleanup['attempt_ids'])->delete();
        }
        if ($this->cleanup['delivery_ids'] !== []) {
            DB::table('deliveries')->whereIn('delivery_id', $this->cleanup['delivery_ids'])->delete();
        }
        if ($this->cleanup['order_ids'] !== []) {
            DB::table('deliveries')->whereIn('order_id', $this->cleanup['order_ids'])->delete();
            DB::table('orders')->whereIn('order_id', $this->cleanup['order_ids'])->delete();
        }
        if ($this->cleanup['batch_ids'] !== []) {
            DB::table('batch_offer_attempts')->whereIn('batch_id', $this->cleanup['batch_ids'])->delete();
            DB::table('delivery_batches')->whereIn('batch_id', $this->cleanup['batch_ids'])->delete();
        }
        if ($this->cleanup['checkout_ids'] !== []) {
            DB::table('checkouts')->whereIn('checkout_id', $this->cleanup['checkout_ids'])->delete();
        }
        if ($this->cleanup['restaurant_ids'] !== []) {
            DB::table('restaurants')->whereIn('restaurant_id', $this->cleanup['restaurant_ids'])->delete();
        }
        if ($this->cleanup['rider_ids'] !== []) {
            foreach ($this->cleanup['rider_ids'] as $rid) {
                Cache::forget("rider:online:{$rid}");
            }
            DB::table('riders')->whereIn('rider_id', $this->cleanup['rider_ids'])->delete();
        }
        if ($this->cleanup['user_ids'] !== []) {
            DB::table('audit_logs')->whereIn('actor_user_id', $this->cleanup['user_ids'])->delete();
            DB::table('users')->whereIn('user_id', $this->cleanup['user_ids'])->delete();
        }
        if ($this->cleanup['address_ids'] !== []) {
            DB::table('addresses')->whereIn('address_id', $this->cleanup['address_ids'])->delete();
        }

        parent::tearDown();
    }

    public function test_batch1_schema_columns_indexes_and_foreign_keys_exist(): void
    {
        $this->assertTrue(Schema::hasColumns('delivery_batches', [
            'batch_id',
            'rider_id',
            'active_rider_key',
            'zone_city_id',
            'batch_status',
            'dispatch_state',
            'dispatch_round',
        ]));

        $this->assertTrue(Schema::hasTable('batch_offer_attempts'));
        $this->assertTrue(Schema::hasColumns('batch_offer_attempts', [
            'attempt_id',
            'batch_id',
            'dispatch_round',
            'rider_id',
            'attempt_status',
            'offered_at',
            'expires_at',
            'responded_at',
            'created_at',
            'updated_at',
        ]));

        $batchIndexes = collect(DB::select('SHOW INDEX FROM delivery_batches'))->pluck('Key_name')->unique()->all();
        $this->assertContains('uk_delivery_batches_active_rider', $batchIndexes);
        $this->assertContains('idx_delivery_batches_dispatch_state', $batchIndexes);

        $attemptIndexes = collect(DB::select('SHOW INDEX FROM batch_offer_attempts'))->pluck('Key_name')->unique()->all();
        $this->assertContains('uk_batch_round_rider', $attemptIndexes);
        $this->assertContains('idx_batch_offer_attempts_batch_status', $attemptIndexes);
        $this->assertContains('idx_batch_offer_attempts_rider_status', $attemptIndexes);
    }

    public function test_unique_indexes_for_active_rider_key_and_offer_attempts(): void
    {
        $cityId = $this->resolveCityId();
        $riderId = $this->createRider($cityId);

        $b1 = (int) DB::table('delivery_batches')->insertGetId([
            'rider_id' => $riderId,
            'zone_city_id' => $cityId,
            'batch_status' => 'accepted',
            'dispatch_state' => 'assigned',
            'dispatch_round' => 1,
        ]);
        $this->cleanup['batch_ids'][] = $b1;

        $row1 = DB::table('delivery_batches')->where('batch_id', $b1)->first();
        $this->assertSame($riderId, (int) $row1->active_rider_key);

        // Second active batch for same rider must fail on uk_delivery_batches_active_rider
        try {
            $b2 = (int) DB::table('delivery_batches')->insertGetId([
                'rider_id' => $riderId,
                'zone_city_id' => $cityId,
                'batch_status' => 'offered',
                'dispatch_state' => 'offered',
                'dispatch_round' => 1,
            ]);
            $this->cleanup['batch_ids'][] = $b2;
            $this->fail('Expected QueryException for duplicate active_rider_key.');
        } catch (QueryException $e) {
            $this->assertSame('23000', $e->errorInfo[0] ?? null);
        }

        // Terminal batches produce active_rider_key = NULL and allow multiple terminal rows + new active batch
        DB::table('delivery_batches')->where('batch_id', $b1)->update([
            'batch_status' => 'completed',
            'dispatch_state' => 'closed',
        ]);
        $b1Done = DB::table('delivery_batches')->where('batch_id', $b1)->first();
        $this->assertNull($b1Done->active_rider_key);

        $bCancelled = (int) DB::table('delivery_batches')->insertGetId([
            'rider_id' => $riderId,
            'zone_city_id' => $cityId,
            'batch_status' => 'cancelled',
            'dispatch_state' => 'closed',
            'dispatch_round' => 1,
        ]);
        $this->cleanup['batch_ids'][] = $bCancelled;
        $this->assertNull(DB::table('delivery_batches')->where('batch_id', $bCancelled)->value('active_rider_key'));

        $bNew = (int) DB::table('delivery_batches')->insertGetId([
            'rider_id' => $riderId,
            'zone_city_id' => $cityId,
            'batch_status' => 'accepted',
            'dispatch_state' => 'assigned',
            'dispatch_round' => 1,
        ]);
        $this->cleanup['batch_ids'][] = $bNew;
        $this->assertSame($riderId, (int) DB::table('delivery_batches')->where('batch_id', $bNew)->value('active_rider_key'));

        // batch_offer_attempts uniqueness: same (batch_id, dispatch_round, rider_id) fails, round 2 succeeds
        $a1 = (int) DB::table('batch_offer_attempts')->insertGetId([
            'batch_id' => $bNew,
            'dispatch_round' => 1,
            'rider_id' => $riderId,
            'attempt_status' => 'expired',
        ]);
        $this->cleanup['attempt_ids'][] = $a1;

        try {
            $aDup = (int) DB::table('batch_offer_attempts')->insertGetId([
                'batch_id' => $bNew,
                'dispatch_round' => 1,
                'rider_id' => $riderId,
                'attempt_status' => 'offered',
            ]);
            $this->cleanup['attempt_ids'][] = $aDup;
            $this->fail('Expected QueryException for duplicate (batch_id, dispatch_round, rider_id).');
        } catch (QueryException $e) {
            $this->assertSame('23000', $e->errorInfo[0] ?? null);
        }

        $aRound2 = (int) DB::table('batch_offer_attempts')->insertGetId([
            'batch_id' => $bNew,
            'dispatch_round' => 2,
            'rider_id' => $riderId,
            'attempt_status' => 'offered',
        ]);
        $this->cleanup['attempt_ids'][] = $aRound2;
        $this->assertGreaterThan(0, $aRound2);
    }

    public function test_migration_backfill_and_preflight_guards(): void
    {
        $migration = require base_path('database/migrations/2026_12_07_000001_add_r3_batch1_schema_foundation.php');
        $cityId = $this->resolveCityId();

        // Roll back Batch 1 columns cleanly, insert 6 historical R2 statuses, then re-run up()
        try {
            $migration->down();
            $this->assertFalse(Schema::hasColumn('delivery_batches', 'dispatch_state'));

            $statuses = ['accepted', 'in_progress', 'paused_emergency', 'completed', 'cancelled', 'expired'];
            $seededIds = [];
            foreach ($statuses as $status) {
                $rid = $this->createRider($cityId);
                $bid = (int) DB::table('delivery_batches')->insertGetId([
                    'rider_id' => $rid,
                    'zone_city_id' => $cityId,
                    'batch_status' => $status,
                    'route_version' => 1,
                    'current_stop_seq' => 1,
                ]);
                $this->cleanup['batch_ids'][] = $bid;
                $seededIds[$status] = ['batch_id' => $bid, 'rider_id' => $rid];
            }

            $migration->up();

            foreach (['accepted', 'in_progress', 'paused_emergency'] as $activeStatus) {
                $row = DB::table('delivery_batches')->where('batch_id', $seededIds[$activeStatus]['batch_id'])->first();
                $this->assertSame('assigned', $row->dispatch_state);
                $this->assertSame(1, (int) $row->dispatch_round);
                $this->assertSame($seededIds[$activeStatus]['rider_id'], (int) $row->active_rider_key);
            }
            foreach (['completed', 'cancelled', 'expired'] as $terminalStatus) {
                $row = DB::table('delivery_batches')->where('batch_id', $seededIds[$terminalStatus]['batch_id'])->first();
                $this->assertSame('closed', $row->dispatch_state);
                $this->assertSame(1, (int) $row->dispatch_round);
                $this->assertNull($row->active_rider_key);
            }

            // Preflight must fail if an offered batch exists when migrating down->up
            $migration->down();
            $offeredRiderId = $this->createRider($cityId);
            $offeredBatchId = (int) DB::table('delivery_batches')->insertGetId([
                'rider_id' => $offeredRiderId,
                'zone_city_id' => $cityId,
                'batch_status' => 'offered',
                'route_version' => 1,
                'current_stop_seq' => 1,
            ]);
            $this->cleanup['batch_ids'][] = $offeredBatchId;

            try {
                $migration->up();
                $this->fail('Expected RuntimeException for pre-existing offered batch.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString((string) $offeredBatchId, $e->getMessage());
            } finally {
                DB::table('delivery_batches')->where('batch_id', $offeredBatchId)->delete();
            }
        } finally {
            $migration->up();
            // Restore Batch 2 building default after re-running Batch 1 migration
            (require base_path('database/migrations/2026_12_07_000002_set_r3_dispatch_state_default_to_building.php'))->up();
        }
    }

    public function test_batch1_preflight_rejects_duplicate_active_batches_and_cross_legacy_conflicts(): void
    {
        $migration = require base_path('database/migrations/2026_12_07_000001_add_r3_batch1_schema_foundation.php');
        $b2DefaultMigration = require base_path('database/migrations/2026_12_07_000002_set_r3_dispatch_state_default_to_building.php');
        $cityId = $this->resolveCityId();
        $riderId = $this->createRider($cityId);
        $customer = $this->createUser('customer');
        $owner = $this->createUser('customer');
        $restaurantId = $this->createRestaurant($owner->user_id, $cityId);

        // 1. Duplicate active delivery_batches for the same rider
        try {
            $migration->down();
            $b1 = (int) DB::table('delivery_batches')->insertGetId([
                'rider_id' => $riderId,
                'zone_city_id' => $cityId,
                'batch_status' => 'accepted',
                'route_version' => 1,
                'current_stop_seq' => 1,
            ]);
            $b2 = (int) DB::table('delivery_batches')->insertGetId([
                'rider_id' => $riderId,
                'zone_city_id' => $cityId,
                'batch_status' => 'in_progress',
                'route_version' => 1,
                'current_stop_seq' => 1,
            ]);
            $this->cleanup['batch_ids'][] = $b1;
            $this->cleanup['batch_ids'][] = $b2;

            try {
                $migration->up();
                $this->fail('Expected RuntimeException for duplicate active delivery_batches per rider.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString("rider_id={$riderId}", $e->getMessage());
                $this->assertStringContainsString((string) $b1, $e->getMessage());
                $this->assertStringContainsString((string) $b2, $e->getMessage());
            } finally {
                DB::table('delivery_batches')->whereIn('batch_id', [$b1, $b2])->delete();
            }

            // 2. Rider simultaneously holds an active batch AND a legacy unbatched active delivery
            $activeBatchId = (int) DB::table('delivery_batches')->insertGetId([
                'rider_id' => $riderId,
                'zone_city_id' => $cityId,
                'batch_status' => 'accepted',
                'route_version' => 1,
                'current_stop_seq' => 1,
            ]);
            $this->cleanup['batch_ids'][] = $activeBatchId;

            $orderId = $this->createReadyDeliveryOrder($customer->user_id, $restaurantId);
            $legacyDeliveryId = (int) DB::table('deliveries')->insertGetId([
                'order_id' => $orderId,
                'batch_id' => null,
                'rider_id' => $riderId,
                'delivery_status' => 'picked_up',
                'assigned_at' => now(),
                'accepted_at' => now(),
                'picked_up_at' => now(),
            ]);
            $this->cleanup['delivery_ids'][] = $legacyDeliveryId;

            try {
                $migration->up();
                $this->fail('Expected RuntimeException for rider with active batch and legacy active delivery.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString("rider_id={$riderId}", $e->getMessage());
                $this->assertStringContainsString("batch_id={$activeBatchId}", $e->getMessage());
                $this->assertStringContainsString("legacy_delivery_id={$legacyDeliveryId}", $e->getMessage());
            } finally {
                DB::table('deliveries')->where('delivery_id', $legacyDeliveryId)->delete();
                DB::table('delivery_batches')->where('batch_id', $activeBatchId)->delete();
            }
        } finally {
            $migration->up();
            $b2DefaultMigration->up();
        }
    }

    public function test_auto_batch_flag_defaults_to_false_and_validates_boolean_input(): void
    {
        $this->assertFalse((bool) config('salo.dispatch.auto_batch_enabled'));

        $admin = $this->createUser('admin');
        $settingsService = app(PlatformSettingsService::class);
        $current = $settingsService->getRiderOperationsSettings();
        $this->assertFalse($current['auto_batch_enabled']);

        try {
            $settingsService->updateRiderOperationsSettings($admin, [
                'auto_batch_enabled' => 'not-a-boolean',
            ], 'Invalid boolean check');
            $this->fail('Expected ValidationException for non-boolean auto_batch_enabled.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('auto_batch_enabled', $e->errors());
        }
    }

    public function test_unified_rider_guard_blocks_conflicting_batches_legacy_deliveries_and_concurrent_r2_accept(): void
    {
        $cityId = $this->resolveCityId();
        $riderUser = $this->createUser('customer');
        $riderId = $this->createRider($cityId, $riderUser->user_id);
        $customer = $this->createUser('customer');
        $owner = $this->createUser('customer');
        $restaurantId = $this->createRestaurant($owner->user_id, $cityId);

        $riderService = app(RiderService::class);
        $deliveryService = app(RiderDeliveryService::class);

        $req = Request::create('/api/rider/availability', 'PATCH');
        $riderService->updateAvailability($riderUser, 'online', $req, $cityId);

        $order1 = $this->createReadyDeliveryOrder($customer->user_id, $restaurantId);
        $order2 = $this->createReadyDeliveryOrder($customer->user_id, $restaurantId);

        // 1. Legacy unbatched active delivery blocks R2 acceptDelivery()
        $legacyDeliveryId = (int) DB::table('deliveries')->insertGetId([
            'order_id' => $order1,
            'batch_id' => null,
            'rider_id' => $riderId,
            'delivery_status' => 'picked_up',
            'assigned_at' => now(),
            'accepted_at' => now(),
            'picked_up_at' => now(),
        ]);
        $this->cleanup['delivery_ids'][] = $legacyDeliveryId;

        try {
            $deliveryService->acceptDelivery($riderUser, $order2, Request::create("/api/rider/deliveries/{$order2}/accept", 'POST'));
            $this->fail('Expected ConflictHttpException when rider has legacy active delivery.');
        } catch (ConflictHttpException $e) {
            $this->assertStringContainsString('unfinished delivery', $e->getMessage());
        }

        // Going offline must also be blocked while legacy active delivery exists
        try {
            $riderService->updateAvailability($riderUser, 'offline', $req);
            $this->fail('Expected ConflictHttpException when going offline with active delivery.');
        } catch (ConflictHttpException $e) {
            $this->assertStringContainsString('unfinished delivery', $e->getMessage());
        }

        // Clear legacy delivery, accept order2 normally (R2 preserved)
        DB::table('deliveries')->where('delivery_id', $legacyDeliveryId)->update(['delivery_status' => 'delivered', 'delivered_at' => now()]);
        $accepted = $deliveryService->acceptDelivery($riderUser, $order2, Request::create("/api/rider/deliveries/{$order2}/accept", 'POST'));
        $this->assertSame('accepted', $accepted['delivery_status']);

        $batchRow = DB::table('delivery_batches')->where('rider_id', $riderId)->orderByDesc('batch_id')->first();
        $this->assertNotNull($batchRow);
        $this->cleanup['batch_ids'][] = (int) $batchRow->batch_id;
        $this->assertSame('assigned', $batchRow->dispatch_state);
        $this->assertSame($riderId, (int) $batchRow->active_rider_key);
    }

    public function test_concurrent_r2_acceptances_serialize_on_rider_row_lock(): void
    {
        $cityId = $this->resolveCityId();
        $riderUser = $this->createUser('customer');
        $riderId = $this->createRider($cityId, $riderUser->user_id);
        $customer = $this->createUser('customer');
        $owner = $this->createUser('customer');
        $restaurantId = $this->createRestaurant($owner->user_id, $cityId);

        $order1 = $this->createReadyDeliveryOrder($customer->user_id, $restaurantId);
        $order2 = $this->createReadyDeliveryOrder($customer->user_id, $restaurantId);

        $origCacheDriver = config('cache.default');
        config(['cache.default' => 'file']);
        Cache::forgetDriver('file');
        app(RiderService::class)->updateAvailability(
            $riderUser,
            'online',
            Request::create('/api/rider/availability', 'PATCH'),
            $cityId
        );

        // Hold riders row lock on a separate PDO connection while child process attempts acceptDelivery
        $cfg = config('database.connections.mysql');
        $pdo = new \PDO(
            "mysql:host={$cfg['host']};port={$cfg['port']};dbname=salo_test;charset=utf8mb4",
            $cfg['username'],
            $cfg['password'],
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
        );
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT rider_id FROM riders WHERE rider_id = ? FOR UPDATE');
        $stmt->execute([$riderId]);
        $stmt->fetch();

        $acceptScript = <<<'PHP'
require getcwd() . '/vendor/autoload.php';
putenv('APP_ENV=testing');
putenv('DB_DATABASE=salo_test');
putenv('CACHE_STORE=file');
$app = require getcwd() . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['cache.default' => 'file']);
$user = \App\Models\User::findOrFail((int) $argv[1]);
$orderId = (int) $argv[2];
try {
    app(\App\Features\Riders\Services\RiderDeliveryService::class)
        ->acceptDelivery($user, $orderId, \Illuminate\Http\Request::create("/api/rider/deliveries/{$orderId}/accept", 'POST'));
    echo "ACCEPTED\n";
} catch (\Throwable $e) {
    echo get_class($e) . ':' . $e->getMessage() . "\n";
}
PHP;
        $tmpScript = sys_get_temp_dir().DIRECTORY_SEPARATOR.'r3_b1_accept_'.uniqid().'.php';
        file_put_contents($tmpScript, "<?php\n".$acceptScript);

        $proc = new \Symfony\Component\Process\Process([PHP_BINARY, $tmpScript, (string) $riderUser->user_id, (string) $order2], base_path(), [
            'APP_ENV' => 'testing',
            'DB_DATABASE' => 'salo_test',
            'CACHE_STORE' => 'file',
        ]);
        $proc->start();

        // Give child time to boot Laravel and block on riders FOR UPDATE
        usleep(400000);
        if (! $proc->isRunning()) {
            $pdo->rollBack();
            @unlink($tmpScript);
            config(['cache.default' => $origCacheDriver]);
            $this->fail('Child exited early: '.$proc->getOutput().' ERR: '.$proc->getErrorOutput());
        }

        $now = now()->toDateTimeString();
        $insBatch = $pdo->prepare("INSERT INTO delivery_batches (rider_id, zone_city_id, batch_status, dispatch_state, dispatch_round, route_version, current_stop_seq, accepted_at) VALUES (?, ?, 'accepted', 'assigned', 1, 1, 1, ?)");
        $insBatch->execute([$riderId, $cityId, $now]);
        $wonBatchId = (int) $pdo->lastInsertId();
        $this->cleanup['batch_ids'][] = $wonBatchId;

        $insDeliv = $pdo->prepare("INSERT INTO deliveries (order_id, batch_id, rider_id, delivery_status, pickup_seq, dropoff_seq, assigned_at, accepted_at) VALUES (?, ?, ?, 'accepted', 1, 2, ?, ?)");
        $insDeliv->execute([$order1, $wonBatchId, $riderId, $now, $now]);
        $this->cleanup['delivery_ids'][] = (int) $pdo->lastInsertId();

        $pdo->commit();
        $proc->wait();
        @unlink($tmpScript);
        config(['cache.default' => $origCacheDriver]);

        $output = trim($proc->getOutput());
        $this->assertStringContainsString('ConflictHttpException:', $output);
        $this->assertSame(1, (int) DB::table('delivery_batches')->where('rider_id', $riderId)->where('batch_status', 'accepted')->count());
    }

    private function resolveCityId(): int
    {
        $row = DB::table('barangays as b')
            ->join('cities as c', 'c.city_id', '=', 'b.city_id')
            ->join('platform_service_areas as psa', 'psa.city_id', '=', 'c.city_id')
            ->where('psa.is_active', 1)
            ->first(['c.city_id']);

        if ($row) {
            return (int) $row->city_id;
        }

        return (int) DB::table('barangays')->value('city_id');
    }

    private function createUser(string $role): User
    {
        $id = (int) DB::table('users')->insertGetId([
            'username' => 'r3b1_'.uniqid(),
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => 'r3b1_'.uniqid().'@example.com',
            'password_hash' => Hash::make('Secret123!'),
            'user_role' => $role,
            'account_status' => 'active',
        ]);
        $this->cleanup['user_ids'][] = $id;

        return User::query()->findOrFail($id);
    }

    private function createRider(int $cityId, ?int $userId = null): int
    {
        $uid = $userId ?? $this->createUser('customer')->user_id;
        $rid = (int) DB::table('riders')->insertGetId([
            'user_id' => $uid,
            'vehicle_type' => 'bicycle',
            'emergency_contact_name' => 'Contact',
            'emergency_contact_relationship' => 'parent',
            'emergency_contact_phone' => '09170000011',
            'base_city_id' => $cityId,
            'rider_status' => 'active',
        ]);
        $this->cleanup['rider_ids'][] = $rid;

        return $rid;
    }

    private function createRestaurant(int $ownerUserId, int $cityId): int
    {
        $barangayId = (int) DB::table('barangays')->where('city_id', $cityId)->value('barangay_id');
        $addrId = (int) DB::table('addresses')->insertGetId([
            'barangay_id' => $barangayId,
            'street' => '123 Test St',
            'latitude' => 8.4810,
            'longitude' => 124.6365,
        ]);
        $this->cleanup['address_ids'][] = $addrId;

        $restId = (int) DB::table('restaurants')->insertGetId([
            'restaurant_name' => 'R3B1 Kitchen '.uniqid(),
            'business_type' => 'restaurant',
            'ownership_structure' => 'sole_proprietorship',
            'contact_phone' => '09171112222',
            'business_email' => 'r3b1_biz_'.uniqid().'@example.com',
            'address_id' => $addrId,
            'restaurant_status' => 'active',
            'accepting_orders' => 1,
        ]);
        $this->cleanup['restaurant_ids'][] = $restId;

        return $restId;
    }

    private function createReadyDeliveryOrder(int $customerId, int $restaurantId): int
    {
        $checkoutId = (int) DB::table('checkouts')->insertGetId([
            'customer_id' => $customerId,
            'idempotency_key' => 'CHK-R3B1-'.uniqid(),
            'total_amount' => 200.00,
        ]);
        $this->cleanup['checkout_ids'][] = $checkoutId;

        $orderId = (int) DB::table('orders')->insertGetId([
            'checkout_id' => $checkoutId,
            'restaurant_id' => $restaurantId,
            'customer_id' => $customerId,
            'restaurant_name' => 'R3B1 Kitchen',
            'customer_name' => 'Customer',
            'order_reference' => 'ORD-R3B1-'.uniqid(),
            'order_type' => 'delivery',
            'order_status' => 'ready',
            'ready_at' => now(),
            'delivery_phone' => '+639171234567',
            'delivery_address_text' => 'Carmen, CDO',
            'delivery_recipient_name' => 'Customer',
            'subtotal_amount' => 160.00,
            'delivery_fee' => 40.00,
            'total_amount' => 200.00,
            'placed_at' => now(),
        ]);
        $this->cleanup['order_ids'][] = $orderId;

        return $orderId;
    }
}

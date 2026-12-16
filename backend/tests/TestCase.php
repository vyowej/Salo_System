<?php

namespace Tests;

use App\Features\Riders\Services\RouteExecutionService;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $connection = config('database.default');
        $configuredDatabase = config("database.connections.{$connection}.database");

        if ($configuredDatabase !== 'salo_test') {
            $this->fail("Unsafe test database configuration: expected 'salo_test', got '{$configuredDatabase}'.");
        }

        try {
            $actualDatabase = DB::selectOne('SELECT DATABASE() AS db')?->db;
        } catch (\Throwable $e) {
            $this->fail('Could not verify active test database connection to salo_test: '.$e->getMessage());
        }

        if ($actualDatabase !== 'salo_test') {
            $this->fail("Unsafe active test database: expected 'salo_test', connected to '{$actualDatabase}'.");
        }
    }

    protected function confirmRestaurantPickupHandoff(int $orderId): array
    {
        $order = DB::table('orders')
            ->where('order_id', $orderId)
            ->first(['restaurant_id']);
        if (! $order) {
            $this->fail("Cannot confirm handoff: order {$orderId} does not exist.");
        }

        $ownerUserId = DB::table('restaurant_owners')
            ->where('restaurant_id', (int) $order->restaurant_id)
            ->value('user_id');
        $owner = $ownerUserId !== null
            ? User::query()->where('user_id', (int) $ownerUserId)->first()
            : null;
        if (! $owner) {
            $this->fail("Cannot confirm handoff: restaurant for order {$orderId} has no owner.");
        }

        return app(RouteExecutionService::class)->confirmRestaurantHandoff(
            $owner,
            $orderId,
            (int) $order->restaurant_id,
            Request::create("/api/restaurant/orders/{$orderId}/confirm-pickup-handoff", 'POST'),
        );
    }
}

<?php

namespace Tests\Unit;

use App\Features\Connect\Events\OrderStatusUpdated;
use App\Features\Connect\Services\OrderRealtimeEventDispatcher;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

class OrderRealtimeEventDispatcherTest extends TestCase
{
    public function test_broadcast_failure_is_logged_without_failing_the_committed_operation(): void
    {
        $event = new OrderStatusUpdated(42, 'arrived', null, now()->toIso8601String());
        $events = Mockery::mock(Dispatcher::class);
        $events->shouldReceive('dispatch')
            ->once()
            ->with($event)
            ->andThrow(new BroadcastException('Pusher is unavailable.'));

        Log::shouldReceive('warning')
            ->once()
            ->withArgs(static function (string $message, array $context): bool {
                return $message === 'Order realtime event could not be broadcast after the order transaction committed.'
                    && $context['order_id'] === 42
                    && $context['event'] === OrderStatusUpdated::class
                    && $context['error'] === 'Pusher is unavailable.';
            });

        $dispatcher = new OrderRealtimeEventDispatcher($events);
        $dispatcher->dispatch($event, 42);
    }
}

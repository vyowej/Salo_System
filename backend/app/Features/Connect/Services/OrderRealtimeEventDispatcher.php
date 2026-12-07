<?php

namespace App\Features\Connect\Services;

use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\Log;

class OrderRealtimeEventDispatcher
{
    public function __construct(
        private readonly Dispatcher $events,
    ) {}

    public function dispatch(ShouldBroadcastNow $event, int $orderId): void
    {
        try {
            $this->events->dispatch($event);
        } catch (BroadcastException $exception) {
            Log::warning('Order realtime event could not be broadcast after the order transaction committed.', [
                'order_id' => $orderId,
                'event' => get_class($event),
                'error' => $exception->getMessage(),
            ]);
        }
    }
}

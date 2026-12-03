<?php

declare(strict_types=1);

use App\Features\Admin\Services\AdminOrderService;
use App\Features\Connect\Services\OrderConnectService;
use App\Features\Riders\Services\RiderDeliveryService;
use App\Features\Riders\Services\RouteExecutionService;
use App\Features\Riders\Services\VerificationCodeService;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (DB::connection()->getDatabaseName() !== 'salo_test') {
    fwrite(STDERR, 'Refusing to run concurrency worker outside salo_test.'.PHP_EOL);
    exit(2);
}

$input = json_decode($argv[1] ?? '{}', true);
$action = (string) ($input['action'] ?? '');
$readyFile = (string) ($input['ready_file'] ?? '');
$goFile = (string) ($input['go_file'] ?? '');
$delayMs = (int) ($input['delay_ms'] ?? 0);

if ($readyFile !== '') {
    file_put_contents($readyFile, '1');
}
if ($goFile !== '') {
    $deadline = microtime(true) + 10.0;
    while (! file_exists($goFile) && microtime(true) < $deadline) {
        usleep(5000);
    }
}
if ($delayMs > 0) {
    usleep($delayMs * 1000);
}

try {
    $orderId = (int) ($input['order_id'] ?? 0);
    $userId = (int) ($input['user_id'] ?? 0);
    $expectedVersion = isset($input['expected_route_version']) ? (int) $input['expected_route_version'] : null;
    $user = $userId > 0 ? User::findOrFail($userId) : null;
    $req = Request::create('/api/concurrency-test', 'POST');

    $result = match ($action) {
        'accept' => app(RiderDeliveryService::class)->acceptDelivery($user, $orderId, $req),
        'admin_cancel' => app(AdminOrderService::class)->cancelOrder($orderId, 'Concurrent admin cancel', null, $user, $req),
        'unreachable_cancel' => ['cancelled' => app(OrderConnectService::class)->evaluateUnreachableCancellation($orderId)],
        'deliver' => app(RiderDeliveryService::class)->markDelivered($user, $orderId, 299.00, $req, [], $expectedVersion),
        'fail' => app(RiderDeliveryService::class)->markFailed($user, $orderId, 'Concurrent rider failure', null, $req, $expectedVersion),
        'resolve_expired_call' => (static function () use ($orderId, $input): array {
            app(OrderConnectService::class)->resolveExpiredCall($orderId, (int) ($input['call_log_id'] ?? 0));

            return ['resolved' => true];
        })(),
        'respond_call' => app(OrderConnectService::class)->respondToCall($user, $orderId, (string) ($input['call_action'] ?? 'decline'), $req),
        'verify_pin' => app(RouteExecutionService::class)->verifyDeliveryPin($user, $orderId, [
            'delivery_pin' => app(VerificationCodeService::class)->deriveDeliveryPin($orderId),
            'expected_route_version' => $expectedVersion ?? 2,
        ], $req),
        default => throw new InvalidArgumentException("Unknown action: {$action}"),
    };

    echo json_encode(['ok' => true, 'status' => 200, 'result' => $result]);
    exit(0);
} catch (HttpExceptionInterface $e) {
    echo json_encode(['ok' => false, 'status' => $e->getStatusCode(), 'error' => $e->getMessage()]);
    exit(0);
} catch (\Throwable $e) {
    echo json_encode(['ok' => false, 'status' => 500, 'error' => get_class($e).': '.$e->getMessage()]);
    exit(0);
}

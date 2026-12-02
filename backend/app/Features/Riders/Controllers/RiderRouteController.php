<?php

namespace App\Features\Riders\Controllers;

use App\Features\Riders\Services\RouteExecutionService;
use App\Features\Riders\Services\RoutePlannerService;
use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RiderRouteController extends Controller
{
    public function __construct(
        private readonly RoutePlannerService $routePlannerService,
        private readonly RouteExecutionService $routeExecutionService,
    ) {}

    public function current(Request $request): JsonResponse
    {
        $route = $this->routePlannerService->buildCurrentRoute($request->user());

        return ApiResponse::success(
            data: ['route' => $route],
            message: 'Current route retrieved.',
        );
    }

    public function arrive(Request $request, int $seq): JsonResponse
    {
        $validated = $request->validate([
            'expected_route_version' => ['required', 'integer', 'min:1'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
        ]);

        $result = $this->routeExecutionService->arriveAtStop($request->user(), $seq, $validated, $request);

        return ApiResponse::success(
            data: $result,
            message: $seq === 1 ? 'Marked as arrived at pickup.' : 'Marked as arrived at drop-off.',
        );
    }

    public function pickup(Request $request, int $seq): JsonResponse
    {
        $validated = $request->validate([
            'order_id' => ['required', 'integer', 'min:1'],
            'pickup_code' => ['required', 'string', 'regex:/^\d{4}$/'],
            'expected_route_version' => ['required', 'integer', 'min:1'],
        ]);

        $result = $this->routeExecutionService->verifyPickup($request->user(), $seq, $validated, $request);

        return ApiResponse::success(
            data: $result,
            message: 'Pickup verified and order is now out for delivery.',
        );
    }

    public function verifyPin(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'delivery_pin' => ['required', 'string', 'regex:/^\d{4}$/'],
            'expected_route_version' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        $result = $this->routeExecutionService->verifyDeliveryPin($request->user(), $id, $validated, $request);

        return ApiResponse::success(
            data: $result,
            message: 'Delivery PIN verified and customer marked as reached.',
        );
    }
}

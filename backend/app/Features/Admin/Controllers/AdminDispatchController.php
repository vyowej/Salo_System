<?php

namespace App\Features\Admin\Controllers;

use App\Features\Admin\Requests\AssignAdminDispatchRequest;
use App\Features\Admin\Requests\ReassignAdminDeliveryRequest;
use App\Features\Admin\Services\AdminDispatchService;
use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminDispatchController extends Controller
{
    public function __construct(
        private readonly AdminDispatchService $adminDispatchService,
    ) {}

    public function board(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'zone_city_id' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return ApiResponse::success(
            data: $this->adminDispatchService->getBoard($validated),
            message: 'Admin dispatch board retrieved.',
        );
    }

    public function assign(AssignAdminDispatchRequest $request): JsonResponse
    {
        return ApiResponse::success(
            data: $this->adminDispatchService->assign(
                $request->user(),
                $request->validated(),
                $request,
            ),
            message: 'Delivery assignment completed.',
        );
    }

    public function reassign(ReassignAdminDeliveryRequest $request, int $orderId): JsonResponse
    {
        return ApiResponse::success(
            data: $this->adminDispatchService->reassignDelivery(
                $request->user(),
                $orderId,
                $request->validated(),
                $request,
            ),
            message: 'Delivery reassigned.',
        );
    }
}

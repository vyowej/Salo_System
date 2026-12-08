<?php

namespace App\Features\Riders\Controllers;

use App\Features\Riders\Requests\ReportBatchEmergencyRequest;
use App\Features\Riders\Services\DispatchOfferService;
use App\Features\Riders\Services\RouteExecutionService;
use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RiderBatchController extends Controller
{
    public function __construct(
        private readonly DispatchOfferService $dispatchOfferService,
        private readonly RouteExecutionService $routeExecutionService,
    ) {}

    public function offer(Request $request): JsonResponse
    {
        return ApiResponse::success(
            data: $this->dispatchOfferService->getCurrentOfferForRider($request->user()),
            message: 'Batch offer status retrieved.',
        );
    }

    public function accept(Request $request, int $batchId): JsonResponse
    {
        return ApiResponse::success(
            data: $this->dispatchOfferService->acceptBatch($request->user(), $batchId, $request),
            message: 'Batch accepted.',
        );
    }

    public function decline(Request $request, int $batchId): JsonResponse
    {
        $reason = $request->input('reason');
        $cleanReason = is_string($reason) && trim($reason) !== '' ? mb_substr(trim($reason), 0, 255) : null;

        return ApiResponse::success(
            data: $this->dispatchOfferService->declineBatch($request->user(), $batchId, $request, $cleanReason),
            message: 'Batch offer declined.',
        );
    }

    public function emergency(ReportBatchEmergencyRequest $request, int $batchId): JsonResponse
    {
        return ApiResponse::success(
            data: $this->routeExecutionService->reportEmergencyPause(
                $request->user(),
                $batchId,
                $request->validated(),
                $request,
            ),
            message: 'Delivery batch paused for emergency.',
        );
    }
}

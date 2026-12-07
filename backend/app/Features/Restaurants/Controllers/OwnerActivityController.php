<?php

namespace App\Features\Restaurants\Controllers;

use App\Features\Restaurants\Services\OwnerActivityService;
use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OwnerActivityController extends Controller
{
    public function __construct(
        private readonly OwnerActivityService $ownerActivityService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'restaurant_id' => ['sometimes', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:100'],
            'actor_user_id' => ['nullable', 'integer', 'min:1'],
            'module' => ['nullable', 'string', 'in:business,branches,menu,orders,reservations,tables,team,promotions,other'],
            'action' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $restaurantId = isset($filters['restaurant_id']) ? (int) $filters['restaurant_id'] : null;

        return ApiResponse::success(
            data: $this->ownerActivityService->list($request->user(), $filters, $restaurantId),
            message: 'Restaurant activity logs retrieved.',
        );
    }
}

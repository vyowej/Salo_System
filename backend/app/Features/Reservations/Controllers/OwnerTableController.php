<?php

namespace App\Features\Reservations\Controllers;

use App\Features\Reservations\Requests\ListOwnerTablesRequest;
use App\Features\Reservations\Requests\StoreOwnerTableRequest;
use App\Features\Reservations\Requests\UpdateOwnerTableRequest;
use App\Features\Reservations\Services\OwnerTableService;
use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OwnerTableController extends Controller
{
    public function __construct(
        private readonly OwnerTableService $ownerTableService,
    ) {}

    public function index(ListOwnerTablesRequest $request): JsonResponse
    {
        $restaurantId = $this->resolveRestaurantId($request);
        $validated = $request->validated();

        return ApiResponse::success(
            data: $this->ownerTableService->listTables($request->user(), $validated, $restaurantId),
            message: 'Restaurant tables retrieved.',
        );
    }

    public function store(StoreOwnerTableRequest $request): JsonResponse
    {
        $restaurantId = $this->resolveRestaurantId($request);
        $validated = $request->validated();

        return ApiResponse::success(
            data: ['table' => $this->ownerTableService->createTable($request->user(), $validated, $restaurantId, $request)],
            message: 'Restaurant table created.',
            status: 201,
        );
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $restaurantId = $this->resolveRestaurantId($request);
        $date = is_string($request->query('date')) ? $request->query('date') : null;

        return ApiResponse::success(
            data: ['table' => $this->ownerTableService->showTable($request->user(), $id, $restaurantId, $date)],
            message: 'Restaurant table retrieved.',
        );
    }

    public function update(UpdateOwnerTableRequest $request, int $id): JsonResponse
    {
        $restaurantId = $this->resolveRestaurantId($request);
        $validated = $request->validated();

        return ApiResponse::success(
            data: ['table' => $this->ownerTableService->updateTable($request->user(), $id, $validated, $restaurantId, $request)],
            message: 'Restaurant table updated.',
        );
    }

    public function archive(Request $request, int $id): JsonResponse
    {
        $restaurantId = $this->resolveRestaurantId($request);

        return ApiResponse::success(
            data: ['table' => $this->ownerTableService->archiveTable($request->user(), $id, $restaurantId, $request)],
            message: 'Restaurant table archived.',
        );
    }

    public function reactivate(Request $request, int $id): JsonResponse
    {
        $restaurantId = $this->resolveRestaurantId($request);

        return ApiResponse::success(
            data: ['table' => $this->ownerTableService->reactivateTable($request->user(), $id, $restaurantId, $request)],
            message: 'Restaurant table reactivated.',
        );
    }

    public function listCombinations(Request $request): JsonResponse
    {
        $restaurantId = $this->resolveRestaurantId($request);

        return ApiResponse::success(
            data: ['combinations' => $this->ownerTableService->listCombinations($request->user(), $restaurantId)],
            message: 'Table combinations retrieved.',
        );
    }

    public function storeCombination(Request $request): JsonResponse
    {
        $restaurantId = $this->resolveRestaurantId($request);
        $validated = $request->validate([
            'combination_name' => ['nullable', 'string', 'max:120'],
            'table_ids' => ['required', 'array', 'min:2', 'max:12'],
            'table_ids.*' => ['required', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return ApiResponse::success(
            data: ['combination' => $this->ownerTableService->createCombination($request->user(), $validated, $restaurantId, $request)],
            message: 'Table combination created.',
            status: 201,
        );
    }

    public function updateCombination(Request $request, int $id): JsonResponse
    {
        $restaurantId = $this->resolveRestaurantId($request);
        $validated = $request->validate([
            'combination_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'table_ids' => ['sometimes', 'array', 'min:2', 'max:12'],
            'table_ids.*' => ['required_with:table_ids', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return ApiResponse::success(
            data: ['combination' => $this->ownerTableService->updateCombination($request->user(), $id, $validated, $restaurantId, $request)],
            message: 'Table combination updated.',
        );
    }

    public function destroyCombination(Request $request, int $id): JsonResponse
    {
        $restaurantId = $this->resolveRestaurantId($request);
        $this->ownerTableService->deleteCombination($request->user(), $id, $restaurantId, $request);

        return ApiResponse::success(
            data: null,
            message: 'Table combination deleted.',
        );
    }

    private function resolveRestaurantId(Request $request): ?int
    {
        $raw = $request->input('restaurant_id') ?? $request->query('restaurant_id');
        if ($raw === null || $raw === '') {
            return null;
        }

        return is_numeric($raw) ? (int) $raw : null;
    }
}

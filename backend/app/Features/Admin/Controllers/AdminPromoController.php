<?php

namespace App\Features\Admin\Controllers;

use App\Features\Admin\Services\AdminPromoService;
use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminPromoController extends Controller
{
    public function __construct(
        private readonly AdminPromoService $adminPromoService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(
            data: $this->adminPromoService->listPromos($request->query()),
            message: 'Promos retrieved.',
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'promo_code' => ['nullable', 'string', 'max:50'],
            'auto_apply' => ['sometimes', 'boolean'],
            'promo_name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:255'],
            'discount_type' => ['required', 'string', 'in:percentage,fixed_amount'],
            'funding_source' => ['sometimes', 'string', 'in:platform,restaurant,joint,provider'],
            'platform_share_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'restaurant_share_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'discount_value' => ['required', 'numeric', 'gt:0'],
            'minimum_order_amount' => ['nullable', 'numeric', 'min:0'],
            'maximum_discount' => ['nullable', 'numeric', 'min:0'],
            'restaurant_id' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'per_customer_limit' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return ApiResponse::success(
            data: ['promo' => $this->adminPromoService->createPromo($validated, $request->user(), $request)],
            message: 'Promo created.',
            status: 201,
        );
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'is_active' => ['sometimes', 'boolean'],
            'promo_name' => ['sometimes', 'string', 'max:150'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
        ]);

        return ApiResponse::success(
            data: ['promo' => $this->adminPromoService->updatePromo($id, $validated, $request->user(), $request)],
            message: 'Promo updated.',
        );
    }

    public function availableForCustomer(Request $request): JsonResponse
    {
        $rawIds = (string) $request->query('restaurant_ids', '');
        $restaurantIds = array_values(array_filter(array_map(
            static fn (string $v): int => (int) trim($v),
            explode(',', $rawIds),
        ), static fn (int $id): bool => $id > 0));

        $now = now()->format('Y-m-d H:i:s');
        $baseQuery = DB::table('promos')
            ->where('is_active', 1)
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>=', $now)
            ->where(function ($q): void {
                $q->whereNull('usage_limit')
                    ->orWhereColumn('used_count', '<', 'usage_limit');
            });

        $deliveryVouchers = (clone $baseQuery)
            ->whereNull('restaurant_id')
            ->orderByDesc('promo_id')
            ->get([
                'promo_id', 'promo_code', 'promo_name', 'description',
                'discount_type', 'discount_value', 'minimum_order_amount', 'maximum_discount', 'ends_at',
            ])
            ->map(static fn (object $p): array => [
                'promo_id' => (int) $p->promo_id,
                'promo_code' => $p->promo_code,
                'promo_name' => $p->promo_name,
                'description' => $p->description,
                'discount_type' => $p->discount_type,
                'discount_value' => (float) $p->discount_value,
                'minimum_order_amount' => (float) $p->minimum_order_amount,
                'maximum_discount' => $p->maximum_discount !== null ? (float) $p->maximum_discount : null,
                'ends_at' => $p->ends_at,
                'scope' => 'delivery',
            ])
            ->values()
            ->all();

        $restaurantVouchers = $restaurantIds === [] ? [] : (clone $baseQuery)
            ->whereIn('restaurant_id', $restaurantIds)
            ->orderByDesc('promo_id')
            ->get([
                'promo_id', 'restaurant_id', 'promo_code', 'promo_name', 'description',
                'discount_type', 'discount_value', 'minimum_order_amount', 'maximum_discount', 'ends_at',
            ])
            ->map(static fn (object $p): array => [
                'promo_id' => (int) $p->promo_id,
                'restaurant_id' => (int) $p->restaurant_id,
                'promo_code' => $p->promo_code,
                'promo_name' => $p->promo_name,
                'description' => $p->description,
                'discount_type' => $p->discount_type,
                'discount_value' => (float) $p->discount_value,
                'minimum_order_amount' => (float) $p->minimum_order_amount,
                'maximum_discount' => $p->maximum_discount !== null ? (float) $p->maximum_discount : null,
                'ends_at' => $p->ends_at,
                'scope' => 'restaurant',
            ])
            ->values()
            ->all();

        return ApiResponse::success(
            data: [
                'delivery_vouchers' => $deliveryVouchers,
                'restaurant_vouchers' => $restaurantVouchers,
            ],
            message: 'Available vouchers retrieved.',
        );
    }

    public function validateForCustomer(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'promo_code' => ['required', 'string', 'max:50'],
            'subtotal' => ['required', 'numeric', 'min:0'],
            'restaurant_id' => ['nullable', 'integer', 'min:1'],
        ]);

        return ApiResponse::success(
            data: [
                'promo' => $this->adminPromoService->validateCodeForCustomer(
                    promoCode: (string) $validated['promo_code'],
                    subtotal: (float) $validated['subtotal'],
                    restaurantId: isset($validated['restaurant_id']) ? (int) $validated['restaurant_id'] : null,
                    customerId: (int) $request->user()->user_id,
                ),
            ],
            message: 'Promo code is valid.',
        );
    }
}

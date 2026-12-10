<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class PublicRestaurantVisibility
{
    /**
     * Restrict a query on `restaurants` (aliased as `$alias`) to active restaurants
     * that have at least one active category containing at least one approved, non-hidden item.
     * Auto-live: 0 menu items = hidden; 1+ menu items = automatically visible.
     */
    public function applyVisibleRestaurantScope(Builder $query, string $alias = 'r'): Builder
    {
        return $query
            ->where("{$alias}.restaurant_status", 'active')
            ->whereExists(function (Builder $sub) use ($alias): void {
                $sub->selectRaw('1')
                    ->from('menu_items as mi')
                    ->join('menu_categories as mc', 'mc.menu_category_id', '=', 'mi.menu_category_id')
                    ->whereColumn('mi.restaurant_id', "{$alias}.restaurant_id")
                    ->whereColumn('mc.restaurant_id', "{$alias}.restaurant_id")
                    ->where('mi.approval_status', 'approved')
                    ->where('mi.availability_status', '!=', 'hidden')
                    ->where('mc.is_active', 1);
            });
    }

    public function isVisible(int $restaurantId): bool
    {
        return $this->applyVisibleRestaurantScope(DB::table('restaurants as r'))
            ->where('r.restaurant_id', $restaurantId)
            ->exists();
    }

    public function publishedCategoriesQuery(int $restaurantId): Builder
    {
        return DB::table('menu_categories')
            ->where('restaurant_id', $restaurantId)
            ->where('is_active', 1)
            ->orderBy('sort_order')
            ->orderBy('menu_category_id');
    }

    /**
     * @param  array<int, int>  $categoryIds
     */
    public function publishedItemsQuery(int $restaurantId, array $categoryIds): Builder
    {
        return DB::table('menu_items')
            ->where('restaurant_id', $restaurantId)
            ->whereIn('menu_category_id', $categoryIds)
            ->where('approval_status', 'approved')
            ->where('availability_status', '!=', 'hidden')
            ->orderBy('menu_item_id');
    }
}

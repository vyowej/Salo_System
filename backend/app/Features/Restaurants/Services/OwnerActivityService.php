<?php

namespace App\Features\Restaurants\Services;

use App\Models\User;
use App\Support\WorkspaceAccessResolver;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class OwnerActivityService
{
    private const MODULE_ENTITY_TYPES = [
        'business' => ['restaurants', 'restaurant_closures'],
        'branches' => ['branch_permits'],
        'menu' => ['menu_categories', 'menu_items'],
        'orders' => ['orders'],
        'reservations' => ['reservations'],
        'tables' => ['restaurant_tables', 'table_combinations'],
        'team' => ['restaurant_staff'],
        'promotions' => ['promos'],
    ];

    public function __construct(
        private readonly WorkspaceAccessResolver $workspaceAccessResolver,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function list(User $user, array $filters = [], ?int $restaurantId = null): array
    {
        $restaurant = $this->workspaceAccessResolver->requireActiveAuthorizedRestaurantForActivity($user, $restaurantId);
        $targetId = (int) $restaurant->restaurant_id;
        $query = $this->scopedQuery($targetId);

        $module = trim((string) ($filters['module'] ?? ''));
        if ($module !== '') {
            $entityTypes = self::MODULE_ENTITY_TYPES[$module] ?? [];
            if ($module === 'other') {
                $knownTypes = array_merge(...array_values(self::MODULE_ENTITY_TYPES));
                $query->whereNotIn('al.entity_type', $knownTypes);
            } elseif ($entityTypes !== []) {
                $query->whereIn('al.entity_type', $entityTypes);
            }
        }

        if (! empty($filters['actor_user_id'])) {
            $query->where('al.actor_user_id', (int) $filters['actor_user_id']);
        }
        if (! empty($filters['action'])) {
            $query->where('al.action', (string) $filters['action']);
        }
        if (! empty($filters['from'])) {
            $query->where('al.created_at', '>=', $filters['from'].' 00:00:00');
        }
        if (! empty($filters['to'])) {
            $query->where('al.created_at', '<=', $filters['to'].' 23:59:59');
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $query->where(function (Builder $searchQuery) use ($search): void {
                $like = '%'.$search.'%';
                $searchQuery
                    ->where('al.action', 'like', $like)
                    ->orWhere('al.entity_type', 'like', $like)
                    ->orWhere('al.entity_id', 'like', $like)
                    ->orWhere('al.reason', 'like', $like)
                    ->orWhereRaw("CONCAT_WS(' ', u.first_name, u.last_name) LIKE ?", [$like]);
            });
        }

        $this->joinActorDetails($query, $targetId);
        $query->select([
            'al.log_id',
            'al.actor_user_id',
            'al.action',
            'al.entity_type',
            'al.entity_id',
            'al.old_values',
            'al.new_values',
            'al.reason',
            'al.created_at',
            'u.first_name',
            'u.last_name',
            'rs.staff_position',
            'ro.user_id as owner_user_id',
        ])->selectRaw(
            "CASE WHEN ro.user_id IS NOT NULL THEN 'Owner' WHEN rs.staff_position IS NOT NULL THEN rs.staff_position WHEN u.user_id IS NOT NULL THEN u.user_role ELSE 'System' END AS actor_position"
        );

        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 20)));
        $paginator = $query->orderByDesc('al.log_id')->paginate($perPage);

        $activities = $paginator->getCollection()->map(function (object $row) use ($targetId, $restaurant): array {
            $actorName = trim(implode(' ', array_filter([
                (string) ($row->first_name ?? ''),
                (string) ($row->last_name ?? ''),
            ])));

            return [
                'log_id' => (int) $row->log_id,
                'restaurant_id' => $targetId,
                'restaurant_name' => (string) $restaurant->restaurant_name,
                'actor_user_id' => $row->actor_user_id !== null ? (int) $row->actor_user_id : null,
                'actor_name' => $actorName !== '' ? $actorName : 'System',
                'actor_position' => (string) $row->actor_position,
                'action' => (string) $row->action,
                'action_label' => ucwords(str_replace('_', ' ', (string) $row->action)),
                'module' => $this->moduleForEntity((string) $row->entity_type),
                'module_label' => $this->moduleLabel($this->moduleForEntity((string) $row->entity_type)),
                'entity_type' => (string) $row->entity_type,
                'entity_id' => (string) $row->entity_id,
                'old_values' => $this->decodeValues($row->old_values),
                'new_values' => $this->decodeValues($row->new_values),
                'reason' => $row->reason,
                'created_at' => (string) $row->created_at,
            ];
        })->values()->all();

        return [
            'restaurant' => [
                'restaurant_id' => $targetId,
                'restaurant_name' => (string) $restaurant->restaurant_name,
            ],
            'activities' => $activities,
            'filters' => [
                'actors' => $this->availableActors($targetId),
                'actions' => $this->availableActions($targetId),
                'modules' => array_map(
                    static fn (string $key, array $entityTypes): array => [
                        'id' => $key,
                        'label' => ucfirst($key === 'business' ? 'business profile' : $key),
                    ],
                    array_keys(self::MODULE_ENTITY_TYPES),
                    array_values(self::MODULE_ENTITY_TYPES),
                ),
            ],
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    private function scopedQuery(int $restaurantId): Builder
    {
        $query = DB::table('audit_logs as al');
        $entityTables = [
            'orders' => ['orders', 'order_id'],
            'reservations' => ['reservations', 'reservation_id'],
            'menu_items' => ['menu_items', 'menu_item_id'],
            'menu_categories' => ['menu_categories', 'menu_category_id'],
            'restaurant_tables' => ['restaurant_tables', 'table_id'],
            'restaurant_staff' => ['restaurant_staff', 'staff_id'],
        ];

        $query->where(function (Builder $scope) use ($restaurantId, $entityTables): void {
            $scope
                ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(al.old_values, '$.restaurant_id')) = ?", [(string) $restaurantId])
                ->orWhereRaw("JSON_UNQUOTE(JSON_EXTRACT(al.new_values, '$.restaurant_id')) = ?", [(string) $restaurantId])
                ->orWhere(function (Builder $restaurantLog) use ($restaurantId): void {
                    $restaurantLog
                        ->where('al.entity_type', 'restaurants')
                        ->where('al.entity_id', (string) $restaurantId);
                });

            foreach ($entityTables as $entityType => [$table, $primaryKey]) {
                $scope->orWhere(function (Builder $entityLog) use ($entityType, $table, $primaryKey, $restaurantId): void {
                    $entityLog
                        ->where('al.entity_type', $entityType)
                        ->whereIn(
                            'al.entity_id',
                            DB::table($table)
                                ->selectRaw("CAST({$primaryKey} AS CHAR)")
                                ->where('restaurant_id', $restaurantId),
                        );
                });
            }
        });

        return $query;
    }

    private function joinActorDetails(Builder $query, int $restaurantId): void
    {
        $query
            ->leftJoin('users as u', 'u.user_id', '=', 'al.actor_user_id')
            ->leftJoin('restaurant_staff as rs', function ($join) use ($restaurantId): void {
                $join->on('rs.user_id', '=', 'al.actor_user_id')
                    ->where('rs.restaurant_id', '=', $restaurantId);
            })
            ->leftJoin('restaurant_owners as ro', function ($join) use ($restaurantId): void {
                $join->on('ro.user_id', '=', 'al.actor_user_id')
                    ->where('ro.restaurant_id', '=', $restaurantId);
            });
    }

    /**
     * @return array<int, array<string, int|string>>
     */
    private function availableActors(int $restaurantId): array
    {
        return $this->scopedQuery($restaurantId)
            ->join('users as u', 'u.user_id', '=', 'al.actor_user_id')
            ->whereNotNull('al.actor_user_id')
            ->select(['u.user_id', 'u.first_name', 'u.last_name'])
            ->distinct()
            ->orderBy('u.first_name')
            ->orderBy('u.last_name')
            ->get()
            ->map(static fn (object $row): array => [
                'user_id' => (int) $row->user_id,
                'name' => trim((string) $row->first_name.' '.(string) $row->last_name),
            ])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function availableActions(int $restaurantId): array
    {
        return $this->scopedQuery($restaurantId)
            ->distinct()
            ->orderBy('al.action')
            ->pluck('al.action')
            ->map(static fn (mixed $action): string => (string) $action)
            ->all();
    }

    private function moduleForEntity(string $entityType): string
    {
        foreach (self::MODULE_ENTITY_TYPES as $module => $entityTypes) {
            if (in_array($entityType, $entityTypes, true)) {
                return $module;
            }
        }

        return 'other';
    }

    private function moduleLabel(string $module): string
    {
        return match ($module) {
            'business' => 'Business Profile',
            'branches' => 'Branches',
            'menu' => 'Menu',
            'orders' => 'Orders',
            'reservations' => 'Reservations',
            'tables' => 'Tables',
            'team' => 'Team',
            'promotions' => 'Promotions',
            default => 'Other',
        };
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeValues(mixed $values): ?array
    {
        if ($values === null || $values === '') {
            return null;
        }

        return json_decode((string) $values, true, 512, JSON_THROW_ON_ERROR);
    }
}

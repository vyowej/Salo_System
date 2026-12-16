<?php

namespace App\Features\Notifications\Services;

use App\Features\Orders\Support\OrderTimestampFormatter;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class NotificationService
{
    /**
     * Supported workspace tags matching notifications.workspace ENUM.
     *
     * @var array<int, string>
     */
    public const WORKSPACES = ['customer', 'restaurant', 'rider', 'admin'];

    private const NAVIGATION_DESTINATIONS = [
        'customer' => ['orders', 'reservations'],
        'restaurant' => ['orders', 'reservations', 'team'],
        'rider' => ['deliveries', 'dashboard'],
        'admin' => ['applications', 'orders', 'reservations'],
    ];

    /**
     * Create a single in-app notification for one SALO user account.
     * Intended to be called inside the caller's DB transaction.
     */
    public function notifyUser(
        int $userId,
        string $workspace,
        string $type,
        string $title,
        string $body,
        ?string $relatedEntityType = null,
        ?int $relatedEntityId = null,
    ): int {
        $this->assertValidWorkspace($workspace);

        return (int) DB::table('notifications')->insertGetId([
            'user_id' => $userId,
            'workspace' => $workspace,
            'type' => mb_substr(trim($type), 0, 80),
            'title' => mb_substr(trim($title), 0, 160),
            'body' => trim($body),
            'related_entity_type' => $relatedEntityType !== null ? mb_substr(trim($relatedEntityType), 0, 50) : null,
            'related_entity_id' => $relatedEntityId,
            'read_at' => null,
            'created_at' => now(),
        ]);
    }

    /**
     * Create identical in-app notifications for multiple SALO user accounts.
     * Deduplicates user IDs and skips non-positive IDs.
     *
     * @param  array<int, int|string>  $userIds
     */
    public function notifyUsers(
        array $userIds,
        string $workspace,
        string $type,
        string $title,
        string $body,
        ?string $relatedEntityType = null,
        ?int $relatedEntityId = null,
    ): void {
        $this->assertValidWorkspace($workspace);

        $uniqueIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $userIds),
            static fn (int $id): bool => $id > 0,
        )));

        if ($uniqueIds === []) {
            return;
        }

        $now = now();
        $cleanType = mb_substr(trim($type), 0, 80);
        $cleanTitle = mb_substr(trim($title), 0, 160);
        $cleanBody = trim($body);
        $cleanEntityType = $relatedEntityType !== null ? mb_substr(trim($relatedEntityType), 0, 50) : null;

        $rows = array_map(static fn (int $userId): array => [
            'user_id' => $userId,
            'workspace' => $workspace,
            'type' => $cleanType,
            'title' => $cleanTitle,
            'body' => $cleanBody,
            'related_entity_type' => $cleanEntityType,
            'related_entity_id' => $relatedEntityId,
            'read_at' => null,
            'created_at' => $now,
        ], $uniqueIds);

        DB::table('notifications')->insert($rows);
    }

    public function resolveOrderCustomerUserId(int $orderId): ?int
    {
        $customerId = DB::table('orders')->where('order_id', $orderId)->value('customer_id');

        return $customerId !== null ? (int) $customerId : null;
    }

    /**
     * Resolve active owners + active order-handler staff for a specific restaurant.
     *
     * @return array<int, int>
     */
    public function resolveRestaurantOrderHandlerUserIds(int $restaurantId): array
    {
        $ownerIds = $this->resolveRestaurantOwnerUserIds($restaurantId);

        $staffRows = DB::table('restaurant_staff as rs')
            ->join('users as u', 'u.user_id', '=', 'rs.user_id')
            ->where('rs.restaurant_id', $restaurantId)
            ->where('rs.staff_status', 'active')
            ->where('u.account_status', 'active')
            ->get(['rs.user_id', 'rs.staff_position']);

        $handlerStaffIds = [];
        foreach ($staffRows as $row) {
            if (User::isOrderHandlerPosition($row->staff_position)) {
                $handlerStaffIds[] = (int) $row->user_id;
            }
        }

        return array_values(array_unique(array_merge($ownerIds, $handlerStaffIds)));
    }

    /**
     * Resolve active owners + active reservation-handler staff for a specific restaurant.
     *
     * @return array<int, int>
     */
    public function resolveRestaurantReservationHandlerUserIds(int $restaurantId): array
    {
        $ownerIds = $this->resolveRestaurantOwnerUserIds($restaurantId);

        $staffRows = DB::table('restaurant_staff as rs')
            ->join('users as u', 'u.user_id', '=', 'rs.user_id')
            ->where('rs.restaurant_id', $restaurantId)
            ->where('rs.staff_status', 'active')
            ->where('u.account_status', 'active')
            ->get(['rs.user_id', 'rs.staff_position']);

        $handlerStaffIds = [];
        foreach ($staffRows as $row) {
            if (User::isReservationHandlerPosition($row->staff_position)) {
                $handlerStaffIds[] = (int) $row->user_id;
            }
        }

        return array_values(array_unique(array_merge($ownerIds, $handlerStaffIds)));
    }

    /**
     * Resolve active owner user IDs for a specific restaurant.
     *
     * @return array<int, int>
     */
    public function resolveRestaurantOwnerUserIds(int $restaurantId): array
    {
        return DB::table('restaurant_owners as ro')
            ->join('users as u', 'u.user_id', '=', 'ro.user_id')
            ->where('ro.restaurant_id', $restaurantId)
            ->where('u.account_status', 'active')
            ->pluck('ro.user_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    public function resolveApplicationApplicantUserId(string $type, int $applicationId): ?int
    {
        $table = $type === 'rider' ? 'rider_applications' : 'restaurant_applications';
        $pk = $type === 'rider' ? 'rider_application_id' : 'restaurant_application_id';

        $userId = DB::table($table)->where($pk, $applicationId)->value('applicant_user_id');

        return $userId !== null ? (int) $userId : null;
    }

    public function resolveRiderUserId(int $riderId): ?int
    {
        $userId = DB::table('riders')->where('rider_id', $riderId)->value('user_id');

        return $userId !== null ? (int) $userId : null;
    }

    /**
     * Resolve all active admin user IDs (excluding optional actor user ID).
     * Limitation: no granular admin permissions exist yet, so all active admins are notified.
     *
     * @return array<int, int>
     */
    public function resolveActiveAdminUserIds(?int $excludeUserId = null): array
    {
        $query = DB::table('users')
            ->where('user_role', 'admin')
            ->where('account_status', 'active');

        if ($excludeUserId !== null) {
            $query->where('user_id', '!=', $excludeUserId);
        }

        return $query->pluck('user_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function listForUser(
        User $user,
        ?string $workspace = null,
        bool $unreadOnly = false,
        int $perPage = 20,
    ): array {
        if ($workspace !== null && $workspace !== '') {
            $this->assertValidWorkspace($workspace);
        } else {
            $workspace = null;
        }

        $safePerPage = max(1, min(100, $perPage));

        $query = DB::table('notifications')
            ->where('user_id', $user->user_id);

        if ($workspace !== null) {
            $query->where('workspace', $workspace);
        }

        if ($unreadOnly) {
            $query->whereNull('read_at');
        }

        $paginator = $query
            ->orderByDesc('created_at')
            ->orderByDesc('notification_id')
            ->paginate($safePerPage);

        $rawItems = $paginator->items();
        $branchPermitContextMap = $this->loadBranchPermitContextMap($rawItems);

        $items = collect($rawItems)
            ->map(fn (object $row): array => $this->formatNotification($row, $branchPermitContextMap))
            ->values()
            ->all();

        return [
            'items' => $items,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function unreadCountForUser(User $user): array
    {
        $rows = DB::table('notifications')
            ->where('user_id', $user->user_id)
            ->whereNull('read_at')
            ->select('workspace', 'related_entity_type', 'type', DB::raw('COUNT(*) as cnt'))
            ->groupBy('workspace', 'related_entity_type', 'type')
            ->get();

        $byWorkspace = [
            'customer' => 0,
            'restaurant' => 0,
            'rider' => 0,
            'admin' => 0,
        ];
        $byDestination = array_map(
            static fn (array $destinations): array => array_fill_keys($destinations, 0),
            self::NAVIGATION_DESTINATIONS,
        );

        $total = 0;
        foreach ($rows as $row) {
            $ws = (string) $row->workspace;
            $count = (int) $row->cnt;
            if (array_key_exists($ws, $byWorkspace)) {
                $byWorkspace[$ws] += $count;
            }
            $total += $count;

            $destination = $this->resolveUnreadDestination(
                $ws,
                (string) ($row->related_entity_type ?? ''),
                (string) $row->type,
            );
            if ($destination !== null && isset($byDestination[$ws][$destination])) {
                $byDestination[$ws][$destination] += $count;
            }
        }

        return [
            'total' => $total,
            'by_workspace' => $byWorkspace,
            'by_destination' => $byDestination,
        ];
    }

    private function resolveUnreadDestination(string $workspace, string $entityType, string $type): ?string
    {
        $entityType = strtolower(trim($entityType));
        $type = strtolower(trim($type));
        $isOrder = $entityType === 'order' || str_starts_with($type, 'order_');
        $isReservation = in_array($entityType, ['reservation', 'reservations'], true)
            || str_starts_with($type, 'reservation_');

        if ($workspace === 'customer') {
            if ($isOrder) {
                return 'orders';
            }
            if ($isReservation) {
                return 'reservations';
            }
        }

        if ($workspace === 'restaurant') {
            if ($isOrder) {
                return 'orders';
            }
            if ($isReservation) {
                return 'reservations';
            }
            if ($entityType === 'staff_invitation' || str_starts_with($type, 'staff_invitation_')) {
                return 'team';
            }
        }

        if ($workspace === 'rider') {
            if ($isOrder || $entityType === 'delivery' || str_starts_with($type, 'delivery_')) {
                return 'deliveries';
            }
            if ($entityType === 'rider' || $type === 'rider_activated') {
                return 'dashboard';
            }
        }

        if ($workspace === 'admin') {
            if ($isOrder) {
                return 'orders';
            }
            if ($isReservation) {
                return 'reservations';
            }
            if (
                in_array($entityType, ['restaurant_applications', 'rider_applications'], true)
                || str_contains($type, '_application_')
            ) {
                return 'applications';
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function markRead(User $user, int $notificationId): array
    {
        $row = DB::table('notifications')
            ->where('notification_id', $notificationId)
            ->where('user_id', $user->user_id)
            ->first();

        if (! $row) {
            throw new NotFoundHttpException('Notification not found.');
        }

        if ($row->read_at === null) {
            $now = now();
            DB::table('notifications')
                ->where('notification_id', $notificationId)
                ->where('user_id', $user->user_id)
                ->whereNull('read_at')
                ->update(['read_at' => $now]);

            $row = DB::table('notifications')
                ->where('notification_id', $notificationId)
                ->where('user_id', $user->user_id)
                ->first();
        }

        $branchPermitContextMap = $this->loadBranchPermitContextMap([$row]);

        return $this->formatNotification($row, $branchPermitContextMap);
    }

    public function markAllRead(
        User $user,
        ?string $workspace = null,
        ?string $destination = null,
    ): int
    {
        if ($workspace !== null && $workspace !== '') {
            $this->assertValidWorkspace($workspace);
        } else {
            $workspace = null;
        }

        if ($destination !== null && $destination !== '') {
            if ($workspace === null) {
                throw ValidationException::withMessages([
                    'workspace' => ['A workspace is required when marking a navigation destination as read.'],
                ]);
            }

            if (! in_array($destination, self::NAVIGATION_DESTINATIONS[$workspace], true)) {
                throw ValidationException::withMessages([
                    'destination' => ['The selected notification destination is invalid for this workspace.'],
                ]);
            }

            return $this->markDestinationRead($user, $workspace, $destination);
        }

        $query = DB::table('notifications')
            ->where('user_id', $user->user_id)
            ->whereNull('read_at');

        if ($workspace !== null) {
            $query->where('workspace', $workspace);
        }

        return (int) $query->update(['read_at' => now()]);
    }

    private function markDestinationRead(User $user, string $workspace, string $destination): int
    {
        $updatedCount = 0;

        DB::table('notifications')
            ->where('user_id', $user->user_id)
            ->where('workspace', $workspace)
            ->whereNull('read_at')
            ->select('notification_id', 'related_entity_type', 'type')
            ->orderBy('notification_id')
            ->chunkById(200, function ($notifications) use ($user, $workspace, $destination, &$updatedCount): void {
                $notificationIds = [];

                foreach ($notifications as $notification) {
                    if ($this->resolveUnreadDestination(
                        $workspace,
                        (string) ($notification->related_entity_type ?? ''),
                        (string) $notification->type,
                    ) === $destination) {
                        $notificationIds[] = (int) $notification->notification_id;
                    }
                }

                if ($notificationIds === []) {
                    return;
                }

                $updatedCount += DB::table('notifications')
                    ->where('user_id', $user->user_id)
                    ->where('workspace', $workspace)
                    ->whereNull('read_at')
                    ->whereIn('notification_id', $notificationIds)
                    ->update(['read_at' => now()]);
            }, 'notification_id');

        return $updatedCount;
    }

    /**
     * @param  array<int, object>  $rows
     * @return array<int, array{restaurant_id: ?int, application_id: ?int, application_branch_id: ?int}>
     */
    private function loadBranchPermitContextMap(array $rows): array
    {
        $permitIds = [];
        foreach ($rows as $row) {
            if (
                str_starts_with((string) $row->type, 'branch_permit_')
                && (string) $row->related_entity_type === 'branch_permits'
                && $row->related_entity_id !== null
            ) {
                $permitIds[] = (int) $row->related_entity_id;
            }
        }

        $permitIds = array_values(array_unique($permitIds));
        if ($permitIds === []) {
            return [];
        }

        $permitRows = DB::table('branch_permits as bp')
            ->leftJoin('restaurant_application_branches as rab', 'rab.application_branch_id', '=', 'bp.application_branch_id')
            ->whereIn('bp.permit_id', $permitIds)
            ->get([
                'bp.permit_id',
                'bp.restaurant_id',
                'bp.application_branch_id',
                'rab.restaurant_application_id as application_id',
            ]);

        $map = [];
        foreach ($permitRows as $permit) {
            $map[(int) $permit->permit_id] = [
                'restaurant_id' => $permit->restaurant_id !== null ? (int) $permit->restaurant_id : null,
                'application_id' => $permit->application_id !== null ? (int) $permit->application_id : null,
                'application_branch_id' => $permit->application_branch_id !== null ? (int) $permit->application_branch_id : null,
            ];
        }

        return $map;
    }

    /**
     * @param  array<int, array{restaurant_id: ?int, application_id: ?int, application_branch_id: ?int}>  $branchPermitContextMap
     * @return array<string, mixed>
     */
    private function formatNotification(object $row, array $branchPermitContextMap = []): array
    {
        $payload = [
            'notification_id' => (int) $row->notification_id,
            'workspace' => $row->workspace,
            'type' => $row->type,
            'title' => $row->title,
            'body' => $row->body,
            'related_entity_type' => $row->related_entity_type,
            'related_entity_id' => $row->related_entity_id !== null ? (int) $row->related_entity_id : null,
            'is_read' => $row->read_at !== null,
            'read_at' => OrderTimestampFormatter::toManilaIso($row->read_at),
            'created_at' => OrderTimestampFormatter::toManilaIso($row->created_at),
        ];

        if (str_starts_with((string) $row->type, 'branch_permit_') && (string) $row->related_entity_type === 'branch_permits') {
            $ctx = $row->related_entity_id !== null
                ? ($branchPermitContextMap[(int) $row->related_entity_id] ?? null)
                : null;

            if (($ctx['restaurant_id'] ?? null) !== null) {
                $payload['restaurant_id'] = $ctx['restaurant_id'];
            }
            $payload['application_id'] = $ctx['application_id'] ?? null;
            $payload['application_branch_id'] = $ctx['application_branch_id'] ?? null;
        }

        return $payload;
    }

    private function assertValidWorkspace(string $workspace): void
    {
        if (! in_array($workspace, self::WORKSPACES, true)) {
            throw ValidationException::withMessages([
                'workspace' => ['Invalid workspace. Allowed values: customer, restaurant, rider, admin.'],
            ]);
        }
    }
}

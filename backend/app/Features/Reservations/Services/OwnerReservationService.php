<?php

namespace App\Features\Reservations\Services;

use App\Features\Notifications\Services\NotificationService;
use App\Features\Payments\Services\PaymentService;
use App\Features\Payments\Services\RefundService;
use App\Features\Reservations\Support\ReservationAttention;
use App\Features\Reservations\Support\ReservationBookingException;
use App\Features\Reservations\Support\ReservationFormatter;
use App\Features\Reservations\Support\ReservationStatus;
use App\Features\Reservations\Support\ReservationStatusHistoryRecorder;
use App\Models\User;
use App\Support\AuditLogService;
use App\Support\SqlLike;
use App\Support\WorkspaceAccessResolver;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class OwnerReservationService
{
    private const TIMEZONE = 'Asia/Manila';

    public function __construct(
        private readonly WorkspaceAccessResolver $workspaceAccessResolver,
        private readonly ReservationAvailabilityService $availabilityService,
        private readonly ReservationStatusHistoryRecorder $historyRecorder,
        private readonly AuditLogService $auditLogService,
        private readonly NotificationService $notificationService,
        private readonly ReservationExpiryService $expiryService,
        private readonly PaymentService $paymentService,
        private readonly RefundService $refundService,
        private readonly ReservationPreOrderService $preOrderService,
    ) {}

    /**
     * List reservations for the authorized restaurant with date/range/status/group/table/area/search filters,
     * summary metrics for the range, pending_total_upcoming badge count, guest_history, allowed_actions, and attention flags.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function list(
        User $user,
        array $filters = [],
        ?int $restaurantId = null,
        ?CarbonInterface $now = null,
    ): array {
        $restaurant = $this->workspaceAccessResolver->requireActiveAuthorizedRestaurantForReservations(
            $user,
            $restaurantId,
            'reservations.view',
        );
        $targetRestaurantId = (int) $restaurant->restaurant_id;
        $manilaNow = $this->toManilaImmutable($now);
        $todayStr = $manilaNow->format('Y-m-d');

        $dateFrom = isset($filters['date_from']) && is_string($filters['date_from']) && trim($filters['date_from']) !== ''
            ? trim($filters['date_from'])
            : null;
        $dateTo = isset($filters['date_to']) && is_string($filters['date_to']) && trim($filters['date_to']) !== ''
            ? trim($filters['date_to'])
            : null;
        $singleDate = isset($filters['date']) && is_string($filters['date']) && trim($filters['date']) !== ''
            ? trim($filters['date'])
            : null;

        if ($dateFrom === null && $dateTo === null) {
            $effectiveDate = $singleDate ?? $todayStr;
            $rangeStartStr = $effectiveDate . ' 00:00:00';
            $rangeEndStr = $effectiveDate . ' 23:59:59';
        } else {
            $rangeStartStr = ($dateFrom ?? $dateTo ?? $todayStr) . ' 00:00:00';
            $rangeEndStr = ($dateTo ?? $dateFrom ?? $todayStr) . ' 23:59:59';
        }

        $summary = $this->computeSummaryForRange($targetRestaurantId, $rangeStartStr, $rangeEndStr, $manilaNow);

        $query = $this->baseOwnerReservationQuery($targetRestaurantId)
            ->where('res.reservation_start', '>=', $rangeStartStr)
            ->where('res.reservation_start', '<=', $rangeEndStr);

        $group = isset($filters['group']) && is_string($filters['group']) && trim($filters['group']) !== ''
            ? strtolower(trim($filters['group']))
            : 'all';

        if ($group === 'active') {
            $query->whereIn('res.reservation_status', ReservationStatus::BLOCKING);
        } elseif ($group === 'pending') {
            $query->where('res.reservation_status', ReservationStatus::PENDING);
        } elseif ($group === 'history') {
            $query->whereIn('res.reservation_status', ReservationStatus::TERMINAL);
        }

        if (isset($filters['status']) && is_string($filters['status']) && trim($filters['status']) !== '') {
            $statuses = array_values(array_filter(array_map(
                static fn (string $s): string => strtolower(trim($s)),
                explode(',', $filters['status']),
            )));
            if ($statuses !== [] && ! in_array('all', $statuses, true)) {
                $query->whereIn('res.reservation_status', $statuses);
            }
        }

        if (isset($filters['table_id']) && (int) $filters['table_id'] > 0) {
            $filterTableId = (int) $filters['table_id'];
            $query->where(static function ($q) use ($filterTableId): void {
                $q->where('res.table_id', $filterTableId)
                    ->orWhereExists(static function ($sub) use ($filterTableId): void {
                        $sub->select(DB::raw(1))
                            ->from('reservation_tables as rtbl')
                            ->whereColumn('rtbl.reservation_id', 'res.reservation_id')
                            ->where('rtbl.table_id', $filterTableId);
                    });
            });
        }

        if (isset($filters['dining_area']) && is_string($filters['dining_area']) && trim($filters['dining_area']) !== '') {
            $cleanArea = mb_strtolower(trim($filters['dining_area']));
            if ($cleanArea !== 'all') {
                $query->whereRaw('LOWER(rt.dining_area) = ?', [$cleanArea]);
            }
        }

        if (isset($filters['search']) && is_string($filters['search']) && trim($filters['search']) !== '') {
            $pattern = '%' . SqlLike::escape(trim($filters['search'])) . '%';
            $query->where(static function (Builder $sub) use ($pattern): void {
                $sub->where('res.reservation_reference', 'like', $pattern)
                    ->orWhere('res.contact_name', 'like', $pattern)
                    ->orWhere('res.contact_phone', 'like', $pattern)
                    ->orWhere('u.email', 'like', $pattern)
                    ->orWhere('u.first_name', 'like', $pattern)
                    ->orWhere('u.last_name', 'like', $pattern);
            });
        }

        $sort = isset($filters['sort']) && is_string($filters['sort']) && trim($filters['sort']) !== ''
            ? strtolower(trim($filters['sort']))
            : 'time_asc';

        if ($sort === 'time_desc') {
            $query->orderBy('res.reservation_start', 'desc')->orderBy('res.reservation_id', 'desc');
        } elseif ($sort === 'created_desc') {
            $query->orderBy('res.created_at', 'desc')->orderBy('res.reservation_id', 'desc');
        } else {
            $query->orderBy('res.reservation_start', 'asc')->orderBy('res.reservation_id', 'asc');
        }

        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 20)));
        $page = max(1, (int) ($filters['page'] ?? 1));

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);
        $rows = collect($paginator->items());

        $customerIds = $rows->pluck('customer_id')->map(static fn ($id): int => (int) $id)->unique()->values()->all();
        $guestHistories = $this->loadGuestHistories($targetRestaurantId, $customerIds);
        $permissions = $this->resolveUserPermissionsForRestaurant($user, $targetRestaurantId);
        $reservationIds = $rows->pluck('reservation_id')->map(static fn ($id): int => (int) $id)->all();
        $preOrdersByResId = $this->preOrderService->loadByReservationIds($reservationIds, $rows->keyBy('reservation_id')->all(), $manilaNow);
        ReservationFormatter::attachAssignedTables($rows);
        $nextBookingsByResId = $this->loadNextBookingsByReservation($targetRestaurantId, $rows);

        $items = $rows->map(function (object $row) use ($restaurant, $guestHistories, $permissions, $manilaNow, $preOrdersByResId, $nextBookingsByResId): array {
            $custId = (int) $row->customer_id;
            $resId = (int) $row->reservation_id;
            $history = $guestHistories[$custId] ?? ['visits' => 0, 'no_shows' => 0, 'cancellations' => 0];
            $row->next_booking = $nextBookingsByResId[$resId] ?? null;

            return $this->formatOwnerRow($row, $restaurant, $history, $permissions, $manilaNow, null, $preOrdersByResId[$resId] ?? null, true);
        })->values()->all();

        return [
            'items' => $items,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
            'summary' => $summary,
        ];
    }

    /**
     * Monthly calendar summary using ONE grouped SQL query.
     *
     * @return array<string, mixed>
     */
    public function calendar(
        User $user,
        string $month,
        ?int $restaurantId = null,
    ): array {
        $restaurant = $this->workspaceAccessResolver->requireActiveAuthorizedRestaurantForReservations(
            $user,
            $restaurantId,
            'reservations.view',
        );
        $targetRestaurantId = (int) $restaurant->restaurant_id;

        $monthStart = CarbonImmutable::parse($month . '-01 00:00:00', self::TIMEZONE)->startOfMonth();
        $monthEnd = $monthStart->endOfMonth()->endOfDay();
        $daysInMonth = (int) $monthStart->daysInMonth;

        $grouped = DB::table('reservations')
            ->where('restaurant_id', $targetRestaurantId)
            ->whereBetween('reservation_start', [
                $monthStart->format('Y-m-d H:i:s'),
                $monthEnd->format('Y-m-d H:i:s'),
            ])
            ->groupByRaw('DATE(reservation_start)')
            ->selectRaw(
                "DATE(reservation_start) AS res_date,
                COUNT(*) AS total,
                SUM(CASE WHEN reservation_status = 'pending' THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN reservation_status IN ('approved', 'awaiting_payment', 'confirmed') THEN 1 ELSE 0 END) AS confirmed,
                SUM(CASE WHEN reservation_status IN ('arrived', 'seated') THEN 1 ELSE 0 END) AS in_house,
                SUM(CASE WHEN reservation_status = 'completed' THEN 1 ELSE 0 END) AS completed,
                SUM(CASE WHEN reservation_status IN ('cancelled', 'rejected', 'expired', 'no_show') THEN 1 ELSE 0 END) AS cancelled_or_missed,
                COALESCE(SUM(CASE WHEN reservation_status IN ('pending', 'approved', 'awaiting_payment', 'confirmed', 'arrived', 'seated') THEN number_of_guests ELSE 0 END), 0) AS covers"
            )
            ->get()
            ->keyBy('res_date');

        $days = [];
        for ($d = 0; $d < $daysInMonth; $d++) {
            $dateStr = $monthStart->addDays($d)->format('Y-m-d');
            $agg = $grouped->get($dateStr);

            $days[] = [
                'date' => $dateStr,
                'total' => (int) ($agg->total ?? 0),
                'pending' => (int) ($agg->pending ?? 0),
                'confirmed' => (int) ($agg->confirmed ?? 0),
                'in_house' => (int) ($agg->in_house ?? 0),
                'completed' => (int) ($agg->completed ?? 0),
                'cancelled_or_missed' => (int) ($agg->cancelled_or_missed ?? 0),
                'covers' => (int) ($agg->covers ?? 0),
            ];
        }

        return [
            'restaurant_id' => $targetRestaurantId,
            'month' => $monthStart->format('Y-m'),
            'days' => $days,
        ];
    }

    /**
     * Get single reservation detail for owner/staff workspace including status_history and restaurant settings.
     *
     * @return array<string, mixed>
     */
    public function getDetail(
        User $user,
        int $reservationId,
        ?int $restaurantId = null,
        ?CarbonInterface $now = null,
    ): array {
        $restaurant = $this->workspaceAccessResolver->requireActiveAuthorizedRestaurantForReservations(
            $user,
            $restaurantId,
            'reservations.view',
        );

        $manilaNow = $this->toManilaImmutable($now);
        $this->expiryService->expireDue(
            now: $manilaNow,
            restaurantId: (int) $restaurant->restaurant_id,
            reservationId: $reservationId,
        );

        return $this->loadOwnerFormattedDetail($user, $restaurant, $reservationId, $manilaNow);
    }

    public function approve(
        User $user,
        int $reservationId,
        ?string $note,
        ?int $restaurantId,
        Request $request,
        ?CarbonInterface $now = null,
    ): array {
        $restaurant = $this->workspaceAccessResolver->requireActiveAuthorizedRestaurantForReservations(
            $user,
            $restaurantId,
            'reservations.approve',
        );
        $targetRestaurantId = (int) $restaurant->restaurant_id;
        $manilaNow = $this->toManilaImmutable($now);

        $depositRequired = (bool) ($restaurant->reservation_deposit_required ?? false);

        $this->expiryService->expireDue(
            now: $manilaNow,
            restaurantId: $targetRestaurantId,
            reservationId: $reservationId,
        );

        $pendingExpiryMinutes = max(5, (int) ($restaurant->reservation_pending_expiry_minutes ?? 120));

        return $this->runLockedTransaction(function () use (
            $user,
            $restaurant,
            $targetRestaurantId,
            $reservationId,
            $note,
            $request,
            $manilaNow,
            $depositRequired,
            $pendingExpiryMinutes,
        ): array {
            $row = DB::table('reservations')
                ->where('reservation_id', $reservationId)
                ->where('restaurant_id', $targetRestaurantId)
                ->lockForUpdate()
                ->first();

            if (! $row) {
                throw new NotFoundHttpException('Reservation not found.');
            }

            $currentStatus = (string) $row->reservation_status;
            if ($currentStatus === ReservationStatus::EXPIRED) {
                throw new ReservationBookingException(
                    errorCode: 'RESERVATION_EXPIRED',
                    message: 'This reservation request has expired and can no longer be approved or changed.',
                    statusCode: 409,
                );
            }
            $targetStatus = ReservationStatus::CONFIRMED;

            // Idempotent when already in target state (or already confirmed)
            if (
                $currentStatus === $targetStatus
                || ($currentStatus === ReservationStatus::CONFIRMED && $targetStatus === ReservationStatus::CONFIRMED)
            ) {
                return $this->loadOwnerFormattedDetail($user, $restaurant, $reservationId, $manilaNow);
            }

            if (! ReservationStatus::canTransition($currentStatus, $targetStatus)) {
                throw $this->invalidTransitionException($currentStatus, $targetStatus);
            }

            $startCarbon = CarbonImmutable::parse((string) $row->reservation_start, self::TIMEZONE);
            $endCarbon = CarbonImmutable::parse((string) $row->reservation_end, self::TIMEZONE);

            if ($startCarbon->lessThanOrEqualTo($manilaNow)) {
                throw new ReservationBookingException(
                    errorCode: 'RESERVATION_PASSED',
                    message: 'Cannot approve this reservation because its scheduled start time has already passed.',
                    statusCode: 409,
                );
            }

            $targetTableIds = DB::table('reservation_tables')
                ->where('reservation_id', $reservationId)
                ->orderBy('table_id', 'asc')
                ->pluck('table_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            if ($targetTableIds === [] && $row->table_id !== null) {
                $targetTableIds = [(int) $row->table_id];
            }

            if ($targetTableIds === []) {
                throw new ReservationBookingException(
                    errorCode: 'TABLE_UNAVAILABLE',
                    message: 'No table is assigned to this reservation. Please assign an active table before approving.',
                    statusCode: 409,
                );
            }

            $tableRows = DB::table('restaurant_tables')
                ->whereIn('table_id', $targetTableIds)
                ->where('restaurant_id', $targetRestaurantId)
                ->orderBy('table_id', 'asc')
                ->lockForUpdate()
                ->get();

            $partySize = (int) $row->number_of_guests;
            $totalCap = (int) $tableRows->sum('seating_capacity');
            $allActive = $tableRows->count() === count($targetTableIds)
                && $tableRows->every(static fn (object $t): bool => (int) $t->is_active === 1);
            $fits = $tableRows->count() === 1
                ? ($partySize >= max(1, (int) ($tableRows->first()->min_party_size ?? 1)) && $partySize <= $totalCap)
                : ($partySize <= $totalCap);

            if (! $allActive || ! $fits) {
                throw new ReservationBookingException(
                    errorCode: 'TABLE_UNAVAILABLE',
                    message: 'The assigned table or combination is archived or no longer fits this party size. Please reassign a table first.',
                    statusCode: 409,
                );
            }

            // Re-check availability excluding this reservation (a stale pending may have freed/lost its hold)
            $freeTables = $this->availabilityService->getAvailableTables(
                restaurantId: $targetRestaurantId,
                start: $startCarbon,
                end: $endCarbon,
                partySize: 0,
                diningArea: null,
                excludeReservationId: $reservationId,
                lockForUpdate: true,
                onlyTableId: null,
                now: $manilaNow,
                pendingExpiryMinutes: $pendingExpiryMinutes,
            );
            $freeSet = $freeTables->pluck('table_id')->map(static fn ($id): int => (int) $id)->flip()->all();
            foreach ($targetTableIds as $tid) {
                if (! isset($freeSet[$tid])) {
                    $names = $tableRows->pluck('table_name')->implode(' + ');
                    throw new ReservationBookingException(
                        errorCode: 'SLOT_TAKEN',
                        message: "Table {$names} was booked by another reservation for this time slot. Please reassign a different table first.",
                        statusCode: 409,
                    );
                }
            }

            $nowStr = $manilaNow->format('Y-m-d H:i:s');
            $updateFields = [
                'reservation_status' => $targetStatus,
                'approved_at' => $nowStr,
                'updated_at' => $nowStr,
            ];
            if ($targetStatus === ReservationStatus::CONFIRMED) {
                $updateFields['confirmed_at'] = $nowStr;
            }

            DB::table('reservations')
                ->where('reservation_id', $reservationId)
                ->where('restaurant_id', $targetRestaurantId)
                ->update($updateFields);

            $defaultNote = $targetStatus === ReservationStatus::AWAITING_PAYMENT
                ? 'Reservation approved; awaiting deposit settlement.'
                : 'Reservation approved and confirmed.';

            $this->recordSideEffects(
                reservationId: $reservationId,
                row: $row,
                restaurant: $restaurant,
                actor: $user,
                action: 'approve',
                fromStatus: $currentStatus,
                toStatus: $targetStatus,
                oldValues: ['reservation_status' => $currentStatus],
                newValues: $updateFields,
                note: $note ?? $defaultNote,
                auditReason: $note,
                request: $request,
                manilaNow: $manilaNow,
                notificationSpec: $targetStatus === ReservationStatus::AWAITING_PAYMENT
                    ? [
                        'type' => 'reservation_awaiting_payment',
                        'title' => "Reservation Approved — Deposit Required ({$row->reservation_reference})",
                        'body' => "Your request at {$restaurant->restaurant_name} for {$startCarbon->format('M j, Y \a\t g:i A')} is approved — please settle your ₱" . number_format((float) $row->deposit_amount, 2) . ' deposit directly with the restaurant to secure your table.',
                    ]
                    : [
                        'type' => 'reservation_confirmed',
                        'title' => "Reservation Confirmed ({$row->reservation_reference})",
                        'body' => "Your table at {$restaurant->restaurant_name} for {$row->number_of_guests} guest(s) on {$startCarbon->format('M j, Y \a\t g:i A')} is confirmed!",
                    ],
            );

            return $this->loadOwnerFormattedDetail($user, $restaurant, $reservationId, $manilaNow);
        });
    }

    public function reject(
        User $user,
        int $reservationId,
        string $reason,
        ?int $restaurantId,
        Request $request,
        ?CarbonInterface $now = null,
    ): array {
        $restaurant = $this->workspaceAccessResolver->requireActiveAuthorizedRestaurantForReservations(
            $user,
            $restaurantId,
            'reservations.reject',
        );
        $cleanReason = mb_substr(trim($reason), 0, 255);

        return $this->transition(
            restaurant: $restaurant,
            reservationId: $reservationId,
            action: 'reject',
            toStatus: ReservationStatus::REJECTED,
            extraFields: static fn (object $row, CarbonImmutable $manilaNow): array => [
                'rejection_reason' => $cleanReason,
                'rejected_at' => $manilaNow->format('Y-m-d H:i:s'),
            ],
            note: $cleanReason,
            actor: $user,
            request: $request,
            checks: static function (): void {},
            notificationFactory: static function (object $row, object $rest, CarbonImmutable $start) use ($cleanReason): array {
                $ref = $row->reservation_reference ?: ('#' . $row->reservation_id);

                return [
                    'type' => 'reservation_rejected',
                    'title' => "Reservation Declined ({$ref})",
                    'body' => "Your reservation request at {$rest->restaurant_name} for {$start->format('M j, Y \a\t g:i A')} was declined. Reason: {$cleanReason}",
                ];
            },
            now: $now,
            afterUpdate: function (object $row, User $actor, Request $req) use ($reservationId, $cleanReason): void {
                $this->paymentService->voidPendingReservationPayments($reservationId, $cleanReason, (int) $actor->user_id, $req);
                if (((string) ($row->deposit_status ?? 'none')) === 'paid') {
                    $this->refundService->refundReservationDepositIfPaid($reservationId, (int) $actor->user_id, $cleanReason, $req);
                }
                $this->preOrderService->syncPreOrderOnReservationTerminalState($reservationId, 'restaurant', $cleanReason, (int) $actor->user_id);
            },
        );
    }

    public function confirmDeposit(
        User $user,
        int $reservationId,
        ?string $note,
        ?int $restaurantId,
        Request $request,
        ?CarbonInterface $now = null,
    ): array {
        return $this->updateDeposit(
            user: $user,
            reservationId: $reservationId,
            targetDepositStatus: 'paid',
            note: $note ?? 'Deposit settled and reservation confirmed.',
            restaurantId: $restaurantId,
            request: $request,
            now: $now,
            requireAwaitingPayment: true,
        );
    }

    public function updateDeposit(
        User $user,
        int $reservationId,
        string $targetDepositStatus,
        ?string $note,
        ?int $restaurantId,
        Request $request,
        ?CarbonInterface $now = null,
        bool $requireAwaitingPayment = false,
    ): array {
        $restaurant = $this->workspaceAccessResolver->requireActiveAuthorizedRestaurantForReservations(
            $user,
            $restaurantId,
            'reservations.updateStatus',
        );
        $targetRestaurantId = (int) $restaurant->restaurant_id;
        $manilaNow = $this->toManilaImmutable($now);

        $this->expiryService->expireDue(
            now: $manilaNow,
            restaurantId: $targetRestaurantId,
            reservationId: $reservationId,
        );

        DB::transaction(function () use (
            $restaurant,
            $targetRestaurantId,
            $reservationId,
            $targetDepositStatus,
            $note,
            $user,
            $request,
            $manilaNow,
            $requireAwaitingPayment,
        ): void {
            $row = DB::table('reservations')
                ->where('reservation_id', $reservationId)
                ->where('restaurant_id', $targetRestaurantId)
                ->lockForUpdate()
                ->first();

            if (! $row) {
                throw new NotFoundHttpException('Reservation not found.');
            }

            $depositAmount = (float) ($row->deposit_amount ?? 0);
            $currentDepositStatus = (string) ($row->deposit_status ?? 'none');
            $currentStatus = (string) $row->reservation_status;

            if ($currentStatus === ReservationStatus::EXPIRED) {
                throw new ReservationBookingException(
                    errorCode: 'RESERVATION_EXPIRED',
                    message: 'This reservation request has expired and can no longer be approved or changed.',
                    statusCode: 409,
                );
            }

            if ($depositAmount <= 0 || $currentDepositStatus === 'none') {
                throw new ReservationBookingException(
                    errorCode: 'NO_DEPOSIT',
                    message: 'This reservation does not have a deposit.',
                    statusCode: 409,
                );
            }

            if ($requireAwaitingPayment && $currentStatus !== ReservationStatus::AWAITING_PAYMENT) {
                if ($currentStatus === ReservationStatus::CONFIRMED && $currentDepositStatus === 'paid') {
                    return;
                }
                throw new ReservationBookingException(
                    errorCode: 'INVALID_TRANSITION',
                    message: "Cannot confirm deposit while reservation is {$currentStatus}.",
                    statusCode: 409,
                );
            }

            // Idempotent when target deposit_status matches current
            if ($targetDepositStatus === $currentDepositStatus) {
                return;
            }

            $allowedTargets = config("salo.reservations.deposit_transitions.{$currentDepositStatus}", []);
            if (! is_array($allowedTargets) || ! in_array($targetDepositStatus, $allowedTargets, true)) {
                throw new ReservationBookingException(
                    errorCode: 'INVALID_DEPOSIT_TRANSITION',
                    message: "Cannot change deposit status from {$currentDepositStatus} to {$targetDepositStatus}.",
                    statusCode: 409,
                );
            }

            $nowStr = $manilaNow->format('Y-m-d H:i:s');
            $movesToConfirmed = $currentStatus === ReservationStatus::AWAITING_PAYMENT
                && in_array($targetDepositStatus, ['paid', 'waived'], true);
            $newStatus = $movesToConfirmed ? ReservationStatus::CONFIRMED : $currentStatus;

            $updates = [
                'deposit_status' => $targetDepositStatus,
                'updated_at' => $nowStr,
            ];

            if ($movesToConfirmed) {
                $updates['reservation_status'] = ReservationStatus::CONFIRMED;
                $updates['confirmed_at'] = $nowStr;
            }

            DB::table('reservations')
                ->where('reservation_id', $reservationId)
                ->where('restaurant_id', $targetRestaurantId)
                ->update($updates);

            $cleanNote = $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 255) : null;
            $historyNote = $cleanNote ?? match ($targetDepositStatus) {
                'paid' => $movesToConfirmed ? 'Deposit settled and reservation confirmed.' : 'Deposit marked as received.',
                'waived' => $movesToConfirmed ? 'Deposit waived and reservation confirmed.' : 'Deposit waived by restaurant.',
                'refunded' => 'Deposit marked as refunded by restaurant.',
                default => "Deposit status updated to {$targetDepositStatus}.",
            };

            $this->historyRecorder->record(
                reservationId: $reservationId,
                fromStatus: $currentStatus,
                toStatus: $newStatus,
                changedByUserId: (int) $user->user_id,
                changedByRole: 'restaurant',
                note: $historyNote,
                createdAt: $manilaNow,
            );

            $this->auditLogService->record(
                actorUserId: (int) $user->user_id,
                action: "restaurant_reservation_deposit_{$targetDepositStatus}",
                entityType: 'reservations',
                entityId: $reservationId,
                oldValues: [
                    'deposit_status' => $currentDepositStatus,
                    'reservation_status' => $currentStatus,
                ],
                newValues: [
                    'deposit_status' => $targetDepositStatus,
                    'reservation_status' => $newStatus,
                    'note' => $cleanNote,
                ],
                request: $request,
            );

            $ref = $row->reservation_reference ?: ('#' . $reservationId);
            $startCarbon = CarbonImmutable::parse((string) $row->reservation_start, self::TIMEZONE);
            $formattedAmount = number_format($depositAmount, 2);

            if ($movesToConfirmed) {
                $notifType = 'reservation_confirmed';
                $notifTitle = "Deposit Confirmed — Table Secured ({$ref})";
                $notifBody = $targetDepositStatus === 'waived'
                    ? "Your deposit was waived and your table at {$restaurant->restaurant_name} for {$startCarbon->format('M j, Y \a\t g:i A')} is confirmed!"
                    : "Your deposit has been recorded and your table at {$restaurant->restaurant_name} for {$startCarbon->format('M j, Y \a\t g:i A')} is confirmed!";
            } elseif ($targetDepositStatus === 'paid') {
                $notifType = 'reservation_deposit_received';
                $notifTitle = "Deposit Received ({$ref})";
                $notifBody = "Your deposit of ₱{$formattedAmount} for {$restaurant->restaurant_name} ({$ref}) was marked as received.";
            } elseif ($targetDepositStatus === 'waived') {
                $notifType = 'reservation_deposit_waived';
                $notifTitle = "Deposit Waived ({$ref})";
                $notifBody = "Your deposit was waived by {$restaurant->restaurant_name} for reservation {$ref}.";
            } else {
                $notifType = 'reservation_deposit_refunded';
                $notifTitle = "Deposit Refunded ({$ref})";
                $notifBody = "Your deposit of ₱{$formattedAmount} was marked as refunded by the restaurant ({$restaurant->restaurant_name}, {$ref}).";
            }

            $this->notificationService->notifyUser(
                userId: (int) $row->customer_id,
                workspace: 'customer',
                type: $notifType,
                title: $notifTitle,
                body: $notifBody,
                relatedEntityType: 'reservation',
                relatedEntityId: $reservationId,
            );
        });

        return $this->getDetail($user, $reservationId, $restaurantId, $manilaNow);
    }

    public function markArrived(
        User $user,
        int $reservationId,
        ?string $note,
        ?int $restaurantId,
        Request $request,
        ?CarbonInterface $now = null,
    ): array {
        $restaurant = $this->workspaceAccessResolver->requireActiveAuthorizedRestaurantForReservations(
            $user,
            $restaurantId,
            'reservations.manageArrival',
        );

        return $this->transition(
            restaurant: $restaurant,
            reservationId: $reservationId,
            action: 'arrived',
            toStatus: ReservationStatus::ARRIVED,
            extraFields: static fn (object $row, CarbonImmutable $manilaNow): array => [
                'arrived_at' => $manilaNow->format('Y-m-d H:i:s'),
            ],
            note: $note ?? 'Guest arrived at restaurant.',
            actor: $user,
            request: $request,
            checks: function (object $row, CarbonImmutable $manilaNow): void {
                $this->assertWithinArrivalSeatingWindow($row, $manilaNow);
            },
            notificationFactory: null,
            now: $now,
            afterUpdate: function (object $row, User $actor) use ($reservationId): void {
                $nowStr = now('Asia/Manila')->format('Y-m-d H:i:s');

                DB::table('orders')
                    ->where('reservation_id', $reservationId)
                    ->whereIn('order_status', ['pending', 'accepted', 'preparing', 'ready'])
                    ->update([
                        'order_status' => 'completed',
                        'completed_at' => $nowStr,
                        'updated_at' => $nowStr,
                    ]);

                if (! empty($row->checkout_id)) {
                    DB::table('checkouts')
                        ->where('checkout_id', (int) $row->checkout_id)
                        ->where('checkout_status', 'pending')
                        ->update([
                            'checkout_status' => 'completed',
                            'updated_at' => $nowStr,
                        ]);
                }
            },
        );
    }

    public function seat(
        User $user,
        int $reservationId,
        ?int $tableId,
        ?string $note,
        ?int $restaurantId,
        Request $request,
        ?CarbonInterface $now = null,
    ): array {
        $restaurant = $this->workspaceAccessResolver->requireActiveAuthorizedRestaurantForReservations(
            $user,
            $restaurantId,
            'reservations.updateStatus',
        );
        $targetRestaurantId = (int) $restaurant->restaurant_id;

        $resolvedTableName = null;

        return $this->transition(
            restaurant: $restaurant,
            reservationId: $reservationId,
            action: 'seat',
            toStatus: ReservationStatus::SEATED,
            extraFields: static function (object $row, CarbonImmutable $manilaNow) use ($tableId): array {
                $nowStr = $manilaNow->format('Y-m-d H:i:s');
                $fields = [
                    'seated_at' => $nowStr,
                    'arrived_at' => $row->arrived_at ?? $nowStr,
                ];
                if ($tableId !== null) {
                    $fields['table_id'] = $tableId;
                }

                return $fields;
            },
            note: function (object $row) use (&$resolvedTableName, $note): string {
                if ($note !== null && trim($note) !== '') {
                    return trim($note);
                }

                return $resolvedTableName !== null
                    ? "Seated at Table {$resolvedTableName}."
                    : 'Guest seated at assigned table.';
            },
            actor: $user,
            request: $request,
            checks: function (object $row, CarbonImmutable $manilaNow) use ($targetRestaurantId, $tableId, &$resolvedTableName): void {
                $this->assertWithinArrivalSeatingWindow($row, $manilaNow);

                $targetTableIds = [];
                if ($tableId !== null) {
                    $targetTableIds = [$tableId];
                } else {
                    $pivotIds = DB::table('reservation_tables')
                        ->where('reservation_id', (int) $row->reservation_id)
                        ->orderBy('table_id', 'asc')
                        ->pluck('table_id')
                        ->map(static fn ($id): int => (int) $id)
                        ->all();
                    if ($pivotIds !== []) {
                        $targetTableIds = $pivotIds;
                    } elseif ($row->table_id !== null) {
                        $targetTableIds = [(int) $row->table_id];
                    }
                }

                if ($targetTableIds === []) {
                    throw new ReservationBookingException(
                        errorCode: 'TABLE_UNAVAILABLE',
                        message: 'An active table must be assigned before seating the guest.',
                        statusCode: 409,
                    );
                }

                $tableRows = DB::table('restaurant_tables')
                    ->whereIn('table_id', $targetTableIds)
                    ->where('restaurant_id', $targetRestaurantId)
                    ->orderBy('table_id', 'asc')
                    ->lockForUpdate()
                    ->get();

                if ($tableRows->count() !== count($targetTableIds)) {
                    if ($tableId !== null) {
                        throw new NotFoundHttpException('Table not found.');
                    }
                    throw new ReservationBookingException(
                        errorCode: 'TABLE_UNAVAILABLE',
                        message: 'One or more assigned tables no longer exist. Please select an active table.',
                        statusCode: 409,
                    );
                }

                $partySize = (int) $row->number_of_guests;
                $totalCapacity = (int) $tableRows->sum('seating_capacity');
                $allActive = $tableRows->every(static fn (object $t): bool => (int) $t->is_active === 1);
                $singleFit = $tableRows->count() === 1
                    ? $partySize >= max(1, (int) ($tableRows->first()->min_party_size ?? 1)) && $partySize <= $totalCapacity
                    : $partySize <= $totalCapacity;

                if (! $allActive || ! $singleFit) {
                    $names = $tableRows->pluck('table_name')->implode(' + ');
                    throw new ReservationBookingException(
                        errorCode: 'TABLE_UNAVAILABLE',
                        message: "Table {$names} is archived or cannot accommodate {$partySize} guest(s).",
                        statusCode: 409,
                    );
                }

                $startCarbon = CarbonImmutable::parse((string) $row->reservation_start, self::TIMEZONE);
                $endCarbon = CarbonImmutable::parse((string) $row->reservation_end, self::TIMEZONE);

                $freeTables = $this->availabilityService->getAvailableTables(
                    restaurantId: $targetRestaurantId,
                    start: $startCarbon,
                    end: $endCarbon,
                    partySize: 0,
                    diningArea: null,
                    excludeReservationId: (int) $row->reservation_id,
                    lockForUpdate: true,
                    onlyTableId: null,
                    now: $manilaNow,
                );
                $freeSet = $freeTables->pluck('table_id')->map(static fn ($id): int => (int) $id)->flip()->all();
                foreach ($targetTableIds as $tid) {
                    if (! isset($freeSet[$tid])) {
                        throw new ReservationBookingException(
                            errorCode: 'TABLE_UNAVAILABLE',
                            message: 'One or more assigned tables are occupied by another overlapping reservation.',
                            statusCode: 409,
                        );
                    }
                }

                $resolvedTableName = $tableRows->pluck('table_name')->implode(' + ');
            },
            notificationFactory: null,
            now: $now,
            afterUpdate: function (object $row, User $actor) use ($reservationId): void {
                $nowStr = now('Asia/Manila')->format('Y-m-d H:i:s');

                DB::table('orders')
                    ->where('reservation_id', $reservationId)
                    ->whereIn('order_status', ['pending', 'accepted', 'preparing', 'ready'])
                    ->update([
                        'order_status' => 'completed',
                        'completed_at' => $nowStr,
                        'updated_at' => $nowStr,
                    ]);

                if (! empty($row->checkout_id)) {
                    DB::table('checkouts')
                        ->where('checkout_id', (int) $row->checkout_id)
                        ->where('checkout_status', 'pending')
                        ->update([
                            'checkout_status' => 'completed',
                            'updated_at' => $nowStr,
                        ]);
                }
            },
        );
    }

    public function complete(
        User $user,
        int $reservationId,
        ?string $note,
        ?int $restaurantId,
        Request $request,
        ?CarbonInterface $now = null,
        bool $waiveOvertime = false,
    ): array {
        $restaurant = $this->workspaceAccessResolver->requireActiveAuthorizedRestaurantForReservations(
            $user,
            $restaurantId,
            'reservations.updateStatus',
        );

        return $this->transition(
            restaurant: $restaurant,
            reservationId: $reservationId,
            action: 'complete',
            toStatus: ReservationStatus::COMPLETED,
            extraFields: static function (object $row, CarbonImmutable $manilaNow) use ($waiveOvertime): array {
                $endCarbon = CarbonImmutable::parse((string) $row->reservation_end, self::TIMEZONE);
                $overtimeMinutes = $manilaNow->greaterThan($endCarbon)
                    ? (int) $endCarbon->diffInMinutes($manilaNow)
                    : 0;
                $overtimeFee = '0.00';

                if ($overtimeMinutes > 0 && ! $waiveOvertime) {
                    $rate = (float) ($row->overtime_fee_per_hour_snapshot ?? 100.00);
                    $overtimeHours = (int) ceil($overtimeMinutes / 60);
                    $overtimeFee = number_format($overtimeHours * $rate, 2, '.', '');
                }

                return [
                    'completed_at' => $manilaNow->format('Y-m-d H:i:s'),
                    'overtime_minutes' => $overtimeMinutes,
                    'overtime_fee' => $overtimeFee,
                ];
            },
            note: $note ?? 'Reservation completed.',
            actor: $user,
            request: $request,
            checks: static function (): void {},
            notificationFactory: static function (object $row, object $rest, CarbonImmutable $start, CarbonImmutable $manilaNow) use ($waiveOvertime): array {
                $ref = $row->reservation_reference ?: ('#' . $row->reservation_id);
                $endCarbon = CarbonImmutable::parse((string) $row->reservation_end, self::TIMEZONE);
                $overtimeMinutes = $manilaNow->greaterThan($endCarbon)
                    ? (int) $endCarbon->diffInMinutes($manilaNow)
                    : 0;
                $overtimeSuffix = '';
                if ($overtimeMinutes > 0 && ! $waiveOvertime) {
                    $rate = (float) ($row->overtime_fee_per_hour_snapshot ?? 100.00);
                    $fee = number_format(((int) ceil($overtimeMinutes / 60)) * $rate, 2);
                    $overtimeSuffix = " An overtime charge of PHP {$fee} ({$overtimeMinutes} mins over reserved stay) was recorded.";
                }

                return [
                    'type' => 'reservation_completed',
                    'title' => "Thanks for Dining With Us ({$ref})",
                    'body' => "Your dining reservation at {$rest->restaurant_name} is marked completed.{$overtimeSuffix} We hope to see you again soon!",
                ];
            },
            now: $now,
            afterUpdate: function (object $row, User $actor) use ($reservationId): void {
                $nowStr = now('Asia/Manila')->format('Y-m-d H:i:s');

                DB::table('orders')
                    ->where('reservation_id', $reservationId)
                    ->whereIn('order_status', ['pending', 'accepted', 'preparing', 'ready'])
                    ->update([
                        'order_status' => 'completed',
                        'completed_at' => $nowStr,
                        'updated_at' => $nowStr,
                    ]);

                if (! empty($row->checkout_id)) {
                    DB::table('checkouts')
                        ->where('checkout_id', (int) $row->checkout_id)
                        ->where('checkout_status', 'pending')
                        ->update([
                            'checkout_status' => 'completed',
                            'updated_at' => $nowStr,
                        ]);
                }
            },
        );
    }

    public function markNoShow(
        User $user,
        int $reservationId,
        ?string $note,
        ?int $restaurantId,
        Request $request,
        ?CarbonInterface $now = null,
    ): array {
        $restaurant = $this->workspaceAccessResolver->requireActiveAuthorizedRestaurantForReservations(
            $user,
            $restaurantId,
            'reservations.manageArrival',
        );
        $graceMinutes = max(0, (int) config('salo.reservations.no_show_grace_minutes', 60));

        return $this->transition(
            restaurant: $restaurant,
            reservationId: $reservationId,
            action: 'no_show',
            toStatus: ReservationStatus::NO_SHOW,
            extraFields: static function (object $row, CarbonImmutable $manilaNow, User $actor) use ($reservationId): array {
                $hasPreOrder = DB::table('orders')
                    ->where('reservation_id', $reservationId)
                    ->whereNotIn('order_status', ['cancelled', 'rejected'])
                    ->exists();

                return [
                    // DB constraint chk_reservations_no_show requires BOTH columns in the same UPDATE
                    'no_show_marked_at' => $manilaNow->format('Y-m-d H:i:s'),
                    'no_show_marked_by' => (int) $actor->user_id,
                    'has_unpaid_preorder_default' => $hasPreOrder ? 1 : 0,
                ];
            },
            note: $note ?? 'Guest marked as no-show after 1-hour grace period. Account flagged.',
            actor: $user,
            request: $request,
            checks: static function (object $row, CarbonImmutable $manilaNow) use ($graceMinutes): void {
                $startCarbon = CarbonImmutable::parse((string) $row->reservation_start, self::TIMEZONE);
                $earliestNoShow = $startCarbon->addMinutes($graceMinutes);

                if ($manilaNow->lessThan($earliestNoShow)) {
                    throw new ReservationBookingException(
                        errorCode: 'NO_SHOW_TOO_EARLY',
                        message: "Cannot mark as no-show until after the {$graceMinutes}-minute grace period ({$earliestNoShow->format('M j, Y g:i A')}).",
                        statusCode: 409,
                    );
                }
            },
            notificationFactory: static function (object $row, object $rest, CarbonImmutable $start) use ($reservationId): array {
                $ref = $row->reservation_reference ?: ('#' . $row->reservation_id);
                $hasPreOrder = DB::table('orders')
                    ->where('reservation_id', $reservationId)
                    ->whereNotIn('order_status', ['cancelled', 'rejected'])
                    ->exists();

                $legalSuffix = $hasPreOrder
                    ? ' Because you had a pay-at-restaurant pre-order, your account has been flagged and legal/recovery measures may be taken between the restaurant and customer for unpaid prepared food.'
                    : ' Your account has been flagged for no-show.';

                return [
                    'type' => 'reservation_no_show',
                    'title' => "Reservation Marked No-Show & Account Flagged ({$ref})",
                    'body' => "Your reservation at {$rest->restaurant_name} for {$start->format('M j, Y \a\t g:i A')} was marked as a no-show after the 1-hour grace period.{$legalSuffix}",
                ];
            },
            now: $now,
            afterUpdate: function (object $row, User $actor, Request $req) use ($reservationId, $restaurant): void {
                $nowStr = now('Asia/Manila')->format('Y-m-d H:i:s');
                $ref = $row->reservation_reference ?: ('#' . $reservationId);

                $hasPreOrder = DB::table('orders')
                    ->where('reservation_id', $reservationId)
                    ->whereNotIn('order_status', ['cancelled', 'rejected'])
                    ->exists();

                // Flag the customer's account on no-show
                DB::table('users')
                    ->where('user_id', (int) $row->customer_id)
                    ->update([
                        'is_reservation_flagged' => 1,
                        'no_show_flag_count' => DB::raw('no_show_flag_count + 1'),
                        'reservation_flagged_at' => $nowStr,
                        'reservation_flag_reason' => mb_substr("No-show for reservation {$ref} at {$restaurant->restaurant_name}" . ($hasPreOrder ? ' (unpaid pre-order default)' : ''), 0, 255),
                        'updated_at' => $nowStr,
                    ]);

                $this->auditLogService->record(
                    actorUserId: (int) $actor->user_id,
                    action: $hasPreOrder ? 'reservation_no_show_account_flagged_preorder_legal' : 'reservation_no_show_account_flagged',
                    entityType: 'users',
                    entityId: (int) $row->customer_id,
                    oldValues: null,
                    newValues: [
                        'reservation_id' => $reservationId,
                        'is_reservation_flagged' => true,
                        'has_unpaid_preorder_default' => $hasPreOrder,
                    ],
                    reason: $hasPreOrder
                        ? 'No-show with unpaid pre-order: account flagged and legal/recovery notice issued.'
                        : 'No-show after 1-hour grace period: account flagged.',
                    request: $req,
                );

                $this->preOrderService->syncPreOrderOnReservationTerminalState($reservationId, 'restaurant', 'Reservation marked as no-show.', (int) $actor->user_id);

                if (! empty($row->checkout_id)) {
                    DB::table('checkouts')
                        ->where('checkout_id', (int) $row->checkout_id)
                        ->where('checkout_status', 'pending')
                        ->update([
                            'checkout_status' => 'cancelled',
                            'updated_at' => now('Asia/Manila')->format('Y-m-d H:i:s'),
                        ]);
                }

                if (! empty($row->checkout_id) || (float) ($row->deposit_amount ?? 0) > 0) {
                    app(\App\Features\Payments\Services\PaymentService::class)->voidPendingReservationPayments(
                        reservationId: $reservationId,
                        reason: 'Reservation marked as no-show after 1-hour grace period.',
                        actorUserId: (int) $actor->user_id,
                    );
                }
            },
        );
    }

    public function cancel(
        User $user,
        int $reservationId,
        string $reason,
        ?int $restaurantId,
        Request $request,
        ?CarbonInterface $now = null,
        bool $refundDeposit = false,
    ): array {
        $restaurant = $this->workspaceAccessResolver->requireActiveAuthorizedRestaurantForReservations(
            $user,
            $restaurantId,
            'reservations.updateStatus',
        );
        $cleanReason = mb_substr(trim($reason), 0, 255);

        return $this->transition(
            restaurant: $restaurant,
            reservationId: $reservationId,
            action: 'cancel',
            toStatus: ReservationStatus::CANCELLED,
            extraFields: static function (object $row, CarbonImmutable $manilaNow) use ($cleanReason, $refundDeposit, $reservationId): array {
                $fields = [
                    'cancelled_by' => 'restaurant',
                    'cancelled_at' => $manilaNow->format('Y-m-d H:i:s'),
                    'cancellation_reason' => $cleanReason,
                    'cancellation_fee' => '0.00',
                ];

                $hasOnlinePaidDeposit = DB::table('payment_allocations as pa')
                    ->join('payments as p', 'p.payment_id', '=', 'pa.payment_id')
                    ->where('pa.reservation_id', $reservationId)
                    ->where('pa.allocation_type', 'reservation_payment')
                    ->where('p.payment_type', 'payment')
                    ->where('p.payment_method', '!=', 'cash')
                    ->where('p.payment_status', 'paid')
                    ->exists();

                // Online refunds only mark deposit_status = 'refunded' once provider confirms via RefundService::confirmRefundSucceeded().
                if ($refundDeposit && ! $hasOnlinePaidDeposit && ((string) ($row->deposit_status ?? 'none')) === 'paid') {
                    $fields['deposit_status'] = 'refunded';
                }

                return $fields;
            },
            note: $cleanReason,
            actor: $user,
            request: $request,
            checks: static function (): void {},
            notificationFactory: static function (object $row, object $rest, CarbonImmutable $start) use ($cleanReason, $refundDeposit): array {
                $ref = $row->reservation_reference ?: ('#' . $row->reservation_id);
                $refundNote = ((string) ($row->deposit_status ?? 'none')) === 'paid'
                    ? ($refundDeposit
                        ? ' A full refund of your ₱'.number_format((float) ($row->deposit_amount ?? 0), 2).' deposit has been initiated.'
                        : ' A full refund of your ₱'.number_format((float) ($row->deposit_amount ?? 0), 2).' deposit has been requested.')
                    : '';

                return [
                    'type' => 'reservation_cancelled_by_restaurant',
                    'title' => "Reservation Cancelled by Restaurant ({$ref})",
                    'body' => "Your reservation at {$rest->restaurant_name} for {$start->format('M j, Y \a\t g:i A')} was cancelled by the restaurant. Reason: {$cleanReason}{$refundNote}",
                ];
            },
            now: $now,
            afterUpdate: function (object $row, User $actor, Request $req) use ($reservationId, $cleanReason): void {
                $this->paymentService->voidPendingReservationPayments($reservationId, $cleanReason, (int) $actor->user_id, $req);
                if (((string) ($row->deposit_status ?? 'none')) === 'paid') {
                    $this->refundService->refundReservationDepositIfPaid($reservationId, (int) $actor->user_id, $cleanReason, $req);
                }
                $this->preOrderService->syncPreOrderOnReservationTerminalState($reservationId, 'restaurant', $cleanReason, (int) $actor->user_id);
            },
        );
    }

    public function assignTable(
        User $user,
        int $reservationId,
        ?int $tableId,
        ?int $restaurantId,
        Request $request,
        ?CarbonInterface $now = null,
        ?int $combinationId = null,
        ?array $tableIds = null,
    ): array {
        $restaurant = $this->workspaceAccessResolver->requireActiveAuthorizedRestaurantForReservations(
            $user,
            $restaurantId,
            'reservations.assignTables',
        );
        $targetRestaurantId = (int) $restaurant->restaurant_id;
        $manilaNow = $this->toManilaImmutable($now);

        $this->expiryService->expireDue(
            now: $manilaNow,
            restaurantId: $targetRestaurantId,
            reservationId: $reservationId,
        );

        $pendingExpiryMinutes = max(5, (int) ($restaurant->reservation_pending_expiry_minutes ?? 120));

        return $this->runLockedTransaction(function () use (
            $user,
            $restaurant,
            $targetRestaurantId,
            $reservationId,
            $tableId,
            $combinationId,
            $tableIds,
            $request,
            $manilaNow,
            $pendingExpiryMinutes,
        ): array {
            $resolvedCombinationId = $combinationId;
            $targetTableIds = [];

            if ($combinationId !== null) {
                $combRow = DB::table('table_combinations')
                    ->where('combination_id', $combinationId)
                    ->where('restaurant_id', $targetRestaurantId)
                    ->where('is_active', 1)
                    ->first();
                if (! $combRow) {
                    throw new ReservationBookingException(
                        errorCode: 'TABLE_UNAVAILABLE',
                        message: 'Selected table combination is inactive or does not belong to this restaurant.',
                        statusCode: 409,
                    );
                }
                $targetTableIds = DB::table('table_combination_items')
                    ->where('combination_id', $combinationId)
                    ->orderBy('table_id', 'asc')
                    ->pluck('table_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();
            } elseif ($tableIds !== null && $tableIds !== []) {
                $targetTableIds = array_values(array_unique(array_map('intval', $tableIds)));
                sort($targetTableIds);
                if (count($targetTableIds) > 1) {
                    $matched = $this->availabilityService->loadActiveCombinations($targetRestaurantId)
                        ->first(static function (object $c) use ($targetTableIds): bool {
                            $set = $c->table_ids;
                            sort($set);

                            return $set === $targetTableIds;
                        });
                    if (! $matched) {
                        throw new ReservationBookingException(
                            errorCode: 'TABLE_UNAVAILABLE',
                            message: 'Selected tables do not form an active compatible table combination.',
                            statusCode: 409,
                        );
                    }
                    $resolvedCombinationId = (int) $matched->combination_id;
                }
            } elseif ($tableId !== null) {
                $targetTableIds = [$tableId];
            }

            if ($targetTableIds === []) {
                throw new ReservationBookingException(
                    errorCode: 'TABLE_UNAVAILABLE',
                    message: 'At least one table must be specified for assignment.',
                    statusCode: 422,
                );
            }

            sort($targetTableIds);

            // Lock protocol step 1: lock target restaurant_tables in ascending table_id order BEFORE reservation row
            $newTables = DB::table('restaurant_tables')
                ->whereIn('table_id', $targetTableIds)
                ->where('restaurant_id', $targetRestaurantId)
                ->orderBy('table_id', 'asc')
                ->lockForUpdate()
                ->get();

            // Lock protocol step 2: lock the reservation row scoped to restaurant
            $row = DB::table('reservations')
                ->where('reservation_id', $reservationId)
                ->where('restaurant_id', $targetRestaurantId)
                ->lockForUpdate()
                ->first();

            if (! $row) {
                throw new NotFoundHttpException('Reservation not found.');
            }

            $currentStatus = (string) $row->reservation_status;
            $reassignableStatuses = [
                ReservationStatus::PENDING,
                ReservationStatus::APPROVED,
                ReservationStatus::AWAITING_PAYMENT,
                ReservationStatus::CONFIRMED,
                ReservationStatus::ARRIVED,
            ];

            if ($currentStatus === ReservationStatus::EXPIRED) {
                throw new ReservationBookingException(
                    errorCode: 'RESERVATION_EXPIRED',
                    message: 'This reservation request has expired and can no longer be approved or changed.',
                    statusCode: 409,
                );
            }

            if (! in_array($currentStatus, $reassignableStatuses, true)) {
                throw new ReservationBookingException(
                    errorCode: 'INVALID_TRANSITION',
                    message: "Cannot reassign table while reservation is {$currentStatus}.",
                    statusCode: 409,
                );
            }

            $oldTableIds = DB::table('reservation_tables')
                ->where('reservation_id', $reservationId)
                ->orderBy('table_id', 'asc')
                ->pluck('table_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            if ($oldTableIds === [] && $row->table_id !== null) {
                $oldTableIds = [(int) $row->table_id];
            }
            sort($oldTableIds);

            if ($oldTableIds === $targetTableIds) {
                return $this->loadOwnerFormattedDetail($user, $restaurant, $reservationId, $manilaNow);
            }

            $partySize = (int) $row->number_of_guests;
            $allActive = $newTables->count() === count($targetTableIds)
                && $newTables->every(static fn (object $t): bool => (int) $t->is_active === 1);
            $combinedCap = (int) $newTables->sum('seating_capacity');
            $fitsParty = $newTables->count() === 1
                ? ($partySize >= max(1, (int) ($newTables->first()->min_party_size ?? 1)) && $partySize <= $combinedCap)
                : ($partySize <= $combinedCap);

            if (! $allActive || ! $fitsParty) {
                throw new ReservationBookingException(
                    errorCode: 'TABLE_UNAVAILABLE',
                    message: 'The selected table or combination is unavailable, archived, or cannot accommodate this party size.',
                    statusCode: 409,
                );
            }

            $startCarbon = CarbonImmutable::parse((string) $row->reservation_start, self::TIMEZONE);
            $endCarbon = CarbonImmutable::parse((string) $row->reservation_end, self::TIMEZONE);

            $freeTables = $this->availabilityService->getAvailableTables(
                restaurantId: $targetRestaurantId,
                start: $startCarbon,
                end: $endCarbon,
                partySize: 0,
                diningArea: null,
                excludeReservationId: $reservationId,
                lockForUpdate: true,
                onlyTableId: null,
                now: $manilaNow,
                pendingExpiryMinutes: $pendingExpiryMinutes,
            );
            $freeSet = $freeTables->pluck('table_id')->map(static fn ($id): int => (int) $id)->flip()->all();
            foreach ($targetTableIds as $tid) {
                if (! isset($freeSet[$tid])) {
                    throw new ReservationBookingException(
                        errorCode: 'SLOT_TAKEN',
                        message: 'One or more selected tables already have an overlapping reservation for this time slot.',
                        statusCode: 409,
                    );
                }
            }

            $oldLabel = $oldTableIds !== []
                ? DB::table('restaurant_tables')
                    ->whereIn('table_id', $oldTableIds)
                    ->where('restaurant_id', $targetRestaurantId)
                    ->orderBy('table_name')
                    ->pluck('table_name')
                    ->implode(' + ')
                : 'Unassigned';
            $newLabel = $newTables->pluck('table_name')->implode(' + ');
            $nowStr = $manilaNow->format('Y-m-d H:i:s');

            $primaryTableId = (int) $targetTableIds[0];
            DB::table('reservations')
                ->where('reservation_id', $reservationId)
                ->where('restaurant_id', $targetRestaurantId)
                ->update([
                    'table_id' => $primaryTableId,
                    'table_combination_id' => $resolvedCombinationId,
                    'updated_at' => $nowStr,
                ]);

            DB::table('reservation_tables')->where('reservation_id', $reservationId)->delete();
            DB::table('reservation_tables')->insert(array_map(static fn (int $tid): array => [
                'reservation_id' => $reservationId,
                'table_id' => $tid,
                'created_at' => $nowStr,
                'updated_at' => $nowStr,
            ], $targetTableIds));

            $historyNote = "Table changed from {$oldLabel} to {$newLabel}.";

            $this->historyRecorder->record(
                reservationId: $reservationId,
                fromStatus: $currentStatus,
                toStatus: $currentStatus,
                changedByUserId: (int) $user->user_id,
                changedByRole: 'restaurant',
                note: $historyNote,
                createdAt: $manilaNow,
            );

            $this->auditLogService->record(
                actorUserId: (int) $user->user_id,
                action: 'restaurant_reservation_table_changed',
                entityType: 'reservations',
                entityId: $reservationId,
                oldValues: ['table_ids' => $oldTableIds],
                newValues: ['table_ids' => $targetTableIds, 'table_combination_id' => $resolvedCombinationId],
                reason: $historyNote,
                request: $request,
            );

            // Notify customer ONLY when dining_area differs
            $oldTable = $oldTableIds !== []
                ? DB::table('restaurant_tables')
                    ->where('table_id', $oldTableIds[0])
                    ->where('restaurant_id', $targetRestaurantId)
                    ->first(['dining_area'])
                : null;
            $newTable = $newTables->first();
            $oldArea = mb_strtolower(trim((string) ($oldTable?->dining_area ?? '')));
            $newArea = mb_strtolower(trim((string) ($newTable?->dining_area ?? '')));
            if ($oldArea !== $newArea) {
                $ref = $row->reservation_reference ?: ('#' . $reservationId);
                $areaLabel = $newTable?->dining_area ?: 'General Dining';

                $this->notificationService->notifyUser(
                    userId: (int) $row->customer_id,
                    workspace: 'customer',
                    type: 'reservation_table_changed',
                    title: "Seating Area Updated ({$ref})",
                    body: "Your reservation at {$restaurant->restaurant_name} on {$startCarbon->format('M j, Y \a\t g:i A')} has been moved to Table {$newLabel} ({$areaLabel}).",
                    relatedEntityType: 'reservation',
                    relatedEntityId: $reservationId,
                );
            }

            return $this->loadOwnerFormattedDetail($user, $restaurant, $reservationId, $manilaNow);
        });
    }

    /**
     * Shared atomic transition engine used by reject, confirm-deposit, arrived, seat, complete, no-show, and cancel.
     *
     * @param  callable|array<string, mixed>  $extraFields
     * @param  callable|string|null  $note
     * @param  callable(object, CarbonImmutable, User): void  $checks
     * @param  callable(object, object, CarbonImmutable): array{type: string, title: string, body: string}|null  $notificationFactory
     * @return array<string, mixed>
     */
    private function transition(
        object $restaurant,
        int $reservationId,
        string $action,
        string $toStatus,
        callable|array $extraFields,
        callable|string|null $note,
        User $actor,
        Request $request,
        callable $checks,
        ?callable $notificationFactory = null,
        ?CarbonInterface $now = null,
        ?callable $afterUpdate = null,
    ): array {
        $targetRestaurantId = (int) $restaurant->restaurant_id;
        $manilaNow = $this->toManilaImmutable($now);

        $this->expiryService->expireDue(
            now: $manilaNow,
            restaurantId: $targetRestaurantId,
            reservationId: $reservationId,
        );

        return DB::transaction(function () use (
            $restaurant,
            $targetRestaurantId,
            $reservationId,
            $action,
            $toStatus,
            $extraFields,
            $note,
            $actor,
            $request,
            $checks,
            $notificationFactory,
            $manilaNow,
            $afterUpdate,
        ): array {
            $row = DB::table('reservations')
                ->where('reservation_id', $reservationId)
                ->where('restaurant_id', $targetRestaurantId)
                ->lockForUpdate()
                ->first();

            if (! $row) {
                throw new NotFoundHttpException('Reservation not found.');
            }

            $currentStatus = (string) $row->reservation_status;
            if ($currentStatus === ReservationStatus::EXPIRED) {
                throw new ReservationBookingException(
                    errorCode: 'RESERVATION_EXPIRED',
                    message: 'This reservation request has expired and can no longer be approved or changed.',
                    statusCode: 409,
                );
            }
            if ($currentStatus === $toStatus) {
                return $this->loadOwnerFormattedDetail($actor, $restaurant, $reservationId, $manilaNow);
            }

            if (! ReservationStatus::canTransition($currentStatus, $toStatus)) {
                throw $this->invalidTransitionException($currentStatus, $toStatus);
            }

            $checks($row, $manilaNow, $actor);

            $computedExtra = is_callable($extraFields)
                ? $extraFields($row, $manilaNow, $actor)
                : $extraFields;

            $nowStr = $manilaNow->format('Y-m-d H:i:s');
            $updatePayload = array_merge($computedExtra, [
                'reservation_status' => $toStatus,
                'updated_at' => $nowStr,
            ]);

            DB::table('reservations')
                ->where('reservation_id', $reservationId)
                ->where('restaurant_id', $targetRestaurantId)
                ->update($updatePayload);

            if ($afterUpdate !== null) {
                $afterUpdate($row, $actor, $request);
            }

            $resolvedNote = is_callable($note) ? $note($row) : $note;
            $startCarbon = CarbonImmutable::parse((string) $row->reservation_start, self::TIMEZONE);
            $notificationSpec = $notificationFactory !== null
                ? $notificationFactory($row, $restaurant, $startCarbon, $manilaNow)
                : null;

            $this->recordSideEffects(
                reservationId: $reservationId,
                row: $row,
                restaurant: $restaurant,
                actor: $actor,
                action: $action,
                fromStatus: $currentStatus,
                toStatus: $toStatus,
                oldValues: ['reservation_status' => $currentStatus],
                newValues: $updatePayload,
                note: $resolvedNote,
                auditReason: $resolvedNote,
                request: $request,
                manilaNow: $manilaNow,
                notificationSpec: $notificationSpec,
            );

            return $this->loadOwnerFormattedDetail($actor, $restaurant, $reservationId, $manilaNow);
        });
    }

    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     * @param  array{type: string, title: string, body: string}|null  $notificationSpec
     */
    private function recordSideEffects(
        int $reservationId,
        object $row,
        object $restaurant,
        User $actor,
        string $action,
        string $fromStatus,
        string $toStatus,
        array $oldValues,
        array $newValues,
        ?string $note,
        ?string $auditReason,
        Request $request,
        CarbonImmutable $manilaNow,
        ?array $notificationSpec = null,
    ): void {
        $this->historyRecorder->record(
            reservationId: $reservationId,
            fromStatus: $fromStatus,
            toStatus: $toStatus,
            changedByUserId: (int) $actor->user_id,
            changedByRole: 'restaurant',
            note: $note,
            createdAt: $manilaNow,
        );

        $this->auditLogService->record(
            actorUserId: (int) $actor->user_id,
            action: "restaurant_reservation_{$action}",
            entityType: 'reservations',
            entityId: $reservationId,
            oldValues: $oldValues,
            newValues: $newValues,
            reason: $auditReason,
            request: $request,
        );

        if ($notificationSpec !== null) {
            $this->notificationService->notifyUser(
                userId: (int) $row->customer_id,
                workspace: 'customer',
                type: $notificationSpec['type'],
                title: $notificationSpec['title'],
                body: $notificationSpec['body'],
                relatedEntityType: 'reservation',
                relatedEntityId: $reservationId,
            );
        }
    }

    private function assertWithinArrivalSeatingWindow(object $row, CarbonImmutable $manilaNow): void
    {
        $earlyMinutes = max(0, (int) config('salo.reservations.seating_early_minutes', 60));
        $startCarbon = CarbonImmutable::parse((string) $row->reservation_start, self::TIMEZONE);
        $endCarbon = CarbonImmutable::parse((string) $row->reservation_end, self::TIMEZONE);
        $earliestAllowed = $startCarbon->subMinutes($earlyMinutes);

        if ($manilaNow->lessThan($earliestAllowed)) {
            throw new ReservationBookingException(
                errorCode: 'TOO_EARLY',
                message: "Guest cannot be marked arrived or seated more than {$earlyMinutes} minutes before reservation start (earliest: {$earliestAllowed->format('M j, Y g:i A')}).",
                statusCode: 409,
            );
        }

        if ($manilaNow->greaterThan($endCarbon)) {
            throw new ReservationBookingException(
                errorCode: 'RESERVATION_ENDED',
                message: 'This reservation window has already ended.',
                statusCode: 409,
            );
        }
    }

    private function invalidTransitionException(string $fromStatus, string $toStatus): ReservationBookingException
    {
        if (ReservationStatus::isTerminal($fromStatus)) {
            $message = "This reservation is already {$fromStatus} and can no longer be changed.";
        } else {
            $message = "Cannot change reservation from '{$fromStatus}' to '{$toStatus}'.";
        }

        return new ReservationBookingException(
            errorCode: 'INVALID_TRANSITION',
            message: $message,
            statusCode: 409,
        );
    }

    /**
     * @return array<string, int>
     */
    private function computeSummaryForRange(
        int $restaurantId,
        string $rangeStartStr,
        string $rangeEndStr,
        CarbonImmutable $manilaNow,
    ): array {
        $nowStr = $manilaNow->format('Y-m-d H:i:s');

        $agg = DB::table('reservations')
            ->where('restaurant_id', $restaurantId)
            ->whereBetween('reservation_start', [$rangeStartStr, $rangeEndStr])
            ->selectRaw(
                "COUNT(*) AS total,
                SUM(CASE WHEN reservation_status = 'pending' THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN reservation_status IN ('approved', 'awaiting_payment', 'confirmed') THEN 1 ELSE 0 END) AS confirmed,
                SUM(CASE WHEN reservation_status = 'awaiting_payment' THEN 1 ELSE 0 END) AS awaiting_payment,
                SUM(CASE WHEN reservation_status IN ('arrived', 'seated') THEN 1 ELSE 0 END) AS in_house,
                SUM(CASE WHEN reservation_status = 'completed' THEN 1 ELSE 0 END) AS completed,
                SUM(CASE WHEN reservation_status IN ('cancelled', 'rejected', 'expired', 'no_show') THEN 1 ELSE 0 END) AS cancelled_or_missed,
                COALESCE(SUM(CASE WHEN reservation_status IN ('pending', 'approved', 'awaiting_payment', 'confirmed', 'arrived', 'seated') THEN number_of_guests ELSE 0 END), 0) AS expected_covers"
            )
            ->first();

        $pendingTotalUpcoming = DB::table('reservations')
            ->where('restaurant_id', $restaurantId)
            ->where('reservation_status', ReservationStatus::PENDING)
            ->where('reservation_end', '>=', $nowStr)
            ->count();

        return [
            'total' => (int) ($agg->total ?? 0),
            'pending' => (int) ($agg->pending ?? 0),
            'confirmed' => (int) ($agg->confirmed ?? 0),
            'awaiting_payment' => (int) ($agg->awaiting_payment ?? 0),
            'in_house' => (int) ($agg->in_house ?? 0),
            'completed' => (int) ($agg->completed ?? 0),
            'cancelled_or_missed' => (int) ($agg->cancelled_or_missed ?? 0),
            'expected_covers' => (int) ($agg->expected_covers ?? 0),
            'pending_total_upcoming' => $pendingTotalUpcoming,
        ];
    }

    /**
     * @param  array<int, int>  $customerIds
     * @return array<int, array{visits: int, no_shows: int, cancellations: int}>
     */
    private function loadGuestHistories(int $restaurantId, array $customerIds): array
    {
        if ($customerIds === []) {
            return [];
        }

        $rows = DB::table('reservations')
            ->where('restaurant_id', $restaurantId)
            ->whereIn('customer_id', $customerIds)
            ->groupBy('customer_id')
            ->selectRaw(
                "customer_id,
                SUM(CASE WHEN reservation_status = 'completed' THEN 1 ELSE 0 END) AS visits,
                SUM(CASE WHEN reservation_status = 'no_show' THEN 1 ELSE 0 END) AS no_shows,
                SUM(CASE WHEN reservation_status = 'cancelled' THEN 1 ELSE 0 END) AS cancellations"
            )
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->customer_id] = [
                'visits' => (int) ($row->visits ?? 0),
                'no_shows' => (int) ($row->no_shows ?? 0),
                'cancellations' => (int) ($row->cancellations ?? 0),
            ];
        }

        return $map;
    }

    /**
     * @return array<string, mixed>
     */
    private function loadOwnerFormattedDetail(
        User $user,
        object $restaurant,
        int $reservationId,
        ?CarbonInterface $now = null,
    ): array {
        $targetRestaurantId = (int) $restaurant->restaurant_id;
        $manilaNow = $this->toManilaImmutable($now);

        $row = $this->baseOwnerReservationQuery($targetRestaurantId)
            ->where('res.reservation_id', $reservationId)
            ->first();

        if (! $row) {
            throw new NotFoundHttpException('Reservation not found.');
        }

        $historyRows = DB::table('reservation_status_history')
            ->where('reservation_id', $reservationId)
            ->orderBy('created_at', 'asc')
            ->orderBy('history_id', 'asc')
            ->get()
            ->all();

        $guestHistories = $this->loadGuestHistories($targetRestaurantId, [(int) $row->customer_id]);
        $guestHistory = $guestHistories[(int) $row->customer_id] ?? ['visits' => 0, 'no_shows' => 0, 'cancellations' => 0];
        $permissions = $this->resolveUserPermissionsForRestaurant($user, $targetRestaurantId);

        $formatted = $this->formatOwnerRow(
            row: $row,
            restaurant: $restaurant,
            guestHistory: $guestHistory,
            permissions: $permissions,
            manilaNow: $manilaNow,
            statusHistory: $historyRows,
        );

        $formatted['restaurant_settings'] = [
            'reservation_min_notice_hours' => (int) ($restaurant->reservation_min_notice_hours ?? 2),
            'reservation_cancellation_cutoff_minutes' => (int) ($restaurant->reservation_cancellation_cutoff_minutes ?? 120),
            'reservation_pending_expiry_minutes' => (int) ($restaurant->reservation_pending_expiry_minutes ?? 120),
            'reservation_duration_minutes' => (int) ($restaurant->reservation_duration_minutes ?? 90),
            'reservation_deposit_required' => (bool) ($restaurant->reservation_deposit_required ?? false),
        ];

        $formatted['next_booking'] = $row->next_booking ?? null;

        return $formatted;
    }

    /**
     * @param  array{visits: int, no_shows: int, cancellations: int}  $guestHistory
     * @param  array<string, bool>  $permissions
     * @param  array<int, object>|null  $statusHistory
     * @return array<string, mixed>
     */
    private function formatOwnerRow(
        object $row,
        object $restaurant,
        array $guestHistory,
        array $permissions,
        CarbonImmutable $manilaNow,
        ?array $statusHistory = null,
        ?array $preOrder = null,
        bool $preOrderLoaded = false,
    ): array {
        ReservationFormatter::attachAssignedTables([$row]);
        $row->reservation_pending_expiry_minutes = (int) ($restaurant->reservation_pending_expiry_minutes ?? 120);
        $allowedActions = $this->computeAllowedActions($row, $permissions, $manilaNow);
        $allowedDepositActions = $this->computeAllowedDepositActions($row, $permissions);
        $attention = $this->computeAttentionFlag($row, $restaurant, $manilaNow);

        $formatted = ReservationFormatter::formatOwner(
            row: $row,
            now: $manilaNow,
            cancellationCutoffMinutes: isset($restaurant->reservation_cancellation_cutoff_minutes)
                ? (int) $restaurant->reservation_cancellation_cutoff_minutes
                : null,
            statusHistory: $statusHistory,
            guestHistory: $guestHistory,
            allowedActions: $allowedActions,
            attention: $attention,
            allowedDepositActions: $allowedDepositActions,
        );

        $resId = (int) $row->reservation_id;
        if ($preOrderLoaded) {
            $formatted['pre_order'] = $preOrder;
        } else {
            $preOrders = $this->preOrderService->loadByReservationIds([$resId], [$resId => $row], $manilaNow);
            $formatted['pre_order'] = $preOrders[$resId] ?? null;
        }

        $formatted['next_booking'] = $row->next_booking ?? null;

        return $formatted;
    }

    /**
     * Find the next active booking on the same table for back-to-back reminders.
     *
     * @param  \Illuminate\Support\Collection<int, object>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function loadNextBookingsByReservation(int $restaurantId, \Illuminate\Support\Collection $rows): array
    {
        $tableIds = $rows->pluck('table_id')->filter()->map(static fn ($id): int => (int) $id)->unique()->values()->all();
        if ($tableIds === []) {
            return [];
        }

        $minStart = $rows->min('reservation_start');
        $candidates = DB::table('reservations as r')
            ->select(['r.reservation_id', 'r.table_id', 'r.reservation_start', 'r.reservation_reference', 'r.contact_name'])
            ->where('r.restaurant_id', $restaurantId)
            ->whereIn('r.table_id', $tableIds)
            ->whereIn('r.reservation_status', ReservationStatus::BLOCKING)
            ->when($minStart, static fn ($q) => $q->where('r.reservation_start', '>=', $minStart))
            ->orderBy('r.reservation_start', 'asc')
            ->get()
            ->groupBy('table_id');

        $result = [];
        foreach ($rows as $row) {
            $resId = (int) $row->reservation_id;
            $tableId = (int) ($row->table_id ?? 0);
            if ($tableId <= 0 || ! isset($candidates[$tableId])) {
                continue;
            }
            $rowEnd = (string) ($row->reservation_end ?? $row->reservation_start);
            $rowDay = substr((string) $row->reservation_start, 0, 10);
            $next = $candidates[$tableId]->first(static function (object $cand) use ($resId, $rowEnd, $rowDay): bool {
                return (int) $cand->reservation_id !== $resId
                    && substr((string) $cand->reservation_start, 0, 10) === $rowDay
                    && (string) $cand->reservation_start >= $rowEnd;
            });
            if ($next) {
                $nextStart = CarbonImmutable::parse((string) $next->reservation_start, self::TIMEZONE);
                $result[$resId] = [
                    'reservation_id' => (int) $next->reservation_id,
                    'reservation_reference' => $next->reservation_reference,
                    'contact_name' => $next->contact_name,
                    'reservation_start' => $nextStart->format('Y-m-d H:i:s'),
                    'time_label' => $nextStart->format('g:i A'),
                ];
            }
        }

        return $result;
    }

    /**
     * Compute valid manual deposit actions RIGHT NOW given deposit_status and user permissions.
     *
     * @param  array<string, bool>  $permissions
     * @return array<int, string>
     */
    private function computeAllowedDepositActions(object $row, array $permissions): array
    {
        if (! ($permissions['reservations.updateStatus'] ?? false)) {
            return [];
        }

        $depositAmount = (float) ($row->deposit_amount ?? 0);
        $depositStatus = (string) ($row->deposit_status ?? 'none');
        if ($depositAmount <= 0 || $depositStatus === 'none') {
            return [];
        }

        $allowedTargets = config("salo.reservations.deposit_transitions.{$depositStatus}", []);
        if (! is_array($allowedTargets)) {
            return [];
        }

        $actionMap = [
            'paid' => 'mark_paid',
            'waived' => 'waive',
            'refunded' => 'refund',
        ];

        $actions = [];
        foreach ($allowedTargets as $target) {
            if (isset($actionMap[$target])) {
                $actions[] = $actionMap[$target];
            }
        }

        return $actions;
    }

    /**
     * Compute action keys valid RIGHT NOW given status, time guards, and user permissions.
     *
     * @param  array<string, bool>  $permissions
     * @return array<int, string>
     */
    private function computeAllowedActions(
        object $row,
        array $permissions,
        CarbonImmutable $manilaNow,
    ): array {
        $status = (string) $row->reservation_status;
        if (ReservationStatus::isTerminal($status)) {
            return [];
        }

        $startCarbon = CarbonImmutable::parse((string) $row->reservation_start, self::TIMEZONE);
        $endCarbon = CarbonImmutable::parse((string) $row->reservation_end, self::TIMEZONE);
        $earlyMinutes = max(0, (int) config('salo.reservations.seating_early_minutes', 60));
        $graceMinutes = max(0, (int) config('salo.reservations.no_show_grace_minutes', 60));

        $withinSeatingWindow = $manilaNow->greaterThanOrEqualTo($startCarbon->subMinutes($earlyMinutes))
            && $manilaNow->lessThanOrEqualTo($endCarbon);
        $pastGrace = $manilaNow->greaterThanOrEqualTo($startCarbon->addMinutes($graceMinutes));
        $hasActiveTable = $row->table_id !== null && (int) ($row->table_is_active ?? 1) === 1;

        $actions = [];

        if ($status === ReservationStatus::PENDING) {
            if (($permissions['reservations.approve'] ?? false) && $startCarbon->greaterThan($manilaNow)) {
                $actions[] = 'approve';
            }
            if ($permissions['reservations.reject'] ?? false) {
                $actions[] = 'reject';
            }
        }

        if ($status === ReservationStatus::AWAITING_PAYMENT && ($permissions['reservations.updateStatus'] ?? false)) {
            $actions[] = 'confirm_deposit';
        }

        if ($status === ReservationStatus::CONFIRMED && ($permissions['reservations.manageArrival'] ?? false) && $withinSeatingWindow) {
            $actions[] = 'arrived';
        }

        if (
            in_array($status, [ReservationStatus::CONFIRMED, ReservationStatus::ARRIVED], true)
            && ($permissions['reservations.updateStatus'] ?? false)
            && $withinSeatingWindow
            && $hasActiveTable
        ) {
            $actions[] = 'seat';
        }

        if (
            in_array($status, [ReservationStatus::CONFIRMED, ReservationStatus::ARRIVED, ReservationStatus::SEATED], true)
            && ($permissions['reservations.updateStatus'] ?? false)
        ) {
            $actions[] = 'complete';
        }

        if (
            in_array($status, [ReservationStatus::CONFIRMED, ReservationStatus::ARRIVED], true)
            && ($permissions['reservations.manageArrival'] ?? false)
            && $pastGrace
        ) {
            $actions[] = 'no_show';
        }

        if (
            in_array($status, [
                ReservationStatus::PENDING,
                ReservationStatus::APPROVED,
                ReservationStatus::AWAITING_PAYMENT,
                ReservationStatus::CONFIRMED,
                ReservationStatus::ARRIVED,
            ], true)
            && ($permissions['reservations.assignTables'] ?? false)
        ) {
            $actions[] = 'reassign_table';
        }

        if (
            in_array($status, [
                ReservationStatus::PENDING,
                ReservationStatus::APPROVED,
                ReservationStatus::AWAITING_PAYMENT,
                ReservationStatus::CONFIRMED,
                ReservationStatus::ARRIVED,
            ], true)
            && ($permissions['reservations.updateStatus'] ?? false)
        ) {
            $actions[] = 'cancel';
        }

        return $actions;
    }

    private function computeAttentionFlag(
        object $row,
        object $restaurant,
        CarbonImmutable $manilaNow,
    ): ?string {
        return ReservationAttention::compute($row, $restaurant, $manilaNow);
    }

    /**
     * @return array<string, bool>
     */
    private function resolveUserPermissionsForRestaurant(User $user, int $restaurantId): array
    {
        $keys = [
            'reservations.view',
            'reservations.approve',
            'reservations.reject',
            'reservations.assignTables',
            'reservations.updateStatus',
            'reservations.manageArrival',
        ];

        $isOwner = DB::table('restaurant_owners')
            ->where('restaurant_id', $restaurantId)
            ->where('user_id', $user->user_id)
            ->exists();

        if ($isOwner) {
            return array_fill_keys($keys, true);
        }

        $position = DB::table('restaurant_staff')
            ->where('restaurant_id', $restaurantId)
            ->where('user_id', $user->user_id)
            ->where('staff_status', 'active')
            ->value('staff_position');

        $map = [];
        foreach ($keys as $perm) {
            $map[$perm] = User::positionHasPermission($position ? (string) $position : null, $perm);
        }

        return $map;
    }

    private function baseOwnerReservationQuery(int $restaurantId): Builder
    {
        return DB::table('reservations as res')
            ->join('restaurants as r', 'r.restaurant_id', '=', 'res.restaurant_id')
            ->join('users as u', 'u.user_id', '=', 'res.customer_id')
            ->leftJoin('restaurant_tables as rt', static function ($join): void {
                $join->on('rt.table_id', '=', 'res.table_id')
                    ->on('rt.restaurant_id', '=', 'res.restaurant_id');
            })
            ->where('res.restaurant_id', $restaurantId)
            ->select([
                'res.*',
                'r.restaurant_name',
                'r.reservation_cancellation_cutoff_minutes',
                'u.first_name as customer_first_name',
                'u.last_name as customer_last_name',
                'u.email as customer_email',
                'u.phone_number as customer_phone',
                'u.is_reservation_flagged as customer_is_flagged',
                'u.no_show_flag_count as customer_no_show_count',
                'u.reservation_flagged_at as customer_flagged_at',
                'rt.table_name',
                'rt.dining_area',
                'rt.description as table_description',
                'rt.seating_capacity',
                'rt.min_party_size',
                'rt.is_active as table_is_active',
            ]);
    }

    /**
     * Execute a locking transaction with bounded retry on MySQL deadlocks / lock-wait timeouts.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function runLockedTransaction(callable $callback): mixed
    {
        try {
            return DB::transaction($callback, 3);
        } catch (QueryException $e) {
            $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
            $driverCode = (int) ($e->errorInfo[1] ?? 0);

            if ($sqlState === '40001' || in_array($driverCode, [1205, 1213], true)) {
                throw new ReservationBookingException(
                    errorCode: 'TRY_AGAIN',
                    message: 'High booking traffic on this reservation right now. Please try again.',
                    statusCode: 409,
                );
            }

            throw $e;
        }
    }

    private function toManilaImmutable(?CarbonInterface $value = null): CarbonImmutable
    {
        if ($value === null) {
            return CarbonImmutable::now(self::TIMEZONE);
        }

        return CarbonImmutable::instance($value)->setTimezone(self::TIMEZONE);
    }
}

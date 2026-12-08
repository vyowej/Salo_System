<?php

namespace App\Features\Admin\Services;

use App\Features\Notifications\Services\NotificationService;
use App\Features\Orders\Support\OrderPaymentSnapshotLoader;
use App\Features\Orders\Support\OrderTimestampFormatter;
use App\Features\Payments\Services\RefundService;
use App\Features\Riders\Exceptions\BatchAssociationChangedException;
use App\Features\Riders\Services\VerificationCodeService;
use App\Models\User;
use App\Support\AuditLogService;
use App\Support\SqlLike;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class AdminOrderService
{
    private const CANCELLABLE_STATUSES = [
        'pending',
        'accepted',
        'preparing',
        'ready',
        'out_for_delivery',
        'arrived',
        'customer_reached',
    ];

    public function __construct(
        private readonly RefundService $refundService,
        private readonly AuditLogService $auditLogService,
        private readonly NotificationService $notificationService,
        private readonly ?VerificationCodeService $verificationCodeService = null,
    ) {}
    public const ORDER_STATUSES = [
        'pending',
        'accepted',
        'preparing',
        'ready',
        'out_for_delivery',
        'arrived',
        'customer_reached',
        'delivered',
        'completed',
        'cancelled',
        'failed',
        'rejected',
    ];

    public const ORDER_TYPES = [
        'delivery',
        'pickup',
        'dine_in',
    ];

    public const PAYMENT_STATUSES = [
        'pending',
        'requires_customer_action',
        'processing',
        'authorized',
        'partially_captured',
        'paid',
        'declined',
        'failed',
        'expired',
        'voided',
        'cancelled',
        'partially_refunded',
        'refunded',
        'disputed',
        'reversed',
    ];

    /**
     * Return paginated platform-wide orders with search, filters, and aggregated item counts.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function listOrders(array $filters): array
    {
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 15)));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $paymentStatus = trim((string) ($filters['payment_status'] ?? ''));
        $direction = strtolower((string) ($filters['direction'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $hasPaymentStatusFilter = $paymentStatus !== '' && $paymentStatus !== 'all';

        $baseQuery = $this->buildOrdersBaseQuery($filters, $paymentStatus, $hasPaymentStatusFilter);
        $total = (int) (clone $baseQuery)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));

        $rows = $baseQuery
            ->leftJoin('deliveries as d', 'd.order_id', '=', 'o.order_id')
            ->select($this->selectOrderColumns($hasPaymentStatusFilter))
            ->orderBy('o.placed_at', $direction)
            ->orderBy('o.order_id', $direction)
            ->forPage($page, $perPage)
            ->get();

        $orderIds = $rows->pluck('order_id')->map(static fn ($id): int => (int) $id)->all();
        $latestPaymentsByOrder = (! $hasPaymentStatusFilter && $orderIds !== [])
            ? OrderPaymentSnapshotLoader::loadByOrderIds($orderIds)->all()
            : [];
        $itemCounts = $this->loadOrderItemCounts($orderIds);

        $items = $rows->map(function (object $row) use ($itemCounts, $hasPaymentStatusFilter, $latestPaymentsByOrder): array {
            $orderId = (int) $row->order_id;

            return $this->formatAdminOrderRow(
                $row,
                $itemCounts->get($orderId),
                $latestPaymentsByOrder[$orderId] ?? null,
                $hasPaymentStatusFilter,
            );
        })->all();

        return [
            'items' => $items,
            'meta' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $total,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function buildOrdersBaseQuery(array $filters, string $paymentStatus, bool $hasPaymentStatusFilter): Builder
    {
        $baseQuery = DB::table('orders as o')
            ->whereNull('o.reservation_id');

        if ($hasPaymentStatusFilter) {
            $latestPaymentSub = DB::table('payment_allocations as pa')
                ->join('payments as p', 'p.payment_id', '=', 'pa.payment_id')
                ->where('pa.allocation_type', 'order_payment')
                ->selectRaw('pa.order_id, MAX(p.payment_id) as latest_payment_id')
                ->groupBy('pa.order_id');

            $baseQuery
                ->leftJoinSub($latestPaymentSub, 'lp', fn ($join) => $join->on('lp.order_id', '=', 'o.order_id'))
                ->leftJoin('payments as p', 'p.payment_id', '=', 'lp.latest_payment_id')
                ->whereRaw("COALESCE(p.payment_status, 'pending') = ?", [$paymentStatus]);
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%'.SqlLike::escape($search).'%';
            $baseQuery->where(function ($q) use ($like): void {
                $q->where('o.order_reference', 'like', $like)
                    ->orWhere('o.customer_name', 'like', $like)
                    ->orWhere('o.restaurant_name', 'like', $like);
            });
        }

        $orderStatus = trim((string) ($filters['order_status'] ?? ''));
        if ($orderStatus !== '' && $orderStatus !== 'all') {
            $baseQuery->where('o.order_status', $orderStatus);
        }

        $orderType = trim((string) ($filters['order_type'] ?? ''));
        if ($orderType !== '' && $orderType !== 'all') {
            $baseQuery->where('o.order_type', $orderType);
        }

        $this->applyDateRangeFilters(
            $baseQuery,
            trim((string) ($filters['date_from'] ?? '')),
            trim((string) ($filters['date_to'] ?? '')),
        );

        return $baseQuery;
    }

    private function applyDateRangeFilters(Builder $query, string $dateFrom, string $dateTo): void
    {
        if ($dateFrom !== '') {
            $fromDateOnly = substr($dateFrom, 0, 10);
            $query->where('o.placed_at', '>=', "{$fromDateOnly} 00:00:00");
        }

        if ($dateTo !== '') {
            $toDateOnly = substr($dateTo, 0, 10);
            $nextDayStart = CarbonImmutable::createFromFormat('Y-m-d', $toDateOnly, 'Asia/Manila')
                ->addDay()
                ->format('Y-m-d 00:00:00');
            $query->where('o.placed_at', '<', $nextDayStart);
        }
    }

    /**
     * @return list<string>
     */
    private function selectOrderColumns(bool $hasPaymentStatusFilter): array
    {
        $columns = [
            'o.order_id', 'o.checkout_id', 'o.order_reference', 'o.customer_id',
            'o.customer_name', 'o.restaurant_id', 'o.restaurant_name', 'o.order_type',
            'o.order_status', 'o.subtotal_amount', 'o.delivery_fee', 'o.total_amount',
            'o.placed_at', 'o.accepted_at', 'o.completed_at', 'o.cancelled_at',
            'o.rejected_at', 'd.delivery_status',
        ];

        if ($hasPaymentStatusFilter) {
            $columns[] = 'p.payment_method';
            $columns[] = 'p.payment_status';
            $columns[] = 'p.paid_at';
        }

        return $columns;
    }

    /**
     * @param  array<int, int>  $orderIds
     */
    private function loadOrderItemCounts(array $orderIds): Collection
    {
        if ($orderIds === []) {
            return collect();
        }

        return DB::table('order_items')
            ->whereIn('order_id', $orderIds)
            ->selectRaw('order_id, COUNT(*) as line_count, SUM(quantity) as total_qty')
            ->groupBy('order_id')
            ->get()
            ->keyBy('order_id');
    }

    /**
     * @return array<string, mixed>
     */
    private function formatAdminOrderRow(
        object $row,
        ?object $counts,
        ?object $latestPayment,
        bool $hasPaymentStatusFilter,
    ): array {
        $pMethod = $hasPaymentStatusFilter ? $row->payment_method : ($latestPayment->payment_method ?? null);
        $pStatus = $hasPaymentStatusFilter ? $row->payment_status : ($latestPayment->payment_status ?? null);
        $pPaidAt = $hasPaymentStatusFilter ? $row->paid_at : ($latestPayment->paid_at ?? null);

        return [
            'order_id' => (int) $row->order_id,
            'checkout_id' => (int) $row->checkout_id,
            'order_reference' => $row->order_reference,
            'customer_id' => (int) $row->customer_id,
            'customer_name' => $row->customer_name,
            'restaurant_id' => (int) $row->restaurant_id,
            'restaurant_name' => $row->restaurant_name,
            'order_type' => $row->order_type,
            'order_status' => $row->order_status,
            'payment_method' => $pMethod === 'cash' ? 'cod' : ($pMethod ?? 'cod'),
            'payment_status' => $pStatus ?? 'pending',
            'subtotal_amount' => (float) $row->subtotal_amount,
            'delivery_fee' => (float) $row->delivery_fee,
            'total_amount' => (float) $row->total_amount,
            'items_count' => (int) ($counts->line_count ?? 0),
            'total_quantity' => (int) ($counts->total_qty ?? 0),
            'delivery_status' => $row->delivery_status,
            'placed_at' => OrderTimestampFormatter::toManilaIso($row->placed_at),
            'paid_at' => OrderTimestampFormatter::toManilaIso($pPaidAt),
        ];
    }

    /**
     * Return safe admin detail for a single order (line items, add-ons, payment/refund summary, delivery).
     *
     * @return array<string, mixed>
     */
    public function getOrderDetail(int $orderId): array
    {
        $row = DB::table('orders as o')
            ->join('users as u', 'u.user_id', '=', 'o.customer_id')
            ->join('restaurants as r', 'r.restaurant_id', '=', 'o.restaurant_id')
            ->leftJoin('deliveries as d', 'd.order_id', '=', 'o.order_id')
            ->leftJoin('riders as ri', 'ri.rider_id', '=', 'd.rider_id')
            ->leftJoin('users as riu', 'riu.user_id', '=', 'ri.user_id')
            ->where('o.order_id', $orderId)
            ->whereNull('o.reservation_id')
            ->first([
                'o.order_id',
                'o.checkout_id',
                'o.order_reference',
                'o.customer_id',
                'o.restaurant_id',
                'o.order_type',
                'o.order_status',
                'o.subtotal_amount',
                'o.delivery_fee',
                'o.total_amount',
                'o.placed_at',
                'o.accepted_at',
                'o.ready_at',
                'd.delivered_at',
                'o.completed_at',
                'o.cancelled_at',
                'o.cancelled_by',
                'o.cancellation_reason',
                'o.rejection_reason',
                'o.rejected_at',
                DB::raw("TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) as customer_name"),
                'r.restaurant_name',
                'd.delivery_id',
                'd.delivery_status',
                'd.rider_id',
                DB::raw("TRIM(CONCAT(COALESCE(riu.first_name, ''), ' ', COALESCE(riu.last_name, ''))) as rider_name"),
            ]);

        if (! $row) {
            throw new NotFoundHttpException('Order not found.');
        }

        $rawItems = DB::table('order_items')
            ->where('order_id', $orderId)
            ->orderBy('order_item_id')
            ->get([
                'order_item_id',
                'menu_item_id',
                'item_name',
                'unit_price',
                'quantity',
                'line_total',
            ]);

        $orderItemIds = $rawItems->pluck('order_item_id')->map(static fn ($id): int => (int) $id)->all();
        $addOnsByOrderItem = $orderItemIds === []
            ? collect()
            : DB::table('order_item_add_ons')
                ->whereIn('order_item_id', $orderItemIds)
                ->orderBy('order_item_add_on_id')
                ->get([
                    'order_item_add_on_id',
                    'order_item_id',
                    'add_on_option_id',
                    'group_name',
                    'option_name',
                    'additional_price',
                ])
                ->groupBy('order_item_id');

        $items = $rawItems->map(static fn (object $item): array => [
            'order_item_id' => (int) $item->order_item_id,
            'menu_item_id' => $item->menu_item_id !== null ? (int) $item->menu_item_id : null,
            'item_name' => $item->item_name,
            'unit_price' => (float) $item->unit_price,
            'quantity' => (int) $item->quantity,
            'line_total' => (float) $item->line_total,
            'add_ons' => $addOnsByOrderItem->get($item->order_item_id, collect())->map(static fn (object $ao): array => [
                'group_name' => $ao->group_name,
                'option_name' => $ao->option_name,
                'additional_price' => (float) $ao->additional_price,
            ])->values()->all(),
        ])->values()->all();

        $payments = DB::table('payment_allocations as pa')
            ->join('payments as p', 'p.payment_id', '=', 'pa.payment_id')
            ->where('pa.order_id', $orderId)
            ->orderBy('p.payment_id')
            ->get([
                'p.payment_id',
                'p.payment_reference',
                'p.payment_type',
                'p.payment_method',
                'p.payment_channel',
                'p.payment_status',
                'pa.allocation_type',
                'pa.amount',
                'p.paid_at',
                'p.updated_at',
                'p.created_at',
            ]);

        $latestPayment = OrderPaymentSnapshotLoader::loadByOrderIds([$orderId])->get($orderId);
        $pMethod = $latestPayment->payment_method ?? 'cash';

        return [
            'order_id' => (int) $row->order_id,
            'checkout_id' => (int) $row->checkout_id,
            'order_reference' => $row->order_reference,
            'order_type' => $row->order_type,
            'order_status' => $row->order_status,
            'can_admin_cancel' => in_array((string) $row->order_status, self::CANCELLABLE_STATUSES, true),
            'customer' => [
                'user_id' => (int) $row->customer_id,
                'name' => $row->customer_name,
            ],
            'restaurant' => [
                'restaurant_id' => (int) $row->restaurant_id,
                'restaurant_name' => $row->restaurant_name,
            ],
            'delivery' => $row->delivery_id !== null ? [
                'delivery_id' => (int) $row->delivery_id,
                'delivery_status' => $row->delivery_status,
                'rider_id' => $row->rider_id !== null ? (int) $row->rider_id : null,
                'rider_name' => $row->rider_name !== '' ? $row->rider_name : null,
                'has_proof_photo' => ! empty($row->proof_photo),
                'proof_captured_at' => OrderTimestampFormatter::toManilaIso($row->proof_captured_at ?? null),
            ] : null,
            'payment_method' => $pMethod === 'cash' ? 'cod' : $pMethod,
            'payment_status' => $latestPayment->payment_status ?? 'pending',
            'subtotal_amount' => (float) $row->subtotal_amount,
            'delivery_fee' => (float) $row->delivery_fee,
            'total_amount' => (float) $row->total_amount,
            'items' => $items,
            'payments' => $payments->map(static fn (object $p): array => [
                'payment_id' => (int) $p->payment_id,
                'payment_reference' => $p->payment_reference,
                'payment_type' => $p->payment_type,
                'payment_method' => $p->payment_method === 'cash' ? 'cod' : $p->payment_method,
                'payment_channel' => $p->payment_channel,
                'payment_status' => $p->payment_status,
                'allocation_type' => $p->allocation_type,
                'amount' => (float) $p->amount,
                'paid_at' => OrderTimestampFormatter::toManilaIso($p->paid_at),
                'refunded_at' => $p->payment_status === 'refunded' ? OrderTimestampFormatter::toManilaIso($p->updated_at) : null,
                'refund_reason' => null,
                'created_at' => OrderTimestampFormatter::toManilaIso($p->created_at),
            ])->values()->all(),
            'placed_at' => OrderTimestampFormatter::toManilaIso($row->placed_at),
            'accepted_at' => OrderTimestampFormatter::toManilaIso($row->accepted_at),
            'ready_at' => OrderTimestampFormatter::toManilaIso($row->ready_at ?? null),
            'pickup_code' => ($row->order_type === 'delivery' && in_array((string) $row->order_status, ['accepted', 'preparing', 'ready'], true))
                ? ($this->verificationCodeService ?? app(VerificationCodeService::class))->derivePickupCode((int) $row->order_id)
                : null,
            'delivered_at' => OrderTimestampFormatter::toManilaIso($row->delivered_at),
            'completed_at' => OrderTimestampFormatter::toManilaIso($row->completed_at),
            'cancelled_at' => OrderTimestampFormatter::toManilaIso($row->cancelled_at),
            'cancelled_by' => $row->cancelled_by,
            'cancellation_reason' => $row->cancellation_reason,
            'cancel_reason' => $row->cancellation_reason,
            'rejection_reason' => $row->rejection_reason,
            'rejected_at' => OrderTimestampFormatter::toManilaIso($row->rejected_at),
            'connect' => $this->loadConnectDetailsForAdmin($orderId, (int) $row->customer_id, $row),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function loadConnectDetailsForAdmin(int $orderId, int $customerId, object $orderRow): array
    {
        $customer = DB::table('users')
            ->where('user_id', $customerId)
            ->first(['ordering_suspended_until', 'suspension_reason']);

        $callLogs = Schema::hasTable('call_logs')
            ? DB::table('call_logs')
                ->where('order_id', $orderId)
                ->orderBy('attempt_no')
                ->get()
                ->map(static fn (object $c): array => [
                    'id' => (int) $c->id,
                    'attempt_no' => (int) $c->attempt_no,
                    'status' => $c->status,
                    'counted_as_strike' => (bool) $c->counted_as_strike,
                    'customer_was_offline' => $c->customer_was_offline === null ? null : (bool) $c->customer_was_offline,
                    'created_at' => OrderTimestampFormatter::toManilaIso($c->created_at),
                    'expires_at' => OrderTimestampFormatter::toManilaIso($c->expires_at),
                    'responded_at' => OrderTimestampFormatter::toManilaIso($c->responded_at),
                ])
                ->all()
            : [];

        $waitingRequests = Schema::hasTable('waiting_requests')
            ? DB::table('waiting_requests')
                ->where('order_id', $orderId)
                ->orderBy('request_no')
                ->get()
                ->map(static fn (object $w): array => [
                    'id' => (int) $w->id,
                    'request_no' => (int) $w->request_no,
                    'status' => $w->status,
                    'requested_minutes' => (int) $w->requested_minutes,
                    'requested_at' => OrderTimestampFormatter::toManilaIso($w->requested_at),
                    'expires_at' => OrderTimestampFormatter::toManilaIso($w->expires_at),
                    'responded_at' => OrderTimestampFormatter::toManilaIso($w->responded_at),
                    'wait_ends_at' => OrderTimestampFormatter::toManilaIso($w->wait_ends_at),
                ])
                ->all()
            : [];

        $messages = [];
        if (Schema::hasTable('conversations') && Schema::hasTable('messages')) {
            $convId = DB::table('conversations')->where('order_id', $orderId)->value('id');
            if ($convId) {
                $messages = DB::table('messages as m')
                    ->leftJoin('users as u', 'u.user_id', '=', 'm.sender_id')
                    ->where('m.conversation_id', $convId)
                    ->orderBy('m.created_at')
                    ->orderBy('m.id')
                    ->get(['m.id', 'm.sender_id', 'm.message', 'm.created_at', 'm.read_at', 'u.first_name'])
                    ->map(static fn (object $m): array => [
                        'id' => (int) $m->id,
                        'sender_id' => (int) $m->sender_id,
                        'sender_role' => (int) $m->sender_id === $customerId ? 'customer' : 'rider',
                        'sender_name' => $m->first_name,
                        'message' => $m->message,
                        'created_at' => OrderTimestampFormatter::toManilaIso($m->created_at),
                        'read_at' => OrderTimestampFormatter::toManilaIso($m->read_at),
                    ])
                    ->all();
            }
        }

        $incidents = Schema::hasTable('customer_incidents')
            ? DB::table('customer_incidents')
                ->where('order_id', $orderId)
                ->orderByDesc('id')
                ->get()
                ->map(static fn (object $inc): array => [
                    'id' => (int) $inc->id,
                    'type' => $inc->type,
                    'details' => $inc->details ? json_decode((string) $inc->details, true) : null,
                    'created_at' => OrderTimestampFormatter::toManilaIso($inc->created_at),
                ])
                ->all()
            : [];

        $isSuspended = $customer && $customer->ordering_suspended_until !== null
            && CarbonImmutable::parse((string) $customer->ordering_suspended_until)->gt(CarbonImmutable::now());

        return [
            'arrived_at' => OrderTimestampFormatter::toManilaIso($orderRow->arrived_at ?? null),
            'call_attempts' => (int) ($orderRow->call_attempts ?? 0),
            'last_call_resolved_at' => OrderTimestampFormatter::toManilaIso($orderRow->last_call_resolved_at ?? null),
            'cancel_reason' => $orderRow->cancellation_reason,
            'call_logs' => $callLogs,
            'waiting_requests' => $waitingRequests,
            'messages' => $messages,
            'customer_incidents' => $incidents,
            'customer_ordering_suspended' => $isSuspended,
            'ordering_suspended_until' => $isSuspended ? OrderTimestampFormatter::toManilaIso($customer->ordering_suspended_until) : null,
            'suspension_reason' => $isSuspended ? $customer->suspension_reason : null,
        ];
    }

    /**
     * Admin force-cancel an active order (idempotent, triggers RefundService for paid online orders).
     *
     * @return array<string, mixed>
     */
    public function cancelOrder(
        int $orderId,
        string $reason,
        ?string $idempotencyKey,
        User $admin,
        Request $request,
    ): array {
        $cleanReason = mb_substr(trim($reason), 0, 255);
        $cleanIdem = $idempotencyKey !== null && trim($idempotencyKey) !== ''
            ? trim($idempotencyKey)
            : null;

        $candidateBatchId = DB::table('deliveries')
            ->where('order_id', $orderId)
            ->whereNotIn('delivery_status', ['delivered', 'failed', 'cancelled'])
            ->orderByDesc('delivery_id')
            ->value('batch_id');
        $candidateBatchId = $candidateBatchId !== null ? (int) $candidateBatchId : null;

        $outcome = null;
        $maxAttempts = 3;
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                $outcome = DB::transaction(function () use ($orderId, $cleanReason, $cleanIdem, $admin, $request, $candidateBatchId): array {
                    if ($candidateBatchId !== null) {
                        DB::table('delivery_batches')
                            ->where('batch_id', $candidateBatchId)
                            ->lockForUpdate()
                            ->first();
                    }

                    $order = DB::table('orders')
                        ->where('order_id', $orderId)
                        ->whereNull('reservation_id')
                        ->lockForUpdate()
                        ->first();
                    if (! $order) {
                        throw new NotFoundHttpException('Order not found.');
                    }

                    $delivery = DB::table('deliveries')
                        ->where('order_id', $orderId)
                        ->whereNotIn('delivery_status', ['delivered', 'failed', 'cancelled'])
                        ->orderByDesc('delivery_id')
                        ->lockForUpdate()
                        ->first();

                    $actualBatchId = ($delivery && $delivery->batch_id !== null) ? (int) $delivery->batch_id : null;
                    if ($actualBatchId !== $candidateBatchId) {
                        throw new BatchAssociationChangedException($actualBatchId);
                    }
                    $assignedRiderId = ($delivery && $delivery->rider_id !== null) ? (int) $delivery->rider_id : null;

                    $currentStatus = (string) $order->order_status;
                    if ($currentStatus === 'cancelled' && (string) ($order->cancelled_by ?? '') === 'admin' && $cleanIdem !== null) {
                        $existingLog = DB::table('audit_logs')
                            ->where('entity_type', 'orders')
                            ->where('entity_id', (string) $orderId)
                            ->where('action', 'order_cancelled_by_admin')
                            ->orderByDesc('log_id')
                            ->first(['new_values']);

                        $newVals = $existingLog && is_string($existingLog->new_values)
                            ? json_decode($existingLog->new_values, true)
                            : [];
                        if (($newVals['idempotency_key'] ?? null) === $cleanIdem) {
                            return ['already_cancelled' => true, 'refund' => null, 'order' => $order];
                        }
                    }

                    if (! in_array($currentStatus, self::CANCELLABLE_STATUSES, true)) {
                        $hint = $currentStatus === 'delivered'
                            ? ' Delivered orders must be resolved through Disputes rather than cancellation.'
                            : '';
                        throw new ConflictHttpException("Order cannot be cancelled from status '{$currentStatus}'.{$hint}");
                    }

                    $now = now();
                    DB::table('orders')
                        ->where('order_id', $orderId)
                        ->update([
                            'order_status' => 'cancelled',
                            'cancelled_at' => $now,
                            'cancelled_by' => 'admin',
                            'cancellation_reason' => $cleanReason,
                            'updated_at' => $now,
                        ]);

                    if ($delivery) {
                        DB::table('deliveries')
                            ->where('delivery_id', $delivery->delivery_id)
                            ->update([
                                'delivery_status' => 'cancelled',
                                'updated_at' => $now,
                            ]);
                    }

                    if ($actualBatchId !== null) {
                        app(\App\Features\Riders\Services\RouteExecutionService::class)
                            ->reconcileBatchAfterOrderCancellation($actualBatchId, $orderId);
                    }

                    if ($assignedRiderId !== null) {
                        $riderUserId = DB::table('riders')->where('rider_id', $assignedRiderId)->value('user_id');
                        if ($riderUserId !== null) {
                            $hasRemainingActive = $actualBatchId !== null
                                && DB::table('deliveries')
                                    ->where('batch_id', $actualBatchId)
                                    ->whereIn('delivery_status', ['accepted', 'picked_up'])
                                    ->exists();

                            $this->notificationService->notifyUser(
                                userId: (int) $riderUserId,
                                workspace: 'rider',
                                type: 'order_cancelled',
                                title: $hasRemainingActive
                                    ? "Order {$order->order_reference} removed from route"
                                    : "Order {$order->order_reference} cancelled",
                                body: $hasRemainingActive
                                    ? "Order {$order->order_reference} was cancelled by admin. Do not deliver this order — continue to your remaining stops."
                                    : "Order {$order->order_reference} was cancelled by admin. Do not deliver this order. Your current route is now closed.",
                                relatedEntityType: 'order',
                                relatedEntityId: $orderId,
                            );
                        }
                    }

                    // Cancel unpaid pending payments for this sub-order (if not shared or single-order)
                    $refund = $this->refundService->refundOrderIfPaid(
                        orderId: $orderId,
                        actorUserId: (int) $admin->user_id,
                        reason: "Admin force-cancel: {$cleanReason}",
                        request: $request,
                    );

                    $this->auditLogService->record(
                        actorUserId: (int) $admin->user_id,
                        action: 'order_cancelled_by_admin',
                        entityType: 'orders',
                        entityId: (string) $orderId,
                        oldValues: ['order_status' => $currentStatus],
                        newValues: [
                            'order_status' => 'cancelled',
                            'cancelled_by' => 'admin',
                            'cancellation_reason' => $cleanReason,
                            'idempotency_key' => $cleanIdem,
                            'refund_id' => $refund['refund_id'] ?? null,
                        ],
                        reason: $cleanReason,
                        request: $request,
                    );

                    return ['already_cancelled' => false, 'refund' => $refund, 'order' => $order];
                });
                break;
            } catch (BatchAssociationChangedException $e) {
                $candidateBatchId = $e->actualBatchId;
                if ($attempt === $maxAttempts) {
                    throw new ConflictHttpException('Order delivery state is currently updating. Please retry cancellation.');
                }
            }
        }

        if (! $outcome['already_cancelled']) {
            $order = $outcome['order'];
            $refundNote = $outcome['refund'] ? ' A refund has been initiated for the online payment.' : '';

            $this->notificationService->notifyUser(
                userId: (int) $order->customer_id,
                workspace: 'customer',
                type: 'order_cancelled',
                title: "Order {$order->order_reference} cancelled by admin",
                body: "Reason: {$cleanReason}.{$refundNote}",
                relatedEntityType: 'order',
                relatedEntityId: $orderId,
            );

            $handlerIds = $this->notificationService->resolveRestaurantOrderHandlerUserIds((int) $order->restaurant_id);
            if ($handlerIds !== []) {
                $this->notificationService->notifyUsers(
                    userIds: $handlerIds,
                    workspace: 'restaurant',
                    type: 'order_cancelled',
                    title: "Order {$order->order_reference} cancelled by admin",
                    body: "Reason: {$cleanReason}.",
                    relatedEntityType: 'order',
                    relatedEntityId: $orderId,
                );
            }
        }

        return [
            'order' => $this->getOrderDetail($orderId),
            'already_cancelled' => $outcome['already_cancelled'],
            'refund' => $outcome['refund'],
        ];
    }
}

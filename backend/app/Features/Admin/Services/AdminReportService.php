<?php

namespace App\Features\Admin\Services;

use App\Models\User;
use App\Support\AuditLogService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminReportService
{
    private const TIMEZONE = 'Asia/Manila';
    private const MAX_RANGE_DAYS = 90;

    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{from: string, to: string, start: string, end_exclusive: string}
     */
    public function resolveDateRange(array $filters): array
    {
        $now = CarbonImmutable::now(self::TIMEZONE);
        $fromRaw = trim((string) ($filters['from'] ?? ''));
        $toRaw = trim((string) ($filters['to'] ?? ''));

        if ($fromRaw === '' && $toRaw === '') {
            $from = $now->subDays(29);
            $to = $now;
        } elseif ($fromRaw !== '' && $toRaw === '') {
            $from = CarbonImmutable::createFromFormat('Y-m-d', $fromRaw, self::TIMEZONE);
            $to = $from->addDays(29);
        } elseif ($fromRaw === '' && $toRaw !== '') {
            $to = CarbonImmutable::createFromFormat('Y-m-d', $toRaw, self::TIMEZONE);
            $from = $to->subDays(29);
        } else {
            $from = CarbonImmutable::createFromFormat('Y-m-d', $fromRaw, self::TIMEZONE);
            $to = CarbonImmutable::createFromFormat('Y-m-d', $toRaw, self::TIMEZONE);
        }

        if (! $from || ! $to) {
            throw ValidationException::withMessages([
                'from' => ['Dates must be valid YYYY-MM-DD values.'],
            ]);
        }

        if ($from->greaterThan($to)) {
            throw ValidationException::withMessages([
                'to' => ['End date must be on or after start date.'],
            ]);
        }

        if ($from->diffInDays($to) > self::MAX_RANGE_DAYS) {
            throw ValidationException::withMessages([
                'to' => ['Date range cannot exceed '.self::MAX_RANGE_DAYS.' days.'],
            ]);
        }

        return [
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'start' => $from->format('Y-m-d 00:00:00'),
            'end_exclusive' => $to->addDay()->format('Y-m-d 00:00:00'),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getSummary(array $filters): array
    {
        $range = $this->resolveDateRange($filters);

        $orders = DB::table('orders')
            ->where('placed_at', '>=', $range['start'])
            ->where('placed_at', '<', $range['end_exclusive'])
            ->get([
                'order_id',
                'restaurant_id',
                'order_status',
                'subtotal_amount',
                'delivery_fee',
                'priority_fee',
                'platform_discount_amount',
                'restaurant_discount_amount',
                'commission_amount',
                'restaurant_payable',
                'total_amount',
            ]);

        $totalOrders = $orders->count();
        $completedOrders = 0;
        $cancelledOrders = 0;
        $gmvCents = 0;
        $completedGmvCents = 0;
        $deliveryFeeCents = 0;
        $priorityFeeCents = 0;
        $commissionCents = 0;
        $restaurantPayableCents = 0;
        $platformDiscountCents = 0;
        $restaurantDiscountCents = 0;
        $byRestaurant = [];

        foreach ($orders as $o) {
            $st = (string) $o->order_status;
            $subCents = Money::toCents((string) $o->subtotal_amount);
            $feeCents = Money::toCents((string) $o->delivery_fee);
            $prioCents = Money::toCents((string) ($o->priority_fee ?? '0.00'));
            $totCents = Money::toCents((string) $o->total_amount);
            $commCents = Money::toCents((string) ($o->commission_amount ?? '0.00'));
            $payableCents = Money::toCents((string) ($o->restaurant_payable ?? '0.00'));
            $platDiscCents = Money::toCents((string) ($o->platform_discount_amount ?? '0.00'));
            $restDiscCents = Money::toCents((string) ($o->restaurant_discount_amount ?? '0.00'));

            $gmvCents += $totCents;
            $deliveryFeeCents += $feeCents;
            $priorityFeeCents += $prioCents;
            $isCancelled = in_array($st, ['cancelled', 'rejected', 'failed'], true);

            if (! $isCancelled) {
                $platformDiscountCents += $platDiscCents;
                $restaurantDiscountCents += $restDiscCents;
            }

            if (in_array($st, ['delivered', 'completed'], true)) {
                $completedOrders++;
                $completedGmvCents += $totCents;
                $commissionCents += $commCents;
                $restaurantPayableCents += $payableCents;
            } elseif ($isCancelled) {
                $cancelledOrders++;
            }

            $rid = (int) $o->restaurant_id;
            if (! isset($byRestaurant[$rid])) {
                $byRestaurant[$rid] = [
                    'orders' => 0,
                    'completed_orders' => 0,
                    'gmv_cents' => 0,
                    'subtotal_cents' => 0,
                    'commission_cents' => 0,
                    'payable_cents' => 0,
                ];
            }
            $byRestaurant[$rid]['orders']++;
            $byRestaurant[$rid]['gmv_cents'] += $totCents;
            $byRestaurant[$rid]['subtotal_cents'] += $subCents;
            if (in_array($st, ['delivered', 'completed'], true)) {
                $byRestaurant[$rid]['completed_orders']++;
                $byRestaurant[$rid]['commission_cents'] += $commCents;
                $byRestaurant[$rid]['payable_cents'] += $payableCents;
            }
        }

        $restaurantNames = $byRestaurant === []
            ? collect()
            : DB::table('restaurants')
                ->whereIn('restaurant_id', array_keys($byRestaurant))
                ->pluck('restaurant_name', 'restaurant_id');

        uasort($byRestaurant, static fn (array $a, array $b): int => $b['gmv_cents'] <=> $a['gmv_cents']);
        $topRestaurants = [];
        foreach (array_slice($byRestaurant, 0, 10, true) as $rid => $agg) {
            $topRestaurants[] = [
                'restaurant_id' => $rid,
                'restaurant_name' => (string) ($restaurantNames->get($rid) ?? "Restaurant #{$rid}"),
                'orders_count' => $agg['orders'],
                'completed_orders' => $agg['completed_orders'],
                'gmv' => Money::fromCents($agg['gmv_cents']),
                'commission' => Money::fromCents($agg['commission_cents']),
                'restaurant_payable' => Money::fromCents($agg['payable_cents']),
            ];
        }

        $deliveries = DB::table('deliveries as d')
            ->leftJoin('riders as r', 'r.rider_id', '=', 'd.rider_id')
            ->leftJoin('users as u', 'u.user_id', '=', 'r.user_id')
            ->where('d.created_at', '>=', $range['start'])
            ->where('d.created_at', '<', $range['end_exclusive'])
            ->get([
                'd.rider_id',
                'd.delivery_status',
                'd.rider_compensation',
                'd.cod_amount_collected',
                'd.cod_remitted_at',
                DB::raw("TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) as rider_name"),
            ]);

        $riderPayoutsCents = 0;
        $codCollectedCents = 0;
        $codRemittedCents = 0;
        $deliveredCount = 0;
        $byRider = [];

        foreach ($deliveries as $del) {
            $compCents = Money::toCents((string) ($del->rider_compensation ?? '0.00'));
            $codCents = Money::toCents((string) ($del->cod_amount_collected ?? '0.00'));
            $codCollectedCents += $codCents;
            if ($del->cod_remitted_at !== null) {
                $codRemittedCents += $codCents;
            }
            if ((string) $del->delivery_status === 'delivered') {
                $deliveredCount++;
                $riderPayoutsCents += $compCents;
            }
            $riderId = (int) ($del->rider_id ?? 0);
            if ($riderId > 0) {
                if (! isset($byRider[$riderId])) {
                    $byRider[$riderId] = [
                        'rider_id' => $riderId,
                        'rider_name' => trim((string) $del->rider_name) !== '' ? trim((string) $del->rider_name) : "Rider #{$riderId}",
                        'deliveries_count' => 0,
                        'compensation_cents' => 0,
                        'cod_collected_cents' => 0,
                    ];
                }
                if ((string) $del->delivery_status === 'delivered') {
                    $byRider[$riderId]['deliveries_count']++;
                    $byRider[$riderId]['compensation_cents'] += $compCents;
                }
                $byRider[$riderId]['cod_collected_cents'] += $codCents;
            }
        }

        uasort($byRider, static fn (array $a, array $b): int => $b['compensation_cents'] <=> $a['compensation_cents']);
        $topRiders = array_map(static fn (array $r): array => [
            'rider_id' => $r['rider_id'],
            'rider_name' => $r['rider_name'],
            'deliveries_count' => $r['deliveries_count'],
            'compensation' => Money::fromCents($r['compensation_cents']),
            'cod_collected' => Money::fromCents($r['cod_collected_cents']),
        ], array_slice(array_values($byRider), 0, 10));

        $reservations = DB::table('reservations')
            ->where('reservation_start', '>=', $range['start'])
            ->where('reservation_start', '<', $range['end_exclusive'])
            ->get([
                'reservation_status',
                'deposit_status',
                'deposit_amount',
                'service_fee',
                'booking_fee_amount',
                'overtime_fee',
                'cancellation_fee',
            ]);

        $resTotal = $reservations->count();
        $resCompleted = 0;
        $depositPaidCents = 0;
        $depositRefundedCents = 0;
        $reservationServiceFeesCents = 0;

        foreach ($reservations as $r) {
            if ((string) $r->reservation_status === 'completed') {
                $resCompleted++;
            }
            if ((string) $r->deposit_status === 'paid') {
                $depositPaidCents += Money::toCents((string) ($r->deposit_amount ?? '0.00'));
            } elseif ((string) $r->deposit_status === 'refunded') {
                $depositRefundedCents += Money::toCents((string) ($r->deposit_amount ?? '0.00'));
            }
            $reservationServiceFeesCents += Money::toCents((string) ($r->service_fee ?? '0.00'))
                + Money::toCents((string) ($r->booking_fee_amount ?? '0.00'))
                + Money::toCents((string) ($r->overtime_fee ?? '0.00'))
                + Money::toCents((string) ($r->cancellation_fee ?? '0.00'));
        }

        $refunds = DB::table('payments')
            ->where('payment_type', 'refund')
            ->where('created_at', '>=', $range['start'])
            ->where('created_at', '<', $range['end_exclusive'])
            ->get(['payment_status', 'refund_status', 'amount']);

        $refundsTotalCents = 0;
        $refundsConfirmedCents = 0;
        foreach ($refunds as $rf) {
            $amt = Money::toCents((string) $rf->amount);
            $refundsTotalCents += $amt;
            if ((string) $rf->payment_status === 'refunded' || (string) ($rf->refund_status ?? '') === 'successful') {
                $refundsConfirmedCents += $amt;
            }
        }

        $totalDeliveryFeesCents = $deliveryFeeCents + $priorityFeeCents;
        $netPlatformRevenueCents = $commissionCents
            + $reservationServiceFeesCents
            + ($totalDeliveryFeesCents - $riderPayoutsCents)
            - $platformDiscountCents
            - $refundsConfirmedCents;

        return [
            'range' => ['from' => $range['from'], 'to' => $range['to']],
            'orders' => [
                'total' => $totalOrders,
                'completed' => $completedOrders,
                'cancelled_or_failed' => $cancelledOrders,
                'gmv' => Money::fromCents($gmvCents),
                'completed_gmv' => Money::fromCents($completedGmvCents),
                'delivery_fees' => Money::fromCents($deliveryFeeCents),
                'priority_fees' => Money::fromCents($priorityFeeCents),
                'commissions' => Money::fromCents($commissionCents),
                'restaurant_payables' => Money::fromCents($restaurantPayableCents),
            ],
            'reservations' => [
                'total' => $resTotal,
                'completed' => $resCompleted,
                'deposits_held' => Money::fromCents($depositPaidCents),
                'deposits_refunded' => Money::fromCents($depositRefundedCents),
                'service_fees' => Money::fromCents($reservationServiceFeesCents),
            ],
            'refunds' => [
                'count' => $refunds->count(),
                'requested_total' => Money::fromCents($refundsTotalCents),
                'confirmed_total' => Money::fromCents($refundsConfirmedCents),
            ],
            'budget_and_finance' => [
                'gross_order_gmv' => Money::fromCents($gmvCents),
                'completed_order_gmv' => Money::fromCents($completedGmvCents),
                'platform_commissions' => Money::fromCents($commissionCents),
                'delivery_and_priority_fees' => Money::fromCents($totalDeliveryFeesCents),
                'reservation_service_fees' => Money::fromCents($reservationServiceFeesCents),
                'platform_promo_budget_spent' => Money::fromCents($platformDiscountCents),
                'restaurant_discounts' => Money::fromCents($restaurantDiscountCents),
                'rider_payouts' => Money::fromCents($riderPayoutsCents),
                'delivered_count' => $deliveredCount,
                'restaurant_payables' => Money::fromCents($restaurantPayableCents),
                'cod_collected' => Money::fromCents($codCollectedCents),
                'cod_remitted' => Money::fromCents($codRemittedCents),
                'cod_pending_remittance' => Money::fromCents(max(0, $codCollectedCents - $codRemittedCents)),
                'refunds_confirmed' => Money::fromCents($refundsConfirmedCents),
                'net_platform_revenue' => Money::fromCents($netPlatformRevenueCents),
            ],
            'top_restaurants' => $topRestaurants,
            'top_riders' => $topRiders,
        ];
    }

    /**
     * Build sanitized CSV or SpreadsheetML (.xls) report with a standard reporting header template
     * (minimal personal data, formula-injection safe) and audit-log the export.
     *
     * @param  array<string, mixed>  $filters
     * @return array{filename: string, content: string, content_type: string, csv: string, row_count: int}
     */
    public function exportReport(string $type, string $format, array $filters, User $admin, Request $request): array
    {
        if (! in_array($type, ['all', 'budget', 'orders', 'reservations', 'finance'], true)) {
            throw ValidationException::withMessages([
                'type' => ['Export type must be all, budget, orders, reservations, or finance.'],
            ]);
        }

        if (! in_array($format, ['csv', 'spreadsheet'], true)) {
            throw ValidationException::withMessages([
                'format' => ['Export format must be csv or spreadsheet.'],
            ]);
        }

        $range = $this->resolveDateRange($filters);
        $generatedAt = CarbonImmutable::now(self::TIMEZONE)->format('Y-m-d H:i:s');
        $adminName = trim(($admin->first_name ?? '').' '.($admin->last_name ?? ''));
        $generatedBy = $adminName !== '' ? "{$adminName} ({$admin->username})" : (string) $admin->username;

        $typeLabels = [
            'all' => 'Consolidated All-in-One Report (Budget, Partners, Orders, Reservations & Finance)',
            'budget' => 'Budget & Financial Summary Report',
            'orders' => 'Orders & Commissions Report',
            'reservations' => 'Reservations & Fees Report',
            'finance' => 'Finance, Payments & Refunds Report',
        ];

        $metaRows = [
            ['SALO PLATFORM - OFFICIAL ADMIN REPORT'],
            ['Report Title', $typeLabels[$type]],
            ['Reporting Period', "{$range['from']} to {$range['to']} (Asia/Manila)"],
            ['Generated By', $generatedBy],
            ['Generated At', "{$generatedAt} (Asia/Manila)"],
            ['Currency', 'PHP'],
        ];

        $sections = [];
        $totalRowCount = 0;

        if (in_array($type, ['all', 'budget'], true)) {
            $summary = $this->getSummary($filters);
            $bf = $summary['budget_and_finance'];

            $budgetRows = [
                ['Revenue & GMV', 'Gross Order GMV', $bf['gross_order_gmv'], 'All placed orders in period'],
                ['Revenue & GMV', 'Completed Order GMV', $bf['completed_order_gmv'], 'Delivered / completed orders'],
                ['Platform Income', 'Platform Commissions', $bf['platform_commissions'], 'Commission earned on completed orders'],
                ['Platform Income', 'Delivery & Priority Fees', $bf['delivery_and_priority_fees'], 'Total delivery + priority fees billed'],
                ['Platform Income', 'Reservation Service & Booking Fees', $bf['reservation_service_fees'], 'Service, booking, overtime & cancellation fees'],
                ['Budget & Promos', 'Platform Promo Budget Spent', $bf['platform_promo_budget_spent'], 'Platform-funded order discounts absorbed'],
                ['Budget & Promos', 'Restaurant-Funded Discounts', $bf['restaurant_discounts'], 'Discounts absorbed by partner restaurants'],
                ['Payouts & Payables', 'Rider Payouts (Compensation)', $bf['rider_payouts'], "{$bf['delivered_count']} delivered trips"],
                ['Payouts & Payables', 'Restaurant Payables', $bf['restaurant_payables'], 'Net payable to partner restaurants'],
                ['Cash & COD', 'COD Collected by Riders', $bf['cod_collected'], 'Total cash collected on COD orders'],
                ['Cash & COD', 'COD Remitted', $bf['cod_remitted'], 'Cash remitted and verified'],
                ['Cash & COD', 'COD Pending Remittance', $bf['cod_pending_remittance'], 'Outstanding COD to be remitted'],
                ['Refunds', 'Confirmed Refunds', $bf['refunds_confirmed'], 'Refunds completed in period'],
                ['Net Balance', 'Estimated Net Platform Revenue', $bf['net_platform_revenue'], 'Commissions + Reservation Fees + Delivery Margin - Promo Budget - Refunds'],
            ];
            $sections[] = [
                'sheet' => 'Budget & Summary',
                'title' => 'BUDGET & FINANCIAL SUMMARY',
                'headers' => ['Category', 'Line Item', 'Amount (PHP)', 'Notes'],
                'rows' => $budgetRows,
            ];
            $totalRowCount += count($budgetRows);

            $restRows = array_map(static fn (array $r): array => [
                $r['restaurant_name'],
                (string) $r['orders_count'],
                (string) $r['completed_orders'],
                $r['gmv'],
                $r['commission'],
                $r['restaurant_payable'],
            ], $summary['top_restaurants']);
            $sections[] = [
                'sheet' => 'Top Restaurants',
                'title' => 'TOP RESTAURANTS BY GMV & COMMISSION',
                'headers' => ['Restaurant', 'Total Orders', 'Completed Orders', 'GMV (PHP)', 'Platform Commission (PHP)', 'Restaurant Payable (PHP)'],
                'rows' => $restRows,
            ];
            $totalRowCount += count($restRows);

            $riderRows = array_map(static fn (array $r): array => [
                $r['rider_name'],
                (string) $r['deliveries_count'],
                $r['compensation'],
                $r['cod_collected'],
            ], $summary['top_riders']);
            $sections[] = [
                'sheet' => 'Rider Payouts',
                'title' => 'RIDER PAYOUTS & COD SUMMARY',
                'headers' => ['Rider', 'Completed Deliveries', 'Rider Compensation (PHP)', 'COD Collected (PHP)'],
                'rows' => $riderRows,
            ];
            $totalRowCount += count($riderRows);
        }

        if (in_array($type, ['all', 'orders'], true)) {
            $orderRows = $this->fetchOrderExportRows($range);
            $sections[] = [
                'sheet' => 'Orders',
                'title' => 'ORDERS & COMMISSIONS REPORT',
                'headers' => ['Order Reference', 'Restaurant', 'Customer', 'Order Type', 'Status', 'Subtotal', 'Delivery Fee', 'Commission', 'Restaurant Payable', 'Total', 'Placed At'],
                'rows' => $orderRows,
            ];
            $totalRowCount += count($orderRows);
        }

        if (in_array($type, ['all', 'reservations'], true)) {
            $resRows = $this->fetchReservationExportRows($range);
            $sections[] = [
                'sheet' => 'Reservations',
                'title' => 'RESERVATIONS & FEES REPORT',
                'headers' => ['Reservation Reference', 'Restaurant', 'Customer', 'Party Size', 'Status', 'Deposit Status', 'Deposit Amount', 'Service Fee', 'Reservation Start'],
                'rows' => $resRows,
            ];
            $totalRowCount += count($resRows);
        }

        if (in_array($type, ['all', 'finance'], true)) {
            $finRows = $this->fetchFinanceExportRows($range);
            $sections[] = [
                'sheet' => 'Finance & Refunds',
                'title' => 'FINANCE, PAYMENTS & REFUNDS REPORT',
                'headers' => ['Payment Reference', 'Type', 'Method', 'Channel', 'Status', 'Amount', 'Created At'],
                'rows' => $finRows,
            ];
            $totalRowCount += count($finRows);
        }

        if ($format === 'spreadsheet') {
            $content = $this->buildSpreadsheetXml($metaRows, $sections);
            $filename = "salo-{$type}-{$range['from']}-to-{$range['to']}.xls";
            $contentType = 'application/vnd.ms-excel; charset=UTF-8';
        } else {
            $content = $this->buildTemplatedCsv($metaRows, $sections);
            $filename = "salo-{$type}-{$range['from']}-to-{$range['to']}.csv";
            $contentType = 'text/csv; charset=UTF-8';
        }

        $this->auditLogService->record(
            actorUserId: (int) $admin->user_id,
            action: 'admin_report.exported',
            entityType: 'reports',
            entityId: $type,
            newValues: [
                'type' => $type,
                'format' => $format,
                'from' => $range['from'],
                'to' => $range['to'],
                'row_count' => $totalRowCount,
            ],
            reason: "Exported {$type} {$format} ({$range['from']} to {$range['to']})",
            request: $request,
        );

        return [
            'filename' => $filename,
            'content' => $content,
            'content_type' => $contentType,
            'csv' => $content,
            'row_count' => $totalRowCount,
        ];
    }

    /**
     * Backward-compatible CSV export wrapper.
     *
     * @param  array<string, mixed>  $filters
     * @return array{filename: string, csv: string, row_count: int}
     */
    public function exportCsv(string $type, array $filters, User $admin, Request $request): array
    {
        $res = $this->exportReport($type, 'csv', $filters, $admin, $request);

        return [
            'filename' => $res['filename'],
            'csv' => $res['csv'],
            'row_count' => $res['row_count'],
        ];
    }

    /**
     * @param  array{start: string, end_exclusive: string}  $range
     * @return array<int, array<int, string>>
     */
    private function fetchOrderExportRows(array $range): array
    {
        $data = DB::table('orders as o')
            ->join('restaurants as r', 'r.restaurant_id', '=', 'o.restaurant_id')
            ->join('users as u', 'u.user_id', '=', 'o.customer_id')
            ->where('o.placed_at', '>=', $range['start'])
            ->where('o.placed_at', '<', $range['end_exclusive'])
            ->orderBy('o.order_id')
            ->get([
                'o.order_reference',
                'r.restaurant_name',
                DB::raw("TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) as customer_name"),
                'o.order_type',
                'o.order_status',
                'o.subtotal_amount',
                'o.delivery_fee',
                'o.commission_amount',
                'o.restaurant_payable',
                'o.total_amount',
                'o.placed_at',
            ]);

        $rows = [];
        foreach ($data as $d) {
            $rows[] = [
                (string) $d->order_reference,
                (string) $d->restaurant_name,
                (string) $d->customer_name,
                (string) $d->order_type,
                (string) $d->order_status,
                Money::fromCents(Money::toCents((string) $d->subtotal_amount)),
                Money::fromCents(Money::toCents((string) $d->delivery_fee)),
                Money::fromCents(Money::toCents((string) ($d->commission_amount ?? '0.00'))),
                Money::fromCents(Money::toCents((string) ($d->restaurant_payable ?? '0.00'))),
                Money::fromCents(Money::toCents((string) $d->total_amount)),
                (string) $d->placed_at,
            ];
        }

        return $rows;
    }

    /**
     * @param  array{start: string, end_exclusive: string}  $range
     * @return array<int, array<int, string>>
     */
    private function fetchReservationExportRows(array $range): array
    {
        $data = DB::table('reservations as r')
            ->join('restaurants as rest', 'rest.restaurant_id', '=', 'r.restaurant_id')
            ->join('users as u', 'u.user_id', '=', 'r.customer_id')
            ->where('r.reservation_start', '>=', $range['start'])
            ->where('r.reservation_start', '<', $range['end_exclusive'])
            ->orderBy('r.reservation_id')
            ->get([
                'r.reservation_reference',
                'rest.restaurant_name',
                DB::raw("TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) as customer_name"),
                'r.number_of_guests',
                'r.reservation_status',
                'r.deposit_status',
                'r.deposit_amount',
                'r.service_fee',
                'r.reservation_start',
            ]);

        $rows = [];
        foreach ($data as $d) {
            $rows[] = [
                (string) $d->reservation_reference,
                (string) $d->restaurant_name,
                (string) $d->customer_name,
                (string) $d->number_of_guests,
                (string) $d->reservation_status,
                (string) $d->deposit_status,
                Money::fromCents(Money::toCents((string) ($d->deposit_amount ?? '0.00'))),
                Money::fromCents(Money::toCents((string) ($d->service_fee ?? '0.00'))),
                (string) $d->reservation_start,
            ];
        }

        return $rows;
    }

    /**
     * @param  array{start: string, end_exclusive: string}  $range
     * @return array<int, array<int, string>>
     */
    private function fetchFinanceExportRows(array $range): array
    {
        $data = DB::table('payments')
            ->where('created_at', '>=', $range['start'])
            ->where('created_at', '<', $range['end_exclusive'])
            ->orderBy('payment_id')
            ->get([
                'payment_reference',
                'payment_type',
                'payment_method',
                'payment_channel',
                'payment_status',
                'amount',
                'created_at',
            ]);

        $rows = [];
        foreach ($data as $d) {
            $rows[] = [
                (string) $d->payment_reference,
                (string) $d->payment_type,
                (string) $d->payment_method,
                (string) ($d->payment_channel ?? ''),
                (string) $d->payment_status,
                Money::fromCents(Money::toCents((string) $d->amount)),
                (string) $d->created_at,
            ];
        }

        return $rows;
    }

    /**
     * @param  array<int, array<int, string>>  $metaRows
     * @param  array<int, array{sheet: string, title: string, headers: array<int, string>, rows: array<int, array<int, string>>}>  $sections
     */
    private function buildTemplatedCsv(array $metaRows, array $sections): string
    {
        $csvLines = [];
        foreach ($metaRows as $metaRow) {
            $csvLines[] = $this->formatCsvRow($metaRow);
        }

        foreach ($sections as $section) {
            $csvLines[] = '';
            $csvLines[] = $this->formatCsvRow([$section['title']]);
            $csvLines[] = $this->formatCsvRow($section['headers']);
            foreach ($section['rows'] as $row) {
                $csvLines[] = $this->formatCsvRow($row);
            }
        }

        return implode("\r\n", $csvLines)."\r\n";
    }

    /**
     * Build Excel-compatible SpreadsheetML 2003 (.xls) XML workbook with styled header templates.
     *
     * @param  array<int, array<int, string>>  $metaRows
     * @param  array<int, array{sheet: string, title: string, headers: array<int, string>, rows: array<int, array<int, string>>}>  $sections
     */
    private function buildSpreadsheetXml(array $metaRows, array $sections): string
    {
        $esc = static function (mixed $value): string {
            $str = (string) ($value ?? '');
            if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                $str = "'".$str;
            }

            return htmlspecialchars($str, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        };

        $xml = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<?mso-application progid="Excel.Sheet"?>',
            '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"',
            ' xmlns:o="urn:schemas-microsoft-com:office:office"',
            ' xmlns:x="urn:schemas-microsoft-com:office:excel"',
            ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">',
            '<Styles>',
            '<Style ss:ID="Default" ss:Name="Normal"><Font ss:FontName="Calibri" ss:Size="11"/></Style>',
            '<Style ss:ID="TitleBanner"><Font ss:FontName="Calibri" ss:Size="14" ss:Bold="1" ss:Color="#FFFFFF"/><Interior ss:Color="#C2410C" ss:Pattern="Solid"/></Style>',
            '<Style ss:ID="MetaLabel"><Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#4B5563"/><Interior ss:Color="#FFF7ED" ss:Pattern="Solid"/></Style>',
            '<Style ss:ID="MetaValue"><Font ss:FontName="Calibri" ss:Size="10" ss:Color="#111827"/><Interior ss:Color="#FFF7ED" ss:Pattern="Solid"/></Style>',
            '<Style ss:ID="SectionHeader"><Font ss:FontName="Calibri" ss:Size="11" ss:Bold="1" ss:Color="#9A3412"/><Interior ss:Color="#FFEDD5" ss:Pattern="Solid"/></Style>',
            '<Style ss:ID="TableHeader"><Font ss:FontName="Calibri" ss:Size="11" ss:Bold="1" ss:Color="#FFFFFF"/><Interior ss:Color="#1F2937" ss:Pattern="Solid"/></Style>',
            '<Style ss:ID="CurrencyCell"><NumberFormat ss:Format="#,##0.00"/></Style>',
            '</Styles>',
        ];

        foreach ($sections as $section) {
            $sheetName = substr(preg_replace('/[\\\\\\/?*\\[\\]:]/', '', $section['sheet']) ?: 'Report', 0, 31);
            $xml[] = '<Worksheet ss:Name="'.$esc($sheetName).'"><Table>';

            // Report header template on every worksheet
            foreach ($metaRows as $idx => $metaRow) {
                $xml[] = '<Row>';
                if ($idx === 0) {
                    $xml[] = '<Cell ss:StyleID="TitleBanner"><Data ss:Type="String">'.$esc($metaRow[0]).'</Data></Cell>';
                } else {
                    $xml[] = '<Cell ss:StyleID="MetaLabel"><Data ss:Type="String">'.$esc($metaRow[0]).'</Data></Cell>';
                    $xml[] = '<Cell ss:StyleID="MetaValue"><Data ss:Type="String">'.$esc($metaRow[1] ?? '').'</Data></Cell>';
                }
                $xml[] = '</Row>';
            }

            $xml[] = '<Row/>';
            $xml[] = '<Row><Cell ss:StyleID="SectionHeader"><Data ss:Type="String">'.$esc($section['title']).'</Data></Cell></Row>';

            $xml[] = '<Row>';
            foreach ($section['headers'] as $header) {
                $xml[] = '<Cell ss:StyleID="TableHeader"><Data ss:Type="String">'.$esc($header).'</Data></Cell>';
            }
            $xml[] = '</Row>';

            foreach ($section['rows'] as $row) {
                $xml[] = '<Row>';
                foreach ($row as $cell) {
                    $raw = (string) ($cell ?? '');
                    if (preg_match('/^-?\d+\.\d{2}$/', $raw) === 1) {
                        $xml[] = '<Cell ss:StyleID="CurrencyCell"><Data ss:Type="Number">'.$raw.'</Data></Cell>';
                    } elseif (preg_match('/^\d+$/', $raw) === 1 && strlen($raw) <= 9) {
                        $xml[] = '<Cell><Data ss:Type="Number">'.$raw.'</Data></Cell>';
                    } else {
                        $xml[] = '<Cell><Data ss:Type="String">'.$esc($raw).'</Data></Cell>';
                    }
                }
                $xml[] = '</Row>';
            }

            $xml[] = '</Table></Worksheet>';
        }

        $xml[] = '</Workbook>';

        return implode("\n", $xml);
    }

    /**
     * @param  array<int, mixed>  $fields
     */
    private function formatCsvRow(array $fields): string
    {
        $escaped = array_map(function (mixed $value): string {
            $str = (string) ($value ?? '');
            if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                $str = "'".$str;
            }

            return '"'.str_replace('"', '""', $str).'"';
        }, $fields);

        return implode(',', $escaped);
    }
}

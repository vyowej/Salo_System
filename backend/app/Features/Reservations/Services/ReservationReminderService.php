<?php

namespace App\Features\Reservations\Services;

use App\Features\Notifications\Services\NotificationService;
use App\Features\Reservations\Support\ReservationStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ReservationReminderService
{
    private const TIMEZONE = 'Asia/Manila';

    public function __construct(
        private readonly NotificationService $notificationService,
    ) {}

    /**
     * Send upcoming reservation confirmation prompts (2 hrs before) and
     * auto-confirm + 15-min arrival reminders (1 hr before) for confirmed reservations.
     *
     * @return array{examined: int, sent: int, skipped: int, failed: int, dry_run: bool, ids: list<int>}
     */
    public function sendDue(
        ?CarbonInterface $now = null,
        ?int $restaurantId = null,
        bool $dryRun = false,
    ): array {
        $manilaNow = $now !== null
            ? CarbonImmutable::instance($now)->setTimezone(self::TIMEZONE)
            : CarbonImmutable::now(self::TIMEZONE);

        $leadMinutes = max(15, (int) config('salo.reservations.reminder_lead_minutes', 120));
        $nowStr = $manilaNow->format('Y-m-d H:i:s');
        $leadEndStr = $manilaNow->addMinutes($leadMinutes)->format('Y-m-d H:i:s');

        $candidates = DB::table('reservations as res')
            ->where('res.reservation_status', ReservationStatus::CONFIRMED)
            ->where('res.reservation_start', '>', $nowStr)
            ->where('res.reservation_start', '<=', $leadEndStr)
            ->where(static function ($q): void {
                $q->whereNull('res.confirmation_prompt_sent_at')
                    ->orWhere(static function ($sub): void {
                        $sub->where('res.attendance_status', 'unconfirmed')
                            ->whereNull('res.arrival_reminder_sent_at');
                    });
            })
            ->when($restaurantId !== null && $restaurantId > 0, static fn ($q) => $q->where('res.restaurant_id', $restaurantId))
            ->select([
                'res.reservation_id',
                'res.reservation_start',
                'res.created_at',
            ])
            ->orderBy('res.reservation_start')
            ->get();

        $examined = 0;
        $sent = 0;
        $skipped = 0;
        $failed = 0;
        $ids = [];

        foreach ($candidates as $candidate) {
            $examined++;
            $targetId = (int) $candidate->reservation_id;

            if ($dryRun) {
                $sent++;
                $ids[] = $targetId;
                continue;
            }

            try {
                if ($this->processSingle($targetId, $manilaNow, $leadMinutes)) {
                    $sent++;
                    $ids[] = $targetId;
                } else {
                    $skipped++;
                }
            } catch (Throwable $e) {
                $failed++;
                Log::error('Failed to process reservation reminder', [
                    'reservation_id' => $targetId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [
            'examined' => $examined,
            'sent' => $sent,
            'skipped' => $skipped,
            'failed' => $failed,
            'dry_run' => $dryRun,
            'ids' => $ids,
        ];
    }

    /**
     * Lazy single-reservation or customer-scoped sync so reminders and 1-hour auto-confirm
     * work seamlessly even without a background cron runner.
     */
    public function syncForCustomer(int $customerId, ?CarbonInterface $now = null): void
    {
        $manilaNow = $now !== null
            ? CarbonImmutable::instance($now)->setTimezone(self::TIMEZONE)
            : CarbonImmutable::now(self::TIMEZONE);

        $leadMinutes = max(15, (int) config('salo.reservations.reminder_lead_minutes', 120));
        $nowStr = $manilaNow->format('Y-m-d H:i:s');
        $leadEndStr = $manilaNow->addMinutes($leadMinutes)->format('Y-m-d H:i:s');

        $ids = DB::table('reservations')
            ->where('customer_id', $customerId)
            ->where('reservation_status', ReservationStatus::CONFIRMED)
            ->where('reservation_start', '>', $nowStr)
            ->where('reservation_start', '<=', $leadEndStr)
            ->where(static function ($q): void {
                $q->whereNull('confirmation_prompt_sent_at')
                    ->orWhere(static function ($sub): void {
                        $sub->where('attendance_status', 'unconfirmed')
                            ->whereNull('arrival_reminder_sent_at');
                    });
            })
            ->pluck('reservation_id');

        foreach ($ids as $id) {
            $this->processSingle((int) $id, $manilaNow, $leadMinutes);
        }
    }

    public function syncSingle(int $reservationId, ?CarbonInterface $now = null): void
    {
        $manilaNow = $now !== null
            ? CarbonImmutable::instance($now)->setTimezone(self::TIMEZONE)
            : CarbonImmutable::now(self::TIMEZONE);
        $leadMinutes = max(15, (int) config('salo.reservations.reminder_lead_minutes', 120));

        $this->processSingle($reservationId, $manilaNow, $leadMinutes);
    }

    private function processSingle(int $reservationId, CarbonImmutable $manilaNow, int $leadMinutes): bool
    {
        $autoConfirmCutoffMinutes = max(15, (int) config('salo.reservations.auto_confirm_cutoff_minutes', 60));
        $earlyMinutes = max(5, (int) config('salo.reservations.arrival_early_minutes', 15));
        $nowStr = $manilaNow->format('Y-m-d H:i:s');

        return DB::transaction(function () use (
            $reservationId,
            $manilaNow,
            $nowStr,
            $leadMinutes,
            $autoConfirmCutoffMinutes,
            $earlyMinutes,
        ): bool {
            $row = DB::table('reservations as res')
                ->join('restaurants as rest', 'rest.restaurant_id', '=', 'res.restaurant_id')
                ->leftJoin('restaurant_tables as rt', 'rt.table_id', '=', 'res.table_id')
                ->where('res.reservation_id', $reservationId)
                ->select([
                    'res.*',
                    'rest.restaurant_name',
                    'rt.dining_area',
                ])
                ->lockForUpdate()
                ->first();

            if (! $row || $row->reservation_status !== ReservationStatus::CONFIRMED) {
                return false;
            }

            $startCarbon = CarbonImmutable::parse((string) $row->reservation_start, self::TIMEZONE);
            if ($startCarbon->lessThanOrEqualTo($manilaNow)) {
                return false;
            }

            $promptWindowStart = $startCarbon->subMinutes($leadMinutes);
            $autoConfirmAt = $startCarbon->subMinutes($autoConfirmCutoffMinutes);
            $ref = $row->reservation_reference ?: ('#' . $reservationId);
            $timeStr = $startCarbon->format('g:i A');
            $earlyTimeStr = $startCarbon->subMinutes($earlyMinutes)->format('g:i A');
            $cutoffStr = $autoConfirmAt->format('g:i A');
            $areaSuffix = ! empty($row->dining_area) ? " ({$row->dining_area})" : '';
            $didSomething = false;

            // Phase 1: 2-hour confirmation prompt (only if before 1-hour auto-confirm cutoff and not yet sent)
            if (
                $manilaNow->greaterThanOrEqualTo($promptWindowStart)
                && $manilaNow->lessThan($autoConfirmAt)
                && $row->confirmation_prompt_sent_at === null
                && ($row->attendance_status ?? 'unconfirmed') === 'unconfirmed'
            ) {
                DB::table('reservations')
                    ->where('reservation_id', $reservationId)
                    ->update([
                        'confirmation_prompt_sent_at' => $nowStr,
                        'reminder_sent_at' => $row->reminder_sent_at ?? $nowStr,
                        'updated_at' => $nowStr,
                    ]);

                $this->notificationService->notifyUser(
                    userId: (int) $row->customer_id,
                    workspace: 'customer',
                    type: 'reservation_confirmation_prompt',
                    title: "Confirm your reservation at {$row->restaurant_name}",
                    body: "Your table for {$row->number_of_guests} at {$row->restaurant_name}{$areaSuffix} is at {$timeStr} (Ref: {$ref}). Please confirm or cancel before {$cutoffStr} to free the table if your plans changed.",
                    relatedEntityType: 'reservation',
                    relatedEntityId: $reservationId,
                );

                $didSomething = true;
            }

            // Phase 2: 1-hour auto-confirm + 15-min arrival notice if customer did not cancel
            if (
                $manilaNow->greaterThanOrEqualTo($autoConfirmAt)
                && ($row->attendance_status ?? 'unconfirmed') === 'unconfirmed'
            ) {
                DB::table('reservations')
                    ->where('reservation_id', $reservationId)
                    ->update([
                        'confirmation_prompt_sent_at' => $row->confirmation_prompt_sent_at ?? $nowStr,
                        'reminder_sent_at' => $row->reminder_sent_at ?? $nowStr,
                        'attendance_status' => 'auto_confirmed',
                        'attendance_confirmed_at' => $nowStr,
                        'arrival_reminder_sent_at' => $nowStr,
                        'updated_at' => $nowStr,
                    ]);

                $this->notificationService->notifyUser(
                    userId: (int) $row->customer_id,
                    workspace: 'customer',
                    type: 'reservation_arrival_reminder',
                    title: "Confirmed — Arrive {$earlyMinutes} mins early ({$ref})",
                    body: "Your reservation at {$row->restaurant_name}{$areaSuffix} for {$timeStr} is confirmed. Please arrive {$earlyMinutes} minutes before your reservation time ({$earlyTimeStr}).",
                    relatedEntityType: 'reservation',
                    relatedEntityId: $reservationId,
                );

                $handlerIds = $this->notificationService->resolveRestaurantReservationHandlerUserIds((int) $row->restaurant_id);
                if ($handlerIds !== []) {
                    $guestName = $row->contact_name ?: 'Guest';
                    $this->notificationService->notifyUsers(
                        userIds: $handlerIds,
                        workspace: 'restaurant',
                        type: 'reservation_attendance_confirmed',
                        title: "Guest Auto-Confirmed ({$ref})",
                        body: "{$guestName} did not cancel before the 1-hour cutoff and is confirmed for {$timeStr}.",
                        relatedEntityType: 'reservation',
                        relatedEntityId: $reservationId,
                    );
                }

                $didSomething = true;
            }

            return $didSomething;
        });
    }
}

<?php

namespace App\Features\Reviews\Services;

use App\Models\User;
use App\Support\AuditLogService;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlatformSettingsService
{
    public const KEYS = [
        'featured_restaurant.min_review_threshold',
        'featured_restaurant.evaluation_period_days',
        'featured_restaurant.feature_period_days',
        'featured_restaurant.week_start_day',
        'featured_restaurant.fallback_baseline_rating',
        'featured_restaurant.min_platform_reviews_for_baseline',
        'featured_restaurant.auto_selection_enabled',
        'reviews.flagged_counts_toward_rating',
    ];

    private const ALLOWED_WEEK_DAYS = [
        'monday',
        'tuesday',
        'wednesday',
        'thursday',
        'friday',
        'saturday',
        'sunday',
    ];

    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * Load all review and featured restaurant policy settings, falling back to config/salo.php.
     *
     * @return array<string, int|float|bool|string>
     */
    public function getReviewsAndFeaturedSettings(): array
    {
        $defaults = $this->configDefaults();

        $rows = DB::table('platform_settings')
            ->whereIn('setting_key', self::KEYS)
            ->get(['setting_key', 'setting_value', 'value_type']);

        foreach ($rows as $row) {
            $defaults[$row->setting_key] = $this->castValue($row->setting_value, $row->value_type);
        }

        return $defaults;
    }

    public function flaggedCountsTowardRating(): bool
    {
        $row = DB::table('platform_settings')
            ->where('setting_key', 'reviews.flagged_counts_toward_rating')
            ->first(['setting_value', 'value_type']);

        if ($row) {
            return (bool) $this->castValue($row->setting_value, $row->value_type);
        }

        return (bool) config('salo.reviews.flagged_counts_toward_rating', false);
    }

    /**
     * Validate and persist updated policy settings (Admin only).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, int|float|bool|string>
     */
    public function updateSettings(User $admin, array $input, ?Request $request = null): array
    {
        $current = $this->getReviewsAndFeaturedSettings();
        $validated = $this->validateInput($input);

        if ($validated === []) {
            return $current;
        }

        DB::transaction(function () use ($admin, $current, $validated, $request): void {
            $now = now();
            $changedOld = [];
            $changedNew = [];

            foreach ($validated as $key => $meta) {
                $oldVal = $current[$key] ?? null;
                $newVal = $meta['typed'];

                DB::table('platform_settings')->updateOrInsert(
                    ['setting_key' => $key],
                    [
                        'setting_value' => $meta['raw'],
                        'value_type' => $meta['type'],
                        'setting_group' => str_starts_with($key, 'reviews.') ? 'reviews' : 'featured_restaurant',
                        'updated_by' => $admin->user_id,
                        'updated_at' => $now,
                    ],
                );

                if ($oldVal !== $newVal) {
                    $changedOld[$key] = $oldVal;
                    $changedNew[$key] = $newVal;
                }
            }

            if ($changedNew !== []) {
                $this->auditLogService->record(
                    actorUserId: (int) $admin->user_id,
                    action: 'platform_settings.updated',
                    entityType: 'platform_settings',
                    entityId: 'reviews_featured_policy',
                    oldValues: $changedOld,
                    newValues: $changedNew,
                    reason: 'Updated reviews and featured restaurant policy settings.',
                    request: $request,
                );
            }
        });

        return $this->getReviewsAndFeaturedSettings();
    }

    /**
     * @return array<string, int|float|bool|string>
     */
    private function configDefaults(): array
    {
        return [
            'featured_restaurant.min_review_threshold' => max(1, (int) config('salo.featured_restaurant.min_review_threshold', 10)),
            'featured_restaurant.evaluation_period_days' => max(1, (int) config('salo.featured_restaurant.evaluation_period_days', 30)),
            'featured_restaurant.feature_period_days' => max(1, (int) config('salo.featured_restaurant.feature_period_days', 7)),
            'featured_restaurant.week_start_day' => strtolower((string) config('salo.featured_restaurant.week_start_day', 'monday')),
            'featured_restaurant.fallback_baseline_rating' => (float) config('salo.featured_restaurant.fallback_baseline_rating', 4.0),
            'featured_restaurant.min_platform_reviews_for_baseline' => max(1, (int) config('salo.featured_restaurant.min_platform_reviews_for_baseline', 10)),
            'featured_restaurant.auto_selection_enabled' => (bool) config('salo.featured_restaurant.auto_selection_enabled', true),
            'reviews.flagged_counts_toward_rating' => (bool) config('salo.reviews.flagged_counts_toward_rating', false),
        ];
    }

    private function castValue(string $value, string $type): int|float|bool|string
    {
        return match ($type) {
            'integer' => (int) $value,
            'decimal' => (float) $value,
            'boolean' => in_array(strtolower(trim($value)), ['1', 'true', 'yes'], true),
            default => $value,
        };
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, array{typed: int|float|bool|string, raw: string, type: string}>
     */
    private function validateInput(array $input): array
    {
        $errors = [];
        $parsed = [];

        $intRules = [
            'featured_restaurant.min_review_threshold' => [1, 1000],
            'featured_restaurant.evaluation_period_days' => [1, 365],
            'featured_restaurant.feature_period_days' => [1, 31],
            'featured_restaurant.min_platform_reviews_for_baseline' => [1, 10000],
        ];

        foreach ($intRules as $key => [$min, $max]) {
            if (array_key_exists($key, $input)) {
                $val = $input[$key];
                if (! is_numeric($val) || (int) $val != $val || (int) $val < $min || (int) $val > $max) {
                    $errors[$key] = ["Must be an integer between {$min} and {$max}."];
                } else {
                    $intVal = (int) $val;
                    $parsed[$key] = ['typed' => $intVal, 'raw' => (string) $intVal, 'type' => 'integer'];
                }
            }
        }

        if (array_key_exists('featured_restaurant.fallback_baseline_rating', $input)) {
            $val = $input['featured_restaurant.fallback_baseline_rating'];
            if (! is_numeric($val) || (float) $val < 1.0 || (float) $val > 5.0) {
                $errors['featured_restaurant.fallback_baseline_rating'] = ['Must be a decimal between 1.0 and 5.0.'];
            } else {
                $floatVal = round((float) $val, 4);
                $parsed['featured_restaurant.fallback_baseline_rating'] = [
                    'typed' => $floatVal,
                    'raw' => number_format($floatVal, 4, '.', ''),
                    'type' => 'decimal',
                ];
            }
        }

        if (array_key_exists('featured_restaurant.week_start_day', $input)) {
            $day = strtolower(trim((string) $input['featured_restaurant.week_start_day']));
            if (! in_array($day, self::ALLOWED_WEEK_DAYS, true)) {
                $errors['featured_restaurant.week_start_day'] = ['Must be a valid day of the week (monday..sunday).'];
            } else {
                $parsed['featured_restaurant.week_start_day'] = ['typed' => $day, 'raw' => $day, 'type' => 'string'];
            }
        }

        foreach (['featured_restaurant.auto_selection_enabled', 'reviews.flagged_counts_toward_rating'] as $boolKey) {
            if (array_key_exists($boolKey, $input)) {
                $rawBool = filter_var($input[$boolKey], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($rawBool === null) {
                    $errors[$boolKey] = ['Must be a boolean value.'];
                } else {
                    $parsed[$boolKey] = ['typed' => $rawBool, 'raw' => $rawBool ? '1' : '0', 'type' => 'boolean'];
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $parsed;
    }

    public function getFlatDeliveryFee(): string
    {
        $rows = DB::table('platform_settings')
            ->whereIn('setting_key', ['orders.delivery_fee_base', 'orders.flat_delivery_fee'])
            ->pluck('setting_value', 'setting_key');

        $raw = $rows->get('orders.delivery_fee_base')
            ?? $rows->get('orders.flat_delivery_fee')
            ?? (string) config('salo.orders.delivery_fee_base', config('salo.orders.flat_delivery_fee', '49.00'));

        return Money::fromCents(Money::toCents((string) $raw));
    }

    /**
     * @return array{
     *   base_fee_cents: int,
     *   base_fee: string,
     *   base_distance_km: float,
     *   per_extra_km_cents: int,
     *   per_extra_km: string,
     *   max_fee_cents: int,
     *   max_fee: string
     * }
     */
    public function getDeliveryFeeSettings(): array
    {
        $rows = DB::table('platform_settings')
            ->whereIn('setting_key', [
                'orders.delivery_fee_base',
                'orders.flat_delivery_fee',
                'orders.delivery_fee_base_distance_km',
                'orders.delivery_fee_per_extra_km',
                'orders.delivery_fee_max',
            ])
            ->pluck('setting_value', 'setting_key');

        $baseRaw = $rows->get('orders.delivery_fee_base')
            ?? $rows->get('orders.flat_delivery_fee')
            ?? (string) config('salo.orders.delivery_fee_base', config('salo.orders.flat_delivery_fee', '25.00'));
        $baseCents = Money::toCents((string) $baseRaw);

        $distRaw = $rows->get('orders.delivery_fee_base_distance_km')
            ?? (string) config('salo.orders.delivery_fee_base_distance_km', '1.0');
        $baseDistKm = max(0.01, (float) $distRaw);

        $extraRaw = $rows->get('orders.delivery_fee_per_extra_km')
            ?? (string) config('salo.orders.delivery_fee_per_extra_km', '10.00');
        $extraCents = Money::toCents((string) $extraRaw);

        $maxRaw = $rows->get('orders.delivery_fee_max')
            ?? (string) config('salo.orders.delivery_fee_max', '120.00');
        $maxCents = max($baseCents, Money::toCents((string) $maxRaw));

        $smallThresholdRaw = $rows->get('orders.small_order_threshold')
            ?? (string) config('salo.orders.small_order_threshold', '100.00');
        $smallThresholdCents = max(0, Money::toCents((string) $smallThresholdRaw));

        $smallFeeRaw = $rows->get('orders.small_order_fee')
            ?? (string) config('salo.orders.small_order_fee', '15.00');
        $smallFeeCents = max(0, Money::toCents((string) $smallFeeRaw));

        return [
            'base_fee_cents' => $baseCents,
            'base_fee' => Money::fromCents($baseCents),
            'base_distance_km' => $baseDistKm,
            'per_extra_km_cents' => $extraCents,
            'per_extra_km' => Money::fromCents($extraCents),
            'max_fee_cents' => $maxCents,
            'max_fee' => Money::fromCents($maxCents),
            'small_order_threshold_cents' => $smallThresholdCents,
            'small_order_threshold' => Money::fromCents($smallThresholdCents),
            'small_order_fee_cents' => $smallFeeCents,
            'small_order_fee' => Money::fromCents($smallFeeCents),
        ];
    }

    /**
     * @return array{
     *   booking_fee_cents: int,
     *   booking_fee: string,
     *   payment_hold_minutes: int,
     *   allowed_payment_channels: list<string>
     * }
     */
    public function getReservationPricingSettings(): array
    {
        $rows = DB::table('platform_settings')
            ->whereIn('setting_key', [
                'reservations.booking_fee',
                'reservations.payment_hold_minutes',
            ])
            ->pluck('setting_value', 'setting_key');

        $feeRaw = $rows->get('reservations.booking_fee')
            ?? (string) config('salo.reservations.booking_fee', '0.00');
        $feeCents = max(0, Money::toCents((string) $feeRaw));

        $holdRaw = $rows->get('reservations.payment_hold_minutes')
            ?? (string) config('salo.reservations.payment_hold_minutes', 15);
        $holdMinutes = max(5, min(1440, (int) $holdRaw));

        $channels = config('salo.reservations.allowed_payment_channels', []);
        $allowed = is_array($channels)
            ? array_values(array_unique(array_filter(array_map(static fn ($v) => strtolower(trim((string) $v)), $channels))))
            : [];

        return [
            'booking_fee_cents' => $feeCents,
            'booking_fee' => Money::fromCents($feeCents),
            'payment_hold_minutes' => $holdMinutes,
            'allowed_payment_channels' => $allowed,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function updateReservationPricingSettings(User $admin, array $input, mixed $reason, ?Request $request = null): array
    {
        $current = $this->getReservationPricingSettings();
        $errors = [];

        $rawFee = $input['reservation_booking_fee'] ?? $current['booking_fee'];
        $feeStr = is_scalar($rawFee) ? trim((string) $rawFee) : '';
        $feeCents = $current['booking_fee_cents'];
        if ($feeStr === '' || preg_match('/^\d+(?:\.\d{1,2})?$/', $feeStr) !== 1) {
            $errors['reservation_booking_fee'] = ['Reservation booking fee must be a non-negative amount with up to 2 decimal places.'];
        } else {
            $feeCents = Money::toCents($feeStr);
            if ($feeCents < 0 || $feeCents > 50000) {
                $errors['reservation_booking_fee'] = ['Reservation booking fee must be between 0.00 and 500.00 PHP.'];
            }
        }

        $rawHold = $input['reservation_payment_hold_minutes'] ?? $current['payment_hold_minutes'];
        $holdStr = is_scalar($rawHold) ? trim((string) $rawHold) : '';
        $holdMinutes = $current['payment_hold_minutes'];
        if ($holdStr === '' || ! is_numeric($holdStr) || (int) $holdStr < 5 || (int) $holdStr > 1440) {
            $errors['reservation_payment_hold_minutes'] = ['Payment hold duration must be between 5 and 1440 minutes.'];
        } else {
            $holdMinutes = (int) $holdStr;
        }

        $cleanReason = is_string($reason) ? trim($reason) : '';
        if ($cleanReason !== '' && mb_strlen($cleanReason) > 255) {
            $errors['reason'] = ['Reason must not exceed 255 characters.'];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $now = now();
        $formattedFee = Money::fromCents($feeCents);

        DB::transaction(function () use ($admin, $current, $formattedFee, $holdMinutes, $cleanReason, $now, $request): void {
            $pairs = [
                'reservations.booking_fee' => ['value' => $formattedFee, 'type' => 'decimal', 'desc' => 'Platform SALO booking fee for table reservations (PHP)'],
                'reservations.payment_hold_minutes' => ['value' => (string) $holdMinutes, 'type' => 'integer', 'desc' => 'Temporary table hold duration during reservation checkout (minutes)'],
            ];

            foreach ($pairs as $key => $cfg) {
                DB::table('platform_settings')->updateOrInsert(
                    ['setting_key' => $key],
                    [
                        'setting_value' => $cfg['value'],
                        'value_type' => $cfg['type'],
                        'setting_group' => 'reservations',
                        'description' => $cfg['desc'],
                        'updated_by' => $admin->user_id,
                        'updated_at' => $now,
                        'created_at' => $now,
                    ],
                );
            }

            $this->auditLogService->record(
                actorUserId: (int) $admin->user_id,
                action: 'admin_reservation_pricing_updated',
                entityType: 'platform_settings',
                entityId: 'reservations.booking_fee',
                oldValues: [
                    'reservation_booking_fee' => $current['booking_fee'],
                    'reservation_payment_hold_minutes' => $current['payment_hold_minutes'],
                ],
                newValues: [
                    'reservation_booking_fee' => $formattedFee,
                    'reservation_payment_hold_minutes' => $holdMinutes,
                ],
                reason: $cleanReason !== '' ? $cleanReason : null,
                request: $request,
            );
        });

        return $this->getReservationPricingSettings();
    }

    /**
     * @return array<string, mixed>
     */
    public function getFeesConfig(): array
    {
        $rows = DB::table('platform_settings')
            ->whereIn('setting_key', [
                'orders.delivery_fee_base',
                'orders.flat_delivery_fee',
                'orders.delivery_fee_base_distance_km',
                'orders.delivery_fee_per_extra_km',
                'orders.delivery_fee_max',
            ])
            ->get(['setting_key', 'setting_value', 'updated_at']);

        $settings = $this->getDeliveryFeeSettings();
        $latestUpdated = $rows->max('updated_at');

        return [
            'flat_delivery_fee' => (float) $settings['base_fee'],
            'flat_delivery_fee_formatted' => $settings['base_fee'],
            'base_fee' => (float) $settings['base_fee'],
            'base_fee_formatted' => $settings['base_fee'],
            'base_distance_km' => (float) $settings['base_distance_km'],
            'per_extra_km' => (float) $settings['per_extra_km'],
            'per_extra_km_formatted' => $settings['per_extra_km'],
            'max_fee' => (float) $settings['max_fee'],
            'max_fee_formatted' => $settings['max_fee'],
            'source' => $rows->isNotEmpty() ? 'platform_settings' : 'config_default',
            'updated_at' => $latestUpdated,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function updateFlatDeliveryFee(User $admin, mixed $rawFee, mixed $reason, ?Request $request = null): array
    {
        return $this->updateDeliveryFeeConfig($admin, ['base_fee' => $rawFee], $reason, $request);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function updateDeliveryFeeConfig(User $admin, array $input, mixed $reason, ?Request $request = null): array
    {
        $current = $this->getDeliveryFeeSettings();
        $errors = [];

        $rawBase = $input['base_fee'] ?? $input['flat_delivery_fee'] ?? $current['base_fee'];
        $baseStr = is_scalar($rawBase) ? trim((string) $rawBase) : '';
        $baseCents = $current['base_fee_cents'];
        if ($baseStr === '' || preg_match('/^\d+(?:\.\d{1,2})?$/', $baseStr) !== 1) {
            $errors['base_fee'] = ['Base delivery fee must be a non-negative amount with up to 2 decimal places.'];
            $errors['flat_delivery_fee'] = $errors['base_fee'];
        } else {
            $baseCents = Money::toCents($baseStr);
            if ($baseCents < 0 || $baseCents > 50000) {
                $errors['base_fee'] = ['Base delivery fee must be between 0.00 and 500.00 PHP.'];
                $errors['flat_delivery_fee'] = $errors['base_fee'];
            }
        }

        $rawDist = $input['base_distance_km'] ?? $current['base_distance_km'];
        $distStr = is_scalar($rawDist) ? trim((string) $rawDist) : '';
        $distVal = $current['base_distance_km'];
        if ($distStr === '' || ! is_numeric($distStr) || (float) $distStr <= 0 || (float) $distStr > 50) {
            $errors['base_distance_km'] = ['Base distance must be greater than 0 and at most 50 km.'];
        } else {
            $distVal = round((float) $distStr, 2);
        }

        $rawExtra = $input['per_extra_km'] ?? $current['per_extra_km'];
        $extraStr = is_scalar($rawExtra) ? trim((string) $rawExtra) : '';
        $extraCents = $current['per_extra_km_cents'];
        if ($extraStr === '' || preg_match('/^\d+(?:\.\d{1,2})?$/', $extraStr) !== 1) {
            $errors['per_extra_km'] = ['Per-extra-km fee must be a non-negative amount with up to 2 decimal places.'];
        } else {
            $extraCents = Money::toCents($extraStr);
            if ($extraCents < 0 || $extraCents > 20000) {
                $errors['per_extra_km'] = ['Per-extra-km fee must be between 0.00 and 200.00 PHP.'];
            }
        }

        $rawMax = $input['max_fee'] ?? $current['max_fee'];
        $maxStr = is_scalar($rawMax) ? trim((string) $rawMax) : '';
        $maxCents = $current['max_fee_cents'];
        if ($maxStr === '' || preg_match('/^\d+(?:\.\d{1,2})?$/', $maxStr) !== 1) {
            $errors['max_fee'] = ['Maximum delivery fee must be a non-negative amount with up to 2 decimal places.'];
        } else {
            $maxCents = Money::toCents($maxStr);
            if ($maxCents < $baseCents || $maxCents > 100000) {
                $errors['max_fee'] = ['Maximum delivery fee must be at least the base fee and at most 1,000.00 PHP.'];
            }
        }

        $cleanReason = is_scalar($reason) ? trim((string) $reason) : '';
        if (mb_strlen($cleanReason) < 5 || mb_strlen($cleanReason) > 255) {
            $errors['reason'] = ['A reason between 5 and 255 characters is required.'];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $newValues = [
            'base_fee' => Money::fromCents($baseCents),
            'base_distance_km' => (string) $distVal,
            'per_extra_km' => Money::fromCents($extraCents),
            'max_fee' => Money::fromCents($maxCents),
        ];

        $oldValues = [
            'base_fee' => $current['base_fee'],
            'base_distance_km' => (string) $current['base_distance_km'],
            'per_extra_km' => $current['per_extra_km'],
            'max_fee' => $current['max_fee'],
        ];

        DB::transaction(function () use ($admin, $oldValues, $newValues, $cleanReason, $request): void {
            $now = now();
            $entries = [
                'orders.delivery_fee_base' => [$newValues['base_fee'], 'decimal', 'Base delivery fee up to base distance (PHP).'],
                'orders.flat_delivery_fee' => [$newValues['base_fee'], 'decimal', 'Synced base delivery fee key (PHP).'],
                'orders.delivery_fee_base_distance_km' => [$newValues['base_distance_km'], 'decimal', 'Base delivery distance covered by base fee (km).'],
                'orders.delivery_fee_per_extra_km' => [$newValues['per_extra_km'], 'decimal', 'Additional delivery fee per extra km (PHP).'],
                'orders.delivery_fee_max' => [$newValues['max_fee'], 'decimal', 'Maximum delivery fee cap per delivery sub-order (PHP).'],
            ];

            foreach ($entries as $key => [$val, $type, $desc]) {
                DB::table('platform_settings')->updateOrInsert(
                    ['setting_key' => $key],
                    [
                        'setting_value' => $val,
                        'value_type' => $type,
                        'setting_group' => 'fees',
                        'description' => $desc,
                        'updated_by' => $admin->user_id,
                        'updated_at' => $now,
                    ],
                );
            }

            $this->auditLogService->record(
                actorUserId: (int) $admin->user_id,
                action: 'platform_fees.updated',
                entityType: 'platform_settings',
                entityId: 'orders.flat_delivery_fee',
                oldValues: $oldValues + ['flat_delivery_fee' => $oldValues['base_fee']],
                newValues: $newValues + ['flat_delivery_fee' => $newValues['base_fee']],
                reason: $cleanReason,
                request: $request,
            );
        });

        return $this->getFeesConfig();
    }

    /**
     * Load R1 rider compensation and schedule-enforcement settings from platform_settings,
     * falling back to config/salo.php.
     *
     * @return array{
     *   base_pay: string,
     *   base_pay_cents: int,
     *   base_distance_km: float,
     *   per_extra_km_pay: string,
     *   per_extra_km_pay_cents: int,
     *   max_pay: string,
     *   max_pay_cents: int,
     *   enforce_rider_schedule: bool,
     *   source: string,
     *   updated_at: string|null
     * }
     */
    public function getRiderOperationsSettings(): array
    {
        $basePay = (string) config('salo.riders.base_pay', '35.00');
        $baseDist = (float) config('salo.riders.base_distance_km', 2.0);
        $extraPay = (string) config('salo.riders.per_extra_km_pay', '8.00');
        $maxPay = (string) config('salo.riders.max_pay', '120.00');
        $maxCodCash = (string) config('salo.riders.max_cod_cash_on_hand', '3000.00');
        $enforceSchedule = (bool) config('salo.dispatch.enforce_rider_schedule', false);
        $autoBatchEnabled = (bool) config('salo.dispatch.auto_batch_enabled', false);

        $rows = DB::table('platform_settings')
            ->whereIn('setting_key', [
                'riders.base_pay',
                'riders.base_distance_km',
                'riders.per_extra_km_pay',
                'riders.max_pay',
                'riders.max_cod_cash_on_hand',
                'dispatch.enforce_rider_schedule',
                'dispatch.auto_batch_enabled',
            ])
            ->get(['setting_key', 'setting_value', 'value_type', 'updated_at']);

        $map = $rows->keyBy('setting_key');

        if ($row = $map->get('riders.base_pay')) {
            $basePay = Money::fromCents(Money::toCents((string) $row->setting_value));
        }
        if ($row = $map->get('riders.base_distance_km')) {
            $baseDist = max(0.1, (float) $row->setting_value);
        }
        if ($row = $map->get('riders.per_extra_km_pay')) {
            $extraPay = Money::fromCents(Money::toCents((string) $row->setting_value));
        }
        if ($row = $map->get('riders.max_pay')) {
            $maxPay = Money::fromCents(Money::toCents((string) $row->setting_value));
        }
        if ($row = $map->get('riders.max_cod_cash_on_hand')) {
            $maxCodCash = Money::fromCents(Money::toCents((string) $row->setting_value));
        }
        if ($row = $map->get('dispatch.enforce_rider_schedule')) {
            $enforceSchedule = (bool) $this->castValue((string) $row->setting_value, (string) $row->value_type);
        }
        if ($row = $map->get('dispatch.auto_batch_enabled')) {
            $autoBatchEnabled = (bool) $this->castValue((string) $row->setting_value, (string) $row->value_type);
        }

        $basePayCents = Money::toCents($basePay);
        $extraPayCents = Money::toCents($extraPay);
        $maxPayCents = max($basePayCents, Money::toCents($maxPay));
        $maxCodCashCents = max(0, Money::toCents($maxCodCash));

        return [
            'base_pay' => Money::fromCents($basePayCents),
            'base_pay_cents' => $basePayCents,
            'base_distance_km' => round($baseDist, 2),
            'per_extra_km_pay' => Money::fromCents($extraPayCents),
            'per_extra_km_pay_cents' => $extraPayCents,
            'max_pay' => Money::fromCents($maxPayCents),
            'max_pay_cents' => $maxPayCents,
            'max_cod_cash_on_hand' => Money::fromCents($maxCodCashCents),
            'max_cod_cash_on_hand_cents' => $maxCodCashCents,
            'enforce_rider_schedule' => $enforceSchedule,
            'auto_batch_enabled' => $autoBatchEnabled,
            'source' => $rows->isNotEmpty() ? 'platform_settings' : 'config_default',
            'updated_at' => $rows->max('updated_at'),
        ];
    }

    /**
     * Validate and persist R1 rider operations settings (Admin only).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function updateRiderOperationsSettings(User $admin, array $input, mixed $reason, ?Request $request = null): array
    {
        $current = $this->getRiderOperationsSettings();
        $errors = [];

        $autoBatchEnabled = $current['auto_batch_enabled'];
        if (array_key_exists('auto_batch_enabled', $input)) {
            $parsedAutoBatch = filter_var($input['auto_batch_enabled'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsedAutoBatch === null) {
                $errors['auto_batch_enabled'] = ['Auto-batching flag must be a boolean.'];
            } else {
                $autoBatchEnabled = $parsedAutoBatch;
            }
        }

        $rawBase = $input['base_pay'] ?? $current['base_pay'];
        $baseStr = is_scalar($rawBase) ? trim((string) $rawBase) : '';
        $baseCents = $current['base_pay_cents'];
        if ($baseStr === '' || preg_match('/^\d+(?:\.\d{1,2})?$/', $baseStr) !== 1) {
            $errors['base_pay'] = ['Base rider pay must be a non-negative amount with up to 2 decimal places.'];
        } else {
            $baseCents = Money::toCents($baseStr);
            if ($baseCents < 0 || $baseCents > 50000) {
                $errors['base_pay'] = ['Base rider pay must be between 0.00 and 500.00 PHP.'];
            }
        }

        $rawDist = $input['base_distance_km'] ?? $current['base_distance_km'];
        $distStr = is_scalar($rawDist) ? trim((string) $rawDist) : '';
        $distVal = $current['base_distance_km'];
        if ($distStr === '' || ! is_numeric($distStr) || (float) $distStr <= 0 || (float) $distStr > 50) {
            $errors['base_distance_km'] = ['Base distance must be greater than 0 and at most 50 km.'];
        } else {
            $distVal = round((float) $distStr, 2);
        }

        $rawExtra = $input['per_extra_km_pay'] ?? $current['per_extra_km_pay'];
        $extraStr = is_scalar($rawExtra) ? trim((string) $rawExtra) : '';
        $extraCents = $current['per_extra_km_pay_cents'];
        if ($extraStr === '' || preg_match('/^\d+(?:\.\d{1,2})?$/', $extraStr) !== 1) {
            $errors['per_extra_km_pay'] = ['Per-extra-km pay must be a non-negative amount with up to 2 decimal places.'];
        } else {
            $extraCents = Money::toCents($extraStr);
            if ($extraCents < 0 || $extraCents > 20000) {
                $errors['per_extra_km_pay'] = ['Per-extra-km pay must be between 0.00 and 200.00 PHP.'];
            }
        }

        $rawMax = $input['max_pay'] ?? $current['max_pay'];
        $maxStr = is_scalar($rawMax) ? trim((string) $rawMax) : '';
        $maxCents = $current['max_pay_cents'];
        if ($maxStr === '' || preg_match('/^\d+(?:\.\d{1,2})?$/', $maxStr) !== 1) {
            $errors['max_pay'] = ['Maximum rider pay must be a non-negative amount with up to 2 decimal places.'];
        } else {
            $maxCents = Money::toCents($maxStr);
            if ($maxCents < $baseCents || $maxCents > 100000) {
                $errors['max_pay'] = ['Maximum rider pay must be at least the base pay and at most 1,000.00 PHP.'];
            }
        }

        $rawMaxCod = $input['max_cod_cash_on_hand'] ?? $current['max_cod_cash_on_hand'];
        $maxCodStr = is_scalar($rawMaxCod) ? trim((string) $rawMaxCod) : '';
        $maxCodCents = $current['max_cod_cash_on_hand_cents'];
        if ($maxCodStr === '' || preg_match('/^\d+(?:\.\d{1,2})?$/', $maxCodStr) !== 1) {
            $errors['max_cod_cash_on_hand'] = ['Maximum COD cash-on-hand cap must be a non-negative amount with up to 2 decimal places.'];
        } else {
            $maxCodCents = Money::parseStrictCents($maxCodStr);
            if ($maxCodCents < 0 || $maxCodCents > 10000000) {
                $errors['max_cod_cash_on_hand'] = ['Maximum COD cash-on-hand cap must be between 0.00 and 100,000.00 PHP.'];
            }
        }

        $enforceSchedule = $current['enforce_rider_schedule'];
        if (array_key_exists('enforce_rider_schedule', $input)) {
            $parsedBool = filter_var($input['enforce_rider_schedule'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsedBool === null) {
                $errors['enforce_rider_schedule'] = ['Schedule enforcement flag must be a boolean.'];
            } else {
                $enforceSchedule = $parsedBool;
            }
        }

        $cleanReason = is_scalar($reason) ? trim((string) $reason) : '';
        if (mb_strlen($cleanReason) < 5 || mb_strlen($cleanReason) > 255) {
            $errors['reason'] = ['A reason between 5 and 255 characters is required.'];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $newValues = [
            'base_pay' => Money::fromCents($baseCents),
            'base_distance_km' => (string) $distVal,
            'per_extra_km_pay' => Money::fromCents($extraCents),
            'max_pay' => Money::fromCents($maxCents),
            'max_cod_cash_on_hand' => Money::fromCents($maxCodCents),
            'enforce_rider_schedule' => $enforceSchedule,
            'auto_batch_enabled' => $autoBatchEnabled,
        ];

        $oldValues = [
            'base_pay' => $current['base_pay'],
            'base_distance_km' => (string) $current['base_distance_km'],
            'per_extra_km_pay' => $current['per_extra_km_pay'],
            'max_pay' => $current['max_pay'],
            'max_cod_cash_on_hand' => $current['max_cod_cash_on_hand'],
            'enforce_rider_schedule' => $current['enforce_rider_schedule'],
            'auto_batch_enabled' => $current['auto_batch_enabled'],
        ];

        DB::transaction(function () use ($admin, $oldValues, $newValues, $cleanReason, $request): void {
            $now = now();
            $entries = [
                'riders.base_pay' => [$newValues['base_pay'], 'decimal', 'riders', 'Base rider compensation up to base distance (PHP).'],
                'riders.base_distance_km' => [$newValues['base_distance_km'], 'decimal', 'riders', 'Base distance covered by base rider pay (km).'],
                'riders.per_extra_km_pay' => [$newValues['per_extra_km_pay'], 'decimal', 'riders', 'Additional rider compensation per extra km (PHP).'],
                'riders.max_pay' => [$newValues['max_pay'], 'decimal', 'riders', 'Maximum rider compensation per delivery order (PHP).'],
                'riders.max_cod_cash_on_hand' => [$newValues['max_cod_cash_on_hand'], 'decimal', 'riders', 'Maximum unconfirmed COD cash-on-hand cap per rider (PHP).'],
                'dispatch.enforce_rider_schedule' => [$newValues['enforce_rider_schedule'] ? 'true' : 'false', 'boolean', 'dispatch', 'Whether riders must be inside their approved schedule to go online.'],
                'dispatch.auto_batch_enabled' => [$newValues['auto_batch_enabled'] ? 'true' : 'false', 'boolean', 'dispatch', 'Whether R3 automatic multi-order batching is enabled.'],
            ];

            foreach ($entries as $key => [$val, $type, $group, $desc]) {
                DB::table('platform_settings')->updateOrInsert(
                    ['setting_key' => $key],
                    [
                        'setting_value' => $val,
                        'value_type' => $type,
                        'setting_group' => $group,
                        'description' => $desc,
                        'updated_by' => $admin->user_id,
                        'updated_at' => $now,
                    ],
                );
            }

            $this->auditLogService->record(
                actorUserId: (int) $admin->user_id,
                action: 'platform_rider_operations.updated',
                entityType: 'platform_settings',
                entityId: 'riders.base_pay',
                oldValues: $oldValues,
                newValues: $newValues,
                reason: $cleanReason,
                request: $request,
            );
        });

        // Bounded per-batch reconciliation after Tx 0 commits when auto_batch_enabled transitions true -> false.
        if ($oldValues['auto_batch_enabled'] === true && $newValues['auto_batch_enabled'] === false) {
            app(\App\Features\Riders\Services\DispatchOfferService::class)->reconcileAfterAutoBatchDisabled($admin, $request);
        }

        return $this->getRiderOperationsSettings();
    }
}

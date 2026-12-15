<?php

namespace App\Features\Riders\Services;

use App\Features\Reviews\Services\PlatformSettingsService;
use App\Features\Riders\Support\RiderScheduleStore;
use App\Models\User;
use App\Support\AuditLogService;
use App\Support\FileStorageService;
use App\Support\Money;
use App\Support\Storage\StoragePurpose;
use App\Support\WorkspaceAccessResolver;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class RiderService
{
    public const AVAILABILITY_STATUSES = [
        'offline',
        'online',
        'temporarily_unavailable',
    ];

    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly WorkspaceAccessResolver $workspaceAccessResolver,
        private readonly FileStorageService $fileStorageService,
        private readonly ?PlatformSettingsService $platformSettingsService = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function getDashboard(User $user): array
    {
        $rider = $this->requireRiderRecord($user);
        $this->refreshOnlineTtlIfOnline((int) $rider->rider_id);
        $availability = $this->getAvailabilityState((int) $rider->rider_id);
        $riderOps = ($this->platformSettingsService ?? app(PlatformSettingsService::class))->getRiderOperationsSettings();

        $todayStart = now('Asia/Manila')->startOfDay()->utc();
        $completedToday = DB::table('deliveries')
            ->where('rider_id', $rider->rider_id)
            ->where('delivery_status', 'delivered')
            ->where('delivered_at', '>=', $todayStart)
            ->count();

        $activeDelivery = DB::table('deliveries as d')
            ->join('orders as o', 'o.order_id', '=', 'd.order_id')
            ->join('restaurants as r', 'r.restaurant_id', '=', 'o.restaurant_id')
            ->where('d.rider_id', $rider->rider_id)
            ->whereIn('d.delivery_status', ['accepted', 'picked_up'])
            ->select([
                'd.delivery_id',
                'd.order_id',
                'd.delivery_status',
                'd.accepted_at',
                'd.picked_up_at',
                'o.order_reference',
                'o.total_amount',
                'r.restaurant_name',
            ])
            ->first();

        $codExposureService = app(RiderCodExposureService::class);
        $exposureCents = $codExposureService->calculateRiderExposureCents((int) $rider->rider_id);
        $limitCents = $codExposureService->getMaxCodCashOnHandCents($riderOps);
        $remainingCents = max(0, $limitCents - $exposureCents);

        return [
            'rider' => $this->formatRiderProfile($user, $rider, $availability),
            'availability' => $availability,
            'schedule_eligibility' => [
                'on_approved_schedule' => $this->isRiderOnApprovedSchedule($rider),
                'enforce_rider_schedule' => (bool) $riderOps['enforce_rider_schedule'],
            ],
            'stats' => [
                'completed_today' => $completedToday,
                'has_active_delivery' => $activeDelivery !== null,
            ],
            'active_delivery' => $activeDelivery,
            'cod_exposure' => [
                'current_exposure' => round($exposureCents / 100, 2),
                'current_exposure_formatted' => Money::fromCents($exposureCents),
                'max_cod_cash_on_hand' => round($limitCents / 100, 2),
                'max_cod_cash_on_hand_formatted' => Money::fromCents($limitCents),
                'remaining_capacity' => round($remainingCents / 100, 2),
                'remaining_capacity_formatted' => Money::fromCents($remainingCents),
                'usage_percentage' => $limitCents > 0 ? round(($exposureCents / $limitCents) * 100, 1) : 0.0,
                'at_limit' => $limitCents > 0 ? $remainingCents === 0 : $exposureCents > 0,
                'exceeds_limit' => $exposureCents > $limitCents,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getProfile(User $user): array
    {
        $rider = $this->requireRiderRecord($user);
        $availability = $this->getAvailabilityState((int) $rider->rider_id);

        return $this->formatRiderProfile($user, $rider, $availability);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function updateProfile(User $user, array $validated, Request $request): array
    {
        $rider = $this->requireRiderRecord($user);

        $updates = [];
        foreach ([
            'emergency_contact_name',
            'emergency_contact_relationship',
            'emergency_contact_phone',
            'emergency_contact_alt_phone',
        ] as $field) {
            if (array_key_exists($field, $validated)) {
                $updates[$field] = $validated[$field];
            }
        }

        $syncHubs = array_key_exists('preferred_hubs', $validated);
        $syncShifts = array_key_exists('preferred_shifts', $validated);
        $syncDays = array_key_exists('available_days', $validated);

        $auditNewValues = $updates;
        if ($syncHubs) {
            $auditNewValues['preferred_hubs'] = $validated['preferred_hubs'];
        }
        if ($syncShifts) {
            $auditNewValues['preferred_shifts'] = is_array($validated['preferred_shifts']) && $validated['preferred_shifts'] !== []
                ? implode(',', $validated['preferred_shifts'])
                : null;
        }
        if ($syncDays) {
            $auditNewValues['available_days'] = is_array($validated['available_days']) && $validated['available_days'] !== []
                ? implode(',', $validated['available_days'])
                : null;
        }

        if ($updates !== [] || $syncHubs || $syncShifts || $syncDays) {
            DB::transaction(function () use ($rider, $updates, $validated, $syncDays, $syncShifts, $syncHubs, $user, $auditNewValues, $request): void {
                if ($updates !== []) {
                    $updates['updated_at'] = now();
                    DB::table('riders')->where('rider_id', $rider->rider_id)->update($updates);
                } else {
                    DB::table('riders')->where('rider_id', $rider->rider_id)->update(['updated_at' => now()]);
                }

                RiderScheduleStore::syncRider(
                    riderId: (int) $rider->rider_id,
                    availableDays: $syncDays && is_array($validated['available_days']) ? $validated['available_days'] : null,
                    preferredShifts: $syncShifts && is_array($validated['preferred_shifts']) ? $validated['preferred_shifts'] : null,
                    preferredHubs: $syncHubs ? $validated['preferred_hubs'] : null,
                    syncDays: $syncDays,
                    syncShifts: $syncShifts,
                    syncHubs: $syncHubs,
                );

                $this->auditLogService->record(
                    actorUserId: (int) $user->user_id,
                    action: 'rider_profile_updated',
                    entityType: 'riders',
                    entityId: $rider->rider_id,
                    newValues: $auditNewValues,
                    request: $request,
                );
            });
        }

        return $this->getProfile($user);
    }

    /**
     * @return array<string, mixed>
     */
    public function updateAvailability(
        User $user,
        string $status,
        Request $request,
        ?int $zoneCityId = null,
        ?bool $stopAfterCurrentTrip = null,
    ): array {
        $rider = $this->workspaceAccessResolver->requireActiveRider(
            user: $user,
            inactiveAccountMessage: 'Only active riders with an active account can change online availability.',
            inactiveRiderMessage: 'Only active riders with an active account can change online availability.',
        );

        $previous = $this->getAvailabilityState((int) $rider->rider_id);
        $now = CarbonImmutable::now();

        if ($status !== 'online') {
            $releasedOfferedBatchId = null;
            $nextState = DB::transaction(function () use ($rider, $status, $now, &$releasedOfferedBatchId): array {
                // Serialize offline transition with rider assignment via riders row lock.
                DB::table('riders')
                    ->where('rider_id', $rider->rider_id)
                    ->lockForUpdate()
                    ->first();

                $hasActiveBatch = DB::table('delivery_batches')
                    ->where('rider_id', $rider->rider_id)
                    ->whereIn('batch_status', ['accepted', 'in_progress', 'paused_emergency'])
                    ->exists();

                $hasActiveDelivery = DB::table('deliveries')
                    ->where('rider_id', $rider->rider_id)
                    ->whereIn('delivery_status', ['accepted', 'picked_up', 'in_transit'])
                    ->exists();

                if ($hasActiveBatch || $hasActiveDelivery) {
                    throw new ConflictHttpException('Cannot go offline while handling an unfinished delivery.');
                }

                // Release any pending offered batch cleanly before going offline (Tx 2 escalates after commit).
                $offeredBatch = DB::table('delivery_batches')
                    ->where('rider_id', $rider->rider_id)
                    ->where('batch_status', 'offered')
                    ->where('dispatch_state', 'offered')
                    ->lockForUpdate()
                    ->first();

                if ($offeredBatch) {
                    $releasedOfferedBatchId = (int) $offeredBatch->batch_id;
                    $nowStr = $now->toDateTimeString();

                    DB::table('batch_offer_attempts')
                        ->where('batch_id', $releasedOfferedBatchId)
                        ->where('dispatch_round', (int) $offeredBatch->dispatch_round)
                        ->where('rider_id', (int) $rider->rider_id)
                        ->where('attempt_status', 'offered')
                        ->update([
                            'attempt_status' => 'expired',
                            'responded_at' => $nowStr,
                            'updated_at' => $nowStr,
                        ]);

                    DB::table('delivery_batches')
                        ->where('batch_id', $releasedOfferedBatchId)
                        ->update([
                            'rider_id' => null,
                            'dispatch_state' => 'building',
                            'offer_expires_at' => null,
                            'updated_at' => $nowStr,
                        ]);

                    DB::table('deliveries')
                        ->where('batch_id', $releasedOfferedBatchId)
                        ->whereNotIn('delivery_status', ['cancelled', 'failed', 'delivered'])
                        ->update([
                            'delivery_status' => 'pending_assignment',
                            'updated_at' => $nowStr,
                        ]);
                }

                $offlineState = [
                    'status' => $status,
                    'is_online' => false,
                    'zone_city_id' => null,
                    'zone_city_name' => null,
                    'stop_after_current_trip' => false,
                    'updated_at' => $now->toIso8601String(),
                    'expires_at' => null,
                ];

                Cache::put($this->availabilityKey((int) $rider->rider_id), $offlineState, $now->addDays(7));

                return $offlineState;
            });

            if ($releasedOfferedBatchId !== null) {
                app(DispatchOfferService::class)->escalateReleasedBatch($releasedOfferedBatchId, $now, $request);
            }
        } elseif ($status === 'online') {
            DB::transaction(function () use ($rider): void {
                DB::table('riders')
                    ->where('rider_id', $rider->rider_id)
                    ->lockForUpdate()
                    ->first();

                $hasPausedBatch = DB::table('delivery_batches')
                    ->where('rider_id', $rider->rider_id)
                    ->where('batch_status', 'paused_emergency')
                    ->exists();

                if ($hasPausedBatch) {
                    throw new ConflictHttpException('Cannot go online while your delivery batch is paused for an emergency.');
                }
            });

            $riderOps = ($this->platformSettingsService ?? app(PlatformSettingsService::class))->getRiderOperationsSettings();
            if ((bool) $riderOps['enforce_rider_schedule'] && ! $this->isRiderOnApprovedSchedule($rider, $now)) {
                abort(403, 'Forbidden: you can only go online during your approved schedule.');
            }

            $resolvedCityId = $zoneCityId ?? (int) ($previous['zone_city_id'] ?? $rider->base_city_id);
            $city = $this->resolveActiveZoneCity($resolvedCityId);

            $ttlSeconds = $this->onlineTtlSeconds();
            $expiresAt = $now->addSeconds($ttlSeconds);

            $nextState = [
                'status' => 'online',
                'is_online' => true,
                'zone_city_id' => (int) $city->city_id,
                'zone_city_name' => (string) $city->city_name,
                'stop_after_current_trip' => $stopAfterCurrentTrip ?? (bool) ($previous['stop_after_current_trip'] ?? false),
                'updated_at' => $now->toIso8601String(),
                'expires_at' => $expiresAt->toIso8601String(),
            ];

            Cache::put($this->availabilityKey((int) $rider->rider_id), $nextState, $expiresAt);

            $dispatchOfferService = app(DispatchOfferService::class);
            if ($dispatchOfferService->isAutoBatchEnabled()) {
                $dispatchOfferService->dispatchPendingBatches((int) $city->city_id, $now);
            }
        }

        $this->auditLogService->record(
            actorUserId: (int) $user->user_id,
            action: 'rider_availability_changed',
            entityType: 'riders',
            entityId: $rider->rider_id,
            oldValues: [
                'status' => $previous['status'],
                'zone_city_id' => $previous['zone_city_id'] ?? null,
            ],
            newValues: [
                'status' => $status,
                'zone_city_id' => $nextState['zone_city_id'],
            ],
            request: $request,
        );

        return $nextState;
    }

    private function requireRiderRecord(User $user): object
    {
        $rider = DB::table('riders as r')
            ->leftJoin('cities as c', 'c.city_id', '=', 'r.base_city_id')
            ->where('r.user_id', $user->user_id)
            ->select(['r.*', 'c.city_name as base_city_name'])
            ->first();

        abort_unless($rider !== null, 404, 'Rider profile not found.');

        return $rider;
    }

    public function isOnline(int $riderId): bool
    {
        $state = $this->getAvailabilityState($riderId);

        return ($state['status'] ?? 'offline') === 'online';
    }

    /**
     * Post-commit cache transition after an emergency pause.
     *
     * @return array<string, mixed>
     */
    public function markTemporarilyUnavailableAfterEmergency(int $riderId, ?CarbonImmutable $now = null): array
    {
        $ts = ($now ?? CarbonImmutable::now())->setTimezone((string) config('app.timezone', 'Asia/Manila'));
        $state = [
            'status' => 'temporarily_unavailable',
            'is_online' => false,
            'zone_city_id' => null,
            'zone_city_name' => null,
            'stop_after_current_trip' => false,
            'updated_at' => $ts->toIso8601String(),
            'expires_at' => null,
        ];

        Cache::put($this->availabilityKey($riderId), $state, $ts->addDays(7));

        return $state;
    }

    public function refreshOnlineTtlIfOnline(int $riderId): void
    {
        $state = $this->getAvailabilityState($riderId);
        if (($state['status'] ?? 'offline') !== 'online') {
            return;
        }

        $now = CarbonImmutable::now();
        $ttlSeconds = $this->onlineTtlSeconds();
        $expiresAt = $now->addSeconds($ttlSeconds);

        $state['updated_at'] = $now->toIso8601String();
        $state['expires_at'] = $expiresAt->toIso8601String();

        Cache::put($this->availabilityKey($riderId), $state, $expiresAt);
    }

    public function isRiderOnApprovedSchedule(object $rider, ?CarbonImmutable $at = null): bool
    {
        $manilaNow = ($at ?? CarbonImmutable::now())->setTimezone('Asia/Manila');
        $dayKey = strtolower($manilaNow->format('D'));

        if (property_exists($rider, 'available_days') && property_exists($rider, 'preferred_shifts')) {
            $days = is_array($rider->available_days)
                ? RiderScheduleStore::normalizeDays($rider->available_days)
                : RiderScheduleStore::normalizeDays(explode(',', (string) ($rider->available_days ?? '')));
            $shifts = is_array($rider->preferred_shifts)
                ? RiderScheduleStore::normalizeShifts($rider->preferred_shifts)
                : RiderScheduleStore::normalizeShifts(explode(',', (string) ($rider->preferred_shifts ?? '')));
        } else {
            $schedule = RiderScheduleStore::loadForRider((int) $rider->rider_id);
            $days = $schedule['available_days'];
            $shifts = $schedule['preferred_shifts'];
        }

        if ($days !== [] && ! in_array($dayKey, $days, true)) {
            return false;
        }

        if ($shifts === [] || in_array('flexible', $shifts, true)) {
            return true;
        }

        $windows = (array) config('salo.riders.shift_windows', []);
        $currentHm = $manilaNow->format('H:i');

        foreach ($shifts as $shift) {
            $range = $windows[$shift] ?? null;
            if (! is_array($range) || count($range) < 2) {
                continue;
            }

            [$start, $end] = [$range[0], $range[1]];
            if ($start <= $end) {
                if ($currentHm >= $start && $currentHm <= $end) {
                    return true;
                }
            } else {
                // Overnight window (e.g., 21:00 - 02:00)
                if ($currentHm >= $start || $currentHm <= $end) {
                    return true;
                }
            }
        }

        return false;
    }

    private function resolveActiveZoneCity(int $cityId): object
    {
        $city = DB::table('cities')
            ->where('city_id', $cityId)
            ->first(['city_id', 'province_id', 'city_name']);

        if (! $city) {
            throw ValidationException::withMessages([
                'zone_city_id' => ['Selected service zone city does not exist.'],
            ]);
        }

        $isCovered = DB::table('platform_service_areas')
            ->where('is_active', 1)
            ->where(function ($q) use ($city): void {
                $q->where('city_id', $city->city_id)
                    ->orWhere(function ($provWide) use ($city): void {
                        $provWide->where('province_id', $city->province_id)
                            ->whereNull('city_id');
                    });
            })
            ->exists();

        if (! $isCovered) {
            throw ValidationException::withMessages([
                'zone_city_id' => ['Selected city is not an active SALO service area.'],
            ]);
        }

        return $city;
    }

    private function onlineTtlSeconds(): int
    {
        return max(60, (int) config('salo.riders.online_ttl_seconds', 600));
    }

    /**
     * @return array<string, mixed>
     */
    public function getAvailabilityState(int $riderId): array
    {
        $cached = Cache::get($this->availabilityKey($riderId));

        if (is_array($cached) && isset($cached['status'])) {
            if ($cached['status'] === 'online' && ! empty($cached['expires_at'])) {
                $expiresAt = CarbonImmutable::parse((string) $cached['expires_at']);
                if ($expiresAt->lte(CarbonImmutable::now())) {
                    $expiredState = [
                        'status' => 'offline',
                        'is_online' => false,
                        'zone_city_id' => null,
                        'zone_city_name' => null,
                        'stop_after_current_trip' => false,
                        'updated_at' => $cached['updated_at'] ?? null,
                        'expires_at' => null,
                    ];
                    Cache::forget($this->availabilityKey($riderId));

                    return $expiredState;
                }
            }

            return [
                'status' => (string) $cached['status'],
                'is_online' => $cached['status'] === 'online',
                'zone_city_id' => $cached['zone_city_id'] ?? null,
                'zone_city_name' => $cached['zone_city_name'] ?? null,
                'stop_after_current_trip' => (bool) ($cached['stop_after_current_trip'] ?? false),
                'updated_at' => $cached['updated_at'] ?? null,
                'expires_at' => $cached['expires_at'] ?? null,
            ];
        }

        return [
            'status' => 'offline',
            'is_online' => false,
            'zone_city_id' => null,
            'zone_city_name' => null,
            'stop_after_current_trip' => false,
            'updated_at' => null,
            'expires_at' => null,
        ];
    }

    private function availabilityKey(int $riderId): string
    {
        return "rider:availability:{$riderId}";
    }

    /**
     * @param  array<string, mixed>  $availability
     * @return array<string, mixed>
     */
    private function formatRiderProfile(User $user, object $rider, array $availability): array
    {
        $schedule = RiderScheduleStore::loadForRider((int) $rider->rider_id);

        return [
            'rider_id' => (int) $rider->rider_id,
            'user_id' => (int) $user->user_id,
            'first_name' => $user->first_name,
            'middle_initial' => $user->middle_initial,
            'last_name' => $user->last_name,
            'email' => $user->email,
            'phone_number' => $user->phone_number,
            'vehicle_type' => $rider->vehicle_type,
            'vehicle_brand' => $rider->vehicle_brand,
            'vehicle_model' => $rider->vehicle_model,
            'vehicle_color' => $rider->vehicle_color,
            'vehicle_year' => $rider->vehicle_year ? (int) $rider->vehicle_year : null,
            'plate_number' => $rider->plate_number,
            'base_city' => $rider->base_city_name,
            'preferred_hubs' => RiderScheduleStore::formatHubsCsv($schedule['preferred_hubs']),
            'preferred_shifts' => $schedule['preferred_shifts'],
            'available_days' => $schedule['available_days'],
            'emergency_contact_name' => $rider->emergency_contact_name,
            'emergency_contact_relationship' => $rider->emergency_contact_relationship,
            'emergency_contact_phone' => $rider->emergency_contact_phone,
            'rider_status' => $rider->rider_status,
            'approved_at' => $rider->approved_at,
            'profile_photo' => ! empty($rider->profile_photo)
                ? $this->fileStorageService->publicUrl((string) $rider->profile_photo)
                : null,
            'availability' => $availability,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function uploadProfilePhoto(User $user, UploadedFile $photo, Request $request): array
    {
        $rider = $this->requireRiderRecord($user);
        $oldPath = $rider->profile_photo ?? null;
        $riderName = trim(implode(' ', array_filter([
            $user->first_name,
            $user->last_name,
        ]))) ?: ($user->username ?: 'Rider');

        $stored = $this->fileStorageService->storePublicImageForPurpose(
            file: $photo,
            purpose: StoragePurpose::RIDER_PROFILE_PHOTO,
            ownerContext: [
                'rider_user_id' => (int) $user->user_id,
                'rider_id' => (int) $rider->rider_id,
                'rider_name' => $riderName,
            ],
            localDirectory: 'riders/'.((int) $rider->rider_id).'/profile',
            fieldName: 'photo',
        );

        $newPath = $stored['path'];

        try {
            DB::transaction(function () use ($rider, $newPath, $oldPath, $user, $request): void {
                DB::table('riders')
                    ->where('rider_id', $rider->rider_id)
                    ->update([
                        'profile_photo' => $newPath,
                        'updated_at' => now(),
                    ]);

                $this->auditLogService->record(
                    actorUserId: (int) $user->user_id,
                    action: 'rider_profile_photo_updated',
                    entityType: 'riders',
                    entityId: (int) $rider->rider_id,
                    oldValues: ['profile_photo' => $oldPath],
                    newValues: ['profile_photo' => $newPath],
                    request: $request,
                );
            });
        } catch (\Throwable $e) {
            $this->fileStorageService->deleteIfUnreferenced('public', $newPath, fn (): bool => false);
            throw $e;
        }

        if ($oldPath !== null && $oldPath !== '' && $oldPath !== $newPath) {
            $this->fileStorageService->deleteIfUnreferenced(
                'public',
                (string) $oldPath,
                fn (string $path): bool => DB::table('riders')->where('profile_photo', $path)->exists(),
            );
        }

        return $this->getProfile($user);
    }

    /**
     * @return array<string, mixed>
     */
    public function removeProfilePhoto(User $user, Request $request): array
    {
        $rider = $this->requireRiderRecord($user);
        $oldPath = $rider->profile_photo ?? null;

        if ($oldPath !== null && $oldPath !== '') {
            DB::transaction(function () use ($rider, $oldPath, $user, $request): void {
                DB::table('riders')
                    ->where('rider_id', $rider->rider_id)
                    ->update([
                        'profile_photo' => null,
                        'updated_at' => now(),
                    ]);

                $this->auditLogService->record(
                    actorUserId: (int) $user->user_id,
                    action: 'rider_profile_photo_removed',
                    entityType: 'riders',
                    entityId: (int) $rider->rider_id,
                    oldValues: ['profile_photo' => $oldPath],
                    newValues: ['profile_photo' => null],
                    request: $request,
                );
            });

            $this->fileStorageService->deleteIfUnreferenced(
                'public',
                (string) $oldPath,
                fn (string $path): bool => DB::table('riders')->where('profile_photo', $path)->exists(),
            );
        }

        return $this->getProfile($user);
    }
}

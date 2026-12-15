<?php

namespace App\Features\Riders\Support;

use Illuminate\Support\Facades\DB;

final class RiderScheduleStore
{
    public const VALID_DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    public const VALID_SHIFTS = ['breakfast', 'lunch', 'afternoon', 'dinner', 'late_night', 'flexible'];

    /**
     * @param  array<int, int>  $riderIds
     * @return array<int, array{available_days: array<int, string>, preferred_shifts: array<int, string>, preferred_hubs: array<int, string>}>
     */
    public static function loadForRiders(array $riderIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $riderIds), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $result = [];
        foreach ($ids as $id) {
            $result[$id] = [
                'available_days' => [],
                'preferred_shifts' => [],
                'preferred_hubs' => [],
            ];
        }

        $dayOrder = array_flip(self::VALID_DAYS);
        $shiftOrder = array_flip(self::VALID_SHIFTS);

        $dayRows = DB::table('rider_available_days')
            ->whereIn('rider_id', $ids)
            ->get(['rider_id', 'day_of_week']);

        foreach ($dayRows as $row) {
            $result[(int) $row->rider_id]['available_days'][] = (string) $row->day_of_week;
        }

        $shiftRows = DB::table('rider_preferred_shifts')
            ->whereIn('rider_id', $ids)
            ->get(['rider_id', 'shift_window']);

        foreach ($shiftRows as $row) {
            $result[(int) $row->rider_id]['preferred_shifts'][] = (string) $row->shift_window;
        }

        $hubRows = DB::table('rider_preferred_hubs')
            ->whereIn('rider_id', $ids)
            ->orderBy('sort_order')
            ->orderBy('rider_hub_id')
            ->get(['rider_id', 'hub_name']);

        foreach ($hubRows as $row) {
            $result[(int) $row->rider_id]['preferred_hubs'][] = (string) $row->hub_name;
        }

        foreach ($result as $id => &$entry) {
            usort($entry['available_days'], static fn (string $a, string $b): int => ($dayOrder[$a] ?? 99) <=> ($dayOrder[$b] ?? 99));
            usort($entry['preferred_shifts'], static fn (string $a, string $b): int => ($shiftOrder[$a] ?? 99) <=> ($shiftOrder[$b] ?? 99));
        }
        unset($entry);

        return $result;
    }

    /**
     * @return array{available_days: array<int, string>, preferred_shifts: array<int, string>, preferred_hubs: array<int, string>}
     */
    public static function loadForRider(int $riderId): array
    {
        $map = self::loadForRiders([$riderId]);

        return $map[$riderId] ?? [
            'available_days' => [],
            'preferred_shifts' => [],
            'preferred_hubs' => [],
        ];
    }

    /**
     * @param  array<int, string>|null  $availableDays
     * @param  array<int, string>|null  $preferredShifts
     * @param  array<int, string>|string|null  $preferredHubs
     */
    public static function syncRider(
        int $riderId,
        ?array $availableDays = null,
        ?array $preferredShifts = null,
        array|string|null $preferredHubs = null,
        bool $syncDays = false,
        bool $syncShifts = false,
        bool $syncHubs = false,
    ): void {
        if ($syncDays) {
            DB::table('rider_available_days')->where('rider_id', $riderId)->delete();
            $days = self::normalizeDays($availableDays ?? []);
            if ($days !== []) {
                DB::table('rider_available_days')->insert(array_map(
                    static fn (string $d): array => ['rider_id' => $riderId, 'day_of_week' => $d],
                    $days,
                ));
            }
        }

        if ($syncShifts) {
            DB::table('rider_preferred_shifts')->where('rider_id', $riderId)->delete();
            $shifts = self::normalizeShifts($preferredShifts ?? []);
            if ($shifts !== []) {
                DB::table('rider_preferred_shifts')->insert(array_map(
                    static fn (string $s): array => ['rider_id' => $riderId, 'shift_window' => $s],
                    $shifts,
                ));
            }
        }

        if ($syncHubs) {
            DB::table('rider_preferred_hubs')->where('rider_id', $riderId)->delete();
            $hubs = self::parseHubs($preferredHubs);
            if ($hubs !== []) {
                $rows = [];
                foreach ($hubs as $idx => $hub) {
                    $rows[] = [
                        'rider_id' => $riderId,
                        'hub_name' => mb_substr($hub, 0, 100),
                        'sort_order' => $idx,
                    ];
                }
                DB::table('rider_preferred_hubs')->insert($rows);
            }
        }
    }

    /**
     * @param  array<int, int>  $requestIds
     * @return array<int, array{previous: array{available_days: array<int, string>, preferred_shifts: array<int, string>, preferred_hubs: array<int, string>}, requested: array{available_days: array<int, string>, preferred_shifts: array<int, string>, preferred_hubs: array<int, string>}}>
     */
    public static function loadForRequests(array $requestIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $requestIds), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $empty = [
            'available_days' => [],
            'preferred_shifts' => [],
            'preferred_hubs' => [],
        ];

        $result = [];
        foreach ($ids as $id) {
            $result[$id] = [
                'previous' => $empty,
                'requested' => $empty,
            ];
        }

        $dayOrder = array_flip(self::VALID_DAYS);
        $shiftOrder = array_flip(self::VALID_SHIFTS);

        $dayRows = DB::table('rider_schedule_request_days')
            ->whereIn('schedule_request_id', $ids)
            ->get(['schedule_request_id', 'scope', 'day_of_week']);

        foreach ($dayRows as $row) {
            $result[(int) $row->schedule_request_id][(string) $row->scope]['available_days'][] = (string) $row->day_of_week;
        }

        $shiftRows = DB::table('rider_schedule_request_shifts')
            ->whereIn('schedule_request_id', $ids)
            ->get(['schedule_request_id', 'scope', 'shift_window']);

        foreach ($shiftRows as $row) {
            $result[(int) $row->schedule_request_id][(string) $row->scope]['preferred_shifts'][] = (string) $row->shift_window;
        }

        $hubRows = DB::table('rider_schedule_request_hubs')
            ->whereIn('schedule_request_id', $ids)
            ->orderBy('sort_order')
            ->orderBy('request_hub_id')
            ->get(['schedule_request_id', 'scope', 'hub_name']);

        foreach ($hubRows as $row) {
            $result[(int) $row->schedule_request_id][(string) $row->scope]['preferred_hubs'][] = (string) $row->hub_name;
        }

        foreach ($result as $id => &$scopes) {
            foreach (['previous', 'requested'] as $scope) {
                usort($scopes[$scope]['available_days'], static fn (string $a, string $b): int => ($dayOrder[$a] ?? 99) <=> ($dayOrder[$b] ?? 99));
                usort($scopes[$scope]['preferred_shifts'], static fn (string $a, string $b): int => ($shiftOrder[$a] ?? 99) <=> ($shiftOrder[$b] ?? 99));
            }
        }
        unset($scopes);

        return $result;
    }

    /**
     * @param  array<int, string>  $days
     * @param  array<int, string>  $shifts
     * @param  array<int, string>|string|null  $hubs
     */
    public static function syncRequestScope(
        int $requestId,
        string $scope,
        array $days,
        array $shifts,
        array|string|null $hubs,
    ): void {
        $cleanDays = self::normalizeDays($days);
        $cleanShifts = self::normalizeShifts($shifts);
        $cleanHubs = self::parseHubs($hubs);

        DB::table('rider_schedule_request_days')
            ->where('schedule_request_id', $requestId)
            ->where('scope', $scope)
            ->delete();

        if ($cleanDays !== []) {
            DB::table('rider_schedule_request_days')->insert(array_map(
                static fn (string $d): array => [
                    'schedule_request_id' => $requestId,
                    'scope' => $scope,
                    'day_of_week' => $d,
                ],
                $cleanDays,
            ));
        }

        DB::table('rider_schedule_request_shifts')
            ->where('schedule_request_id', $requestId)
            ->where('scope', $scope)
            ->delete();

        if ($cleanShifts !== []) {
            DB::table('rider_schedule_request_shifts')->insert(array_map(
                static fn (string $s): array => [
                    'schedule_request_id' => $requestId,
                    'scope' => $scope,
                    'shift_window' => $s,
                ],
                $cleanShifts,
            ));
        }

        DB::table('rider_schedule_request_hubs')
            ->where('schedule_request_id', $requestId)
            ->where('scope', $scope)
            ->delete();

        if ($cleanHubs !== []) {
            $rows = [];
            foreach ($cleanHubs as $idx => $hub) {
                $rows[] = [
                    'schedule_request_id' => $requestId,
                    'scope' => $scope,
                    'hub_name' => mb_substr($hub, 0, 100),
                    'sort_order' => $idx,
                ];
            }
            DB::table('rider_schedule_request_hubs')->insert($rows);
        }
    }

    /**
     * @param  array<int, mixed>  $days
     * @return array<int, string>
     */
    public static function normalizeDays(array $days): array
    {
        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $d): string => strtolower(trim((string) $d)), $days),
            static fn (string $d): bool => in_array($d, self::VALID_DAYS, true),
        )));
    }

    /**
     * @param  array<int, mixed>  $shifts
     * @return array<int, string>
     */
    public static function normalizeShifts(array $shifts): array
    {
        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $s): string => strtolower(trim((string) $s)), $shifts),
            static fn (string $s): bool => in_array($s, self::VALID_SHIFTS, true),
        )));
    }

    /**
     * @param  array<int, mixed>|string|null  $hubs
     * @return array<int, string>
     */
    public static function parseHubs(array|string|null $hubs): array
    {
        if ($hubs === null) {
            return [];
        }

        if (is_array($hubs)) {
            $items = array_map(static fn (mixed $h): string => trim((string) $h), $hubs);
        } else {
            $raw = trim($hubs);
            if ($raw === '') {
                return [];
            }
            $items = array_map('trim', explode(',', $raw));
        }

        return array_values(array_unique(array_filter($items, static fn (string $h): bool => $h !== '')));
    }

    /**
     * @param  array<int, string>  $hubs
     */
    public static function formatHubsCsv(array $hubs): ?string
    {
        return $hubs !== [] ? implode(', ', $hubs) : null;
    }
}

<?php

namespace App\Features\Reservations\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReservationDurationTiers
{
    public const MIN_DURATION_MINUTES = 30;
    public const MAX_DURATION_MINUTES = 360;

    /**
     * @return array<int, array{min_guests: int, max_guests: ?int, duration_minutes: int}>
     */
    public static function defaultTiers(): array
    {
        $configured = config('salo.reservations.default_duration_tiers');
        if (is_array($configured) && $configured !== []) {
            return array_values(array_map(static fn (array $tier): array => [
                'min_guests' => (int) ($tier['min_guests'] ?? 1),
                'max_guests' => isset($tier['max_guests']) && $tier['max_guests'] !== null ? (int) $tier['max_guests'] : null,
                'duration_minutes' => (int) ($tier['duration_minutes'] ?? 90),
            ], $configured));
        }

        return [
            ['min_guests' => 1, 'max_guests' => 4, 'duration_minutes' => 90],
            ['min_guests' => 5, 'max_guests' => 8, 'duration_minutes' => 120],
            ['min_guests' => 9, 'max_guests' => 12, 'duration_minutes' => 150],
            ['min_guests' => 13, 'max_guests' => null, 'duration_minutes' => 180],
        ];
    }

    /**
     * @return array<int, array{min_guests: int, max_guests: ?int, duration_minutes: int}>
     */
    public static function resolveTiers(mixed $rawJsonOrArray, ?int $legacyDurationMinutes = null): array
    {
        $decoded = null;
        if (is_string($rawJsonOrArray) && trim($rawJsonOrArray) !== '') {
            $parsed = json_decode($rawJsonOrArray, true);
            if (is_array($parsed) && $parsed !== []) {
                $decoded = $parsed;
            }
        } elseif (is_array($rawJsonOrArray) && $rawJsonOrArray !== []) {
            $decoded = $rawJsonOrArray;
        }

        if ($decoded !== null) {
            return array_values(array_map(static fn (array $tier): array => [
                'min_guests' => max(1, (int) ($tier['min_guests'] ?? 1)),
                'max_guests' => isset($tier['max_guests']) && $tier['max_guests'] !== null ? (int) $tier['max_guests'] : null,
                'duration_minutes' => max(self::MIN_DURATION_MINUTES, (int) ($tier['duration_minutes'] ?? 90)),
            ], $decoded));
        }

        if ($legacyDurationMinutes !== null && $legacyDurationMinutes !== 90) {
            $clamped = max(self::MIN_DURATION_MINUTES, min(self::MAX_DURATION_MINUTES, $legacyDurationMinutes));

            return [
                ['min_guests' => 1, 'max_guests' => null, 'duration_minutes' => $clamped],
            ];
        }

        return self::defaultTiers();
    }

    public static function resolveDurationMinutes(
        int $partySize,
        mixed $rawJsonOrArray,
        ?int $legacyDurationMinutes = null,
    ): int {
        $size = max(1, $partySize);
        $tiers = self::resolveTiers($rawJsonOrArray, $legacyDurationMinutes);

        foreach ($tiers as $tier) {
            $min = (int) $tier['min_guests'];
            $max = $tier['max_guests'] !== null ? (int) $tier['max_guests'] : null;
            if ($size >= $min && ($max === null || $size <= $max)) {
                return (int) $tier['duration_minutes'];
            }
        }

        $last = end($tiers);
        if (is_array($last) && isset($last['duration_minutes'])) {
            return (int) $last['duration_minutes'];
        }

        return max(self::MIN_DURATION_MINUTES, (int) ($legacyDurationMinutes ?? config('salo.reservations.default_duration_minutes', 90)));
    }

    /**
     * Validate and normalize a restaurant's custom duration tiers payload.
     *
     * @return array<int, array{min_guests: int, max_guests: ?int, duration_minutes: int}>
     */
    public static function validateTiers(mixed $input): array
    {
        if (! is_array($input) || $input === []) {
            throw ValidationException::withMessages([
                'reservation_duration_tiers' => ['Duration tiers must be a non-empty list of party-size tiers.'],
            ]);
        }

        $normalized = [];
        $count = count($input);

        foreach (array_values($input) as $idx => $tier) {
            if (! is_array($tier)) {
                throw ValidationException::withMessages([
                    'reservation_duration_tiers' => ['Each duration tier must be an object.'],
                ]);
            }

            if (! isset($tier['min_guests']) || ! is_numeric($tier['min_guests'])) {
                throw ValidationException::withMessages([
                    "reservation_duration_tiers.{$idx}.min_guests" => ['Minimum guests must be a positive integer.'],
                ]);
            }
            $min = (int) $tier['min_guests'];
            if ($min < 1 || (string) $min !== trim((string) $tier['min_guests'])) {
                throw ValidationException::withMessages([
                    "reservation_duration_tiers.{$idx}.min_guests" => ['Minimum guests must be at least 1.'],
                ]);
            }

            $rawMax = $tier['max_guests'] ?? null;
            $max = null;
            if ($rawMax !== null && $rawMax !== '') {
                if (! is_numeric($rawMax) || (int) $rawMax < $min || (string) (int) $rawMax !== trim((string) $rawMax)) {
                    throw ValidationException::withMessages([
                        "reservation_duration_tiers.{$idx}.max_guests" => ['Maximum guests must be greater than or equal to minimum guests.'],
                    ]);
                }
                $max = (int) $rawMax;
            } elseif ($idx < $count - 1) {
                throw ValidationException::withMessages([
                    "reservation_duration_tiers.{$idx}.max_guests" => ['Only the final duration tier may have an open-ended max_guests.'],
                ]);
            }

            if (! isset($tier['duration_minutes']) || ! is_numeric($tier['duration_minutes'])) {
                throw ValidationException::withMessages([
                    "reservation_duration_tiers.{$idx}.duration_minutes" => ['Duration minutes must be a valid integer.'],
                ]);
            }
            $duration = (int) $tier['duration_minutes'];
            if (
                $duration < self::MIN_DURATION_MINUTES
                || $duration > self::MAX_DURATION_MINUTES
                || $duration % 15 !== 0
            ) {
                throw ValidationException::withMessages([
                    "reservation_duration_tiers.{$idx}.duration_minutes" => [
                        'Duration must be between '.self::MIN_DURATION_MINUTES.' and '.self::MAX_DURATION_MINUTES.' minutes in 15-minute increments.',
                    ],
                ]);
            }

            $normalized[] = [
                'min_guests' => $min,
                'max_guests' => $max,
                'duration_minutes' => $duration,
            ];
        }

        // Enforce strictly ordered, non-overlapping, gap-free coverage starting at 1
        if ($normalized[0]['min_guests'] !== 1) {
            throw ValidationException::withMessages([
                'reservation_duration_tiers.0.min_guests' => ['The first duration tier must start at 1 guest.'],
            ]);
        }

        for ($i = 1; $i < $count; $i++) {
            $prevMax = $normalized[$i - 1]['max_guests'];
            $currMin = $normalized[$i]['min_guests'];

            if ($prevMax === null) {
                throw ValidationException::withMessages([
                    "reservation_duration_tiers.{$i}.min_guests" => ['No tiers may follow an open-ended tier.'],
                ]);
            }

            if ($currMin <= $prevMax) {
                throw ValidationException::withMessages([
                    "reservation_duration_tiers.{$i}.min_guests" => ['Duration tiers must not overlap and must be ordered from smallest to largest party size.'],
                ]);
            }

            if ($currMin !== $prevMax + 1) {
                throw ValidationException::withMessages([
                    "reservation_duration_tiers.{$i}.min_guests" => ['Duration tiers must be contiguous without gaps in party size coverage.'],
                ]);
            }
        }

        if ($normalized[$count - 1]['max_guests'] !== null) {
            throw ValidationException::withMessages([
                'reservation_duration_tiers.'.($count - 1).'.max_guests' => ['The final duration tier must be open-ended (null max_guests) so all larger party sizes are covered.'],
            ]);
        }

        return $normalized;
    }

    /**
     * Load normalized duration tiers for a restaurant from restaurant_reservation_duration_tiers.
     *
     * @return array<int, array{min_guests: int, max_guests: ?int, duration_minutes: int}>
     */
    public static function loadForRestaurant(int $restaurantId, ?int $legacyDurationMinutes = null): array
    {
        $rows = DB::table('restaurant_reservation_duration_tiers')
            ->where('restaurant_id', $restaurantId)
            ->orderBy('sort_order')
            ->orderBy('min_guests')
            ->get(['min_guests', 'max_guests', 'duration_minutes']);

        if ($rows->isNotEmpty()) {
            return $rows->map(static fn (object $r): array => [
                'min_guests' => (int) $r->min_guests,
                'max_guests' => $r->max_guests !== null ? (int) $r->max_guests : null,
                'duration_minutes' => (int) $r->duration_minutes,
            ])->values()->all();
        }

        return self::resolveTiers(null, $legacyDurationMinutes);
    }

    /**
     * Replace a restaurant's normalized duration tiers (pass null to reset to defaults).
     *
     * @param  array<int, array<string, mixed>>|null  $tiers
     * @return array<int, array{min_guests: int, max_guests: ?int, duration_minutes: int}>|null
     */
    public static function syncForRestaurant(int $restaurantId, ?array $tiers): ?array
    {
        DB::table('restaurant_reservation_duration_tiers')
            ->where('restaurant_id', $restaurantId)
            ->delete();

        if ($tiers === null) {
            return null;
        }

        $validated = self::validateTiers($tiers);
        $now = now();
        $rows = [];
        foreach ($validated as $idx => $tier) {
            $rows[] = [
                'restaurant_id' => $restaurantId,
                'min_guests' => $tier['min_guests'],
                'max_guests' => $tier['max_guests'],
                'duration_minutes' => $tier['duration_minutes'],
                'sort_order' => $idx,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('restaurant_reservation_duration_tiers')->insert($rows);

        return $validated;
    }
}

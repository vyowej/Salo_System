<?php

namespace App\Features\Riders\Services;

use App\Features\Orders\Services\DeliveryFeeCalculator;
use App\Support\Money;

class RiderCompensationCalculator
{
    private const METER_TOLERANCE = 0.001;

    /**
     * Calculate deterministic rider compensation (in integer centavos) from coordinates and settings.
     * Independent of customer delivery_fee.
     *
     * @param  array{
     *   base_pay_cents?: int,
     *   base_distance_km?: float,
     *   per_extra_km_pay_cents?: int,
     *   max_pay_cents?: int
     * }  $settings
     * @return array{
     *   distance_km: float|null,
     *   compensation_cents: int,
     *   compensation: string,
     *   used_fallback: bool
     * }
     */
    public function calculate(
        ?float $restaurantLat,
        ?float $restaurantLng,
        ?float $deliveryLat,
        ?float $deliveryLng,
        array $settings = [],
    ): array {
        $basePayCents = max(0, (int) ($settings['base_pay_cents'] ?? Money::parseStrictCents((string) config('salo.riders.base_pay', '35.00'))));
        $baseDistanceKm = max(0.001, (float) ($settings['base_distance_km'] ?? config('salo.riders.base_distance_km', 2.0)));
        $perExtraKmCents = max(0, (int) ($settings['per_extra_km_pay_cents'] ?? Money::parseStrictCents((string) config('salo.riders.per_extra_km_pay', '8.00'))));
        $maxPayCents = max($basePayCents, (int) ($settings['max_pay_cents'] ?? Money::parseStrictCents((string) config('salo.riders.max_pay', '120.00'))));

        if (
            $restaurantLat === null
            || $restaurantLng === null
            || $deliveryLat === null
            || $deliveryLng === null
            || ! is_finite($restaurantLat)
            || ! is_finite($restaurantLng)
            || ! is_finite($deliveryLat)
            || ! is_finite($deliveryLng)
        ) {
            $fallbackCents = min($basePayCents, $maxPayCents);

            return [
                'distance_km' => null,
                'compensation_cents' => $fallbackCents,
                'compensation' => Money::fromCents($fallbackCents),
                'used_fallback' => true,
            ];
        }

        $meters = DeliveryFeeCalculator::haversineMeters($restaurantLat, $restaurantLng, $deliveryLat, $deliveryLng);
        $distanceKm = round($meters / 1000.0, 1);

        $baseDistanceMeters = $baseDistanceKm * 1000.0;
        $extraMeters = $meters - $baseDistanceMeters;

        if ($extraMeters <= self::METER_TOLERANCE) {
            $compCents = $basePayCents;
        } else {
            $extraKm = max(1, (int) ceil(($extraMeters - self::METER_TOLERANCE) / 1000.0));
            $compCents = $basePayCents + ($extraKm * $perExtraKmCents);
        }

        $compCents = min($compCents, $maxPayCents);

        return [
            'distance_km' => $distanceKm,
            'compensation_cents' => $compCents,
            'compensation' => Money::fromCents($compCents),
            'used_fallback' => false,
        ];
    }
}

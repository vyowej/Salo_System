<?php

namespace App\Features\Admin\Controllers;

use App\Features\Reviews\Services\PlatformSettingsService;
use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminConfigController extends Controller
{
    public function publicDeliveryFee(PlatformSettingsService $settings): JsonResponse
    {
        $config = $settings->getFeesConfig();

        return ApiResponse::success([
            'flat_delivery_fee' => $config['base_fee'],
            'flat_delivery_fee_formatted' => $config['base_fee_formatted'],
            'base_fee' => $config['base_fee'],
            'base_fee_formatted' => $config['base_fee_formatted'],
            'base_distance_km' => $config['base_distance_km'],
            'per_extra_km' => $config['per_extra_km'],
            'per_extra_km_formatted' => $config['per_extra_km_formatted'],
            'max_fee' => $config['max_fee'],
            'max_fee_formatted' => $config['max_fee_formatted'],
        ], 'Delivery fee retrieved successfully.');
    }

    public function fees(PlatformSettingsService $settings): JsonResponse
    {
        $resPricing = $settings->getReservationPricingSettings();

        return ApiResponse::success(
            array_merge($settings->getFeesConfig(), [
                'reservation_booking_fee' => (float) $resPricing['booking_fee'],
                'reservation_booking_fee_formatted' => $resPricing['booking_fee'],
                'reservation_payment_hold_minutes' => $resPricing['payment_hold_minutes'],
            ]),
            'Fee configuration retrieved successfully.',
        );
    }

    public function updateFees(Request $request, PlatformSettingsService $settings): JsonResponse
    {
        $data = $settings->updateDeliveryFeeConfig(
            admin: $request->user(),
            input: $request->only([
                'base_fee',
                'flat_delivery_fee',
                'base_distance_km',
                'per_extra_km',
                'max_fee',
            ]),
            reason: $request->input('reason'),
            request: $request,
        );

        if ($request->hasAny(['reservation_booking_fee', 'reservation_payment_hold_minutes'])) {
            $resPricing = $settings->updateReservationPricingSettings(
                admin: $request->user(),
                input: $request->only(['reservation_booking_fee', 'reservation_payment_hold_minutes']),
                reason: $request->input('reason'),
                request: $request,
            );
            $data['reservation_booking_fee'] = (float) $resPricing['booking_fee'];
            $data['reservation_booking_fee_formatted'] = $resPricing['booking_fee'];
            $data['reservation_payment_hold_minutes'] = $resPricing['payment_hold_minutes'];
        }

        return ApiResponse::success($data, 'Delivery fee configuration updated successfully.');
    }

    public function platformConfig(): JsonResponse
    {
        return ApiResponse::success([
            'configurable' => false,
            'items' => [],
        ], 'No additional platform settings are configurable yet.');
    }

    public function riderOperations(PlatformSettingsService $settings): JsonResponse
    {
        $config = $settings->getRiderOperationsSettings();

        return ApiResponse::success([
            'base_pay' => (float) $config['base_pay'],
            'base_pay_formatted' => $config['base_pay'],
            'base_distance_km' => (float) $config['base_distance_km'],
            'per_extra_km_pay' => (float) $config['per_extra_km_pay'],
            'per_extra_km_pay_formatted' => $config['per_extra_km_pay'],
            'max_pay' => (float) $config['max_pay'],
            'max_pay_formatted' => $config['max_pay'],
            'max_cod_cash_on_hand' => (float) $config['max_cod_cash_on_hand'],
            'max_cod_cash_on_hand_formatted' => $config['max_cod_cash_on_hand'],
            'enforce_rider_schedule' => (bool) $config['enforce_rider_schedule'],
            'auto_batch_enabled' => (bool) ($config['auto_batch_enabled'] ?? false),
            'source' => $config['source'],
            'updated_at' => $config['updated_at'],
        ], 'Rider operations configuration retrieved successfully.');
    }

    public function updateRiderOperations(Request $request, PlatformSettingsService $settings): JsonResponse
    {
        $config = $settings->updateRiderOperationsSettings(
            admin: $request->user(),
            input: $request->only([
                'base_pay',
                'base_distance_km',
                'per_extra_km_pay',
                'max_pay',
                'max_cod_cash_on_hand',
                'enforce_rider_schedule',
                'auto_batch_enabled',
            ]),
            reason: $request->input('reason'),
            request: $request,
        );

        return ApiResponse::success([
            'base_pay' => (float) $config['base_pay'],
            'base_pay_formatted' => $config['base_pay'],
            'base_distance_km' => (float) $config['base_distance_km'],
            'per_extra_km_pay' => (float) $config['per_extra_km_pay'],
            'per_extra_km_pay_formatted' => $config['per_extra_km_pay'],
            'max_pay' => (float) $config['max_pay'],
            'max_pay_formatted' => $config['max_pay'],
            'max_cod_cash_on_hand' => (float) $config['max_cod_cash_on_hand'],
            'max_cod_cash_on_hand_formatted' => $config['max_cod_cash_on_hand'],
            'enforce_rider_schedule' => (bool) $config['enforce_rider_schedule'],
            'auto_batch_enabled' => (bool) ($config['auto_batch_enabled'] ?? false),
            'source' => $config['source'],
            'updated_at' => $config['updated_at'],
        ], 'Rider operations configuration updated successfully.');
    }
}

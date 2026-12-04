<?php

namespace App\Features\Locations\Requests;

use App\Features\Locations\Services\RiderTrackingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class RecordRiderLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'delivery_id' => ['nullable', 'integer', 'min:1'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy_meters' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'heading' => ['nullable', 'numeric', 'between:0,360'],
            'speed_mps' => ['nullable', 'numeric', 'min:0'],
            'recorded_at' => ['nullable', 'date'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $rawLat = $this->input('latitude');
            $rawLng = $this->input('longitude');

            if (! is_numeric($rawLat) || ! is_numeric($rawLng)) {
                return;
            }

            $lat = (float) $rawLat;
            $lng = (float) $rawLng;

            if (! is_finite($lat) || ! is_finite($lng)) {
                $validator->errors()->add('latitude', 'Coordinates must be finite numbers.');
                return;
            }

            if ($lat === 0.0 && $lng === 0.0) {
                $validator->errors()->add('latitude', 'Coordinates cannot be (0, 0).');
            }

            if ($this->filled('recorded_at') && ! $validator->errors()->has('recorded_at')) {
                $tz = (string) config('app.timezone', 'Asia/Manila');
                $skewSeconds = RiderTrackingService::maxFutureSkewSeconds();
                $recordedAt = CarbonImmutable::parse((string) $this->input('recorded_at'))->setTimezone($tz);
                if ($recordedAt->greaterThan(CarbonImmutable::now($tz)->addSeconds($skewSeconds))) {
                    $validator->errors()->add(
                        'recorded_at',
                        "The recorded_at timestamp cannot be more than {$skewSeconds} seconds in the future."
                    );
                }
            }
        });
    }
}

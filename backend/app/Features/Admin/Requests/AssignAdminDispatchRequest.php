<?php

namespace App\Features\Admin\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AssignAdminDispatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'rider_id' => ['required', 'integer', 'min:1'],
            'batch_id' => ['nullable', 'integer', 'min:1', 'required_without:order_id', 'prohibits:order_id'],
            'order_id' => ['nullable', 'integer', 'min:1', 'required_without:batch_id', 'prohibits:batch_id'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}

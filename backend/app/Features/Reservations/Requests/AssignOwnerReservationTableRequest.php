<?php

namespace App\Features\Reservations\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AssignOwnerReservationTableRequest extends FormRequest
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
            'table_id' => ['nullable', 'integer', 'min:1', 'required_without_all:combination_id,table_ids'],
            'combination_id' => ['nullable', 'integer', 'min:1', 'required_without_all:table_id,table_ids'],
            'table_ids' => ['nullable', 'array', 'min:1', 'max:12', 'required_without_all:table_id,combination_id'],
            'table_ids.*' => ['required_with:table_ids', 'integer', 'min:1'],
        ];
    }
}

<?php

namespace App\Http\Requests\Logistics;

use Illuminate\Foundation\Http\FormRequest;

class CreateLogisticsErrandRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'from_location_id' => ['required', 'integer', 'min:1'],
            'from_location_name' => ['nullable', 'string', 'max:255'],
            'to_location_id' => ['required', 'integer', 'min:1'],
            'to_location_name' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:1000'],
            'service_amount' => ['nullable', 'numeric', 'min:0'],
            'amount_charge' => ['nullable', 'numeric', 'min:0'],
            'callback_url' => ['nullable', 'url', 'max:500'],
            'narration' => ['nullable', 'string', 'max:255'],
        ];
    }
}

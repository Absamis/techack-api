<?php

namespace App\Http\Requests\Logistics;

use Illuminate\Foundation\Http\FormRequest;

class GetLogisticsQuoteRequest extends FormRequest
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
            'to_location_id' => ['required', 'integer', 'min:1'],
            'service_amount' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}

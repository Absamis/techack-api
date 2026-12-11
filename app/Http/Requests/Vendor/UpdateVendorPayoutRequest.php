<?php

namespace App\Http\Requests\Vendor;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateVendorPayoutRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('currency') && is_string($this->input('currency'))) {
            $this->merge([
                'currency' => strtoupper($this->input('currency')),
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'current_password'],
            'payout_method' => ['required', 'string', Rule::in(['bank_transfer', 'mobile_money'])],
            'bank_name' => ['required_if:payout_method,bank_transfer', 'nullable', 'string', 'max:150'],
            'bank_code' => ['nullable', 'string', 'max:50'],
            'provider' => ['required_if:payout_method,mobile_money', 'nullable', 'string', 'max:100'],
            'account_name' => ['required', 'string', 'max:150'],
            'account_number' => ['required', 'string', 'min:4', 'max:50'],
            'currency' => ['required', 'string', 'size:3'],
        ];
    }
}

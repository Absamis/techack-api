<?php

namespace App\Http\Requests\Vendor;

use Illuminate\Foundation\Http\FormRequest;

class UpdateVendorProductStockRequest extends FormRequest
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
            'stock' => ['nullable', 'integer', 'min:0', 'required_without:adjustment', 'prohibits:adjustment'],
            'adjustment' => ['nullable', 'integer', 'required_without:stock', 'prohibits:stock'],
        ];
    }
}

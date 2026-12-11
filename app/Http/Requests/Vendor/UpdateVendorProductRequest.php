<?php

namespace App\Http\Requests\Vendor;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateVendorProductRequest extends FormRequest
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
        $product = $this->route('product');
        $productId = $product instanceof Product ? $product->id : $product;
        $vendorId = $this->user()?->vendor?->id;

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:255',
                'alpha_dash',
                Rule::unique('products', 'slug')->ignore($productId),
            ],
            'sku' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('products', 'sku')
                    ->where('vendor_id', $vendorId)
                    ->ignore($productId),
            ],
            'description' => ['nullable', 'string'],
            'price' => ['sometimes', 'required', 'numeric', 'min:0'],
            'compare_at_price' => ['nullable', 'numeric', 'min:0'],
            'stock' => ['sometimes', 'integer', 'min:0'],
            'category' => ['nullable', 'string', 'max:100'],
            'image_url' => ['nullable', 'url', 'max:1000'],
            'images' => ['nullable', 'array', 'max:10'],
            'images.*' => ['required', 'url', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Validate cross-field pricing rules when updating partially.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $compareAt = $this->input('compare_at_price');

                if ($compareAt === null || ! is_numeric($compareAt)) {
                    return;
                }

                $product = $this->route('product');
                $effectivePrice = $this->has('price')
                    ? $this->input('price')
                    : ($product instanceof Product ? $product->price : null);

                if ($effectivePrice !== null && is_numeric($effectivePrice) && (float) $compareAt < (float) $effectivePrice) {
                    $validator->errors()->add(
                        'compare_at_price',
                        'The compare at price must be greater than or equal to the price.'
                    );
                }
            },
        ];
    }
}

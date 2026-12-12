<?php

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class CheckoutRequest extends FormRequest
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
        $isAuthenticated = $this->user('sanctum') !== null;

        $passwordRules = $isAuthenticated
            ? ['nullable', 'string']
            : array_filter([
                'required',
                'string',
                Password::defaults(),
                $this->has('password_confirmation') ? 'confirmed' : null,
            ]);

        return [
            'customer_name' => [$isAuthenticated ? 'sometimes' : 'required', 'required', 'string', 'max:255'],
            'customer_email' => [$isAuthenticated ? 'sometimes' : 'required', 'required', 'string', 'email', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'password' => array_values($passwordRules),
            'shipping_address' => ['required', 'string', 'max:255'],
            'shipping_city' => ['required', 'string', 'max:120'],
            'shipping_state' => ['nullable', 'string', 'max:120'],
            'shipping_country' => ['required', 'string', 'max:120'],
            'peearns_location_id' => ['nullable', 'integer', 'min:1'],
            'peearns_location_name' => ['nullable', 'string', 'max:255'],
            'shipping_fee' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'payment_method' => ['nullable', 'string', Rule::in(['card', 'bank_transfer', 'pay_on_delivery'])],
            'cart_token' => ['nullable', 'string', 'max:64'],
            'items' => ['nullable', 'array', 'min:1'],
            'items.*.product_id' => ['required_with:items', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:1', 'max:999'],
        ];
    }
}

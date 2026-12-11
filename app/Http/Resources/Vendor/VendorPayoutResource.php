<?php

namespace App\Http\Resources\Vendor;

use App\Models\Vendor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Vendor
 */
class VendorPayoutResource extends JsonResource
{
    /**
     * Transform the vendor's payout configuration into a masked summary array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed>|null $details */
        $details = $this->payout_details;

        if (! is_array($details) || $details === []) {
            return [
                'is_configured' => false,
                'payout_method' => null,
                'bank_name' => null,
                'bank_code' => null,
                'provider' => null,
                'account_name' => null,
                'account_number_masked' => null,
                'currency' => null,
                'updated_at' => null,
            ];
        }

        return [
            'is_configured' => true,
            'payout_method' => $details['payout_method'] ?? null,
            'bank_name' => $details['bank_name'] ?? null,
            'bank_code' => $details['bank_code'] ?? null,
            'provider' => $details['provider'] ?? null,
            'account_name' => $details['account_name'] ?? null,
            'account_number_masked' => $this->maskAccountNumber((string) ($details['account_number'] ?? '')),
            'currency' => $details['currency'] ?? null,
            'updated_at' => $details['updated_at'] ?? null,
        ];
    }

    /**
     * Mask all but the trailing four characters of an account number.
     */
    private function maskAccountNumber(string $accountNumber): ?string
    {
        if ($accountNumber === '') {
            return null;
        }

        $length = strlen($accountNumber);

        if ($length <= 4) {
            return str_repeat('*', $length);
        }

        return str_repeat('*', $length - 4).substr($accountNumber, -4);
    }
}

<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    /**
     * Determine whether the vendor can view the product in their catalog.
     */
    public function viewForVendor(User $user, Product $product): bool
    {
        return $this->ownsVendorProduct($user, $product);
    }

    /**
     * Determine whether the user can update the product.
     */
    public function update(User $user, Product $product): bool
    {
        if ($product->vendor_id !== null) {
            return $this->ownsVendorProduct($user, $product);
        }

        return $user->id === $product->user_id;
    }

    /**
     * Determine whether the user can delete the product.
     */
    public function delete(User $user, Product $product): bool
    {
        if ($product->vendor_id !== null) {
            return $this->ownsVendorProduct($user, $product);
        }

        return $user->id === $product->user_id;
    }

    /**
     * Determine whether the authenticated approved vendor owns the product.
     */
    private function ownsVendorProduct(User $user, Product $product): bool
    {
        return $user->isApprovedVendor()
            && $product->vendor_id !== null
            && $user->vendor->id === $product->vendor_id;
    }
}

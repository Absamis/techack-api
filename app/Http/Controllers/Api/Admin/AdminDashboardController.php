<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Enums\VendorStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminVendorResource;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class AdminDashboardController extends Controller
{
    /**
     * Return platform-wide summary metrics for administrators.
     */
    public function overview(): JsonResponse
    {
        $vendorsByStatus = [];
        foreach (VendorStatus::cases() as $status) {
            $vendorsByStatus[$status->value] = 0;
        }

        Vendor::query()
            ->select('status')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('status')
            ->get()
            ->each(function ($row) use (&$vendorsByStatus): void {
                $key = $row->status instanceof VendorStatus ? $row->status->value : (string) $row->status;
                if (array_key_exists($key, $vendorsByStatus)) {
                    $vendorsByStatus[$key] = (int) $row->total;
                }
            });

        $grossMerchandiseValue = (float) Order::query()
            ->where('payment_status', PaymentStatus::Paid->value)
            ->whereNotIn('status', OrderStatus::nonRevenueValues())
            ->sum('total');

        $pendingVendors = Vendor::query()
            ->with('user')
            ->where('status', VendorStatus::Pending->value)
            ->latest()
            ->limit(5)
            ->get();

        return response()->json([
            'data' => [
                'vendors' => [
                    'total' => array_sum($vendorsByStatus),
                    'by_status' => $vendorsByStatus,
                ],
                'products' => [
                    'total' => Product::query()->count(),
                    'active' => Product::query()->where('is_active', true)->count(),
                    'inactive' => Product::query()->where('is_active', false)->count(),
                    'out_of_stock' => Product::query()->where('stock', '<=', 0)->count(),
                ],
                'customers' => [
                    'total' => User::query()->where('role', UserRole::Customer->value)->count(),
                    'active' => User::query()->where('role', UserRole::Customer->value)->where('is_active', true)->count(),
                    'suspended' => User::query()->where('role', UserRole::Customer->value)->where('is_active', false)->count(),
                ],
                'orders' => [
                    'total' => Order::query()->count(),
                    'paid' => Order::query()->where('payment_status', PaymentStatus::Paid->value)->count(),
                    'gross_merchandise_value' => round($grossMerchandiseValue, 2),
                ],
                'pending_vendors' => AdminVendorResource::collection($pendingVendors),
            ],
        ], Response::HTTP_OK);
    }
}

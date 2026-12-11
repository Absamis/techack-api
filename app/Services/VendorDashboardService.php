<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Vendor;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class VendorDashboardService
{
    /**
     * Build the full dashboard analytics payload for a vendor.
     *
     * @param  array{period?: string, start_date?: string, end_date?: string, low_stock_threshold?: int|string}  $filters
     * @return array<string, mixed>
     */
    public function getOverview(Vendor $vendor, array $filters = []): array
    {
        $range = $this->resolveDateRange($filters);
        $lowStockThreshold = (int) ($filters['low_stock_threshold'] ?? 5);

        return [
            'period' => [
                'key' => $range['key'],
                'start_date' => $range['start']?->toISOString(),
                'end_date' => $range['end']->toISOString(),
            ],
            'summary' => $this->buildSummary($vendor, $range['start'], $range['end']),
            'products_summary' => $this->buildProductsSummary($vendor, $lowStockThreshold),
            'orders_by_status' => $this->buildOrdersByStatus($vendor, $range['start'], $range['end']),
            'revenue_chart' => $this->buildRevenueChart($vendor, $range['key'], $range['start'], $range['end']),
            'top_products' => $this->buildTopProducts($vendor, $range['start'], $range['end']),
            'low_stock_alerts' => $this->buildLowStockAlerts($vendor, $lowStockThreshold),
            'recent_orders' => $this->buildRecentOrders($vendor),
        ];
    }

    /**
     * Resolve the start and end bounds from the requested period filter.
     *
     * @param  array{period?: string, start_date?: string, end_date?: string}  $filters
     * @return array{key: string, start: ?CarbonInterface, end: CarbonInterface}
     */
    private function resolveDateRange(array $filters): array
    {
        $period = $filters['period'] ?? '30d';
        $now = Carbon::now();

        if ($period === 'custom' && isset($filters['start_date'], $filters['end_date'])) {
            return [
                'key' => 'custom',
                'start' => Carbon::parse($filters['start_date'])->startOfDay(),
                'end' => Carbon::parse($filters['end_date'])->endOfDay(),
            ];
        }

        $start = match ($period) {
            '7d' => $now->copy()->subDays(6)->startOfDay(),
            '30d' => $now->copy()->subDays(29)->startOfDay(),
            '90d' => $now->copy()->subDays(89)->startOfDay(),
            '12m' => $now->copy()->subMonths(11)->startOfMonth(),
            'all' => null,
            default => $now->copy()->subDays(29)->startOfDay(),
        };

        return [
            'key' => $period,
            'start' => $start,
            'end' => $now->copy()->endOfDay(),
        ];
    }

    /**
     * Build the primary KPI summary metrics for the vendor.
     *
     * @return array{
     *     total_revenue: float,
     *     all_time_revenue: float,
     *     total_orders: int,
     *     pending_orders: int,
     *     total_units_sold: int,
     *     average_order_value: float
     * }
     */
    private function buildSummary(Vendor $vendor, ?CarbonInterface $start, CarbonInterface $end): array
    {
        $periodPaidStats = $this->recognizedRevenueBaseQuery($vendor, $start, $end)
            ->selectRaw('COALESCE(SUM(order_items.subtotal), 0) as revenue')
            ->selectRaw('COALESCE(SUM(order_items.quantity), 0) as units_sold')
            ->selectRaw('COUNT(DISTINCT order_items.order_id) as paid_orders_count')
            ->first();

        $allTimeRevenue = (float) $this->recognizedRevenueBaseQuery($vendor, null, null)
            ->sum('order_items.subtotal');

        $totalOrders = (int) $this->vendorItemsInPeriodQuery($vendor, $start, $end)
            ->distinct('order_items.order_id')
            ->count('order_items.order_id');

        $pendingOrders = (int) $this->vendorItemsInPeriodQuery($vendor, $start, $end)
            ->where('order_items.fulfillment_status', OrderStatus::Pending->value)
            ->distinct('order_items.order_id')
            ->count('order_items.order_id');

        $totalRevenue = round((float) ($periodPaidStats->revenue ?? 0), 2);
        $paidOrdersCount = (int) ($periodPaidStats->paid_orders_count ?? 0);

        return [
            'total_revenue' => $totalRevenue,
            'all_time_revenue' => round($allTimeRevenue, 2),
            'total_orders' => $totalOrders,
            'pending_orders' => $pendingOrders,
            'total_units_sold' => (int) ($periodPaidStats->units_sold ?? 0),
            'average_order_value' => $paidOrdersCount > 0 ? round($totalRevenue / $paidOrdersCount, 2) : 0.0,
        ];
    }

    /**
     * Build product inventory counts for the vendor.
     *
     * @return array{
     *     total_products: int,
     *     active_products: int,
     *     inactive_products: int,
     *     out_of_stock_products: int,
     *     low_stock_products: int
     * }
     */
    private function buildProductsSummary(Vendor $vendor, int $lowStockThreshold): array
    {
        $base = Product::query()->where('vendor_id', $vendor->id);

        return [
            'total_products' => (clone $base)->count(),
            'active_products' => (clone $base)->where('is_active', true)->count(),
            'inactive_products' => (clone $base)->where('is_active', false)->count(),
            'out_of_stock_products' => (clone $base)->where('stock', '<=', 0)->count(),
            'low_stock_products' => (clone $base)
                ->where('stock', '>', 0)
                ->where('stock', '<=', $lowStockThreshold)
                ->count(),
        ];
    }

    /**
     * Count distinct vendor orders grouped by fulfillment status within the period.
     *
     * @return array<string, int>
     */
    private function buildOrdersByStatus(Vendor $vendor, ?CarbonInterface $start, CarbonInterface $end): array
    {
        $counts = [];
        foreach (OrderStatus::cases() as $status) {
            $counts[$status->value] = 0;
        }

        $rows = $this->vendorItemsInPeriodQuery($vendor, $start, $end)
            ->select('order_items.fulfillment_status')
            ->selectRaw('COUNT(DISTINCT order_items.order_id) as orders_count')
            ->groupBy('order_items.fulfillment_status')
            ->get();

        foreach ($rows as $row) {
            $key = $row->fulfillment_status instanceof OrderStatus
                ? $row->fulfillment_status->value
                : (string) $row->fulfillment_status;

            if (array_key_exists($key, $counts)) {
                $counts[$key] = (int) $row->orders_count;
            }
        }

        return $counts;
    }

    /**
     * Build a time-series revenue breakdown compatible with both MySQL and SQLite.
     *
     * @return array<int, array{date: string, revenue: float, orders_count: int, units_sold: int}>
     */
    private function buildRevenueChart(
        Vendor $vendor,
        string $periodKey,
        ?CarbonInterface $start,
        CarbonInterface $end
    ): array {
        $useMonthlyBuckets = $periodKey === '12m'
            || $periodKey === 'all'
            || ($start !== null && $start->diffInDays($end) > 90);

        $format = $useMonthlyBuckets ? 'Y-m' : 'Y-m-d';

        $rows = $this->recognizedRevenueBaseQuery($vendor, $start, $end)
            ->select([
                'order_items.order_id',
                'order_items.subtotal',
                'order_items.quantity',
                DB::raw('COALESCE(orders.placed_at, orders.created_at) as effective_date'),
            ])
            ->get();

        /** @var Collection<string, array{revenue: float, order_ids: array<int, bool>, units_sold: int}> $buckets */
        $buckets = collect();

        foreach ($rows as $row) {
            $bucketKey = Carbon::parse($row->effective_date)->format($format);
            $current = $buckets->get($bucketKey, [
                'revenue' => 0.0,
                'order_ids' => [],
                'units_sold' => 0,
            ]);

            $current['revenue'] += (float) $row->subtotal;
            $current['order_ids'][(int) $row->order_id] = true;
            $current['units_sold'] += (int) $row->quantity;

            $buckets->put($bucketKey, $current);
        }

        return $buckets
            ->sortKeys()
            ->map(fn (array $bucket, string $date): array => [
                'date' => $date,
                'revenue' => round($bucket['revenue'], 2),
                'orders_count' => count($bucket['order_ids']),
                'units_sold' => $bucket['units_sold'],
            ])
            ->values()
            ->all();
    }

    /**
     * Fetch the vendor's top-performing products within the period.
     *
     * @return array<int, array{
     *     product_id: ?int,
     *     name: string,
     *     slug: ?string,
     *     units_sold: int,
     *     revenue: float,
     *     current_stock: ?int
     * }>
     */
    private function buildTopProducts(Vendor $vendor, ?CarbonInterface $start, CarbonInterface $end): array
    {
        return $this->recognizedRevenueBaseQuery($vendor, $start, $end)
            ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->select([
                'order_items.product_id',
                'order_items.product_name',
                'order_items.product_slug',
                'products.stock as current_stock',
            ])
            ->selectRaw('SUM(order_items.quantity) as units_sold')
            ->selectRaw('SUM(order_items.subtotal) as revenue')
            ->groupBy([
                'order_items.product_id',
                'order_items.product_name',
                'order_items.product_slug',
                'products.stock',
            ])
            ->orderByDesc('revenue')
            ->orderByDesc('units_sold')
            ->limit(5)
            ->get()
            ->map(fn ($row): array => [
                'product_id' => $row->product_id !== null ? (int) $row->product_id : null,
                'name' => (string) $row->product_name,
                'slug' => $row->product_slug,
                'units_sold' => (int) $row->units_sold,
                'revenue' => round((float) $row->revenue, 2),
                'current_stock' => $row->current_stock !== null ? (int) $row->current_stock : null,
            ])
            ->all();
    }

    /**
     * Fetch active vendor products whose stock is at or below the threshold.
     *
     * @return array<int, array{
     *     id: int,
     *     name: string,
     *     slug: ?string,
     *     stock: int,
     *     price: float,
     *     category: ?string
     * }>
     */
    private function buildLowStockAlerts(Vendor $vendor, int $lowStockThreshold): array
    {
        return Product::query()
            ->where('vendor_id', $vendor->id)
            ->where('is_active', true)
            ->where('stock', '<=', $lowStockThreshold)
            ->orderBy('stock')
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name', 'slug', 'stock', 'price', 'category'])
            ->map(fn (Product $product): array => [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'stock' => $product->stock,
                'price' => (float) $product->price,
                'category' => $product->category,
            ])
            ->all();
    }

    /**
     * Fetch the 5 most recent orders containing items from this vendor.
     *
     * @return array<int, array{
     *     order_id: int,
     *     order_number: string,
     *     customer_name: string,
     *     payment_status: string,
     *     order_status: string,
     *     vendor_subtotal: float,
     *     items_count: int,
     *     fulfillment_statuses: array<int, string>,
     *     placed_at: ?string
     * }>
     */
    private function buildRecentOrders(Vendor $vendor): array
    {
        $orders = Order::query()
            ->whereHas('items', fn (Builder $query) => $query->where('vendor_id', $vendor->id))
            ->with(['items' => fn ($query) => $query->where('vendor_id', $vendor->id)])
            ->orderByRaw('COALESCE(placed_at, created_at) DESC')
            ->limit(5)
            ->get();

        return $orders->map(function (Order $order): array {
            $vendorItems = $order->items;

            return [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'customer_name' => $order->customer_name,
                'payment_status' => $order->payment_status->value,
                'order_status' => $order->status->value,
                'vendor_subtotal' => round((float) $vendorItems->sum('subtotal'), 2),
                'items_count' => (int) $vendorItems->sum('quantity'),
                'fulfillment_statuses' => $vendorItems
                    ->map(fn (OrderItem $item): string => $item->fulfillment_status->value)
                    ->unique()
                    ->values()
                    ->all(),
                'placed_at' => ($order->placed_at ?? $order->created_at)?->toISOString(),
            ];
        })->all();
    }

    /**
     * Base query for vendor order items joined to orders, optionally bounded by effective order date.
     *
     * @return Builder<OrderItem>
     */
    private function vendorItemsInPeriodQuery(
        Vendor $vendor,
        ?CarbonInterface $start,
        ?CarbonInterface $end
    ): Builder {
        return OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('order_items.vendor_id', $vendor->id)
            ->when($start !== null && $end !== null, function (Builder $query) use ($start, $end): void {
                $query->whereRaw(
                    'COALESCE(orders.placed_at, orders.created_at) BETWEEN ? AND ?',
                    [$start->toDateTimeString(), $end->toDateTimeString()]
                );
            });
    }

    /**
     * Base query for paid, non-cancelled, non-refunded vendor order items.
     *
     * @return Builder<OrderItem>
     */
    private function recognizedRevenueBaseQuery(
        Vendor $vendor,
        ?CarbonInterface $start,
        ?CarbonInterface $end
    ): Builder {
        return $this->vendorItemsInPeriodQuery($vendor, $start, $end)
            ->where('orders.payment_status', PaymentStatus::Paid->value)
            ->whereNotIn('order_items.fulfillment_status', OrderStatus::nonRevenueValues());
    }
}

<?php

namespace App\OrderService\Services;

use DateTimeZone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use OrderService\Models\Expense;
use OrderService\Models\Order;
use OrderService\Models\OrderItem;

class OrderAnalyticsService
{
    public const DEFAULT_TIMEZONE = 'Asia/Ho_Chi_Minh';

    /**
     * Trạng thái đơn hàng được phép ghi nhận doanh thu.
     * Chỉ tính đơn đã thanh toán và đang xử lý hoặc đã hoàn thành.
     * Loại trừ: cancelled, expired, pending_payment.
     *
     * @var list<string>
     */
    public const RECOGNIZED_ORDER_STATUSES = [
        OrderStateMachine::STATUS_PROCESSING,
        OrderStateMachine::STATUS_COMPLETED,
    ];

    /**
     * Chỉ ghi nhận doanh thu khi payment_status là 'paid'.
     * Loại trừ: unpaid, failed, refunded.
     */
    public const RECOGNIZED_PAYMENT_STATUS = 'paid';

    /**
     * Kiểm tra một đơn hàng có được ghi nhận doanh thu / lợi nhuận hay không.
     */
    public function isRevenueRecognized(Order $order): bool
    {
        return $order->payment_status === self::RECOGNIZED_PAYMENT_STATUS
            && in_array($order->status, self::RECOGNIZED_ORDER_STATUSES, true);
    }

    /**
     * Tính lợi nhuận gộp cho một đơn hàng dựa trên giá vốn snapshot.
     *
     * @return array{
     *     order_id: int,
     *     created_at: string,
     *     status: string,
     *     payment_status: string,
     *     is_recognized: bool,
     *     net_revenue: float,
     *     cost_of_goods_sold: float,
     *     gross_profit: float,
     *     gross_margin_percent: float,
     *     has_missing_cost_snapshot: bool
     * }
     */
    public function calculateOrderProfit(Order $order, ?string $timezone = null): array
    {
        $tz = $this->resolveTimezone($timezone);
        $isRecognized = $this->isRevenueRecognized($order);
        $items = $order->relationLoaded('items') ? $order->items : $order->items()->get();

        $netRevenue = $isRecognized ? round((float) $order->total_amount, 2) : 0.0;
        $hasMissingCost = false;

        $itemsCostSum = 0.0;
        foreach ($items as $item) {
            if ($item->cost_price_per_kg === null && (float) $item->total_cost_amount <= 0) {
                $hasMissingCost = true;
            }
            $itemsCostSum += (float) $item->total_cost_amount;
        }

        $orderCost = (float) $order->total_cost_amount;
        $costOfGoodsSold = $isRecognized
            ? round($orderCost > 0 ? $orderCost : $itemsCostSum, 2)
            : 0.0;

        $grossProfit = round($netRevenue - $costOfGoodsSold, 2);
        $grossMarginPercent = $this->safePercent($grossProfit, $netRevenue);

        return [
            'order_id' => (int) $order->id,
            'created_at' => $this->toReportingTimezone($order->created_at, $tz)->toIso8601String(),
            'status' => (string) $order->status,
            'payment_status' => (string) $order->payment_status,
            'is_recognized' => $isRecognized,
            'net_revenue' => $netRevenue,
            'cost_of_goods_sold' => $costOfGoodsSold,
            'gross_profit' => $grossProfit,
            'gross_margin_percent' => $grossMarginPercent,
            'has_missing_cost_snapshot' => $hasMissingCost,
        ];
    }

    /**
     * Xây dựng báo cáo thống kê kinh doanh đầy đủ 6 nhóm chỉ tiêu.
     *
     * @param  array{from?: string|null, to?: string|null, timezone?: string|null, top_limit?: int|null}  $filters
     * @return array<string, mixed>
     */
    public function buildDashboard(array $filters = []): array
    {
        $tz = $this->resolveTimezone($filters['timezone'] ?? null);
        $fromDate = ! empty($filters['from']) ? Carbon::parse((string) $filters['from'], $tz)->startOfDay() : null;
        $toDate = ! empty($filters['to']) ? Carbon::parse((string) $filters['to'], $tz)->endOfDay() : null;
        $topLimit = max(1, min(50, (int) ($filters['top_limit'] ?? 10)));

        $query = Order::query()->with('items')->orderBy('created_at', 'desc');

        if ($fromDate !== null) {
            $query->where('created_at', '>=', $fromDate->copy()->utc());
        }

        if ($toDate !== null) {
            $query->where('created_at', '<=', $toDate->copy()->utc());
        }

        /** @var Collection<int, Order> $allOrders */
        $allOrders = $query->get();

        /** @var Collection<int, Order> $recognizedOrders */
        $recognizedOrders = $allOrders
            ->filter(fn (Order $order): bool => $this->isRevenueRecognized($order))
            ->values();

        // 1. Nhóm chỉ tiêu Đơn hàng
        $statusCounts = [
            OrderStateMachine::STATUS_PENDING_PAYMENT => $allOrders->where('status', OrderStateMachine::STATUS_PENDING_PAYMENT)->count(),
            OrderStateMachine::STATUS_PROCESSING => $allOrders->where('status', OrderStateMachine::STATUS_PROCESSING)->count(),
            OrderStateMachine::STATUS_COMPLETED => $allOrders->where('status', OrderStateMachine::STATUS_COMPLETED)->count(),
            OrderStateMachine::STATUS_CANCELLED => $allOrders->where('status', OrderStateMachine::STATUS_CANCELLED)->count(),
            OrderStateMachine::STATUS_EXPIRED => $allOrders->where('status', OrderStateMachine::STATUS_EXPIRED)->count(),
        ];

        $refundedCount = $allOrders->where('payment_status', 'refunded')->count();

        $ordersGroup = [
            'total' => $allOrders->count(),
            'pending_payment' => $statusCounts[OrderStateMachine::STATUS_PENDING_PAYMENT],
            'processing' => $statusCounts[OrderStateMachine::STATUS_PROCESSING],
            'completed' => $statusCounts[OrderStateMachine::STATUS_COMPLETED],
            'cancelled' => $statusCounts[OrderStateMachine::STATUS_CANCELLED],
            'expired' => $statusCounts[OrderStateMachine::STATUS_EXPIRED],
            'refunded' => $refundedCount,
            'recognized' => $recognizedOrders->count(),
            'excluded_from_revenue' => $allOrders->count() - $recognizedOrders->count(),
        ];

        // 2. Nhóm chỉ tiêu Doanh thu (chỉ tính đơn đã thanh toán & processing/completed)
        $netRevenue = round((float) $recognizedOrders->sum('total_amount'), 2);
        $completedRevenue = round((float) $recognizedOrders->where('status', OrderStateMachine::STATUS_COMPLETED)->sum('total_amount'), 2);
        $subtotalRevenue = round((float) $recognizedOrders->sum(fn (Order $order): float => (float) ($order->subtotal_amount > 0 ? $order->subtotal_amount : $order->total_amount)), 2);
        $totalDiscount = round((float) $recognizedOrders->sum('discount_amount'), 2);

        $byDay = $this->bucketRevenue($recognizedOrders, $tz, 'Y-m-d');
        $byMonth = $this->bucketRevenue($recognizedOrders, $tz, 'Y-m');
        $byYear = $this->bucketRevenue($recognizedOrders, $tz, 'Y');

        $revenueGroup = [
            'total' => $netRevenue,
            'completed' => $completedRevenue,
            'net_revenue' => $netRevenue,
            'subtotal' => $subtotalRevenue,
            'discount' => $totalDiscount,
            'formatted_total' => $this->formatVnd($netRevenue),
            'formatted_completed' => $this->formatVnd($completedRevenue),
            'formatted_net_revenue' => $this->formatVnd($netRevenue),
            'by_day' => $byDay,
            'by_month' => $byMonth,
            'by_year' => $byYear,
        ];

        // Lookup fallback tên & danh mục từ product_sqlite nếu snapshot bị thiếu
        $productMeta = $this->loadProductMeta();

        // 3. & 4. & 6. Tổng hợp Sản phẩm, Danh mục, Khuyến mãi & Giá vốn từ các đơn hợp lệ
        $productAgg = [];
        $categoryAgg = [];
        $promoOrderIds = [];
        $promoItemCount = 0;
        $promoQuantityKg = 0.0;
        $promoGrossAmount = 0.0;
        $promoDiscountAmount = 0.0;
        $promoNetRevenue = 0.0;
        $promoCost = 0.0;
        $totalCostOfGoodsSold = 0.0;
        $missingCostItemCount = 0;
        $perOrderProfits = [];

        foreach ($recognizedOrders as $order) {
            $orderProfit = $this->calculateOrderProfit($order, $tz);
            $perOrderProfits[] = $orderProfit;
            $totalCostOfGoodsSold += $orderProfit['cost_of_goods_sold'];

            foreach ($order->items as $item) {
                $fruitId = (int) $item->fruit_id;
                $qty = round((float) $item->quantity_kg, 2);
                $lineTotal = $this->resolveItemLineTotal($item);
                $origUnitPrice = (float) ($item->original_unit_price ?? $item->unit_price);
                $itemGross = round($origUnitPrice * $qty, 2);
                $itemDiscount = round((float) $item->discount_amount, 2);
                $itemCost = round((float) $item->total_cost_amount, 2);

                if ($item->cost_price_per_kg === null && $itemCost <= 0) {
                    $missingCostItemCount++;
                }

                $meta = $productMeta[$fruitId] ?? [];
                $productName = $item->product_name ?: ($meta['name'] ?? "Trái cây #{$fruitId}");
                $categoryName = $item->category_name ?: ($meta['category_name'] ?? 'Chưa phân loại');

                // Product aggregation
                if (! isset($productAgg[$fruitId])) {
                    $productAgg[$fruitId] = [
                        'fruit_id' => $fruitId,
                        'product_name' => $productName,
                        'category_name' => $categoryName,
                        'quantity_kg' => 0.0,
                        'order_ids' => [],
                        'revenue' => 0.0,
                        'cost' => 0.0,
                    ];
                }
                $productAgg[$fruitId]['quantity_kg'] += $qty;
                $productAgg[$fruitId]['order_ids'][$order->id] = true;
                $productAgg[$fruitId]['revenue'] += $lineTotal;
                $productAgg[$fruitId]['cost'] += $itemCost;

                // Category aggregation
                if (! isset($categoryAgg[$categoryName])) {
                    $categoryAgg[$categoryName] = [
                        'category_name' => $categoryName,
                        'quantity_kg' => 0.0,
                        'order_ids' => [],
                        'revenue' => 0.0,
                        'cost' => 0.0,
                    ];
                }
                $categoryAgg[$categoryName]['quantity_kg'] += $qty;
                $categoryAgg[$categoryName]['order_ids'][$order->id] = true;
                $categoryAgg[$categoryName]['revenue'] += $lineTotal;
                $categoryAgg[$categoryName]['cost'] += $itemCost;

                // Promotion aggregation
                if ($item->is_promotion || $itemDiscount > 0) {
                    $promoOrderIds[$order->id] = true;
                    $promoItemCount++;
                    $promoQuantityKg += $qty;
                    $promoGrossAmount += $itemGross;
                    $promoDiscountAmount += $itemDiscount;
                    $promoNetRevenue += $lineTotal;
                    $promoCost += $itemCost;
                }
            }
        }

        $productRows = array_values(array_map(function (array $row): array {
            $revenue = round($row['revenue'], 2);
            $cost = round($row['cost'], 2);
            $profit = round($revenue - $cost, 2);

            return [
                'fruit_id' => $row['fruit_id'],
                'product_name' => $row['product_name'],
                'category_name' => $row['category_name'],
                'quantity_kg' => round($row['quantity_kg'], 2),
                'order_count' => count($row['order_ids']),
                'revenue' => $revenue,
                'cost' => $cost,
                'gross_profit' => $profit,
                'gross_margin_percent' => $this->safePercent($profit, $revenue),
            ];
        }, $productAgg));

        $bestSellers = $productRows;
        usort($bestSellers, static function (array $a, array $b): int {
            if ($b['quantity_kg'] !== $a['quantity_kg']) {
                return $b['quantity_kg'] <=> $a['quantity_kg'];
            }

            return $b['revenue'] <=> $a['revenue'];
        });
        $bestSellers = array_slice($bestSellers, 0, $topLimit);

        $slowMovers = $productRows;
        usort($slowMovers, static function (array $a, array $b): int {
            if ($a['quantity_kg'] !== $b['quantity_kg']) {
                return $a['quantity_kg'] <=> $b['quantity_kg'];
            }

            return $a['revenue'] <=> $b['revenue'];
        });
        $slowMovers = array_slice($slowMovers, 0, $topLimit);

        $categoriesGroup = array_values(array_map(function (array $row) use ($netRevenue): array {
            $revenue = round($row['revenue'], 2);
            $cost = round($row['cost'], 2);
            $profit = round($revenue - $cost, 2);

            return [
                'category_name' => $row['category_name'],
                'quantity_kg' => round($row['quantity_kg'], 2),
                'order_count' => count($row['order_ids']),
                'revenue' => $revenue,
                'cost' => $cost,
                'gross_profit' => $profit,
                'gross_margin_percent' => $this->safePercent($profit, $revenue),
                'revenue_share_percent' => $this->safePercent($revenue, $netRevenue),
            ];
        }, $categoryAgg));

        usort($categoriesGroup, static fn (array $a, array $b): int => $b['revenue'] <=> $a['revenue']);

        // 5. Nhóm chỉ tiêu Lợi nhuận
        $totalCostOfGoodsSold = round($totalCostOfGoodsSold, 2);
        $grossProfit = round($netRevenue - $totalCostOfGoodsSold, 2);
        $grossMarginPercent = $this->safePercent($grossProfit, $netRevenue);

        $totalExpenses = $this->calculateExpensesTotal($fromDate, $toDate);
        $netProfit = round($grossProfit - $totalExpenses, 2);
        $netMarginPercent = $this->safePercent($netProfit, $netRevenue);

        $profitGroup = [
            'net_revenue' => $netRevenue,
            'cost_of_goods_sold' => $totalCostOfGoodsSold,
            'gross_profit' => $grossProfit,
            'gross_margin_percent' => $grossMarginPercent,
            'total_expenses' => $totalExpenses,
            'net_profit' => $netProfit,
            'net_margin_percent' => $netMarginPercent,
            'missing_cost_items' => $missingCostItemCount,
            'formatted_gross_profit' => $this->formatVnd($grossProfit),
            'formatted_cost_of_goods_sold' => $this->formatVnd($totalCostOfGoodsSold),
            'formatted_total_expenses' => $this->formatVnd($totalExpenses),
            'formatted_net_profit' => $this->formatVnd($netProfit),
            'per_order' => array_slice($perOrderProfits, 0, 20),
        ];

        // 6. Nhóm chỉ tiêu Khuyến mãi
        $promoGrossAmount = round($promoGrossAmount, 2);
        $promoDiscountAmount = round($promoDiscountAmount, 2);
        $promoNetRevenue = round($promoNetRevenue, 2);
        $promoCost = round($promoCost, 2);
        $promoProfit = round($promoNetRevenue - $promoCost, 2);

        $promotionsGroup = [
            'order_count' => count($promoOrderIds),
            'item_count' => $promoItemCount,
            'quantity_kg' => round($promoQuantityKg, 2),
            'gross_amount' => $promoGrossAmount,
            'discount_amount' => $promoDiscountAmount,
            'net_revenue' => $promoNetRevenue,
            'cost' => $promoCost,
            'gross_profit' => $promoProfit,
            'gross_margin_percent' => $this->safePercent($promoProfit, $promoNetRevenue),
            'discount_rate_percent' => $this->safePercent($promoDiscountAmount, $promoGrossAmount),
            'formatted_net_revenue' => $this->formatVnd($promoNetRevenue),
            'formatted_discount_amount' => $this->formatVnd($promoDiscountAmount),
            'formatted_gross_profit' => $this->formatVnd($promoProfit),
        ];

        return [
            // Backward-compatible top-level keys
            'total_orders' => $ordersGroup['total'],
            'total_revenue' => $netRevenue,
            'completed_revenue' => $completedRevenue,
            'status_counts' => $statusCounts,
            'formatted_total_revenue' => $this->formatVnd($netRevenue),
            'formatted_completed_revenue' => $this->formatVnd($completedRevenue),

            // Metadata
            'meta' => [
                'timezone' => $tz,
                'from' => $fromDate?->toDateString(),
                'to' => $toDate?->toDateString(),
                'revenue_rule' => 'payment_status = paid AND status IN (processing, completed)',
                'excluded_rules' => [
                    'status IN (cancelled, expired, pending_payment)',
                    'payment_status IN (unpaid, failed, refunded)',
                ],
            ],

            // 6 Metric groups
            'orders' => $ordersGroup,
            'revenue' => $revenueGroup,
            'products' => [
                'best_sellers' => $bestSellers,
                'slow_movers' => $slowMovers,
                'total_unique_products' => count($productRows),
            ],
            'categories' => $categoriesGroup,
            'profit' => $profitGroup,
            'promotions' => $promotionsGroup,
        ];
    }

    /**
     * @param  Collection<int, Order>  $orders
     * @return list<array{period: string, order_count: int, net_revenue: float, cost_of_goods_sold: float, gross_profit: float}>
     */
    private function bucketRevenue(Collection $orders, string $timezone, string $format): array
    {
        $buckets = [];

        foreach ($orders as $order) {
            $period = $this->toReportingTimezone($order->created_at, $timezone)->format($format);
            if (! isset($buckets[$period])) {
                $buckets[$period] = [
                    'period' => $period,
                    'order_count' => 0,
                    'net_revenue' => 0.0,
                    'cost_of_goods_sold' => 0.0,
                    'gross_profit' => 0.0,
                ];
            }

            $profit = $this->calculateOrderProfit($order, $timezone);
            $buckets[$period]['order_count']++;
            $buckets[$period]['net_revenue'] += $profit['net_revenue'];
            $buckets[$period]['cost_of_goods_sold'] += $profit['cost_of_goods_sold'];
            $buckets[$period]['gross_profit'] += $profit['gross_profit'];
        }

        ksort($buckets);

        return array_values(array_map(static fn (array $bucket): array => [
            'period' => $bucket['period'],
            'order_count' => $bucket['order_count'],
            'net_revenue' => round($bucket['net_revenue'], 2),
            'cost_of_goods_sold' => round($bucket['cost_of_goods_sold'], 2),
            'gross_profit' => round($bucket['gross_profit'], 2),
        ], $buckets));
    }

    private function resolveItemLineTotal(OrderItem $item): float
    {
        if ((float) $item->line_total > 0) {
            return round((float) $item->line_total, 2);
        }

        return round((float) $item->unit_price * (float) $item->quantity_kg, 2);
    }

    private function calculateExpensesTotal(?Carbon $fromDate, ?Carbon $toDate): float
    {
        try {
            if (! Schema::connection('order_sqlite')->hasTable('expenses')) {
                return 0.0;
            }

            $query = Expense::query();
            if ($fromDate !== null) {
                $query->whereDate('expense_date', '>=', $fromDate->toDateString());
            }
            if ($toDate !== null) {
                $query->whereDate('expense_date', '<=', $toDate->toDateString());
            }

            return round((float) $query->sum('amount'), 2);
        } catch (\Throwable) {
            return 0.0;
        }
    }

    /**
     * @return array<int, array{name: string|null, category_name: string|null}>
     */
    private function loadProductMeta(): array
    {
        try {
            if (! Schema::connection('product_sqlite')->hasTable('fruits')) {
                return [];
            }

            $hasCategory = Schema::connection('product_sqlite')->hasColumn('fruits', 'category');
            $columns = $hasCategory ? ['id', 'name', 'category'] : ['id', 'name'];

            $rows = DB::connection('product_sqlite')->table('fruits')->select($columns)->get();
            $meta = [];
            foreach ($rows as $row) {
                $meta[(int) $row->id] = [
                    'name' => $row->name ?? null,
                    'category_name' => $hasCategory ? ($row->category ?? null) : null,
                ];
            }

            return $meta;
        } catch (\Throwable) {
            return [];
        }
    }

    private function safePercent(float $numerator, float $denominator): float
    {
        if ($denominator <= 0.0) {
            return 0.0;
        }

        return round(($numerator / $denominator) * 100, 2);
    }

    private function formatVnd(float $amount): string
    {
        return number_format($amount, 0, ',', '.').' đ';
    }

    private function resolveTimezone(?string $timezone): string
    {
        if (is_string($timezone) && $timezone !== '') {
            try {
                new DateTimeZone($timezone);

                return $timezone;
            } catch (\Throwable) {
                // Fallback to default timezone
            }
        }

        return self::DEFAULT_TIMEZONE;
    }

    private function toReportingTimezone(mixed $timestamp, string $timezone): Carbon
    {
        $timestampValue = $timestamp instanceof Carbon
            ? $timestamp->format('Y-m-d H:i:s.u')
            : (string) $timestamp;

        return Carbon::parse($timestampValue, 'UTC')->setTimezone($timezone);
    }
}

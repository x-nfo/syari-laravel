<?php

namespace App\Services;

use App\Enums\OrderState;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Catalog\ProductSpreadsheetSchema;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SalesReportService
{
    public const string TIMEZONE = 'Asia/Jakarta';

    /**
     * Aggregate KPI values for the given date range.
     *
     * @param  list<OrderState|string>|null  $states
     * @return array{
     *     total_orders: int,
     *     gross_sales: float,
     *     total_discount: float,
     *     total_shipping: float,
     *     total_tax: float,
     *     net_revenue: float,
     *     average_order_value: float
     * }
     */
    public function summary(CarbonInterface $start, CarbonInterface $end, ?array $states = null): array
    {
        $row = $this->baseQuery($start, $end, $states)
            ->selectRaw('COUNT(*) as total_orders')
            ->selectRaw('COALESCE(SUM(orders.subtotal), 0) as gross_sales')
            ->selectRaw('COALESCE(SUM(orders.discount_total), 0) as total_discount')
            ->selectRaw('COALESCE(SUM(orders.shipping_total), 0) as total_shipping')
            ->selectRaw('COALESCE(SUM(orders.tax_total), 0) as total_tax')
            ->selectRaw('COALESCE(SUM(orders.grand_total), 0) as net_revenue')
            ->first();

        $totalOrders = (int) ($row->total_orders ?? 0);
        $netRevenue = (float) ($row->net_revenue ?? 0);

        return [
            'total_orders' => $totalOrders,
            'gross_sales' => (float) ($row->gross_sales ?? 0),
            'total_discount' => (float) ($row->total_discount ?? 0),
            'total_shipping' => (float) ($row->total_shipping ?? 0),
            'total_tax' => (float) ($row->total_tax ?? 0),
            'net_revenue' => $netRevenue,
            'average_order_value' => $totalOrders > 0 ? $netRevenue / $totalOrders : 0.0,
        ];
    }

    /**
     * Time series for the given range. Zero-fills periods without transactions.
     *
     * @param  list<OrderState|string>|null  $states
     * @return list<array{label: string, revenue: float, orders_count: int}>
     */
    public function trend(CarbonInterface $start, CarbonInterface $end, string $granularity = 'daily', ?array $states = null): array
    {
        $granularity = $granularity === 'monthly' ? 'monthly' : 'daily';
        $format = $granularity === 'daily' ? 'Y-m-d' : 'Y-m';

        $orders = $this->baseQuery($start, $end, $states)
            ->select(['orders.placed_at', 'orders.grand_total'])
            ->get();

        /** @var array<string, array{revenue: float, orders_count: int}> $grouped */
        $grouped = [];

        foreach ($orders as $order) {
            if ($order->placed_at === null) {
                continue;
            }

            $key = CarbonImmutable::parse($order->placed_at)
                ->setTimezone(self::TIMEZONE)
                ->format($format);

            $grouped[$key] ??= ['revenue' => 0.0, 'orders_count' => 0];
            $grouped[$key]['revenue'] += (float) $order->grand_total;
            $grouped[$key]['orders_count']++;
        }

        $cursor = $this->localStart($start);
        $last = $this->localStart($end);

        if ($granularity === 'monthly') {
            $cursor = $cursor->startOfMonth();
            $last = $last->startOfMonth();
        }

        $points = [];

        while ($cursor->lessThanOrEqualTo($last)) {
            $key = $cursor->format($format);

            $points[] = [
                'label' => $key,
                'revenue' => $grouped[$key]['revenue'] ?? 0.0,
                'orders_count' => $grouped[$key]['orders_count'] ?? 0,
            ];

            $cursor = $granularity === 'daily' ? $cursor->addDay() : $cursor->addMonth();
        }

        return $points;
    }

    /**
     * Best-selling order items within the range.
     *
     * @param  list<OrderState|string>|null  $states
     * @return Collection<int, OrderItem>
     */
    public function topProducts(CarbonInterface $start, CarbonInterface $end, int $limit = 10, ?array $states = null): Collection
    {
        $states = $this->normalizeStates($states);

        return OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->when($states !== [], static fn (Builder $query): Builder => $query->whereIn('orders.state', $states))
            ->whereBetween('orders.placed_at', [
                $this->localStart($start)->format('Y-m-d H:i:s'),
                $this->localEnd($end)->format('Y-m-d H:i:s'),
            ])
            ->select([
                'order_items.product_name',
                'order_items.variant_name',
                'order_items.sku',
                DB::raw('SUM(order_items.quantity) as total_quantity'),
                DB::raw('SUM(order_items.line_total) as total_revenue'),
            ])
            ->groupBy('order_items.product_name', 'order_items.variant_name', 'order_items.sku')
            ->orderByDesc('total_revenue')
            ->limit($limit)
            ->get();
    }

    /**
     * Base order query used by the report page and CSV export.
     *
     * @param  list<OrderState|string>|null  $states
     * @return Builder<Order>
     */
    public function ordersQuery(CarbonInterface $start, CarbonInterface $end, ?array $states = null): Builder
    {
        return $this->baseQuery($start, $end, $states)
            ->with('items')
            ->orderByDesc('orders.placed_at');
    }

    /**
     * Build the CSV rows for the filtered order set.
     *
     * @param  list<OrderState|string>|null  $states
     * @return list<list<string|int|float>>
     */
    public function csvRows(CarbonInterface $start, CarbonInterface $end, ?array $states = null): array
    {
        $rows = [[
            'Code', 'Placed At (WIB)', 'Customer', 'Email', 'Phone', 'State',
            'Courier', 'Service', 'Tracking Number', 'Subtotal', 'Discount',
            'Shipping', 'Tax Mode', 'Tax Rate (%)', 'Taxable (DPP)', 'Tax Total', 'Grand Total',
        ]];

        $this->ordersQuery($start, $end, $states)->chunk(200, function (Collection $orders) use (&$rows): void {
            foreach ($orders as $order) {
                $taxMode = ! $order->tax_enabled
                    ? 'none'
                    : ($order->tax_inclusive ? 'inclusive' : 'exclusive');

                $rows[] = [
                    (string) ProductSpreadsheetSchema::sanitizeExportCell($order->code),
                    $order->placed_at?->setTimezone(self::TIMEZONE)->format('Y-m-d H:i:s') ?? '',
                    (string) ProductSpreadsheetSchema::sanitizeExportCell($order->customer_name),
                    (string) ProductSpreadsheetSchema::sanitizeExportCell($order->customer_email),
                    (string) ProductSpreadsheetSchema::sanitizeExportCell($order->customer_phone ?? ''),
                    $order->state->value,
                    (string) ProductSpreadsheetSchema::sanitizeExportCell($order->shipping_courier ?? ''),
                    (string) ProductSpreadsheetSchema::sanitizeExportCell($order->shipping_service ?? ''),
                    (string) ProductSpreadsheetSchema::sanitizeExportCell($order->shipping_tracking_number ?? ''),
                    $order->subtotal,
                    $order->discount_total,
                    $order->shipping_total,
                    $taxMode,
                    $order->tax_enabled ? $order->tax_rate : 0,
                    $order->taxable_amount,
                    $order->tax_total,
                    $order->grand_total,
                ];
            }
        });

        $summary = $this->summary($start, $end, $states);

        $rows[] = [
            'TOTAL', '', '', '', '', '',
            '', '', '', $summary['gross_sales'], $summary['total_discount'],
            $summary['total_shipping'], '', '', '', $summary['total_tax'], $summary['net_revenue'],
        ];

        return $rows;
    }

    /**
     * @param  list<OrderState|string>|null  $states
     * @return Builder<Order>
     */
    private function baseQuery(CarbonInterface $start, CarbonInterface $end, ?array $states): Builder
    {
        $states = $this->normalizeStates($states);

        // The application persists timestamps in WIB (`APP_TIMEZONE=Asia/Jakarta`),
        // so the date range is expressed as WIB wall-clock strings for comparison.
        return Order::query()
            ->when($states !== [], static fn (Builder $query): Builder => $query->whereIn('orders.state', $states))
            ->whereBetween('orders.placed_at', [
                $this->localStart($start)->format('Y-m-d H:i:s'),
                $this->localEnd($end)->format('Y-m-d H:i:s'),
            ]);
    }

    /**
     * @param  list<OrderState|string>|null  $states
     * @return list<string>
     */
    private function normalizeStates(?array $states): array
    {
        if ($states === null || $states === []) {
            $states = OrderState::revenueStates();
        }

        return array_values(array_filter(array_map(
            static fn (OrderState|string $state): string => $state instanceof OrderState ? $state->value : $state,
            $states,
        )));
    }

    private function localStart(CarbonInterface $start): CarbonImmutable
    {
        return CarbonImmutable::parse($start)
            ->setTimezone(self::TIMEZONE)
            ->startOfDay();
    }

    private function localEnd(CarbonInterface $end): CarbonImmutable
    {
        return CarbonImmutable::parse($end)
            ->setTimezone(self::TIMEZONE)
            ->endOfDay();
    }
}

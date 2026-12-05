<?php

use App\Enums\OrderState;
use App\Enums\UserRole;
use App\Filament\Pages\SalesReportPage;
use App\Filament\Widgets\RevenueChartWidget;
use App\Models\Order;
use App\Models\User;
use App\Services\SalesReportService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * @param  array<string, mixed>  $attributes
 */
function createSalesReportOrder(array $attributes = []): Order
{
    return Order::query()->create([
        'code' => 'SR-'.uniqid(),
        'customer_email' => 'customer@example.com',
        'customer_name' => 'Pelanggan Uji',
        'shipping_address' => ['street_line1' => 'Jl. Uji', 'city' => 'Jakarta'],
        'state' => OrderState::Paid,
        'placed_at' => CarbonImmutable::parse('2026-01-15 10:00:00', 'Asia/Jakarta'),
        'subtotal' => 100000,
        'discount_total' => 0,
        'shipping_total' => 0,
        'tax_total' => 0,
        'grand_total' => 100000,
        ...$attributes,
    ]);
}

test('customers without revenue permission cannot access the sales report page', function (): void {
    $customer = User::factory()->create(['role' => UserRole::Customer]);

    $this->actingAs($customer)
        ->get(SalesReportPage::getUrl())
        ->assertRedirect('/admin/login');
});

test('admins with revenue permission can access the sales report page', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $order = createSalesReportOrder([
        'code' => 'REPORT-001',
        'placed_at' => now('Asia/Jakarta'),
    ]);
    $order->items()->create([
        'product_name' => 'Gamis Uji',
        'variant_name' => 'M',
        'sku' => 'GAMIS-M',
        'unit_price' => 100000,
        'quantity' => 1,
        'line_total' => 100000,
    ]);

    $this->actingAs($admin)
        ->get(SalesReportPage::getUrl())
        ->assertOk()
        ->assertSee('Laporan Penjualan')
        ->assertSee('REPORT-001')
        ->assertSee('Gamis Uji');
});

test('revenue chart widget visibility follows the dashboard revenue permission', function (): void {
    $customer = User::factory()->create(['role' => UserRole::Customer]);
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $this->actingAs($customer);
    expect(RevenueChartWidget::canView())->toBeFalse();

    $this->actingAs($admin);
    expect(RevenueChartWidget::canView())->toBeTrue();
});

test('revenue chart widget is discovered on the admin dashboard', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $this->actingAs($admin)
        ->get('/admin')
        ->assertOk()
        ->assertSee(RevenueChartWidget::class, escape: false);
});

test('revenue chart widget exposes the expected filters and datasets', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);

    createSalesReportOrder(['placed_at' => now('Asia/Jakarta')]);

    $widget = new RevenueChartWidget;
    $widget->filter = '7d';

    $filters = (new ReflectionMethod($widget, 'getFilters'))->invoke($widget);
    $data = (new ReflectionMethod($widget, 'getData'))->invoke($widget);

    expect($filters)->toHaveKeys(['7d', '30d', '12m'])
        ->and($data['datasets'])->toHaveCount(2)
        ->and($data['datasets'][0]['label'])->toBe('Omzet (Rp)')
        ->and($data['datasets'][0]['yAxisID'])->toBe('y')
        ->and($data['datasets'][1]['label'])->toBe('Jumlah Pesanan')
        ->and($data['datasets'][1]['yAxisID'])->toBe('y1')
        ->and($data['labels'])->toHaveCount(7);
});

test('sales report page reacts to the active date filters', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    createSalesReportOrder([
        'code' => 'JAN-ONLY',
        'placed_at' => CarbonImmutable::parse('2026-01-15 10:00:00', 'Asia/Jakarta'),
    ]);
    createSalesReportOrder([
        'code' => 'FEB-ONLY',
        'placed_at' => CarbonImmutable::parse('2026-02-15 10:00:00', 'Asia/Jakarta'),
    ]);

    Livewire::actingAs($admin, 'web')
        ->test(SalesReportPage::class)
        ->fillForm([
            'start_date' => '2026-02-01',
            'end_date' => '2026-02-28',
        ])
        ->assertSee('FEB-ONLY')
        ->assertDontSee('JAN-ONLY');
});

test('summary only counts revenue states and respects the WIB day boundaries', function (): void {
    $paid = [
        'state' => OrderState::Paid,
        'subtotal' => 100000,
        'discount_total' => 10000,
        'shipping_total' => 5000,
        'tax_total' => 20000,
        'grand_total' => 115000,
    ];

    createSalesReportOrder([...$paid, 'placed_at' => CarbonImmutable::parse('2026-01-15 10:00:00', 'Asia/Jakarta')]);
    createSalesReportOrder([...$paid, 'placed_at' => CarbonImmutable::parse('2026-01-31 23:30:00', 'Asia/Jakarta')]);
    createSalesReportOrder([...$paid, 'placed_at' => CarbonImmutable::parse('2026-01-01 00:30:00', 'Asia/Jakarta')]);

    // Excluded: outside the WIB range, cancelled, and awaiting payment.
    createSalesReportOrder([...$paid, 'placed_at' => CarbonImmutable::parse('2025-12-31 23:30:00', 'Asia/Jakarta')]);
    createSalesReportOrder([...$paid, 'state' => OrderState::Cancelled, 'placed_at' => CarbonImmutable::parse('2026-01-10 10:00:00', 'Asia/Jakarta')]);
    createSalesReportOrder([...$paid, 'state' => OrderState::AwaitingPayment, 'placed_at' => CarbonImmutable::parse('2026-01-11 10:00:00', 'Asia/Jakarta')]);

    $service = app(SalesReportService::class);
    $start = CarbonImmutable::parse('2026-01-01', 'Asia/Jakarta');
    $end = CarbonImmutable::parse('2026-01-31', 'Asia/Jakarta');

    $summary = $service->summary($start, $end);

    expect($summary['total_orders'])->toBe(3)
        ->and($summary['gross_sales'])->toBe(300000.0)
        ->and($summary['total_discount'])->toBe(30000.0)
        ->and($summary['total_shipping'])->toBe(15000.0)
        ->and($summary['total_tax'])->toBe(60000.0)
        ->and($summary['net_revenue'])->toBe(345000.0)
        ->and($summary['average_order_value'])->toBe(115000.0);

    $cancelled = $service->summary($start, $end, [OrderState::Cancelled]);

    expect($cancelled['total_orders'])->toBe(1)
        ->and($cancelled['net_revenue'])->toBe(115000.0);
});

test('trend zero-fills daily periods and aggregates multiple orders per day', function (): void {
    $base = [
        'state' => OrderState::Paid,
        'subtotal' => 0,
        'discount_total' => 0,
        'shipping_total' => 0,
        'tax_total' => 0,
    ];

    createSalesReportOrder([...$base, 'placed_at' => CarbonImmutable::parse('2026-01-02 09:00:00', 'Asia/Jakarta'), 'grand_total' => 100000]);
    createSalesReportOrder([...$base, 'placed_at' => CarbonImmutable::parse('2026-01-02 15:00:00', 'Asia/Jakarta'), 'grand_total' => 50000]);
    createSalesReportOrder([...$base, 'placed_at' => CarbonImmutable::parse('2026-01-04 09:00:00', 'Asia/Jakarta'), 'grand_total' => 70000]);
    createSalesReportOrder([...$base, 'state' => OrderState::Cancelled, 'placed_at' => CarbonImmutable::parse('2026-01-03 09:00:00', 'Asia/Jakarta'), 'grand_total' => 999999]);

    $trend = app(SalesReportService::class)->trend(
        CarbonImmutable::parse('2026-01-01', 'Asia/Jakarta'),
        CarbonImmutable::parse('2026-01-05', 'Asia/Jakarta'),
    );

    expect($trend)->toHaveCount(5)
        ->and($trend[0]['label'])->toBe('2026-01-01')
        ->and($trend[0]['revenue'])->toBe(0.0)
        ->and($trend[0]['orders_count'])->toBe(0)
        ->and($trend[1]['label'])->toBe('2026-01-02')
        ->and($trend[1]['revenue'])->toBe(150000.0)
        ->and($trend[1]['orders_count'])->toBe(2)
        ->and($trend[2]['revenue'])->toBe(0.0)
        ->and($trend[3]['revenue'])->toBe(70000.0)
        ->and($trend[3]['orders_count'])->toBe(1);
});

test('trend returns monthly buckets', function (): void {
    createSalesReportOrder(['placed_at' => CarbonImmutable::parse('2026-01-15 10:00:00', 'Asia/Jakarta'), 'grand_total' => 100000]);
    createSalesReportOrder(['placed_at' => CarbonImmutable::parse('2026-03-15 10:00:00', 'Asia/Jakarta'), 'grand_total' => 200000]);

    $trend = app(SalesReportService::class)->trend(
        CarbonImmutable::parse('2026-01-01', 'Asia/Jakarta'),
        CarbonImmutable::parse('2026-03-31', 'Asia/Jakarta'),
        'monthly',
    );

    expect($trend)->toHaveCount(3)
        ->and($trend[0]['label'])->toBe('2026-01')
        ->and($trend[0]['revenue'])->toBe(100000.0)
        ->and($trend[1]['label'])->toBe('2026-02')
        ->and($trend[1]['revenue'])->toBe(0.0)
        ->and($trend[2]['label'])->toBe('2026-03')
        ->and($trend[2]['revenue'])->toBe(200000.0);
});

test('top products aggregates quantity and revenue per item', function (): void {
    $order = createSalesReportOrder([
        'placed_at' => CarbonImmutable::parse('2026-01-15 10:00:00', 'Asia/Jakarta'),
    ]);

    $order->items()->createMany([
        ['product_name' => 'Produk A', 'variant_name' => 'M', 'sku' => 'A-M', 'unit_price' => 100, 'quantity' => 3, 'line_total' => 300],
        ['product_name' => 'Produk A', 'variant_name' => 'L', 'sku' => 'A-L', 'unit_price' => 100, 'quantity' => 1, 'line_total' => 100],
        ['product_name' => 'Produk B', 'variant_name' => 'M', 'sku' => 'B-M', 'unit_price' => 100, 'quantity' => 5, 'line_total' => 500],
    ]);

    $top = app(SalesReportService::class)->topProducts(
        CarbonImmutable::parse('2026-01-01', 'Asia/Jakarta'),
        CarbonImmutable::parse('2026-01-31', 'Asia/Jakarta'),
    );

    expect($top)->toHaveCount(3)
        ->and($top[0]->sku)->toBe('B-M')
        ->and((int) $top[0]->total_quantity)->toBe(5)
        ->and((float) $top[0]->total_revenue)->toBe(500.0)
        ->and($top[1]->sku)->toBe('A-M')
        ->and((int) $top[1]->total_quantity)->toBe(3)
        ->and($top[2]->sku)->toBe('A-L');
});

test('csv rows only include orders matching the active date and state filters', function (): void {
    createSalesReportOrder([
        'code' => 'INSIDE-PAID',
        'state' => OrderState::Paid,
        'placed_at' => CarbonImmutable::parse('2026-01-15 10:00:00', 'Asia/Jakarta'),
    ]);
    createSalesReportOrder([
        'code' => 'OUTSIDE-DATE',
        'state' => OrderState::Paid,
        'placed_at' => CarbonImmutable::parse('2026-02-15 10:00:00', 'Asia/Jakarta'),
    ]);
    createSalesReportOrder([
        'code' => 'INSIDE-CANCELLED',
        'state' => OrderState::Cancelled,
        'placed_at' => CarbonImmutable::parse('2026-01-16 10:00:00', 'Asia/Jakarta'),
    ]);

    $rows = app(SalesReportService::class)->csvRows(
        CarbonImmutable::parse('2026-01-01', 'Asia/Jakarta'),
        CarbonImmutable::parse('2026-01-31', 'Asia/Jakarta'),
        [OrderState::Paid],
    );

    $csv = implode("\n", array_map(
        static fn (array $row): string => implode(',', $row),
        $rows,
    ));

    expect($csv)->toContain('INSIDE-PAID')
        ->and($csv)->not->toContain('OUTSIDE-DATE')
        ->and($csv)->not->toContain('INSIDE-CANCELLED')
        ->and($rows[array_key_last($rows)][0])->toBe('TOTAL');
});

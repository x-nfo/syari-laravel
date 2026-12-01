<?php

namespace App\Filament\Widgets;

use App\Enums\PermissionName;
use App\Models\User;
use App\Services\SalesReportService;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;

class RevenueChartWidget extends ChartWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public ?string $filter = '30d';

    protected ?string $heading = 'Tren Omzet Penjualan';

    protected ?string $description = 'Omzet bersih dan jumlah pesanan berdasarkan status pendapatan terverifikasi.';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->hasPermission(PermissionName::DashboardViewRevenue);
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getFilters(): ?array
    {
        return [
            '7d' => '7 Hari Terakhir',
            '30d' => '30 Hari Terakhir',
            '12m' => '12 Bulan Terakhir',
        ];
    }

    /**
     * @return array{
     *     labels: list<string>,
     *     datasets: list<array<string, mixed>>
     * }
     */
    protected function getData(): array
    {
        $now = CarbonImmutable::now(SalesReportService::TIMEZONE);

        [$start, $end, $granularity] = match ($this->filter) {
            '7d' => [$now->subDays(6)->startOfDay(), $now->endOfDay(), 'daily'],
            '12m' => [$now->startOfMonth()->subMonths(11), $now->endOfMonth(), 'monthly'],
            default => [$now->subDays(29)->startOfDay(), $now->endOfDay(), 'daily'],
        };

        $trend = app(SalesReportService::class)->trend($start, $end, $granularity);

        return [
            'labels' => array_map(
                static fn (array $point): string => (string) $point['label'],
                $trend,
            ),
            'datasets' => [
                [
                    'label' => 'Omzet (Rp)',
                    'data' => array_map(
                        static fn (array $point): int => (int) $point['revenue'],
                        $trend,
                    ),
                    'yAxisID' => 'y',
                    'borderColor' => '#f59e0b',
                    'backgroundColor' => 'rgba(245, 158, 11, 0.15)',
                    'fill' => true,
                    'tension' => 0.35,
                ],
                [
                    'label' => 'Jumlah Pesanan',
                    'data' => array_map(
                        static fn (array $point): int => (int) $point['orders_count'],
                        $trend,
                    ),
                    'yAxisID' => 'y1',
                    'borderColor' => '#3b82f6',
                    'backgroundColor' => 'rgba(59, 130, 246, 0.15)',
                    'fill' => false,
                    'tension' => 0.35,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getOptions(): array
    {
        return [
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'position' => 'left',
                    'title' => ['display' => true, 'text' => 'Omzet (Rp)'],
                ],
                'y1' => [
                    'beginAtZero' => true,
                    'position' => 'right',
                    'grid' => ['drawOnChartArea' => false],
                    'title' => ['display' => true, 'text' => 'Jumlah Pesanan'],
                ],
            ],
        ];
    }
}

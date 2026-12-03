<?php

namespace App\Filament\Pages;

use App\Enums\OrderState;
use App\Enums\PermissionName;
use App\Models\Order;
use App\Models\User;
use App\Services\SalesReportService;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * @property-read Schema $form
 */
class SalesReportPage extends Page
{
    protected string $view = 'filament.pages.sales-report-page';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Laporan';

    protected static ?string $navigationLabel = 'Laporan Penjualan';

    protected static ?string $title = 'Laporan Penjualan';

    protected static ?string $slug = 'sales-report';

    protected static ?int $navigationSort = 1;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->hasPermission(PermissionName::DashboardViewRevenue);
    }

    public function mount(): void
    {
        $this->form->fill([
            'start_date' => now(SalesReportService::TIMEZONE)->startOfMonth()->toDateString(),
            'end_date' => now(SalesReportService::TIMEZONE)->endOfMonth()->toDateString(),
            'granularity' => 'daily',
            'states' => array_map(
                static fn (OrderState $state): string => $state->value,
                OrderState::revenueStates(),
            ),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->columns(['default' => 1, 'md' => 2, 'xl' => 4])
            ->components([
                DatePicker::make('start_date')
                    ->label('Awal Tanggal')
                    ->native(false)
                    ->required()
                    ->live(),
                DatePicker::make('end_date')
                    ->label('Akhir Tanggal')
                    ->native(false)
                    ->required()
                    ->live(),
                Select::make('granularity')
                    ->label('Granularitas')
                    ->options([
                        'daily' => 'Harian',
                        'monthly' => 'Bulanan',
                    ])
                    ->default('daily')
                    ->selectablePlaceholder(false)
                    ->required()
                    ->live(),
                Select::make('states')
                    ->label('Status Transaksi')
                    ->multiple()
                    ->options(
                        collect(OrderState::revenueStates())
                            ->mapWithKeys(static fn (OrderState $state): array => [$state->value => $state->label()])
                            ->all(),
                    )
                    ->default(array_map(
                        static fn (OrderState $state): string => $state->value,
                        OrderState::revenueStates(),
                    ))
                    ->helperText('Kosongkan untuk memakai status pendapatan default.')
                    ->live(),
            ]);
    }

    protected function getViewData(): array
    {
        $service = app(SalesReportService::class);
        [$start, $end, $states] = $this->resolveFilters();

        $summary = $service->summary($start, $end, $states);
        $canViewOrders = Gate::allows('viewAny', Order::class);

        return [
            'summary' => $summary,
            'kpis' => $this->buildKpis($summary),
            'topProducts' => $service->topProducts($start, $end, 10, $states),
            'orders' => $canViewOrders ? $service->ordersQuery($start, $end, $states)->limit(100)->get() : collect(),
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: list<OrderState|string>|null}
     */
    private function resolveFilters(): array
    {
        $state = $this->form->getState();

        $start = CarbonImmutable::parse((string) $state['start_date'], SalesReportService::TIMEZONE);
        $end = CarbonImmutable::parse((string) $state['end_date'], SalesReportService::TIMEZONE);

        if ($start->greaterThan($end)) {
            [$start, $end] = [$end, $start];
        }

        /** @var list<OrderState|string>|null $states */
        $states = $state['states'] ?? null;

        return [$start, $end, $states];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportCsv')
                ->label('Export CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->visible(static fn (): bool => Gate::allows('viewAny', Order::class) && Gate::allows('export', Order::class))
                ->action(function (): StreamedResponse {
                    Gate::authorize('viewAny', Order::class);
                    Gate::authorize('export', Order::class);

                    $service = app(SalesReportService::class);
                    [$start, $end, $states] = $this->resolveFilters();

                    $rows = $service->csvRows($start, $end, $states);
                    $filename = 'karima-sales-report-'.now()->format('Ymd-His').'.csv';

                    return response()->streamDownload(function () use ($rows): void {
                        $handle = fopen('php://output', 'w');
                        if ($handle === false) {
                            return;
                        }

                        foreach ($rows as $row) {
                            fputcsv($handle, $row);
                        }

                        fclose($handle);
                    }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
                }),
        ];
    }

    /**
     * @param  array{
     *     total_orders: int,
     *     gross_sales: float,
     *     total_discount: float,
     *     total_shipping: float,
     *     total_tax: float,
     *     net_revenue: float,
     *     average_order_value: float
     * }  $summary
     * @return list<array{label: string, value: string, hint: string}>
     */
    private function buildKpis(array $summary): array
    {
        return [
            [
                'label' => 'Total Pesanan',
                'value' => number_format($summary['total_orders'], 0, ',', '.'),
                'hint' => 'Pesanan dengan status pendapatan terverifikasi.',
            ],
            [
                'label' => 'Omzet Bersih',
                'value' => 'Rp '.number_format($summary['net_revenue'], 0, ',', '.'),
                'hint' => 'Akumulasi grand total setelah diskon, ongkir, dan pajak.',
            ],
            [
                'label' => 'Total Diskon',
                'value' => 'Rp '.number_format($summary['total_discount'], 0, ',', '.'),
                'hint' => 'Diskon produk & pesanan yang diberikan.',
            ],
            [
                'label' => 'Total Ongkir',
                'value' => 'Rp '.number_format($summary['total_shipping'], 0, ',', '.'),
                'hint' => 'Ongkos kirim yang dibayarkan pelanggan.',
            ],
            [
                'label' => 'Total Pajak',
                'value' => 'Rp '.number_format($summary['total_tax'], 0, ',', '.'),
                'hint' => 'PPN yang tercatat pada pesanan.',
            ],
            [
                'label' => 'Rata-rata Nilai Order',
                'value' => 'Rp '.number_format($summary['average_order_value'], 0, ',', '.'),
                'hint' => 'Omzet bersih dibagi jumlah pesanan.',
            ],
        ];
    }
}

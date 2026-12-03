<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Pages\SalesReportPage;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Services\Catalog\ProductSpreadsheetSchema;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('salesReport')
                ->label('Laporan Penjualan')
                ->icon('heroicon-o-chart-bar')
                ->visible(static fn (): bool => SalesReportPage::canAccess())
                ->url(static fn (): string => SalesReportPage::getUrl()),
            Action::make('exportCsv')
                ->label('Export CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->visible(static fn (): bool => Gate::allows('export', Order::class))
                ->action(function (): StreamedResponse {
                    Gate::authorize('export', Order::class);

                    $filename = 'karima-orders-'.now()->format('Ymd-His').'.csv';

                    return response()->streamDownload(function (): void {
                        $handle = fopen('php://output', 'w');
                        if ($handle === false) {
                            return;
                        }

                        fputcsv($handle, ['Code', 'Placed At (WIB)', 'Customer', 'Email', 'Phone', 'State', 'Courier', 'Service', 'Tracking Number', 'Subtotal', 'Discount', 'Shipping', 'Tax Mode', 'Tax Rate (%)', 'Taxable (DPP)', 'Tax Total', 'Grand Total']);

                        Order::query()
                            ->orderByDesc('created_at')
                            ->chunk(200, function ($orders) use ($handle): void {
                                foreach ($orders as $order) {
                                    $taxMode = ! $order->tax_enabled
                                        ? 'none'
                                        : ($order->tax_inclusive ? 'inclusive' : 'exclusive');

                                    fputcsv($handle, [
                                        (string) ProductSpreadsheetSchema::sanitizeExportCell($order->code),
                                        $order->placed_at?->setTimezone('Asia/Jakarta')->format('Y-m-d H:i:s') ?? '',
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
                                    ]);
                                }
                            });

                        fclose($handle);
                    }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
                }),
        ];
    }
}

<x-filament-panels::page>
    <style>
        .krm-sales-report {
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }

        .krm-sales-kpi-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 1rem;
        }

        @media (max-width: 1024px) {
            .krm-sales-kpi-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 640px) {
            .krm-sales-kpi-grid {
                grid-template-columns: 1fr;
            }
        }

        .krm-sales-kpi-card {
            display: flex;
            flex-direction: column;
            gap: 0.35rem;
            padding: 1.125rem 1.25rem;
            border-radius: 0.75rem;
            background: #ffffff;
            border: 1px solid rgba(15, 23, 42, 0.08);
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        }

        .dark .krm-sales-kpi-card {
            background: rgba(255, 255, 255, 0.04);
            border-color: rgba(255, 255, 255, 0.1);
            box-shadow: none;
        }

        .krm-sales-kpi-label {
            font-size: 0.75rem;
            font-weight: 600;
            letter-spacing: 0.03em;
            text-transform: uppercase;
            color: var(--gray-500, #6b7280);
        }

        .dark .krm-sales-kpi-label {
            color: var(--gray-400, #9ca3af);
        }

        .krm-sales-kpi-value {
            font-size: 1.4rem;
            font-weight: 700;
            line-height: 1.2;
            color: var(--gray-900, #111827);
        }

        .dark .krm-sales-kpi-value {
            color: #ffffff;
        }

        .krm-sales-kpi-hint {
            font-size: 0.78rem;
            line-height: 1.4;
            color: var(--gray-500, #6b7280);
        }

        .dark .krm-sales-kpi-hint {
            color: var(--gray-400, #9ca3af);
        }

        .krm-sales-table-wrapper {
            overflow-x: auto;
            margin-top: 0.75rem;
        }

        .krm-sales-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.875rem;
        }

        .krm-sales-table th {
            padding: 0.65rem 0.75rem;
            text-align: left;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: var(--gray-500, #6b7280);
            border-bottom: 1px solid rgba(15, 23, 42, 0.08);
            white-space: nowrap;
        }

        .dark .krm-sales-table th {
            color: var(--gray-400, #9ca3af);
            border-color: rgba(255, 255, 255, 0.1);
        }

        .krm-sales-table td {
            padding: 0.7rem 0.75rem;
            color: var(--gray-800, #1f2937);
            border-bottom: 1px solid rgba(15, 23, 42, 0.05);
            vertical-align: top;
        }

        .dark .krm-sales-table td {
            color: var(--gray-100, #f3f4f6);
            border-color: rgba(255, 255, 255, 0.06);
        }

        .krm-sales-table tbody tr:last-child td {
            border-bottom: 0;
        }

        .krm-sales-table .krm-sales-num {
            text-align: right;
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
        }

        .krm-sales-table .krm-sales-sub {
            display: block;
            margin-top: 0.15rem;
            font-size: 0.75rem;
            color: var(--gray-500, #6b7280);
        }

        .dark .krm-sales-table .krm-sales-sub {
            color: var(--gray-400, #9ca3af);
        }

        .krm-sales-rank {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 1.55rem;
            height: 1.55rem;
            padding: 0 0.35rem;
            border-radius: 999px;
            background: rgba(245, 158, 11, 0.14);
            color: #b45309;
            font-size: 0.75rem;
            font-weight: 700;
        }

        .dark .krm-sales-rank {
            background: rgba(245, 158, 11, 0.2);
            color: #fbbf24;
        }

        .krm-sales-empty {
            padding: 1.5rem 0.75rem;
            text-align: center;
            color: var(--gray-500, #6b7280);
        }

        .krm-sales-state {
            display: inline-flex;
            padding: 0.15rem 0.55rem;
            border-radius: 999px;
            background: rgba(59, 130, 246, 0.12);
            color: #1d4ed8;
            font-size: 0.72rem;
            font-weight: 600;
            white-space: nowrap;
        }

        .dark .krm-sales-state {
            background: rgba(59, 130, 246, 0.2);
            color: #93c5fd;
        }
    </style>

    <div class="krm-sales-report">
        {{ $this->form }}

        @if ($summary['total_orders'] === 0)
            <x-filament::section>
                <div class="krm-sales-empty">
                    Tidak ada pesanan pada rentang tanggal dan status yang dipilih.
                </div>
            </x-filament::section>
        @else
            <div class="krm-sales-kpi-grid">
                @foreach ($kpis as $kpi)
                    <div class="krm-sales-kpi-card">
                        <span class="krm-sales-kpi-label">{{ $kpi['label'] }}</span>
                        <span class="krm-sales-kpi-value">{{ $kpi['value'] }}</span>
                        <span class="krm-sales-kpi-hint">{{ $kpi['hint'] }}</span>
                    </div>
                @endforeach
            </div>
        @endif

        <x-filament::section
            heading="Produk Terlaris"
            description="10 produk dengan kontribusi omzet terbesar pada rentang tanggal terfilter."
        >
            <div class="krm-sales-table-wrapper">
                <table class="krm-sales-table">
                    <thead>
                        <tr>
                            <th>Peringkat</th>
                            <th>Produk / SKU</th>
                            <th class="krm-sales-num">Qty Terjual</th>
                            <th class="krm-sales-num">Total Penjualan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($topProducts as $index => $product)
                            <tr>
                                <td>
                                    <span class="krm-sales-rank">{{ $index + 1 }}</span>
                                </td>
                                <td>
                                    {{ $product->product_name }}
                                    <span class="krm-sales-sub">
                                        @if (filled($product->variant_name))
                                            {{ $product->variant_name }} &middot;
                                        @endif
                                        {{ $product->sku }}
                                    </span>
                                </td>
                                <td class="krm-sales-num">
                                    {{ number_format((int) $product->getAttribute('total_quantity'), 0, ',', '.') }}
                                </td>
                                <td class="krm-sales-num">
                                    Rp {{ number_format((int) $product->getAttribute('total_revenue'), 0, ',', '.') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="krm-sales-empty">Belum ada produk terjual pada rentang ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        <x-filament::section
            heading="Ringkasan Order Terfilter"
            description="Maksimal 100 pesanan terbaru sesuai filter tanggal dan status aktif."
        >
            <div class="krm-sales-table-wrapper">
                <table class="krm-sales-table">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Tanggal (WIB)</th>
                            <th>Pelanggan</th>
                            <th>Status</th>
                            <th class="krm-sales-num">Grand Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($orders as $order)
                            <tr>
                                <td>{{ $order->code }}</td>
                                <td>
                                    {{ $order->placed_at?->setTimezone(\App\Services\SalesReportService::TIMEZONE)->format('d M Y, H:i') ?? '-' }}
                                </td>
                                <td>
                                    {{ $order->customer_name }}
                                    <span class="krm-sales-sub">{{ $order->customer_email }}</span>
                                </td>
                                <td>
                                    <span class="krm-sales-state">{{ $order->state->label() }}</span>
                                </td>
                                <td class="krm-sales-num">
                                    Rp {{ number_format($order->grand_total, 0, ',', '.') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="krm-sales-empty">Belum ada pesanan pada rentang ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>

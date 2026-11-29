<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Step 1: Upload & Options --}}
        <x-filament::section
            heading="1. Unggah File & Pengaturan Import"
            description="Gunakan format .xlsx (direkomendasikan) atau .csv UTF-8. 1 baris mewakili 1 varian produk yang dikelompokkan berdasarkan product_slug."
        >
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <div class="space-y-4">
                    <div>
                        <label for="catalog-import-file" class="block text-sm font-medium text-gray-950 dark:text-white mb-1.5">
                            File Katalog (.xlsx / .csv, maks 10 MB)
                        </label>
                        <input
                            id="catalog-import-file"
                            type="file"
                            wire:model="upload"
                            accept=".xlsx,.csv,.txt"
                            class="block w-full text-sm text-gray-900 dark:text-gray-100 border border-gray-300 dark:border-white/15 rounded-lg cursor-pointer bg-white dark:bg-white/5 file:mr-4 file:py-2 file:px-4 file:rounded-l-lg file:border-0 file:text-sm file:font-semibold file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100"
                        />
                        @error('upload')
                            <p class="mt-1.5 text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                        <div wire:loading wire:target="upload" class="mt-1.5 text-xs text-primary-600 dark:text-primary-400">
                            Mengunggah file sementara...
                        </div>
                    </div>

                    <div>
                        <label for="import-mode" class="block text-sm font-medium text-gray-950 dark:text-white mb-1.5">
                            Mode Import
                        </label>
                        <select
                            id="import-mode"
                            wire:model="mode"
                            class="block w-full rounded-lg border-gray-300 dark:border-white/15 bg-white dark:bg-white/5 text-sm text-gray-950 dark:text-white shadow-sm focus:border-primary-500 focus:ring-primary-500"
                        >
                            @foreach ($this->getModeOptions() as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="space-y-4">
                    <div>
                        <label for="stock-policy" class="block text-sm font-medium text-gray-950 dark:text-white mb-1.5">
                            Kebijakan Stok Varian Existing
                        </label>
                        <select
                            id="stock-policy"
                            wire:model="stockPolicy"
                            class="block w-full rounded-lg border-gray-300 dark:border-white/15 bg-white dark:bg-white/5 text-sm text-gray-950 dark:text-white shadow-sm focus:border-primary-500 focus:ring-primary-500"
                        >
                            @foreach ($this->getStockPolicyOptions() as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Stok awal varian <strong>baru</strong> selalu dicatat ke kartu stok. Opsi ubah stok varian existing memerlukan izin <code>inventory.adjust</code>.
                        </p>
                    </div>

                    <div class="space-y-2 pt-1">
                        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                            <input type="checkbox" wire:model="restoreTrashed" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                            <span>Pulihkan produk / SKU dari Trash jika cocok</span>
                        </label>
                        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                            <input type="checkbox" wire:model="syncEmptyCollections" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                            <span>Kosongkan koleksi produk existing jika kolom <code>collections</code> kosong</span>
                        </label>
                        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                            <input type="checkbox" wire:model="runAsync" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                            <span>Proses di latar belakang via Horizon (otomatis jika &gt; 500 baris)</span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="mt-5 flex flex-wrap items-center gap-3">
                <x-filament::button
                    wire:click="runDryRun"
                    wire:loading.attr="disabled"
                    icon="heroicon-o-shield-check"
                >
                    <span wire:loading.remove wire:target="runDryRun">Validasi File (Dry-Run)</span>
                    <span wire:loading wire:target="runDryRun">Memvalidasi...</span>
                </x-filament::button>

                @if ($previewSummary !== null)
                    <x-filament::button
                        color="gray"
                        wire:click="resetPreview"
                        icon="heroicon-o-x-mark"
                    >
                        Reset
                    </x-filament::button>
                @endif
            </div>
        </x-filament::section>

        {{-- Step 2: Dry-Run Preview --}}
        @if ($previewSummary !== null)
            <x-filament::section
                heading="2. Hasil Validasi Dry-Run"
                :description="'File: ' . ($stagedOriginalFilename ?? '-')"
            >
                @if (! empty($previewSummary['fatal_errors']))
                    <div class="rounded-lg border border-danger-300 bg-danger-50 dark:bg-danger-950/40 p-4 text-sm text-danger-800 dark:text-danger-200 space-y-1">
                        <p class="font-semibold">Error Fatal (Import tidak dapat dilanjutkan):</p>
                        <ul class="list-disc pl-5">
                            @foreach ($previewSummary['fatal_errors'] as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                    </div>
                @else
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                        <div class="rounded-lg border border-gray-200 dark:border-white/10 p-3">
                            <div class="text-xs text-gray-500 dark:text-gray-400">Total Baris</div>
                            <div class="mt-1 text-xl font-bold">{{ $previewSummary['total_rows'] }}</div>
                        </div>
                        <div class="rounded-lg border border-success-200 dark:border-success-800 bg-success-50/50 dark:bg-success-950/30 p-3">
                            <div class="text-xs text-success-700 dark:text-success-300">Baris Valid</div>
                            <div class="mt-1 text-xl font-bold text-success-700 dark:text-success-300">{{ $previewSummary['valid_rows'] }}</div>
                        </div>
                        <div class="rounded-lg border border-danger-200 dark:border-danger-800 bg-danger-50/50 dark:bg-danger-950/30 p-3">
                            <div class="text-xs text-danger-700 dark:text-danger-300">Baris Error</div>
                            <div class="mt-1 text-xl font-bold text-danger-700 dark:text-danger-300">{{ $previewSummary['error_rows'] }}</div>
                        </div>
                        <div class="rounded-lg border border-gray-200 dark:border-white/10 p-3">
                            <div class="text-xs text-gray-500 dark:text-gray-400">Produk Baru</div>
                            <div class="mt-1 text-xl font-bold">+{{ $previewSummary['products_to_create'] }}</div>
                        </div>
                        <div class="rounded-lg border border-gray-200 dark:border-white/10 p-3">
                            <div class="text-xs text-gray-500 dark:text-gray-400">Produk Update</div>
                            <div class="mt-1 text-xl font-bold">{{ $previewSummary['products_to_update'] }}</div>
                        </div>
                        <div class="rounded-lg border border-gray-200 dark:border-white/10 p-3">
                            <div class="text-xs text-gray-500 dark:text-gray-400">Varian Baru / Upd</div>
                            <div class="mt-1 text-xl font-bold">+{{ $previewSummary['variants_to_create'] }} / {{ $previewSummary['variants_to_update'] }}</div>
                        </div>
                    </div>

                    @if (! empty($previewSummary['warnings']))
                        <div class="mt-4 rounded-lg border border-warning-300 bg-warning-50 dark:bg-warning-950/30 p-4 text-sm text-warning-800 dark:text-warning-200">
                            <p class="font-semibold mb-1.5">Peringatan ({{ $previewSummary['warnings_total'] }}):</p>
                            <ul class="list-disc pl-5 space-y-0.5 max-h-40 overflow-y-auto">
                                @foreach ($previewSummary['warnings'] as $warn)
                                    <li>Baris {{ $warn['row'] }} ({{ $warn['sku'] ?: $warn['slug'] }}): {{ $warn['message'] }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if (! empty($previewSummary['row_errors']))
                        <div class="mt-4">
                            <p class="text-sm font-semibold text-danger-700 dark:text-danger-400 mb-2">
                                Detail Error Validasi (menampilkan {{ count($previewSummary['row_errors']) }} dari {{ $previewSummary['row_errors_total'] }}):
                            </p>
                            <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-white/10">
                                <table class="w-full text-left text-xs">
                                    <thead class="bg-gray-50 dark:bg-white/5 text-gray-700 dark:text-gray-300">
                                        <tr>
                                            <th class="px-3 py-2">Baris</th>
                                            <th class="px-3 py-2">Product Slug</th>
                                            <th class="px-3 py-2">SKU</th>
                                            <th class="px-3 py-2">Kolom</th>
                                            <th class="px-3 py-2">Pesan Error</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                                        @foreach ($previewSummary['row_errors'] as $err)
                                            <tr>
                                                <td class="px-3 py-2 font-mono">{{ $err['row'] }}</td>
                                                <td class="px-3 py-2 font-mono">{{ $err['slug'] ?: '-' }}</td>
                                                <td class="px-3 py-2 font-mono">{{ $err['sku'] ?: '-' }}</td>
                                                <td class="px-3 py-2 font-mono text-danger-600 dark:text-danger-400">{{ $err['column'] }}</td>
                                                <td class="px-3 py-2">{{ $err['message'] }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif

                    @if ($previewSummary['can_import_any'])
                        <div class="mt-5 flex flex-wrap items-center gap-3">
                            <x-filament::button
                                color="success"
                                wire:click="executeImport"
                                wire:loading.attr="disabled"
                                icon="heroicon-o-check-circle"
                            >
                                <span wire:loading.remove wire:target="executeImport">
                                    Jalankan Import ({{ $previewSummary['valid_rows'] }} Baris Valid)
                                </span>
                                <span wire:loading wire:target="executeImport">Memproses Import...</span>
                            </x-filament::button>
                            @if ($previewSummary['error_rows'] > 0)
                                <span class="text-xs text-gray-500 dark:text-gray-400">
                                    Produk dengan baris error akan dilewati secara atomik dan dicatat ke Laporan Error (.xlsx) untuk diperbaiki.
                                </span>
                            @endif
                        </div>
                    @endif
                @endif
            </x-filament::section>
        @endif

        {{-- Step 3: Transfer History --}}
        <div @if ($this->hasActiveTransfers()) wire:poll.5s @endif>
            <x-filament::section
                heading="3. Riwayat Export & Import Katalog"
                description="File hasil export dan laporan error disimpan aman di private storage selama 7 hari."
            >
                @php
                    $transfers = $this->getRecentTransfers();
                @endphp

                @if ($transfers->isEmpty())
                    <p class="text-sm text-gray-500 dark:text-gray-400">Belum ada riwayat export atau import katalog.</p>
                @else
                    <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-white/10">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-gray-50 dark:bg-white/5 text-xs uppercase text-gray-600 dark:text-gray-300">
                                <tr>
                                    <th class="px-3 py-2.5">Waktu (WIB)</th>
                                    <th class="px-3 py-2.5">Tipe</th>
                                    <th class="px-3 py-2.5">Aktor</th>
                                    <th class="px-3 py-2.5">Status</th>
                                    <th class="px-3 py-2.5">Ringkasan</th>
                                    <th class="px-3 py-2.5 text-right">Unduhan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                                @foreach ($transfers as $transfer)
                                    <tr>
                                        <td class="px-3 py-2.5 whitespace-nowrap text-xs text-gray-600 dark:text-gray-300">
                                            {{ $transfer->created_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i') }}
                                        </td>
                                        <td class="px-3 py-2.5 whitespace-nowrap">
                                            <x-filament::badge :color="$transfer->type->color()">
                                                {{ $transfer->type->label() }} ({{ strtoupper($transfer->format) }})
                                            </x-filament::badge>
                                        </td>
                                        <td class="px-3 py-2.5 whitespace-nowrap text-xs">
                                            {{ $transfer->user?->name ?? 'System' }}
                                        </td>
                                        <td class="px-3 py-2.5 whitespace-nowrap">
                                            <x-filament::badge :color="$transfer->status->color()">
                                                {{ $transfer->status->label() }}
                                            </x-filament::badge>
                                        </td>
                                        <td class="px-3 py-2.5 text-xs text-gray-700 dark:text-gray-300">
                                            @if ($transfer->type === \App\Enums\CatalogTransferType::ProductExport)
                                                {{ $transfer->processed_rows }} varian diekspor
                                            @else
                                                Produk: +{{ $transfer->products_created }} / {{ $transfer->products_updated }} upd ·
                                                Varian: +{{ $transfer->variants_created }} / {{ $transfer->variants_updated }} upd
                                                @if ($transfer->failed_rows > 0)
                                                    · <span class="text-danger-600 dark:text-danger-400 font-semibold">{{ $transfer->failed_rows }} gagal</span>
                                                @endif
                                            @endif
                                        </td>
                                        <td class="px-3 py-2.5 whitespace-nowrap text-right space-x-2">
                                            @if ($transfer->result_path !== null)
                                                <a
                                                    href="{{ $this->signedDownloadUrl($transfer, 'result') }}"
                                                    target="_blank"
                                                    class="inline-flex items-center gap-1 text-xs font-medium text-primary-600 hover:underline dark:text-primary-400"
                                                >
                                                    Unduh Hasil
                                                </a>
                                            @endif
                                            @if ($transfer->error_report_path !== null)
                                                <a
                                                    href="{{ $this->signedDownloadUrl($transfer, 'errors') }}"
                                                    target="_blank"
                                                    class="inline-flex items-center gap-1 text-xs font-medium text-danger-600 hover:underline dark:text-danger-400"
                                                >
                                                    Laporan Error (.xlsx)
                                                </a>
                                            @endif
                                            @if ($transfer->result_path === null && $transfer->error_report_path === null)
                                                <span class="text-xs text-gray-400">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-filament::section>
        </div>
    </div>
</x-filament-panels::page>

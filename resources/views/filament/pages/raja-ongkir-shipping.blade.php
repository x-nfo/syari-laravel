<x-filament-panels::page>
    <style>
        .krm-ro-stack {
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }

        /* Top Summary Stat Cards */
        .krm-ro-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 1rem;
        }

        @media (max-width: 900px) {
            .krm-ro-stats {
                grid-template-columns: 1fr;
            }
        }

        .krm-ro-stat-card {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
            padding: 1.125rem 1.25rem;
            border-radius: 0.75rem;
            background: #ffffff;
            border: 1px solid rgba(15, 23, 42, 0.08);
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        }

        .dark .krm-ro-stat-card {
            background: rgba(255, 255, 255, 0.04);
            border-color: rgba(255, 255, 255, 0.1);
            box-shadow: none;
        }

        .krm-ro-stat-label {
            font-size: 0.75rem;
            font-weight: 600;
            letter-spacing: 0.03em;
            text-transform: uppercase;
            color: var(--gray-500, #6b7280);
        }

        .dark .krm-ro-stat-label {
            color: var(--gray-400, #9ca3af);
        }

        .krm-ro-stat-value-row {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .krm-ro-stat-value {
            font-size: 1.375rem;
            font-weight: 700;
            line-height: 1.2;
            color: var(--gray-900, #111827);
        }

        .dark .krm-ro-stat-value {
            color: #ffffff;
        }

        .krm-ro-stat-sub {
            font-size: 0.8125rem;
            color: var(--gray-500, #6b7280);
            line-height: 1.4;
        }

        .dark .krm-ro-stat-sub {
            color: var(--gray-400, #9ca3af);
        }

        .krm-ro-pill-list {
            display: flex;
            flex-wrap: wrap;
            gap: 0.375rem;
            margin-top: 0.125rem;
        }

        .krm-ro-mini-pill {
            display: inline-flex;
            align-items: center;
            padding: 0.125rem 0.5rem;
            border-radius: 9999px;
            font-size: 0.6875rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            background: rgba(15, 23, 42, 0.06);
            color: var(--gray-700, #374151);
        }

        .dark .krm-ro-mini-pill {
            background: rgba(255, 255, 255, 0.1);
            color: var(--gray-200, #e5e7eb);
        }

        /* Courier Grid */
        .krm-ro-courier-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.875rem;
        }

        @media (max-width: 1024px) {
            .krm-ro-courier-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 640px) {
            .krm-ro-courier-grid {
                grid-template-columns: 1fr;
            }
        }

        .krm-ro-courier-card {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            width: 100%;
            padding: 0.9rem 1rem;
            border-radius: 0.75rem;
            border: 1.5px solid rgba(15, 23, 42, 0.1);
            background: #ffffff;
            text-align: left;
            cursor: pointer;
            transition: border-color 150ms ease, background-color 150ms ease, box-shadow 150ms ease, opacity 150ms ease;
        }

        .krm-ro-courier-card:hover {
            border-color: var(--primary-400, #fbbf24);
        }

        .dark .krm-ro-courier-card {
            background: rgba(255, 255, 255, 0.03);
            border-color: rgba(255, 255, 255, 0.1);
        }

        .krm-ro-courier-card.is-active {
            border-color: var(--primary-500, #f59e0b);
            background: rgba(245, 158, 11, 0.06);
            box-shadow: 0 1px 3px rgba(245, 158, 11, 0.12);
        }

        .dark .krm-ro-courier-card.is-active {
            border-color: var(--primary-400, #fbbf24);
            background: rgba(245, 158, 11, 0.12);
        }

        .krm-ro-courier-card.is-inactive {
            opacity: 0.72;
        }

        .krm-ro-courier-card.is-inactive:hover {
            opacity: 1;
        }

        .krm-ro-courier-info {
            display: flex;
            flex-direction: column;
            gap: 0.15rem;
            min-width: 0;
        }

        .krm-ro-courier-name {
            font-size: 0.9375rem;
            font-weight: 600;
            color: var(--gray-900, #111827);
            line-height: 1.3;
        }

        .dark .krm-ro-courier-name {
            color: #ffffff;
        }

        .krm-ro-courier-meta {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.75rem;
            color: var(--gray-500, #6b7280);
        }

        .krm-ro-courier-code {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            text-transform: uppercase;
            font-weight: 600;
        }

        /* Toggle Switch */
        .krm-ro-switch {
            position: relative;
            display: inline-flex;
            align-items: center;
            width: 2.75rem;
            height: 1.5rem;
            border-radius: 9999px;
            flex-shrink: 0;
            background: var(--gray-300, #d1d5db);
            transition: background-color 150ms ease;
        }

        .dark .krm-ro-switch {
            background: var(--gray-700, #374151);
        }

        .krm-ro-switch.is-on {
            background: var(--primary-600, #d97706);
        }

        .krm-ro-switch-thumb {
            position: absolute;
            left: 0.1875rem;
            width: 1.125rem;
            height: 1.125rem;
            border-radius: 9999px;
            background: #ffffff;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.2);
            transition: transform 150ms ease;
        }

        .krm-ro-switch.is-on .krm-ro-switch-thumb {
            transform: translateX(1.25rem);
        }

        /* Footer Toolbar */
        .krm-ro-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            margin-top: 1.25rem;
            padding-top: 1rem;
            border-top: 1px solid rgba(15, 23, 42, 0.08);
        }

        .dark .krm-ro-toolbar {
            border-top-color: rgba(255, 255, 255, 0.1);
        }

        .krm-ro-toolbar-group {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem;
        }

        /* Simulation 2-Column Workbench */
        .krm-ro-workbench {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1.35fr);
            gap: 1.5rem;
            align-items: start;
        }

        @media (max-width: 1024px) {
            .krm-ro-workbench {
                grid-template-columns: 1fr;
            }
        }

        .krm-ro-panel {
            display: flex;
            flex-direction: column;
            gap: 1.125rem;
        }

        .krm-ro-step-title {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--gray-900, #111827);
            margin-bottom: 0.5rem;
        }

        .dark .krm-ro-step-title {
            color: #ffffff;
        }

        .krm-ro-step-num {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 1.375rem;
            height: 1.375rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 700;
            background: rgba(245, 158, 11, 0.15);
            color: var(--primary-700, #b45309);
        }

        .dark .krm-ro-step-num {
            color: var(--primary-300, #fcd34d);
        }

        .krm-ro-inline-form {
            display: flex;
            gap: 0.5rem;
            align-items: stretch;
        }

        .krm-ro-inline-form > .krm-ro-grow {
            flex: 1 1 auto;
            min-width: 0;
        }

        .krm-ro-field-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.75rem;
        }

        @media (max-width: 520px) {
            .krm-ro-field-grid {
                grid-template-columns: 1fr;
            }
        }

        .krm-ro-field-label {
            display: block;
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--gray-600, #4b5563);
            margin-bottom: 0.375rem;
        }

        .dark .krm-ro-field-label {
            color: var(--gray-300, #d1d5db);
        }

        .krm-ro-dest-list {
            display: flex;
            flex-direction: column;
            gap: 0.375rem;
            margin-top: 0.75rem;
            max-height: 16rem;
            overflow-y: auto;
            padding-right: 0.25rem;
        }

        .krm-ro-dest-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.625rem 0.75rem;
            border-radius: 0.5rem;
            border: 1px solid rgba(15, 23, 42, 0.08);
            background: rgba(15, 23, 42, 0.02);
            font-size: 0.8125rem;
        }

        .dark .krm-ro-dest-item {
            border-color: rgba(255, 255, 255, 0.1);
            background: rgba(255, 255, 255, 0.03);
        }

        .krm-ro-dest-item.is-selected {
            border-color: var(--primary-500, #f59e0b);
            background: rgba(245, 158, 11, 0.08);
        }

        .krm-ro-dest-label {
            font-weight: 500;
            color: var(--gray-800, #1f2937);
            line-height: 1.35;
        }

        .dark .krm-ro-dest-label {
            color: var(--gray-100, #f3f4f6);
        }

        .krm-ro-dest-id {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.75rem;
            color: var(--gray-500, #6b7280);
            margin-top: 0.125rem;
        }

        .krm-ro-selected-chip {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            padding: 0.625rem 0.875rem;
            border-radius: 0.625rem;
            background: rgba(245, 158, 11, 0.09);
            border: 1px solid rgba(245, 158, 11, 0.28);
            font-size: 0.8125rem;
            color: var(--gray-800, #1f2937);
        }

        .dark .krm-ro-selected-chip {
            color: var(--gray-100, #f3f4f6);
        }

        /* Results Box & Table */
        .krm-ro-results-box {
            border-radius: 0.75rem;
            border: 1px solid rgba(15, 23, 42, 0.09);
            background: rgba(15, 23, 42, 0.015);
            overflow: hidden;
        }

        .dark .krm-ro-results-box {
            border-color: rgba(255, 255, 255, 0.1);
            background: rgba(255, 255, 255, 0.02);
        }

        .krm-ro-results-header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            padding: 0.875rem 1rem;
            border-bottom: 1px solid rgba(15, 23, 42, 0.08);
            background: rgba(15, 23, 42, 0.025);
        }

        .dark .krm-ro-results-header {
            border-bottom-color: rgba(255, 255, 255, 0.1);
            background: rgba(255, 255, 255, 0.04);
        }

        .krm-ro-table-wrap {
            overflow-x: auto;
        }

        .krm-ro-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.875rem;
        }

        .krm-ro-table th {
            padding: 0.65rem 1rem;
            text-align: left;
            font-size: 0.7rem;
            font-weight: 700;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: var(--gray-500, #6b7280);
            border-bottom: 1px solid rgba(15, 23, 42, 0.08);
        }

        .krm-ro-table td {
            padding: 0.75rem 1rem;
            border-bottom: 1px solid rgba(15, 23, 42, 0.06);
            vertical-align: middle;
        }

        .dark .krm-ro-table th,
        .dark .krm-ro-table td {
            border-bottom-color: rgba(255, 255, 255, 0.08);
        }

        .krm-ro-table tbody tr:last-child td {
            border-bottom: none;
        }

        .krm-ro-table tbody tr:hover {
            background: rgba(15, 23, 42, 0.02);
        }

        .dark .krm-ro-table tbody tr:hover {
            background: rgba(255, 255, 255, 0.03);
        }

        .krm-ro-price {
            text-align: right;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
            color: var(--gray-900, #111827);
        }

        .dark .krm-ro-price {
            color: #ffffff;
        }

        .krm-ro-service-desc {
            font-size: 0.75rem;
            color: var(--gray-500, #6b7280);
            margin-top: 0.1rem;
        }

        .krm-ro-empty {
            padding: 2.25rem 1.5rem;
            text-align: center;
            color: var(--gray-500, #6b7280);
            font-size: 0.875rem;
            line-height: 1.55;
        }

        .krm-ro-empty-title {
            font-weight: 600;
            color: var(--gray-800, #1f2937);
            margin-bottom: 0.25rem;
        }

        .dark .krm-ro-empty-title {
            color: var(--gray-100, #f3f4f6);
        }

        .krm-ro-divider {
            height: 1px;
            background: rgba(15, 23, 42, 0.08);
            margin: 0.25rem 0;
        }

        .dark .krm-ro-divider {
            background: rgba(255, 255, 255, 0.1);
        }
    </style>

    @php
        $enabledCouriers = $this->getEnabledCouriers();
        $availableCouriers = $this->getAvailableCouriers();
        $hasUnsaved = $this->hasUnsavedCourierChanges();
        $canUpdateShipping = $this->canUpdateShipping();
    @endphp

    <div class="krm-ro-stack">
        {{-- Ringkasan Status Konfigurasi --}}
        <div class="krm-ro-stats">
            <div class="krm-ro-stat-card">
                <div class="krm-ro-stat-label">Koneksi API RajaOngkir</div>
                <div class="krm-ro-stat-value-row">
                    <x-filament::badge :color="$this->hasApiKey() ? 'success' : 'danger'" size="lg">
                        {{ $this->hasApiKey() ? 'Terhubung' : 'Belum Dikonfigurasi' }}
                    </x-filament::badge>
                </div>
                <div class="krm-ro-stat-sub">
                    {{ $this->hasApiKey() ? 'Komerce API v1 aktif (RAJAONGKIR_API_KEY di .env).' : 'Isi RAJAONGKIR_API_KEY di file .env untuk mengaktifkan ongkir.' }}
                </div>
            </div>

            <div class="krm-ro-stat-card">
                <div class="krm-ro-stat-label">Origin ID Pengiriman</div>
                <div class="krm-ro-stat-value-row">
                    <span class="krm-ro-stat-value">{{ $this->getOriginId() }}</span>
                    <x-filament::badge color="gray">Asal Toko</x-filament::badge>
                </div>
                <div class="krm-ro-stat-sub">
                    ID kecamatan gudang asal pengirim (<code>RAJAONGKIR_ORIGIN_ID</code>).
                </div>
            </div>

            <div class="krm-ro-stat-card">
                <div class="krm-ro-stat-label">Kurir Aktif di Checkout</div>
                <div class="krm-ro-stat-value-row">
                    <span class="krm-ro-stat-value">{{ count($enabledCouriers) }} / {{ count($availableCouriers) }}</span>
                    <x-filament::badge :color="count($enabledCouriers) > 0 ? 'success' : 'danger'">
                        {{ count($enabledCouriers) > 0 ? 'Aktif' : 'Semua Nonaktif' }}
                    </x-filament::badge>
                </div>
                @if (count($enabledCouriers) > 0)
                    <div class="krm-ro-pill-list">
                        @foreach ($enabledCouriers as $activeCode)
                            <span class="krm-ro-mini-pill">{{ $availableCouriers[$activeCode] ?? $activeCode }}</span>
                        @endforeach
                    </div>
                @else
                    <div class="krm-ro-stat-sub">Aktifkan minimal 1 kurir di bawah agar ongkir tampil di checkout.</div>
                @endif
            </div>
        </div>

        {{-- Section 1: Pengaturan Kurir Aktif / Nonaktif --}}
        <x-filament::section
            icon="heroicon-o-truck"
            heading="Pengaturan Kurir Aktif"
            description="Klik kartu kurir untuk mengaktifkan atau menonaktifkan layanan ekspedisi di halaman checkout, lalu klik Simpan."
        >
            <x-slot name="afterHeader">
                @if ($hasUnsaved)
                    <x-filament::badge color="warning" icon="heroicon-m-exclamation-triangle">
                        Perubahan belum disimpan
                    </x-filament::badge>
                @else
                    <x-filament::badge color="success" icon="heroicon-m-check-circle">
                        Tersimpan
                    </x-filament::badge>
                @endif
            </x-slot>

            <div class="krm-ro-courier-grid">
                @foreach ($availableCouriers as $code => $name)
                    @php
                        $isActive = in_array($code, $selectedCouriers, true);
                    @endphp
                    <button
                        type="button"
                        @if ($canUpdateShipping)
                            wire:click="toggleCourier('{{ $code }}')"
                        @else
                            disabled
                        @endif
                        aria-pressed="{{ $isActive ? 'true' : 'false' }}"
                        class="krm-ro-courier-card {{ $isActive ? 'is-active' : 'is-inactive' }}"
                    >
                        <div class="krm-ro-courier-info">
                            <span class="krm-ro-courier-name">{{ $name }}</span>
                            <span class="krm-ro-courier-meta">
                                <span class="krm-ro-courier-code">{{ $code }}</span>
                                <span>&bull;</span>
                                <span>{{ $isActive ? 'Aktif di checkout' : 'Nonaktif' }}</span>
                            </span>
                        </div>
                        <span class="krm-ro-switch {{ $isActive ? 'is-on' : '' }}" aria-hidden="true">
                            <span class="krm-ro-switch-thumb"></span>
                        </span>
                    </button>
                @endforeach
            </div>

            @if ($canUpdateShipping)
                <div class="krm-ro-toolbar">
                    <div class="krm-ro-toolbar-group">
                        <x-filament::button size="sm" color="gray" outlined wire:click="enableAllCouriers">
                            Aktifkan Semua
                        </x-filament::button>
                        <x-filament::button size="sm" color="gray" outlined wire:click="disableAllCouriers">
                            Nonaktifkan Semua
                        </x-filament::button>
                        @if ($hasUnsaved)
                            <x-filament::button size="sm" color="gray" wire:click="resetCourierChanges">
                                Batalkan Perubahan
                            </x-filament::button>
                        @endif
                    </div>
                    <x-filament::button wire:click="saveCouriers" icon="heroicon-m-check">
                        Simpan Kurir Aktif ({{ count($selectedCouriers) }})
                    </x-filament::button>
                </div>
            @endif
        </x-filament::section>

        {{-- Section 2: Simulasi & Pencarian Lokasi (2-Column Workbench) --}}
        <x-filament::section
            icon="heroicon-o-calculator"
            heading="Simulasi Ongkir & Cek Kode Lokasi"
            description="Gunakan alat ini untuk mengecek tarif berdasarkan kurir yang aktif atau mencari Origin/Destination ID."
        >
            <div class="krm-ro-workbench">
                {{-- Kolom Kiri: Pencarian + Input Berat --}}
                <div class="krm-ro-panel">
                    <div>
                        <div class="krm-ro-step-title">
                            <span class="krm-ro-step-num">1</span>
                            <span>Cari Kecamatan atau Kota Tujuan</span>
                        </div>
                        <form wire:submit="searchDestinations" class="krm-ro-inline-form">
                            <div class="krm-ro-grow">
                                <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
                                    <x-filament::input
                                        type="text"
                                        wire:model="searchQuery"
                                        placeholder="Ketik min. 3 huruf, misal: Kemang, Bandung..."
                                    />
                                </x-filament::input.wrapper>
                            </div>
                            <x-filament::button type="submit" color="gray">
                                Cari
                            </x-filament::button>
                        </form>

                        @if (count($destinations) > 0)
                            <div class="krm-ro-dest-list">
                                @foreach ($destinations as $dest)
                                    @php
                                        $destId = isset($dest['id']) ? (int) $dest['id'] : 0;
                                        $destLabel = (string) ($dest['label'] ?? '-');
                                        $isSelectedDest = $destId > 0 && $destinationId === $destId;
                                    @endphp
                                    <div class="krm-ro-dest-item {{ $isSelectedDest ? 'is-selected' : '' }}">
                                        <div>
                                            <div class="krm-ro-dest-label">{{ $destLabel }}</div>
                                            <div class="krm-ro-dest-id">ID: {{ $destId ?: '-' }}</div>
                                        </div>
                                        @if ($destId > 0)
                                            <x-filament::button
                                                size="xs"
                                                :color="$isSelectedDest ? 'primary' : 'gray'"
                                                wire:click="selectDestination({{ $destId }}, {{ \Illuminate\Support\Js::from($destLabel) }})"
                                            >
                                                {{ $isSelectedDest ? 'Dipilih' : 'Pilih & Cek' }}
                                            </x-filament::button>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @elseif ($hasSearchedDestinations)
                            <div class="krm-ro-stat-sub" style="margin-top: 0.625rem;">
                                Lokasi tidak ditemukan. Coba kata kunci kecamatan/kota yang lebih spesifik (minimal 3 huruf).
                            </div>
                        @endif
                    </div>

                    <div class="krm-ro-divider"></div>

                    <div>
                        <div class="krm-ro-step-title">
                            <span class="krm-ro-step-num">2</span>
                            <span>Hitung Tarif Berdasarkan Berat Paket</span>
                        </div>

                        @if ($selectedDestinationLabel !== '' && $destinationId > 0)
                            <div class="krm-ro-selected-chip" style="margin-bottom: 0.75rem;">
                                <span><strong>Tujuan:</strong> {{ $selectedDestinationLabel }}</span>
                                <x-filament::badge color="primary">ID {{ $destinationId }}</x-filament::badge>
                            </div>
                        @endif

                        <form wire:submit="calculateShipping" class="krm-ro-panel" style="gap: 0.875rem;">
                            <div class="krm-ro-field-grid">
                                <div>
                                    <label class="krm-ro-field-label" for="ro-destination-id">Destination ID</label>
                                    <x-filament::input.wrapper>
                                        <x-filament::input
                                            id="ro-destination-id"
                                            type="number"
                                            min="0"
                                            wire:model="destinationId"
                                            placeholder="Misal: 8499"
                                        />
                                    </x-filament::input.wrapper>
                                </div>
                                <div>
                                    <label class="krm-ro-field-label" for="ro-weight-grams">Berat Paket</label>
                                    <x-filament::input.wrapper suffix="gram">
                                        <x-filament::input
                                            id="ro-weight-grams"
                                            type="number"
                                            min="1"
                                            wire:model="weightGrams"
                                        />
                                    </x-filament::input.wrapper>
                                </div>
                            </div>

                            <div>
                                <x-filament::button type="submit" icon="heroicon-m-paper-airplane">
                                    Hitung Ongkir Sekarang
                                </x-filament::button>
                            </div>
                        </form>
                    </div>
                </div>

                {{-- Kolom Kanan: Tabel Hasil Tarif --}}
                <div class="krm-ro-results-box">
                    <div class="krm-ro-results-header">
                        <div style="font-size: 0.875rem; font-weight: 600;">
                            Hasil Simulasi Tarif
                        </div>
                        <div class="krm-ro-toolbar-group">
                            @if (count($shippingOptions) > 0)
                                <x-filament::badge color="success">
                                    {{ count($shippingOptions) }} layanan ditemukan
                                </x-filament::badge>
                                <x-filament::badge color="gray">
                                    {{ number_format(max(1, $weightGrams), 0, ',', '.') }} g
                                </x-filament::badge>
                            @else
                                <x-filament::badge color="gray">
                                    {{ count($enabledCouriers) }} kurir aktif
                                </x-filament::badge>
                            @endif
                        </div>
                    </div>

                    @if (count($shippingOptions) > 0)
                        <div class="krm-ro-table-wrap">
                            <table class="krm-ro-table">
                                <thead>
                                    <tr>
                                        <th>Kurir</th>
                                        <th>Layanan</th>
                                        <th>Estimasi</th>
                                        <th style="text-align: right;">Tarif</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($shippingOptions as $index => $option)
                                        <tr>
                                            <td>
                                                <x-filament::badge color="gray">
                                                    {{ $option['courier_name'] }}
                                                </x-filament::badge>
                                            </td>
                                            <td>
                                                <div style="display: flex; align-items: center; gap: 0.4rem; flex-wrap: wrap;">
                                                    <span style="font-weight: 600;">{{ $option['service'] }}</span>
                                                    @if ($index === 0)
                                                        <x-filament::badge color="success" size="sm">Termurah</x-filament::badge>
                                                    @endif
                                                </div>
                                                @if ($option['description'] !== '')
                                                    <div class="krm-ro-service-desc">{{ $option['description'] }}</div>
                                                @endif
                                            </td>
                                            <td style="white-space: nowrap;">
                                                {{ $option['etd'] ?: '-' }}
                                            </td>
                                            <td class="krm-ro-price">
                                                Rp {{ number_format($option['cost'], 0, ',', '.') }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @elseif ($hasCalculated && count($enabledCouriers) === 0)
                        <div class="krm-ro-empty">
                            <div class="krm-ro-empty-title">Tidak ada kurir aktif</div>
                            Aktifkan minimal satu kurir pada bagian <strong>Pengaturan Kurir Aktif</strong> di atas lalu klik <strong>Simpan</strong>.
                        </div>
                    @elseif ($hasCalculated && $destinationId > 0)
                        <div class="krm-ro-empty">
                            <div class="krm-ro-empty-title">Tarif tidak tersedia</div>
                            Tidak ada layanan kurir aktif yang mendukung tujuan <strong>ID {{ $destinationId }}</strong>, atau cek kembali status API Key RajaOngkir.
                        </div>
                    @else
                        <div class="krm-ro-empty">
                            <div class="krm-ro-empty-title">Belum ada simulasi tarif</div>
                            Cari kecamatan/kota tujuan di sebelah kiri lalu klik <strong>Pilih &amp; Cek</strong>, atau masukkan Destination ID dan klik <strong>Hitung Ongkir Sekarang</strong>.
                        </div>
                    @endif
                </div>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>

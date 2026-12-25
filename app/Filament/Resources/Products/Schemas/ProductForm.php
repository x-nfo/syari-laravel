<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Filament\Forms\Components\AssetSelect;
use App\Filament\Forms\Components\MediaSource;
use App\Filament\Resources\ColorSwatches\Schemas\ColorSwatchForm;
use App\Models\Asset;
use App\Models\ColorSwatch;
use App\Services\ProductVariantSyncService;
use App\Support\MediaHelper;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        $disk = MediaHelper::catalogDisk();

        return $schema
            ->columns(1)
            ->components([
                Tabs::make('ProductTabs')
                    ->columnSpanFull()
                    ->persistTabInQueryString()
                    ->tabs([
                        Tab::make('Informasi & Media Produk')
                            ->icon('heroicon-o-shopping-bag')
                            ->schema([
                                Grid::make(['default' => 1, 'lg' => 3])
                                    ->schema([
                                        Group::make()
                                            ->columnSpan(['lg' => 2])
                                            ->schema([
                                                Section::make('Informasi Utama (Bahasa Inggris)')
                                                    ->schema([
                                                        TextInput::make('name.en')
                                                            ->label('Nama Produk')
                                                            ->placeholder('Contoh: Medina Syari Abaya')
                                                            ->required()
                                                            ->live(onBlur: true)
                                                            ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                                                                if (filled($state) && blank($get('slug'))) {
                                                                    $set('slug', Str::slug($state));
                                                                }
                                                            }),
                                                        TextInput::make('slug')
                                                            ->label('Slug URL')
                                                            ->prefix('/products/')
                                                            ->required()
                                                            ->unique(ignoreRecord: true),
                                                        RichEditor::make('description.en')
                                                            ->label('Deskripsi Produk'),
                                                    ]),

                                                Section::make('Terjemahan Bahasa Indonesia (Opsional)')
                                                    ->description('Kosongkan untuk mengikuti versi Inggris.')
                                                    ->collapsible()
                                                    ->collapsed()
                                                    ->schema([
                                                        TextInput::make('name.id')
                                                            ->label('Nama Produk (Bahasa Indonesia)')
                                                            ->placeholder('Contoh: Abaya Syari Medina'),
                                                        RichEditor::make('description.id')
                                                            ->label('Deskripsi Produk (Bahasa Indonesia)'),
                                                    ]),
                                            ]),

                                        Group::make()
                                            ->columnSpan(['lg' => 1])
                                            ->schema([
                                                Section::make('Visibilitas & Organisasi')
                                                    ->schema([
                                                        Toggle::make('is_enabled')
                                                            ->label('Tayangkan di Toko')
                                                            ->default(true),
                                                        Toggle::make('is_featured')
                                                            ->label('Produk Unggulan')
                                                            ->default(false),
                                                        Select::make('collections')
                                                            ->label('Koleksi')
                                                            ->relationship('collections', 'slug')
                                                            ->multiple()
                                                            ->preload()
                                                            ->searchable(),
                                                        Select::make('size_guide_id')
                                                            ->label('Panduan Ukuran (Override)')
                                                            ->helperText('Kosongkan untuk ikut default koleksi.')
                                                            ->relationship('sizeGuide', 'name')
                                                            ->searchable()
                                                            ->preload()
                                                            ->placeholder('Ikuti default koleksi'),
                                                    ]),

                                                Section::make('Pengiriman (RajaOngkir)')
                                                    ->description('Berat & dimensi paket default.')
                                                    ->schema([
                                                        TextInput::make('weight')
                                                            ->label('Berat')
                                                            ->suffix('gram')
                                                            ->numeric()
                                                            ->default(400),
                                                        Grid::make(3)
                                                            ->schema([
                                                                TextInput::make('length')
                                                                    ->label('P (cm)')
                                                                    ->numeric(),
                                                                TextInput::make('width')
                                                                    ->label('L (cm)')
                                                                    ->numeric(),
                                                                TextInput::make('height')
                                                                    ->label('T (cm)')
                                                                    ->numeric(),
                                                            ]),
                                                    ]),
                                            ]),
                                    ]),

                                Section::make('Media Produk')
                                    ->columns(['default' => 1, 'lg' => 2])
                                    ->schema([
                                        Section::make('Foto Utama')
                                            ->compact()
                                            ->columnSpan(1)
                                            ->schema(static function () {
                                                $media = MediaSource::make('image_path', 'image_asset_id', 'Foto Utama Produk', 'products');
                                                if ($media[2] instanceof FileUpload) {
                                                    $media[2]
                                                        ->imagePreviewHeight('150')
                                                        ->extraAttributes(['class' => 'max-w-sm']);
                                                }

                                                return $media;
                                            }),
                                        Section::make('Galeri Tambahan')
                                            ->compact()
                                            ->columnSpan(1)
                                            ->schema([
                                                FileUpload::make('gallery_paths')
                                                    ->label('Foto Galeri Tambahan')
                                                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Unggah foto galeri tambahan (maks. 5 MB). Seret untuk mengatur urutan.')
                                                    ->image()
                                                    ->imagePreviewHeight('120')
                                                    ->extraAttributes(['class' => 'max-w-md'])
                                                    ->multiple()
                                                    ->reorderable()
                                                    ->disk($disk)
                                                    ->directory('products/gallery')
                                                    ->visibility('public')
                                                    ->maxSize(5120),
                                                AssetSelect::gallery()
                                                    ->label('Galeri dari Pustaka Media')
                                                    ->helperText(null)
                                                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Aset tambahan akan digabung ke galeri produk. Seret untuk mengatur urutan.')
                                                    ->reorderable(),
                                            ]),
                                    ]),
                            ]),

                        Tab::make('Harga, Stok & Varian')
                            ->icon('heroicon-o-swatch')
                            ->schema([
                                Section::make('Tipe Produk')
                                    ->schema([
                                        Toggle::make('has_variants')
                                            ->label('Produk memiliki varian (Warna, Ukuran, dll.)')
                                            ->helperText('Matikan untuk SKU tunggal; nyalakan untuk matriks varian.')
                                            ->default(false)
                                            ->live()
                                            ->dehydrated(false),
                                    ]),

                                // Simple Product Pricing (when has_variants = false)
                                Section::make('Harga & Inventaris (SKU Tunggal)')
                                    ->columns(4)
                                    ->visible(fn (Get $get): bool => ! (bool) $get('has_variants'))
                                    ->schema([
                                        Hidden::make('simple_original_stock')
                                            ->dehydrated(false),
                                        TextInput::make('simple_price')
                                            ->label('Harga (IDR)')
                                            ->prefix('Rp')
                                            ->numeric()
                                            ->default(0)
                                            ->dehydrated(false),
                                        TextInput::make('simple_compare_at_price')
                                            ->label('Harga Coret (Opsional)')
                                            ->helperText('Isi lebih tinggi dari harga jual.')
                                            ->prefix('Rp')
                                            ->numeric()
                                            ->minValue(0)
                                            ->dehydrated(false),
                                        TextInput::make('simple_stock')
                                            ->label('Stok')
                                            ->numeric()
                                            ->default(10)
                                            ->dehydrated(false),
                                        TextInput::make('simple_sku')
                                            ->label('SKU')
                                            ->placeholder('Otomatis dibuat jika kosong')
                                            ->dehydrated(false),
                                        Toggle::make('simple_track_inventory')
                                            ->label('Lacak Stok (Matikan untuk Pre-Order / Tidak Terbatas)')
                                            ->default(true)
                                            ->dehydrated(false)
                                            ->columnSpan(2),
                                        TextInput::make('simple_low_stock_threshold')
                                            ->label('Peringatan Stok Menipis (<=)')
                                            ->numeric()
                                            ->minValue(0)
                                            ->default(5)
                                            ->dehydrated(false)
                                            ->columnSpan(2),
                                    ]),

                                // Multi-Dimensional Fashion Variant Builder (Shopify / Shopee style)
                                Group::make()
                                    ->visible(fn (Get $get): bool => (bool) $get('has_variants'))
                                    ->schema([
                                        Section::make('Langkah 1 — Tentukan Opsi (Warna, Ukuran, Gender, dll.)')
                                            ->description('Isi nilai opsi lalu klik "Buat Matriks Varian".')
                                            ->schema([
                                                Repeater::make('variant_options')
                                                    ->hiddenLabel()
                                                    ->dehydrated(false)
                                                    ->addActionLabel('Tambah Opsi')
                                                    ->addAction(fn (Action $action): Action => $action->icon('heroicon-o-plus'))
                                                    ->default([
                                                        ['name' => 'Warna', 'display_type' => 'color_swatch', 'color_swatch_ids' => [], 'values' => []],
                                                        ['name' => 'Ukuran', 'display_type' => 'pill', 'color_swatch_ids' => [], 'values' => ['S', 'M', 'L', 'XL']],
                                                    ])
                                                    ->columns(4)
                                                    ->schema([
                                                        TextInput::make('name')
                                                            ->label('Nama Opsi')
                                                            ->placeholder('Warna / Ukuran / Gender')
                                                            ->required(),
                                                        Select::make('display_type')
                                                            ->label('Tampilan di Toko')
                                                            ->options([
                                                                'pill' => 'Tombol (S, M, L, Pria/Wanita)',
                                                                'color_swatch' => 'Swatch Warna (Lingkaran)',
                                                                'variant_image' => 'Thumbnail Foto Varian',
                                                            ])
                                                            ->default('pill')
                                                            ->live()
                                                            ->required(),
                                                        Select::make('color_swatch_ids')
                                                            ->label('Warna (Pilih atau + Tambah Warna)')
                                                            ->multiple()
                                                            ->searchable()
                                                            ->allowHtml()
                                                            ->options(static fn (): array => ColorSwatchForm::swatchSelectOptions())
                                                            ->createOptionForm(ColorSwatchForm::quickCreateFields($disk))
                                                            ->createOptionUsing(static function (array $data): int {
                                                                Gate::authorize('create', ColorSwatch::class);

                                                                $name = trim((string) $data['name']);
                                                                $rawCode = trim((string) ($data['code'] ?? ''));
                                                                $code = $rawCode !== ''
                                                                    ? Str::slug($rawCode)
                                                                    : ColorSwatchForm::uniqueCode($name);

                                                                if ($code === '') {
                                                                    $code = ColorSwatchForm::uniqueCode($name);
                                                                }

                                                                $existing = ColorSwatch::query()
                                                                    ->where('code', $code)
                                                                    ->first();

                                                                if ($existing !== null) {
                                                                    $code = ColorSwatchForm::uniqueCode($code);
                                                                }

                                                                $colors = ColorSwatch::normalizeColors($data['colors'] ?? [], (string) ($data['hex'] ?? '#4A201E'));
                                                                $swatch = ColorSwatch::query()->create([
                                                                    'code' => $code,
                                                                    'name' => $name,
                                                                    'hex' => $colors[0],
                                                                    'colors' => $colors,
                                                                    'image_path' => isset($data['image_path']) ? (string) $data['image_path'] : null,
                                                                ]);

                                                                return $swatch->id;
                                                            })
                                                            ->visible(fn (Get $get): bool => in_array((string) $get('display_type'), ['color_swatch', 'variant_image'], true))
                                                            ->columnSpan(2),
                                                        TagsInput::make('values')
                                                            ->label('Nilai (ketik & tekan Enter)')
                                                            ->placeholder('Contoh: S, M, L, XL atau Pria, Wanita')
                                                            ->visible(fn (Get $get): bool => (string) $get('display_type') === 'pill')
                                                            ->columnSpan(2),
                                                    ]),

                                                Actions::make([
                                                    Action::make('generateMatrix')
                                                        ->label('Buat Matriks Varian')
                                                        ->icon('heroicon-o-squares-plus')
                                                        ->color('primary')
                                                        ->action(function (Get $get, Set $set): void {
                                                            /** @var array<int, array<string, mixed>> $options */
                                                            $options = is_array($get('variant_options')) ? $get('variant_options') : [];
                                                            /** @var array<int|string, array<string, mixed>> $existing */
                                                            $existing = is_array($get('variant_rows')) ? $get('variant_rows') : [];
                                                            $rawPrice = $get('bulk_price');
                                                            $rawStock = $get('bulk_stock');
                                                            $rawCompare = $get('bulk_compare_at_price');
                                                            $defaultPrice = is_numeric($rawPrice) ? max(0, (int) $rawPrice) : 0;
                                                            $defaultStock = is_numeric($rawStock) ? max(0, (int) $rawStock) : 10;
                                                            $defaultCompare = is_numeric($rawCompare) && (int) $rawCompare > 0 ? (int) $rawCompare : null;

                                                            $rows = app(ProductVariantSyncService::class)->buildMatrixRows(
                                                                (string) ($get('slug') ?: $get('name.en') ?: 'product'),
                                                                $options,
                                                                $existing,
                                                                $defaultPrice,
                                                                $defaultStock,
                                                                $defaultCompare,
                                                            );

                                                            $set('variant_rows', $rows);

                                                            Notification::make()
                                                                ->title(count($rows).' kombinasi varian siap!')
                                                                ->success()
                                                                ->send();
                                                        }),
                                                ])->alignEnd(),
                                            ]),

                                        Section::make('Terapkan Harga & Stok ke Semua Varian')
                                            ->description('Hanya field yang diisi yang akan diperbarui; field yang dikosongkan tidak mengubah nilai varian.')
                                            ->compact()
                                            ->schema([
                                                Grid::make(['default' => 1, 'md' => 4])
                                                    ->schema([
                                                        TextInput::make('bulk_price')
                                                            ->label('Harga Massal (IDR)')
                                                            ->prefix('Rp')
                                                            ->numeric()
                                                            ->minValue(0)
                                                            ->placeholder('Kosong = tidak diubah')
                                                            ->dehydrated(false),
                                                        TextInput::make('bulk_compare_at_price')
                                                            ->label('Harga Coret Massal (Opsional)')
                                                            ->prefix('Rp')
                                                            ->numeric()
                                                            ->minValue(0)
                                                            ->placeholder('Kosong = tidak diubah')
                                                            ->helperText('Isi 0 untuk menghapus harga coret.')
                                                            ->dehydrated(false),
                                                        TextInput::make('bulk_stock')
                                                            ->label('Stok Massal')
                                                            ->numeric()
                                                            ->minValue(0)
                                                            ->placeholder('Kosong = tidak diubah')
                                                            ->dehydrated(false),
                                                        Actions::make([
                                                            Action::make('applyBulk')
                                                                ->label('Terapkan')
                                                                ->icon('heroicon-o-bolt')
                                                                ->color('primary')
                                                                ->extraAttributes(['class' => 'w-full justify-center py-2.5'])
                                                                ->action(function (Get $get, Set $set): void {
                                                                    /** @var array<int|string, array<string, mixed>> $rows */
                                                                    $rows = is_array($get('variant_rows')) ? $get('variant_rows') : [];

                                                                    $result = app(ProductVariantSyncService::class)->applyBulkValues(
                                                                        $rows,
                                                                        $get('bulk_price'),
                                                                        $get('bulk_compare_at_price'),
                                                                        $get('bulk_stock'),
                                                                    );

                                                                    if ($result['applied_fields'] === []) {
                                                                        Notification::make()
                                                                            ->title('Isi minimal satu field (Harga, Harga Coret, atau Stok) untuk diterapkan')
                                                                            ->warning()
                                                                            ->send();

                                                                        return;
                                                                    }

                                                                    foreach ($result['rows'] as $key => $row) {
                                                                        foreach ($result['applied_fields'] as $field) {
                                                                            $set("variant_rows.{$key}.{$field}", $row[$field] ?? null);
                                                                        }
                                                                    }

                                                                    $set('bulk_price', null);
                                                                    $set('bulk_compare_at_price', null);
                                                                    $set('bulk_stock', null);

                                                                    $skippedCompareCount = 0;
                                                                    if (in_array('compare_at_price', $result['applied_fields'], true)) {
                                                                        foreach ($result['rows'] as $row) {
                                                                            $rowCompare = $row['compare_at_price'] ?? null;
                                                                            $rowPrice = (int) ($row['price'] ?? 0);
                                                                            if (is_numeric($rowCompare) && (int) $rowCompare > 0 && (int) $rowCompare <= $rowPrice) {
                                                                                $skippedCompareCount++;
                                                                            }
                                                                        }
                                                                    }

                                                                    $fieldLabels = [
                                                                        'price' => 'Harga',
                                                                        'compare_at_price' => 'Harga Coret',
                                                                        'stock_on_hand' => 'Stok',
                                                                    ];
                                                                    $appliedText = implode(', ', array_map(
                                                                        static fn (string $field): string => $fieldLabels[$field] ?? $field,
                                                                        $result['applied_fields'],
                                                                    ));

                                                                    Notification::make()
                                                                        ->title($appliedText.' diterapkan ke '.count($result['rows']).' varian')
                                                                        ->success()
                                                                        ->send();

                                                                    if ($skippedCompareCount > 0) {
                                                                        Notification::make()
                                                                            ->title($skippedCompareCount.' varian memiliki harga jual >= harga coret sehingga harga coret akan diabaikan saat disimpan')
                                                                            ->warning()
                                                                            ->send();
                                                                    }
                                                                }),
                                                        ])->fullWidth()->extraAttributes(['class' => 'flex items-end md:self-end']),
                                                    ]),
                                            ]),

                                        Section::make('Langkah 2 — Matriks Varian (Harga, Stok, SKU & Foto)')
                                            ->description('Atur harga, stok, SKU, dan foto per varian. Gunakan "Samakan Foto per Warna" untuk menyalin foto warna ke semua ukuran.')
                                            ->headerActions([
                                                Action::make('syncColorImages')
                                                    ->label('Samakan Foto Warna')
                                                    ->icon('heroicon-o-photo')
                                                    ->color('primary')
                                                    ->tooltip('Isi otomatis foto varian yang masih kosong dari foto warna yang sama')
                                                    ->action(function (Get $get, Set $set): void {
                                                        /** @var array<int|string, array<string, mixed>> $rows */
                                                        $rows = is_array($get('variant_rows')) ? $get('variant_rows') : [];
                                                        /** @var array<int, array<string, mixed>> $options */
                                                        $options = is_array($get('variant_options')) ? $get('variant_options') : [];

                                                        $result = app(ProductVariantSyncService::class)->propagateImagesByColor($rows, $options);

                                                        self::writeVariantImagePaths($rows, $result['rows'], $set);

                                                        $notification = Notification::make()
                                                            ->title($result['updated'] > 0
                                                                ? 'Foto warna diterapkan ke '.$result['updated'].' varian ukuran kosong'
                                                                : 'Tidak ada foto warna tersimpan yang bisa disalin. Simpan produk dulu jika foto baru diunggah');

                                                        $result['updated'] > 0 ? $notification->success() : $notification->warning();

                                                        $notification->send();
                                                    }),
                                            ])
                                            ->schema([
                                                Repeater::make('variant_rows')
                                                    ->hiddenLabel()
                                                    ->dehydrated(false)
                                                    ->addable(false)
                                                    ->reorderable(false)
                                                    ->collapsible()
                                                    ->collapsed()
                                                    ->collapseAllAction(fn (Action $action): Action => $action
                                                        ->iconButton()
                                                        ->icon('heroicon-o-chevron-double-up')
                                                        ->tooltip('Tutup Semua'))
                                                    ->expandAllAction(fn (Action $action): Action => $action
                                                        ->iconButton()
                                                        ->icon('heroicon-o-chevron-double-down')
                                                        ->tooltip('Buka Semua'))
                                                    ->extraItemActions([
                                                        Action::make('applyImageToColor')
                                                            ->label('Terapkan foto ke semua ukuran warna ini')
                                                            ->tooltip('Terapkan foto ke semua ukuran warna ini')
                                                            ->icon('heroicon-o-photo')
                                                            ->visible(function (Get $get): bool {
                                                                /** @var array<int, array<string, mixed>> $options */
                                                                $options = is_array($get('variant_options')) ? $get('variant_options') : [];

                                                                return app(ProductVariantSyncService::class)->colorGroupCodes($options) !== [];
                                                            })
                                                            ->action(function (array $arguments, Get $get, Set $set): void {
                                                                /** @var array<int|string, array<string, mixed>> $rows */
                                                                $rows = is_array($get('variant_rows')) ? $get('variant_rows') : [];
                                                                /** @var array<int, array<string, mixed>> $options */
                                                                $options = is_array($get('variant_options')) ? $get('variant_options') : [];

                                                                $result = app(ProductVariantSyncService::class)->propagateImagesByColor(
                                                                    $rows,
                                                                    $options,
                                                                    $arguments['item'] ?? null,
                                                                );

                                                                self::writeVariantImagePaths($rows, $result['rows'], $set);

                                                                $notification = Notification::make()
                                                                    ->title($result['updated'] > 0
                                                                        ? 'Foto diterapkan ke '.$result['updated'].' ukuran dengan warna sama'
                                                                        : 'Tidak ada ukuran lain yang perlu diisi. Simpan produk dulu jika foto baru diunggah');

                                                                $result['updated'] > 0 ? $notification->success() : $notification->warning();

                                                                $notification->send();
                                                            }),
                                                    ])
                                                    ->itemLabel(function (array $state): HtmlString {
                                                        $label = e((string) ($state['label'] ?? 'Varian'));
                                                        $priceInt = (int) ($state['price'] ?? 0);
                                                        $compareInt = isset($state['compare_at_price']) && is_numeric($state['compare_at_price']) ? (int) $state['compare_at_price'] : 0;
                                                        $price = 'Rp '.number_format($priceInt, 0, ',', '.');
                                                        $compareSuffix = $compareInt > $priceInt ? ' (Normal: Rp '.number_format($compareInt, 0, ',', '.').')' : '';
                                                        $stock = (int) ($state['stock_on_hand'] ?? 0);
                                                        $sku = trim((string) ($state['sku'] ?? ''));
                                                        $skuSuffix = $sku !== '' ? ' · ['.e($sku).']' : '';
                                                        $hasPhoto = filled($state['image_asset_id'] ?? null) || filled($state['image_path'] ?? null);
                                                        $photoBadge = $hasPhoto ? ' · Foto' : '';
                                                        $isEnabled = array_key_exists('is_enabled', $state) ? (bool) $state['is_enabled'] : true;
                                                        $statusBadge = ! $isEnabled ? ' · Nonaktif' : '';

                                                        $meta = e("{$price}{$compareSuffix} · Stok: {$stock}").$skuSuffix.$photoBadge.$statusBadge;

                                                        return new HtmlString(
                                                            '<span class="inline-flex flex-wrap items-center gap-x-2 gap-y-0.5">'
                                                            ."<span class=\"text-base font-semibold text-gray-950 dark:text-white\">{$label}</span>"
                                                            ."<span class=\"font-normal text-xs text-gray-500 dark:text-gray-400\">{$meta}</span>"
                                                            .'</span>'
                                                        );
                                                    })
                                                    ->columns(4)
                                                    ->schema([
                                                        Hidden::make('id'),
                                                        Hidden::make('combination_key'),
                                                        Hidden::make('option_pairs'),
                                                        Hidden::make('original_stock_on_hand'),
                                                        TextInput::make('label')
                                                            ->label(new HtmlString('<span class="text-xs font-normal text-gray-400 dark:text-gray-500">Kombinasi</span>'))
                                                            ->extraInputAttributes(['class' => 'font-semibold'])
                                                            ->readOnly(),
                                                        TextInput::make('price')
                                                            ->label(new HtmlString('<span class="text-xs font-normal text-gray-400 dark:text-gray-500">Harga (IDR)</span>'))
                                                            ->prefix('Rp')
                                                            ->numeric()
                                                            ->required(),
                                                        TextInput::make('stock_on_hand')
                                                            ->label(new HtmlString('<span class="text-xs font-normal text-gray-400 dark:text-gray-500">Stok</span>'))
                                                            ->numeric()
                                                            ->required(),
                                                        TextInput::make('sku')
                                                            ->label(new HtmlString('<span class="text-xs font-normal text-gray-400 dark:text-gray-500">SKU</span>'))
                                                            ->required(),
                                                        Section::make(new HtmlString('<span class="text-[11px] font-light text-gray-400 dark:text-gray-500">Pengaturan Lanjutan</span>'))
                                                            ->icon('heroicon-o-information-circle')
                                                            ->iconColor('gray')
                                                            ->extraAttributes(['class' => 'text-[11px] font-light [&_label]:text-[11px] [&_label]:font-normal [&_label]:text-gray-500'])
                                                            ->compact()
                                                            ->collapsible()
                                                            ->collapsed()
                                                            ->collapsed()
                                                            ->columns(['default' => 1, 'sm' => 2, 'lg' => 5])
                                                            ->columnSpan(4)
                                                            ->schema([
                                                                TextInput::make('compare_at_price')
                                                                    ->label(new HtmlString('<span class="text-[11px] font-normal text-gray-500 dark:text-gray-400">Harga Coret</span>'))
                                                                    ->prefix('Rp')
                                                                    ->numeric()
                                                                    ->minValue(0),
                                                                TextInput::make('weight')
                                                                    ->label(new HtmlString('<span class="text-[11px] font-normal text-gray-500 dark:text-gray-400">Berat Khusus (g)</span>'))
                                                                    ->numeric()
                                                                    ->default(0),
                                                                TextInput::make('low_stock_threshold')
                                                                    ->label(new HtmlString('<span class="text-[11px] font-normal text-gray-500 dark:text-gray-400">Stok Menipis (<=)</span>'))
                                                                    ->numeric()
                                                                    ->minValue(0)
                                                                    ->default(5),
                                                                Toggle::make('track_inventory')
                                                                    ->label(new HtmlString('<span class="text-[11px] font-normal text-gray-500 dark:text-gray-400">Lacak Stok</span>'))
                                                                    ->inline(false)
                                                                    ->default(true),
                                                                Toggle::make('is_enabled')
                                                                    ->label(new HtmlString('<span class="text-[11px] font-normal text-gray-500 dark:text-gray-400">Aktif</span>'))
                                                                    ->inline(false)
                                                                    ->default(true),
                                                                Toggle::make('image_asset_id_use_upload')
                                                                    ->label(new HtmlString('<span class="text-[11px] font-normal text-gray-500 dark:text-gray-400">Unggah Foto Baru</span>'))
                                                                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Aktifkan untuk mengunggah foto baru; biarkan mati untuk memilih dari Galeri Media.')
                                                                    ->inline(false)
                                                                    ->default(false)
                                                                    ->live()
                                                                    ->dehydrated(false)
                                                                    ->columnSpan(['default' => 1, 'lg' => 2]),
                                                                Select::make('image_asset_id')
                                                                    ->label(new HtmlString('<span class="text-[11px] font-normal text-gray-500 dark:text-gray-400">Foto Varian (Galeri Media)</span>'))
                                                                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Pilih foto dari Galeri Media. Kosongkan agar otomatis memakai foto warna, swatch, atau foto utama/galeri produk.')
                                                                    ->searchable()
                                                                    ->preload()
                                                                    ->allowHtml()
                                                                    ->options(static fn (): array => Asset::query()
                                                                        ->orderBy('name')
                                                                        ->limit(50)
                                                                        ->get()
                                                                        ->mapWithKeys(static fn (Asset $asset): array => [$asset->id => AssetSelect::optionHtml($asset)])
                                                                        ->all())
                                                                    ->getSearchResultsUsing(static fn (string $search): array => Asset::query()
                                                                        ->where('name', 'like', "%{$search}%")
                                                                        ->orderBy('name')
                                                                        ->limit(50)
                                                                        ->get()
                                                                        ->mapWithKeys(static fn (Asset $asset): array => [$asset->id => AssetSelect::optionHtml($asset)])
                                                                        ->all())
                                                                    ->getOptionLabelUsing(static function (mixed $value): ?string {
                                                                        if (! is_numeric($value)) {
                                                                            return null;
                                                                        }

                                                                        $asset = Asset::query()->find((int) $value);

                                                                        return $asset !== null ? AssetSelect::optionHtml($asset) : null;
                                                                    })
                                                                    ->visible(fn (Get $get): bool => ! (bool) $get('image_asset_id_use_upload'))
                                                                    ->live()
                                                                    ->afterStateUpdated(static function (mixed $state, Set $set): void {
                                                                        if (filled($state)) {
                                                                            $set('image_path', null);
                                                                        }
                                                                    })
                                                                    ->columnSpan(['default' => 1, 'lg' => 3]),
                                                                FileUpload::make('image_path')
                                                                    ->label(new HtmlString('<span class="text-[11px] font-normal text-gray-500 dark:text-gray-400">Unggah Foto Varian</span>'))
                                                                    ->hintIcon('heroicon-o-information-circle', tooltip: 'Kosongkan untuk otomatis memakai foto warna, swatch, atau foto utama/galeri produk. Klik ikon foto di kanan untuk menyalin foto ini ke semua ukuran dengan warna yang sama.')
                                                                    ->image()
                                                                    ->imageEditor()
                                                                    ->imagePreviewHeight('120')
                                                                    ->extraAttributes(['class' => 'max-w-xs'])
                                                                    ->disk($disk)
                                                                    ->directory('products/variants')
                                                                    ->visibility('public')
                                                                    ->maxSize(5120)
                                                                    ->visible(fn (Get $get): bool => (bool) $get('image_asset_id_use_upload') || filled($get('image_path')))
                                                                    ->afterStateUpdated(static function (mixed $state, Set $set): void {
                                                                        if (filled($state)) {
                                                                            $set('image_asset_id', null);
                                                                        }
                                                                    })
                                                                    ->columnSpanFull(),
                                                            ]),
                                                    ]),
                                            ]),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    /**
     * Write copied photos back one field at a time. Setting the whole repeater state
     * would bypass the FileUpload state cast and leave plain strings in raw state,
     * which breaks Filament's file upload endpoint on the next request.
     *
     * @param  array<int|string, array<string, mixed>>  $beforeRows
     * @param  array<int|string, array<string, mixed>>  $afterRows
     */
    private static function writeVariantImagePaths(array $beforeRows, array $afterRows, Set $set): void
    {
        foreach ($afterRows as $key => $row) {
            $afterAssetId = is_numeric($row['image_asset_id'] ?? null) ? (int) $row['image_asset_id'] : null;
            $beforeAssetId = is_numeric($beforeRows[$key]['image_asset_id'] ?? null) ? (int) $beforeRows[$key]['image_asset_id'] : null;

            if ($afterAssetId !== null && $afterAssetId !== $beforeAssetId) {
                $set("variant_rows.{$key}.image_asset_id", $afterAssetId);
                $set("variant_rows.{$key}.image_asset_id_use_upload", false);
            }

            $after = $row['image_path'] ?? null;

            if (! is_string($after) || $after === '') {
                continue;
            }

            $before = $beforeRows[$key]['image_path'] ?? null;
            if (is_array($before)) {
                $before = reset($before) ?: null;
            }

            if ($before === $after) {
                continue;
            }

            $set("variant_rows.{$key}.image_path", $after);
            if ($afterAssetId === null) {
                $set("variant_rows.{$key}.image_asset_id_use_upload", true);
            }
        }
    }
}

<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Filament\Forms\Components\AssetSelect;
use App\Filament\Forms\Components\MediaSource;
use App\Filament\Resources\ColorSwatches\Schemas\ColorSwatchForm;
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
                        Tab::make('Product Info & Media')
                            ->icon('heroicon-o-shopping-bag')
                            ->schema([
                                Grid::make(['default' => 1, 'lg' => 3])
                                    ->schema([
                                        Group::make()
                                            ->columnSpan(['lg' => 2])
                                            ->schema([
                                                Section::make('Basic Information (English Primary)')
                                                    ->schema([
                                                        TextInput::make('name.en')
                                                            ->label('Product Name')
                                                            ->placeholder('e.g. Medina Syari Abaya')
                                                            ->required()
                                                            ->live(onBlur: true)
                                                            ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                                                                if (filled($state) && blank($get('slug'))) {
                                                                    $set('slug', Str::slug($state));
                                                                }
                                                            }),
                                                        TextInput::make('slug')
                                                            ->label('URL Slug')
                                                            ->prefix('/products/')
                                                            ->required()
                                                            ->unique(ignoreRecord: true),
                                                        RichEditor::make('description.en')
                                                            ->label('Product Description'),
                                                    ]),

                                                Section::make('Indonesian Translation (Optional)')
                                                    ->description('Leave blank to automatically use the English title & description.')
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
                                                Section::make('Visibility & Organization')
                                                    ->schema([
                                                        Toggle::make('is_enabled')
                                                            ->label('Published on Storefront')
                                                            ->default(true),
                                                        Toggle::make('is_featured')
                                                            ->label('Featured Product (Highlights)')
                                                            ->default(false),
                                                        Select::make('collections')
                                                            ->label('Collections')
                                                            ->relationship('collections', 'slug')
                                                            ->multiple()
                                                            ->preload()
                                                            ->searchable(),
                                                        Select::make('size_guide_id')
                                                            ->label('Panduan Ukuran (Override Produk)')
                                                            ->helperText('Kosongkan untuk memakai panduan ukuran default dari koleksi.')
                                                            ->relationship('sizeGuide', 'name')
                                                            ->searchable()
                                                            ->preload()
                                                            ->placeholder('Ikuti default koleksi'),
                                                    ]),

                                                Section::make('Shipping (RajaOngkir)')
                                                    ->description('Default shipping weight & package dimensions.')
                                                    ->schema([
                                                        TextInput::make('weight')
                                                            ->label('Weight')
                                                            ->suffix('grams')
                                                            ->numeric()
                                                            ->default(400),
                                                        Grid::make(3)
                                                            ->schema([
                                                                TextInput::make('length')
                                                                    ->label('L (cm)')
                                                                    ->numeric(),
                                                                TextInput::make('width')
                                                                    ->label('W (cm)')
                                                                    ->numeric(),
                                                                TextInput::make('height')
                                                                    ->label('H (cm)')
                                                                    ->numeric(),
                                                            ]),
                                                    ]),
                                            ]),
                                    ]),

                                Section::make('Product Media')
                                    ->description('Upload main photo and gallery images (drag to reorder).')
                                    ->columns(2)
                                    ->schema([
                                        ...MediaSource::make('image_path', 'image_asset_id', 'Main Product Image', 'products'),
                                        FileUpload::make('gallery_paths')
                                            ->label('Additional Gallery Photos')
                                            ->image()
                                            ->multiple()
                                            ->reorderable()
                                            ->disk($disk)
                                            ->directory('products/gallery')
                                            ->visibility('public')
                                            ->maxSize(5120),
                                        AssetSelect::gallery()
                                            ->label('Gallery from Media Library')
                                            ->helperText('Aset tambahan akan digabung ke galeri produk. Seret untuk mengatur urutan.')
                                            ->reorderable()
                                            ->columnSpanFull(),
                                    ]),
                            ]),

                        Tab::make('Pricing, Stock & Variants')
                            ->icon('heroicon-o-swatch')
                            ->schema([
                                Section::make('Product Type')
                                    ->schema([
                                        Toggle::make('has_variants')
                                            ->label('This product has options / variants (Color, Size, Gender, etc.)')
                                            ->helperText('Turn OFF for single-SKU products (e.g. All Size). Turn ON for 2D/3D fashion matrices (Color × Size × Gender).')
                                            ->default(false)
                                            ->live()
                                            ->dehydrated(false),
                                    ]),

                                // Simple Product Pricing (when has_variants = false)
                                Section::make('Pricing & Inventory (Single SKU)')
                                    ->columns(4)
                                    ->visible(fn (Get $get): bool => ! (bool) $get('has_variants'))
                                    ->schema([
                                        Hidden::make('simple_original_stock')
                                            ->dehydrated(false),
                                        TextInput::make('simple_price')
                                            ->label('Price (IDR)')
                                            ->prefix('Rp')
                                            ->numeric()
                                            ->default(0)
                                            ->dehydrated(false),
                                        TextInput::make('simple_compare_at_price')
                                            ->label('Harga Coret / Normal (Opsional)')
                                            ->helperText('Isi lebih tinggi dari harga jual untuk menampilkan harga coret diskon.')
                                            ->prefix('Rp')
                                            ->numeric()
                                            ->minValue(0)
                                            ->dehydrated(false),
                                        TextInput::make('simple_stock')
                                            ->label('Stock')
                                            ->numeric()
                                            ->default(10)
                                            ->dehydrated(false),
                                        TextInput::make('simple_sku')
                                            ->label('SKU')
                                            ->placeholder('Auto-generated if blank')
                                            ->dehydrated(false),
                                        Toggle::make('simple_track_inventory')
                                            ->label('Track Stock (OFF for Pre-Order / Unlimited)')
                                            ->default(true)
                                            ->dehydrated(false)
                                            ->columnSpan(2),
                                        TextInput::make('simple_low_stock_threshold')
                                            ->label('Low Stock Alert (<=)')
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
                                        Section::make('Step 1 — Define Options (Color, Size, Gender, etc.)')
                                            ->description('Type each value and press Enter (e.g. Black, Mocha, Navy). Then click "Generate Variant Matrix" below.')
                                            ->schema([
                                                Repeater::make('variant_options')
                                                    ->hiddenLabel()
                                                    ->dehydrated(false)
                                                    ->addActionLabel('Add Option Dimension (e.g. Color, Size, Gender)')
                                                    ->default([
                                                        ['name' => 'Color', 'display_type' => 'color_swatch', 'color_swatch_ids' => [], 'values' => []],
                                                        ['name' => 'Size', 'display_type' => 'pill', 'color_swatch_ids' => [], 'values' => ['S', 'M', 'L', 'XL']],
                                                    ])
                                                    ->columns(4)
                                                    ->schema([
                                                        TextInput::make('name')
                                                            ->label('Option Name')
                                                            ->placeholder('Color / Size / Gender')
                                                            ->required(),
                                                        Select::make('display_type')
                                                            ->label('Storefront Display')
                                                            ->options([
                                                                'pill' => 'Buttons (S, M, L, Men/Women)',
                                                                'color_swatch' => 'Color Swatch (Circle)',
                                                                'variant_image' => 'Variant Photo Thumbnail',
                                                            ])
                                                            ->default('pill')
                                                            ->live()
                                                            ->required(),
                                                        Select::make('color_swatch_ids')
                                                            ->label('Colors (Select or + New Solid / Multi-Color)')
                                                            ->multiple()
                                                            ->searchable()
                                                            ->allowHtml()
                                                            ->options(static fn (): array => ColorSwatchForm::swatchSelectOptions())
                                                            ->createOptionForm(ColorSwatchForm::quickCreateFields($disk))
                                                            ->createOptionUsing(static function (array $data): int {
                                                                Gate::authorize('create', ColorSwatch::class);

                                                                $name = trim((string) $data['name']);
                                                                $code = Str::slug($name);
                                                                $existing = ColorSwatch::query()->where('code', $code)->first();

                                                                if ($existing !== null) {
                                                                    if (! Gate::allows('update', $existing)) {
                                                                        return $existing->id;
                                                                    }
                                                                }

                                                                $colors = ColorSwatch::normalizeColors($data['colors'] ?? [], (string) ($data['hex'] ?? '#4A201E'));
                                                                $swatch = ColorSwatch::query()->updateOrCreate(
                                                                    ['code' => $code],
                                                                    [
                                                                        'name' => $name,
                                                                        'hex' => $colors[0],
                                                                        'colors' => $colors,
                                                                        'image_path' => isset($data['image_path']) ? (string) $data['image_path'] : null,
                                                                    ],
                                                                );

                                                                return $swatch->id;
                                                            })
                                                            ->visible(fn (Get $get): bool => in_array((string) $get('display_type'), ['color_swatch', 'variant_image'], true))
                                                            ->columnSpan(2),
                                                        TagsInput::make('values')
                                                            ->label('Values (type & press Enter)')
                                                            ->placeholder('e.g. S, M, L, XL or Men, Women')
                                                            ->visible(fn (Get $get): bool => (string) $get('display_type') === 'pill')
                                                            ->columnSpan(2),
                                                    ]),

                                                Grid::make(['default' => 1, 'md' => 4])
                                                    ->schema([
                                                        TextInput::make('bulk_price')
                                                            ->label('Bulk Price (IDR)')
                                                            ->prefix('Rp')
                                                            ->numeric()
                                                            ->default(0)
                                                            ->dehydrated(false),
                                                        TextInput::make('bulk_compare_at_price')
                                                            ->label('Bulk Harga Coret (Opsional)')
                                                            ->prefix('Rp')
                                                            ->numeric()
                                                            ->minValue(0)
                                                            ->dehydrated(false),
                                                        TextInput::make('bulk_stock')
                                                            ->label('Bulk Stock')
                                                            ->numeric()
                                                            ->default(10)
                                                            ->dehydrated(false),
                                                        Actions::make([
                                                            Action::make('generateMatrix')
                                                                ->label('Generate Variant Matrix')
                                                                ->icon('heroicon-o-squares-plus')
                                                                ->color('primary')
                                                                ->action(function (Get $get, Set $set): void {
                                                                    /** @var array<int, array<string, mixed>> $options */
                                                                    $options = is_array($get('variant_options')) ? $get('variant_options') : [];
                                                                    /** @var array<int|string, array<string, mixed>> $existing */
                                                                    $existing = is_array($get('variant_rows')) ? $get('variant_rows') : [];
                                                                    $rawCompare = $get('bulk_compare_at_price');
                                                                    $defaultCompare = is_numeric($rawCompare) && (int) $rawCompare > 0 ? (int) $rawCompare : null;

                                                                    $rows = app(ProductVariantSyncService::class)->buildMatrixRows(
                                                                        (string) ($get('slug') ?: $get('name.en') ?: 'product'),
                                                                        $options,
                                                                        $existing,
                                                                        (int) ($get('bulk_price') ?? 0),
                                                                        (int) ($get('bulk_stock') ?? 10),
                                                                        $defaultCompare,
                                                                    );

                                                                    $set('variant_rows', $rows);

                                                                    Notification::make()
                                                                        ->title(count($rows).' variant combinations ready!')
                                                                        ->success()
                                                                        ->send();
                                                                }),
                                                            Action::make('applyBulk')
                                                                ->label('Apply Price & Stock to All')
                                                                ->icon('heroicon-o-bolt')
                                                                ->color('gray')
                                                                ->action(function (Get $get, Set $set): void {
                                                                    /** @var array<int|string, array<string, mixed>> $rows */
                                                                    $rows = is_array($get('variant_rows')) ? $get('variant_rows') : [];
                                                                    $price = (int) ($get('bulk_price') ?? 0);
                                                                    $rawCompare = $get('bulk_compare_at_price');
                                                                    $compareAtPrice = is_numeric($rawCompare) && (int) $rawCompare > 0 ? (int) $rawCompare : null;
                                                                    $stock = (int) ($get('bulk_stock') ?? 10);

                                                                    $updated = array_map(static fn (array $row): array => [
                                                                        ...$row,
                                                                        'price' => $price,
                                                                        'compare_at_price' => $compareAtPrice,
                                                                        'stock_on_hand' => $stock,
                                                                    ], $rows);

                                                                    $set('variant_rows', $updated);

                                                                    Notification::make()
                                                                        ->title('Bulk price & stock applied to '.count($updated).' variants')
                                                                        ->success()
                                                                        ->send();
                                                                }),
                                                        ])->alignEnd(),
                                                    ]),
                                            ]),

                                        Section::make('Step 2 — Variant Matrix (Price, Stock, SKU & Photo)')
                                            ->description('Adjust individual prices (e.g. XL surcharge), compare-at prices, stock counts, SKUs, or optional variant photos.')
                                            ->schema([
                                                Repeater::make('variant_rows')
                                                    ->hiddenLabel()
                                                    ->dehydrated(false)
                                                    ->addable(false)
                                                    ->reorderable(false)
                                                    ->collapsible()
                                                    ->itemLabel(function (array $state): string {
                                                        $label = (string) ($state['label'] ?? 'Variant');
                                                        $priceInt = (int) ($state['price'] ?? 0);
                                                        $compareInt = isset($state['compare_at_price']) && is_numeric($state['compare_at_price']) ? (int) $state['compare_at_price'] : 0;
                                                        $price = 'Rp '.number_format($priceInt, 0, ',', '.');
                                                        $compareSuffix = $compareInt > $priceInt ? ' (Normal: Rp '.number_format($compareInt, 0, ',', '.').')' : '';
                                                        $stock = (int) ($state['stock_on_hand'] ?? 0);
                                                        $sku = (string) ($state['sku'] ?? '');

                                                        return "{$label} — {$price}{$compareSuffix} | Stock: {$stock}".($sku !== '' ? " [{$sku}]" : '');
                                                    })
                                                    ->columns(4)
                                                    ->schema([
                                                        Hidden::make('id'),
                                                        Hidden::make('combination_key'),
                                                        Hidden::make('option_pairs'),
                                                        Hidden::make('original_stock_on_hand'),
                                                        TextInput::make('label')
                                                            ->label('Combination')
                                                            ->readOnly(),
                                                        TextInput::make('price')
                                                            ->label('Price (IDR)')
                                                            ->prefix('Rp')
                                                            ->numeric()
                                                            ->required(),
                                                        TextInput::make('compare_at_price')
                                                            ->label('Harga Coret (Opsional)')
                                                            ->prefix('Rp')
                                                            ->numeric()
                                                            ->minValue(0),
                                                        TextInput::make('stock_on_hand')
                                                            ->label('Stock')
                                                            ->numeric()
                                                            ->required(),
                                                        TextInput::make('sku')
                                                            ->label('SKU')
                                                            ->required(),
                                                        TextInput::make('weight')
                                                            ->label('Weight Override (g)')
                                                            ->numeric()
                                                            ->default(0),
                                                        TextInput::make('low_stock_threshold')
                                                            ->label('Low Stock (<=)')
                                                            ->numeric()
                                                            ->minValue(0)
                                                            ->default(5),
                                                        Toggle::make('track_inventory')
                                                            ->label('Track Stock')
                                                            ->default(true),
                                                        Toggle::make('is_enabled')
                                                            ->label('Active')
                                                            ->default(true),
                                                        FileUpload::make('image_path')
                                                            ->label('Variant Photo (Optional)')
                                                            ->image()
                                                            ->disk($disk)
                                                            ->directory('products/variants')
                                                            ->visibility('public')
                                                            ->maxSize(5120)
                                                            ->columnSpan(4),
                                                    ]),
                                            ]),
                                    ]),
                            ]),
                    ]),
            ]);
    }
}

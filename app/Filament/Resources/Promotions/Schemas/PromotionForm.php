<?php

namespace App\Filament\Resources\Promotions\Schemas;

use App\Enums\PromotionType;
use App\Models\Collection;
use App\Models\Product;
use App\Models\ProductVariant;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class PromotionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Informasi Promo & Kupon')
                    ->description('Isi Kode Kupon jika pelanggan harus mengetik kode, atau kosongkan untuk Promo Otomatis yang langsung aktif saat syarat terpenuhi.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama Promo')
                            ->placeholder('Contoh: Ramadhan Sale 20%, Promo Member Baru')
                            ->required()
                            ->maxLength(150),
                        TextInput::make('code')
                            ->label('Kode Kupon (Opsional — Kosongkan = Promo Otomatis)')
                            ->placeholder('Contoh: RAMADHAN20, WELCOME10')
                            ->helperText('Otomatis diubah ke HURUF KAPITAL. Kosongkan jika ingin menjadi Promo Otomatis atau Flash Sale.')
                            ->live()
                            ->afterStateUpdated(static function (?string $state, Set $set): void {
                                if (filled($state)) {
                                    $set('is_flash_sale', false);
                                }
                            })
                            ->unique(ignoreRecord: true)
                            ->maxLength(64)
                            ->dehydrateStateUsing(static fn (?string $state): ?string => filled($state) ? strtoupper(trim($state)) : null),
                        Textarea::make('description')
                            ->label('Deskripsi Promo (Opsional)')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),

                Section::make('Aturan Diskon & Target Produk / Koleksi')
                    ->columns(2)
                    ->schema([
                        Select::make('type')
                            ->label('Tipe Diskon')
                            ->options(collect(PromotionType::cases())->mapWithKeys(
                                static fn (PromotionType $type): array => [$type->value => $type->label()],
                            )->all())
                            ->default(PromotionType::PercentageOrder->value)
                            ->live()
                            ->afterStateUpdated(static function (?string $state, Set $set): void {
                                $type = PromotionType::tryFrom((string) $state);
                                if ($type?->isShipping() === true) {
                                    $set('combine_with_product_discounts', true);
                                    $set('combine_with_order_discounts', true);
                                    $set('combine_with_shipping_discounts', false);
                                    $set('exclude_sale_items', false);
                                    $set('is_flash_sale', false);
                                } else {
                                    $set('combine_with_product_discounts', false);
                                    $set('combine_with_order_discounts', false);
                                    $set('combine_with_shipping_discounts', true);
                                    if ($type === PromotionType::FixedOrder) {
                                        $set('is_flash_sale', false);
                                    }
                                }
                            })
                            ->required()
                            ->columnSpanFull(),

                        TextInput::make('discount_value')
                            ->label(static function (Get $get): string {
                                $type = PromotionType::tryFrom((string) $get('type'));

                                return match (true) {
                                    $type?->isPercentage() === true => 'Persentase Diskon (%)',
                                    $type?->isShipping() === true => 'Maksimal Potongan Ongkir (Rp — 0 = Gratis Penuh)',
                                    $type === PromotionType::SpecificProductsFixedPrice => 'Harga Jadi / Harga Spesial per Item (Rp)',
                                    default => 'Nominal Potongan (Rp)',
                                };
                            })
                            ->prefix(static fn (Get $get): ?string => PromotionType::tryFrom((string) $get('type'))?->isPercentage() ? null : 'Rp')
                            ->suffix(static fn (Get $get): ?string => PromotionType::tryFrom((string) $get('type'))?->isPercentage() ? '%' : null)
                            ->helperText(static function (Get $get): ?string {
                                $type = PromotionType::tryFrom((string) $get('type'));

                                return match (true) {
                                    $type?->isShipping() === true => 'Isi 0 untuk Gratis Ongkir 100%, atau isi nominal (misal 20000) untuk potongan ongkir maksimal Rp 20.000.',
                                    $type === PromotionType::SpecificProductsFixedPrice => 'Masukkan harga jual akhir per item (misal 450000 agar produk seharga 699rb/749rb/649rb otomatis menjadi Rp 450.000). Produk yang harganya sudah lebih murah dari nilai ini tidak akan terpengaruh.',
                                    default => null,
                                };
                            })
                            ->numeric()
                            ->minValue(static fn (Get $get): int => PromotionType::tryFrom((string) $get('type')) === PromotionType::SpecificProductsFixedPrice ? 1 : 0)
                            ->maxValue(static fn (Get $get): ?int => PromotionType::tryFrom((string) $get('type'))?->isPercentage() ? 100 : null)
                            ->required(),

                        TextInput::make('max_discount_amount')
                            ->label('Maksimal Potongan (Rp — Opsional)')
                            ->prefix('Rp')
                            ->helperText('Melindungi margin untuk diskon persentase, misal Diskon 20% maks. Rp 100.000.')
                            ->numeric()
                            ->minValue(0)
                            ->visible(static fn (Get $get): bool => PromotionType::tryFrom((string) $get('type'))?->isPercentage() === true),

                        TextInput::make('min_order_amount')
                            ->label('Minimum Belanja (Rp)')
                            ->prefix('Rp')
                            ->numeric()
                            ->minValue(0)
                            ->default(0),

                        Select::make('target_product_ids')
                            ->label('Target Produk Tertentu')
                            ->helperText('Pilih satu atau lebih produk yang mendapatkan diskon.')
                            ->multiple()
                            ->searchable()
                            ->options(static fn (): array => Product::query()
                                ->orderBy('slug')
                                ->get()
                                ->mapWithKeys(static fn (Product $p): array => [
                                    $p->id => (string) ($p->getTranslation('name', 'en') ?: $p->getTranslation('name', 'id') ?: $p->slug),
                                ])
                                ->all())
                            ->visible(static fn (Get $get): bool => PromotionType::tryFrom((string) $get('type'))?->targetsProducts() === true)
                            ->columnSpanFull(),

                        Select::make('target_collection_ids')
                            ->label('Target Koleksi Tertentu (Opsional)')
                            ->helperText('Semua produk di dalam koleksi terpilih juga akan memenuhi syarat promo ini.')
                            ->multiple()
                            ->searchable()
                            ->options(static fn (): array => Collection::query()
                                ->orderBy('sort_order')
                                ->get()
                                ->mapWithKeys(static fn (Collection $c): array => [
                                    $c->id => (string) ($c->getTranslation('name', 'en') ?: $c->getTranslation('name', 'id') ?: $c->slug),
                                ])
                                ->all())
                            ->visible(static fn (Get $get): bool => PromotionType::tryFrom((string) $get('type'))?->targetsProducts() === true)
                            ->columnSpanFull(),

                        Select::make('target_variant_ids')
                            ->label('Target Varian Spesifik (Opsional)')
                            ->helperText('Pilih varian/SKU tertentu jika diskon hanya berlaku untuk warna atau ukuran tertentu.')
                            ->multiple()
                            ->searchable()
                            ->getSearchResultsUsing(static function (string $search): array {
                                $term = trim($search);

                                return ProductVariant::query()
                                    ->with('product')
                                    ->when($term !== '', static function ($query) use ($term): void {
                                        $like = "%{$term}%";
                                        $query->where('sku', 'like', $like)
                                            ->orWhere('name', 'like', $like)
                                            ->orWhereHas('product', static fn ($pq) => $pq->where('name', 'like', $like)->orWhere('slug', 'like', $like));
                                    })
                                    ->orderBy('sku')
                                    ->limit(50)
                                    ->get()
                                    ->mapWithKeys(static function (ProductVariant $variant): array {
                                        $productName = $variant->product !== null
                                            ? (string) ($variant->product->getTranslation('name', 'id') ?: $variant->product->getTranslation('name', 'en') ?: $variant->product->slug)
                                            : 'Produk';
                                        $variantName = (string) ($variant->getTranslation('name', 'id') ?: $variant->getTranslation('name', 'en') ?: $variant->sku);

                                        return [$variant->id => "{$productName} — {$variantName} ({$variant->sku})"];
                                    })
                                    ->all();
                            })
                            ->getOptionLabelsUsing(static function (array $values): array {
                                $ids = array_values(array_filter(array_map('intval', $values)));
                                if ($ids === []) {
                                    return [];
                                }

                                return ProductVariant::query()
                                    ->with('product')
                                    ->whereIn('id', $ids)
                                    ->get()
                                    ->mapWithKeys(static function (ProductVariant $variant): array {
                                        $productName = $variant->product !== null
                                            ? (string) ($variant->product->getTranslation('name', 'id') ?: $variant->product->getTranslation('name', 'en') ?: $variant->product->slug)
                                            : 'Produk';
                                        $variantName = (string) ($variant->getTranslation('name', 'id') ?: $variant->getTranslation('name', 'en') ?: $variant->sku);

                                        return [$variant->id => "{$productName} — {$variantName} ({$variant->sku})"];
                                    })
                                    ->all();
                            })
                            ->visible(static fn (Get $get): bool => PromotionType::tryFrom((string) $get('type'))?->targetsProducts() === true)
                            ->columnSpanFull(),
                    ]),

                Section::make('Aturan Kombinasi Promo (Controlled Stacking)')
                    ->description('Atur apakah promo ini boleh digabung dengan promo dari kategori lain. Kedua promo harus saling mengizinkan agar aktif bersamaan (menjaga margin tetap aman).')
                    ->columns(2)
                    ->schema([
                        Toggle::make('combine_with_product_discounts')
                            ->label('Bisa digabung dengan Promo Produk / Koleksi')
                            ->helperText('Jika ON, promo ini bisa aktif bersamaan dengan promo produk otomatis (perlu izin balik di promo produk).')
                            ->default(false)
                            ->visible(static fn (Get $get): bool => PromotionType::tryFrom((string) $get('type'))?->bucket() !== 'product'),
                        Toggle::make('combine_with_order_discounts')
                            ->label('Bisa digabung dengan Promo Order (Kupon / Auto Order)')
                            ->helperText('Jika ON, promo ini bisa digabung dengan kupon / promo pesanan (perlu izin balik di promo order).')
                            ->default(false)
                            ->visible(static fn (Get $get): bool => PromotionType::tryFrom((string) $get('type'))?->bucket() !== 'order'),
                        Toggle::make('combine_with_shipping_discounts')
                            ->label('Bisa digabung dengan Promo / Gratis Ongkir')
                            ->helperText('Disarankan ON agar pelanggan tetap mendapat potongan ongkir saat promo ini aktif.')
                            ->default(true)
                            ->visible(static fn (Get $get): bool => PromotionType::tryFrom((string) $get('type'))?->bucket() !== 'shipping'),
                        Toggle::make('exclude_sale_items')
                            ->label('Kecualikan Produk Harga Coret (Sale)')
                            ->helperText('Jika ON, promo ini tidak berlaku pada varian produk yang sudah memiliki Harga Coret (compare_at_price).')
                            ->default(false)
                            ->visible(static fn (Get $get): bool => PromotionType::tryFrom((string) $get('type'))?->isShipping() !== true),
                    ]),

                Section::make('Mode Flash Sale (Countdown & Etalase Khusus)')
                    ->description('Aktifkan untuk menampilkan promo ini di section Flash Sale Homepage, halaman /flash-sale, dan Live Countdown Timer pada kartu & halaman produk.')
                    ->columns(2)
                    ->visible(static function (Get $get): bool {
                        $type = PromotionType::tryFrom((string) $get('type'));

                        return blank($get('code'))
                            && in_array($type, [
                                PromotionType::SpecificProductsPercentage,
                                PromotionType::SpecificProductsFixedItem,
                                PromotionType::SpecificProductsFixedPrice,
                                PromotionType::PercentageOrder,
                            ], true);
                    })
                    ->schema([
                        Toggle::make('is_flash_sale')
                            ->label('Tampilkan sebagai Flash Sale')
                            ->helperText('Wajib mengisi tanggal Berakhir (WIB) di bawah agar countdown timer aktif.')
                            ->live()
                            ->default(false),
                        TextInput::make('flash_sale_badge')
                            ->label('Label Badge Flash Sale (Opsional)')
                            ->placeholder('Contoh: Flash Sale, Payday Flash, Ramadhan Flash')
                            ->maxLength(64)
                            ->visible(static fn (Get $get): bool => (bool) $get('is_flash_sale')),
                    ]),

                Section::make('Kuota Pemakaian & Periode Aktif')
                    ->columns(2)
                    ->schema([
                        TextInput::make('usage_limit')
                            ->label('Batas Total Pemakaian (Opsional)')
                            ->helperText('Kosongkan jika tidak dibatasi total kuotanya. Pada Flash Sale, ini juga menampilkan progress bar sisa kuota.')
                            ->numeric()
                            ->minValue(1),
                        TextInput::make('per_customer_limit')
                            ->label('Batas per Pelanggan (Opsional)')
                            ->helperText('Misal isi 1 untuk kupon 1× pakai per email/akun pelanggan.')
                            ->numeric()
                            ->minValue(1),
                        DateTimePicker::make('starts_at')
                            ->label('Mulai Berlaku (WIB)'),
                        DateTimePicker::make('ends_at')
                            ->label('Berakhir (WIB)')
                            ->required(static fn (Get $get): bool => (bool) $get('is_flash_sale'))
                            ->after('starts_at')
                            ->validationMessages([
                                'required' => 'Tanggal berakhir wajib diisi untuk promo Flash Sale.',
                                'after' => 'Tanggal berakhir harus lebih lambat dari tanggal mulai.',
                            ]),
                        Toggle::make('is_active')
                            ->label('Promo Aktif')
                            ->default(true)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}

<?php

namespace App\Filament\Resources\PopupBanners\Schemas;

use App\Filament\Forms\Components\MediaSource;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PopupBannerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Konten Pop-up Banner')
                    ->columns(2)
                    ->schema([
                        TextInput::make('title')
                            ->label('Judul')
                            ->placeholder('Contoh: Spesial Ramadhan — Diskon 20%')
                            ->required()
                            ->maxLength(150),
                        TextInput::make('cta_text')
                            ->label('Teks Tombol CTA (Opsional)')
                            ->placeholder('Contoh: Lihat Promo, Klaim Voucher')
                            ->maxLength(80),
                        ...MediaSource::make('image_url', 'image_asset_id', 'Gambar Pop-up Banner', 'banners/popup'),
                        Textarea::make('description')
                            ->label('Deskripsi Singkat (Opsional)')
                            ->rows(3)
                            ->columnSpanFull(),
                        TextInput::make('link_url')
                            ->label('Link Tujuan (Opsional)')
                            ->placeholder('Contoh: /flash-sale, /collections/ramadhan, atau https://...'),
                        TextInput::make('coupon_code')
                            ->label('Kode Kupon Siap Salin (Opsional)')
                            ->placeholder('Contoh: WELCOME10')
                            ->helperText('Jika diisi, pengunjung bisa menyalin kode kupon langsung dari pop-up.')
                            ->maxLength(64)
                            ->dehydrateStateUsing(static fn (?string $state): ?string => filled($state) ? strtoupper(trim($state)) : null),
                    ]),

                Section::make('Pengaturan Tampil, Frekuensi & Jadwal')
                    ->description('Pop-up otomatis disembunyikan di halaman Keranjang, Checkout, dan Akun agar tidak mengganggu proses pembayaran.')
                    ->columns(2)
                    ->schema([
                        Select::make('frequency')
                            ->label('Frekuensi Tampil (per ID Banner)')
                            ->options([
                                'once_per_session' => 'Sekali per Sesi (Direkomendasikan)',
                                'once_per_day' => 'Sekali per Hari (24 Jam)',
                                'once_ever' => 'Sekali Saja per Pengunjung',
                                'always' => 'Selalu Tampil (Khusus Testing)',
                            ])
                            ->helperText('Status tutup disimpan per ID banner; saat membuat promo baru pengunjung tetap melihatnya.')
                            ->default('once_per_session')
                            ->required(),
                        TextInput::make('delay')
                            ->label('Delay Muncul (Detik)')
                            ->helperText('Disarankan 3–5 detik untuk menjaga Core Web Vitals & SEO mobile (Google Intrusive Interstitial Policy).')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(60)
                            ->default(4)
                            ->required(),
                        Select::make('show_on_pages')
                            ->label('Target Halaman')
                            ->options([
                                'all_storefront' => 'Semua Halaman Storefront (Kecuali Keranjang & Checkout)',
                                'home_only' => 'Khusus Halaman Beranda',
                            ])
                            ->default('all_storefront')
                            ->required(),
                        TextInput::make('sort_order')
                            ->label('Urutan Prioritas')
                            ->helperText('Angka lebih kecil diprioritaskan jika ada lebih dari 1 pop-up aktif.')
                            ->numeric()
                            ->default(0),
                        DateTimePicker::make('start_date')
                            ->label('Mulai Tampil (WIB)'),
                        DateTimePicker::make('end_date')
                            ->label('Berakhir (WIB)')
                            ->after('start_date')
                            ->validationMessages([
                                'after' => 'Tanggal berakhir harus lebih lambat dari tanggal mulai.',
                            ]),
                        Toggle::make('is_active')
                            ->label('Pop-up Aktif')
                            ->default(true)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}

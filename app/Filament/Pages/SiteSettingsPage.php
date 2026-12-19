<?php

namespace App\Filament\Pages;

use App\Enums\PermissionName;
use App\Filament\Forms\Components\MediaSource;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\TaxService;
use App\Support\MediaHelper;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;
use Spatie\Activitylog\Models\Activity;
use UnitEnum;

/**
 * @property-read Schema $form
 */
class SiteSettingsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?string $navigationLabel = 'Pengaturan Toko';

    protected static ?string $title = 'Pengaturan Toko';

    protected static ?string $slug = 'site-settings';

    protected static ?int $navigationSort = 1;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && ($user->hasPermission(PermissionName::SettingsView) || $user->hasPermission(PermissionName::SettingsUpdate));
    }

    public static function canUpdateSettings(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->hasPermission(PermissionName::SettingsUpdate);
    }

    public function mount(): void
    {
        $this->form->fill($this->formState(SiteSetting::current()));
    }

    /**
     * The CAPI access token is a secret: it must never be hydrated into the
     * Livewire payload that is sent back to the browser.
     *
     * @return array<string, mixed>
     */
    private function formState(SiteSetting $setting): array
    {
        return Arr::except($setting->attributesToArray(), ['meta_capi_token']);
    }

    public function getSubheading(): ?string
    {
        $lastLog = Activity::query()
            ->where('log_name', 'site_settings')
            ->with('causer')
            ->latest('id')
            ->first();

        if ($lastLog === null || $lastLog->created_at === null) {
            return 'Kelola identitas brand, rekening transfer, kontak CS, status maintenance, dan SEO toko.';
        }

        $causerName = $lastLog->causer !== null && isset($lastLog->causer->name)
            ? (string) $lastLog->causer->name
            : 'Sistem';
        $time = $lastLog->created_at->timezone('Asia/Jakarta')->format('d M Y H:i').' WIB';

        return "Terakhir diperbarui {$time} oleh {$causerName}. Semua perubahan sensitif tercatat otomatis.";
    }

    public function form(Schema $schema): Schema
    {
        $disk = MediaHelper::catalogDisk();

        return $schema
            ->statePath('data')
            ->model(SiteSetting::current())
            ->components([
                Tabs::make('StoreSettingsTabs')
                    ->columnSpanFull()
                    ->persistTabInQueryString()
                    ->tabs([
                        Tab::make('Umum & Branding')
                            ->icon('heroicon-o-building-storefront')
                            ->schema([
                                Section::make('Identitas Toko')
                                    ->description('Nama toko, tagline, serta logo header (versi putih & berwarna), logo footer & favicon yang tampil di storefront dan tab browser.')
                                    ->columns(2)
                                    ->schema([
                                        TextInput::make('store_name')
                                            ->label('Nama Toko')
                                            ->placeholder('Karima Syari')
                                            ->required()
                                            ->maxLength(120)
                                            ->columnSpanFull(),
                                        TextInput::make('store_tagline_id')
                                            ->label('Tagline Toko (Bahasa Indonesia)')
                                            ->placeholder('Busana syari elegan yang dirancang untuk kenyamanan sehari-hari.')
                                            ->maxLength(255),
                                        TextInput::make('store_tagline_en')
                                            ->label('Store Tagline (English)')
                                            ->placeholder('Refined syari essentials crafted with grace and comfort.')
                                            ->maxLength(255),
                                        Group::make([
                                            ...MediaSource::make(
                                                pathField: 'logo_path',
                                                assetField: 'logo_asset_id',
                                                label: 'Logo Header — Versi Berwarna',
                                                directory: 'branding',
                                                uploadLabel: 'Unggah Logo Baru',
                                                relation: 'logoAsset',
                                                acceptedFileTypes: MediaSource::BRANDING_MIME_TYPES,
                                                maxSize: 2048,
                                                imageEditor: false,
                                                fileHelperText: 'Tampil saat header sudah solid setelah digulir, serta di menu mobile. Kosongkan untuk memakai logo default.',
                                            ),
                                        ]),
                                        Group::make([
                                            ...MediaSource::make(
                                                pathField: 'logo_white_path',
                                                assetField: 'logo_white_asset_id',
                                                label: 'Logo Header — Versi Putih',
                                                directory: 'branding',
                                                uploadLabel: 'Unggah Logo Baru',
                                                relation: 'logoWhiteAsset',
                                                acceptedFileTypes: MediaSource::BRANDING_MIME_TYPES,
                                                maxSize: 2048,
                                                imageEditor: false,
                                                fileHelperText: 'Tampil saat header transparan di atas hero beranda sebelum digulir. Kosongkan untuk memakai logo header berwarna.',
                                            ),
                                        ]),
                                        Group::make([
                                            ...MediaSource::make(
                                                pathField: 'footer_logo_path',
                                                assetField: 'footer_logo_asset_id',
                                                label: 'Logo Footer',
                                                directory: 'branding',
                                                uploadLabel: 'Unggah Logo Baru',
                                                relation: 'footerLogoAsset',
                                                acceptedFileTypes: MediaSource::BRANDING_MIME_TYPES,
                                                maxSize: 2048,
                                                imageEditor: false,
                                                fileHelperText: 'Gunakan versi terang/putih jika footer berwarna gelap. Kosongkan untuk memakai logo header berwarna.',
                                            ),
                                        ])->columnSpanFull(),
                                        Group::make([
                                            ...MediaSource::make(
                                                pathField: 'favicon_path',
                                                assetField: 'favicon_asset_id',
                                                label: 'Favicon',
                                                directory: 'branding',
                                                uploadLabel: 'Unggah Favicon Baru',
                                                relation: 'faviconAsset',
                                                acceptedFileTypes: MediaSource::BRANDING_MIME_TYPES,
                                                maxSize: 1024,
                                                imageEditor: false,
                                                fileHelperText: 'Rekomendasi PNG persegi 64×64 atau 128×128 px.',
                                            ),
                                        ]),
                                    ]),

                                Section::make('Announcement Bar (Banner Atas Header)')
                                    ->description('Teks pengumuman promo/informasi singkat di bagian paling atas storefront.')
                                    ->columns(2)
                                    ->schema([
                                        Toggle::make('announcement_enabled')
                                            ->label('Tampilkan Announcement Bar di Storefront')
                                            ->default(true)
                                            ->live()
                                            ->columnSpanFull(),
                                        TextInput::make('announcement_text_id')
                                            ->label('Teks Announcement (Indonesia)')
                                            ->placeholder('Koleksi Syari Elegan — Pengiriman Seluruh Indonesia')
                                            ->maxLength(180)
                                            ->visible(fn (Get $get): bool => (bool) $get('announcement_enabled')),
                                        TextInput::make('announcement_text_en')
                                            ->label('Announcement Text (English)')
                                            ->placeholder('Timeless Modest Wear — Free Consultation via WhatsApp')
                                            ->maxLength(180)
                                            ->visible(fn (Get $get): bool => (bool) $get('announcement_enabled')),
                                        TextInput::make('announcement_url')
                                            ->label('Tautan Klik (Opsional)')
                                            ->placeholder('/id/collections/all atau https://...')
                                            ->helperText('Jika diisi, teks announcement bar bisa diklik pelanggan.')
                                            ->maxLength(255)
                                            ->visible(fn (Get $get): bool => (bool) $get('announcement_enabled'))
                                            ->columnSpanFull(),
                                    ]),
                            ]),

                        Tab::make('Pembayaran (Bank Transfer)')
                            ->icon('heroicon-o-banknotes')
                            ->schema([
                                Section::make('Rekening Tujuan Transfer')
                                    ->description('Informasi ini ditampilkan di halaman Checkout, Konfirmasi Pesanan, dan Email Instruksi Pembayaran.')
                                    ->columns(2)
                                    ->schema([
                                        TextInput::make('bank_name')
                                            ->label('Nama Bank')
                                            ->placeholder('Bank Syariah Indonesia (BSI)')
                                            ->required()
                                            ->live(onBlur: true),
                                        TextInput::make('bank_account_number')
                                            ->label('Nomor Rekening')
                                            ->placeholder('7106130177')
                                            ->required()
                                            ->live(onBlur: true),
                                        TextInput::make('bank_account_holder')
                                            ->label('Atas Nama Rekening')
                                            ->placeholder('Karina Purbasari')
                                            ->required()
                                            ->live(onBlur: true),
                                        TextInput::make('payment_expiry_hours')
                                            ->label('Batas Waktu Pembayaran')
                                            ->suffix('jam')
                                            ->numeric()
                                            ->minValue(1)
                                            ->maxValue(168)
                                            ->default(24)
                                            ->required()
                                            ->helperText('Setiap pesanan menyimpan snapshot jatuh tempo sendiri saat checkout, sehingga perubahan nilai ini hanya berlaku untuk pesanan baru (default: 24 jam).')
                                            ->live(onBlur: true),
                                        TextInput::make('payment_reminder_hours_before')
                                            ->label('Waktu Pengingat Pembayaran')
                                            ->suffix('jam sebelum jatuh tempo')
                                            ->numeric()
                                            ->minValue(1)
                                            ->maxValue(48)
                                            ->default(3)
                                            ->required()
                                            ->helperText('Email pengingat otomatis dikirim sekali saat sisa batas waktu pembayaran mencapai nilai ini (default: 3 jam).')
                                            ->columnSpanFull(),
                                        Textarea::make('payment_instructions_id')
                                            ->label('Catatan / Instruksi Transfer Tambahan (Indonesia)')
                                            ->placeholder('Contoh: Mohon transfer sesuai nominal hingga digit terakhir dan unggah bukti transfer pada halaman konfirmasi.')
                                            ->rows(3),
                                        Textarea::make('payment_instructions_en')
                                            ->label('Additional Transfer Instructions (English)')
                                            ->placeholder('e.g. Please transfer the exact total amount and upload your receipt on the confirmation page.')
                                            ->rows(3),
                                        Html::make(static function (Get $get): HtmlString {
                                            $bank = e((string) ($get('bank_name') ?: 'Bank Syariah Indonesia (BSI)'));
                                            $number = e((string) ($get('bank_account_number') ?: '-'));
                                            $holder = e((string) ($get('bank_account_holder') ?: '-'));
                                            $hours = max(1, (int) ($get('payment_expiry_hours') ?: 24));

                                            return new HtmlString(
                                                '<div style="padding:14px 18px;border-radius:10px;border:1px solid rgba(120,113,108,0.22);background:rgba(245,240,235,0.45);text-align:center;">'
                                                .'<div style="font-size:11px;text-transform:uppercase;letter-spacing:0.08em;opacity:0.7;">Preview Kartu Rekening di Checkout &amp; Email</div>'
                                                ."<div style=\"margin-top:6px;font-size:14px;font-weight:600;\">{$bank}</div>"
                                                ."<div style=\"margin-top:2px;font-family:monospace;font-size:20px;font-weight:700;letter-spacing:0.04em;\">{$number}</div>"
                                                ."<div style=\"margin-top:2px;font-size:13px;\">a.n. {$holder}</div>"
                                                ."<div style=\"margin-top:6px;font-size:12px;opacity:0.75;\">Batas waktu pembayaran: {$hours} jam setelah pesanan dibuat</div>"
                                                .'</div>'
                                            );
                                        })->columnSpanFull(),
                                    ]),
                            ]),

                        Tab::make('Pajak (PPN)')
                            ->icon('heroicon-o-receipt-percent')
                            ->schema([
                                Section::make('Konfigurasi Pajak Penjualan (PPN / VAT)')
                                    ->description('Aktifkan jika toko berstatus PKP dan wajib memungut PPN. Nonaktifkan jika berstatus Non-PKP / UMKM. Setiap pesanan menyimpan snapshot pajak tersendiri sehingga perubahan tarif tidak mengubah transaksi lama.')
                                    ->columns(2)
                                    ->schema([
                                        Toggle::make('tax_enabled')
                                            ->label('Aktifkan Perhitungan Pajak (PPN)')
                                            ->helperText('Jika dimatikan, tidak ada pajak yang dihitung atau ditampilkan pada keranjang, checkout, maupun invoice.')
                                            ->default(false)
                                            ->live()
                                            ->columnSpanFull(),
                                        TextInput::make('tax_name')
                                            ->label('Label / Nama Pajak')
                                            ->placeholder('PPN')
                                            ->default('PPN')
                                            ->maxLength(60)
                                            ->required(fn (Get $get): bool => (bool) $get('tax_enabled'))
                                            ->visible(fn (Get $get): bool => (bool) $get('tax_enabled'))
                                            ->live(onBlur: true),
                                        TextInput::make('tax_rate')
                                            ->label('Tarif Pajak')
                                            ->suffix('%')
                                            ->numeric()
                                            ->minValue(0)
                                            ->maxValue(100)
                                            ->step(0.01)
                                            ->default(11)
                                            ->required(fn (Get $get): bool => (bool) $get('tax_enabled'))
                                            ->helperText('Contoh: 11 untuk PPN 11%. Dihitung dari subtotal bersih setelah diskon promo.')
                                            ->visible(fn (Get $get): bool => (bool) $get('tax_enabled'))
                                            ->live(onBlur: true),
                                        Toggle::make('tax_inclusive')
                                            ->label('Harga Katalog Sudah Termasuk Pajak (Tax-Inclusive)')
                                            ->helperText('Direkomendasikan untuk retail B2C Indonesia: total bayar tidak bertambah saat checkout, namun DPP & PPN tetap dirinci transparan. Matikan untuk mode Tax-Exclusive (PPN ditambahkan di checkout).')
                                            ->default(true)
                                            ->visible(fn (Get $get): bool => (bool) $get('tax_enabled'))
                                            ->live()
                                            ->columnSpanFull(),
                                        Toggle::make('tax_on_shipping')
                                            ->label('Kenakan Pajak pada Ongkos Kirim')
                                            ->helperText('Disarankan NONAKTIF jika ongkir menggunakan ekspedisi pihak ketiga (RajaOngkir) sebagai penggantian biaya kirim.')
                                            ->default(false)
                                            ->visible(fn (Get $get): bool => (bool) $get('tax_enabled'))
                                            ->live()
                                            ->columnSpanFull(),
                                        TextInput::make('tax_id_number')
                                            ->label('NPWP / Tax ID Perusahaan (Opsional)')
                                            ->placeholder('00.000.000.0-000.000')
                                            ->maxLength(64)
                                            ->helperText('Ditampilkan di ringkasan pesanan & email jika diisi saat pajak aktif.')
                                            ->visible(fn (Get $get): bool => (bool) $get('tax_enabled'))
                                            ->columnSpanFull(),
                                        Html::make(static function (Get $get): HtmlString {
                                            $enabled = (bool) $get('tax_enabled');
                                            if (! $enabled) {
                                                return new HtmlString(
                                                    '<div style="padding:14px 18px;border-radius:10px;border:1px solid rgba(120,113,108,0.22);background:rgba(245,240,235,0.35);font-size:13px;">'
                                                    .'<strong>Status: Pajak Nonaktif (Mode Non-PKP / UMKM)</strong><br>'
                                                    .'<span style="opacity:0.75;">Checkout menghitung Total = Subtotal − Diskon + Ongkir tanpa komponen PPN.</span>'
                                                    .'</div>'
                                                );
                                            }

                                            $previewSetting = new SiteSetting([
                                                'tax_enabled' => true,
                                                'tax_name' => (string) ($get('tax_name') ?: 'PPN'),
                                                'tax_rate' => is_numeric($get('tax_rate')) ? (float) $get('tax_rate') : 11.0,
                                                'tax_inclusive' => (bool) $get('tax_inclusive'),
                                                'tax_on_shipping' => (bool) $get('tax_on_shipping'),
                                            ]);

                                            $sim = app(TaxService::class)->calculate(
                                                subtotal: 300000,
                                                productDiscount: 0,
                                                orderDiscount: 30000,
                                                shippingTotal: 20000,
                                                shippingDiscount: 0,
                                                settings: $previewSetting,
                                            );

                                            $label = e($sim['name']);
                                            $rateStr = e(TaxService::formatRate($sim['rate']));
                                            $modeText = $sim['inclusive'] ? 'Tax-Inclusive (harga sudah termasuk pajak)' : 'Tax-Exclusive (pajak ditambahkan saat checkout)';
                                            $dpp = 'Rp '.number_format($sim['taxable_amount'], 0, ',', '.');
                                            $tax = 'Rp '.number_format($sim['tax_total'], 0, ',', '.');
                                            $grand = 'Rp '.number_format($sim['grand_total'], 0, ',', '.');

                                            return new HtmlString(
                                                '<div style="padding:14px 18px;border-radius:10px;border:1px solid rgba(120,113,108,0.22);background:rgba(245,240,235,0.45);font-size:13px;line-height:1.6;">'
                                                .'<div style="font-size:11px;text-transform:uppercase;letter-spacing:0.08em;opacity:0.7;">Simulasi Perhitungan (Subtotal Rp 300.000 − Diskon Rp 30.000 + Ongkir Rp 20.000)</div>'
                                                ."<div style=\"margin-top:6px;\">Mode: <strong>{$modeText}</strong></div>"
                                                ."<div>DPP (Dasar Pengenaan Pajak): <strong>{$dpp}</strong> &bull; {$label} ({$rateStr}%): <strong>{$tax}</strong></div>"
                                                ."<div>Total Dibayar Pelanggan: <strong style=\"font-size:15px;\">{$grand}</strong></div>"
                                                .'</div>'
                                            );
                                        })->columnSpanFull(),
                                    ]),
                            ]),

                        Tab::make('Kontak & Sosial Media')
                            ->icon('heroicon-o-chat-bubble-left-right')
                            ->schema([
                                Section::make('Kontak Admin & Layanan Pelanggan (CS)')
                                    ->columns(2)
                                    ->schema([
                                        TextInput::make('admin_email')
                                            ->label('Email Notifikasi Admin')
                                            ->helperText('Menerima notifikasi bukti transfer baru & pesan dari halaman Kontak.')
                                            ->email()
                                            ->required(),
                                        TextInput::make('admin_whatsapp')
                                            ->label('WhatsApp Notifikasi Admin')
                                            ->tel()
                                            ->maxLength(32)
                                            ->placeholder('6281234567890')
                                            ->helperText('Nomor tujuan notifikasi WhatsApp. Format otomatis dinormalisasi ke 628... (contoh: 0812... menjadi 62812...).')
                                            ->live(onBlur: true),
                                        Toggle::make('whatsapp_notifications_enabled')
                                            ->label('Aktifkan Notifikasi WhatsApp Admin')
                                            ->helperText('Kirim pesan WhatsApp otomatis ke admin setiap pelanggan mengunggah bukti transfer, berisi detail pesanan dan instruksi verifikasi.')
                                            ->default(false),
                                        TextInput::make('contact_whatsapp')
                                            ->label('Nomor WhatsApp CS')
                                            ->placeholder('081234567890 atau 6281234567890')
                                            ->helperText('Otomatis dinormalisasi ke format internasional 628... untuk tautan wa.me.')
                                            ->live(onBlur: true),
                                        TextInput::make('cs_hours')
                                            ->label('Jam Operasional CS')
                                            ->placeholder('Senin – Sabtu, 09.00 – 17.00 WIB')
                                            ->maxLength(120),
                                        Html::make(static function (Get $get): HtmlString {
                                            $normalized = SiteSetting::normalizeWhatsappNumber(
                                                is_string($get('contact_whatsapp')) ? $get('contact_whatsapp') : null,
                                            );

                                            if ($normalized === null) {
                                                return new HtmlString('<div style="padding-top:26px;font-size:12px;opacity:0.65;">Isi nomor WhatsApp untuk menampilkan tombol chat CS di footer &amp; halaman kontak.</div>');
                                            }

                                            $safeUrl = e("https://wa.me/{$normalized}");

                                            return new HtmlString(
                                                "<div style=\"padding-top:24px;font-size:12px;\">Link WhatsApp aktif: <a href=\"{$safeUrl}\" target=\"_blank\" rel=\"noopener\" style=\"font-family:monospace;text-decoration:underline;font-weight:600;\">{$safeUrl}</a></div>"
                                            );
                                        }),
                                        Textarea::make('store_address')
                                            ->label('Alamat Toko / Studio (Opsional)')
                                            ->placeholder('Jl. Kemang Raya No. ..., Jakarta Selatan')
                                            ->rows(2)
                                            ->columnSpanFull(),
                                    ]),

                                Section::make('Media Sosial & Marketplace')
                                    ->description('Tautan yang diisi akan otomatis tampil di footer dan halaman Kontak.')
                                    ->columns(2)
                                    ->schema([
                                        TextInput::make('instagram_url')
                                            ->label('Instagram URL')
                                            ->placeholder('https://instagram.com/karimasyari')
                                            ->url(),
                                        TextInput::make('tiktok_url')
                                            ->label('TikTok URL')
                                            ->placeholder('https://tiktok.com/@karimasyari')
                                            ->url(),
                                        TextInput::make('shopee_url')
                                            ->label('Shopee Store URL')
                                            ->placeholder('https://shopee.co.id/karimasyari')
                                            ->url(),
                                        TextInput::make('tokopedia_url')
                                            ->label('Tokopedia Store URL')
                                            ->placeholder('https://tokopedia.com/karimasyari')
                                            ->url(),
                                    ]),
                            ]),

                        Tab::make('Status & Maintenance')
                            ->icon('heroicon-o-wrench-screwdriver')
                            ->schema([
                                Section::make('Mode Under Construction / Maintenance')
                                    ->description('Saat aktif, pengunjung publik akan diarahkan ke halaman Segera Hadir. Admin yang sedang login tetap dapat membuka storefront untuk preview.')
                                    ->columns(2)
                                    ->schema([
                                        Toggle::make('under_construction')
                                            ->label('Aktifkan Mode Under Construction')
                                            ->helperText('Matikan saat toko siap dibuka untuk publik.')
                                            ->live()
                                            ->columnSpanFull(),
                                        DateTimePicker::make('countdown_date')
                                            ->label('Tanggal & Jam Countdown Peluncuran (Opsional)')
                                            ->visible(fn (Get $get): bool => (bool) $get('under_construction')),
                                        TextInput::make('maintenance_title')
                                            ->label('Judul Halaman Maintenance')
                                            ->placeholder('Segera Hadir')
                                            ->maxLength(120)
                                            ->visible(fn (Get $get): bool => (bool) $get('under_construction')),
                                        Textarea::make('maintenance_message')
                                            ->label('Pesan untuk Pengunjung (Bahasa Indonesia)')
                                            ->placeholder('Kami sedang menyiapkan koleksi dan pengalaman belanja terbaru untuk Anda.')
                                            ->rows(3)
                                            ->visible(fn (Get $get): bool => (bool) $get('under_construction'))
                                            ->columnSpanFull(),
                                        TextInput::make('maintenance_title_en')
                                            ->label('Judul Halaman Maintenance (English)')
                                            ->placeholder('Coming Soon')
                                            ->maxLength(120)
                                            ->visible(fn (Get $get): bool => (bool) $get('under_construction')),
                                        Textarea::make('maintenance_message_en')
                                            ->label('Pesan untuk Pengunjung (English)')
                                            ->placeholder('We are preparing our latest collection and a brand new shopping experience for you.')
                                            ->rows(3)
                                            ->visible(fn (Get $get): bool => (bool) $get('under_construction'))
                                            ->columnSpanFull(),
                                    ]),
                            ]),

                        Tab::make('SEO & Tracking')
                            ->icon('heroicon-o-chart-bar')
                            ->schema([
                                Section::make('Default Meta SEO & Social Share')
                                    ->description('Digunakan sebagai metadata default di Google & preview tautan WhatsApp / Instagram.')
                                    ->columns(2)
                                    ->schema([
                                        TextInput::make('seo_meta_title')
                                            ->label('Default Meta Title')
                                            ->placeholder('Karima Syari — Modest & Syari Fashion')
                                            ->maxLength(160)
                                            ->columnSpanFull(),
                                        Textarea::make('seo_meta_description')
                                            ->label('Default Meta Description')
                                            ->placeholder('Koleksi gamis, abaya, khimar, dan sarimbit syari elegan dari Karima Syari.')
                                            ->rows(3)
                                            ->maxLength(300)
                                            ->columnSpanFull(),
                                        FileUpload::make('seo_og_image_path')
                                            ->label('Default Open Graph (OG) Image')
                                            ->helperText('Rekomendasi ukuran 1200×630 px untuk preview share WhatsApp / Facebook.')
                                            ->image()
                                            ->disk($disk)
                                            ->directory('seo')
                                            ->visibility('public')
                                            ->maxSize(3072)
                                            ->columnSpanFull(),
                                        ...MediaSource::make('seo_og_image_path', 'image_asset_id', 'OG Image (Media Library)', 'seo'),
                                    ]),

                                Section::make('Analytics & Ads Pixel (Opsional)')
                                    ->description('Script tracking hanya dimuat pada halaman storefront publik (tidak dimuat di panel admin).')
                                    ->columns(2)
                                    ->schema([
                                        TextInput::make('google_analytics_id')
                                            ->label('Google Analytics 4 (Measurement ID)')
                                            ->placeholder('G-XXXXXXXXXX')
                                            ->regex('/^G-[A-Z0-9]+$/i')
                                            ->validationMessages([
                                                'regex' => 'Format harus seperti G-XXXXXXXXXX.',
                                            ]),
                                        TextInput::make('meta_pixel_id')
                                            ->label('Meta (Facebook / Instagram) Pixel ID')
                                            ->placeholder('123456789012345')
                                            ->regex('/^\d{5,20}$/')
                                            ->validationMessages([
                                                'regex' => 'Meta Pixel ID harus berupa angka (5–20 digit).',
                                            ]),
                                    ]),

                                Section::make('Meta Conversions API (Server-Side)')
                                    ->description('Mengirim event Purchase dari server saat admin memverifikasi pembayaran lunas. Order code tidak pernah dikirim ke Meta. Membutuhkan Meta Pixel ID di atas.')
                                    ->columns(2)
                                    ->schema([
                                        TextInput::make('meta_capi_token')
                                            ->label('Conversions API Access Token')
                                            ->password()
                                            ->revealable()
                                            ->autocomplete('off')
                                            ->maxLength(1000)
                                            ->placeholder(static fn (): string => SiteSetting::query()->whereNotNull('meta_capi_token')->exists() ? '•••••••• (tersimpan, isi untuk mengganti)' : 'EAAB...')
                                            ->dehydrated(static fn (?string $state): bool => filled($state))
                                            ->helperText('Dibuat di Events Manager → Settings → Conversions API. Disimpan terenkripsi.'),
                                        TextInput::make('meta_test_event_code')
                                            ->label('Test Event Code (Opsional)')
                                            ->placeholder('TEST12345')
                                            ->regex('/^[A-Za-z0-9]{1,64}$/')
                                            ->validationMessages([
                                                'regex' => 'Test Event Code hanya boleh huruf dan angka.',
                                            ])
                                            ->helperText('Isi hanya saat menguji di tab Test Events. Kosongkan di produksi, event test tidak dihitung sebagai konversi.'),
                                        Toggle::make('clear_meta_capi_token')
                                            ->label('Hapus token yang tersimpan')
                                            ->dehydrated(true)
                                            ->columnSpanFull(),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([EmbeddedSchema::make('form')])
                    ->id('site-settings-form')
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make([
                            Action::make('save')
                                ->label('Simpan Pengaturan Toko')
                                ->icon('heroicon-m-check')
                                ->visible(static fn (): bool => self::canUpdateSettings())
                                ->submit('save'),
                        ]),
                    ]),
            ]);
    }

    public function save(): void
    {
        abort_unless(self::canUpdateSettings(), 403);

        $state = $this->form->getState();

        if (($state['clear_meta_capi_token'] ?? false) === true) {
            $state['meta_capi_token'] = null;
        }
        unset($state['clear_meta_capi_token']);

        $setting = SiteSetting::current();
        $setting->update($state);
        SiteSetting::clearCache();

        $this->form->fill($this->formState($setting->refresh()));

        Notification::make()
            ->title('Pengaturan toko berhasil disimpan')
            ->body('Perubahan langsung aktif di storefront dan cache telah diperbarui.')
            ->success()
            ->send();
    }
}

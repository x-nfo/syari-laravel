<?php

namespace App\Support;

use App\Enums\OrderState;
use App\Models\Activity;
use App\Models\Article;
use App\Models\Asset;
use App\Models\Collection;
use App\Models\ColorSwatch;
use App\Models\FeaturedCollection;
use App\Models\HeroBanner;
use App\Models\NewsletterSubscription;
use App\Models\Order;
use App\Models\Page;
use App\Models\PopupBanner;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\ProductVariant;
use App\Models\PromoBanner;
use App\Models\Promotion;
use App\Models\SizeGuide;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Spatie\Activitylog\Enums\ActivityEvent;

/**
 * Central metadata for the audit / activity log: log names, model labels,
 * tracked attributes, and human friendly formatting helpers.
 */
final class AuditRegistry
{
    public const string DEFAULT_LOG = 'default';

    public const string ORDER_LOG = 'sales';

    /** @var array<string, string> */
    private const array LOGS = [
        'catalog' => 'Katalog',
        self::ORDER_LOG => 'Pesanan',
        'promotions' => 'Promosi',
        'content' => 'Konten & Tampilan',
        'customers' => 'Pelanggan & Interaksi',
        'users' => 'Pengguna & Staf',
        'rbac' => 'Keamanan (RBAC)',
        'site_settings' => 'Pengaturan Toko',
        self::DEFAULT_LOG => 'Umum',
    ];

    /**
     * @var array<class-string<Model>, array{log: string, label: string, title: string}>
     */
    private const array MODELS = [
        Product::class => ['log' => 'catalog', 'label' => 'Produk', 'title' => 'name'],
        ProductVariant::class => ['log' => 'catalog', 'label' => 'Varian Produk', 'title' => 'sku'],
        Collection::class => ['log' => 'catalog', 'label' => 'Koleksi', 'title' => 'name'],
        ColorSwatch::class => ['log' => 'catalog', 'label' => 'Color Swatch', 'title' => 'name'],
        SizeGuide::class => ['log' => 'catalog', 'label' => 'Panduan Ukuran', 'title' => 'name'],
        Asset::class => ['log' => 'catalog', 'label' => 'Aset Media', 'title' => 'name'],
        Order::class => ['log' => self::ORDER_LOG, 'label' => 'Pesanan', 'title' => 'code'],
        Promotion::class => ['log' => 'promotions', 'label' => 'Promosi', 'title' => 'name'],
        Article::class => ['log' => 'content', 'label' => 'Artikel', 'title' => 'title'],
        Page::class => ['log' => 'content', 'label' => 'Halaman', 'title' => 'title'],
        HeroBanner::class => ['log' => 'content', 'label' => 'Hero Banner', 'title' => 'headline'],
        FeaturedCollection::class => ['log' => 'content', 'label' => 'Koleksi Pilihan', 'title' => 'id'],
        PromoBanner::class => ['log' => 'content', 'label' => 'Promo Banner', 'title' => 'title'],
        PopupBanner::class => ['log' => 'content', 'label' => 'Popup Banner', 'title' => 'title'],
        ProductReview::class => ['log' => 'customers', 'label' => 'Ulasan Produk', 'title' => 'summary'],
        NewsletterSubscription::class => ['log' => 'customers', 'label' => 'Newsletter', 'title' => 'email'],
        User::class => ['log' => 'users', 'label' => 'Pengguna', 'title' => 'email'],
    ];

    /**
     * Attributes that should never be part of an audit trail.
     *
     * @var list<string>
     */
    private const array ALWAYS_EXCLUDED = [
        'created_at',
        'updated_at',
        'deleted_at',
        'vendure_id',
    ];

    /**
     * @var array<class-string<Model>, list<string>>
     */
    private const array MODEL_EXCLUDED = [
        User::class => [
            'password',
            'has_password',
            'email_verified_at',
            'two_factor_secret',
            'two_factor_recovery_codes',
            'two_factor_confirmed_at',
            'remember_token',
            'vendure_user_id',
            'vendure_customer_id',
        ],
    ];

    /**
     * Curated attributes for models whose fillable list is too broad or
     * whose state changes are logged explicitly by a service.
     *
     * @var array<class-string<Model>, list<string>>
     */
    private const array TRACKED_ATTRIBUTES = [
        Order::class => [
            'customer_name',
            'customer_email',
            'customer_phone',
            'shipping_address',
            'shipping_courier',
            'shipping_service',
            'shipping_etd',
            'shipping_tracking_number',
            'grand_total',
            'notes',
        ],
    ];

    /**
     * @var array<class-string<Model>, list<string>>
     */
    private const array MONEY_ATTRIBUTES = [
        ProductVariant::class => ['price', 'compare_at_price'],
        Order::class => ['grand_total', 'subtotal', 'discount_total', 'shipping_total'],
    ];

    /**
     * @var array<class-string<Model>, array<string, string>>
     */
    private const array MODEL_ATTRIBUTE_LABELS = [
        Order::class => [
            'customer_name' => 'Nama Pelanggan',
            'customer_email' => 'Email Pelanggan',
            'customer_phone' => 'No. HP Pelanggan',
            'shipping_address' => 'Alamat Pengiriman',
            'shipping_courier' => 'Kurir',
            'shipping_service' => 'Layanan',
            'shipping_etd' => 'Estimasi Tiba',
            'shipping_tracking_number' => 'Nomor Resi',
            'grand_total' => 'Total Tagihan',
            'notes' => 'Catatan Pesanan',
        ],
        User::class => [
            'name' => 'Nama',
            'email' => 'Email',
            'phone' => 'No. HP',
            'role' => 'Tipe Akun',
            'locale' => 'Bahasa',
        ],
    ];

    /**
     * @var array<string, string>
     */
    private const array ATTRIBUTE_LABELS = [
        'name' => 'Nama',
        'title' => 'Judul',
        'headline' => 'Headline',
        'slug' => 'Slug',
        'sku' => 'SKU',
        'email' => 'Email',
        'phone' => 'No. HP',
        'role' => 'Tipe Akun',
        'locale' => 'Bahasa',
        'description' => 'Deskripsi',
        'excerpt' => 'Ringkasan',
        'body' => 'Isi',
        'summary' => 'Ringkasan',
        'price' => 'Harga',
        'compare_at_price' => 'Harga Coret',
        'stock_on_hand' => 'Stok Tersedia',
        'low_stock_threshold' => 'Batas Stok Rendah',
        'track_inventory' => 'Lacak Stok',
        'weight' => 'Berat (gram)',
        'length' => 'Panjang',
        'width' => 'Lebar',
        'height' => 'Tinggi',
        'is_active' => 'Status Aktif',
        'is_enabled' => 'Status Aktif',
        'is_featured' => 'Unggulan',
        'is_published' => 'Terbit',
        'is_verified' => 'Terverifikasi',
        'is_flash_sale' => 'Flash Sale',
        'is_system' => 'Bawaan Sistem',
        'published_at' => 'Tanggal Terbit',
        'sort_order' => 'Urutan',
        'code' => 'Kode',
        'hex' => 'Warna Hex',
        'colors' => 'Daftar Warna',
        'image_path' => 'Gambar',
        'image_url' => 'Gambar',
        'mobile_image_url' => 'Gambar Mobile',
        'link_url' => 'Tautan',
        'cta_text' => 'Teks Tombol',
        'cta_link' => 'Tautan Tombol',
        'coupon_code' => 'Kode Kupon',
        'discount_value' => 'Nilai Diskon',
        'min_order_amount' => 'Minimum Belanja',
        'max_discount_amount' => 'Maksimum Diskon',
        'usage_limit' => 'Kuota Pemakaian',
        'per_customer_limit' => 'Batas per Pelanggan',
        'starts_at' => 'Mulai',
        'ends_at' => 'Berakhir',
        'rating' => 'Rating',
        'state' => 'Status',
        'author_name' => 'Nama Penulis',
        'alt_text' => 'Alt Text',
        'disk' => 'Penyimpanan',
        'source_path' => 'Berkas Sumber',
        'mime_type' => 'Tipe Berkas',
        'file_size' => 'Ukuran Berkas',
        'display_name' => 'Nama Tampilan',
        'is_cleaned_up' => 'Sudah Dibersihkan',
    ];

    /**
     * @return array<string, string>
     */
    public static function logOptions(): array
    {
        return self::LOGS;
    }

    public static function logNameFor(string $modelClass): string
    {
        return self::MODELS[$modelClass]['log'] ?? self::DEFAULT_LOG;
    }

    public static function isTrackedModel(string $modelClass): bool
    {
        return array_key_exists($modelClass, self::MODELS);
    }

    /**
     * Subject type => label options for audit log filters and formatters.
     *
     * @return array<string, string>
     */
    public static function subjectOptions(): array
    {
        $options = [];

        foreach (array_keys(self::MODELS) as $modelClass) {
            $options[$modelClass] = self::labelFor($modelClass);
        }

        return $options;
    }

    public static function labelFor(string $modelClass): string
    {
        return self::MODELS[$modelClass]['label'] ?? Str::headline(class_basename($modelClass));
    }

    /**
     * @return list<string>|null
     */
    public static function trackedAttributes(string $modelClass): ?array
    {
        return self::TRACKED_ATTRIBUTES[$modelClass] ?? null;
    }

    /**
     * @return list<string>
     */
    public static function excludedAttributes(Model $model): array
    {
        return array_values(array_unique([
            ...self::ALWAYS_EXCLUDED,
            ...(self::MODEL_EXCLUDED[$model::class] ?? []),
        ]));
    }

    /**
     * @return list<string>
     */
    public static function translatableAttributes(Model $model): array
    {
        if (! method_exists($model, 'getTranslatableAttributes')) {
            return [];
        }

        $attributes = call_user_func([$model, 'getTranslatableAttributes']);

        if (! is_array($attributes)) {
            return [];
        }

        return array_values(array_filter($attributes, static fn (mixed $attribute): bool => is_string($attribute)));
    }

    public static function titleFor(?Model $model): string
    {
        if ($model === null) {
            return '— (tidak tersedia)';
        }

        $titleAttribute = self::MODELS[$model::class]['title'] ?? null;
        $title = $titleAttribute !== null ? $model->getAttribute($titleAttribute) : null;

        if (is_array($title)) {
            $title = $title['id'] ?? $title['en'] ?? reset($title);
        }

        if (is_string($title) && trim($title) !== '') {
            return Str::limit(trim($title), 80);
        }

        return self::labelFor($model::class).' #'.$model->getKey();
    }

    public static function describe(Model $model, string $eventName): string
    {
        $label = self::labelFor($model::class);
        $title = self::titleFor($model);

        return match ($eventName) {
            'created' => "{$label} dibuat: {$title}",
            'updated' => "{$label} diperbarui: {$title}",
            'deleted' => "{$label} dihapus: {$title}",
            'restored' => "{$label} dipulihkan: {$title}",
            default => "{$label}: {$title}",
        };
    }

    public static function logLabel(?string $logName): string
    {
        if ($logName === null || $logName === '') {
            return self::LOGS[self::DEFAULT_LOG];
        }

        return self::LOGS[$logName] ?? Str::headline($logName);
    }

    public static function logColor(?string $logName): string
    {
        return match ($logName) {
            'catalog' => 'info',
            self::ORDER_LOG => 'success',
            'promotions' => 'warning',
            'content' => 'primary',
            'customers' => 'gray',
            'users' => 'danger',
            'rbac' => 'danger',
            'site_settings' => 'warning',
            default => 'gray',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function eventOptions(): array
    {
        $options = [];

        foreach (ActivityEvent::cases() as $event) {
            $options[$event->value] = self::eventLabel($event->value);
        }

        foreach (OrderState::cases() as $state) {
            $options[$state->value] = 'Pesanan: '.$state->label();
        }

        $options['expired'] = 'Pesanan Kedaluwarsa';

        return $options;
    }

    public static function eventLabel(?string $event): string
    {
        if ($event === null || $event === '') {
            return '—';
        }

        $orderState = OrderState::tryFrom($event);

        if ($orderState !== null) {
            return $orderState->label();
        }

        return match ($event) {
            'created' => 'Dibuat',
            'updated' => 'Diperbarui',
            'deleted' => 'Dihapus',
            'restored' => 'Dipulihkan',
            'expired' => 'Kedaluwarsa',
            default => Str::headline($event),
        };
    }

    public static function eventColor(?string $event): string
    {
        $orderState = $event !== null ? OrderState::tryFrom($event) : null;

        if ($orderState !== null) {
            return $orderState->color();
        }

        return match ($event) {
            'created' => 'success',
            'updated' => 'info',
            'deleted', 'expired' => 'danger',
            'restored' => 'warning',
            default => 'gray',
        };
    }

    public static function subjectTypeLabel(?string $subjectType): string
    {
        if ($subjectType === null || $subjectType === '') {
            return 'Sistem';
        }

        if (self::isTrackedModel($subjectType)) {
            return self::labelFor($subjectType);
        }

        return Str::headline(class_basename($subjectType));
    }

    public static function attributeLabel(?string $modelClass, string $attribute): string
    {
        if ($modelClass !== null && isset(self::MODEL_ATTRIBUTE_LABELS[$modelClass][$attribute])) {
            return self::MODEL_ATTRIBUTE_LABELS[$modelClass][$attribute];
        }

        return self::ATTRIBUTE_LABELS[$attribute] ?? Str::headline($attribute);
    }

    public static function formatValue(?string $modelClass, string $attribute, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        if (is_bool($value)) {
            return $value ? 'Ya' : 'Tidak';
        }

        if (is_array($value)) {
            if ($value === []) {
                return '—';
            }

            if (array_is_list($value)) {
                return implode(', ', array_map(static fn (mixed $item): string => self::formatScalar($item), $value));
            }

            return implode(' | ', array_map(
                static fn (mixed $item, string|int $key): string => $key.': '.self::formatScalar($item),
                $value,
                array_keys($value),
            ));
        }

        if (
            $modelClass !== null
            && in_array($attribute, self::MONEY_ATTRIBUTES[$modelClass] ?? [], true)
            && is_numeric($value)
        ) {
            return 'Rp '.number_format((float) $value, 0, ',', '.');
        }

        if (Str::endsWith($attribute, '_at') && is_string($value)) {
            $timestamp = strtotime($value);

            if ($timestamp !== false) {
                return Carbon::createFromTimestamp($timestamp)->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB';
            }
        }

        return self::formatScalar($value);
    }

    private static function formatScalar(mixed $value): string
    {
        if ($value === null) {
            return '—';
        }

        if (is_bool($value)) {
            return $value ? 'Ya' : 'Tidak';
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        return (string) json_encode($value);
    }

    /**
     * Decode translatable JSON values and capture a stable subject label plus request context.
     */
    public static function normalizeChanges(Activity $activity, Model $model): void
    {
        $changes = $activity->attribute_changes;
        $translatable = self::translatableAttributes($model);

        if ($changes !== null && $translatable !== []) {
            $normalized = [];

            foreach (['attributes', 'old'] as $side) {
                $values = $changes->get($side);

                if (! is_array($values)) {
                    continue;
                }

                foreach ($values as $attribute => $value) {
                    if (in_array($attribute, $translatable, true) && is_string($value)) {
                        $decoded = json_decode($value, true);

                        if (is_array($decoded)) {
                            $values[$attribute] = $decoded;
                        }
                    }
                }

                $normalized[$side] = $values;
            }

            $activity->attribute_changes = collect($normalized);
        }

        $properties = $activity->properties ?? collect();
        $properties->put('subject_label', self::titleFor($model));

        if (app()->bound('request')) {
            $request = request();
            $properties->put('ip_address', $request->ip());

            $userAgent = $request->userAgent();
            if (is_string($userAgent) && $userAgent !== '') {
                $properties->put('user_agent', Str::limit($userAgent, 255));
            }
        }

        $activity->properties = $properties;
    }
}

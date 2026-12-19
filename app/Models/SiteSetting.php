<?php

namespace App\Models;

use App\Support\MediaHelper;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property string $store_name
 * @property string|null $store_tagline_id
 * @property string|null $store_tagline_en
 * @property string|null $logo_path
 * @property int|null $logo_asset_id
 * @property string|null $logo_white_path
 * @property int|null $logo_white_asset_id
 * @property string|null $footer_logo_path
 * @property int|null $footer_logo_asset_id
 * @property string|null $favicon_path
 * @property int|null $favicon_asset_id
 * @property bool $announcement_enabled
 * @property string|null $announcement_text_id
 * @property string|null $announcement_text_en
 * @property string|null $announcement_url
 * @property bool $under_construction
 * @property CarbonImmutable|null $countdown_date
 * @property string|null $maintenance_title
 * @property string|null $maintenance_title_en
 * @property string|null $maintenance_message
 * @property string|null $maintenance_message_en
 * @property string $bank_name
 * @property string $bank_account_number
 * @property string $bank_account_holder
 * @property int $payment_expiry_hours
 * @property int $payment_reminder_hours_before
 * @property string|null $payment_instructions_id
 * @property string|null $payment_instructions_en
 * @property bool $tax_enabled
 * @property string $tax_name
 * @property float $tax_rate
 * @property bool $tax_inclusive
 * @property bool $tax_on_shipping
 * @property string|null $tax_id_number
 * @property string $admin_email
 * @property string|null $admin_whatsapp
 * @property bool $whatsapp_notifications_enabled
 * @property string|null $contact_whatsapp
 * @property string|null $cs_hours
 * @property string|null $store_address
 * @property string|null $instagram_url
 * @property string|null $tiktok_url
 * @property string|null $shopee_url
 * @property string|null $tokopedia_url
 * @property array<int, string>|null $rajaongkir_couriers
 * @property string|null $seo_meta_title
 * @property string|null $seo_meta_description
 * @property string|null $seo_og_image_path
 * @property string|null $google_analytics_id
 * @property string|null $meta_pixel_id
 * @property string|null $meta_capi_token
 * @property string|null $meta_test_event_code
 */
#[Fillable([
    'store_name',
    'store_tagline_id',
    'store_tagline_en',
    'logo_path',
    'logo_asset_id',
    'logo_white_path',
    'logo_white_asset_id',
    'footer_logo_path',
    'footer_logo_asset_id',
    'favicon_path',
    'favicon_asset_id',
    'announcement_enabled',
    'announcement_text_id',
    'announcement_text_en',
    'announcement_url',
    'under_construction',
    'countdown_date',
    'maintenance_title',
    'maintenance_title_en',
    'maintenance_message',
    'maintenance_message_en',
    'bank_name',
    'bank_account_number',
    'bank_account_holder',
    'payment_expiry_hours',
    'payment_reminder_hours_before',
    'payment_instructions_id',
    'payment_instructions_en',
    'tax_enabled',
    'tax_name',
    'tax_rate',
    'tax_inclusive',
    'tax_on_shipping',
    'tax_id_number',
    'admin_email',
    'admin_whatsapp',
    'whatsapp_notifications_enabled',
    'contact_whatsapp',
    'cs_hours',
    'store_address',
    'instagram_url',
    'tiktok_url',
    'shopee_url',
    'tokopedia_url',
    'rajaongkir_couriers',
    'seo_meta_title',
    'seo_meta_description',
    'seo_og_image_path',
    'image_asset_id',
    'google_analytics_id',
    'meta_pixel_id',
    'meta_capi_token',
    'meta_test_event_code',
])]
class SiteSetting extends Model
{
    use LogsActivity;

    public const string CACHE_KEY = 'site_settings:current:v9';

    private const string STATIC_FAVICON_CACHE_KEY = 'site_settings:static_favicons:v1';

    public const string FAVICON_FALLBACK_DIRECTORY = 'images/favicon';

    private const int CACHE_TTL_SECONDS = 3600;

    protected static function booted(): void
    {
        static::saving(static function (self $setting): void {
            if ($setting->contact_whatsapp !== null) {
                $setting->contact_whatsapp = self::normalizeWhatsappNumber($setting->contact_whatsapp);
            }

            if ($setting->admin_whatsapp !== null) {
                $setting->admin_whatsapp = self::normalizeWhatsappNumber($setting->admin_whatsapp);
            }

            if ($setting->payment_expiry_hours < 1) {
                $setting->payment_expiry_hours = 24;
            }

            if ($setting->payment_reminder_hours_before < 1) {
                $setting->payment_reminder_hours_before = 3;
            }

            $setting->tax_name = trim((string) ($setting->tax_name ?: 'PPN'));
            $setting->tax_rate = max(0.0, min(100.0, round((float) $setting->tax_rate, 2)));
        });

        static::saved(static function (): void {
            self::clearCache();
        });

        static::deleted(static function (): void {
            self::clearCache();
        });
    }

    public static function current(): self
    {
        $cached = Cache::get(self::CACHE_KEY);

        if (! is_array($cached) || ! array_key_exists('attributes', $cached) || ! is_array($cached['attributes'])) {
            $fresh = self::query()->firstOrCreate([], [
                'store_name' => 'Karima Syari',
                'store_tagline_id' => 'Busana syari elegan yang dirancang untuk kenyamanan dan keanggunan sehari-hari.',
                'store_tagline_en' => 'Refined syari essentials crafted with grace and comfort.',
                'announcement_enabled' => true,
                'announcement_text_id' => 'Koleksi Syari Elegan — Pengiriman Seluruh Indonesia',
                'announcement_text_en' => 'Timeless Modest Wear — Free Consultation via WhatsApp',
                'under_construction' => false,
                'maintenance_title' => 'Segera Hadir',
                'maintenance_title_en' => 'Coming Soon',
                'maintenance_message' => 'Kami sedang menyiapkan koleksi dan pengalaman belanja terbaru untuk Anda.',
                'maintenance_message_en' => 'We are preparing our latest collection and a brand new shopping experience for you.',
                'bank_name' => (string) config('services.karima.bank_name', 'Bank Syariah Indonesia (BSI)'),
                'bank_account_number' => (string) config('services.karima.bank_account_number', '7106130177'),
                'bank_account_holder' => (string) config('services.karima.bank_account_holder', 'Karina Purbasari'),
                'payment_expiry_hours' => 24,
                'payment_reminder_hours_before' => 3,
                'tax_enabled' => false,
                'tax_name' => 'PPN',
                'tax_rate' => 11.00,
                'tax_inclusive' => true,
                'tax_on_shipping' => false,
                'admin_email' => (string) config('services.karima.admin_email', 'info@karimasyari.com'),
                'admin_whatsapp' => config('services.whatsapp.admin_phone'),
                'whatsapp_notifications_enabled' => (bool) config('services.whatsapp.enabled', false),
            ]);

            $assets = self::hydrateMediaAssets($fresh);

            Cache::put(self::CACHE_KEY, [
                'attributes' => $fresh->getAttributes(),
                'assets' => array_map(
                    static fn (Asset $asset): array => $asset->getAttributes(),
                    $assets,
                ),
            ], self::CACHE_TTL_SECONDS);

            return $fresh;
        }

        /** @var array<string, mixed> $attributes */
        $attributes = $cached['attributes'];

        $setting = new self;
        $setting->setRawAttributes($attributes, true);
        $setting->exists = true;

        $cachedAssets = is_array($cached['assets'] ?? null) ? $cached['assets'] : null;
        self::hydrateMediaAssets($setting, $cachedAssets);

        return $setting;
    }

    /**
     * Eager-load every linked Asset in one query so logo/favicon URL helpers
     * do not fire a lazy query each on every storefront request.
     *
     * The result is memoized in a request-scoped container binding keyed by the
     * linked ids, so repeated SiteSetting::current() calls in one request share
     * a single query and never see a stale asset after the ids change.
     */
    /**
     * Memoized per process so repeated SiteSetting::current() calls in one
     * request share a single query. Reset by clearCache() whenever settings
     * or assets change, so stale rows never survive a save.
     *
     * @var array<string, array<int, Asset>>
     */
    private static array $memoizedAssets = [];

    /**
     * @param  array<int|string, mixed>|null  $cachedAssets
     * @return array<int, Asset>
     */
    private static function hydrateMediaAssets(self $setting, ?array $cachedAssets = null): array
    {
        $assetKeys = [
            'logo_asset_id' => 'logoAsset',
            'logo_white_asset_id' => 'logoWhiteAsset',
            'footer_logo_asset_id' => 'footerLogoAsset',
            'favicon_asset_id' => 'faviconAsset',
            'image_asset_id' => 'imageAsset',
        ];

        $ids = array_values(array_unique(array_filter(array_map(
            static fn (string $column): ?int => $setting->getAttribute($column) !== null ? (int) $setting->getAttribute($column) : null,
            array_keys($assetKeys),
        ))));

        if ($ids === []) {
            return [];
        }

        $key = implode(',', $ids);

        if ($cachedAssets !== null && ! isset(self::$memoizedAssets[$key])) {
            $hydrated = [];
            foreach ($cachedAssets as $assetId => $assetAttributes) {
                if (is_array($assetAttributes)) {
                    $asset = new Asset;
                    $asset->setRawAttributes($assetAttributes, true);
                    $asset->exists = true;
                    $hydrated[(int) $assetId] = $asset;
                }
            }
            self::$memoizedAssets[$key] = $hydrated;
        }

        /** @var array<int, Asset> $assets */
        $assets = self::$memoizedAssets[$key] ??= Asset::query()->whereIn('id', $ids)->get()->keyBy('id')->all();

        foreach ($assetKeys as $column => $relation) {
            $id = $setting->getAttribute($column);

            $setting->setRelation($relation, $id !== null ? ($assets[(int) $id] ?? null) : null);
        }

        return $assets;
    }

    public static function clearCache(): void
    {
        self::$memoizedAssets = [];

        Cache::forget(self::CACHE_KEY);
        Cache::forget(self::STATIC_FAVICON_CACHE_KEY);
        Cache::forget('site_settings:current:v7');
        Cache::forget('site_settings:current:v6');
        Cache::forget('site_settings:current:v5');
        Cache::forget('site_settings:current:v4');
        Cache::forget('site_settings:current:v3');
        Cache::forget('site_settings:current:v2');
        Cache::forget('site_settings:current');
    }

    /**
     * Normalize Indonesian WhatsApp numbers into digits starting with 62 (e.g. 0812-345 -> 62812345).
     */
    public static function normalizeWhatsappNumber(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', trim($phone)) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }

        if (str_starts_with($digits, '8')) {
            return '62'.$digits;
        }

        return $digits;
    }

    public function whatsappUrl(?string $prefillMessage = null): ?string
    {
        $normalized = self::normalizeWhatsappNumber($this->contact_whatsapp);
        if ($normalized === null) {
            return null;
        }

        $url = "https://wa.me/{$normalized}";

        if ($prefillMessage !== null && trim($prefillMessage) !== '') {
            $url .= '?text='.rawurlencode(trim($prefillMessage));
        }

        return $url;
    }

    public function logoUrl(): ?string
    {
        return $this->logoAsset?->sourceUrl() ?? MediaHelper::url($this->logo_path);
    }

    /**
     * Light/white header logo shown while the header is transparent over the hero.
     * Falls back to the colored header logo when no dedicated variant is set.
     */
    public function logoWhiteUrl(): ?string
    {
        return $this->logoWhiteAsset?->sourceUrl()
            ?? MediaHelper::url($this->logo_white_path)
            ?? $this->logoUrl();
    }

    /**
     * Logo used in the storefront footer. Falls back to the header logo when no dedicated footer logo is set.
     */
    public function footerLogoUrl(): ?string
    {
        return $this->footerLogoAsset?->sourceUrl()
            ?? MediaHelper::url($this->footer_logo_path)
            ?? $this->logoUrl();
    }

    /**
     * Raw uploaded favicon URL, before any static fallback is applied.
     */
    public function customFaviconUrl(): ?string
    {
        return $this->faviconAsset?->sourceUrl() ?? MediaHelper::url($this->favicon_path);
    }

    /**
     * Dynamic favicon when configured, otherwise a static file from public/images/favicon.
     * The version query string prevents browsers from keeping an outdated favicon.
     */
    public function faviconUrl(): string
    {
        $custom = $this->customFaviconUrl();

        if ($custom !== null) {
            return self::appendVersion($custom, $this->faviconVersion());
        }

        return self::faviconFallbackUrl();
    }

    public function faviconVersion(): string
    {
        $timestamp = $this->updated_at?->getTimestamp() ?? 0;

        return $timestamp.'-'.substr(sha1((string) ($this->favicon_path.$this->favicon_asset_id)), 0, 8);
    }

    /**
     * Resolve a static favicon from public/images/favicon, then public/ root.
     */
    public static function faviconAssetUrl(string $file): string
    {
        return self::existingFaviconAssetUrl($file)
            ?? asset(self::FAVICON_FALLBACK_DIRECTORY.'/'.$file);
    }

    /**
     * Primary static fallback, preferring favicon.ico from public/images/favicon.
     */
    public static function faviconFallbackUrl(): string
    {
        foreach (['favicon.ico', 'favicon.svg', 'favicon-32x32.png'] as $candidate) {
            $url = self::existingFaviconAssetUrl($candidate);

            if ($url !== null) {
                return $url;
            }
        }

        return asset(self::FAVICON_FALLBACK_DIRECTORY.'/favicon.ico');
    }

    private static function existingFaviconAssetUrl(string $file): ?string
    {
        $cached = Cache::get(self::STATIC_FAVICON_CACHE_KEY);

        /** @var array<string, string|null> $map */
        $map = is_array($cached) ? $cached : [];

        if (array_key_exists($file, $map)) {
            return $map[$file];
        }

        $resolved = null;

        foreach ([self::FAVICON_FALLBACK_DIRECTORY.'/'.$file, $file] as $relativePath) {
            $absolutePath = public_path($relativePath);

            if (is_file($absolutePath)) {
                $resolved = self::appendVersion(asset($relativePath), (string) filemtime($absolutePath));
                break;
            }
        }

        $map[$file] = $resolved;
        Cache::put(self::STATIC_FAVICON_CACHE_KEY, $map, self::CACHE_TTL_SECONDS);

        return $resolved;
    }

    private static function appendVersion(string $url, string $version): string
    {
        if ($version === '') {
            return $url;
        }

        return $url.(str_contains($url, '?') ? '&' : '?').'v='.rawurlencode($version);
    }

    public function seoOgImageUrl(): ?string
    {
        if ($this->imageAsset !== null) {
            return $this->imageAsset->sourceUrl();
        }

        return MediaHelper::url($this->seo_og_image_path);
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function imageAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'image_asset_id');
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function logoAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'logo_asset_id');
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function logoWhiteAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'logo_white_asset_id');
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function footerLogoAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'footer_logo_asset_id');
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function faviconAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'favicon_asset_id');
    }

    public function announcementText(string $locale): string
    {
        $primary = $locale === 'en' ? $this->announcement_text_en : $this->announcement_text_id;
        $fallback = $locale === 'en'
            ? ($this->announcement_text_id ?: 'Timeless Modest Wear — Free Consultation via WhatsApp')
            : ($this->announcement_text_en ?: 'Koleksi Syari Elegan — Pengiriman Seluruh Indonesia');

        return trim((string) ($primary ?: $fallback));
    }

    public function storeTagline(string $locale): string
    {
        $primary = $locale === 'en' ? $this->store_tagline_en : $this->store_tagline_id;
        $fallback = $locale === 'en'
            ? ($this->store_tagline_id ?: 'Refined syari essentials crafted with grace and comfort.')
            : ($this->store_tagline_en ?: 'Busana syari elegan yang dirancang untuk kenyamanan dan keanggunan sehari-hari.');

        return trim((string) ($primary ?: $fallback));
    }

    public function maintenanceTitle(string $locale): string
    {
        $primary = $locale === 'en' ? $this->maintenance_title_en : $this->maintenance_title;
        $fallback = $locale === 'en'
            ? ($this->maintenance_title ?: 'Coming Soon')
            : ($this->maintenance_title_en ?: 'Segera Hadir');

        return trim((string) ($primary ?: $fallback));
    }

    public function maintenanceMessage(string $locale): string
    {
        $primary = $locale === 'en' ? $this->maintenance_message_en : $this->maintenance_message;
        $fallback = $locale === 'en'
            ? ($this->maintenance_message ?: 'We are preparing our latest collection and a brand new shopping experience for you.')
            : ($this->maintenance_message_en ?: 'Kami sedang menyiapkan koleksi dan pengalaman belanja terbaru untuk Anda.');

        return trim((string) ($primary ?: $fallback));
    }

    /**
     * Seconds until the announced launch, clamped for the Retry-After header.
     */
    public function retryAfterSeconds(): int
    {
        $date = $this->countdown_date;

        if ($date === null || ! $date->isFuture()) {
            return 3600;
        }

        return max(60, (int) now()->diffInSeconds($date, false));
    }

    public function paymentInstructions(string $locale): ?string
    {
        $primary = $locale === 'en' ? $this->payment_instructions_en : $this->payment_instructions_id;
        $fallback = $locale === 'en' ? $this->payment_instructions_id : $this->payment_instructions_en;
        $text = trim((string) ($primary ?: $fallback));

        return $text !== '' ? $text : null;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('site_settings')
            ->logOnly([
                'store_name',
                'announcement_enabled',
                'announcement_text_id',
                'announcement_text_en',
                'under_construction',
                'countdown_date',
                'maintenance_title',
                'maintenance_title_en',
                'maintenance_message',
                'maintenance_message_en',
                'bank_name',
                'bank_account_number',
                'bank_account_holder',
                'payment_expiry_hours',
                'payment_reminder_hours_before',
                'tax_enabled',
                'tax_name',
                'tax_rate',
                'tax_inclusive',
                'tax_on_shipping',
                'tax_id_number',
                'admin_email',
                'contact_whatsapp',
                'rajaongkir_couriers',
                'google_analytics_id',
                'meta_pixel_id',
            ])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'announcement_enabled' => 'boolean',
            'whatsapp_notifications_enabled' => 'boolean',
            'under_construction' => 'boolean',
            'countdown_date' => 'datetime',
            'payment_expiry_hours' => 'integer',
            'payment_reminder_hours_before' => 'integer',
            'tax_enabled' => 'boolean',
            'tax_rate' => 'float',
            'tax_inclusive' => 'boolean',
            'tax_on_shipping' => 'boolean',
            'rajaongkir_couriers' => 'array',
            'meta_capi_token' => 'encrypted',
        ];
    }
}

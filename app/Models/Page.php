<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * @property int $id
 * @property string|null $vendure_id
 * @property string $slug
 * @property string $title
 * @property string $body
 * @property bool $is_published
 */
#[Fillable([
    'vendure_id',
    'slug',
    'title',
    'body',
    'is_published',
])]
class Page extends Model
{
    use Auditable;

    public const int CACHE_TTL_SECONDS = 300;

    public const string CACHE_KEY_PREFIX = 'cms:page:';

    /**
     * Slugs reserved by hardcoded storefront pages, system prefixes, auth, or panel routes.
     *
     * @var list<string>
     */
    public const array RESERVED_SLUGS = [
        'about',
        'account',
        'admin',
        'api',
        'assets',
        'blog',
        'build',
        'cart',
        'checkout',
        'collections',
        'contact',
        'dashboard',
        'email',
        'en',
        'faq',
        'filament',
        'flash-sale',
        'forgot-password',
        'highlights',
        'how-to-buy',
        'id',
        'inertia',
        'livewire',
        'login',
        'logout',
        'page',
        'pages',
        'passkeys',
        'password-reset',
        'payment-receipts',
        'privacy',
        'products',
        'public',
        'register',
        'reset-password',
        'search',
        'settings',
        'shipping',
        'sign-in',
        'sign-up',
        'sitemap',
        'sitemap-xml',
        'storage',
        'terms',
        'track-order',
        'two-factor-challenge',
        'up',
        'user',
        'vendor',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'body' => '',
        'is_published' => false,
    ];

    protected static function booted(): void
    {
        static::saving(static function (Page $page): void {
            $normalized = self::normalizeSlug((string) $page->slug);

            if ($normalized === '') {
                throw ValidationException::withMessages([
                    'slug' => 'Slug halaman tidak boleh kosong.',
                ]);
            }

            if ($page->vendure_id === null && self::isReservedSlug($normalized)) {
                throw ValidationException::withMessages([
                    'slug' => 'Slug ini dicadangkan oleh rute sistem dan tidak dapat digunakan.',
                ]);
            }

            $page->slug = $normalized;
        });

        static::saved(static function (Page $page): void {
            $page->forgetCache();
        });

        static::deleted(static function (Page $page): void {
            $page->forgetCache();
        });
    }

    public static function normalizeSlug(string $slug): string
    {
        return Str::slug(trim($slug));
    }

    public static function isReservedSlug(string $slug): bool
    {
        $normalized = self::normalizeSlug($slug);

        return $normalized !== '' && in_array($normalized, self::RESERVED_SLUGS, true);
    }

    public static function cacheKeyForSlug(string $slug): string
    {
        return self::CACHE_KEY_PREFIX.self::normalizeSlug($slug);
    }

    public static function forgetCacheForSlug(string $slug): void
    {
        $normalized = self::normalizeSlug($slug);
        if ($normalized === '') {
            return;
        }

        Cache::forget(self::cacheKeyForSlug($normalized));
    }

    public function forgetCache(): void
    {
        self::forgetCacheForSlug((string) $this->slug);

        $originalSlug = $this->getOriginal('slug');
        if (is_string($originalSlug) && $originalSlug !== '' && $originalSlug !== $this->slug) {
            self::forgetCacheForSlug($originalSlug);
        }
    }

    /**
     * Resolve a published CMS page as a plain array so Laravel 13 cache
     * serialization (`serializable_classes=false`) never stores Eloquent models.
     *
     * @return array{id: int, slug: string, title: string, body: string}|null
     */
    public static function findPublishedCached(string $slug): ?array
    {
        $normalized = self::normalizeSlug($slug);
        if ($normalized === '') {
            return null;
        }

        /** @var array{id: int, slug: string, title: string, body: string}|null $cached */
        $cached = Cache::remember(
            self::cacheKeyForSlug($normalized),
            self::CACHE_TTL_SECONDS,
            static function () use ($normalized): ?array {
                $page = self::query()
                    ->where('slug', $normalized)
                    ->where('is_published', true)
                    ->first(['id', 'slug', 'title', 'body']);

                if ($page === null) {
                    return null;
                }

                return [
                    'id' => $page->id,
                    'slug' => $page->slug,
                    'title' => $page->title,
                    'body' => $page->body,
                ];
            },
        );

        return $cached;
    }

    public function storefrontPath(string $locale = 'id'): string
    {
        $lang = in_array($locale, ['id', 'en'], true) ? $locale : 'id';

        return "/{$lang}/{$this->slug}";
    }

    public function storefrontUrl(string $locale = 'id'): string
    {
        $lang = in_array($locale, ['id', 'en'], true) ? $locale : 'id';

        if (in_array($this->slug, ['returns', 'community', 'size-guide'], true)) {
            return route("storefront.page.{$this->slug}", ['lang' => $lang]);
        }

        return route('storefront.page.show', ['lang' => $lang, 'slug' => $this->slug]);
    }

    public function previewUrl(string $locale = 'id'): string
    {
        $lang = in_array($locale, ['id', 'en'], true) ? $locale : 'id';

        if (in_array($this->slug, ['returns', 'community', 'size-guide'], true)) {
            return route("storefront.page.{$this->slug}", ['lang' => $lang, 'preview' => 1]);
        }

        return route('storefront.page.show', ['lang' => $lang, 'slug' => $this->slug, 'preview' => 1]);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
        ];
    }
}

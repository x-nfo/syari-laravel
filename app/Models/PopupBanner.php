<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\MediaHelper;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string|null $vendure_id
 * @property string $image_url
 * @property string $title
 * @property string|null $description
 * @property string|null $link_url
 * @property string|null $cta_text
 * @property string|null $coupon_code
 * @property bool $is_active
 * @property int $sort_order
 * @property CarbonImmutable|null $start_date
 * @property CarbonImmutable|null $end_date
 * @property string $frequency
 * @property int $delay
 * @property string $show_on_pages
 */
#[Fillable([
    'vendure_id',
    'image_url',
    'image_asset_id',
    'title',
    'description',
    'link_url',
    'cta_text',
    'coupon_code',
    'is_active',
    'sort_order',
    'start_date',
    'end_date',
    'frequency',
    'delay',
    'show_on_pages',
])]
class PopupBanner extends Model
{
    use Auditable;

    /** @var array<string, mixed> */
    protected $attributes = [
        'is_active' => true,
        'sort_order' => 0,
        'frequency' => 'once_per_session',
        'delay' => 4,
        'show_on_pages' => 'all_storefront',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $banner): void {
            if ($banner->coupon_code !== null) {
                $normalized = strtoupper(trim($banner->coupon_code));
                $banner->coupon_code = $normalized !== '' ? $normalized : null;
            }

            $banner->delay = max(0, min(60, (int) $banner->delay));
        });
    }

    public static function activeForPage(bool $isHomePage = false): ?self
    {
        $requestKey = 'popup_banner.active.'.($isHomePage ? 'home' : 'storefront');
        $request = request();

        if ($request->attributes->has($requestKey)) {
            $memoized = $request->attributes->get($requestKey);

            return $memoized instanceof self ? $memoized : null;
        }

        $now = now();

        $banner = self::query()
            ->with('imageAsset')
            ->where('is_active', true)
            ->where(static fn ($q) => $q->whereNull('start_date')->orWhere('start_date', '<=', $now))
            ->where(static fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $now))
            ->when(! $isHomePage, static fn ($q) => $q->where('show_on_pages', '!=', 'home_only'))
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->first();

        $request->attributes->set($requestKey, $banner);

        return $banner;
    }

    /**
     * @return array<string, mixed>
     */
    public function toStorefrontPayload(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'image_url' => $this->resolvedImageUrl() ?? '',
            'link_url' => $this->link_url,
            'cta_text' => $this->cta_text,
            'coupon_code' => $this->coupon_code,
            'frequency' => $this->frequency ?: 'once_per_session',
            'delay' => max(0, min(60, $this->delay)),
            'show_on_pages' => $this->show_on_pages ?: 'all_storefront',
        ];
    }

    public function resolvedImageUrl(): ?string
    {
        if ($this->imageAsset !== null) {
            return $this->imageAsset->sourceUrl();
        }

        return MediaHelper::url($this->image_url);
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function imageAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'image_asset_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'start_date' => 'datetime',
            'end_date' => 'datetime',
            'delay' => 'integer',
        ];
    }
}

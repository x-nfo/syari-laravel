<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\MediaHelper;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string|null $vendure_id
 * @property string $image_url
 * @property string $mobile_image_url
 * @property string $video_url
 * @property string $mobile_video_url
 * @property string $headline
 * @property string $subtitle
 * @property string $cta_text
 * @property string $cta_link
 * @property bool $is_active
 * @property int $sort_order
 */
#[Fillable([
    'vendure_id',
    'image_url',
    'image_asset_id',
    'mobile_image_url',
    'mobile_image_asset_id',
    'video_url',
    'video_asset_id',
    'mobile_video_url',
    'mobile_video_asset_id',
    'headline',
    'subtitle',
    'cta_text',
    'cta_link',
    'is_active',
    'sort_order',
])]
class HeroBanner extends Model
{
    use Auditable;

    protected static function booted(): void
    {
        static::saving(static function (self $banner): void {
            $banner->image_url = (string) ($banner->attributes['image_url'] ?? '');
            $banner->mobile_image_url = (string) ($banner->attributes['mobile_image_url'] ?? '');
            $banner->video_url = (string) ($banner->attributes['video_url'] ?? '');
            $banner->mobile_video_url = (string) ($banner->attributes['mobile_video_url'] ?? '');
            $banner->headline = (string) ($banner->attributes['headline'] ?? '');
            $banner->subtitle = (string) ($banner->attributes['subtitle'] ?? '');
            $banner->cta_text = (string) ($banner->attributes['cta_text'] ?? '');
            $banner->cta_link = (string) ($banner->attributes['cta_link'] ?? '');
        });
    }

    public function desktopImageUrl(): ?string
    {
        if ($this->imageAsset !== null) {
            return $this->imageAsset->url();
        }

        return MediaHelper::url($this->image_url);
    }

    public function mobileImageUrl(): ?string
    {
        if ($this->mobileImageAsset !== null) {
            return $this->mobileImageAsset->url();
        }

        return MediaHelper::url($this->mobile_image_url);
    }

    public function desktopVideoUrl(): ?string
    {
        if ($this->videoAsset !== null) {
            return $this->videoAsset->url(preferPreview: false);
        }

        return MediaHelper::url($this->video_url);
    }

    public function mobileVideoUrl(): ?string
    {
        if ($this->mobileVideoAsset !== null) {
            return $this->mobileVideoAsset->url(preferPreview: false);
        }

        return MediaHelper::url($this->mobile_video_url);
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
    public function mobileImageAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'mobile_image_asset_id');
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function videoAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'video_asset_id');
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function mobileVideoAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'mobile_video_asset_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}

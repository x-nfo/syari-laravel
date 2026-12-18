<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\AssetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property string|null $vendure_id
 * @property string $name
 * @property array<string, string>|null $alt_text
 * @property string $disk
 * @property string $source_path
 * @property string|null $preview_path
 * @property string|null $mime_type
 * @property int|null $width
 * @property int|null $height
 * @property int $file_size
 */
#[Fillable([
    'vendure_id',
    'name',
    'alt_text',
    'disk',
    'source_path',
    'preview_path',
    'mime_type',
    'width',
    'height',
    'file_size',
])]
class Asset extends Model
{
    /** @use HasFactory<AssetFactory> */
    use Auditable, HasFactory, HasTranslations;

    /** @var array<int, string> */
    public array $translatable = ['alt_text'];

    protected static function booted(): void
    {
        static::saved(static function (): void {
            SiteSetting::clearCache();
        });

        static::deleted(static function (): void {
            SiteSetting::clearCache();
        });
    }

    public function isImage(): bool
    {
        return is_string($this->mime_type) && str_starts_with($this->mime_type, 'image/');
    }

    public function isVideo(): bool
    {
        return is_string($this->mime_type) && str_starts_with($this->mime_type, 'video/');
    }

    public function url(bool $preferPreview = true): string
    {
        return $this->resolveUrl($preferPreview ? $this->preview_path : null);
    }

    /**
     * Full-resolution URL (source file), ignoring the generated preview.
     */
    public function sourceUrl(): string
    {
        return $this->resolveUrl(null);
    }

    private function resolveUrl(?string $preferredPath): string
    {
        $path = $preferredPath ?: $this->source_path;

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        if ($this->disk === 'r2') {
            $baseUrl = rtrim((string) config('filesystems.disks.r2.url', 'https://media.karimasyari.com'), '/');

            return $baseUrl.'/'.ltrim($path, '/');
        }

        return Storage::disk($this->disk)->url($path);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'file_size' => 'integer',
        ];
    }
}

<?php

namespace App\Services\Media;

use App\Models\Asset;
use App\Models\Collection;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\MediaHelper;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Central storage + lifecycle service for the Filament Media Library.
 *
 * Uploads are stored on the configured catalog disk (public locally, R2 in
 * production), metadata is extracted from the uploaded file, and assets that
 * are still referenced by the catalog cannot be deleted (guarded by the
 * AssetObserver).
 */
class AssetLibraryService
{
    public const string DEFAULT_DIRECTORY = 'assets';

    /** @var list<string> */
    private const array ALLOWED_DISKS = ['public', 'r2'];

    /** @var array<string, string> */
    private const array ALLOWED_ASSET_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/avif' => 'avif',
        'image/svg+xml' => 'svg',
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
        'application/pdf' => 'pdf',
    ];

    /**
     * SVG files are executable markup, so every upload is rewritten through the
     * sanitizer before it reaches the disk. Anything the sanitizer cannot parse
     * is rejected rather than stored raw.
     */
    private const string SVG_MIME = 'image/svg+xml';

    public function __construct(private readonly AssetPreviewGenerator $previews) {}

    /**
     * @param  array<string, mixed>|null  $altText
     */
    public function storeUpload(
        UploadedFile $file,
        ?string $disk = null,
        string $directory = self::DEFAULT_DIRECTORY,
        ?string $name = null,
        ?array $altText = null,
    ): Asset {
        $disk ??= $this->defaultDisk();
        $path = $this->storeFile($file, $disk, $directory);
        $metadata = $this->extractMetadata($file);

        $asset = Asset::query()->create([
            'name' => $this->resolveName($name, $file),
            'alt_text' => $this->normalizeTranslations($altText),
            'disk' => $disk,
            'source_path' => $path,
            'preview_path' => null,
            'mime_type' => $metadata['mime_type'],
            'width' => $metadata['width'],
            'height' => $metadata['height'],
            'file_size' => $metadata['file_size'],
        ]);

        return $this->withPreview($asset);
    }

    public function replaceUpload(Asset $asset, UploadedFile $file, ?string $directory = null): Asset
    {
        $directory ??= $this->directoryFor($asset);
        $oldPath = $asset->source_path;
        $oldPreviewPath = $asset->preview_path;
        $path = $this->storeFile($file, $asset->disk, $directory);
        $metadata = $this->extractMetadata($file);

        $asset->fill([
            'source_path' => $path,
            'preview_path' => null,
            'mime_type' => $metadata['mime_type'],
            'width' => $metadata['width'],
            'height' => $metadata['height'],
            'file_size' => $metadata['file_size'],
        ]);
        $asset->save();

        $this->deleteFile($asset->disk, $oldPath);
        if ($oldPreviewPath !== null && $oldPreviewPath !== $oldPath) {
            $this->deleteFile($asset->disk, $oldPreviewPath);
        }

        return $this->withPreview($asset);
    }

    /**
     * Generate the preview thumbnail (if applicable) and persist its path.
     */
    private function withPreview(Asset $asset): Asset
    {
        $previewPath = $this->previews->generate($asset);

        if ($previewPath !== null) {
            $asset->forceFill(['preview_path' => $previewPath])->save();
        }

        return $asset;
    }

    public function deleteFiles(Asset $asset): void
    {
        $this->deleteFile($asset->disk, $asset->source_path);

        if ($asset->preview_path !== null && $asset->preview_path !== $asset->source_path) {
            $this->deleteFile($asset->disk, $asset->preview_path);
        }
    }

    /**
     * Human-readable usage references for an asset.
     *
     * @return array<string, int>
     */
    public function usage(Asset $asset): array
    {
        return array_filter([
            'produk' => Product::query()->withTrashed()->where('featured_asset_id', $asset->id)->count(),
            'koleksi' => Collection::query()->where('featured_asset_id', $asset->id)->count(),
            'varian produk' => ProductVariant::query()->withTrashed()->where('featured_asset_id', $asset->id)->count(),
            'galeri produk' => DB::table('product_assets')
                ->where('asset_id', $asset->id)
                ->whereIn('product_id', Product::query()->withTrashed()->select('id'))
                ->count(),
            'foto produk' => Product::query()->withTrashed()->where('image_asset_id', $asset->id)->count(),
            'foto varian' => ProductVariant::query()->withTrashed()->where('image_asset_id', $asset->id)->count(),
            'banner hero' => DB::table('hero_banners')
                ->where('image_asset_id', $asset->id)
                ->orWhere('mobile_image_asset_id', $asset->id)
                ->orWhere('video_asset_id', $asset->id)
                ->orWhere('mobile_video_asset_id', $asset->id)
                ->count(),
            'banner promo' => DB::table('promo_banners')->where('image_asset_id', $asset->id)->count(),
            'pop-up banner' => DB::table('popup_banners')->where('image_asset_id', $asset->id)->count(),
            'artikel' => DB::table('articles')->where('featured_image_asset_id', $asset->id)->count(),
            'pengaturan situs' => DB::table('site_settings')
                ->where('image_asset_id', $asset->id)
                ->orWhere('logo_asset_id', $asset->id)
                ->orWhere('logo_white_asset_id', $asset->id)
                ->orWhere('footer_logo_asset_id', $asset->id)
                ->orWhere('favicon_asset_id', $asset->id)
                ->count(),
        ], static fn (int $count): bool => $count > 0);
    }

    public function isInUse(Asset $asset): bool
    {
        return $this->usage($asset) !== [];
    }

    /**
     * @param  array<string, int>  $usage
     */
    public function usageLabel(array $usage): string
    {
        $parts = [];

        foreach ($usage as $label => $count) {
            $parts[] = "{$count} {$label}";
        }

        return implode(', ', $parts);
    }

    private function defaultDisk(): string
    {
        return MediaHelper::catalogDisk();
    }

    private function directoryFor(Asset $asset): string
    {
        $directory = trim((string) dirname($asset->source_path), '.');

        return $directory !== '' ? $directory : self::DEFAULT_DIRECTORY;
    }

    private function storeFile(UploadedFile $file, string $disk, string $directory): string
    {
        if (! in_array($disk, self::ALLOWED_DISKS, true)) {
            throw new RuntimeException("Disk media [{$disk}] tidak diizinkan.");
        }

        $cleanDir = trim($directory, '/');
        if ($cleanDir === '' || str_contains($cleanDir, '..') || str_contains($cleanDir, "\0") || preg_match('/^[a-zA-Z0-9\/_-]+$/', $cleanDir) !== 1) {
            throw new RuntimeException('Direktori penyimpanan aset tidak valid.');
        }

        $mime = strtolower((string) $file->getMimeType());
        $extension = self::ALLOWED_ASSET_MIMES[$mime] ?? null;
        if ($extension === null) {
            throw new RuntimeException("Tipe file [{$mime}] tidak diizinkan di Media Library.");
        }

        $base = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));
        if ($base === '') {
            $base = 'asset';
        }

        $filename = $base.'-'.Str::lower(Str::random(8)).'.'.$extension;

        if ($mime === self::SVG_MIME) {
            return $this->storeSanitizedSvg($file, $disk, $cleanDir, $filename);
        }

        $path = $file->storeAs($cleanDir, $filename, $disk);

        if (! is_string($path) || $path === '') {
            throw new RuntimeException("Gagal menyimpan file aset ke disk [{$disk}].");
        }

        return $path;
    }

    /**
     * Write an SVG only after the sanitizer has stripped scripting, event
     * handlers and remote references. A file that cannot be sanitized is
     * rejected instead of being stored as-is.
     */
    private function storeSanitizedSvg(UploadedFile $file, string $disk, string $directory, string $filename): string
    {
        $raw = (string) file_get_contents((string) $file->getRealPath());

        $clean = app(SvgSanitizer::class)->sanitize($raw);

        $path = $directory.'/'.$filename;
        $written = Storage::disk($disk)->put($path, $clean, [
            'visibility' => 'public',
            'mimetype' => SvgSanitizer::MIME,
        ]);

        if ($written === false) {
            throw new RuntimeException("Gagal menyimpan file aset ke disk [{$disk}].");
        }

        return $path;
    }

    /**
     * @return array{mime_type: string|null, width: int|null, height: int|null, file_size: int}
     */
    private function extractMetadata(UploadedFile $file): array
    {
        $mimeType = $file->getMimeType();
        $width = null;
        $height = null;

        if (is_string($mimeType) && str_starts_with($mimeType, 'image/')) {
            $realPath = $file->getRealPath();
            $dimensions = $realPath !== false ? @getimagesize($realPath) : false;

            if (is_array($dimensions)) {
                $width = (int) $dimensions[0];
                $height = (int) $dimensions[1];
            }
        }

        return [
            'mime_type' => is_string($mimeType) ? $mimeType : null,
            'width' => $width,
            'height' => $height,
            'file_size' => (int) $file->getSize(),
        ];
    }

    private function resolveName(?string $name, UploadedFile $file): string
    {
        if (is_string($name) && trim($name) !== '') {
            return trim($name);
        }

        $base = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $resolved = Str::headline(str_replace(['-', '_'], ' ', $base));

        return $resolved !== '' ? $resolved : 'Aset Media';
    }

    /**
     * @param  array<string, mixed>|null  $translations
     * @return array<string, string>|null
     */
    public function normalizeTranslations(?array $translations): ?array
    {
        if ($translations === null) {
            return null;
        }

        $normalized = [];

        foreach ($translations as $locale => $value) {
            if (is_string($value) && trim($value) !== '') {
                $normalized[(string) $locale] = trim($value);
            }
        }

        return $normalized !== [] ? $normalized : null;
    }

    private function deleteFile(string $disk, string $path): void
    {
        if ($path === '') {
            return;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return;
        }

        Storage::disk($disk)->delete($path);
    }
}

<?php

namespace App\Services\Media;

use App\Models\Asset;
use GdImage;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Generates small preview thumbnails for image assets so the Media Library
 * table and pickers do not have to download full-resolution uploads.
 *
 * The preview is written next to the source file on the same disk and its path
 * is recorded in {@see Asset::$preview_path} (kept `null` when GD is missing or
 * the file cannot be decoded).
 */
class AssetPreviewGenerator
{
    public const int MAX_DIMENSION = 400;

    public const int JPEG_QUALITY = 78;

    private const string PREVIEW_DIRECTORY = 'previews';

    /**
     * Generate (or regenerate) the preview for a stored asset.
     *
     * @return string|null The preview path, or `null` when no preview was produced.
     */
    public function generate(Asset $asset): ?string
    {
        if (! $asset->isImage() || ! $this->gdAvailable()) {
            return null;
        }

        $raw = $this->readSource($asset);

        if ($raw === null) {
            return null;
        }

        $image = @imagecreatefromstring($raw);

        if (! $image instanceof GdImage) {
            return null;
        }

        try {
            $preview = $this->downscale($image);
            $path = $this->previewPath($asset);
            $written = $this->writePreview($asset->disk, $path, $preview);

            return $written ? $path : null;
        } finally {
            $this->destroy($image);
        }
    }

    /**
     * Remove any existing preview file for the asset (does not touch the row).
     */
    public function delete(Asset $asset): void
    {
        if ($asset->preview_path !== null && $asset->preview_path !== '' && $asset->preview_path !== $asset->source_path) {
            Storage::disk($asset->disk)->delete($asset->preview_path);
        }
    }

    private function gdAvailable(): bool
    {
        return function_exists('imagecreatefromstring') && function_exists('imagejpeg');
    }

    private function readSource(Asset $asset): ?string
    {
        if (str_starts_with($asset->source_path, 'http://') || str_starts_with($asset->source_path, 'https://')) {
            return null;
        }

        try {
            $disk = Storage::disk($asset->disk);

            if (! $disk->exists($asset->source_path)) {
                return null;
            }

            return $disk->get($asset->source_path);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Downscale the image to {@see self::MAX_DIMENSION} on the longest side.
     */
    private function downscale(GdImage $source): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1.0, self::MAX_DIMENSION / max($width, $height));

        if ($scale >= 1.0) {
            $target = imagecreatetruecolor($width, $height);
        } else {
            $target = imagecreatetruecolor(
                max(1, (int) round($width * $scale)),
                max(1, (int) round($height * $scale)),
            );
        }

        $background = imagecolorallocate($target, 255, 255, 255);
        if ($background !== false) {
            imagefill($target, 0, 0, $background);
        }
        imagealphablending($target, true);
        imagecopyresampled($target, $source, 0, 0, 0, 0, imagesx($target), imagesy($target), $width, $height);

        return $target;
    }

    private function previewPath(Asset $asset): string
    {
        $basename = pathinfo($asset->source_path, PATHINFO_FILENAME);

        return self::PREVIEW_DIRECTORY.'/'.$basename.'-preview.jpg';
    }

    private function writePreview(string $disk, string $path, GdImage $preview): bool
    {
        ob_start();
        $encoded = imagejpeg($preview, null, self::JPEG_QUALITY);
        $data = (string) ob_get_clean();

        if ($encoded !== true || $data === '') {
            return false;
        }

        try {
            $stored = Storage::disk($disk)->put($path, $data, 'public');

            return is_bool($stored) ? $stored : true;
        } catch (Throwable) {
            return false;
        }
    }

    private function destroy(GdImage $image): void
    {
        imagedestroy($image);
    }
}

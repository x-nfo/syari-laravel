<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

class MediaHelper
{
    /**
     * Publicly readable disk for catalog uploads: uses R2 in production, `public` locally.
     */
    public static function catalogDisk(): string
    {
        $default = (string) config('filesystems.default', 'public');

        return $default === 'r2' ? 'r2' : 'public';
    }

    /**
     * Private disk for sensitive customer uploads such as bank transfer receipts.
     */
    public static function receiptDisk(): string
    {
        $configured = (string) config('filesystems.receipt_disk', 'local');

        if (app()->environment('production') && in_array($configured, ['public', 'r2'], true)) {
            return 'local';
        }

        return $configured !== '' ? $configured : 'local';
    }

    public static function url(?string $path, ?string $disk = null): ?string
    {
        if ($path === null || trim($path) === '') {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        $resolvedDisk = $disk ?? self::catalogDisk();

        if ($resolvedDisk === 'r2') {
            $baseUrl = rtrim((string) config('filesystems.disks.r2.url', 'https://media.karimasyari.com'), '/');

            return $baseUrl.'/'.ltrim($path, '/');
        }

        return Storage::disk($resolvedDisk)->url($path);
    }
}

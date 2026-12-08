<?php

namespace App\Services\Media;

use enshrined\svgSanitize\Sanitizer;
use RuntimeException;

/**
 * Rewrites SVG markup before it reaches a public disk.
 *
 * SVG is executable markup, so a raw upload is a stored-XSS vector. Every
 * upload path must pass through here: scripting, event handlers, foreign
 * content and remote references are stripped, and anything the sanitizer
 * cannot parse is rejected instead of stored as-is.
 */
final class SvgSanitizer
{
    public const string MIME = 'image/svg+xml';

    /**
     * @throws RuntimeException when the markup cannot be sanitized
     */
    public function sanitize(string $dirty): string
    {
        $sanitizer = new Sanitizer;
        $sanitizer->removeRemoteReferences(true);
        $sanitizer->minify(true);

        $clean = $sanitizer->sanitize($dirty);

        if (! is_string($clean) || trim($clean) === '') {
            throw new RuntimeException('File SVG tidak valid atau mengandung konten yang tidak diizinkan.');
        }

        return $clean;
    }
}

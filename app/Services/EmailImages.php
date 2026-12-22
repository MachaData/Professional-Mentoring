<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;

/**
 * Makes images in email bodies render reliably in the recipient's inbox.
 *
 * The rich editor stores each inline image as <img data-id="{path}" src="{url}">,
 * where {url} is frozen at save time (from APP_URL, or a short-lived Livewire
 * preview URL for images that were never saved). Those URLs break when APP_URL
 * changes or the temporary link expires. Here every image that lives on the
 * "public" disk gets a fresh, absolute URL served by the storage.public route,
 * and a fluid style so it never overflows narrow mail clients.
 */
class EmailImages
{
    /** Absolute public URL of a file on the "public" disk. */
    public static function url(string $path): string
    {
        return route('storage.public', ['path' => ltrim($path, '/')]);
    }

    /** Rewrite every <img> in an HTML fragment to a stable, absolute src. */
    public static function normalize(string $html): string
    {
        if (stripos($html, '<img') === false) {
            return $html;
        }

        return (string) preg_replace_callback('/<img\b[^>]*>/i', function (array $m): string {
            $tag = $m[0];

            $path = self::attr($tag, 'data-id') ?: self::pathFromUrl(self::attr($tag, 'src'));

            if ($path && ! str_contains($path, '..') && Storage::disk('public')->exists($path)) {
                $tag = self::setAttr($tag, 'src', self::url($path));
            }

            $style = rtrim((string) self::attr($tag, 'style'), "; \t");
            $style = preg_replace('/(^|;)\s*height\s*:[^;]*/i', '$1', $style);
            $style = trim($style.';max-width:100%;height:auto;border:0;', '; ').';';

            return self::setAttr($tag, 'style', $style);
        }, $html);
    }

    /** Path on the public disk for a /storage/... URL (any host), else null. */
    private static function pathFromUrl(?string $src): ?string
    {
        if (! $src) {
            return null;
        }

        $urlPath = (string) parse_url(html_entity_decode($src), PHP_URL_PATH);

        return str_starts_with($urlPath, '/storage/')
            ? rawurldecode(substr($urlPath, strlen('/storage/')))
            : null;
    }

    private static function attr(string $tag, string $name): ?string
    {
        return preg_match('/\s'.preg_quote($name, '/').'\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $tag, $m)
            ? html_entity_decode(($m[2] ?? '') !== '' ? $m[2] : ($m[3] ?? ''))
            : null;
    }

    private static function setAttr(string $tag, string $name, string $value): string
    {
        $pair = $name.'="'.e($value).'"';
        $pattern = '/\s'.preg_quote($name, '/').'\s*=\s*("[^"]*"|\'[^\']*\')/i';

        return preg_match($pattern, $tag)
            ? (string) preg_replace($pattern, ' '.str_replace(['\\', '$'], ['\\\\', '\\$'], $pair), $tag, 1)
            : (string) preg_replace('/^<img\b/i', '<img '.str_replace(['\\', '$'], ['\\\\', '\\$'], $pair), $tag, 1);
    }
}

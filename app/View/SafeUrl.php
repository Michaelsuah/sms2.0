<?php

declare(strict_types=1);

namespace App\View;

/**
 * Link targets for x-alt components (security review SEC9-06). Only relative URLs ("/…", "?…", "#…", "path") and
 * absolute http(s) URLs are allowed; anything else (javascript:, data:, vbscript:, protocol-relative "//host", or a
 * value with control characters) becomes null, and the component then renders no link. Escaping alone does not stop
 * a javascript: URL from running, so every href a component receives goes through here.
 */
final class SafeUrl
{
    public static function href(mixed $url): ?string
    {
        if (! is_string($url)) {
            return null;
        }

        $url = trim($url);
        if ($url === '' || preg_match('/[\x00-\x1F\x7F\\\\]/', $url) === 1 || str_starts_with($url, '//')) {
            return null;
        }

        if (preg_match('/^[a-z][a-z0-9+.\-]*:/i', $url) === 1) {
            return preg_match('#^https?://[^\s/]#i', $url) === 1 ? $url : null;
        }

        return $url;
    }
}

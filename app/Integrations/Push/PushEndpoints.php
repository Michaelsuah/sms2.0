<?php

declare(strict_types=1);

namespace App\Integrations\Push;

/**
 * Which push endpoints the server will ever call (security review H1, Prompt 18): a subscription endpoint is a URL the
 * browser gives us and the worker later POSTs to, so an arbitrary URL would let a signed-in user make the server call
 * internal hosts (SSRF). Only HTTPS on port 443, no user information, a host name (never an IP literal) and a host of
 * a browser push service listed in alt.push.allowed_hosts ("*." allows sub-domains). Checked when a subscription is
 * stored and again before each send. [IMPL-REC] list, reviewed when push delivery is completed (Prompt 30).
 */
final class PushEndpoints
{
    public static function allowed(string $endpoint): bool
    {
        $parts = parse_url($endpoint);
        if (! is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        if (isset($parts['port']) && (int) $parts['port'] !== 443) {
            return false;
        }
        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));
        if ($host === '' || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false || preg_match('/^[a-z0-9.-]+$/', $host) !== 1) {
            return false;
        }
        foreach ((array) config('alt.push.allowed_hosts', []) as $allowed) {
            $allowed = strtolower((string) $allowed);
            if (str_starts_with($allowed, '*.') ? str_ends_with($host, substr($allowed, 1)) : $host === $allowed) {
                return true;
            }
        }

        return false;
    }
}

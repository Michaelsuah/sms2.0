<?php

declare(strict_types=1);

namespace App\Modules\Identity\Devices;

use App\Modules\Identity\Support\UserAgentSummary;

/**
 * What a client reports about its installation at sign-in (§14.6.1): the random installation ID it created and
 * keeps in local storage, whether it runs as an installed PWA or in the browser, and its app version. Device type,
 * OS and browser come from the User-Agent header, reduced to major versions. Nothing else is accepted: no hardware
 * identifiers, phone numbers, contacts or location.
 */
final readonly class DeviceInfo
{
    private const UUID_V4 = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    private function __construct(
        public string $installationId,
        public string $mode,
        public ?string $appVersion,
        public UserAgentSummary $agent,
    ) {}

    /** Null when the installation ID is not a UUID v4 (the client must create one before signing in). */
    public static function from(?string $installationId, ?string $mode, ?string $appVersion, ?string $userAgent): ?self
    {
        $installationId = strtolower(trim((string) $installationId));

        if (preg_match(self::UUID_V4, $installationId) !== 1) {
            return null;
        }

        $appVersion = $appVersion !== null && preg_match('/^[0-9A-Za-z.+-]{1,32}$/', $appVersion) === 1 ? $appVersion : null;

        return new self($installationId, $mode === 'pwa' ? 'pwa' : 'browser', $appVersion, UserAgentSummary::parse($userAgent));
    }
}

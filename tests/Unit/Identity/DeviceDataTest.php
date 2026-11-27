<?php

declare(strict_types=1);

use App\Modules\Identity\Devices\DeviceInfo;
use App\Modules\Identity\Support\UserAgentSummary;

// §14.6.1: only device type, OS and browser with major versions are derived from the User-Agent.

test('user agents are reduced to device type, OS and browser major versions', function (string $ua, string $label) {
    expect(UserAgentSummary::parse($ua)->label())->toBe($label);
})->with([
    ['Mozilla/5.0 (Linux; Android 14; SM-A145F) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.6367.82 Mobile Safari/537.36', 'Chrome 124 on Android 14 (phone)'],
    ['Mozilla/5.0 (Linux; Android 13; Tab A8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36', 'Chrome 120 on Android 13 (tablet)'],
    ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Mobile/15E148 Safari/604.1', 'Safari 17 on iOS 17 (phone)'],
    ['Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:125.0) Gecko/20100101 Firefox/125.0', 'Firefox 125 on Windows 10 (desktop)'],
    ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36 Edg/124.0', 'Edge 124 on Windows 10 (desktop)'],
    ['', 'Unknown browser on unknown system (unknown)'],
]);

test('device info accepts only a UUID v4 installation ID and two modes', function () {
    expect(DeviceInfo::from('1b9d6bcd-bbfd-4b2d-9b5d-ab8dfbbd4bed', 'pwa', '2.0.1', null)?->mode)->toBe('pwa')
        ->and(DeviceInfo::from('1B9D6BCD-BBFD-4B2D-9B5D-AB8DFBBD4BED', 'anything', null, null)?->mode)->toBe('browser')
        ->and(DeviceInfo::from('1b9d6bcd-bbfd-1b2d-9b5d-ab8dfbbd4bed', 'pwa', null, null))->toBeNull()
        ->and(DeviceInfo::from(null, null, null, null))->toBeNull()
        ->and(DeviceInfo::from('1b9d6bcd-bbfd-4b2d-9b5d-ab8dfbbd4bed', 'pwa', '<script>', null)?->appVersion)->toBeNull();
});

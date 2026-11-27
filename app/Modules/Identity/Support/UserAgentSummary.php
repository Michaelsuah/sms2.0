<?php

declare(strict_types=1);

namespace App\Modules\Identity\Support;

/**
 * A coarse summary of a User-Agent string (§14.6.1: device type, OS and version, browser and version). Only major
 * versions are kept; the raw string is never stored.
 */
final readonly class UserAgentSummary
{
    public function __construct(
        public string $deviceType,
        public ?string $osName,
        public ?string $osVersion,
        public ?string $browserName,
        public ?string $browserVersion,
    ) {}

    public static function parse(?string $userAgent): self
    {
        $ua = (string) $userAgent;

        $os = match (true) {
            preg_match('/Android (\d+)/', $ua, $m) === 1 => ['Android', $m[1]],
            preg_match('/(?:iPhone|iPad|CPU) OS (\d+)/', $ua, $m) === 1 => ['iOS', $m[1]],
            preg_match('/Windows NT (\d+)/', $ua, $m) === 1 => ['Windows', $m[1]],
            preg_match('/Mac OS X (\d+)/', $ua, $m) === 1 => ['macOS', $m[1]],
            str_contains($ua, 'CrOS') => ['ChromeOS', null],
            str_contains($ua, 'Linux') => ['Linux', null],
            default => [null, null],
        };

        $browser = match (true) {
            preg_match('/Edg(?:A|iOS)?\/(\d+)/', $ua, $m) === 1 => ['Edge', $m[1]],
            preg_match('/OPR\/(\d+)/', $ua, $m) === 1 => ['Opera', $m[1]],
            preg_match('/SamsungBrowser\/(\d+)/', $ua, $m) === 1 => ['Samsung Internet', $m[1]],
            preg_match('/Firefox\/(\d+)/', $ua, $m) === 1 => ['Firefox', $m[1]],
            preg_match('/(?:Chrome|CriOS)\/(\d+)/', $ua, $m) === 1 => ['Chrome', $m[1]],
            preg_match('/Version\/(\d+).*Safari/', $ua, $m) === 1 => ['Safari', $m[1]],
            default => [null, null],
        };

        $type = match (true) {
            $ua === '' => 'unknown',
            str_contains($ua, 'iPad') || str_contains($ua, 'Tablet') || (str_contains($ua, 'Android') && ! str_contains($ua, 'Mobile')) => 'tablet',
            str_contains($ua, 'Mobi') || str_contains($ua, 'iPhone') => 'phone',
            default => 'desktop',
        };

        return new self($type, $os[0], $os[1], $browser[0], $browser[1]);
    }

    /** "Chrome 120 on Android 14 (phone)", at most 120 characters. */
    public function label(): string
    {
        $browser = trim(($this->browserName ?? 'Unknown browser').' '.($this->browserVersion ?? ''));
        $os = trim(($this->osName ?? 'unknown system').' '.($this->osVersion ?? ''));

        return mb_substr("{$browser} on {$os} ({$this->deviceType})", 0, 120);
    }
}

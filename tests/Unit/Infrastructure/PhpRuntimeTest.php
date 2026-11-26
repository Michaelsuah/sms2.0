<?php

declare(strict_types=1);

// The app image (Alpine since Prompt 03, ADR 0003) provides the extensions and ICU data the application relies on.
// Code review S-7: Alpine ships English-only ICU data unless icu-data-full is installed.

test('the required PHP extensions are loaded', function (string $extension) {
    expect(extension_loaded($extension))->toBeTrue();
})->with(['pdo_mysql', 'intl', 'zip', 'gd', 'bcmath', 'Zend OPcache', 'pcntl', 'exif', 'redis', 'mbstring']);

test('ICU has full locale data, including Liberian English and non-English locales', function () {
    $locales = ResourceBundle::getLocales('');

    expect($locales)->toContain('en_LR', 'fr', 'ar')
        ->and(Locale::getDisplayRegion('en_LR', 'en'))->toBe('Liberia')
        ->and(Locale::getDisplayRegion('fr_FR', 'fr'))->toBe('France');
});

test('dates format in Liberian time (Africa/Monrovia, UTC+0 without daylight saving)', function () {
    $formatter = new IntlDateFormatter('en_LR', IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'Africa/Monrovia', null, 'yyyy-MM-dd HH:mm xxx');

    expect($formatter->format(new DateTimeImmutable('2026-07-01 12:00:00', new DateTimeZone('UTC'))))->toBe('2026-07-01 12:00 +00:00');
});

test('decimal arithmetic for money is available (bcmath)', function () {
    expect(bcadd('0.10', '0.20', 2))->toBe('0.30');
});

<?php

declare(strict_types=1);
use Symfony\Component\Finder\Finder;

// Contrast check (Prompt 09 §12, AC4, §30.5 "sufficient color contrast", WCAG 2.2 AA). Reads the colour tokens from
// resources/css/app.css and checks every text/background pair the components use: 4.5:1 for text, 3:1 for
// control borders and focus indicators (WCAG 1.4.3, 1.4.11).

/** @return array<string, string> token => #rrggbb */
function colourTokens(): array
{
    preg_match_all('/--color-([a-z0-9-]+):\s*(#[0-9a-f]{6})\s*;/i', (string) file_get_contents(dirname(__DIR__, 3).'/resources/css/app.css'), $m, PREG_SET_ORDER);

    return collect($m)->mapWithKeys(fn ($x) => [$x[1] => strtolower($x[2])])->all();
}

function luminance(string $hex): float
{
    $c = array_map(fn ($i) => hexdec(substr($hex, $i, 2)) / 255, [1, 3, 5]);
    $c = array_map(fn ($v) => $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, $c);

    return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
}

function contrast(string $a, string $b): float
{
    [$hi, $lo] = [max(luminance($a), luminance($b)), min(luminance($a), luminance($b))];

    return ($hi + 0.05) / ($lo + 0.05);
}

test('text pairs used by the components reach 4.5:1', function (string $fg, string $bg) {
    $t = colourTokens() + ['white' => '#ffffff'];
    expect($t)->toHaveKeys([$fg, $bg]);
    expect(contrast($t[$fg], $t[$bg]))->toBeGreaterThanOrEqual(4.5, "{$fg} on {$bg}");
})->with([
    ['ink', 'surface'], ['ink', 'canvas'], ['ink-muted', 'surface'], ['ink-muted', 'canvas'], ['ink-muted', 'neutral-bg'],
    ['brand-700', 'surface'], ['brand-800', 'brand-50'], ['brand-900', 'brand-50'], ['white', 'brand-700'], ['white', 'brand-800'],
    ['brand-200', 'brand-950'], ['brand-50', 'brand-950'], ['white', 'brand-950'],
    ['success-fg', 'success-bg'], ['warning-fg', 'warning-bg'], ['danger-fg', 'danger-bg'], ['info-fg', 'info-bg'], ['neutral-fg', 'neutral-bg'],
    ['success-fg', 'surface'], ['warning-fg', 'surface'], ['danger-fg', 'surface'], ['info-fg', 'surface'], ['white', 'danger-fg'],
]);

test('control borders and the focus outline reach 3:1 against their background', function (string $fg, string $bg) {
    $t = colourTokens();
    expect(contrast($t[$fg], $t[$bg]))->toBeGreaterThanOrEqual(3.0, "{$fg} on {$bg}");
})->with([
    ['line-strong', 'surface'], ['brand-700', 'surface'], ['brand-700', 'canvas'], ['danger-line', 'surface'],
    ['success-line', 'surface'], ['warning-line', 'surface'], ['info-line', 'surface'], ['neutral-line', 'surface'],
]);

test('the base font size is 16px and no text is set below 14px', function () {
    $css = (string) file_get_contents(dirname(__DIR__, 3).'/resources/css/app.css');
    expect($css)->toContain('font-size: 100%');

    foreach (Finder::create()->files()->name('*.blade.php')->in(dirname(__DIR__, 3).'/resources/views/components/alt') as $file) {
        expect($file->getContents())->not->toMatch('/\btext-(xs|\[1[0-3]px\])\b/', $file->getRelativePathname());
    }
});

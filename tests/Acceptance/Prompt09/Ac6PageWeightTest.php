<?php

declare(strict_types=1);
use App\Modules\Dashboard\Livewire\SetupChecklistWidget;
use Livewire\Attributes\Lazy;
use Symfony\Component\Finder\Finder;

// AC6: page-weight budgets are met or measured and recorded (Prompt 09 task 7, §24.1): initial JS+CSS ≤ 200 KB gzipped
// on signed-in pages and ≤ 100 KB on public pages. Measured here from the production build (gzip level 9, like the
// web server's static compression) and in the browser by tests/e2e/ui/page-weight.spec.ts; results recorded in
// docs/evidence/PROMPT_09/page-weight.md.

function gzipSize(string $path): int
{
    return strlen((string) gzencode((string) file_get_contents($path), 9));
}

/** @return array{signed_in: int, public: int} */
function initialWeights(): array
{
    $manifest = json_decode((string) file_get_contents(public_path('build/manifest.json')), true, flags: JSON_THROW_ON_ERROR);
    $css = gzipSize(public_path('build/'.$manifest['resources/css/app.css']['file']));
    $js = gzipSize(public_path('build/'.$manifest['resources/js/app.js']['file']));
    $livewire = gzipSize(base_path('vendor/livewire/livewire/dist/livewire.min.js'));

    return ['signed_in' => $css + $js + $livewire, 'public' => $css];
}

test('AC6: signed-in pages load at most 200 KB of gzipped JS and CSS at first', function () {
    expect(initialWeights()['signed_in'])->toBeLessThanOrEqual(200 * 1024);
});

test('AC6: public pages load at most 100 KB of gzipped JS and CSS, and no Livewire', function () {
    expect(initialWeights()['public'])->toBeLessThanOrEqual(100 * 1024)
        ->and((string) file_get_contents(resource_path('views/components/alt/layout/public.blade.php')))->not->toContain('livewire')->not->toContain('app.js');
});

test('AC6: SweetAlert2 is not in the initial bundle (loaded on first confirmation)', function () {
    $manifest = json_decode((string) file_get_contents(public_path('build/manifest.json')), true, flags: JSON_THROW_ON_ERROR);
    $entry = $manifest['resources/js/app.js'];
    expect($entry['imports'] ?? [])->toBe([])->and($entry['dynamicImports'] ?? [])->not->toBeEmpty()
        ->and((string) file_get_contents(public_path('build/'.$entry['file'])))->not->toContain('swal2-container');
});

test('AC6: no autoplay media and lazy widgets (§24.1)', function () {
    foreach (Finder::create()->files()->name('*.blade.php')->in(resource_path('views')) as $file) {
        expect($file->getContents())->not->toContain('autoplay');
    }
    expect((new ReflectionClass(SetupChecklistWidget::class))->getAttributes(Lazy::class))->not->toBeEmpty();
});

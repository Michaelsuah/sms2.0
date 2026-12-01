<?php

declare(strict_types=1);

use App\Http\Controllers\Dev\ComponentGalleryController;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// Component gallery (Prompt 09 task 9) and friendly error pages (task 6, SEC-09, §30.3).

test('the gallery renders every component family in the testing environment', function () {
    $html = $this->get('/dev/components')->assertOk()->getContent();

    foreach (['buttons', 'status', 'cards', 'forms', 'field-error', 'overlays', 'table', 'progress', 'empty', 'icons'] as $section) {
        expect($html)->toContain('data-gallery="'.$section.'"');
    }
    expect($html)->toContain('Enter the phone number with 10 digits')->toContain('data-setup-checklist')->toContain('Coming in Prompt');
});

test('the gallery exists only in local and testing: elsewhere it is refused', function () {
    app()->detectEnvironment(fn () => 'production');
    try {
        expect(ComponentGalleryController::enabled())->toBeFalse();
        expect(fn () => app(ComponentGalleryController::class)())->toThrow(NotFoundHttpException::class);
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }
    expect(Route::has('dev.components'))->toBeTrue(); // registered here because this is "testing"
});

test('the gallery route is registered only behind the environment check', function () {
    $source = (string) file_get_contents(base_path('routes/web.php'));
    expect($source)->toMatch('/if \(ComponentGalleryController::enabled\(\)\) \{\s*Route::get\(\'\/dev\/components\'/');
});

test('error pages are plain language, self-contained and show an icon', function (int $status, string $title) {
    $html = view("errors.{$status}")->render();
    expect($html)->toContain($title)->toContain('data-error-page')->toContain('<svg')->toContain('Go to the home page')
        ->not->toContain('/build/')->not->toContain('<script')->not->toContain('Exception');
})->with([[403, 'You do not have access'], [404, 'Page not found'], [419, 'This page has expired'], [429, 'Too many attempts'], [500, 'Something went wrong'], [503, 'Down for maintenance']]);

test('the server error page shows the reference number when there is one', function () {
    expect(view('errors.500', ['reference' => 'ERR-ABCDEFGHJK'])->render())->toContain('Reference number')->toContain('ERR-ABCDEFGHJK');
    expect(view('errors.500')->render())->not->toContain('Reference number');
});

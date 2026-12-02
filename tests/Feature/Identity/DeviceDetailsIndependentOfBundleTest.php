<?php

declare(strict_types=1);

// Regression (§14.6.1, AUT-04): "Your browser did not send its device details" appeared whenever the JavaScript bundle
// could not load (page opened as localhost while Vite allowed only 127.0.0.1, Vite dev server stopped, stale
// public/hot). window.altDevice now comes from the static same-origin file public/js/device.js, loaded as a classic
// script in <head> before the bundle, on every sign-in page.
// The browser test tests/e2e/auth-mfa.spec.ts blocks the bundle and signs in.

test('every sign-in page loads the device script before the JavaScript bundle', function (string $uri) {
    $html = $this->get($uri)->assertOk()->getContent();

    $inline = strpos($html, '/js/device.js?v=');
    $bundle = strpos($html, 'resources/js/app.js') ?: strpos($html, '/build/assets/app');

    expect($inline)->toBeInt()
        ->and($bundle)->toBeInt()
        ->and($inline)->toBeLessThan($bundle)
        // The form reads the details at start-up and again just before submitting.
        ->and($html)->toContain('x-on:submit.capture="device()"');
})->with(['/platform/login', '/governance/login', '/school/login']);

test('the static device script defines window.altDevice, and the bundle module no longer creates it (one source)', function () {
    $static = (string) file_get_contents(public_path('js/device.js'));
    expect($static)->toContain('window.altDevice = {')->toContain("var KEY = 'alt.installation_id';");

    $module = (string) file_get_contents(base_path('resources/js/device.js'));

    expect($module)->toContain('export const altDevice = window.altDevice;')
        ->and($module)->not->toContain('getRandomValues');
});

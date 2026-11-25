<?php

// Prompt 00 AC2 (application side). The same checks through the real Nginx container are in bin/verify-stack.sh.

test('AC2: /up returns 200', function () {
    $this->get('/up')->assertOk();
});

test('AC2: the welcome page loads with built Vite assets', function () {
    $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true, flags: JSON_THROW_ON_ERROR);
    $css = $manifest['resources/css/app.css']['file'];

    expect(public_path("build/{$css}"))->toBeFile();

    $this->get('/')
        ->assertOk()
        ->assertSee('<title>AfroLandTech SMS 2.0 — development</title>', false)
        ->assertSee("build/{$css}", false);
});

<?php

declare(strict_types=1);

// AC4: axe shows 0 serious/critical issues; keyboard and contrast tests pass (§30.5, §24.1, UI-03).
// The browser part runs in Playwright (`make e2e`): tests/e2e/ui/accessibility.spec.ts (axe on the gallery, sign-in,
// dashboard and error pages, desktop and 360 px) and tests/e2e/ui/keyboard.spec.ts (modal focus trap and restore,
// table row navigation, tabs). The contrast check is tests/Unit/Ui/ContrastTokensTest.php. This test makes sure the
// gates exist and are wired, so none can be dropped silently.

test('AC4: the browser accessibility and keyboard gates exist and use the serious/critical axe gate', function () {
    $a11y = (string) file_get_contents(base_path('tests/e2e/ui/accessibility.spec.ts'));
    $keys = (string) file_get_contents(base_path('tests/e2e/ui/keyboard.spec.ts'));

    expect($a11y)->toContain('expectNoSeriousA11yViolations')->toContain('/dev/components')->toContain('AC4')
        ->and($keys)->toContain('focus')->toContain('Escape')->toContain('ArrowDown')->toContain('AC4');
});

test('AC4: the contrast check covers every status colour pair', function () {
    $contrast = (string) file_get_contents(base_path('tests/Unit/Ui/ContrastTokensTest.php'));
    foreach (['success', 'warning', 'danger', 'info', 'neutral'] as $status) {
        expect($contrast)->toContain("['{$status}-fg', '{$status}-bg']");
    }
});

test('AC4: focus is always visible and motion can be reduced', function () {
    $css = (string) file_get_contents(resource_path('css/app.css'));
    expect($css)->toContain(':focus-visible')->toContain('outline: 3px solid')->toContain('prefers-reduced-motion');
});

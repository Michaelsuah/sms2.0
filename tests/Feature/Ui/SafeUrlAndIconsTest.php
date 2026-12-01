<?php

declare(strict_types=1);

use App\Modules\Authorization\Menus\DomainMenu;
use App\Modules\Dashboard\Widgets\WidgetRegistry;
use App\View\Components\Alt\Icon;
use App\View\SafeUrl;
use Illuminate\Support\Facades\Blade;

// SEC9-06: component links accept only relative and http(s) URLs. Code review S6: every icon named by a menu item or
// a widget exists, so a typo can never break a whole domain's pages.

test('safe URLs: relative and http(s) pass, script and data URLs do not', function (mixed $url, ?string $expected) {
    expect(SafeUrl::href($url))->toBe($expected);
})->with([
    ['/school/features', '/school/features'], ['?page=2', '?page=2'], ['#main', '#main'], ['students/1', 'students/1'],
    ['https://example.org/a', 'https://example.org/a'], ['HTTP://example.org', 'HTTP://example.org'],
    ['javascript:alert(1)', null], [' JaVaScRiPt:alert(1)', null], ["java\tscript:alert(1)", null], ['data:text/html,x', null],
    ['vbscript:x', null], ['//evil.example', null], ['http:/x', null], ['', null], [null, null], [['x'], null], ['\\\\evil', null],
]);

test('components drop unsafe links instead of rendering them', function () {
    expect(Blade::render('<x-alt.button href="javascript:alert(1)">Go</x-alt.button>'))->not->toContain('javascript:')->toContain('<button');
    expect(Blade::render('<x-alt.dropdown-item href="javascript:alert(1)">Go</x-alt.dropdown-item>'))->not->toContain('javascript:');
    expect(Blade::render('<x-alt.stat-card label="A" value="1" href="data:text/html,x" />'))->not->toContain('data:text');
    expect(Blade::render('<x-alt.breadcrumbs :items="[[\'Home\', \'javascript:alert(1)\'], [\'Here\', null]]" />'))->not->toContain('javascript:');
});

test('every icon named by a menu item or a widget exists', function () {
    $menu = (new ReflectionProperty(DomainMenu::class, 'items'))->getValue(app(DomainMenu::class));
    foreach ($menu as $item) {
        expect($item->icon === null || Icon::exists($item->icon))->toBeTrue("menu {$item->route}: {$item->icon}");
    }
    foreach (app(WidgetRegistry::class)->all() as $widget) {
        expect(Icon::exists($widget->icon))->toBeTrue("widget {$widget->key}: {$widget->icon}");
    }
});

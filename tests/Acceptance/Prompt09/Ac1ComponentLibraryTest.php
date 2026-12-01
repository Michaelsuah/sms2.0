<?php

declare(strict_types=1);
use App\Livewire\Ui\DataTable;
use App\View\Components\Alt\Icon;

// AC1: the component library covers the §30.1–§30.4 elements and is documented (UI-01, UI-02, UI-03).

const P09_COMPONENTS = [
    // §30.1 component system: navigation, dashboards, buttons, forms, cards, tables, dropdowns, modals, notifications,
    // status badges, empty states; Prompt 09 task 3 adds the rest.
    'layout.app', 'layout.public', 'layout.auth', 'layout.print', 'nav.sidebar', 'nav.topbar', 'nav.domain-switcher', 'nav.menu',
    'breadcrumbs', 'page-header', 'card', 'stat-card', 'field.index', 'field.input', 'field.select', 'field.select-search', 'field.date',
    'field.money', 'field.file', 'field.textarea', 'field.checkbox', 'field.choice-group', 'tabs', 'tab-panel', 'dropdown', 'dropdown-item',
    'modal', 'drawer', 'badge', 'alert', 'empty-state', 'skeleton', 'pagination', 'stepper', 'timeline', 'icon', 'confirm', 'toasts',
    'setup-checklist', 'dashboard.widget', 'dashboard.placeholder', 'button',
];

test('AC1: every component of §30.1–§30.4 and task 3 exists', function () {
    foreach (P09_COMPONENTS as $name) {
        expect(resource_path('views/components/alt/'.str_replace('.', '/', $name).'.blade.php'))->toBeFile();
    }
    expect(resource_path('views/livewire/ui/data-table.blade.php'))->toBeFile()
        ->and(class_exists(DataTable::class))->toBeTrue()
        ->and(class_exists(Icon::class))->toBeTrue();
});

test('AC1: the library is documented: tokens, every component, dashboards, ADR 0012', function () {
    expect(base_path('docs/design/tokens.md'))->toBeFile()->and(base_path('docs/adr/0012-ui-components.md'))->toBeFile()
        ->and(base_path('docs/design/dashboards.md'))->toBeFile();

    $doc = (string) file_get_contents(base_path('docs/design/components.md'));
    foreach (P09_COMPONENTS as $name) {
        $tag = 'x-alt.'.preg_replace('/\.index$/', '', $name);
        expect($doc)->toContain($tag);
    }
    expect($doc)->toContain('DataTable');
});

test('AC1: confirmations use SweetAlert2 and end in a server call; toasts are bound to Livewire events', function () {
    $confirm = (string) file_get_contents(resource_path('js/ui/confirm.js'));
    $toast = (string) file_get_contents(resource_path('js/ui/toast.js'));
    expect($confirm)->toContain("import('sweetalert2/dist/sweetalert2.esm.js')")->toContain('$wire.call(')->toContain('requestSubmit')
        ->and($toast)->toContain('alt-toast')
        ->and((string) file_get_contents(base_path('app/Livewire/Ui/Toasts.php')))->toContain("dispatch('alt-toast'");
});

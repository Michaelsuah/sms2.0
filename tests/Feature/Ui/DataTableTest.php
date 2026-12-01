<?php

declare(strict_types=1);

use App\Livewire\Ui\DataTable;
use App\Livewire\Ui\Gallery\DemoTable;
use Livewire\Livewire;
use Tests\Fixtures\Ui\PlainTable;

// The Livewire table base (§30.1 tables, UI-02): debounced search, validated sort and filters, pagination, selection,
// bulk actions that fail closed, card view below md, helpful empty state; the search never goes to the URL.

test('search filters rows and resets the page and selection', function () {
    Livewire::test(DemoTable::class)->assertSee('Paynesville Community')->set('selected', ['demo-01'])
        ->set('search', 'Gbarnga')->assertSee('Gbarnga Central')->assertDontSee('Kakata Rural')->assertSet('selected', []);
});

test('search and filters show the "no match" empty state with a way back', function () {
    Livewire::test(DemoTable::class)->set('search', 'zzzz-no-school')->assertSee('No schools match your search')->assertSee('Clear search and filters')
        ->call('clearFilters')->assertSet('search', '')->assertSee('Paynesville Community');
});

test('sort accepts only declared sortable columns and toggles direction', function () {
    Livewire::test(DemoTable::class)->call('sort', 'students')->assertSet('sortBy', 'students')->assertSet('sortDirection', 'asc')
        ->call('sort', 'students')->assertSet('sortDirection', 'desc')
        ->call('sort', 'status')->assertSet('sortBy', 'students')          // not sortable
        ->call('sort', 'name; DROP TABLE x')->assertSet('sortBy', 'students');
});

test('the phone sort select accepts only declared sortable columns', function () {
    Livewire::test(DemoTable::class)->set('sortChoice', 'students:desc')->assertSet('sortBy', 'students')->assertSet('sortDirection', 'desc')
        ->assertSeeHtml('data-table-sort-select')
        ->set('sortChoice', 'status:asc')->assertSet('sortBy', null)->assertSet('sortChoice', '')
        ->set('sortChoice', 'name;drop:asc')->assertSet('sortBy', null);
});

test('a filter value outside the declared options is ignored', function () {
    Livewire::test(DemoTable::class)->set('filters.county', 'Atlantis')->assertSee('Paynesville Community')
        ->set('filters.county', 'Bong')->assertSee("St. Teresa's Catholic High School")->assertDontSee('Gbarnga Central High School');
});

test('rows per page accepts only the offered sizes', function () {
    Livewire::test(DemoTable::class)->set('perPage', 1000)->assertSet('perPage', 15)->set('perPage', 25)->assertSet('perPage', 25);
});

test('pagination moves between pages and says where you are', function () {
    Livewire::test(DemoTable::class)->assertSeeHtml('Page <span class="font-semibold text-ink">1</span> of <span class="font-semibold text-ink">3</span>')
        ->call('nextPage')->assertSeeHtml('Page <span class="font-semibold text-ink">2</span> of')->assertSee('42 records');
});

test('select all on the page takes ids from the server, not the browser', function () {
    $table = Livewire::test(DemoTable::class)->call('togglePage');
    expect($table->get('selected'))->toHaveCount(15)->each->toStartWith('demo-');
    $table->call('togglePage')->assertSet('selected', []);
});

test('bulk actions: nothing selected warns; selected rows run and raise a success toast', function () {
    Livewire::test(DemoTable::class)->call('runBulk', 'review')->assertDispatched('alt-toast', type: 'warning')
        ->set('selected', ['demo-01', 'demo-02', 'not-a-school'])->call('runBulk', 'review')
        ->assertDispatched('alt-toast', type: 'success', message: '2 demo schools marked as reviewed (demonstration only).')
        ->assertSet('selected', []);
});

test('an unknown bulk action does nothing', function () {
    Livewire::test(DemoTable::class)->set('selected', ['demo-01'])->call('runBulk', 'drop')->assertNotDispatched('alt-toast')->assertSet('selected', ['demo-01']);
});

test('bulk actions fail closed when the table does not authorize them (and it has no writable feature)', function () {
    Livewire::test(PlainTable::class)->set('selected', ['r1'])->call('runBulk', 'delete')->assertForbidden();
});

test('a table authorizes on every request, not only on mount (SEC9-02)', function () {
    PlainTable::$allowed = true;
    $table = Livewire::test(PlainTable::class)->assertOk();
    PlainTable::$allowed = false;
    try {
        $table->set('search', 'x')->assertForbidden();
    } finally {
        PlainTable::$allowed = true;
    }
});

test('the table renders a table from md up and cards below, with a caption and sortable headers', function () {
    Livewire::test(DemoTable::class)->assertSeeHtml('<caption class="sr-only">')->assertSeeHtml('data-table-cards')
        ->assertSeeHtml('aria-sort="none"')->assertSeeHtml('data-table-row')->assertSeeHtml('wire:model.live.debounce.400ms="search"');
});

test('the search box is not bound to the URL (no personal data in URLs, §24)', function () {
    $reflection = new ReflectionProperty(DataTable::class, 'search');
    expect($reflection->getAttributes(Livewire\Attributes\Url::class))->toBe([]);
});

test('the demo table refuses to run outside the gallery environments, on mount and on later requests', function () {
    $table = Livewire::test(DemoTable::class)->assertOk();
    app()->detectEnvironment(fn () => 'production');
    try {
        Livewire::test(DemoTable::class)->assertForbidden();
        $table->call('sort', 'name')->assertForbidden();
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }
});

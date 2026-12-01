<?php

declare(strict_types=1);

use App\View\Components\Alt\Icon;
use App\View\Shell\Shell;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

// Component render tests (Prompt 09 §12, UI-02, UI-03, §30.1–§30.5): each x-alt component renders its accessible
// structure; statuses always carry text and an icon; fields show "required", help and errors next to the field.

function render(string $blade, array $data = []): string
{
    return Blade::render($blade, $data);
}

test('icons are inline Lucide SVGs, decorative unless labelled; unknown names fail loudly', function () {
    $html = render('<x-alt.icon name="school" />');
    expect($html)->toContain('<svg')->toContain('aria-hidden="true"')->toContain('data-icon="school"')->not->toContain('<script');

    expect(render('<x-alt.icon name="x" label="Close" />'))->toContain('role="img"')->toContain('aria-label="Close"')->toContain('<title>Close</title>');
    expect(fn () => render('<x-alt.icon name="../../etc/passwd" />'))->toThrow(Exception::class);
    expect(Icon::available())->toContain('school', 'x', 'circle-check')->and(is_file(resource_path('icons/lucide/LICENSE')))->toBeTrue();
});

test('buttons have a 44px target, a type, and become links with href', function () {
    expect(render('<x-alt.button>Save</x-alt.button>'))->toContain('<button type="button"')->toContain('min-h-touch')->toContain('Save');
    expect(render('<x-alt.button type="submit" variant="danger">Delete</x-alt.button>'))->toContain('type="submit"')->toContain('bg-danger-fg');
    expect(render('<x-alt.button href="/x" icon="plus">Add</x-alt.button>'))->toContain('<a href="/x"')->toContain('data-icon="plus"');
});

test('status badges carry text and an icon for every status (never colour only, §30.5)', function (string $status) {
    $html = render('<x-alt.badge status="'.$status.'">Label</x-alt.badge>');
    expect($html)->toContain('data-status="'.$status.'"')->toContain('<svg')->toContain('Label');
})->with(['success', 'warning', 'danger', 'info', 'neutral']);

test('alerts announce problems at once and confirmations politely', function () {
    expect(render('<x-alt.alert type="danger" title="Problem">Bad</x-alt.alert>'))->toContain('role="alert"')->toContain('Problem');
    expect(render('<x-alt.alert type="success">Saved</x-alt.alert>'))->toContain('role="status"');
});

test('cards, stat cards, empty states, skeletons, steppers and timelines render their structure', function () {
    expect(render('<x-alt.card title="Classes">
<x-slot:actions>A</x-slot:actions>
Body
<x-slot:footer>F</x-slot:footer>
</x-alt.card>'))
        ->toContain('<h2')->toContain('Classes')->toContain('<footer');
    expect(render('<x-alt.stat-card label="Students" value="1,248" icon="users" />'))->toContain('Students')->toContain('1,248');
    expect(render('<x-alt.empty-state title="No classes yet" description="Add your first class." />'))->toContain('data-empty-state')->toContain('No classes yet');
    expect(render('<x-alt.skeleton :lines="2" />'))->toContain('role="status"')->toContain('Loading')->not->toContain('style=');
    expect(render('<x-alt.stepper :steps="[[\'label\' => \'A\', \'status\' => \'done\'], [\'label\' => \'B\', \'status\' => \'current\']]" />'))
        ->toContain('aria-current="step"')->toContain('Done')->toContain('Current step');
    expect(render('<x-alt.timeline :items="[[\'title\' => \'Paid\', \'time\' => \'Today\']]" />'))->toContain('Paid')->toContain('Today');
    expect(render('<x-alt.breadcrumbs :items="[[\'Home\', \'/\'], [\'Students\', null]]" />'))->toContain('aria-label="Breadcrumb"')->toContain('aria-current="page"');
});

test('fields: label, required in words, help and the error next to the field with aria wiring', function () {
    $errors = (new ViewErrorBag)->put('default', new MessageBag(['phone' => ['Enter 10 digits.']]));
    view()->share('errors', $errors);

    $html = render('<x-alt.field.input name="phone" label="Phone number" help="Example: 0770 123 456" required />');
    expect($html)->toContain('for="phone"')->toContain('(required)')->toContain('aria-required="true"')
        ->toContain('id="phone-help"')->toContain('aria-invalid="true"')->toContain('aria-describedby="phone-help phone-error"')
        ->toContain('id="phone-error"')->toContain('Enter 10 digits.');

    view()->share('errors', new ViewErrorBag);
});

test('every field type renders with a label', function (string $blade, string $expect) {
    view()->share('errors', new ViewErrorBag);
    $html = render($blade);
    expect($html)->toContain('<label')->toContain($expect);
})->with([
    'select' => ['<x-alt.field.select name="c" label="Class" :options="[\'a\' => \'Grade 10A\']" />', '<option value="a"'],
    'searchable select' => ['<x-alt.field.select-search name="county" label="County" :options="[\'mo\' => \'Montserrado\']" />', 'role="combobox"'],
    'date' => ['<x-alt.field.date name="dob" label="Date of birth" />', 'type="date"'],
    'money' => ['<x-alt.field.money name="amount" label="Amount" />', 'inputmode="decimal"'],
    'file' => ['<x-alt.field.file name="photo" label="Photo" :accept="[\'jpg\']" :max-kb="2048" />', 'Largest size: 2 MB.'],
    'textarea' => ['<x-alt.field.textarea name="notes" label="Notes" />', '<textarea'],
    'checkbox' => ['<x-alt.field.checkbox name="ok" label="I agree" />', 'type="checkbox"'],
    'radio group' => ['<x-alt.field.choice-group name="sex" label="Sex" :options="[\'f\' => \'Female\']" />', '<legend'],
]);

test('money never offers a float field and lists only LRD and USD by default', function () {
    view()->share('errors', new ViewErrorBag);
    $html = render('<x-alt.field.money name="amount" label="Amount" />');
    expect($html)->toContain('type="text"')->not->toContain('type="number"')->toContain('LRD')->toContain('USD');
});

test('modal: dialog role, label, focus trap, Escape and a labelled close button', function () {
    $html = render('<x-alt.modal name="add" title="Add a class">Body</x-alt.modal>');
    expect($html)->toContain('role="dialog"')->toContain('aria-modal="true"')->toContain('aria-labelledby="modal-add-title"')
        ->toContain('x-trap.inert.noscroll="open"')->toContain('keydown.escape')->toContain('aria-label="Close"');
});

test('tabs, dropdown and drawer use the ARIA patterns', function () {
    $tabs = render('<x-alt.tabs id="t" :tabs="[\'One\', \'Two\']"><x-alt.tab-panel :index="0" tabs-id="t">A</x-alt.tab-panel></x-alt.tabs>');
    expect($tabs)->toContain('role="tablist"')->toContain('role="tab"')->toContain('role="tabpanel"')->toContain('aria-selected="true"');
    expect(render('<x-alt.dropdown label="More"><x-alt.dropdown-item type="submit">Go</x-alt.dropdown-item></x-alt.dropdown>'))
        ->toContain('aria-expanded="false"')->toContain('type="submit"');
    expect(render('<x-alt.drawer name="f" title="Filters">X</x-alt.drawer>'))->toContain('role="dialog"')->toContain('x-trap');
});

test('confirm states what will happen and only names the server action (no decision in the component)', function () {
    $html = render('<x-alt.confirm action="deactivate" :args="[\'lib\']" title="Deactivate Library?" text="Library becomes read-only." danger>Deactivate</x-alt.confirm>');
    expect($html)->toContain('x-data="altConfirm"')->toContain('data-confirm-title="Deactivate Library?"')
        ->toContain('data-confirm-text="Library becomes read-only."')->toContain('data-confirm-action="deactivate"')
        ->toContain('data-confirm-danger="1"')->toContain('[&quot;lib&quot;]');
});

test('the toast stack is a live region and shows a toast flashed in the session, as text', function () {
    session()->flash('alt.toast', ['type' => 'success', 'message' => '<b>Saved</b>']);
    $html = render('<x-alt.toasts />');
    expect($html)->toContain('aria-live="polite"')->toContain('x-text="toast.message"')->toContain('\\u003Cb')->not->toContain('<b>Saved</b>');
});

test('pagination says "Page X of Y" in words and has previous/next links', function () {
    $paginator = new LengthAwarePaginator(range(1, 10), 45, 10, 2, ['path' => '/students']);
    $html = (string) $paginator->links();
    expect($html)->toContain('data-pagination')->toContain('of <span class="font-semibold text-ink">5</span>')->toContain('Previous')->toContain('Next')->toContain('aria-current="page"');
});

test('the setup checklist shows progress in words, a progress bar and the next step', function () {
    $html = render('<x-alt.setup-checklist :steps="$steps" :progress="$progress" :next="$steps[1]" />', [
        'steps' => [
            ['key' => 'a', 'title' => 'School profile', 'description' => 'd', 'done' => true, 'url' => null, 'availableLater' => true, 'canAct' => true],
            ['key' => 'b', 'title' => 'Fees', 'description' => 'd', 'done' => false, 'url' => '/fees', 'availableLater' => false, 'canAct' => true],
        ],
        'progress' => ['done' => 1, 'total' => 2, 'percent' => 50],
    ]);
    expect($html)->toContain('1 of 2 steps done')->toContain('role="progressbar"')->toContain('aria-valuenow="1"')
        ->toContain('Do this next')->toContain('href="/fees"')->toContain('Not done');
});

test('layouts: app has a skip link and main landmark; public loads no Livewire or Alpine; print hides navigation', function () {
    expect(render('<x-alt.layout.public title="Directory">Hello</x-alt.layout.public>'))
        ->toContain('Skip to main content')->toContain('<main id="main"')->not->toContain('livewire')->not->toContain('app.js');
    expect(render('<x-alt.layout.print title="Class list">Rows</x-alt.layout.print>'))->toContain('data-layout="print"')->not->toContain('<script');

    $shell = new Shell('school', 'school', 'School', 'Musu', '/school', [['label' => 'Home', 'url' => '/school', 'icon' => 'house', 'active' => true]], '/s', '/logout', null);
    $app = render('<x-alt.layout.app title="Home" :shell="$shell">Body</x-alt.layout.app>', ['shell' => $shell]);
    expect($app)->toContain('Skip to main content')->toContain('<main id="main"')->toContain('data-menu="school"')->toContain('aria-current="page"')
        ->toContain('data-toasts')->toContain('Sign out');
});

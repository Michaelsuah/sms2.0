<?php

declare(strict_types=1);

use App\Modules\Dashboard\Livewire\SetupChecklistWidget;
use App\Modules\Dashboard\Models\SetupChecklistItem;
use App\Modules\Dashboard\Setup\SetupChecklist;
use App\Support\Audit\TenantAuditEvent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Identity\Identities;

// Prompt 09 §11 (TEN-03): the setup checklist and dashboard widgets read only the resolved school's data.

uses(RefreshDatabase::class);

beforeEach(fn () => Features::catalog());

test('isolation: completing a setup step in school A changes nothing in school B', function () {
    $a = Identities::school('chk-a');
    $b = Identities::school('chk-b');
    $adminA = Identities::schoolUser($a, [], ['school_administrator' => null]);

    Identities::in($a, fn () => app(SetupChecklist::class)->complete('fees', $adminA));

    expect(Identities::in($a, fn () => SetupChecklistItem::query()->where('status', 'done')->pluck('key')->all()))->toBe(['fees'])
        ->and(Identities::in($b, fn () => SetupChecklistItem::query()->where('status', 'done')->count()))->toBe(0)
        ->and(Identities::in($b, fn () => app(SetupChecklist::class)->progress()['done']))->toBe(0);
});

test('isolation: the checklist widget of school B does not show school A progress', function () {
    $a = Identities::school('wid-a');
    $b = Identities::school('wid-b');
    $adminA = Identities::schoolUser($a, [], ['school_administrator' => null]);
    $adminB = Identities::schoolUser($b, [], ['school_administrator' => null]);
    Identities::in($a, function () use ($adminA) {
        foreach (['school_profile', 'academic_structure', 'fees'] as $key) {
            app(SetupChecklist::class)->complete($key, $adminA);
        }
    });

    Identities::in($b, function () use ($adminB) {
        Livewire::actingAs($adminB, 'school');
        Livewire::withoutLazyLoading()->test(SetupChecklistWidget::class)->assertSee('0 of 7 steps done')->assertDontSee('3 of 7');
    });
});

test('isolation: a school A administrator is refused by the widget while school B is resolved', function () {
    $a = Identities::school('cross-a');
    $b = Identities::school('cross-b');
    $adminA = Identities::schoolUser($a, [], ['school_administrator' => null]);

    Identities::in($b, function () use ($adminA) {
        Livewire::actingAs($adminA, 'school');
        Livewire::withoutLazyLoading()->test(SetupChecklistWidget::class)->assertForbidden();
    });
});

test('isolation: a school A administrator, a central identity or a parent cannot change school B steps (SEC9-04)', function () {
    $a = Identities::school('act-a');
    $b = Identities::school('act-b');
    $adminA = Identities::schoolUser($a, [], ['school_administrator' => null]);
    $parentB = Identities::schoolUser($b, ['user_type' => 'parent']);
    $platform = Identities::central('platform');

    Identities::in($b, function () use ($adminA, $parentB, $platform) {
        foreach ([$adminA, $parentB, $platform] as $actor) {
            expect(fn () => app(SetupChecklist::class)->complete('fees', $actor))->toThrow(AuthorizationException::class);
        }
        expect(SetupChecklistItem::query()->where('status', 'done')->count())->toBe(0)
            ->and(TenantAuditEvent::query()->where('action', 'setup.step_completed')->count())->toBe(0);
    });
});

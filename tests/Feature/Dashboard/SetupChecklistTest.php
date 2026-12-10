<?php

declare(strict_types=1);

use App\Modules\Dashboard\Livewire\SetupChecklistWidget;
use App\Modules\Dashboard\Models\SetupChecklistItem;
use App\Modules\Dashboard\Setup\SetupChecklist;
use App\Modules\Dashboard\Setup\SetupItems;
use App\Support\Audit\TenantAuditEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Identity\Identities;

// Guided setup (§30.3, Prompt 09 task 5, UI-03): seeded at provisioning, shows progress and the next step, steps are
// completed by modules (audited), and the "do this next" link is offered only when the screen exists and the
// person holds the step's permission.

uses(RefreshDatabase::class);

beforeEach(function () {
    Features::catalog();
    $this->school = Identities::school('setup');
    $this->admin = Identities::schoolUser($this->school, [], ['school_administrator' => null]);
});

test('provisioning seeds the seven steps of §30.3 in order, once', function () {
    Identities::in($this->school, function () {
        expect(SetupChecklistItem::query()->orderBy('position')->pluck('key')->all())
            ->toBe(['school_profile', 'academic_structure', 'classes_subjects', 'staff', 'grading_promotion', 'fees', 'users'])
            ->and(SetupChecklistItem::query()->where('status', 'pending')->count())->toBe(7);

        app(SetupChecklist::class)->seed();
        expect(SetupChecklistItem::query()->count())->toBe(7);
    });
});

test('completing a step updates progress and the next step, and is audited', function () {
    Identities::in($this->school, function () {
        $checklist = app(SetupChecklist::class);
        expect($checklist->progress())->toBe(['done' => 0, 'total' => 7, 'percent' => 0]);

        $checklist->complete('school_profile', $this->admin);
        $checklist->complete('school_profile', $this->admin); // idempotent: no second audit row

        $row = SetupChecklistItem::query()->where('key', 'school_profile')->sole();
        expect($checklist->progress())->toBe(['done' => 1, 'total' => 7, 'percent' => 14])
            ->and($row->completed_by_ref)->toBe($this->admin->opaqueRef())
            ->and(TenantAuditEvent::query()->where('action', 'setup.step_completed')->count())->toBe(1);

        $checklist->reopen('school_profile', $this->admin);
        expect($checklist->progress()['done'])->toBe(0)
            ->and(TenantAuditEvent::query()->where('action', 'setup.step_reopened')->count())->toBe(1);
    });
});

test('an unknown step is refused', function () {
    Identities::in($this->school, fn () => expect(fn () => app(SetupChecklist::class)->complete('nope', $this->admin))->toThrow(InvalidArgumentException::class));
});

test('a school without stored rows still sees every step (reading never writes)', function () {
    Identities::in($this->school, function () {
        SetupChecklistItem::query()->delete();
        $steps = app(SetupChecklist::class)->stepsFor($this->admin);

        expect($steps)->toHaveCount(count(SetupItems::all()))->and(collect($steps)->every(fn ($s) => $s['done'] === false))->toBeTrue()
            ->and(SetupChecklistItem::query()->count())->toBe(0);
    });
});

test('no step offers a link while its screen does not exist; it says the step opens later', function () {
    Identities::in($this->school, function () {
        $steps = collect(app(SetupChecklist::class)->stepsFor($this->admin))->keyBy('key');
        // Prompt 12 (P09-F1) built the School profile screen, Prompt 15 the academic set-up and Prompt 17 the classes,
        // staff and user account screens; the grading and fees steps' screens are still to come (Prompts 20 and 23).
        $built = ['school_profile', 'academic_structure', 'classes_subjects', 'staff', 'users'];
        expect($steps->filter(fn ($s) => $s['url'] !== null)->keys()->all())->toBe($built)
            ->and($steps['school_profile']['url'])->toEndWith('/school/profile')
            ->and($steps['academic_structure']['url'])->toEndWith('/school/academic/years')
            ->and($steps['classes_subjects']['url'])->toEndWith('/school/classes')
            ->and($steps['staff']['url'])->toEndWith('/school/staff')
            ->and($steps->except($built)->keys()->all())->toBe(['grading_promotion', 'fees'])
            ->and($steps->except($built)->every(fn ($s) => $s['availableLater'] && $s['url'] === null))->toBeTrue();
    });
});

test('the widget shows progress and "do this next" to a school administrator', function () {
    Identities::in($this->school, function () {
        app(SetupChecklist::class)->complete('school_profile', $this->admin);
        Livewire::actingAs($this->admin, 'school');

        Livewire::withoutLazyLoading()->test(SetupChecklistWidget::class)->assertOk()
            ->assertSee('1 of 7 steps done')->assertSee('Do this next')->assertSee('Academic year and structure')
            // Prompt 15: the next step has its screen now, so the widget links to it.
            ->assertSee('/school/academic/years');

        // Prompt 17: the classes step has its screen now.
        app(SetupChecklist::class)->complete('academic_structure', $this->admin);
        Livewire::withoutLazyLoading()->test(SetupChecklistWidget::class)->assertOk()
            ->assertSee('2 of 7 steps done')->assertSee('Classes and subjects')->assertSee('/school/classes');

        // A next step whose screens do not exist yet says so (grading and promotion rules, Prompt 20).
        app(SetupChecklist::class)->complete('classes_subjects', $this->admin);
        app(SetupChecklist::class)->complete('staff', $this->admin);
        Livewire::withoutLazyLoading()->test(SetupChecklistWidget::class)->assertOk()
            ->assertSee('4 of 7 steps done')->assertSee('Grading and promotion rules')
            ->assertSee('This step will open here when its screens are added to your school.');
    });
});

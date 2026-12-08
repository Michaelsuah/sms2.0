<?php

declare(strict_types=1);

use App\Modules\AcademicCalendar\Actions\AcademicStructures;
use App\Modules\AcademicCalendar\Actions\AcademicYears;
use App\Modules\AcademicCalendar\Actions\StructureCorrections;
use App\Modules\AcademicCalendar\Api\AcademicCalendar;
use App\Modules\AcademicCalendar\Livewire\CorrectionsPage;
use App\Modules\AcademicCalendar\Livewire\LevelsPage;
use App\Modules\AcademicCalendar\Livewire\StructurePage;
use App\Modules\AcademicCalendar\Livewire\YearsPage;
use App\Modules\AcademicCalendar\Models\AcademicLevel;
use App\Modules\AcademicCalendar\Models\AcademicStructure;
use App\Modules\AcademicCalendar\Models\AcademicYear;
use App\Modules\AcademicCalendar\Models\CorrectionStatus;
use App\Modules\AcademicCalendar\Models\StructureCorrectionRequest;
use App\Modules\AcademicCalendar\Structure\StructureDefinition;
use App\Modules\Identity\Sessions\AuthSession;
use App\Modules\Identity\Support\AuthGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fixtures\AcademicCalendar\Academic;
use Tests\Fixtures\Identity\Identities;

// Prompt 15 task 9 (§9.11.1, §9.11.2, §30.3): the guided builder and the academic screens, driven like a person would.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->school = Academic::school('p15-ui');
    $this->admin = Academic::admin($this->school);
});

test('a school administrator adds a level, creates a year and builds "Semester → Period 1–6 + 2 final exams" from the example', function () {
    Identities::in($this->school, function () {
        Livewire::actingAs($this->admin, 'school');
        Livewire::test(LevelsPage::class)->set('catalog_key', 'sss')->set('name', 'Senior High')->set('grading_model', 'numeric')
            ->call('addLevel')->assertHasNoErrors()->assertSee('Senior High')->assertSee('No national curriculum is built in');
        $level = AcademicLevel::query()->sole();

        Livewire::test(YearsPage::class)->set('label', '2026/2027')->set('starts_on', '2026-09-01')->set('ends_on', '2027-07-31')
            ->call('createYear')->assertHasNoErrors()->assertSee('Academic year 2026/2027');
        $year = AcademicYear::query()->sole();

        Livewire::test(YearsPage::class)->set('structure_year', $year->id)->set('structure_name', 'Main structure')->set('structure_levels', [$level->id])
            ->call('addStructure')->assertHasNoErrors()->assertRedirect();
        $structure = AcademicStructure::query()->sole();

        Livewire::test(StructurePage::class, ['structure' => $structure->id])
            ->assertSee('School A')->call('useExample', 'semester_periods')->assertSet('step', 2)
            ->call('generate')->assertSet('step', 3)
            ->set('tree.0.final_exam.starts_on', '2027-01-20')
            ->call('goTo', 4)->assertSet('step', 4)->assertSee('2 × Semester, 6 × Period, 2 final examinations')
            ->assertSee('Semester 1 Final Examination')->assertSee('(final examination, not a period)')
            ->call('save')->assertHasNoErrors()->assertSee('The structure is saved.');

        $periods = app(AcademicCalendar::class)->periods($year->id, $level->id);
        expect(count($periods))->toBe(6)->and($periods[3]->label)->toBe('Period 4');
    });
});

test('the builder starts blank, takes the school\'s own words and edits parts', function () {
    Identities::in($this->school, function () {
        $level = Academic::level($this->admin);
        $year = Academic::year($this->admin);
        $structure = app(AcademicStructures::class)->create($this->admin, $year, 'Main', [$level->id]);
        Livewire::actingAs($this->admin, 'school');

        Livewire::test(StructurePage::class, ['structure' => $structure->id])
            ->call('startBlank')->call('goTo', 2)->assertSee('Give every level a name first')
            ->set('levels.0', 'Tenue')->call('addLevel')->set('levels.1', 'Turn')->call('goTo', 2)->assertSet('step', 2)
            ->set('counts.0', 3)->set('counts.1', 2)->set('continuous', false)->set('exams', false)->call('generate')
            ->assertSet('tree.2.children.1.label', 'Turn 2')
            ->call('addPart', '2')->assertSet('tree.2.children.2.label', 'Turn 3')
            ->call('removePart', '0.1')->call('addExam', '1')->assertSet('tree.1.final_exam.label', 'Tenue 2 Final Examination')
            ->call('goTo', 4)->call('save')->assertHasNoErrors();

        expect(app(AcademicCalendar::class)->depthLabels($year->id, $level->id))->toBe(['Tenue', 'Turn'])
            ->and(count(app(AcademicCalendar::class)->periods($year->id, $level->id)))->toBe(6)
            ->and(count(app(AcademicCalendar::class)->finalExaminations($year->id, $level->id)))->toBe(1);
    });
});

test('a locked structure opens as a correction request; the approver applies it on the corrections page', function () {
    $principal = Academic::principal($this->school);
    Identities::in($this->school, function () use ($principal) {
        $level = Academic::level($this->admin);
        $year = Academic::year($this->admin);
        $structure = Academic::structure($this->admin, $year, [$level]);
        app(AcademicYears::class)->activate($this->admin, $year);
        Academic::reference(app(AcademicCalendar::class)->periods($year->id, $level->id)[0]->id);

        Livewire::actingAs($this->admin, 'school');
        Livewire::test(StructurePage::class, ['structure' => $structure->id])
            ->assertSee('This structure is locked')->assertDontSee('Save structure')
            ->call('useExample', 'terms')->assertSet('levels', ['Semester', 'Period'])
            ->set('tree.0.children.0.label', 'Opening Period')->call('goTo', 4)
            ->set('reason', 'The first period has its own name')->call('requestCorrection')
            ->assertHasNoErrors()->assertSee('is sent for approval');
        $correction = StructureCorrectionRequest::query()->sole();

        // The requester sees no approve button and cannot approve through the action either.
        $auth = AuthSession::for(session()->driver());
        $auth->begin(AuthGuard::School, ['privileged' => true, 'session_ref' => 'p15-test', 'device_id' => null]);
        $auth->markConfirmed(AuthGuard::School);
        Livewire::test(CorrectionsPage::class)->assertSee($correction->reference)->assertSee('someone else must approve it')
            ->set('decision_reason', 'My own request')->call('approve', $correction->id)->assertSee('not permitted');

        Livewire::actingAs($principal, 'school');
        Livewire::test(CorrectionsPage::class)->set('decision_reason', 'Matches the timetable')->call('approve', $correction->id)
            ->assertHasNoErrors()->assertSee('approved and applied');
        expect($correction->refresh()->status)->toBe(CorrectionStatus::Applied)
            ->and(app(AcademicCalendar::class)->periods($year->id, $level->id)[0]->label)->toBe('Opening Period');
    });
});

test('approving asks for the password again when the last confirmation is old', function () {
    $principal = Academic::principal($this->school);
    Identities::in($this->school, function () use ($principal) {
        $level = Academic::level($this->admin);
        $year = Academic::year($this->admin);
        $structure = Academic::structure($this->admin, $year, [$level]);
        app(AcademicYears::class)->activate($this->admin, $year);
        Academic::reference(app(AcademicCalendar::class)->periods($year->id, $level->id)[0]->id);
        $config = StructureDefinition::fromStructure($structure)->toArray();
        $config['nodes'][0]['label'] = 'First Semester';
        $correction = app(StructureCorrections::class)
            ->request($this->admin, $structure, StructureDefinition::fromArray($config), 'Rename the first semester');

        Livewire::actingAs($principal, 'school');
        Livewire::test(CorrectionsPage::class)->set('decision_reason', 'Looks right')->call('approve', $correction->id)
            ->assertRedirect(route('school.confirm'));
        expect($correction->refresh()->status)->toBe(CorrectionStatus::Pending);
    });
});

test('a teacher cannot open the academic screens', function () {
    $teacher = Identities::schoolUser($this->school, [], ['teacher' => null]);
    Identities::in($this->school, function () use ($teacher) {
        Livewire::actingAs($teacher, 'school');
        Livewire::test(YearsPage::class)->assertForbidden();
        Livewire::test(LevelsPage::class)->assertForbidden();
        Livewire::test(CorrectionsPage::class)->assertForbidden();
    });
});

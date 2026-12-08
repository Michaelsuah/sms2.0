<?php

declare(strict_types=1);

use App\Modules\AcademicCalendar\Actions\AcademicRefused;
use App\Modules\AcademicCalendar\Actions\AcademicYears;
use App\Modules\AcademicCalendar\Actions\Curricula;
use App\Modules\AcademicCalendar\Api\AcademicCalendar;
use App\Modules\AcademicCalendar\Catalog\AcademicLevelCatalog;
use App\Modules\AcademicCalendar\Livewire\LevelsPage;
use App\Modules\AcademicCalendar\Models\CurriculumSubject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fixtures\AcademicCalendar\Academic;
use Tests\Fixtures\Identity\Identities;

// AC3 (ACS-07; §10.3.2, §22.1): academic levels and curriculum versions per §10.3.2; no national curriculum is
// hard-coded; numeric and descriptive levels mix; a curriculum change applies to future years only.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->school = Academic::school('p15-ac3');
    $this->admin = Academic::admin($this->school);
});

test('the §10.3.2 level list is platform-standard and carries no subject, curriculum or promotion rule', function () {
    expect(array_keys(AcademicLevelCatalog::all()))->toBe(['ece', 'kg', 'primary', 'jss', 'sss', 'alternative', 'tvet']);
    foreach (AcademicLevelCatalog::all() as $entry) {
        expect(array_keys($entry))->toBe(['name', 'description', 'suggested_grading_model']);
    }

    Identities::in($this->school, function () {
        expect(CurriculumSubject::query()->count())->toBe(0);
        Livewire::actingAs($this->admin, 'school');
        Livewire::test(LevelsPage::class)->assertSee('No national curriculum is built in.');
    });
});

test('numeric and descriptive levels mix in one school', function () {
    Identities::in($this->school, function () {
        $kg = Academic::level($this->admin, 'kg', 'Kindergarten', 'descriptive');
        $sss = Academic::level($this->admin, 'sss', 'Senior High', 'numeric');
        $api = app(AcademicCalendar::class);

        expect($api->gradingModel($kg->id))->toBe('descriptive')->and($api->gradingModel($sss->id))->toBe('numeric');
    });
});

test('a curriculum change applies to the future only', function () {
    Identities::in($this->school, function () {
        $level = Academic::level($this->admin);
        $y26 = Academic::year($this->admin);
        $y27 = Academic::year($this->admin, '2027/2028', '2027-09-01', '2028-07-31');
        Academic::structure($this->admin, $y26, [$level]);
        Academic::structure($this->admin, $y27, [$level]);
        $curricula = app(Curricula::class);
        $v1 = $curricula->create($this->admin, $level, $y26, 'Curriculum A', null, [['subject_ref' => 'MATH', 'name' => 'Mathematics', 'status' => 'core']]);
        app(AcademicYears::class)->activate($this->admin, $y26);
        Academic::reference(app(AcademicCalendar::class)->periods($y26->id, $level->id)[0]->id);

        expect(fn () => $curricula->update($this->admin, $v1, 'Curriculum A', null, [['subject_ref' => 'BIOL', 'name' => 'Biology', 'status' => 'core']]))
            ->toThrow(AcademicRefused::class);

        $curricula->create($this->admin, $level, $y27, 'Curriculum B', null, [['subject_ref' => 'BIOL', 'name' => 'Biology', 'status' => 'core']]);
        $api = app(AcademicCalendar::class);
        expect(array_column($api->curriculumSubjects($y26->id, $level->id), 'subject_ref'))->toBe(['MATH'])
            ->and(array_column($api->curriculumSubjects($y27->id, $level->id), 'subject_ref'))->toBe(['BIOL']);
    });
});

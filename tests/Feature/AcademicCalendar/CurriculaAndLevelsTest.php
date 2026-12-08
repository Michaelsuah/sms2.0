<?php

declare(strict_types=1);

use App\Modules\AcademicCalendar\Actions\AcademicLevels;
use App\Modules\AcademicCalendar\Actions\AcademicRefused;
use App\Modules\AcademicCalendar\Actions\AcademicYears;
use App\Modules\AcademicCalendar\Actions\Curricula;
use App\Modules\AcademicCalendar\Api\AcademicCalendar;
use App\Modules\AcademicCalendar\Catalog\AcademicLevelCatalog;
use App\Modules\AcademicCalendar\Models\AcademicLevel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\AcademicCalendar\Academic;
use Tests\Fixtures\Identity\Identities;

// Prompt 15 (ACS-07; §10.3.2, §10.4.12, D-38): levels from the platform list and curriculum versions.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->school = Academic::school('p15-cur');
    $this->admin = Academic::admin($this->school);
});

test('the platform list holds the §10.3.2 levels and no subject, curriculum or rule', function () {
    expect(array_keys(AcademicLevelCatalog::all()))->toBe(['ece', 'kg', 'primary', 'jss', 'sss', 'alternative', 'tvet']);
    foreach (AcademicLevelCatalog::all() as $entry) {
        expect(array_keys($entry))->toBe(['name', 'description', 'suggested_grading_model']);
    }
});

test('numeric and descriptive levels coexist in one school; the model must be chosen', function () {
    Identities::in($this->school, function () {
        $kg = Academic::level($this->admin, 'kg', 'Kindergarten', 'descriptive');
        $sss = Academic::level($this->admin, 'sss', 'Senior High', 'numeric');
        expect(app(AcademicCalendar::class)->gradingModel($kg->id))->toBe('descriptive')
            ->and(app(AcademicCalendar::class)->gradingModel($sss->id))->toBe('numeric')
            ->and(fn () => Academic::level($this->admin, 'primary', 'Primary', ''))->toThrow(AcademicRefused::class)
            ->and(fn () => Academic::level($this->admin, 'national_curriculum', 'X'))->toThrow(AcademicRefused::class);
    });
});

test('a curriculum version applies from its year until a later one; it never changes a year with records', function () {
    Identities::in($this->school, function () {
        $level = Academic::level($this->admin);
        $y1 = Academic::year($this->admin);
        $y2 = Academic::year($this->admin, '2027/2028', '2027-09-01', '2028-07-31');
        Academic::structure($this->admin, $y1, [$level]);
        Academic::structure($this->admin, $y2, [$level], 'semester_quarters');
        $curricula = app(Curricula::class);
        $subjects = [['subject_ref' => 'MATH', 'name' => 'Mathematics', 'status' => 'core'], ['subject_ref' => 'FREN', 'name' => 'French', 'status' => 'optional']];
        $v1 = $curricula->create($this->admin, $level, $y1, 'Original curriculum', null, $subjects);

        app(AcademicYears::class)->activate($this->admin, $y1);
        Academic::reference(app(AcademicCalendar::class)->periods($y1->id, $level->id)[0]->id);

        // 2026/27 has records: the version that applies to it can no longer change, nor be removed.
        expect(fn () => $curricula->update($this->admin, $v1, 'Edited', null, [...$subjects, ['subject_ref' => 'AGRI', 'name' => 'Agriculture', 'status' => 'core']]))
            ->toThrow(AcademicRefused::class, 'only to future years')
            ->and(fn () => $curricula->delete($this->admin, $v1))->toThrow(AcademicRefused::class);

        $v2 = $curricula->create($this->admin, $level, $y2, '2027 curriculum', null, [['subject_ref' => 'MATH', 'name' => 'Mathematics', 'status' => 'core'], ['subject_ref' => 'AGRI', 'name' => 'Agriculture', 'status' => 'core']]);

        $api = app(AcademicCalendar::class);
        expect(array_column($api->curriculumSubjects($y1->id, $level->id), 'subject_ref'))->toBe(['MATH', 'FREN'])
            ->and(array_column($api->curriculumSubjects($y2->id, $level->id), 'subject_ref'))->toBe(['MATH', 'AGRI'])
            ->and($curricula->inEffect($level, $y2)?->id)->toBe($v2->id);
    });
});

test('a new version cannot start in a year that already has records', function () {
    Identities::in($this->school, function () {
        $level = Academic::level($this->admin);
        $year = Academic::year($this->admin);
        Academic::structure($this->admin, $year, [$level]);
        app(AcademicYears::class)->activate($this->admin, $year);
        Academic::reference(app(AcademicCalendar::class)->periods($year->id, $level->id)[0]->id);

        expect(fn () => app(Curricula::class)->create($this->admin, $level, $year, 'Late change', null, []))
            ->toThrow(AcademicRefused::class, 'only to future years');
    });
});

test('subject codes are checked and the grading model of a level with history cannot change', function () {
    Identities::in($this->school, function () {
        $level = Academic::level($this->admin);
        $year = Academic::year($this->admin);
        expect(fn () => app(Curricula::class)->create($this->admin, $level, $year, 'Bad', null, [['subject_ref' => 'math sci!', 'name' => '', 'status' => 'maybe']]))
            ->toThrow(AcademicRefused::class);

        Academic::structure($this->admin, $year, [$level]);
        app(AcademicYears::class)->activate($this->admin, $year);
        Academic::reference(app(AcademicCalendar::class)->periods($year->id, $level->id)[0]->id);

        expect(fn () => app(AcademicLevels::class)->update($this->admin, $level, $level->name, 'descriptive'))->toThrow(AcademicRefused::class, 'cannot change');
        app(AcademicLevels::class)->retire($this->admin, $level);
        expect(AcademicLevel::query()->find($level->id)?->retired_at)->not->toBeNull();
    });
});

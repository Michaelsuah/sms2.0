<?php

declare(strict_types=1);

use App\Modules\Authorization\Scope\ReportType;
use App\Modules\Authorization\Scope\ScopeEvaluator;
use App\Modules\Authorization\Scope\ScopeTarget;
use App\Modules\Classes\Actions\ClassSubjects;
use App\Modules\Classes\Support\RecordRefused;
use App\Modules\ClassSponsors\Actions\Sponsors;
use App\Modules\ClassSponsors\Livewire\UnsponsoredClassesWidget;
use App\Modules\ClassSponsors\Models\ClassSponsorAssignment;
use App\Modules\ClassSponsors\Models\SponsorType;
use App\Modules\SchoolConfig\Settings\SchoolSettings;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fixtures\Authorization\GradeSheetPolicy;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\SchoolRecords\Records;

// Prompt 17 AC2 (§10.3.1 complete, §16.1, §16.2; CLS-03): the Class Sponsor model exactly as specified, enforced on the
// server. One active primary sponsor per class and year; a mid-year change keeps the history; a class without a sponsor
// is flagged to the administrator; an Assistant Sponsor has no report rights until granted, then exactly the granted
// actions; a sponsor never gains edit rights over subjects other teachers teach. The 20-process race for the primary
// sponsorship is in ConcurrencyTest.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00:00', 'UTC'));
    $this->school = Records::school('p17-ac2');
    // The fixture grade-sheet policy (§8.7.3) also needs its own modules active: Assessment and Results.
    Features::enable($this->school, 'grades', 'results');
    $this->admin = Records::admin($this->school);
    [$this->sponsorUser, $this->sponsor] = Records::teacher($this->school, $this->admin, 'Comfort', 'Kollie');
    [$this->assistantUser, $this->assistant] = Records::teacher($this->school, $this->admin, 'Joseph', 'Toe');
    [$this->otherUser, $this->other] = Records::teacher($this->school, $this->admin, 'Satta', 'Kamara');
    [$this->section, $this->math, $this->english] = Identities::in($this->school, fn () => [
        Records::section($this->admin, 'Grade 10A', 'Grade 10'), Records::subject($this->admin, 'MATH', 'Mathematics'), Records::subject($this->admin, 'ENG', 'English'),
    ]);
});

function p17ac2Sheet(object $t, ReportType $type, string $action, ?string $subjectId = null): ScopeTarget
{
    return ScopeTarget::gradeSheet($t->section->academic_year_id, $t->section->id, $type, $action, $subjectId);
}

test('AC2: exactly one active primary sponsor per class: a second is refused by the service and by the database', function () {
    Identities::in($this->school, function () {
        $first = app(Sponsors::class)->assign($this->admin, $this->section, $this->sponsor, SponsorType::Primary, '2026-09-01', 'Class Sponsor 2026/2027');

        expect(fn () => app(Sponsors::class)->assign($this->admin, $this->section, $this->other, SponsorType::Primary, '2026-10-01', 'A second sponsor'))
            ->toThrow(RecordRefused::class);

        // Even written past the service, the database refuses a second OPEN primary sponsorship of the class.
        $copy = $first->replicate(['open_primary', 'open_assistant_staff']);
        $copy->forceFill(['staff_id' => $this->other->id]);
        expect(fn () => $copy->save())->toThrow(UniqueConstraintViolationException::class)
            ->and(ClassSponsorAssignment::query()->where('type', 'primary')->whereNull('effective_to')->count())->toBe(1);
    });
});

test('AC2: a mid-year change ends the old sponsorship the day before and keeps both in the history; access follows the dates', function () {
    Identities::in($this->school, function () {
        app(Sponsors::class)->assign($this->admin, $this->section, $this->sponsor, SponsorType::Primary, '2026-09-01', 'Class Sponsor 2026/2027');
        $new = app(Sponsors::class)->changePrimary($this->admin, $this->section, $this->other, '2027-01-15', 'Mrs Kollie moves to Grade 12');

        $history = ClassSponsorAssignment::query()->where('class_section_id', $this->section->id)->orderBy('effective_from')->get();
        expect($history)->toHaveCount(2)
            ->and($history[0]->staff_id)->toBe($this->sponsor->id)->and($history[0]->effective_to?->toDateString())->toBe('2027-01-14')
            ->and($history[1]->id)->toBe($new->id)->and($history[1]->effective_to)->toBeNull();

        $evaluator = app(ScopeEvaluator::class);
        $final = p17ac2Sheet($this, ReportType::Final, 'compile');
        expect($evaluator->covers($this->sponsorUser, $final, CarbonImmutable::parse('2027-01-14')))->toBeTrue()
            ->and($evaluator->covers($this->sponsorUser, $final, CarbonImmutable::parse('2027-01-15')))->toBeFalse()
            ->and($evaluator->covers($this->otherUser, $final, CarbonImmutable::parse('2027-01-14')))->toBeFalse()
            ->and($evaluator->covers($this->otherUser, $final, CarbonImmutable::parse('2027-01-15')))->toBeTrue();
    });
});

test('AC2: a class without an active primary sponsor is flagged on the administrator dashboard', function () {
    Identities::in($this->school, function () {
        $grade11 = Records::section($this->admin, 'Grade 11A', 'Grade 11');
        $assignment = app(Sponsors::class)->assign($this->admin, $this->section, $this->sponsor, SponsorType::Primary, '2026-09-01', 'Class Sponsor 2026/2027');

        expect(Sponsors::unsponsored($this->section->academic_year_id)->pluck('name')->all())->toBe(['Grade 11A']);
        Livewire::actingAs($this->admin, 'school');
        Livewire::withoutLazyLoading()->test(UnsponsoredClassesWidget::class)->assertSee('Grade 11A')->assertDontSee('Grade 10A');

        app(Sponsors::class)->end($this->admin, $assignment, '2026-12-08', 'Sponsor on long leave');
        expect(Sponsors::unsponsored($this->section->academic_year_id)->pluck('name')->all())->toBe(['Grade 10A', 'Grade 11A']);

        // An Assistant Sponsor does not make a class sponsored.
        app(Sponsors::class)->assign($this->admin, $grade11, $this->assistant, SponsorType::Assistant, '2026-09-01', 'Assistant only');
        expect(Sponsors::unsponsored($this->section->academic_year_id)->pluck('name')->all())->toContain('Grade 11A');
    });
});

test('AC2: an Assistant Sponsor has no report rights until granted, then exactly the granted actions, until revoked', function () {
    Identities::in($this->school, function () {
        $policy = app(GradeSheetPolicy::class);
        app(Sponsors::class)->assign($this->admin, $this->section, $this->sponsor, SponsorType::Primary, '2026-09-01', 'Class Sponsor 2026/2027');
        $assist = app(Sponsors::class)->assign($this->admin, $this->section, $this->assistant, SponsorType::Assistant, '2026-09-01', 'Assistant 2026/2027');

        $every = fn () => collect(ReportType::cases())->flatMap(fn (ReportType $t) => collect(['view', 'compile', 'print', 'download'])
            ->filter(fn (string $a) => $policy->act($this->assistantUser, p17ac2Sheet($this, $t, $a)))->map(fn (string $a) => $t->value.'.'.$a))->values()->all();

        expect($every())->toBe([]);

        app(Sponsors::class)->grant($this->admin, $assist, ReportType::Periodic, 'view', 'Helps check the periodic sheet');
        app(Sponsors::class)->grant($this->admin, $assist, ReportType::Final, 'print', 'Prints the final report cards');
        expect($every())->toBe([ReportType::Periodic->value.'.view', ReportType::Final->value.'.print']);

        app(Sponsors::class)->revoke($this->admin, $assist, ReportType::Final, 'print', 'Printing finished');
        expect($every())->toBe([ReportType::Periodic->value.'.view']);

        // The primary sponsor holds all three sheets of the class (§10.3.1).
        foreach (ReportType::cases() as $type) {
            expect($policy->act($this->sponsorUser, p17ac2Sheet($this, $type, 'compile')))->toBeTrue();
        }
    });
});

test('AC2: only a holder of sponsors.assign grants assistant rights; a sponsor cannot grant them or appoint teachers', function () {
    Identities::in($this->school, function () {
        app(Sponsors::class)->assign($this->admin, $this->section, $this->sponsor, SponsorType::Primary, '2026-09-01', 'Class Sponsor 2026/2027');
        $assist = app(Sponsors::class)->assign($this->admin, $this->section, $this->assistant, SponsorType::Assistant, '2026-09-01', 'Assistant 2026/2027');

        expect(fn () => app(Sponsors::class)->grant($this->sponsorUser, $assist, ReportType::Master, 'view', 'Sponsor granting'))->toThrow(AuthorizationException::class)
            ->and(fn () => app(ClassSubjects::class)->assign($this->sponsorUser, $this->section, $this->english, $this->assistant, '2026-09-01', 'Sponsor appointing'))
            ->toThrow(AuthorizationException::class);
    });
});

test('AC2 §10.3.1: a sponsor has no edit rights on subjects other teachers teach in their class', function () {
    Identities::in($this->school, function () {
        $policy = app(GradeSheetPolicy::class);
        $year = $this->section->academic_year_id;
        app(Sponsors::class)->assign($this->admin, $this->section, $this->sponsor, SponsorType::Primary, '2026-09-01', 'Class Sponsor 2026/2027');
        app(ClassSubjects::class)->assign($this->admin, $this->section, $this->english, $this->other, '2026-09-01', 'English teacher');
        app(ClassSubjects::class)->assign($this->admin, $this->section, $this->math, $this->sponsor, '2026-09-01', 'The sponsor also teaches mathematics');

        expect($policy->enterMarks($this->sponsorUser, ScopeTarget::classSubject($year, $this->section->id, $this->english->id)))->toBeFalse()
            ->and($policy->enterMarks($this->otherUser, ScopeTarget::classSubject($year, $this->section->id, $this->english->id)))->toBeTrue()
            ->and($policy->enterMarks($this->sponsorUser, ScopeTarget::classSubject($year, $this->section->id, $this->math->id)))->toBeTrue()
            // Class-wide reporting is the sponsor's; marks of other subjects are not.
            ->and($policy->act($this->sponsorUser, p17ac2Sheet($this, ReportType::Master, 'view')))->toBeTrue()
            ->and($policy->act($this->otherUser, p17ac2Sheet($this, ReportType::Master, 'view')))->toBeFalse();
    });
});

test('AC2 D17-3: one class per primary sponsor by default; the school may allow more', function () {
    Identities::in($this->school, function () {
        $grade11 = Records::section($this->admin, 'Grade 11A', 'Grade 11');
        app(Sponsors::class)->assign($this->admin, $this->section, $this->sponsor, SponsorType::Primary, '2026-09-01', 'Class Sponsor 2026/2027');

        expect(app(SchoolSettings::class)->allowsMultipleSponsorships())->toBeFalse()
            ->and(fn () => app(Sponsors::class)->assign($this->admin, $grade11, $this->sponsor, SponsorType::Primary, '2026-09-01', 'Second class'))->toThrow(RecordRefused::class)
            // The same person never holds two places in one class.
            ->and(fn () => app(Sponsors::class)->assign($this->admin, $this->section, $this->sponsor, SponsorType::Assistant, '2026-09-01', 'Also assistant'))->toThrow(RecordRefused::class);

        app(SchoolSettings::class)->put(SchoolSettings::CLASSES, ['multiple_sponsorships' => true]);
        expect(app(Sponsors::class)->assign($this->admin, $grade11, $this->sponsor, SponsorType::Primary, '2026-09-01', 'Second class')->type)->toBe(SponsorType::Primary);
    });
});

test('AC2: a sponsor must be an active teaching staff member; a staff record without a teaching account is refused', function () {
    Identities::in($this->school, function () {
        $clerk = Records::staff($this->admin, 'Garmai', 'Sumo');

        expect(fn () => app(Sponsors::class)->assign($this->admin, $this->section, $clerk, SponsorType::Primary, '2026-09-01', 'Clerk as sponsor'))
            ->toThrow(RecordRefused::class);
    });
});

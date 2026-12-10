<?php

declare(strict_types=1);

use App\Modules\Classes\Actions\ClassRecords;
use App\Modules\Classes\Actions\ClassSubjects;
use App\Modules\ClassSponsors\Actions\Sponsors;
use App\Modules\ClassSponsors\Models\SponsorType;
use App\Modules\Enrollment\Actions\Enrollments;
use App\Modules\Enrollment\Models\EnrollmentStatus;
use App\Modules\LearnerIdentity\Ids\LearnerIdAllocator;
use App\Modules\Mapping\Actions\SchoolLocations;
use App\Modules\Onboarding\Models\OnboardingStatus;
use App\Modules\Onboarding\Models\SchoolProfile;
use App\Modules\Registry\Models\School;
use App\Modules\SchoolConfig\Settings\SchoolConfiguration;
use App\Modules\Staff\Actions\StaffRecords;
use App\Modules\Students\Ids\StudentIdGenerator;
use App\Modules\Students\Models\StudentStatus;
use App\Modules\Subjects\Actions\Subjects;
use App\Modules\Tenancy\Models\TenantDatabaseStatus;
use App\Modules\Timetable\Actions\Timetable;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\AcademicCalendar\Academic;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Identity\RecordingMessenger;
use Tests\Fixtures\Mapping\Maps;
use Tests\Fixtures\Onboarding\Onboarding;
use Tests\Fixtures\SchoolRecords\Records;
use Tests\Fixtures\Students\Learners;

// Prompt 17 AC4 — §27 Phase 1 exit criterion: "a pilot school can be onboarded, located, configured and register
// learners with correct IDs". One school goes the whole way through the real services of Prompts 12–17, in order:
//   onboarded  (Prompt 12: approved by a second person, provisioned with a permanent code and its own database)
//   located    (Prompt 14: the captured location verified by a different person)
//   configured (Prompt 15: time zone, currency, academic year, level and structure; Prompt 17: staff, classes,
//               subjects, teachers, Class Sponsor and timetable)
//   registers learners with correct IDs (Prompt 16: Learner IDs ALT-YYYY-NNNNNNNN from the one central sequence and
//               Student IDs under the school's own prefix; Prompt 17: enrolled into a class).
// The browser version of the same journey is e2e/phase1-exit.spec.ts. The evidence is docs/evidence/PHASE_1_EXIT.md.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00:00', 'UTC'));
    RecordingMessenger::install();
});

test('AC4 §27 Phase 1 exit: a pilot school is onboarded, located, configured and registers learners with correct IDs', function () {
    // ── Onboarded ────────────────────────────────────────────────────────────────────────────────────────────────
    $district = Onboarding::district('Margibi', 'Kakata');
    $located = Maps::school($district, 'Kakata Pilot Academy', '6.530000', '-10.350000', verify: false);
    $record = $located['record'];
    $tenant = $located['tenant'];
    $code = $located['code'];
    expect($record->status)->toBe(OnboardingStatus::Provisioned)
        ->and($code)->toMatch('/^\d{8}$/')->and($code)->toStartWith($district->code)
        ->and($tenant->school_code)->toBe($code)
        ->and($tenant->database()->first()->status)->toBe(TenantDatabaseStatus::Ready);

    // ── Located ──────────────────────────────────────────────────────────────────────────────────────────────────
    $pending = Maps::pending($located['profile']);
    app(SchoolLocations::class)->verify(Maps::staff(['location.verify']), $pending, 'Agrees with the district visit report');
    $profile = SchoolProfile::query()->findOrFail($located['profile']->id);
    expect($profile->location_status)->toBe('verified')->and($profile->latitude)->toBe('6.530000');

    // ── Configured ───────────────────────────────────────────────────────────────────────────────────────────────
    // AfroLandTech switches on the central Learner Identity service and the Prompt 16 modules for the pilot; the
    // Prompt 17 records are base features and need nothing (D-49).
    Features::enable($tenant, ...Learners::FEATURES);
    $admin = Academic::admin($tenant);
    [$teacherUser, $teacher] = Records::teacher($tenant, $admin, 'Comfort', 'Kollie');
    $registrar = Learners::registrar($tenant);

    [$section, $structure] = Identities::in($tenant, function () use ($admin, $teacher) {
        $config = app(SchoolConfiguration::class);
        expect($config->saveTimezone($admin, 'Africa/Monrovia'))->toBe([])->and($config->saveCurrency($admin, 'LRD'))->toBe([]);
        $year = Academic::year($admin);
        $level = Academic::level($admin, 'sss', 'Senior High');
        $structure = Academic::structure($admin, $year, [$level]);

        $gradeTen = app(ClassRecords::class)->addLevel($admin, $level->id, 'Grade 10', false);
        $section = app(ClassRecords::class)->addSection($admin, $year->id, $gradeTen, 'Grade 10A', 45);
        $math = app(Subjects::class)->add($admin, 'MATH', 'Mathematics', [$level->id]);
        app(StaffRecords::class)->create($admin, ['first_name' => 'Garmai', 'last_name' => 'Sumo', 'employment_type' => 'full_time', 'start_date' => '2026-08-15', 'position_title' => 'Bursar']);
        app(ClassSubjects::class)->assign($admin, $section, $math, $teacher, '2026-09-01', 'Timetable 2026/2027');
        app(Sponsors::class)->assign($admin, $section, $teacher, SponsorType::Primary, '2026-09-01', 'Class Sponsor 2026/2027');
        $slot = app(Timetable::class)->addSlot($admin, $year->id, 1, '08:00', '08:45', 'Period 1', false);
        app(Timetable::class)->place($admin, $slot, $section, $math, $teacher, null);

        expect($structure->nodes()->count())->toBeGreaterThan(0);

        return [$section, $structure];
    });

    // ── Registers learners with correct IDs ──────────────────────────────────────────────────────────────────────
    $first = Learners::register($tenant, $registrar);
    $second = Learners::register($tenant, $registrar, Learners::input(['first_name' => 'Satta', 'last_name' => 'Kamara', 'date_of_birth' => '2013-07-02', 'sex' => 'female']));

    Identities::in($tenant, function () use ($admin, $first, $second, $section, $code) {
        $prefix = app(StudentIdGenerator::class)->prefix();
        expect($prefix)->toBe(substr($code, 0, 2).'-'.substr($code, 3, 2).'-0'.substr($code, 5, 3))
            ->and([$first->student_id, $second->student_id])->toBe([StudentIdGenerator::format($prefix, 2026, 1, 4), StudentIdGenerator::format($prefix, 2026, 2, 4)])
            ->and(LearnerIdAllocator::isWellFormed($first->learner_id))->toBeTrue()->and(LearnerIdAllocator::isWellFormed($second->learner_id))->toBeTrue()
            ->and($first->learner_id)->toStartWith('ALT-2026-')
            ->and((int) substr($second->learner_id, -8))->toBe((int) substr($first->learner_id, -8) + 1);

        foreach ([$first, $second] as $student) {
            expect(app(Enrollments::class)->enroll($admin, $student, $section, '2026-09-01')->status)->toBe(EnrollmentStatus::Enrolled)
                ->and($student->refresh()->status)->toBe(StudentStatus::Enrolled);
        }
        expect(Enrollments::openCount($section))->toBe(2);
    });

    // The registry knows the school by its permanent code; its learners are registered there, nothing else is central.
    expect(School::query()->where('code', $code)->exists())->toBeTrue();

    p17PhaseOneEvidence($code, $first->learner_id, $first->student_id, $second->learner_id, $second->student_id);
});

function p17PhaseOneEvidence(string $code, string ...$ids): void
{
    $dir = base_path('docs/evidence/latest/prompt17');
    if (is_dir(dirname($dir)) && (is_dir($dir) || @mkdir($dir, 0775, true))) {
        @file_put_contents("{$dir}/phase1-exit-scenario.txt", sprintf(
            "Phase 1 exit scenario (tests/Acceptance/Prompt17/Ac4PhaseOneExitTest.php) at %s UTC\nSchool code %s: onboarded (approved, provisioned), location verified, configured (time zone, currency, year, level, structure, staff, class, subject, teacher, Class Sponsor, timetable)\nLearner 1: %s / %s\nLearner 2: %s / %s\nBoth enrolled in Grade 10A.\n",
            gmdate('Y-m-d H:i:s'), $code, ...$ids));
    }
}

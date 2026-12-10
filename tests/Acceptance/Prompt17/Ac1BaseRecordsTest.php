<?php

declare(strict_types=1);

use App\Modules\Classes\Actions\ClassSubjects;
use App\Modules\Classes\Models\ClassSection;
use App\Modules\Classes\Support\RecordRefused;
use App\Modules\ClassSponsors\Actions\Sponsors;
use App\Modules\ClassSponsors\Models\SponsorType;
use App\Modules\Enrollment\Actions\Enrollments;
use App\Modules\Enrollment\Models\EnrollmentStatus;
use App\Modules\FeatureManagement\Models\Feature;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\FeatureManagement\Runtime\RuntimeFeatureGate;
use App\Modules\SchoolConfig\Settings\SchoolSettings;
use App\Modules\Staff\Actions\EmployeeNumbers;
use App\Modules\Staff\Actions\StaffRecords;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentStatus;
use App\Modules\Timetable\Actions\Timetable;
use App\Support\Audit\TenantAuditEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\SchoolRecords\Records;
use Tests\Fixtures\Students\Learners;

// Prompt 17 AC1 (D-49, §29.B, §10.2, §10.3, §10.10; HR-01, CLS-01, CLS-02, STU-05): the base school record set is
// complete and always active. A new school gets classes, subjects, teachers by class, the timetable, Class Sponsors,
// base staff records and enrolment without anyone switching them on, and a School Administrator can build the whole set
// through the real services. Enrolment is never blocked by age (§10.2).

uses(RefreshDatabase::class);

const P17_BASE = ['classes', 'subjects', 'class_subjects', 'timetable', 'class_sponsors', 'hr.staff_records', 'students.enrollment'];

test('AC1 D-49: the Prompt 17 modules are base features, Active in a new school without any activation, and never deactivatable', function () {
    Features::catalog();
    $school = Identities::school('p17-ac1-new');

    foreach (P17_BASE as $key) {
        expect(app(RuntimeFeatureGate::class)->stateFor($school->refresh(), $key))->toBe(FeatureState::Active, $key);
    }
    expect(Feature::query()->whereIn('key', P17_BASE)->where('deactivatable', true)->count())->toBe(0);
});

test('AC1: a School Administrator builds the complete base record set through the services, every step audited', function () {
    $school = Records::school('p17-ac1-build');
    $admin = Records::admin($school);
    [$teacherUser, $teacher] = Records::teacher($school, $admin, 'Comfort', 'Kollie');
    $student = Learners::register($school, Learners::registrar($school));

    Identities::in($school, function () use ($admin, $teacher, $student) {
        $department = app(StaffRecords::class)->addDepartment($admin, 'SCI', 'Science');
        $bursar = app(StaffRecords::class)->create($admin, ['first_name' => 'Garmai', 'last_name' => 'Sumo', 'employment_type' => 'part_time',
            'start_date' => '2026-08-20', 'position_title' => 'Bursar', 'department_id' => $department->id]);
        $section = Records::section($admin, 'Grade 10A', 'Grade 10', 40);
        $subject = Records::subject($admin, 'MATH', 'Mathematics');
        app(ClassSubjects::class)->assign($admin, $section, $subject, $teacher, '2026-09-01', 'Timetable 2026/2027');
        app(Sponsors::class)->assign($admin, $section, $teacher, SponsorType::Primary, '2026-09-01', 'Class Sponsor 2026/2027');
        $enrolment = app(Enrollments::class)->enroll($admin, $student, $section, '2026-09-01');
        $slot = app(Timetable::class)->addSlot($admin, $section->academic_year_id, 1, '08:00', '08:45', 'Period 1', false);
        $room = app(Timetable::class)->addRoom($admin, 'Room 4', 45);
        $lesson = app(Timetable::class)->place($admin, $slot, $section, $subject, $teacher, $room);

        expect($teacher->employee_number)->toMatch('/^EMP-\d{4}$/')
            ->and($bursar->employee_number)->not->toBe($teacher->employee_number)
            ->and($bursar->currentPosition()?->title)->toBe('Bursar')
            ->and($enrolment->status)->toBe(EnrollmentStatus::Enrolled)
            ->and(Student::query()->findOrFail($student->id)->status)->toBe(StudentStatus::Enrolled)
            ->and($lesson->room_id)->toBe($room->id)
            ->and(TenantAuditEvent::query()->whereIn('action', ['staff.created', 'staff.department_added', 'classes.level_added', 'classes.section_added',
                'subjects.added', 'classes.subject_teacher_assigned', 'sponsors.assigned', 'enrollment.enrolled', 'timetable.slot_added', 'timetable.room_added',
                'timetable.lesson_placed'])->distinct()->count('action'))->toBe(11);
    });
});

test('AC1 §10.10: employee numbers follow the school\'s pattern, are server-generated and never reused', function () {
    $school = Records::school('p17-ac1-emp');
    $admin = Records::admin($school);

    Identities::in($school, function () use ($admin) {
        $first = Records::staff($admin, 'Kpana', 'Flomo');
        app(SchoolSettings::class)->put(SchoolSettings::STAFF, ['employee_number_pattern' => 'KCH/{YEAR}/{SEQ:3}']);
        $second = Records::staff($admin, 'Musu', 'Kollie');
        app(StaffRecords::class)->recordLeaving($admin, $second, '2026-12-01', 'Moved to another county');
        $third = Records::staff($admin, 'Joseph', 'Toe');

        $year = now('UTC')->year;
        expect($first->employee_number)->toBe('EMP-0001')
            ->and($second->employee_number)->toBe("KCH/{$year}/001")
            ->and($third->employee_number)->toBe("KCH/{$year}/002")
            // A number cannot be chosen or changed by the client.
            ->and(fn () => $third->forceFill(['employee_number' => 'KCH/2026/999'])->save())->toThrow(LogicException::class)
            ->and(EmployeeNumbers::validate('EMP-{SEQ:4}-{SEQ:4}'))->not->toBeNull()
            ->and(StaffMember::query()->count())->toBe(3);
    });
});

test('AC1 §10.2: enrolment is never blocked by age, for a learner far younger or older than the class', function () {
    $school = Records::school('p17-ac1-age');
    $admin = Records::admin($school);
    $registrar = Learners::registrar($school);
    $young = Learners::register($school, $registrar, Learners::input(['first_name' => 'Youngest', 'date_of_birth' => '2022-05-01']));
    $older = Learners::register($school, $registrar, Learners::input(['first_name' => 'Eldest', 'last_name' => 'Gbowee', 'date_of_birth' => '1999-02-14']));

    Identities::in($school, function () use ($admin, $young, $older) {
        $grade12 = Records::section($admin, 'Grade 12A', 'Grade 12');
        $first = app(Enrollments::class)->enroll($admin, $young, $grade12, '2026-09-01');
        $second = app(Enrollments::class)->enroll($admin, $older, $grade12, '2026-09-01');

        expect($first->status)->toBe(EnrollmentStatus::Enrolled)->and($second->status)->toBe(EnrollmentStatus::Enrolled)
            ->and(ClassSection::query()->findOrFail($grade12->id)->name)->toBe('Grade 12A');
    });
});

test('AC1 D17-2: a full class takes a learner only with a recorded reason', function () {
    $school = Records::school('p17-ac1-cap');
    $admin = Records::admin($school);
    $registrar = Learners::registrar($school);
    $a = Learners::register($school, $registrar);
    $b = Learners::register($school, $registrar, Learners::input(['first_name' => 'Satta', 'last_name' => 'Kamara', 'date_of_birth' => '2013-07-02']));

    Identities::in($school, function () use ($admin, $a, $b) {
        $section = Records::section($admin, 'Grade 7A', 'Grade 7', 1);
        app(Enrollments::class)->enroll($admin, $a, $section, '2026-09-01');

        expect(fn () => app(Enrollments::class)->enroll($admin, $b, $section, '2026-09-01'))->toThrow(RecordRefused::class);
        $over = app(Enrollments::class)->enroll($admin, $b, $section, '2026-09-01', null, 'Sibling of a learner in this class; head teacher agreed');
        expect($over->over_capacity_reason)->toContain('Sibling')
            ->and(Enrollments::openCount($section))->toBe(2);
    });
});

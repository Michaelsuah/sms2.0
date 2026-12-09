<?php

declare(strict_types=1);

use App\Modules\Onboarding\Models\School\StudentIdSequence;
use App\Modules\Registry\Codes\StudentIdPrefix;
use App\Modules\Students\Actions\StudentIdSettings;
use App\Modules\Students\Actions\StudentRefused;
use App\Modules\Students\Ids\StudentIdGenerator;
use App\Modules\Students\Models\Student;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Students\Learners;

// Prompt 16 AC2 (§10.2.2 B, D-52; LID-03): Student IDs CC-DD-SSSS-YY-NNNN are derived from the school code at issue
// time, issued under a lock per (school, admission year), never reused, and the configurable width applies to NEW IDs
// only. The 100-process concurrency proof is Ac2ConcurrencyTest.

uses(RefreshDatabase::class);

test('AC2 format: school 06001001 admitting in 2026 issues 06-01-0001-26-0001, then -0002', function () {
    $tenant = Learners::schoolWithCode('06001001', 'p16-format');
    $registrar = Learners::registrar($tenant);

    $first = Learners::register($tenant, $registrar);
    $second = Learners::register($tenant, $registrar, Learners::input(['first_name' => 'Garmai', 'last_name' => 'Flomo', 'date_of_birth' => '2013-07-02']));

    expect(StudentIdPrefix::fromSchoolCode('06001001'))->toBe('06-01-0001')
        ->and($first->student_id)->toBe('06-01-0001-26-0001')
        ->and($first->admission_year)->toBe(2026)
        ->and($second->student_id)->toBe('06-01-0001-26-0002');
});

test('AC2: each admission year has its own sequence starting at 0001', function () {
    $tenant = Learners::school('p16-years');
    $registrar = Learners::registrar($tenant);
    $prefix = Identities::in($tenant, fn () => app(StudentIdGenerator::class)->prefix());

    $y26 = Learners::register($tenant, $registrar);
    $y27 = Learners::register($tenant, $registrar, Learners::input(['first_name' => 'Garmai', 'last_name' => 'Flomo', 'admitted_on' => '2027-01-08']));
    $y26b = Learners::register($tenant, $registrar, Learners::input(['first_name' => 'Jallah', 'last_name' => 'Sumo', 'date_of_birth' => '2012-01-20']));

    expect($y26->student_id)->toBe("{$prefix}-26-0001")
        ->and($y27->student_id)->toBe("{$prefix}-27-0001")
        ->and($y26b->student_id)->toBe("{$prefix}-26-0002");
});

test('AC2: a Student ID is permanent, a student is never deleted, and the sequence never goes backwards', function () {
    $tenant = Learners::school('p16-permanent');
    $student = Learners::register($tenant, Learners::registrar($tenant));

    Identities::in($tenant, function () use ($student) {
        expect(fn () => $student->forceFill(['student_id' => 'XX'])->save())->toThrow(LogicException::class)
            ->and(fn () => Student::query()->findOrFail($student->id)->delete())->toThrow(LogicException::class);
        $sequence = StudentIdSequence::query()->firstOrFail();
        expect(fn () => $sequence->forceFill(['next_value' => 1])->save())->toThrow(LogicException::class)
            ->and(fn () => StudentIdSequence::query()->firstOrFail()->delete())->toThrow(LogicException::class);
    });
});

test('AC2: a failed school save rolls the sequence back with it: no gap, no duplicate', function () {
    $tenant = Learners::school('p16-rollback');
    $registrar = Learners::registrar($tenant);
    $prefix = Identities::in($tenant, fn () => app(StudentIdGenerator::class)->prefix());

    // An ID is drawn inside the school transaction, then the save fails: the drawn number is rolled back with it.
    Identities::in($tenant, function () {
        try {
            DB::connection('tenant')->transaction(function () {
                expect(app(StudentIdGenerator::class)->next(2026))->toEndWith('-26-0001');
                throw new RuntimeException('the student row could not be saved');
            });
        } catch (RuntimeException) {
        }
    });
    $ok = Learners::register($tenant, $registrar);
    $next = Learners::register($tenant, $registrar, Learners::input(['first_name' => 'Garmai', 'last_name' => 'Flomo']));

    expect($ok->student_id)->toBe("{$prefix}-26-0001")
        ->and($next->student_id)->toBe("{$prefix}-26-0002");
});

test('AC2: Student IDs are issued only on the server, inside the transaction that saves the student', function () {
    $tenant = Learners::school('p16-server');

    Identities::in($tenant, fn () => expect(fn () => app(StudentIdGenerator::class)->next(2026))->toThrow(LogicException::class));
});

test('AC2 width: a wider setting applies to NEW Student IDs only; issued IDs never change', function () {
    $tenant = Learners::school('p16-width');
    $registrar = Learners::registrar($tenant);
    $admin = Learners::admin($tenant);
    $prefix = Identities::in($tenant, fn () => app(StudentIdGenerator::class)->prefix());

    $before = Learners::register($tenant, $registrar);
    Identities::in($tenant, fn () => app(StudentIdSettings::class)->widen($admin, 6));
    $after = Learners::register($tenant, $registrar, Learners::input(['first_name' => 'Garmai', 'last_name' => 'Flomo']));

    expect($before->student_id)->toBe("{$prefix}-26-0001")
        ->and(Identities::in($tenant, fn () => Student::query()->findOrFail($before->id)->student_id))->toBe("{$prefix}-26-0001")
        ->and($after->student_id)->toBe("{$prefix}-26-000002");
});

test('AC2 width: it can only grow, only 4–6, and only with config.manage', function () {
    $tenant = Learners::school('p16-width-rules');
    $admin = Learners::admin($tenant);
    $registrar = Learners::registrar($tenant);

    Identities::in($tenant, function () use ($admin, $registrar) {
        $settings = app(StudentIdSettings::class);
        $settings->widen($admin, 5);
        expect(fn () => $settings->widen($admin, 4))->toThrow(StudentRefused::class)
            ->and(fn () => $settings->widen($admin, 7))->toThrow(StudentRefused::class)
            ->and(fn () => $settings->widen($registrar, 6))->toThrow(AuthorizationException::class)
            ->and($settings->width())->toBe(5);
    });
});

test('AC2 width: when the numbers run out, registration is refused with a plain message, never truncated or reused', function () {
    $tenant = Learners::school('p16-overflow');
    $registrar = Learners::registrar($tenant);
    Identities::in($tenant, fn () => DB::connection('tenant')->table('student_id_sequences')->insert([
        'id' => (string) Str::ulid(), 'prefix' => app(StudentIdGenerator::class)->prefix(),
        'admission_year' => 2026, 'next_value' => 9_999, 'created_at' => now(), 'updated_at' => now(),
    ]));

    $last = Learners::register($tenant, $registrar);
    expect($last->student_id)->toEndWith('-26-9999');

    try {
        Learners::register($tenant, $registrar, Learners::input(['first_name' => 'Garmai', 'last_name' => 'Flomo']));
        $this->fail('The 10000th learner of 2026 must be refused at width 4.');
    } catch (StudentRefused $e) {
        expect($e->getMessage())->toContain('Widen the Student ID number');
    }
    Learners::width($tenant, 5);
    $next = Learners::register($tenant, $registrar, Learners::input(['first_name' => 'Garmai', 'last_name' => 'Flomo']));
    expect($next->student_id)->toEndWith('-26-10000');
});

test('AC2: the prefix is the school code at issue time; a later code change never rewrites issued IDs', function () {
    $tenant = Learners::school('p16-issue-time');
    $student = Learners::register($tenant, Learners::registrar($tenant));
    $issued = $student->student_id;

    Tenant::query()->whereKey($tenant->id)->update(['school_code' => Identities::registrySchoolCode('p16-moved')]);

    expect(Identities::in($tenant, fn () => Student::query()->findOrFail($student->id)->student_id))->toBe($issued);
});

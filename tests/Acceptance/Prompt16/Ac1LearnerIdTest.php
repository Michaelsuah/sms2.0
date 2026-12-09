<?php

declare(strict_types=1);

use App\Modules\LearnerIdentity\Ids\LearnerIdAllocator;
use App\Modules\LearnerIdentity\Models\Learner;
use App\Modules\LearnerIdentity\Models\LearnerRegistration;
use App\Modules\Students\Actions\Registration;
use App\Modules\Students\Actions\StudentRefused;
use App\Modules\Students\Ids\StudentIdGenerator;
use App\Modules\Students\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Students\Learners;

// Prompt 16 AC1 (§10.2.2 A, D-08, D-52; LID-01): Learner IDs are central, sequential, locked and never reused.
// The concurrency half of "locked" is proven by Ac2ConcurrencyTest (100 parallel registrations across 3 schools).

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->a = Learners::school('p16-ac1-a');
    $this->b = Learners::school('p16-ac1-b');
    $this->registrarA = Learners::registrar($this->a);
    $this->registrarB = Learners::registrar($this->b);
});

test('AC1: Learner IDs come from ONE central sequence shared by every school, in the ALT-YEAR-NNNNNNNN format', function () {
    $first = Learners::register($this->a, $this->registrarA, Learners::input(['first_name' => 'Comfort', 'date_of_birth' => '2014-03-11']));
    $second = Learners::register($this->b, $this->registrarB, Learners::input(['first_name' => 'Garmai', 'last_name' => 'Flomo', 'date_of_birth' => '2013-07-02']));
    $third = Learners::register($this->a, $this->registrarA, Learners::input(['first_name' => 'Jallah', 'last_name' => 'Sumo', 'date_of_birth' => '2012-01-20', 'admitted_on' => '2027-01-10']));

    expect($first->learner_id)->toBe('ALT-2026-00000001')
        ->and($second->learner_id)->toBe('ALT-2026-00000002')
        // YEAR is the join year and informative only: the eight digits continue the one network sequence.
        ->and($third->learner_id)->toBe('ALT-2027-00000003')
        ->and(Learner::query()->pluck('sequence')->sort()->values()->all())->toBe([1, 2, 3])
        ->and((int) DB::connection('central')->table('code_counters')->where('scope_type', LearnerIdAllocator::SCOPE_TYPE)->value('next_value'))->toBe(4);
});

test('AC1: the identity record is central; the school keeps only its reference', function () {
    $student = Learners::register($this->a, $this->registrarA);

    expect(Schema::connection('central')->hasTable('learners'))->toBeTrue()
        ->and(Schema::connection('central')->hasTable('students'))->toBeFalse()
        ->and(LearnerRegistration::query()->where('tenant_id', $this->a->id)->value('status'))->toBe(LearnerRegistration::ACTIVE)
        ->and(LearnerRegistration::query()->where('tenant_id', $this->a->id)->value('student_id'))->toBe($student->student_id);
    Identities::in($this->a, fn () => expect(Schema::connection('tenant')->hasTable('learners'))->toBeFalse()
        ->and(Student::query()->value('learner_id'))->toBe($student->learner_id));
});

test('AC1: a Learner ID is permanent and an identity is never deleted', function () {
    Learners::register($this->a, $this->registrarA);
    $learner = Learner::query()->firstOrFail();

    expect(fn () => $learner->forceFill(['learner_id' => 'ALT-2026-99999999'])->save())->toThrow(LogicException::class)
        ->and(fn () => Learner::query()->firstOrFail()->delete())->toThrow(LogicException::class)
        ->and(Learner::query()->value('learner_id'))->toBe('ALT-2026-00000001');
});

test('AC1: a retried registration (same identity check) returns the same learner and student, and uses no number', function () {
    $input = Learners::input();
    [$one, $two] = Identities::in($this->a, function () use ($input) {
        $registration = app(Registration::class);
        $check = $registration->check($this->registrarA, $input);

        return [$registration->register($this->registrarA, $input, $check->requestId, null), $registration->register($this->registrarA, $input, $check->requestId, null)];
    });

    expect($two->id)->toBe($one->id)
        ->and(Learner::query()->count())->toBe(1)
        ->and(Identities::in($this->a, fn () => Student::query()->count()))->toBe(1)
        ->and((int) DB::connection('central')->table('code_counters')->where('scope_type', LearnerIdAllocator::SCOPE_TYPE)->value('next_value'))->toBe(2);
});

test('AC1: a failed school save after the central reservation never re-issues the number to another learner', function () {
    // The first registration reserves ALT-…-00000001 centrally, then the school transaction fails (the student ID
    // sequence is held). The number is spent, never handed to the next learner (D-08 "never reused").
    Identities::in($this->a, fn () => DB::connection('tenant')->table('student_id_sequences')->insert([
        'id' => (string) Str::ulid(), 'prefix' => app(StudentIdGenerator::class)->prefix(),
        'admission_year' => 2026, 'next_value' => 10_000, 'created_at' => now(), 'updated_at' => now(),
    ]));
    expect(fn () => Learners::register($this->a, $this->registrarA))->toThrow(StudentRefused::class);

    $next = Learners::register($this->b, $this->registrarB, Learners::input(['first_name' => 'Garmai', 'last_name' => 'Flomo']));

    expect($next->learner_id)->toBe('ALT-2026-00000002')
        ->and(LearnerRegistration::query()->where('tenant_id', $this->a->id)->value('status'))->toBe(LearnerRegistration::PENDING);
});

test('AC1: the Learner ID format is checked strictly and typed IDs are normalised', function () {
    expect(LearnerIdAllocator::format(2026, 1))->toBe('ALT-2026-00000001')
        ->and(LearnerIdAllocator::normalize(' alt-2026-00000042 '))->toBe('ALT-2026-00000042')
        ->and(LearnerIdAllocator::normalize('ALT-26-42'))->toBeNull()
        ->and(fn () => LearnerIdAllocator::format(2026, 100_000_000))->toThrow(InvalidArgumentException::class);
});

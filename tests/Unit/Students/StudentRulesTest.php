<?php

declare(strict_types=1);

use App\Modules\Admissions\Models\ApplicantStatus;
use App\Modules\LearnerIdentity\Ids\LearnerIdAllocator;
use App\Modules\LearnerIdentity\Matching\ExternalIdKey;
use App\Modules\LearnerIdentity\Matching\NameKey;
use App\Modules\Registry\Codes\StudentIdPrefix;
use App\Modules\Students\Ids\StudentIdGenerator;
use App\Modules\Students\Models\StudentStatus;
use App\Modules\Students\Support\LiberianPhone;

// Prompt 16 pure rules (§10.2.2 A–C, §10.2.3; ADR 0021 §4, §5, §9): ID formats, matching keys, phone numbers and the
// lifecycle transition table. No database.

test('Student ID format: CC-DD-SSSS-YY-NNNN with the width for new IDs', function () {
    expect(StudentIdGenerator::format('06-01-0001', 2026, 1, 4))->toBe('06-01-0001-26-0001')
        ->and(StudentIdGenerator::format('06-01-0001', 2026, 1, 6))->toBe('06-01-0001-26-000001')
        ->and(StudentIdGenerator::format('15-99-0999', 2031, 9999, 4))->toBe('15-99-0999-31-9999')
        ->and(StudentIdGenerator::format(StudentIdPrefix::fromSchoolCode('04002001'), 2026, 7, 4))->toBe('04-02-0001-26-0007')
        ->and(StudentIdGenerator::isWellFormed('06-01-0001-26-0001'))->toBeTrue()
        ->and(StudentIdGenerator::isWellFormed('06-01-0001-26-001'))->toBeFalse();
});

test('Learner ID format: ALT-YEAR-8 digits', function () {
    expect(LearnerIdAllocator::format(2026, 42))->toBe('ALT-2026-00000042')
        ->and(LearnerIdAllocator::isWellFormed('ALT-2026-00000042'))->toBeTrue()
        ->and(LearnerIdAllocator::isWellFormed('ALT-2026-0000042'))->toBeFalse()
        ->and(fn () => LearnerIdAllocator::format(1999, 1))->toThrow(InvalidArgumentException::class);
});

test('name keys ignore order, case, accents, punctuation and the middle name; the surname key catches spelling variants', function () {
    expect(NameKey::of('Musu', 'Kollie'))->toBe(NameKey::of('KOLLIE', 'musu'))
        ->and(NameKey::of('Zoé', "O'Neal"))->toBe(NameKey::of('Zoe', 'ONeal'))
        ->and(NameKey::ofFull('Musu Mary Kollie'))->toBe(NameKey::of('Musu', 'Kollie'))
        ->and(NameKey::surname('Kollie'))->toBe(NameKey::surname('Koli'))
        ->and(NameKey::initial(' comfort'))->toBe('c');
});

test('external identifiers compare without spaces, dashes or case', function () {
    expect(ExternalIdKey::number('moe 2026-001'))->toBe(ExternalIdKey::number('MOE2026001'))
        ->and(ExternalIdKey::authority('Ministry of  Education'))->toBe(ExternalIdKey::authority('ministry of education'));
});

test('Liberian phone numbers are stored as +231 and national digits; anything else is refused', function (string $input, ?string $stored) {
    expect(LiberianPhone::normalize($input))->toBe($stored);
})->with([
    ['0777 000 111', '+231777000111'],
    ['+231 77 700 0111', '+231777000111'],
    ['00231777000111', '+231777000111'],
    ['231886123456', '+231886123456'],
    ['(0)886-123-456', '+231886123456'],
    ['777000111', null],
    ['12345', null],
    ['call me', null],
]);

test('the lifecycle transition table: left learners are read-only until re-enrolled; graduates become alumni', function () {
    foreach ([StudentStatus::Withdrawn, StudentStatus::TransferredOut, StudentStatus::Graduated, StudentStatus::Alumni] as $left) {
        expect($left->hasLeft())->toBeTrue();
    }
    expect(StudentStatus::Registered->canBecome(StudentStatus::Enrolled))->toBeTrue()
        ->and(StudentStatus::Registered->canBecome(StudentStatus::Graduated))->toBeFalse()
        ->and(StudentStatus::Withdrawn->canBecome(StudentStatus::ReEnrolled))->toBeTrue()
        ->and(StudentStatus::Withdrawn->canBecome(StudentStatus::Enrolled))->toBeFalse()
        ->and(StudentStatus::Graduated->next())->toBe([StudentStatus::Alumni])
        ->and(StudentStatus::ReEnrolled->canBecome(StudentStatus::Enrolled))->toBeTrue();
    // Only year-on-year outcomes repeat (promoted again next year, repeating again); nothing else stays in place.
    foreach (StudentStatus::cases() as $status) {
        expect($status->canBecome($status))->toBe(in_array($status, [StudentStatus::Promoted, StudentStatus::Repeating], true), $status->value);
    }
});

test('the admissions steps go forward only; accepted and rejected are final', function () {
    expect(ApplicantStatus::Received->next())->toContain(ApplicantStatus::UnderReview)
        ->and(ApplicantStatus::Accepted->isOpen())->toBeFalse()
        ->and(ApplicantStatus::Rejected->isOpen())->toBeFalse();
});

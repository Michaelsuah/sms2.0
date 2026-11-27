<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Scope;

/**
 * What a school record is scoped by (§10.3.1, §16.2, AUZ-03). A policy builds one from the record it is asked about
 * and asks ScopeEvaluator whether the user's ACTIVE assignments (or ownership/link) cover it.
 */
final readonly class ScopeTarget
{
    private function __construct(
        public string $kind,
        public ?string $academicYearRef = null,
        public ?string $classRef = null,
        public ?string $subjectRef = null,
        public ?ReportType $reportType = null,
        public ?string $action = null,
        public ?string $studentRef = null,
        public ?string $ownerUserId = null,
    ) {}

    /** A class-subject record: marks, attendance, lessons of one subject in one class (subject teacher scope). */
    public static function classSubject(string $academicYearRef, string $classRef, string $subjectRef): self
    {
        return new self('class_subject', $academicYearRef, $classRef, $subjectRef);
    }

    /**
     * A grade-sheet action for a class (§10.3.1 table 30). $subjectRef narrows a Master Grade Sheet to one subject,
     * which a subject teacher may view, print and download for their own subject (never compile, never class-wide).
     */
    public static function gradeSheet(string $academicYearRef, string $classRef, ReportType $type, string $action, ?string $subjectRef = null): self
    {
        $type->permission($action);

        return new self('grade_sheet', $academicYearRef, $classRef, $subjectRef, $type, $action);
    }

    /** A record of one student that a parent may see only when formally linked (§16.2). */
    public static function linkedStudent(string $studentRef): self
    {
        return new self('linked_student', studentRef: $studentRef);
    }

    /** A record owned by one user: a student's own records, a staff member's own payslips (§16.1, §11.8). */
    public static function ownRecord(string $ownerUserId): self
    {
        return new self('own_record', ownerUserId: $ownerUserId);
    }
}

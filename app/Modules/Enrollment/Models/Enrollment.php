<?php

declare(strict_types=1);

namespace App\Modules\Enrollment\Models;

use App\Modules\Classes\Models\ClassSection;
use App\Modules\Students\Models\Student;
use App\Support\Database\Concerns\DatedRecord;
use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Student × class section × academic year, with status and dates (§10.2, §10.2.3; STU-05). One open enrolment per
 * student and year (database constraint). Over-age learners are never blocked: no age is checked anywhere.
 *
 * @property string $id
 * @property string $student_id
 * @property string $academic_year_id
 * @property string $class_section_id
 * @property EnrollmentStatus $status
 * @property CarbonImmutable $effective_from
 * @property CarbonImmutable|null $effective_to
 * @property string|null $placement_reason
 * @property string|null $over_capacity_reason
 * @property-read Student $student
 * @property-read ClassSection $section
 */
final class Enrollment extends TenantModel
{
    use DatedRecord;

    protected $table = 'enrollments';

    /** @var list<string> */
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        self::deleting(fn () => throw new \LogicException('Enrolment history is never deleted (§10.2.3).'));
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<ClassSection, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(ClassSection::class, 'class_section_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => EnrollmentStatus::class, 'effective_from' => 'immutable_date', 'effective_to' => 'immutable_date'];
    }
}

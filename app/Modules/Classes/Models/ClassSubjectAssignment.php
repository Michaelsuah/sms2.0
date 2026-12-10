<?php

declare(strict_types=1);

namespace App\Modules\Classes\Models;

use App\Modules\Authorization\Scope\ScopeEvaluator;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Subjects\Models\Subject;
use App\Support\Database\Concerns\DatedRecord;
use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Class × subject × teacher × academic year, with dates (§10.3 Class-Subject Management; CLS-01). The source of the
 * subject teacher's assignment scope (§10.3.1 table, §16.2; AUZ-03). One open teacher per class and subject; a change
 * of teacher ends this row and starts another.
 *
 * @property string $id
 * @property string $academic_year_id
 * @property string $class_section_id
 * @property string $subject_id
 * @property string $staff_id
 * @property CarbonImmutable $effective_from
 * @property CarbonImmutable|null $effective_to
 * @property string $reason
 * @property-read ClassSection $section
 * @property-read Subject $subject
 * @property-read StaffMember $staff
 */
final class ClassSubjectAssignment extends TenantModel
{
    use DatedRecord;

    protected $table = 'class_subject_assignments';

    /** @var list<string> */
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        // Access follows the active assignment at once, even later in the same request (ScopeEvaluator memo).
        self::saved(fn () => ScopeEvaluator::forgetResolved());
    }

    /** @return BelongsTo<ClassSection, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(ClassSection::class, 'class_section_id');
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<StaffMember, $this> */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'staff_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['effective_from' => 'immutable_date', 'effective_to' => 'immutable_date'];
    }
}

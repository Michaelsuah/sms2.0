<?php

declare(strict_types=1);

namespace App\Modules\ClassSponsors\Models;

use App\Modules\Authorization\Scope\ScopeEvaluator;
use App\Modules\Classes\Models\ClassSection;
use App\Modules\Staff\Models\StaffMember;
use App\Support\Database\Concerns\DatedRecord;
use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A Class Sponsor or Assistant Sponsor assignment (§10.3.1; CLS-02): class section, academic year, staff member, type,
 * dates, who assigned and why. Exactly one open primary per class (database constraint plus a locked check). Access
 * always follows the active assignment; history is kept.
 *
 * @property string $id
 * @property string $academic_year_id
 * @property string $class_section_id
 * @property string $staff_id
 * @property SponsorType $type
 * @property CarbonImmutable $effective_from
 * @property CarbonImmutable|null $effective_to
 * @property string $assigned_by
 * @property string $reason
 * @property string|null $ended_by
 * @property string|null $end_reason
 * @property-read ClassSection $section
 * @property-read StaffMember $staff
 */
final class ClassSponsorAssignment extends TenantModel
{
    use DatedRecord;

    protected $table = 'class_sponsor_assignments';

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

    /** @return BelongsTo<StaffMember, $this> */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'staff_id');
    }

    /** @return HasMany<AssistantSponsorGrant, $this> */
    public function grants(): HasMany
    {
        return $this->hasMany(AssistantSponsorGrant::class, 'class_sponsor_assignment_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type' => SponsorType::class, 'effective_from' => 'immutable_date', 'effective_to' => 'immutable_date'];
    }
}

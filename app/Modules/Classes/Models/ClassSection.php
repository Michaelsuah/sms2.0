<?php

declare(strict_types=1);

namespace App\Modules\Classes\Models;

use App\Modules\AcademicCalendar\Api\YearRef;
use App\Modules\Classes\Support\OpenYear;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A class section for one academic year, such as Grade 10A in 2026/2027 (§10.3; CLS-01). Capacity is optional; a full
 * section still accepts a learner when a reason is given (D17-2).
 *
 * @property string $id
 * @property string $academic_year_id
 * @property string $class_level_id
 * @property string $name
 * @property int|null $capacity
 * @property-read ClassLevel $level
 */
final class ClassSection extends TenantModel
{
    protected $table = 'class_sections';

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @return BelongsTo<ClassLevel, $this> */
    public function level(): BelongsTo
    {
        return $this->belongsTo(ClassLevel::class, 'class_level_id');
    }

    /** The academic year, read through the AcademicCalendar API (§9.11.6). */
    public function year(): YearRef
    {
        return OpenYear::find($this->academic_year_id);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['capacity' => 'integer'];
    }
}

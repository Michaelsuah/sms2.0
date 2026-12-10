<?php

declare(strict_types=1);

namespace App\Modules\Staff\Models;

use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A position a staff member holds, with its department and dates (§10.10 "positions; departments; start and end
 * dates"). A change of position ends the current row and starts a new one, so the employment history is kept.
 *
 * @property string $id
 * @property string $staff_id
 * @property string $title
 * @property string|null $department_id
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property-read Department|null $department
 */
final class StaffPosition extends TenantModel
{
    protected $table = 'staff_positions';

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date', 'ends_on' => 'immutable_date'];
    }
}

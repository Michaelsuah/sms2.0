<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One registration of a learner at a school (§10.2.2 A "registration history"): the tenant reference, the school code
 * and Student ID at issue time, admission and departure dates. Nothing about what happened at the school.
 *
 * @property string $id
 * @property string $learner_id
 * @property string|null $original_learner_id
 * @property string $tenant_id
 * @property string $school_code
 * @property string|null $student_id
 * @property int|null $admission_year
 * @property CarbonImmutable|null $admitted_on
 * @property CarbonImmutable|null $departed_on
 * @property string $status pending | active | departed
 * @property string|null $verification_method
 * @property string|null $verification_note
 * @property string $registration_key
 */
final class LearnerRegistration extends CentralModel
{
    public const PENDING = 'pending';

    public const ACTIVE = 'active';

    public const DEPARTED = 'departed';

    protected $table = 'learner_registrations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['admitted_on' => 'immutable_date', 'departed_on' => 'immutable_date', 'admission_year' => 'integer'];
    }

    protected static function booted(): void
    {
        self::deleting(fn () => throw new \LogicException('Registration history is never deleted (§10.2.2 A).'));
    }

    /** @return BelongsTo<Learner, $this> */
    public function learner(): BelongsTo
    {
        return $this->belongsTo(Learner::class, 'learner_id');
    }
}

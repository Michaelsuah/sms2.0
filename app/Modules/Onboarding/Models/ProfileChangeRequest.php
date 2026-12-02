<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Models;

use App\Support\Database\CentralModel;
use App\Support\Encryption\SensitiveEncryptedArray;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A school's request to change its central profile (§8.5 "submit change requests (for example, a new Principal),
 * which AfroLandTech applies", PLT-03). Submitted by the school, applied or declined by AfroLandTech
 * (onboarding.manage). The requester is an opaque school reference, never a name.
 *
 * @property string $id
 * @property string $reference
 * @property string $school_profile_id
 * @property string $tenant_id
 * @property string $field
 * @property array<string, mixed> $proposed
 * @property string|null $message
 * @property string $status
 * @property string $requested_by_ref
 * @property CarbonImmutable $requested_at
 * @property string|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_reason
 * @property-read SchoolProfile $profile
 */
final class ProfileChangeRequest extends CentralModel
{
    public const SUBMITTED = 'submitted';

    public const APPLIED = 'applied';

    public const DECLINED = 'declined';

    /** Fields a school may ask to change, with their plain labels. */
    public const FIELDS = [
        'principal' => 'New Principal',
        'school_name' => 'School name',
        'address' => 'Address or community',
        'category' => 'School category',
        'levels' => 'School levels',
        'estimated_enrolment' => 'Estimated enrolment',
        'other' => 'Something else',
    ];

    protected $table = 'profile_change_requests';

    protected $guarded = ['id'];

    protected $hidden = ['proposed'];

    protected function casts(): array
    {
        return ['proposed' => SensitiveEncryptedArray::class, 'requested_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime'];
    }

    public static function newReference(): string
    {
        return 'PCR-'.Str::upper(Str::random(8));
    }

    /** @return BelongsTo<SchoolProfile, $this> */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(SchoolProfile::class, 'school_profile_id');
    }

    public function fieldLabel(): string
    {
        return self::FIELDS[$this->field] ?? $this->field;
    }
}

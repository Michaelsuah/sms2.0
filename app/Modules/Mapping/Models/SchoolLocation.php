<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Models;

use App\Modules\Onboarding\Models\SchoolProfile;
use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One capture or correction of a school's location, waiting for or past verification (§8.8.2, MAP-01). The location
 * IN FORCE stays on the school profile; this row changes it only when a different person verifies it (D-60).
 * Written only through SchoolLocations.
 *
 * @property string $id
 * @property string $school_profile_id
 * @property string $latitude
 * @property string $longitude
 * @property CaptureMethod $method
 * @property string|null $accuracy_m
 * @property string $source platform | school | onboarding
 * @property string $captured_by_domain platform | school
 * @property string $captured_by
 * @property string|null $captured_by_tenant_id
 * @property list<string>|null $contributor_ids
 * @property CarbonImmutable $captured_at
 * @property CarbonImmutable $submitted_at
 * @property bool $offline
 * @property LocationStatus $status
 * @property string|null $approval_request_id
 * @property string|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_reason
 * @property list<string>|null $checks
 * @property string|null $note
 * @property string|null $photo_file_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read SchoolProfile $profile
 * @property-read LocationCorrectionRequest|null $correction
 */
final class SchoolLocation extends CentralModel
{
    protected $table = 'school_locations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'method' => CaptureMethod::class, 'status' => LocationStatus::class, 'offline' => 'boolean',
            'contributor_ids' => 'array', 'checks' => 'array',
            'captured_at' => 'immutable_datetime', 'submitted_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<SchoolProfile, $this> */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(SchoolProfile::class, 'school_profile_id');
    }

    /** @return HasOne<LocationCorrectionRequest, $this> */
    public function correction(): HasOne
    {
        return $this->hasOne(LocationCorrectionRequest::class, 'school_location_id');
    }

    /**
     * The approval payload: exactly what the verifier sees and approves (ApprovalService binds it by SHA-256).
     *
     * @return array<string, string>
     */
    public function approvalPayload(string $schoolCode): array
    {
        return ['school_code' => $schoolCode, 'latitude' => $this->latitude, 'longitude' => $this->longitude, 'method' => $this->method->value];
    }
}

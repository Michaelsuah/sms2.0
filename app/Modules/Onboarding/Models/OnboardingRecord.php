<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Models;

use App\Modules\Registry\Models\County;
use App\Modules\Registry\Models\District;
use App\Modules\Registry\Models\School;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Database\CentralModel;
use App\Support\Encryption\SensitiveEncrypted;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * A school onboarding record (Prompt 12 task 1, §8.5 profile table, GEO-04, PLT-02). Central: it describes a future
 * platform customer. Contacts are personal data: encrypted at rest and shown only to holders of
 * onboarding.contacts_view (§8.5 "restricted to authorized platform roles"). Written only through OnboardingService.
 *
 * @property string $id
 * @property string $reference
 * @property OnboardingStatus $status
 * @property string $source
 * @property string $school_name
 * @property string|null $county_id
 * @property string|null $district_id
 * @property string|null $category_id
 * @property list<string>|null $level_ids
 * @property string|null $address
 * @property string|null $latitude
 * @property string|null $longitude
 * @property string|null $location_method device | pin | manual (Prompt 14)
 * @property string|null $location_accuracy_m
 * @property int|null $estimated_enrolment
 * @property string|null $operating_currency
 * @property string|null $plan_key
 * @property string|null $principal_name
 * @property string|null $principal_phone
 * @property string|null $principal_email
 * @property string|null $admin_name
 * @property string|null $admin_email
 * @property string|null $admin_phone
 * @property string|null $principal_photo_file_id
 * @property string|null $school_photo_file_id
 * @property string|null $created_by
 * @property list<string>|null $editor_ids
 * @property string|null $submitted_by
 * @property CarbonImmutable|null $submitted_at
 * @property string|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_reason
 * @property string|null $school_id
 * @property string|null $tenant_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read County|null $county
 * @property-read District|null $district
 * @property-read SchoolCategory|null $category
 * @property-read School|null $school
 * @property-read Tenant|null $tenant
 * @property-read ProvisioningRun|null $run
 */
final class OnboardingRecord extends CentralModel
{
    protected $table = 'onboarding_records';

    protected $guarded = ['id'];

    /** Personal data never leaves the model by serialisation. */
    protected $hidden = ['principal_name', 'principal_phone', 'principal_email', 'admin_name', 'admin_email', 'admin_phone'];

    protected function casts(): array
    {
        return [
            'status' => OnboardingStatus::class,
            'level_ids' => 'array',
            'editor_ids' => 'array',
            'estimated_enrolment' => 'integer',
            'principal_name' => SensitiveEncrypted::class,
            'principal_phone' => SensitiveEncrypted::class,
            'principal_email' => SensitiveEncrypted::class,
            'admin_name' => SensitiveEncrypted::class,
            'admin_email' => SensitiveEncrypted::class,
            'admin_phone' => SensitiveEncrypted::class,
            'submitted_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public static function newReference(): string
    {
        return 'ONB-'.Str::upper(Str::random(8));
    }

    /** @return BelongsTo<County, $this> */
    public function county(): BelongsTo
    {
        return $this->belongsTo(County::class);
    }

    /** @return BelongsTo<District, $this> */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    /** @return BelongsTo<SchoolCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(SchoolCategory::class);
    }

    /** @return BelongsTo<School, $this> */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return HasOne<ProvisioningRun, $this> */
    public function run(): HasOne
    {
        return $this->hasOne(ProvisioningRun::class);
    }

    /** D12-1 (security review S12-2): anyone who prepared, changed or submitted the record. */
    public function preparedBy(string $userId): bool
    {
        return in_array($userId, [$this->created_by, $this->submitted_by, ...($this->editor_ids ?? [])], true);
    }

    public function addEditor(string $userId): void
    {
        $this->editor_ids = array_values(array_unique([...($this->editor_ids ?? []), $userId]));
    }

    /** @return list<string> level names in list order */
    public function levelNames(): array
    {
        return SchoolLevel::query()->whereIn('id', $this->level_ids ?? [])->ordered()->pluck('name')->all();
    }
}

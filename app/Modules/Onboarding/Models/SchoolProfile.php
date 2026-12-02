<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Models;

use App\Modules\Registry\Models\School;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The central onboarding profile of a provisioned school (§8.5 "AfroLandTech's administrative record of the school",
 * GEO-04, PLT-03). The school views it read-only and asks for changes; AfroLandTech applies them (ProfileChanges).
 * Coordinates stay central and Pending until verified (§8.8, Prompt 14). The public profile is unpublished until the
 * school completes it and AfroLandTech moderates it (§15.6, Prompt 33).
 *
 * @property string $id
 * @property string $school_id
 * @property string $tenant_id
 * @property string|null $onboarding_record_id
 * @property string $category_id
 * @property string|null $address
 * @property string|null $latitude
 * @property string|null $longitude
 * @property string $location_status
 * @property int $estimated_enrolment
 * @property string $operating_currency
 * @property string|null $principal_photo_file_id
 * @property string|null $school_photo_file_id
 * @property string $public_profile_status
 * @property array<string, mixed>|null $public_profile_fields
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read School $school
 * @property-read Tenant $tenant
 * @property-read SchoolCategory $category
 */
final class SchoolProfile extends CentralModel
{
    protected $table = 'school_profiles';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['estimated_enrolment' => 'integer', 'public_profile_fields' => 'array', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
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

    /** @return BelongsTo<SchoolCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(SchoolCategory::class);
    }

    /** @return BelongsToMany<SchoolLevel, $this> */
    public function levels(): BelongsToMany
    {
        return $this->belongsToMany(SchoolLevel::class, 'school_profile_levels', 'school_profile_id', 'school_level_id')->orderBy('position');
    }

    /** @return HasMany<PrincipalContact, $this> */
    public function principals(): HasMany
    {
        return $this->hasMany(PrincipalContact::class)->orderByDesc('effective_from')->orderByDesc('created_at');
    }

    public function currentPrincipal(): ?PrincipalContact
    {
        return $this->principals()->whereNull('effective_to')->first();
    }

    /** @return HasMany<SchoolProfileHistory, $this> */
    public function history(): HasMany
    {
        return $this->hasMany(SchoolProfileHistory::class)->orderByDesc('changed_at');
    }

    public static function forTenant(string $tenantId): ?self
    {
        return self::query()->where('tenant_id', $tenantId)->first();
    }
}

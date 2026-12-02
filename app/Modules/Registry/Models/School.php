<?php

declare(strict_types=1);

namespace App\Modules\Registry\Models;

use App\Modules\Registry\Codes\RegistryRefused;
use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * School registry record (§8.5): permanent 8-digit code = registration district code + 3-digit sequence (max 999).
 * The code is the school's permanent public identifier; the internal tenant_id is separate and never shown. The
 * registration district never changes (D-39); the CURRENT administrative district is a dated assignment
 * (school_district_assignments, CurrentDistrict). Prompt 12 adds the onboarding profile and the tenant link.
 *
 * @property string $id
 * @property string $registration_district_id
 * @property string $code
 * @property int $sequence
 * @property string $name
 * @property RegistryStatus $status
 * @property string|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read District $registrationDistrict
 */
final class School extends CentralModel
{
    use PermanentCode;

    protected $table = 'schools';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['status' => RegistryStatus::class, 'sequence' => 'integer', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    /** §8.5: a code must begin with its parent's code; a missing parent is refused. Checked on every insert path. */
    protected static function booted(): void
    {
        self::creating(function (self $record) {
            $parentCode = District::query()->whereKey($record->registration_district_id)->value('code');
            if (! is_string($parentCode) || ! str_starts_with((string) $record->code, $parentCode)) {
                throw new RegistryRefused('The code must begin with its parent\'s code, and the parent must exist (§8.5).');
            }
        });
    }

    protected static function permanentAttributes(): array
    {
        return ['code', 'sequence', 'registration_district_id'];
    }

    /** @return BelongsTo<District, $this> */
    public function registrationDistrict(): BelongsTo
    {
        return $this->belongsTo(District::class, 'registration_district_id');
    }

    /** @return HasMany<SchoolDistrictAssignment, $this> */
    public function districtAssignments(): HasMany
    {
        return $this->hasMany(SchoolDistrictAssignment::class)->orderBy('effective_from');
    }

    public function isActive(): bool
    {
        return $this->status === RegistryStatus::Active;
    }

    public function label(): string
    {
        return $this->code.' '.$this->name;
    }
}

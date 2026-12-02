<?php

declare(strict_types=1);

namespace App\Modules\Registry\Models;

use App\Modules\Registry\Codes\RegistryRefused;
use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Education district (§8.5): permanent 5-digit code = county code + 3-digit sequence from the county's own counter.
 * A county never has more than 99 districts (D-52). A rename changes only the name (D-39); merges and splits create
 * new districts and reassign schools by dated assignment.
 *
 * @property string $id
 * @property string $county_id
 * @property string $code
 * @property int $sequence
 * @property string $name
 * @property RegistryStatus $status
 * @property string|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read County $county
 */
final class District extends CentralModel
{
    use PermanentCode;

    protected $table = 'districts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['status' => RegistryStatus::class, 'sequence' => 'integer', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    /** §8.5: a code must begin with its parent's code; a missing parent is refused. Checked on every insert path. */
    protected static function booted(): void
    {
        self::creating(function (self $record) {
            $parentCode = County::query()->whereKey($record->county_id)->value('code');
            if (! is_string($parentCode) || ! str_starts_with((string) $record->code, $parentCode)) {
                throw new RegistryRefused('The code must begin with its parent\'s code, and the parent must exist (§8.5).');
            }
        });
    }

    protected static function permanentAttributes(): array
    {
        return ['code', 'sequence', 'county_id'];
    }

    /** @return BelongsTo<County, $this> */
    public function county(): BelongsTo
    {
        return $this->belongsTo(County::class);
    }

    /** Schools REGISTERED in this district (code prefix). Schools currently assigned: CurrentDistrict. @return HasMany<School, $this> */
    public function registeredSchools(): HasMany
    {
        return $this->hasMany(School::class, 'registration_district_id');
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

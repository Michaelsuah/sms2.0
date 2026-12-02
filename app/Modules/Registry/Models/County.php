<?php

declare(strict_types=1);

namespace App\Modules\Registry\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Education county (§8.5): permanent 2-digit code from the platform county counter, in registration order.
 * Only RegisterCounty creates one; only UpdateRegistryRecord changes its name or status.
 *
 * @property string $id
 * @property string $country_id
 * @property string $code
 * @property int $sequence
 * @property string $name
 * @property RegistryStatus $status
 * @property string|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class County extends CentralModel
{
    use PermanentCode;

    protected $table = 'counties';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['status' => RegistryStatus::class, 'sequence' => 'integer', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    protected static function permanentAttributes(): array
    {
        return ['code', 'sequence', 'country_id'];
    }

    /** @return BelongsTo<Country, $this> */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /** @return HasMany<District, $this> */
    public function districts(): HasMany
    {
        return $this->hasMany(District::class);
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

<?php

declare(strict_types=1);

namespace App\Modules\Registry\Models;

use App\Support\Database\CentralModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Country reference of the geographic registry (§8.8.5, GEO-06): more countries can be added later without redesigning
 * the registry. Liberia (LR) is seeded by the migration.
 *
 * @property string $id
 * @property string $code
 * @property string $name
 */
final class Country extends CentralModel
{
    use PermanentCode;

    public const LIBERIA = 'LR';

    protected $table = 'countries';

    protected $guarded = ['id'];

    protected static function permanentAttributes(): array
    {
        return ['code'];
    }

    /** @return HasMany<County, $this> */
    public function counties(): HasMany
    {
        return $this->hasMany(County::class);
    }
}

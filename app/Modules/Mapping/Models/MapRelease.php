<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * A versioned base-map release (D-62, §8.8.3 "deployed as versioned files with recorded source, date, version, size,
 * checksum, attribution, update and rollback procedure, and backup requirement"). Prepared off-server; registered
 * and activated through MapReleases.
 *
 * @property string $id
 * @property string $version
 * @property string $environment development | production
 * @property string $source
 * @property CarbonImmutable $source_date
 * @property string $tool
 * @property int $size_bytes
 * @property string $sha256
 * @property array<string, array{sha256: string, size: int}> $files
 * @property string $attribution
 * @property string $licence_notes
 * @property string $backup_requirement
 * @property string $status registered | active | retired
 * @property string|null $previous_version
 * @property string|null $registered_by
 * @property CarbonImmutable $registered_at
 * @property string|null $activated_by
 * @property CarbonImmutable|null $activated_at
 * @property CarbonImmutable|null $retired_at
 */
final class MapRelease extends CentralModel
{
    protected $table = 'map_releases';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'files' => 'array', 'size_bytes' => 'integer', 'source_date' => 'immutable_date',
            'registered_at' => 'immutable_datetime', 'activated_at' => 'immutable_datetime', 'retired_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }

    public static function active(): ?self
    {
        return self::query()->where('status', 'active')->first();
    }
}

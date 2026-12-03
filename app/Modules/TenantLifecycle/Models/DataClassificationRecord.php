<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * Central copy of the §9.10.4 classification registry (config/data_classification.php), synced by
 * ClassificationSync so the approval screen and reports can read it.
 *
 * @property string $object
 * @property string $kind
 * @property int $category
 * @property bool $academic_record
 * @property string $module
 * @property string $description
 * @property CarbonImmutable $synced_at
 */
final class DataClassificationRecord extends CentralModel
{
    protected $table = 'data_classifications';

    protected $primaryKey = 'object';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $guarded = [];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return [];
    }

    protected function casts(): array
    {
        return ['category' => 'integer', 'academic_record' => 'boolean', 'synced_at' => 'immutable_datetime'];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Models;

use App\Modules\FeatureManagement\Catalog\ActivationClass;
use App\Modules\FeatureManagement\Catalog\FeatureLevel;
use App\Modules\FeatureManagement\Catalog\ReleaseStatus;
use App\Support\Database\CentralModel;

/**
 * One catalog entry (FEA-01, §8.7.1). Written by FeatureCatalogSync from the code catalog; the release status is
 * then managed by authorized platform administrators (§8.7.2).
 *
 * @property string $id
 * @property string $key
 * @property string $name
 * @property string $description
 * @property FeatureLevel $level
 * @property string|null $parent_key
 * @property ActivationClass $activation_class
 * @property string $domain
 * @property ReleaseStatus $release_status
 * @property bool $deactivatable
 * @property string|null $production_gate
 * @property list<string> $default_permissions
 * @property list<string> $background_jobs
 * @property string $sections
 * @property int $catalog_version
 */
final class Feature extends CentralModel
{
    protected $table = 'features';

    protected $guarded = ['id'];

    /** @return array<string, string|class-string> */
    protected function casts(): array
    {
        return [
            'level' => FeatureLevel::class,
            'activation_class' => ActivationClass::class,
            'release_status' => ReleaseStatus::class,
            'deactivatable' => 'boolean',
            'default_permissions' => 'array',
            'background_jobs' => 'array',
            'catalog_version' => 'integer',
        ];
    }
}

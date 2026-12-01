<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Models;

use App\Support\Database\CentralModel;

/**
 * "feature_key requires requires_key" (§8.7.1, §8.7.2). source = catalog (from §21/§29; never removable in the UI) or
 * admin (configured by a platform administrator).
 *
 * @property string $id
 * @property string $feature_key
 * @property string $requires_key
 * @property string $source
 * @property string|null $created_by
 */
final class FeatureDependency extends CentralModel
{
    public const SOURCE_CATALOG = 'catalog';

    public const SOURCE_ADMIN = 'admin';

    protected $table = 'feature_dependencies';

    protected $guarded = ['id'];
}

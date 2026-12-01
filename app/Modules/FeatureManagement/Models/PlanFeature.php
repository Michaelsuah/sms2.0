<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Models;

use App\Support\Database\CentralModel;

/**
 * @property string $id
 * @property string $plan_id
 * @property string $feature_key
 * @property string|null $added_by
 */
final class PlanFeature extends CentralModel
{
    protected $table = 'plan_features';

    protected $guarded = ['id'];
}

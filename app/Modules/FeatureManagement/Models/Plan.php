<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Models;

use App\Support\Database\CentralModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A subscription plan's feature entitlements (§8.7.2 "activate features from a subscription plan's entitlements").
 * Prices are NOT here: subscription pricing is Prompt 26 and is supplied by AfroLandTech (D-34, EV-11). No plan is
 * seeded: plans are created by AfroLandTech platform administrators.
 *
 * @property string $id
 * @property string $key
 * @property string $name
 * @property string|null $description
 * @property bool $is_active
 */
final class Plan extends CentralModel
{
    protected $table = 'plans';

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return HasMany<PlanFeature, $this> */
    public function features(): HasMany
    {
        return $this->hasMany(PlanFeature::class, 'plan_id');
    }

    /** @return list<string> */
    public function featureKeys(): array
    {
        return array_values($this->features()->pluck('feature_key')->all());
    }
}

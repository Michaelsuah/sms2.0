<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * An authorized school-level override with a reason and optional end date (§8.7.2). Never deleted: revoking sets
 * revoked_at. An override is in force from starts_at until ends_at (exclusive) unless revoked.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $feature_key
 * @property OverrideEffect $effect
 * @property string $reason
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property string $approved_by
 * @property CarbonImmutable|null $revoked_at
 * @property string|null $revoked_by
 * @property string|null $revoke_reason
 */
final class TenantFeatureOverride extends CentralModel
{
    protected $table = 'tenant_feature_overrides';

    protected $guarded = ['id'];

    /** @return array<string, string|class-string> */
    protected function casts(): array
    {
        return [
            'effect' => OverrideEffect::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeInForce(Builder $query, CarbonImmutable $at): Builder
    {
        return $query->whereNull('revoked_at')->where('starts_at', '<=', $at)
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $at));
    }
}

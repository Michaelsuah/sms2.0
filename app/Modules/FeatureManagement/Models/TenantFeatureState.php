<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Models;

use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * The activation state of one feature for one school (D-66, FEA-04). Only ActivationService writes it, under a row
 * lock; every change also appends a TenantFeatureStateChange and an audit event. Never deleted (§8.7.4).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $feature_key
 * @property FeatureState $state
 * @property CarbonImmutable|null $activate_at
 * @property CarbonImmutable|null $deactivate_at
 * @property FeatureState|null $deactivate_to
 * @property array<string, array{action: string, reason?: string}>|null $scheduled_resolutions
 * @property string|null $scheduled_reason
 * @property string|null $scheduled_by
 * @property string|null $changed_by
 * @property int $version
 * @property CarbonImmutable $updated_at
 */
final class TenantFeatureState extends CentralModel
{
    protected $table = 'tenant_feature_states';

    protected $guarded = ['id'];

    /** @return array<string, string|class-string> */
    protected function casts(): array
    {
        return [
            'state' => FeatureState::class,
            'deactivate_to' => FeatureState::class,
            'activate_at' => 'immutable_datetime',
            'deactivate_at' => 'immutable_datetime',
            'scheduled_resolutions' => 'array',
            'version' => 'integer',
            'updated_at' => 'immutable_datetime',
        ];
    }
}

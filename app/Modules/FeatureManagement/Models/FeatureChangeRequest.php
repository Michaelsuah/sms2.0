<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * A school's request to activate or deactivate a feature (§8.4.1 "sees its active modules and requests changes",
 * §29.C "Feature activation: PR I, SA I"). A school can never change a state itself (§22): an AfroLandTech platform
 * administrator decides, and an approval is carried out through ActivationService like any other change.
 * requested_by is the school user's ID in that school's database; no name or contact detail is stored centrally.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $feature_key
 * @property string $requested_change
 * @property string $reason
 * @property string $requested_by
 * @property ChangeRequestStatus $status
 * @property string|null $decided_by
 * @property string|null $decision_note
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable $created_at
 */
final class FeatureChangeRequest extends CentralModel
{
    protected $table = 'feature_change_requests';

    protected $guarded = ['id'];

    /** @return array<string, string|class-string> */
    protected function casts(): array
    {
        return [
            'status' => ChangeRequestStatus::class,
            'decided_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}

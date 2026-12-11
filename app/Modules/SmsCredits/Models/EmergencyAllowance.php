<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * A school's D-31 emergency allowance for one academic term (D18-1). The allowance is a limit on emergency use in the
 * term, renewed each term; it is never credits added to the ordinary balance. Use is SUM(emergency_use) in the term.
 *
 * @property string $id
 * @property string $account_id
 * @property string $tenant_id
 * @property string $term_key
 * @property string $term_label
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property int $allowance_credits
 */
final class EmergencyAllowance extends CentralModel
{
    protected $table = 'sms_emergency_allowances';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'allowance_credits' => 'integer'];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * A platform-defined term (D18-1): used for the emergency allowance only when a school has neither a dated top-level
 * calendar period nor an active academic year. Entered by AfroLandTech platform administrators; never invented.
 *
 * @property string $id
 * @property string $label
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property string $created_by
 */
final class PlatformTerm extends CentralModel
{
    protected $table = 'sms_platform_terms';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date', 'ends_on' => 'immutable_date'];
    }
}

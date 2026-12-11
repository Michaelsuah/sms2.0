<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;

/**
 * A reusable SMS body the school saved (§12.3 "SMS templates (reusable message bodies with placeholders)").
 *
 * @property string $id
 * @property string $name
 * @property string $body
 * @property string $created_by
 * @property string|null $updated_by
 * @property CarbonImmutable|null $retired_at
 */
final class SmsTemplate extends TenantModel
{
    protected $table = 'sms_templates';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['retired_at' => 'immutable_datetime'];
    }
}

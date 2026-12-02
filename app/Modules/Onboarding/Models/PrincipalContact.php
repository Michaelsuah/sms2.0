<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Models;

use App\Support\Database\CentralModel;
use App\Support\Encryption\SensitiveEncrypted;
use Carbon\CarbonImmutable;

/**
 * Dated Principal contact history (§8.5 "Kept as dated history when the Principal changes"). Personal data: encrypted,
 * hidden from serialisation and shown only to holders of onboarding.contacts_view. Rows are never edited except to
 * close the current one (effective_to) when a new Principal is recorded.
 *
 * @property string $id
 * @property string $school_profile_id
 * @property string $name
 * @property string|null $phone
 * @property string|null $email
 * @property CarbonImmutable $effective_from
 * @property CarbonImmutable|null $effective_to
 * @property string $reason
 * @property string|null $recorded_by
 * @property CarbonImmutable $created_at
 */
final class PrincipalContact extends CentralModel
{
    public const UPDATED_AT = null;

    protected $table = 'principal_contacts';

    protected $guarded = ['id'];

    protected $hidden = ['name', 'phone', 'email'];

    protected function casts(): array
    {
        return ['name' => SensitiveEncrypted::class, 'phone' => SensitiveEncrypted::class, 'email' => SensitiveEncrypted::class,
            'effective_from' => 'immutable_date', 'effective_to' => 'immutable_date', 'created_at' => 'immutable_datetime'];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Models;

use App\Support\Database\CentralModel;
use App\Support\Encryption\SensitiveEncryptedArray;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * Append-only history of profile changes (§8.5 "corrected through audited platform actions"). Before/after are
 * encrypted because a Principal change carries personal data.
 *
 * @property string $id
 * @property string $school_profile_id
 * @property string $field
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 * @property string $reason
 * @property string|null $change_request_id
 * @property string|null $changed_by
 * @property CarbonImmutable $changed_at
 */
final class SchoolProfileHistory extends CentralModel
{
    public $timestamps = false;

    protected $table = 'school_profile_history';

    protected $guarded = ['id'];

    protected $hidden = ['before', 'after'];

    protected function casts(): array
    {
        return ['before' => SensitiveEncryptedArray::class, 'after' => SensitiveEncryptedArray::class, 'changed_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('Profile history is append-only.'));
        self::deleting(fn () => throw new LogicException('Profile history is append-only.'));
    }
}

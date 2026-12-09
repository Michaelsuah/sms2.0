<?php

declare(strict_types=1);

namespace App\Modules\Students\Models;

use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;

/**
 * Identifier history of a student (§10.2.2 A, D, E): the Learner ID reference (a merge appends a new row and closes the
 * old one), the Student ID, and external identifiers. Never edited except to close a row (valid_to).
 *
 * @property string $id
 * @property string $student_id
 * @property string $kind learner_id | student_id | external
 * @property string $value
 * @property string|null $authority
 * @property string|null $verification_method
 * @property CarbonImmutable $valid_from
 * @property CarbonImmutable|null $valid_to
 * @property string|null $reason
 * @property string|null $recorded_by
 */
final class StudentIdentifier extends TenantModel
{
    protected $table = 'student_identifiers';

    protected $guarded = ['id'];

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['valid_from' => 'immutable_datetime', 'valid_to' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        self::updating(function (self $row) {
            if (array_diff(array_keys($row->getDirty()), ['valid_to']) !== []) {
                throw new \LogicException('Identifier history is only ever closed, never rewritten.');
            }
        });
        self::deleting(fn () => throw new \LogicException('Identifier history is never deleted.'));
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Models\School;

use App\Support\Database\TenantModel;

/**
 * School-specific Student ID sequence (§10.2.2 B, D-52): one row per (prefix, admission year), consumed by
 * StudentIdGenerator under a row lock (Prompt 16). The provisioning row (admission_year null) records the prefix at
 * provisioning. Never moves backwards, never deleted, never derived from a count. School database only.
 *
 * @property string $id
 * @property string $prefix
 * @property int|null $admission_year
 * @property int $next_value
 */
final class StudentIdSequence extends TenantModel
{
    protected $table = 'student_id_sequences';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['next_value' => 'integer', 'admission_year' => 'integer'];
    }

    protected static function booted(): void
    {
        self::updating(function (self $sequence) {
            if ((int) $sequence->next_value < (int) $sequence->getOriginal('next_value') || $sequence->isDirty(['prefix', 'admission_year'])) {
                throw new \LogicException('A Student ID sequence never moves backwards (D-52).');
            }
        });
        self::deleting(fn () => throw new \LogicException('Student ID sequences are never deleted (D-52).'));
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Models\School;

use App\Support\Database\TenantModel;

/** School-specific Student ID sequence (§10.2.2); initialised at provisioning, consumed by Prompt 16. School database only. */
final class StudentIdSequence extends TenantModel
{
    protected $table = 'student_id_sequences';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['next_value' => 'integer'];
    }
}

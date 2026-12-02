<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Models\School;

use App\Support\Database\TenantModel;

/** School settings (key → JSON value); currency defaults first (§10.6.2). School database only. */
final class SchoolSetting extends TenantModel
{
    protected $table = 'school_settings';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }
}

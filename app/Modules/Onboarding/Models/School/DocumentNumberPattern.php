<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Models\School;

use App\Support\Database\TenantModel;

/** Numbering pattern per document type (§10.4.10); defaults from provisioning, edited by the school in Prompt 27. School database only. */
final class DocumentNumberPattern extends TenantModel
{
    protected $table = 'document_number_patterns';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }
}

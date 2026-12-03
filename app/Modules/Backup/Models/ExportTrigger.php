<?php

declare(strict_types=1);

namespace App\Modules\Backup\Models;

/** §19.1 Triggers: all through one export pipeline. */
enum ExportTrigger: string
{
    case Scheduled = 'scheduled';
    case PreDeletion = 'pre_deletion';
    /** Needs the D-45 two-person approval and the D-46 school notice (Prompt 13, App\Modules\TenantExport\ManualExports). */
    case Manual = 'manual';
}

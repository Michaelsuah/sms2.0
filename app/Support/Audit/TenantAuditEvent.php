<?php

declare(strict_types=1);

namespace App\Support\Audit;

use App\Support\Database\TenantModel;

/**
 * School audit event, stored in the school's own database (AUD-01, §18.2). Same columns as AuditEvent.
 * The tenant table is created by the tenant migrations; Prompt 05 runs them on each school database.
 */
final class TenantAuditEvent extends TenantModel
{
    use AppendOnly;
    use HasAuditColumns;
}

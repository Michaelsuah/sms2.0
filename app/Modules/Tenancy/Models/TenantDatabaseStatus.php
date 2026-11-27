<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

/** State of a school's dedicated database (ADR 0008). Only Ready serves normal requests and jobs. */
enum TenantDatabaseStatus: string
{
    case Provisioning = 'provisioning';
    case Ready = 'ready';
    case Migrating = 'migrating';
    case Archived = 'archived';
    case Deleted = 'deleted';
}

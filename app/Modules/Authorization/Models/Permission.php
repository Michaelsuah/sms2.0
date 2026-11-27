<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Models;

use App\Modules\Authorization\Models\Concerns\PermissionRecord;
use App\Support\Database\TenantModel;

/**
 * A school's copy of the school permission catalog (§16, versioned; ADR 0010). Rows are written only by CatalogSync
 * from PermissionCatalog: a school configures roles, never the catalog.
 *
 * @property string $key
 * @property bool $requires_mfa
 * @property bool $segregated
 */
final class Permission extends TenantModel
{
    use PermissionRecord;

    protected $table = 'permissions';

    /** @var list<string> */
    protected $guarded = ['*'];
}

<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Models;

use App\Modules\Authorization\Models\Concerns\PermissionRecord;
use App\Support\Database\CentralModel;

/**
 * The platform and governance permission catalogs (§16, §16.3; ADR 0010). Written only by CatalogSync.
 *
 * @property string $domain
 * @property string $key
 * @property bool $requires_mfa
 * @property bool $segregated
 */
final class CentralPermission extends CentralModel
{
    use PermissionRecord;

    protected $table = 'central_permissions';

    /** @var list<string> */
    protected $guarded = ['*'];
}

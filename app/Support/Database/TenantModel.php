<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Base class for every model stored in a school (tenant) database (ADR 0004, §9.2).
 *
 * The "tenant" connection has no database until the Tenant Database Resolver (Prompt 05) selects the current
 * school, so a query made outside a resolved school fails instead of reaching another database.
 */
abstract class TenantModel extends Model
{
    use HasUlids;

    public const CONNECTION = 'tenant';

    /** @var string|null */
    protected $connection = self::CONNECTION;

    /**
     * The connection is fixed: a tenant model can never be pointed at the central database or another name.
     */
    public function setConnection($name): static
    {
        if ($name !== null && $name !== self::CONNECTION) {
            throw new \LogicException(static::class.' is a tenant model and only uses the tenant connection.');
        }

        return parent::setConnection(self::CONNECTION);
    }
}

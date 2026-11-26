<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Base class for every model stored in the central platform database (ADR 0004, §9.2, §9.2.1).
 *
 * Only the records listed in §9.2 / §9.2.1 may live centrally. School-owned data extends TenantModel instead.
 * Keys are ULIDs (CHAR(26)); codes and identifiers are permanent strings (CLAUDE.md rule 5).
 */
abstract class CentralModel extends Model
{
    use HasUlids;

    public const CONNECTION = 'central';

    /** @var string|null */
    protected $connection = self::CONNECTION;

    /**
     * The connection is fixed: a central model can never be pointed at a school database.
     */
    public function setConnection($name): static
    {
        if ($name !== null && $name !== self::CONNECTION) {
            throw new \LogicException(static::class.' is a central model and only uses the central connection.');
        }

        return parent::setConnection(self::CONNECTION);
    }
}

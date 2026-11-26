<?php

declare(strict_types=1);

namespace App\Support\Audit;

use LogicException;

/** Thrown when code tries to change or remove an append-only record (AUD-01). */
final class AuditImmutableException extends LogicException
{
    public static function for(string $model, string $operation): self
    {
        return new self("{$model} is append-only: {$operation} is not allowed.");
    }
}

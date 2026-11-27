<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Exceptions;

use LogicException;

/** A tenant-aware job (or other school-only work) ran without a school. It fails; it never guesses (TEN-05). */
final class MissingTenantContext extends LogicException
{
    public static function forJob(string $job): self
    {
        return new self("{$job} is tenant-aware and was dispatched without a school (tenant) context.");
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Exceptions;

use RuntimeException;
use Throwable;

/** Provisioning stopped at a step. The registry keeps the step reached, so a re-run resumes there (TEN-04). */
final class TenantProvisioningFailed extends RuntimeException
{
    public function __construct(public readonly string $tenantKey, public readonly string $step, Throwable $previous)
    {
        parent::__construct("Provisioning of school {$tenantKey} failed at step {$step}.", 0, $previous);
    }
}

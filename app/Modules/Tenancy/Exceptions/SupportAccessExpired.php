<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Exceptions;

use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** A time-limited support access session (AUZ-05) has ended; no further school data can be reached through it. */
final class SupportAccessExpired extends AccessDeniedHttpException
{
    public function __construct()
    {
        parent::__construct('The support access session has expired.');
    }
}

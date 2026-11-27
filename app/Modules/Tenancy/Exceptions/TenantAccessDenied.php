<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Exceptions;

use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** The school exists but its status (or its database's status) does not allow this kind of access (§9.10.1). */
final class TenantAccessDenied extends AccessDeniedHttpException
{
    public function __construct(string $message = 'This school cannot be accessed now.')
    {
        parent::__construct($message);
    }
}

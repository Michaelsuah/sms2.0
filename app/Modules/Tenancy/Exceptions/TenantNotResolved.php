<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Exceptions;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** No school could be resolved. The resolver fails closed: there is never a fallback database (TEN-03). */
final class TenantNotResolved extends NotFoundHttpException
{
    public function __construct(string $message = 'No school is resolved for this context.')
    {
        parent::__construct($message);
    }
}

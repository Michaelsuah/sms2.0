<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Exceptions;

use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * A connection to a second school was attempted outside the four allow-listed cross-tenant services, or an
 * allow-listed service tried to read something it has not declared (TEN-11, §9.2.1). Always logged (SEC-04).
 */
final class CrossTenantAccessDenied extends AccessDeniedHttpException {}

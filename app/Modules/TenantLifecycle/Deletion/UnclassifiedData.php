<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Deletion;

use RuntimeException;

/** OFF-04: the deletion job refuses a school database that holds data the classification registry does not know. */
final class UnclassifiedData extends RuntimeException {}

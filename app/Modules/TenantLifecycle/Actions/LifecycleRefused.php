<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Actions;

use RuntimeException;

/** A lifecycle, deletion or export action that is not allowed now; the message is plain language for the screen (§30.3). */
final class LifecycleRefused extends RuntimeException {}

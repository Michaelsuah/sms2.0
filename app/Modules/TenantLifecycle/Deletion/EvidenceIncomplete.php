<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Deletion;

use RuntimeException;

/** EV-01: required deletion evidence is missing; the deletion fails safely (nothing removed, or not marked Deleted). */
final class EvidenceIncomplete extends RuntimeException {}

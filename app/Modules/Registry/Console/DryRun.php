<?php

declare(strict_types=1);

namespace App\Modules\Registry\Console;

use RuntimeException;

/** Thrown inside the import transaction to roll a dry run back. */
final class DryRun extends RuntimeException {}

<?php

declare(strict_types=1);

namespace App\Modules\Registry\Codes;

use RuntimeException;

/** A registry change refused by a rule of §8.5, §8.6.4 or D-52. The message is plain language for the administrator. */
final class RegistryRefused extends RuntimeException {}

<?php

declare(strict_types=1);

namespace App\Support\Files;

use RuntimeException;

/** PhotoSanitizer could not decode the picture. Each caller turns this into its own plain-language refusal. */
final class UnreadablePhoto extends RuntimeException {}

<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Activation;

use RuntimeException;

/** A change that the rules refuse (§8.7.2, §8.7.4, D-49). The message is plain language for the administrator. */
final class FeatureChangeRefused extends RuntimeException
{
    /** @param list<string> $details e.g. the features that must be activated first */
    public function __construct(string $message, public readonly array $details = [])
    {
        parent::__construct($message);
    }
}

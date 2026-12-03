<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Actions;

use RuntimeException;

/** A location action refused for a business reason; the message is plain language for the person (§30.3). */
final class LocationRefused extends RuntimeException
{
    /** @param array<string, string> $errors field => message */
    public function __construct(string $message, public readonly array $errors = [])
    {
        parent::__construct($message);
    }
}

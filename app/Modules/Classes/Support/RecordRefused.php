<?php

declare(strict_types=1);

namespace App\Modules\Classes\Support;

use RuntimeException;

/**
 * A school-records action refused for a business reason (Prompt 17). The message is plain language for the person
 * (§30.3); $errors carries field messages for forms.
 */
final class RecordRefused extends RuntimeException
{
    /** @param array<string, string> $errors field => message */
    public function __construct(string $message, public readonly array $errors = [])
    {
        parent::__construct($message);
    }

    /** @param array<string, string> $errors */
    public static function fields(array $errors): self
    {
        return new self('Please correct the highlighted fields.', $errors);
    }
}

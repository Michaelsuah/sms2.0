<?php

declare(strict_types=1);

namespace App\Modules\Students\Actions;

use RuntimeException;

/** A plain-language refusal of a student, guardian or admissions action, safe to show to the user. */
final class StudentRefused extends RuntimeException
{
    /** @param array<string, string> $errors field => message */
    public function __construct(string $message, public readonly array $errors = [], ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    /** @param array<string, string> $errors */
    public static function fields(array $errors): self
    {
        return new self('Some details need attention.', $errors);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Actions;

use RuntimeException;

/** A plain-language refusal of an academic calendar action; $errors maps form fields to messages. */
final class AcademicRefused extends RuntimeException
{
    /** @param array<string, string> $errors */
    public function __construct(string $message, public readonly array $errors = [])
    {
        parent::__construct($message);
    }

    /** @param list<string> $problems */
    public static function invalid(array $problems): self
    {
        $errors = [];
        foreach ($problems as $i => $problem) {
            $errors['structure.'.$i] = $problem;
        }

        return new self(count($problems) === 1 ? $problems[0] : 'Please fix '.count($problems).' problems in the structure.', $errors);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Identity\Login;

/** The outcome of a sign-in attempt, in plain language for the screen (§30.3). */
final readonly class LoginResult
{
    private function __construct(
        public bool $ok,
        public ?string $redirectTo = null,
        public ?string $message = null,
        public bool $resetDevice = false,
    ) {}

    public static function success(string $redirectTo): self
    {
        return new self(true, $redirectTo);
    }

    public static function failure(string $message, bool $resetDevice = false): self
    {
        return new self(false, null, $message, $resetDevice);
    }
}

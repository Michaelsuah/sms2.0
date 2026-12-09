<?php

declare(strict_types=1);

namespace App\Modules\Guardians\Actions;

/** Guardian details as entered on a form. Validated by Guardians::validate(). */
final readonly class GuardianInput
{
    public function __construct(
        public string $firstName,
        public string $lastName,
        public string $phone,
        public string $relationship,
        public bool $primary = false,
        public ?string $altPhone = null,
        public ?string $email = null,
        public ?string $address = null,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $s = fn (string $k) => is_string($data[$k] ?? null) ? trim($data[$k]) : '';
        $n = fn (string $k) => is_string($data[$k] ?? null) && trim($data[$k]) !== '' ? trim($data[$k]) : null;

        return new self($s('first_name'), $s('last_name'), $s('phone'), $s('relationship'), (bool) ($data['primary'] ?? false), $n('alt_phone'), $n('email'), $n('address'));
    }
}

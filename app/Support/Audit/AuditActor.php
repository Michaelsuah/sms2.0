<?php

declare(strict_types=1);

namespace App\Support\Audit;

use Illuminate\Contracts\Auth\Authenticatable;

/** Who did it. "display" is a snapshot, so the record still reads correctly after a rename (§24 auditability). */
final readonly class AuditActor
{
    public function __construct(
        public string $type,
        public ?string $id = null,
        public ?string $display = null,
    ) {}

    public static function system(string $display = 'System'): self
    {
        return new self('system', null, $display);
    }

    public static function anonymous(): self
    {
        return new self('anonymous');
    }

    public static function fromUser(Authenticatable $user): self
    {
        $display = method_exists($user, 'getAttribute') ? $user->getAttribute('name') : null;

        return new self(
            'user',
            (string) $user->getAuthIdentifier(),
            is_string($display) ? mb_substr($display, 0, 191) : null,
        );
    }
}

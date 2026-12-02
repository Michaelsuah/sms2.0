<?php

declare(strict_types=1);

namespace App\Modules\Registry\Actions;

use App\Modules\Identity\Models\CentralUser;
use App\Support\Audit\AuditActor;

/**
 * Who makes a registry change: a signed-in platform administrator (checked by RegistryAuthority on every call) or an
 * operator running an artisan command on the server (the county import), recorded as a console actor.
 */
final readonly class RegistryActor
{
    private function __construct(public ?CentralUser $user, public string $console, public bool $provisioning = false) {}

    public static function user(CentralUser $user): self
    {
        return new self($user, '');
    }

    /**
     * Prompt 12: the provisioning run allocating the school code of an APPROVED onboarding record (§8.5 Figure 6). It
     * acts for the person who started provisioning and is checked against tenant.provision, and it may only register a
     * school: RegistryAuthority refuses it for every other registry change.
     */
    public static function provisioning(CentralUser $startedBy): self
    {
        return new self($startedBy, '', true);
    }

    public static function console(string $command): self
    {
        return new self(null, $command);
    }

    public function id(): ?string
    {
        return $this->user?->id;
    }

    public function audit(): AuditActor
    {
        return $this->user !== null ? AuditActor::fromUser($this->user) : AuditActor::system('Console: '.$this->console);
    }
}

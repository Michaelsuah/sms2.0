<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tenancy;

use App\Models\User;
use App\Support\Tenancy\HasTenantMembership;

/** Test double for the Prompt 06 school-domain user: a central user row that belongs to one school. */
final class SchoolUser extends User implements HasTenantMembership
{
    protected $table = 'users';

    public ?string $schoolTenantId = null;

    public function tenantId(): ?string
    {
        return $this->schoolTenantId;
    }

    public static function of(?string $tenantId): self
    {
        $user = new self;
        $user->forceFill(['name' => 'Test Staff', 'email' => 'staff-'.bin2hex(random_bytes(6)).'@example.test', 'password' => 'not-used'])->save();
        $user->schoolTenantId = $tenantId;

        return $user;
    }
}

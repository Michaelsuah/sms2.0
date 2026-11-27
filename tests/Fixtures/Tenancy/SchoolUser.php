<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tenancy;

use App\Support\Database\CentralModel;
use App\Support\Tenancy\HasTenantMembership;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Support\Str;

/**
 * Prompt 05 test double: an identity that claims membership of any school, stored as a central row so tests can
 * point it at a school that has no users table. The real school identity is App\Modules\Identity\Models\SchoolUser
 * (Prompt 06), exercised by tests/Isolation/AuthenticationIsolationTest.php.
 */
final class SchoolUser extends CentralModel implements AuthenticatableContract, HasTenantMembership
{
    use Authenticatable;

    protected $table = 'central_users';

    protected $guarded = [];

    public ?string $schoolTenantId = null;

    public function tenantId(): ?string
    {
        return $this->schoolTenantId;
    }

    public static function of(?string $tenantId): self
    {
        $user = new self;
        $user->forceFill([
            'domain' => 'platform',
            'name' => 'Test Staff',
            'email' => 'staff-'.bin2hex(random_bytes(6)).'@example.test',
            'password' => 'not-used',
            'opaque_ref' => (string) Str::ulid(),
        ])->save();
        $user->schoolTenantId = $tenantId;

        return $user;
    }

    public function getRememberTokenName(): string
    {
        return '';
    }
}

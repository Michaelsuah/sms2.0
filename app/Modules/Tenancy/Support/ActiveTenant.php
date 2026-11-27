<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Modules\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantKey;
use Carbon\CarbonImmutable;

/** The school whose database the "tenant" connection currently points at, and why. */
final readonly class ActiveTenant
{
    public function __construct(
        public string $tenantId,
        public TenantKey $key,
        public string $database,
        public ResolutionPurpose $purpose,
        public ?CarbonImmutable $expiresAt = null,
    ) {}

    public static function of(Tenant $tenant, string $database, ResolutionPurpose $purpose, ?CarbonImmutable $expiresAt = null): self
    {
        return new self($tenant->id, $tenant->tenantKey(), $database, $purpose, $expiresAt);
    }

    public function hasExpired(): bool
    {
        return $this->expiresAt !== null && CarbonImmutable::now()->greaterThanOrEqualTo($this->expiresAt);
    }
}

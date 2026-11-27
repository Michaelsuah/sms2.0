<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

/**
 * An authenticated identity that belongs to one school (TEN-03). The resolver reads the school from here, never
 * from request input. Prompt 06 makes the school-domain user model implement it.
 */
interface HasTenantMembership
{
    /** The internal tenant_id of the user's school, or null for platform, governance and public identities. */
    public function tenantId(): ?string;
}

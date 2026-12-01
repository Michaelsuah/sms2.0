<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Policies;

use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantContext;

/**
 * What AfroLandTech support access may touch inside a school (AUZ-05, §8.4, §16.2). Q-075 (support access limits) is
 * still open with AfroLandTech; this applies its proposed SAFE DEFAULT until it is answered:
 *   - read-only: support never writes school records (mayWrite() is always false; school policies also refuse platform
 *     identities, since they hold no school permission);
 *   - never welfare, clinic, discipline or HR disciplinary records (§11.12 "named designated roles only");
 *   - time-limited, with a reason, and visible to the school (PlatformContext, Prompt 05).
 * Module code that serves a support read calls mayRead() with its feature key (and the permission it would need).
 */
final class SupportAccessPolicy
{
    /** Feature keys support access never reaches (Q-075 safe default). */
    public const EXCLUDED_FEATURES = ['welfare', 'clinic', 'discipline', 'guidance'];

    /** School permissions whose records support never reads, whatever their module. */
    public const EXCLUDED_PERMISSIONS = ['hr.disciplinary_view'];

    public function __construct(private readonly TenantContext $context) {}

    public function isSupportSession(): bool
    {
        return $this->context->raw()?->purpose === ResolutionPurpose::Support;
    }

    public function mayRead(string $featureKey, ?string $permission = null): bool
    {
        return $this->isSupportSession()
            && ! in_array($featureKey, self::EXCLUDED_FEATURES, true)
            && ! in_array($permission, self::EXCLUDED_PERMISSIONS, true);
    }

    public function mayWrite(): bool
    {
        return false;
    }
}

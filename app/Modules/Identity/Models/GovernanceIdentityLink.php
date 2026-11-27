<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Support\Database\CentralModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Links a Principal's central governance identity to their school account (§16.3, Q-074). Only a verified link
 * allows the explicit, audited domain switch. The school account is referenced by its opaque reference only.
 *
 * @property string $id
 * @property string $central_user_id
 * @property string $tenant_id
 * @property string $school_user_ref
 * @property string $status
 * @property string $requested_by
 * @property string|null $verified_by
 */
final class GovernanceIdentityLink extends CentralModel
{
    public const PENDING = 'pending';

    public const VERIFIED = 'verified';

    public const REVOKED = 'revoked';

    protected $table = 'governance_identity_links';

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['verified_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime'];
    }

    public function centralUser(): BelongsTo
    {
        return $this->belongsTo(CentralUser::class, 'central_user_id');
    }

    public function isVerified(): bool
    {
        return $this->status === self::VERIFIED;
    }
}

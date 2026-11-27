<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models\Concerns;

use App\Support\Encryption\SensitiveEncrypted;
use Carbon\CarbonImmutable;

/**
 * A second factor (§18.5, D-61): a TOTP authenticator (secret encrypted with SensitiveEncrypted, SEC-01) or the SMS
 * fallback. A factor counts only once confirmed. last_used_timestep stops a TOTP code being used twice.
 *
 * @property string $type
 * @property string|null $totp_secret
 * @property CarbonImmutable|null $confirmed_at
 * @property int|null $last_used_timestep
 * @property string|null $pending_code_hash
 * @property CarbonImmutable|null $pending_code_expires_at
 */
trait MfaFactorRecord
{
    public function initializeMfaFactorRecord(): void
    {
        $this->mergeCasts([
            'totp_secret' => SensitiveEncrypted::class,
            'confirmed_at' => 'immutable_datetime',
            'pending_code_expires_at' => 'immutable_datetime',
            'last_used_timestep' => 'integer',
        ]);
        $this->makeHidden(['totp_secret', 'pending_code_hash']);
    }

    public function isConfirmed(): bool
    {
        return $this->confirmed_at !== null;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * A single-use account activation link (D6-5, P06-F11): an invitation or a second-factor reset of a privileged
 * account. Stored only as a keyed hash; expires; used once.
 *
 * @property string $id
 * @property string $user_id
 * @property string $token_hash
 * @property string $purpose
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $used_at
 * @property CarbonImmutable $created_at
 */
final class CentralAccountActivation extends CentralModel
{
    public $timestamps = false;

    protected $table = 'central_account_activations';

    protected $guarded = ['id'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime', 'used_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}

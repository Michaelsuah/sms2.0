<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;

/**
 * A browser push subscription of a school user (§12.1 priority 2). Endpoint and keys are encrypted.
 *
 * @property string $id
 * @property string $user_id
 * @property string $endpoint_hash
 * @property string $endpoint_encrypted
 * @property string $public_key_encrypted
 * @property string $auth_token_encrypted
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable|null $revoked_at
 */
final class PushSubscription extends TenantModel
{
    protected $table = 'push_subscriptions';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['endpoint_encrypted' => 'encrypted', 'public_key_encrypted' => 'encrypted', 'auth_token_encrypted' => 'encrypted',
            'last_used_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime'];
    }
}

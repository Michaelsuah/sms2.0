<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models\Concerns;

use Carbon\CarbonImmutable;

/**
 * Columns of an in-app notice (§12.1 "always available to logged-in users; acts as a durable record").
 *
 * @property string $id
 * @property string $user_id
 * @property string|null $request_id
 * @property string $type_key
 * @property string $title
 * @property string $body
 * @property string|null $url
 * @property CarbonImmutable|null $read_at
 * @property CarbonImmutable $created_at
 */
trait InboxShape
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        // The notice text is encrypted at rest like the delivery copies (security review M1).
        return ['body' => 'encrypted', 'read_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}

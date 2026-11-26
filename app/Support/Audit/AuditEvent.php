<?php

declare(strict_types=1);

namespace App\Support\Audit;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * Central audit event: platform, governance and public-service actions (AUD-01, §18.1, §18.5).
 * Append-only. Retention is Category 2 (§9.10.4): never deleted until EV-01 is answered.
 *
 * @property string $id
 * @property CarbonImmutable $occurred_at
 * @property string $actor_type
 * @property string|null $actor_id
 * @property string|null $actor_display
 * @property string $domain
 * @property string|null $tenant_key
 * @property string $action
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 * @property string|null $reason
 * @property string|null $request_id
 * @property string|null $ip_hash
 * @property string|null $user_agent_hash
 * @property bool $sensitive_read
 */
final class AuditEvent extends CentralModel
{
    use AppendOnly;
    use HasAuditColumns;
}

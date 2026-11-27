<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Support\Audit\AppendOnly;
use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * One row of the append-only tenant status history (OFF-01, §9.10.1). Also protected by database triggers.
 *
 * @property string $id
 * @property string $tenant_id
 * @property TenantStatus|null $from_status
 * @property TenantStatus $to_status
 * @property string|null $reason
 * @property string $actor_type
 * @property string|null $actor_id
 * @property CarbonImmutable $changed_at
 */
final class TenantStatusChange extends CentralModel
{
    use AppendOnly;

    protected $table = 'tenant_status_history';

    public $timestamps = false;

    /** @return array<string, string|class-string> */
    protected function casts(): array
    {
        return [
            'from_status' => TenantStatus::class,
            'to_status' => TenantStatus::class,
            'changed_at' => 'immutable_datetime',
        ];
    }
}

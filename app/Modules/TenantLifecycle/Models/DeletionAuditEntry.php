<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Models;

use App\Support\Audit\AppendOnly;
use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * The immutable deletion audit log (§9.10.7): what was deleted or kept, its classification, the approvals, and the
 * post-deletion verification. Append-only (also database triggers).
 *
 * @property string $id
 * @property string $deletion_request_id
 * @property string $tenant_id
 * @property string $object
 * @property int $category
 * @property bool $academic_record
 * @property string $action purged | retained | retained_unverified | retained_gate
 * @property int|null $rows_before
 * @property int|null $rows_after
 * @property int|null $files_removed
 * @property bool $verified
 * @property list<array{approver_id: string, capacity: string}> $approvals
 * @property CarbonImmutable $recorded_at
 */
final class DeletionAuditEntry extends CentralModel
{
    use AppendOnly;

    protected $table = 'deletion_audit';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'category' => 'integer', 'academic_record' => 'boolean', 'rows_before' => 'integer', 'rows_after' => 'integer',
            'files_removed' => 'integer', 'verified' => 'boolean', 'approvals' => 'array', 'recorded_at' => 'immutable_datetime',
        ];
    }
}

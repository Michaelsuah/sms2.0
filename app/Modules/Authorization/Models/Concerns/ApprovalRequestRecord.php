<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Models\Concerns;

use App\Modules\Authorization\Approvals\ApprovalOperation;
use App\Modules\Authorization\Approvals\ApprovalStatus;
use Carbon\CarbonImmutable;

/**
 * Shared shape of the central and school approval requests (D-60, ADR 0010 §7).
 *
 * @property string $id
 * @property ApprovalOperation $operation
 * @property string $subject_type
 * @property string $subject_id
 * @property string $payload_hash
 * @property string $requester_id
 * @property string $approver_permission
 * @property int $required_approvals
 * @property ApprovalStatus $status
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $executed_at
 */
trait ApprovalRequestRecord
{
    public function initializeApprovalRequestRecord(): void
    {
        $this->mergeCasts([
            'operation' => ApprovalOperation::class,
            'status' => ApprovalStatus::class,
            'required_approvals' => 'integer',
            'expires_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
            'executed_at' => 'immutable_datetime',
        ]);
    }
}

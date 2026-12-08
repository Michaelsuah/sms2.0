<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Models;

use App\Modules\Authorization\Models\ApprovalRequest;
use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * A correction of a locked structure (§9.11.5, ACS-05, D-60 row 10): the previous and new configuration, who asked,
 * who approved, when and why. The approval itself is an ApprovalRequest (maker-checker framework).
 *
 * @property string $id
 * @property string $reference
 * @property string $academic_structure_id
 * @property string $approval_request_id
 * @property int $base_version
 * @property array<string, mixed> $before_config
 * @property array<string, mixed> $after_config
 * @property string $reason
 * @property string $requested_by
 * @property string $requested_by_name
 * @property CarbonImmutable $requested_at
 * @property CorrectionStatus $status
 * @property string|null $decided_by
 * @property string|null $decided_by_name
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_reason
 * @property CarbonImmutable|null $applied_at
 * @property int|null $applied_version
 * @property-read AcademicStructure $structure
 * @property-read ApprovalRequest $approval
 */
final class StructureCorrectionRequest extends TenantModel
{
    protected $table = 'structure_correction_requests';

    protected $guarded = ['id'];

    /** What was requested is fixed for ever (§9.11.5 audit; review C15-12): only the decision columns change. */
    public const FIXED = ['reference', 'academic_structure_id', 'approval_request_id', 'base_version', 'before_config', 'after_config',
        'reason', 'requested_by', 'requested_by_name', 'requested_at'];

    protected static function booted(): void
    {
        self::updating(function (self $row) {
            foreach (self::FIXED as $column) {
                if ($row->isDirty($column)) {
                    throw new LogicException("A correction request's {$column} never changes once requested.");
                }
            }
        });
        self::deleting(fn () => throw new LogicException('A correction request is never deleted.'));
    }

    protected function casts(): array
    {
        return ['base_version' => 'integer', 'before_config' => 'array', 'after_config' => 'array', 'status' => CorrectionStatus::class,
            'requested_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime', 'applied_at' => 'immutable_datetime',
            'applied_version' => 'integer'];
    }

    /** @return BelongsTo<AcademicStructure, $this> */
    public function structure(): BelongsTo
    {
        return $this->belongsTo(AcademicStructure::class, 'academic_structure_id');
    }

    /** @return BelongsTo<ApprovalRequest, $this> */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(ApprovalRequest::class, 'approval_request_id');
    }
}

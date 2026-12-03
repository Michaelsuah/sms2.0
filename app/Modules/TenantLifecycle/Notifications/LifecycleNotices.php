<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Notifications;

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\TenantLifecycle\Models\LifecycleNotice;
use App\Modules\TenantLifecycle\Timeline\BusinessDays;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Records a notice to the school's administrators and Principal (D-24) and hands it to the notifier after the
 * surrounding transaction commits. The in-app copy exists from the moment the lifecycle change commits; the delivery
 * deadline is the next business day (D-46 "within one business day"). Suppressed notices (D-46 legal hold or security
 * investigation) are recorded as suppressed and never shown or sent to the school.
 */
final class LifecycleNotices
{
    /** Stages at which the school is offered its structured export (§9.10.5). */
    public const EXPORT_OFFER_STAGES = ['cancellation_requested', 'cancelled', 'final_warning'];

    public function __construct(private readonly LifecycleNotifier $notifier) {}

    /** @param array<string, mixed> $details */
    public function record(Tenant $tenant, string $stage, array $details = [], ?string $subjectType = null, ?string $subjectId = null, ?string $suppressedFor = null): LifecycleNotice
    {
        $now = CarbonImmutable::now('UTC');
        $notice = new LifecycleNotice;
        $notice->forceFill([
            'tenant_id' => $tenant->id,
            'stage' => $stage,
            'audience' => LifecycleNotice::AUDIENCE,
            'export_offered' => in_array($stage, self::EXPORT_OFFER_STAGES, true),
            'details' => $details === [] ? null : $details,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'external_delivery' => $suppressedFor === null ? 'pending_engine' : 'suppressed',
            'suppressed_reason' => $suppressedFor,
            'due_by' => BusinessDays::nextBusinessDayAfter($now),
            'recorded_at' => $now,
        ])->save();

        if ($suppressedFor === null) {
            DB::connection('central')->afterCommit(function () use ($notice) {
                try {
                    $this->notifier->deliver($notice);
                } catch (Throwable $e) {
                    report($e);
                }
            });
        }

        return $notice;
    }
}

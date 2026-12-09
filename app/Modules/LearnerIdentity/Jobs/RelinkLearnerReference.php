<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Jobs;

use App\Modules\LearnerIdentity\Models\LearnerRegistration;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentIdentifier;
use App\Modules\Tenancy\Jobs\TenantAware;
use App\Modules\Tenancy\Jobs\TenantAwareJob;
use App\Modules\Tenancy\Support\TenantContext;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

/**
 * Re-links the Learner ID REFERENCE stored by one school after a merge or unmerge (§10.2.2 G "re-linked to the
 * surviving ID"; ADR 0021 §8). Runs inside that school (TEN-05) and touches only the named students' reference and
 * identifier history: school academic records never move between databases. Idempotent: a student already pointing at
 * the target is left alone. The payload carries ids only (P04-F6).
 */
final class RelinkLearnerReference implements ShouldQueue, TenantAwareJob
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use TenantAware;

    public int $tries = 5;

    /** @param list<string> $studentIds School Student IDs whose registrations were moved */
    public function __construct(
        public readonly array $studentIds,
        public readonly string $toLearnerId,
        public readonly string $eventId,
        public readonly string $kind,
    ) {}

    public function handle(AuditLogger $audit, TenantContext $context): void
    {
        $tenantId = $context->requireTenantId();
        DB::connection('tenant')->transaction(function () use ($audit, $tenantId) {
            $now = CarbonImmutable::now('UTC');
            foreach (Student::query()->whereIn('student_id', $this->studentIds)->lockForUpdate()->get() as $student) {
                // The CURRENT owner of this school's registration in the central registry (review C16-8), not the target
                // fixed when the job was queued: a retry after a later unmerge, or two jobs running out of order, still
                // converge on the right Learner ID. A registration the registry no longer has is left alone.
                $current = LearnerRegistration::query()->where('tenant_id', $tenantId)->where('student_id', $student->student_id)
                    ->join('learners', 'learners.id', '=', 'learner_registrations.learner_id')->value('learners.learner_id');
                if (! is_string($current) || $student->learner_id === $current) {
                    continue;
                }
                $from = $student->learner_id;
                StudentIdentifier::query()->where('student_id', $student->id)->where('kind', 'learner_id')->whereNull('valid_to')
                    ->get()->each(fn (StudentIdentifier $row) => $row->forceFill(['valid_to' => $now])->save());
                (new StudentIdentifier)->forceFill(['student_id' => $student->id, 'kind' => 'learner_id', 'value' => $current, 'valid_from' => $now,
                    'reason' => ($this->kind === 'unmerge' ? 'Restored by AfroLandTech (unmerge ' : 'Re-linked by AfroLandTech (merge ').$this->eventId.')',
                    'created_at' => $now])->save();
                $student->forceFill(['learner_id' => $current])->save();
                $audit->record('students.learner_reference_relinked', $student, before: ['learner_id' => $from], after: ['learner_id' => $current, 'event' => $this->eventId],
                    domain: AuditDomain::School);
            }
        });
    }
}

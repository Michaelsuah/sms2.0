<?php

declare(strict_types=1);

namespace App\Modules\Students\Actions;

use App\Modules\LearnerIdentity\Jobs\RelinkLearnerReference;
use App\Modules\LearnerIdentity\Service\LearnerIdentityService;
use App\Modules\Students\Jobs\SyncCentralRegistration;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentStatusChange;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\TenantContext;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Keeps the central registration (§10.2.2 A) in line with the school's record, after the school's own commit
 * (ADR 0021 §7; reviews C16-4, C16-9). Tried at once; if the central database cannot be reached the school's change
 * stands and a queued retry (SyncCentralRegistration) finishes it. The state is always read again from the school, so a
 * late or repeated run converges on the CURRENT record and never on an old one.
 */
final class CentralRegistrationSync
{
    public function __construct(private readonly LearnerIdentityService $identity) {}

    /** Syncs now, or queues a retry if that fails. Never throws: the school's change is already committed. */
    public function afterCommit(Student $student): void
    {
        try {
            $this->now($student);
        } catch (Throwable $e) {
            report($e);
            $tenantId = app(TenantContext::class)->tenantId();
            $tenant = $tenantId === null ? null : Tenant::query()->find($tenantId);
            if ($tenant !== null) {
                dispatch((new SyncCentralRegistration($student->id))->forTenant($tenant));
            }
        }
    }

    public function now(Student $student): void
    {
        $student = Student::query()->findOrFail($student->id);
        $departedOn = null;
        if ($student->status->hasLeft()) {
            $last = StudentStatusChange::query()->where('student_id', $student->id)->orderByDesc('created_at')->orderByDesc('id')->value('effective_on');
            $departedOn = $last === null ? CarbonImmutable::now('UTC') : CarbonImmutable::parse((string) $last, 'UTC');
        }
        $current = $this->identity->reconcile((string) $student->registration_key, $student->student_id, (int) $student->admission_year,
            CarbonImmutable::parse($student->admitted_on->toDateString(), 'UTC'), $departedOn);
        // A merge while the registration was still pending moved it centrally; the school's reference follows (S16-7).
        if ($current !== '' && $current !== $student->learner_id) {
            $tenantId = app(TenantContext::class)->tenantId();
            $tenant = $tenantId === null ? null : Tenant::query()->find($tenantId);
            if ($tenant !== null) {
                dispatch((new RelinkLearnerReference([$student->student_id], $current, 'registration', 'merge'))->forTenant($tenant));
            }
        }
    }
}

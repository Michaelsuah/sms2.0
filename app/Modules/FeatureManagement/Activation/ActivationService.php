<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Activation;

use App\Modules\FeatureManagement\Catalog\ActivationClass;
use App\Modules\FeatureManagement\Catalog\CatalogRepository;
use App\Modules\FeatureManagement\Models\Feature;
use App\Modules\FeatureManagement\Models\TenantFeatureState;
use App\Modules\FeatureManagement\Models\TenantFeatureStateChange;
use App\Modules\FeatureManagement\Notices\SendFeatureNotice;
use App\Modules\FeatureManagement\Preview\BuildImpactPreview;
use App\Modules\FeatureManagement\Preview\ImpactAnalyzer;
use App\Modules\FeatureManagement\Preview\ImpactPreview;
use App\Modules\FeatureManagement\Preview\PreviewStore;
use App\Modules\FeatureManagement\Runtime\Entitlements;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\FeatureManagement\Runtime\FeatureStateCache;
use App\Modules\FeatureManagement\Runtime\FeatureStateResolver;
use App\Modules\FeatureManagement\Runtime\RuntimeFeatureGate;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantKey;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Str;

/**
 * Activation, deactivation and schedules per school, for selected schools or for every school on a plan (FEA-02,
 * FEA-04, FEA-05, §8.7.2, §8.7.4, D-04, D-49, D-66). The only writer of tenant_feature_states.
 *
 * Every change: checks the actor's platform permission (PlatformAuthority), locks the school's state row, appends a
 * history row, writes a platform audit event (with the school key), forgets the school's cached feature states and
 * queues the plain-language notice to the school's administrators. No data of the module is ever deleted.
 *
 * Deactivation is two-step (D8-1): requestPreview() queues BuildImpactPreview inside the school; deactivate() checks
 * the administrator's decision for every pending item and queues ApplyDeactivation, which re-checks the items inside
 * the school, cancels those cancelled with a reason, and only then records the new state.
 */
final class ActivationService
{
    /** @var list<string> History IDs whose notice is queued when the current locked() change commits. */
    private array $pendingNotices = [];

    public function __construct(
        private readonly PlatformAuthority $authority,
        private readonly CatalogRepository $catalog,
        private readonly Entitlements $entitlements,
        private readonly RuntimeFeatureGate $gate,
        private readonly FeatureStateResolver $resolver,
        private readonly FeatureStateCache $cache,
        private readonly ImpactAnalyzer $analyzer,
        private readonly PreviewStore $previews,
        private readonly AuditLogger $audit,
    ) {}

    // ── Activation ─────────────────────────────────────────────────────────────────────────────────────────────

    /** Activate now, or schedule activation at $at (§8.7.2). */
    public function activate(CentralUser $actor, Tenant $tenant, string $key, string $reason, ?CarbonImmutable $at = null, ?string $batchId = null): TenantFeatureStateChange
    {
        $this->authority->require($actor);
        $reason = $this->reason($reason);
        $feature = $this->schoolActivated($key);
        $this->assertActivatable($tenant, $feature, $at === null || $at->lessThanOrEqualTo(CarbonImmutable::now()));

        if ($at !== null && $at->greaterThan(CarbonImmutable::now())) {
            return $this->schedule($actor, $tenant, $feature, $at, $reason, $batchId);
        }

        return $this->applyActivation($tenant, $feature, AuditActor::fromUser($actor), $actor->id, $reason, $batchId);
    }

    /**
     * Activate one feature for many schools. Each school is checked on its own; a refusal for one school never stops
     * the others. Returns school key => "activated" | "scheduled" | refusal message.
     *
     * @param  iterable<Tenant>  $tenants
     * @return array<string, string>
     */
    public function activateMany(CentralUser $actor, iterable $tenants, string $key, string $reason, ?CarbonImmutable $at = null): array
    {
        $this->authority->require($actor);
        $batch = (string) Str::ulid();
        $results = [];

        foreach ($tenants as $tenant) {
            try {
                $change = $this->activate($actor, $tenant, $key, $reason, $at, $batch);
                $results[$tenant->key] = $change->event === TenantFeatureStateChange::SCHEDULED ? 'scheduled' : 'activated';
            } catch (FeatureChangeRefused $refused) {
                $results[$tenant->key] = $refused->getMessage().($refused->details === [] ? '' : ' '.implode('; ', $refused->details));
            }
        }

        $this->audit->record('features.bulk_activation', null, after: ['feature' => $key, 'batch_id' => $batch, 'results' => $results], reason: $reason);

        return $results;
    }

    // ── Deactivation (two-step, D8-1) ──────────────────────────────────────────────────────────────────────────

    /** Step 1: queue the impact preview inside the school. Returns the preview ID to poll for. */
    public function requestPreview(CentralUser $actor, Tenant $tenant, string $key, FeatureState $target): string
    {
        $this->authority->require($actor);
        $this->assertDeactivatable($this->schoolActivated($key), $target);

        $id = (string) Str::ulid();
        // The preview reads inside the school: audited in the platform log, and in the school's own log by the job
        // (security review SEC8-S2).
        $this->audit->record('features.impact_preview_requested', null, after: ['feature' => $key, 'target' => $target->value, 'preview_id' => $id],
            domain: AuditDomain::Platform, tenant: new TenantKey($tenant->key), actor: AuditActor::fromUser($actor));
        dispatch((new BuildImpactPreview($id, $key, $target->value))->forTenant($tenant));

        return $id;
    }

    public function preview(Tenant $tenant, string $previewId): ?ImpactPreview
    {
        return $this->previews->get($tenant->id, $previewId);
    }

    /**
     * Step 2: deactivate now (queued ApplyDeactivation) or schedule it. $resolutions maps every pending item of the
     * preview (by ref) to ['action' => 'cancel', 'reason' => ...] or ['action' => 'carry'] (Read-only target only).
     * Items completed in the school since the preview simply disappear. Nothing is silently dropped (§8.7.4).
     *
     * @param  array<string, array{action?: string, reason?: string}>  $resolutions
     */
    public function deactivate(CentralUser $actor, Tenant $tenant, string $key, FeatureState $target, string $reason, string $previewId, array $resolutions, ?CarbonImmutable $at = null): TenantFeatureStateChange|string
    {
        $this->authority->require($actor);
        $reason = $this->reason($reason);
        $feature = $this->schoolActivated($key);
        $this->assertDeactivatable($feature, $target);

        $preview = $this->previews->get($tenant->id, $previewId);
        if ($preview === null || $preview->featureKey !== $key || $preview->target !== $target->value) {
            throw new FeatureChangeRefused('The impact preview has expired or belongs to another change. Preview the impact again.');
        }

        $resolutions = $this->validResolutions($preview, $resolutions, $target);
        $this->assertNoBlockingDependents($tenant, $key, $target);

        $scheduled = $at !== null && $at->greaterThan(CarbonImmutable::now());
        $this->assertCurrentStateAllows($tenant, $key, $target, $scheduled);

        if ($scheduled) {
            return $this->locked($tenant, $key, function (TenantFeatureState $row) use ($actor, $tenant, $feature, $target, $reason, $resolutions, $at, $preview) {
                $this->assertNoPendingSchedule($row);
                $row->deactivate_at = $at;
                $row->deactivate_to = $target;
                $row->scheduled_resolutions = $resolutions;
                $row->scheduled_reason = $reason;
                $row->scheduled_by = $actor->id;

                return $this->history($tenant, $feature, TenantFeatureStateChange::SCHEDULED, $row->state, $target,
                    AuditActor::fromUser($actor), $actor->id, $reason.' (scheduled for '.$at->toIso8601String().' UTC)',
                    impact: $preview->summary(), resolutions: $resolutions);
            });
        }

        $this->assertNothingScheduled($tenant, $key); // code review R1: never silently replaces a scheduled change
        $this->queueDeactivation($tenant, $key, $target, $reason, $resolutions, $actor->id, $preview->summary(), null, false, false);

        return 'queued';
    }

    /**
     * Bulk step 1 (§8.7.2, §8.7.4, architecture review C-3): one impact preview per school, built inside each school.
     *
     * @param  iterable<Tenant>  $tenants
     * @return array<string, string> school key => preview ID
     */
    public function requestPreviews(CentralUser $actor, iterable $tenants, string $key, FeatureState $target): array
    {
        $ids = [];
        foreach ($tenants as $tenant) {
            $ids[$tenant->key] = $this->requestPreview($actor, $tenant, $key, $target);
        }

        return $ids;
    }

    /**
     * Bulk step 2: deactivate one feature for many schools, each with its own preview (shown combined to the
     * administrator). Pending items: with a Read-only target every item is carried into Read-only (§8.7.4); with an
     * Inactive target a school that has pending items is refused and must be done on its own page, where each item
     * gets its own decision. Schools with blocking dependents are refused. Returns school key => "queued" | refusal.
     *
     * @param  iterable<Tenant>  $tenants
     * @param  array<string, string>  $previewIds  school key => preview ID from requestPreviews()
     * @return array<string, string>
     */
    public function deactivateMany(CentralUser $actor, iterable $tenants, string $key, FeatureState $target, string $reason, array $previewIds): array
    {
        $this->authority->require($actor);
        $reason = $this->reason($reason);
        $this->assertDeactivatable($this->schoolActivated($key), $target);
        $batch = (string) Str::ulid();
        $results = [];

        foreach ($tenants as $tenant) {
            try {
                $preview = $this->previews->get($tenant->id, (string) ($previewIds[$tenant->key] ?? ''));
                if ($preview === null || $preview->featureKey !== $key || $preview->target !== $target->value) {
                    throw new FeatureChangeRefused('No current impact preview for this school. Preview the impact again.');
                }
                if ($target === FeatureState::Inactive && $preview->pendingItems !== []) {
                    throw new FeatureChangeRefused(count($preview->pendingItems).' pending item(s): deactivate this school on its own page, with a decision for each item.');
                }
                $this->assertNoBlockingDependents($tenant, $key, $target);
                $this->assertCurrentStateAllows($tenant, $key, $target, false);
                $this->assertNothingScheduled($tenant, $key);
                $this->queueDeactivation($tenant, $key, $target, $reason, [], $actor->id, $preview->summary(), $batch, $target === FeatureState::ReadOnly, false);
                $results[$tenant->key] = 'queued';
            } catch (FeatureChangeRefused $refused) {
                $results[$tenant->key] = $refused->getMessage().($refused->details === [] ? '' : ' '.implode('; ', $refused->details));
            }
        }

        $this->audit->record('features.bulk_deactivation', null, after: ['feature' => $key, 'target' => $target->value, 'batch_id' => $batch, 'results' => $results], reason: $reason);

        return $results;
    }

    /**
     * Called by ApplyDeactivation inside the school once the pending items are resolved. Records the new state.
     *
     * @param  array<string, mixed>|null  $impact
     * @param  array<string, mixed>  $resolutions
     */
    public function recordDeactivation(Tenant $tenant, string $key, FeatureState $target, string $reason, ?string $actorId, ?array $impact, array $resolutions, ?string $batchId): ?TenantFeatureStateChange
    {
        $feature = $this->schoolActivated($key);
        [$actor, $actorRef] = $this->actorFor($actorId);

        return $this->locked($tenant, $key, function (TenantFeatureState $row) use ($tenant, $feature, $target, $reason, $actor, $actorRef, $impact, $resolutions, $batchId) {
            $from = $row->state;
            if ($from->rank() <= $target->rank()) {
                return null; // Already at (or below) the target: nothing to do, nothing recorded twice.
            }

            // A schedule made after this change was queued is not dropped silently (code review R1): it is recorded
            // as cancelled by this change. (A scheduled run clears its own schedule before it is queued.)
            if ($row->deactivate_at !== null) {
                $this->history($tenant, $feature, TenantFeatureStateChange::SCHEDULE_CANCELLED, $from, $from, $actor, $actorRef,
                    'Replaced by an immediate deactivation: '.$reason);
            }

            $row->state = $target;
            $row->deactivate_at = null;
            $row->deactivate_to = null;
            $row->scheduled_resolutions = null;
            $row->scheduled_reason = null;
            $row->scheduled_by = null;
            $row->changed_by = $actorRef;

            return $this->history($tenant, $feature, TenantFeatureStateChange::CHANGED, $from, $target, $actor, $actorRef, $reason,
                impact: $impact, resolutions: $resolutions, batchId: $batchId, notify: true);
        });
    }

    /** Records that a queued deactivation could not be applied (new unresolved pending items, new dependents). */
    public function recordBlocked(Tenant $tenant, string $key, string $why, ?string $actorId, ?array $impact = null): TenantFeatureStateChange
    {
        $feature = $this->schoolActivated($key);
        [$actor, $actorRef] = $this->actorFor($actorId);
        $state = TenantFeatureState::query()->where('tenant_id', $tenant->id)->where('feature_key', $key)->first()?->state;

        return $this->history($tenant, $feature, TenantFeatureStateChange::BLOCKED, $state, $state, $actor, $actorRef, $why, impact: $impact);
    }

    // ── Schedules ──────────────────────────────────────────────────────────────────────────────────────────────

    public function cancelSchedule(CentralUser $actor, Tenant $tenant, string $key, string $reason): TenantFeatureStateChange
    {
        $this->authority->require($actor);
        $reason = $this->reason($reason);
        $feature = $this->schoolActivated($key);

        $change = $this->locked($tenant, $key, function (TenantFeatureState $row) use ($actor, $tenant, $feature, $reason) {
            if ($row->activate_at === null && $row->deactivate_at === null) {
                throw new FeatureChangeRefused('There is no scheduled change to cancel.');
            }

            $from = $row->state;
            $row->activate_at = null;
            $row->deactivate_at = null;
            $row->deactivate_to = null;
            $row->scheduled_resolutions = null;
            $row->scheduled_reason = null;
            $row->scheduled_by = null;
            if ($row->state === FeatureState::Scheduled) {
                $row->state = FeatureState::Inactive;
            }

            return $this->history($tenant, $feature, TenantFeatureStateChange::SCHEDULE_CANCELLED, $from, $row->state, AuditActor::fromUser($actor), $actor->id, $reason);
        });

        return $change ?? throw new FeatureChangeRefused('There is no scheduled change to cancel.');
    }

    /**
     * Runs due schedules (scheduler, every minute: features:apply-schedules). Activation re-checks entitlement and
     * dependencies at its time; a refused one is recorded as blocked and the school stays Inactive. A due deactivation
     * is queued with the resolutions decided when it was scheduled; pending items that appeared since are carried
     * into Read-only instead of being dropped (an Inactive target then becomes Read-only, recorded in the history).
     *
     * @return array{activated: int, blocked: int, deactivations_queued: int}
     */
    public function applyDueSchedules(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $counts = ['activated' => 0, 'blocked' => 0, 'deactivations_queued' => 0];

        $system = AuditActor::system('Feature schedule');

        foreach (TenantFeatureState::query()->whereNotNull('activate_at')->where('activate_at', '<=', $now)->orderBy('activate_at')->get() as $candidate) {
            $tenant = Tenant::query()->find($candidate->tenant_id);
            $feature = $this->catalog->find($candidate->feature_key);
            if ($tenant === null || $feature === null) {
                continue;
            }

            // Re-checked under the row lock (code review S1): a schedule cancelled or applied since the query, by a
            // user or a parallel run, is left alone.
            $this->locked($tenant, $feature->key, function (TenantFeatureState $row) use ($tenant, $feature, $now, $system, &$counts) {
                if ($row->activate_at === null || $row->activate_at->greaterThan($now)) {
                    return null;
                }

                $reason = (string) ($row->scheduled_reason ?? 'Scheduled activation');
                try {
                    $this->assertActivatable($tenant, $feature, true);
                    $counts['activated']++;

                    return $this->activateRow($tenant, $feature, $row, $system, null, $reason, null);
                } catch (FeatureChangeRefused $refused) {
                    $from = $row->state;
                    $row->activate_at = null;
                    $row->scheduled_reason = null;
                    $row->scheduled_by = null;
                    if ($row->state === FeatureState::Scheduled) {
                        $row->state = FeatureState::Inactive;
                    }
                    $counts['blocked']++;

                    return $this->history($tenant, $feature, TenantFeatureStateChange::BLOCKED, $from, $row->state, $system, null,
                        'Scheduled activation refused: '.$refused->getMessage().($refused->details === [] ? '' : ' '.implode('; ', $refused->details)));
                }
            });
        }

        foreach (TenantFeatureState::query()->whereNotNull('deactivate_at')->where('deactivate_at', '<=', $now)->orderBy('deactivate_at')->get() as $candidate) {
            $tenant = Tenant::query()->find($candidate->tenant_id);
            if ($tenant === null) {
                continue;
            }

            // Claim the due schedule under the lock: only the run that clears it queues the deactivation (S1).
            $claimed = null;
            $this->locked($tenant, $candidate->feature_key, function (TenantFeatureState $row) use ($now, &$claimed) {
                if ($row->deactivate_at === null || $row->deactivate_at->greaterThan($now) || $row->deactivate_to === null) {
                    return null;
                }

                $claimed = [$row->deactivate_to, (array) $row->scheduled_resolutions, (string) ($row->scheduled_reason ?? 'Scheduled deactivation'), $row->scheduled_by];
                $row->deactivate_at = null;
                $row->deactivate_to = null;
                $row->scheduled_resolutions = null;
                $row->scheduled_reason = null;
                $row->scheduled_by = null;

                return null;
            });

            if ($claimed !== null) {
                [$target, $resolutions, $reason, $actorId] = $claimed;
                $this->queueDeactivation($tenant, $candidate->feature_key, $target, $reason, $resolutions, $actorId, null, null, false, true);
                $counts['deactivations_queued']++;
            }
        }

        return $counts;
    }

    // ── Shared rules ───────────────────────────────────────────────────────────────────────────────────────────

    /** A feature an administrator can activate per school: a centrally activated (C) entry. */
    public function schoolActivated(string $key): Feature
    {
        $feature = $this->catalog->find($key) ?? throw new FeatureChangeRefused('This feature is not in the catalog.');

        return match ($feature->activation_class) {
            ActivationClass::Central => $feature,
            ActivationClass::Base => throw new FeatureChangeRefused('This is part of the base school record set. It is always active for an active school and cannot be activated or deactivated here (D-49). It becomes read-only only when the school is suspended or offboarded.'),
            ActivationClass::Platform => throw new FeatureChangeRefused('This is an AfroLandTech platform service. It is not activated per school.'),
        };
    }

    /**
     * What must be true for $feature to become Active for $tenant now (or, $checkDependencies false, when scheduling).
     * Lists the features that must be activated first (§8.7.2).
     */
    public function assertActivatable(Tenant $tenant, Feature $feature, bool $checkDependencies): void
    {
        if (! FeatureStateResolver::released($feature)) {
            throw new FeatureChangeRefused('This feature is not released ('.$feature->release_status->label().($feature->production_gate !== null ? ', production gate '.$feature->production_gate : '').').');
        }

        if (! $tenant->status->allowsNormalAccess()) {
            throw new FeatureChangeRefused('The school\'s status ('.$tenant->status->value.') does not allow activating features.');
        }

        if (! isset($this->entitlements->for($tenant)['entitled'][$feature->key])) {
            throw new FeatureChangeRefused('The school is not entitled to this feature. Add it to the school\'s plan or grant an override first.');
        }

        if (! $checkDependencies) {
            return;
        }

        $missing = [];
        foreach ($this->resolver->requirements($feature) as $required) {
            if ($this->gate->stateFor($tenant, $required) !== FeatureState::Active) {
                $missing[] = $this->catalog->find($required)->name ?? $required;
            }
        }

        if ($missing !== []) {
            throw new FeatureChangeRefused('Activate these first:', $missing);
        }
    }

    private function assertDeactivatable(Feature $feature, FeatureState $target): void
    {
        if ($target !== FeatureState::ReadOnly && $target !== FeatureState::Inactive) {
            throw new FeatureChangeRefused('Deactivation goes to Read-only or Inactive.');
        }

        if (! $feature->deactivatable) {
            throw new FeatureChangeRefused('This feature cannot be deactivated.');
        }
    }

    private function assertNoBlockingDependents(Tenant $tenant, string $key, FeatureState $target): void
    {
        $blocking = $this->analyzer->blockingDependents($tenant, $key, $target);
        if ($blocking !== []) {
            throw new FeatureChangeRefused('These features rely on it and must be changed first:', array_values($blocking));
        }
    }

    private function assertCurrentStateAllows(Tenant $tenant, string $key, FeatureState $target, bool $scheduled): void
    {
        $current = TenantFeatureState::query()->where('tenant_id', $tenant->id)->where('feature_key', $key)->first()->state ?? FeatureState::Inactive;

        // Also for a scheduled deactivation: one pending schedule per feature and school (code review B1), so a
        // deactivation can only be scheduled for a feature that is above the target now.
        if ($current->rank() <= $target->rank()) {
            throw new FeatureChangeRefused('The feature is already '.$current->label().' for this school.');
        }
    }

    /**
     * @param  array<string, array{action?: string, reason?: string}>  $resolutions
     *                                                                               Persisted centrally, so only the item reference, the action and the administrator's reason: never the module's
     *                                                                               label (architecture review C-4, D8-1). Labels are shown only in the short-lived preview.
     * @return array<string, array{action: string, reason?: string}>
     */
    private function validResolutions(ImpactPreview $preview, array $resolutions, FeatureState $target): array
    {
        $valid = [];
        $missing = [];

        foreach ($preview->pendingItems as $ref => $item) {
            $resolution = $resolutions[$ref] ?? null;
            $action = is_array($resolution) ? ($resolution['action'] ?? null) : null;
            $why = trim((string) (is_array($resolution) ? ($resolution['reason'] ?? '') : ''));

            if ($action === 'cancel' && $why !== '') {
                $valid[$ref] = ['action' => 'cancel', 'reason' => mb_substr($why, 0, 500)];
            } elseif ($action === 'carry' && $target === FeatureState::ReadOnly) {
                $valid[$ref] = ['action' => 'carry'];
            } else {
                $missing[] = $item['label'];
            }
        }

        if ($missing !== []) {
            throw new FeatureChangeRefused('Each pending item must be completed in the school, cancelled with a reason, or carried into Read-only (Read-only only):', $missing);
        }

        return $valid;
    }

    /**
     * @param  array<string, mixed>  $resolutions
     * @param  array<string, mixed>|null  $impact
     */
    private function queueDeactivation(Tenant $tenant, string $key, FeatureState $target, string $reason, array $resolutions, ?string $actorId, ?array $impact, ?string $batchId, bool $carryAll, bool $fallbackToReadOnly): void
    {
        dispatch((new ApplyDeactivation($key, $target->value, $reason, $resolutions, $actorId, $impact, $batchId, $carryAll, $fallbackToReadOnly))->forTenant($tenant));
    }

    /**
     * One pending schedule per feature and school (code review B1): an activation and a deactivation never share the
     * schedule columns, and nothing scheduled is ever silently replaced or dropped. Cancel the first one to change it.
     */
    private function assertNothingScheduled(Tenant $tenant, string $key): void
    {
        $row = TenantFeatureState::query()->where('tenant_id', $tenant->id)->where('feature_key', $key)->first();
        if ($row !== null) {
            $this->assertNoPendingSchedule($row);
        }
    }

    private function assertNoPendingSchedule(TenantFeatureState $row): void
    {
        if ($row->activate_at !== null || $row->deactivate_at !== null) {
            throw new FeatureChangeRefused('A change is already scheduled for this feature at this school. Cancel it first.');
        }
    }

    private function schedule(CentralUser $actor, Tenant $tenant, Feature $feature, CarbonImmutable $at, string $reason, ?string $batchId): TenantFeatureStateChange
    {
        $change = $this->locked($tenant, $feature->key, function (TenantFeatureState $row) use ($actor, $tenant, $feature, $at, $reason, $batchId) {
            if ($row->state === FeatureState::Active) {
                throw new FeatureChangeRefused('The feature is already active for this school.');
            }
            $this->assertNoPendingSchedule($row);

            $from = $row->state;
            $row->activate_at = $at;
            $row->scheduled_reason = $reason;
            $row->scheduled_by = $actor->id;
            if ($row->state === FeatureState::Inactive) {
                $row->state = FeatureState::Scheduled;
            }

            return $this->history($tenant, $feature, TenantFeatureStateChange::SCHEDULED, $from, FeatureState::Active, AuditActor::fromUser($actor), $actor->id,
                $reason.' (scheduled for '.$at->toIso8601String().' UTC)', batchId: $batchId);
        });

        return $change ?? throw new FeatureChangeRefused('Nothing was scheduled.');
    }

    private function applyActivation(Tenant $tenant, Feature $feature, AuditActor $actor, ?string $actorRef, string $reason, ?string $batchId): TenantFeatureStateChange
    {
        $change = $this->locked($tenant, $feature->key, function (TenantFeatureState $row) use ($tenant, $feature, $actor, $actorRef, $reason, $batchId) {
            if ($row->state === FeatureState::Active) {
                throw new FeatureChangeRefused('The feature is already active for this school.');
            }
            if ($row->deactivate_at !== null) {
                throw new FeatureChangeRefused('A deactivation is scheduled for this feature at this school. Cancel it first.');
            }

            return $this->activateRow($tenant, $feature, $row, $actor, $actorRef, $reason, $batchId);
        });

        return $change ?? throw new FeatureChangeRefused('Nothing was changed.');
    }

    /** Sets a locked row Active and records it (used for immediate and scheduled activation). */
    private function activateRow(Tenant $tenant, Feature $feature, TenantFeatureState $row, AuditActor $actor, ?string $actorRef, string $reason, ?string $batchId): TenantFeatureStateChange
    {
        $from = $row->state;
        $row->state = FeatureState::Active;
        $row->activate_at = null;
        $row->deactivate_at = null;
        $row->deactivate_to = null;
        $row->scheduled_resolutions = null;
        $row->scheduled_reason = null;
        $row->scheduled_by = null;
        $row->changed_by = $actorRef;

        return $this->history($tenant, $feature, TenantFeatureStateChange::CHANGED, $from, FeatureState::Active, $actor, $actorRef, $reason, batchId: $batchId, notify: true);
    }

    /**
     * Runs $change on the school's state row under a lock; the row is created (Inactive) when missing. The closure
     * returns the history row to keep, or null when nothing changed. The cache is forgotten after commit.
     *
     * @param  Closure(TenantFeatureState): ?TenantFeatureStateChange  $change
     */
    private function locked(Tenant $tenant, string $key, Closure $change): ?TenantFeatureStateChange
    {
        $this->pendingNotices = []; // nothing left over from a change that failed (code review N1)
        $result = (new TenantFeatureState)->getConnection()->transaction(function () use ($tenant, $key, $change) {
            TenantFeatureState::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'feature_key' => $key],
                ['state' => FeatureState::Inactive, 'version' => 0],
            );
            $row = TenantFeatureState::query()->where('tenant_id', $tenant->id)->where('feature_key', $key)->lockForUpdate()->firstOrFail();

            $history = $change($row);
            if ($row->isDirty()) {
                $row->version++;
                $row->save();
            }

            return $history;
        });

        $this->cache->forgetTenant($tenant->id);

        // Notices are queued only after the commit, so the job always finds the history row.
        /** @var list<string> $notices filled by history() inside the transaction */
        $notices = $this->pendingNotices;
        $this->pendingNotices = [];
        foreach ($notices as $historyId) {
            dispatch((new SendFeatureNotice($historyId))->forTenant($tenant));
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>|null  $impact
     * @param  array<string, mixed>|null  $resolutions
     */
    private function history(Tenant $tenant, Feature $feature, string $event, ?FeatureState $from, ?FeatureState $to, AuditActor $actor, ?string $actorRef, string $reason, ?array $impact = null, ?array $resolutions = null, ?string $batchId = null, bool $notify = false): TenantFeatureStateChange
    {
        $change = TenantFeatureStateChange::query()->create([
            'tenant_id' => $tenant->id,
            'feature_key' => $feature->key,
            'event' => $event,
            'from_state' => $from,
            'to_state' => $to,
            'actor_id' => $actorRef,
            'actor_display' => mb_substr($actor->display ?? $actor->type, 0, 120),
            'reason' => $reason,
            'impact' => $impact,
            'resolutions' => $resolutions,
            'batch_id' => $batchId,
            'occurred_at' => CarbonImmutable::now(),
        ]);

        $this->audit->record('features.'.$event, $change, before: ['state' => $from?->value], after: ['state' => $to?->value, 'feature' => $feature->key],
            reason: $reason, domain: AuditDomain::Platform, tenant: new TenantKey($tenant->key), actor: $actor);

        if ($notify) {
            $this->pendingNotices[] = $change->id;
        }

        return $change;
    }

    /** @return array{0: AuditActor, 1: string|null} */
    private function actorFor(?string $actorId): array
    {
        $user = $actorId === null ? null : CentralUser::query()->find($actorId);

        return $user === null ? [AuditActor::system('Feature schedule'), null] : [AuditActor::fromUser($user), $user->id];
    }

    private function reason(string $reason): string
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new FeatureChangeRefused('Give a reason (at least 5 characters).');
        }

        return mb_substr($reason, 0, 1000);
    }
}

<?php

declare(strict_types=1);

use App\Modules\TenantLifecycle\Actions\LifecycleRefused;
use App\Modules\TenantLifecycle\Actions\LifecycleScheduler;
use App\Modules\TenantLifecycle\Actions\TenantLifecycle;
use App\Modules\TenantLifecycle\Deletion\DeletionEvidence;
use App\Modules\TenantLifecycle\Deletion\DeletionWorkflow;
use App\Modules\TenantLifecycle\Deletion\ExecuteTenantDeletion;
use App\Modules\TenantLifecycle\Models\DeletionEvidencePackage;
use App\Modules\TenantLifecycle\Models\DeletionRequest;
use App\Modules\TenantLifecycle\Models\SchoolReactivationRequest;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Lifecycle\Lifecycle;

// AfroLandTech answers of 3 December 2026 (docs/decisions/2026-12-03-prompt-13-answers.md): EV-01 deletion evidence
// package, Q-134 verified-only purge, Q-131 school reactivation request. OFF-03, OFF-04, OFF-06; §9.10.3, §9.10.4,
// §9.10.7, §9.10.8.

uses(RefreshDatabase::class);

afterEach(function () {
    CarbonImmutable::setTestNow();
    Carbon::setTestNow();
    DeletionEvidencePackage::flushEventListeners();
});

function p13Approved(string $label): array
{
    $tenant = Lifecycle::school($label);
    Identities::schoolUser($tenant, ['name' => 'Comfort Kollie']);
    $request = Lifecycle::pendingDeletion($tenant);
    $request = app(DeletionWorkflow::class)->submit(Lifecycle::staff(), $request, 'Retention period ended; no reactivation');
    app(DeletionWorkflow::class)->decide(Lifecycle::superAdmin(), $request, true, 'Retention ended for this school');
    app(DeletionWorkflow::class)->decide(Lifecycle::staff(['tenant.approve_deletion']), $request, true, 'Second approval given here');
    Lifecycle::backupSucceeded($request->pre_deletion_export_id);

    return [$tenant->refresh(), $request->refresh()];
}

test('EV-01: a completed deletion leaves one immutable central evidence package with every required part', function () {
    [$tenant, $request] = p13Approved('evidence');
    expect(app(ExecuteTenantDeletion::class)($request->id))->toBe('completed');

    $package = DeletionEvidencePackage::query()->where('deletion_request_id', $request->id)->sole();
    $doc = $package->content();
    expect($package->sha256)->toBe(DeletionEvidence::hashOf($package))->and($package->school_code)->toBe($tenant->school_code)
        ->and($doc['cancellation']['history'])->not->toBeEmpty()->and($doc['cancellation']['cancelled_at'])->not->toBeNull()
        ->and(array_column($doc['approvals'], 'capacity'))->toEqualCanonicalizing(['super_administrator', 'deletion_approver'])
        ->and($doc['backup']['checksum_sha256'])->not->toBeNull()->and($doc['backup']['storage_ref'])->not->toBeNull()
        ->and($doc['classification']['snapshot_at_submission'])->not->toBeNull()
        ->and(array_column($doc['manifest'], 'object'))->toContain('table:users', 'table:audit_events', 'files:school')
        ->and($doc['deleted'])->toContain('table:permissions')
        ->and(array_column($doc['retained'], 'why', 'object')['table:users'])->toBe('retained_unverified')
        ->and($doc['timestamps']['purge_started_at'])->not->toBeNull()->and($doc['timestamps']['completed_at'])->not->toBeNull()
        ->and($doc['verification']['all_verified'])->toBeTrue()->and($doc['verification']['school_account_locked'])->toBeTrue()
        ->and($doc['failures'])->toBe([])
        ->and($doc['final_audit_reference']['action'])->toBe('tenant.deleted');

    // Append-only (database triggers): the package can be neither changed nor removed.
    expect(fn () => DB::connection('central')->table('deletion_evidence_packages')->where('id', $package->id)->update(['sha256' => str_repeat('0', 64)]))->toThrow(QueryException::class)
        ->and(fn () => DB::connection('central')->table('deletion_evidence_packages')->where('id', $package->id)->delete())->toThrow(QueryException::class);
});

test('EV-01: missing evidence before the purge fails the deletion safely; nothing is removed', function () {
    [$tenant, $request] = p13Approved('noevidence');
    DB::connection('central')->table('deletion_requests')->where('id', $request->id)->update(['classification_summary' => null]);

    expect(app(ExecuteTenantDeletion::class)($request->id))->toBe('failed')
        ->and($request->refresh()->error)->toContain('required evidence is missing')->toContain('classification snapshot')
        ->and($request->purge_started_at)->toBeNull()
        ->and($tenant->refresh()->status->value)->toBe('pending_deletion');
});

test('EV-01: if the evidence package cannot be stored, the school is not marked Deleted and the run resumes later', function () {
    [$tenant, $request] = p13Approved('nopackage');
    DeletionEvidencePackage::creating(fn () => throw new RuntimeException('evidence store unavailable'));

    expect(app(ExecuteTenantDeletion::class)($request->id))->toBe(ExecuteTenantDeletion::INTERRUPTED)
        ->and($tenant->refresh()->status->value)->toBe('pending_deletion')
        ->and(DeletionEvidencePackage::query()->count())->toBe(0)
        ->and($request->refresh()->status)->toBe('executing');

    DeletionEvidencePackage::flushEventListeners();
    expect(app(ExecuteTenantDeletion::class)($request->id))->toBe('completed');
    $package = DeletionEvidencePackage::query()->where('deletion_request_id', $request->id)->sole();
    expect($package->content()['failures'])->toHaveCount(1)->and($package->content()['failures'][0]['action'])->toBe('tenant.deletion_interrupted');
});

test('Q-131: an authorized school user asks for reactivation; AfroLandTech declines or reactivates, which completes it', function () {
    $tenant = Lifecycle::school('schoolreact');
    $user = Lifecycle::schoolUser($tenant, ['subscription.request_cancellation']);
    $other = Lifecycle::schoolUser($tenant, ['subscription.view']);
    $lifecycle = app(TenantLifecycle::class);

    // Not while the school is active; never without the permission.
    expect(fn () => Identities::in($tenant, fn () => $lifecycle->requestReactivationBySchool($user, $tenant, 'We want to come back')))->toThrow(LifecycleRefused::class);
    Lifecycle::cancel($tenant);
    expect(fn () => Identities::in($tenant, fn () => $lifecycle->requestReactivationBySchool($other, $tenant->refresh(), 'We want to come back')))->toThrow(AuthorizationException::class);

    $first = Identities::in($tenant, fn () => $lifecycle->requestReactivationBySchool($user, $tenant->refresh(), 'Fees settled with the board'));
    expect($first->status)->toBe('pending')
        ->and(fn () => Identities::in($tenant, fn () => $lifecycle->requestReactivationBySchool($user, $tenant->refresh(), 'Asking a second time')))->toThrow(LifecycleRefused::class);

    $lifecycle->declineSchoolReactivation(Lifecycle::staff(), $first, 'Outstanding balance not yet paid');
    expect($first->refresh()->status)->toBe('declined')->and($first->decision_reason)->toBe('Outstanding balance not yet paid');

    $second = Identities::in($tenant, fn () => $lifecycle->requestReactivationBySchool($user, $tenant->refresh(), 'Balance paid, receipt sent'));
    $lifecycle->reactivate(Lifecycle::staff(), $tenant->refresh(), 'Balance paid, receipt checked');
    expect($second->refresh()->status)->toBe('completed')->and($tenant->refresh()->status->value)->toBe('active');
});

test('Q-131: an open school request expires when the school reaches Pending Deletion', function () {
    $tenant = Lifecycle::school('reactexpire');
    $user = Lifecycle::schoolUser($tenant, ['subscription.request_cancellation']);
    $cancelled = Lifecycle::at('2027-01-04 10:00:00');
    Lifecycle::cancel($tenant);
    $request = Identities::in($tenant, fn () => app(TenantLifecycle::class)->requestReactivationBySchool($user, $tenant->refresh(), 'Please keep our school'));

    Lifecycle::at($cancelled->addDays(120));
    app(LifecycleScheduler::class)->tick();
    expect($tenant->refresh()->status->value)->toBe('pending_deletion')->and($request->refresh()->status)->toBe('expired')
        ->and(DeletionRequest::query()->where('tenant_id', $tenant->id)->exists())->toBeTrue();
});

test('Q-131 isolation: a school sees only its own reactivation requests on its offboarding page', function () {
    $a = Lifecycle::school('react-a');
    $b = Lifecycle::school('react-b');
    Lifecycle::cancel($a);
    Lifecycle::cancel($b);
    $userB = Lifecycle::schoolUser($b, ['subscription.request_cancellation']);
    Identities::in($b, fn () => app(TenantLifecycle::class)->requestReactivationBySchool($userB, $b->refresh(), 'Marker reason of school B'));
    $userA = Lifecycle::schoolUser($a, ['subscription.request_cancellation']);

    Identities::fullySignedIn($userA, $a);
    $this->get(route('school.offboarding'))->assertOk()->assertSee('Ask AfroLandTech to reactivate')->assertDontSee('Marker reason of school B');
    expect(SchoolReactivationRequest::query()->where('tenant_id', $a->id)->count())->toBe(0);
})->group('isolation');

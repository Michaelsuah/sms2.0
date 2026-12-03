<?php

declare(strict_types=1);

use App\Modules\Identity\Models\CentralRole;
use App\Modules\Tenancy\Exceptions\TenantAccessDenied;
use App\Modules\Tenancy\Models\TenantStatus;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use App\Modules\TenantLifecycle\Actions\LifecycleRefused;
use App\Modules\TenantLifecycle\Classification\DataClassifications;
use App\Modules\TenantLifecycle\Deletion\DeletionEvidence;
use App\Modules\TenantLifecycle\Deletion\DeletionWorkflow;
use App\Modules\TenantLifecycle\Deletion\ExecuteTenantDeletion;
use App\Modules\TenantLifecycle\Models\DeletionApproval;
use App\Modules\TenantLifecycle\Models\DeletionAuditEntry;
use App\Modules\TenantLifecycle\Models\DeletionEvidencePackage;
use App\Support\Audit\AuditEvent;
use App\Support\Files\FileStore;
use App\Support\Files\StoredFile;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Lifecycle\Lifecycle;

// AC3 (OFF-04, OFF-06; §9.10.4, §9.10.5, §9.10.8, §9.10.9; D-21, D13-4): deletion needs two distinct approvers who
// are not the requester, runs only after a successful pre-deletion backup, purges Category 1, keeps Category 2 as the
// restricted archive, verifies the result and records it immutably.

uses(RefreshDatabase::class);

afterEach(function () {
    CarbonImmutable::setTestNow();
    Carbon::setTestNow();
});

/** A school with users, an audit trail and a file, at Pending Deletion with a submitted request. */
function p13DeletionCandidate(string $label): array
{
    $tenant = Lifecycle::school($label);
    Identities::schoolUser($tenant, ['name' => 'Comfort Kollie']);
    Identities::in($tenant, fn () => app(FileStore::class)->put('report card scan', new StoredFile('documents', 'txt', 'audit.view', 'standard')));
    $request = Lifecycle::pendingDeletion($tenant);
    $requester = Lifecycle::staff(['tenant.lifecycle']);
    $request = app(DeletionWorkflow::class)->submit($requester, $request, 'Retention period ended; no reactivation');

    return [$tenant->refresh(), $request, $requester];
}

function p13Counts($tenant): array
{
    // Read through the provisioning account: after deletion the resolver refuses every purpose (restricted archive).
    $db = $tenant->database()->firstOrFail()->database;
    $count = fn (string $table) => DB::connection('provisioner')->table($db.'.'.$table)->count();

    return ['users' => $count('users'), 'audit_events' => $count('audit_events'), 'migrations' => $count('migrations'), 'file_objects' => $count('file_objects'), 'permissions' => $count('permissions')];
}

test('AC3: the scheduler raises a request at day 120; nothing is deleted without approval', function () {
    [$tenant, $request] = p13DeletionCandidate('raise');

    expect($tenant->status)->toBe(TenantStatus::PendingDeletion)->and($request->status)->toBe('awaiting_approval')
        ->and($request->pre_deletion_export_id)->not->toBeNull()
        ->and(DB::connection('central')->table('export_jobs')->where('id', $request->pre_deletion_export_id)->value('trigger'))->toBe('pre_deletion')
        ->and(p13Counts($tenant)['users'])->toBeGreaterThan(0);
});

test('AC3 (D-21): two distinct approvers; the requester and the same person twice are refused', function () {
    [$tenant, $request, $requester] = p13DeletionCandidate('approvers');
    $workflow = app(DeletionWorkflow::class);

    // The requester cannot decide, even holding both capacities; the refusal is audited.
    $requester->roles()->attach(CentralRole::query()->where('key', 'platform_super_administrator')->value('id'));
    expect(fn () => $workflow->decide($requester, $request, true, 'I approve my own request'))->toThrow(LifecycleRefused::class, 'You requested')
        ->and(AuditEvent::query()->where('action', 'tenant.deletion_self_approval_refused')->exists())->toBeTrue();

    // Neither capacity: refused.
    expect(fn () => $workflow->decide(Lifecycle::staff(['tenant.lifecycle']), $request, true, 'Looks right to me'))->toThrow(AuthorizationException::class);

    // One person, one decision.
    $super = Lifecycle::superAdmin(['tenant.approve_deletion']);
    $workflow->decide($super, $request, true, 'Retention ended; backup requested');
    expect(fn () => $workflow->decide($super, $request->refresh(), true, 'Approving again'))->toThrow(LifecycleRefused::class, 'already decided');

    // A second Super Administrator cannot fill the place of the deletion approver.
    expect(fn () => $workflow->decide(Lifecycle::superAdmin(), $request->refresh(), true, 'Second super'))->toThrow(LifecycleRefused::class);
    expect($request->refresh()->status)->toBe('awaiting_approval');

    $workflow->decide(Lifecycle::staff(['tenant.approve_deletion']), $request, true, 'Second approval after checking the timeline');
    expect($request->refresh()->status)->toBe('approved')
        ->and(DeletionApproval::query()->where('deletion_request_id', $request->id)->pluck('capacity')->sort()->values()->all())
        ->toBe([DeletionApproval::DELETION_APPROVER, DeletionApproval::SUPER_ADMINISTRATOR]);
});

test('AC3: one rejection rejects the request; approvals are append-only', function () {
    [, $request] = p13DeletionCandidate('reject');
    app(DeletionWorkflow::class)->decide(Lifecycle::staff(['tenant.approve_deletion']), $request, false, 'The school disputes the cancellation');

    expect($request->refresh()->status)->toBe('rejected')
        ->and(fn () => DB::connection('central')->table('deletion_approvals')->where('deletion_request_id', $request->id)->update(['decision' => 'approved']))->toThrow(QueryException::class)
        ->and(fn () => DB::connection('central')->table('deletion_approvals')->where('deletion_request_id', $request->id)->delete())->toThrow(QueryException::class);
});

test('AC3: approved deletion waits for the pre-deletion backup, then purges Category 1, keeps Category 2 and verifies', function () {
    [$tenant, $request] = p13DeletionCandidate('execute');
    $before = p13Counts($tenant);
    $workflow = app(DeletionWorkflow::class);
    $workflow->decide(Lifecycle::superAdmin(), $request, true, 'Retention ended; school confirmed in writing');
    $workflow->decide(Lifecycle::staff(['tenant.approve_deletion']), $request, true, 'Checked the timeline and the backup request');

    // The queued job ran (sync queue) and is waiting for the backup: nothing deleted.
    expect(app(ExecuteTenantDeletion::class)($request->id))->toBe(ExecuteTenantDeletion::WAITING)
        ->and(p13Counts($tenant))->toBe($before)->and($tenant->refresh()->status)->toBe(TenantStatus::PendingDeletion);

    Lifecycle::backupSucceeded($request->pre_deletion_export_id);
    expect(app(ExecuteTenantDeletion::class)($request->id))->toBe('completed');

    $after = p13Counts($tenant);
    $request->refresh();
    // Q-134 (AfroLandTech, 3 December 2026): only Category 1 data whose legal retention is verified is removed
    // (here the permission catalog copy); unverified Category 1 data (users, file records, files) is kept.
    expect($before['permissions'])->toBeGreaterThan(0)->and($after['permissions'])->toBe(0)
        ->and($after['users'])->toBe($before['users'])->and($after['file_objects'])->toBe($before['file_objects'])
        ->and($after['audit_events'])->toBeGreaterThanOrEqual($before['audit_events'])->and($after['audit_events'])->toBeGreaterThan(0)
        ->and($after['migrations'])->toBe($before['migrations'])
        ->and($request->status)->toBe('completed')->and($request->verified)->toBeTrue()
        ->and($tenant->refresh()->status)->toBe(TenantStatus::Deleted)->and($tenant->archive_status)->toBe('retained_archive')
        ->and(DeletionAuditEntry::query()->where('deletion_request_id', $request->id)->where('object', 'table:permissions')->value('action'))->toBe('purged')
        ->and(DeletionAuditEntry::query()->where('deletion_request_id', $request->id)->where('object', 'table:users')->value('action'))->toBe('retained_unverified')
        ->and(DeletionAuditEntry::query()->where('deletion_request_id', $request->id)->where('object', 'table:audit_events')->value('action'))->toBe('retained')
        ->and(DeletionAuditEntry::query()->where('deletion_request_id', $request->id)->where('verified', false)->exists())->toBeFalse();

    // EV-01: the permanent evidence package is stored centrally and its hash matches its document.
    $package = DeletionEvidencePackage::query()->where('deletion_request_id', $request->id)->sole();
    expect($package->sha256)->toBe(DeletionEvidence::hashOf($package))
        ->and($package->content()['deleted'])->toContain('table:permissions')->not->toContain('table:users');

    // The school's files are kept until their legal retention is verified (Q-134); the restricted archive is never
    // opened for the school again.
    expect(Storage::disk((string) config('alt.files.disk'))->allFiles($tenant->tenantKey()->value))->not->toBe([]);
    foreach ([ResolutionPurpose::Request, ResolutionPurpose::Offboarding, ResolutionPurpose::SubscriptionOnly, ResolutionPurpose::Job, ResolutionPurpose::Deletion, ResolutionPurpose::Support] as $purpose) {
        expect(fn () => app(TenantDatabaseResolver::class)->run($tenant->refresh(), $purpose, fn () => 1))->toThrow(TenantAccessDenied::class);
    }

    // The school's own MySQL account is locked: its credentials no longer open a connection (MySQL error 3118).
    $database = $tenant->database()->firstOrFail();
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s', $database->host, $database->port ?? 3306, $database->database);
    expect(fn () => new PDO($dsn, $database->username, $database->password))->toThrow(PDOException::class, 'locked');

    // The deletion audit is immutable.
    expect(fn () => DB::connection('central')->table('deletion_audit')->where('deletion_request_id', $request->id)->delete())->toThrow(QueryException::class);
});

test('AC3: a failed pre-deletion backup stops the deletion', function () {
    [$tenant, $request] = p13DeletionCandidate('badbackup');
    $before = p13Counts($tenant);
    app(DeletionWorkflow::class)->decide(Lifecycle::superAdmin(), $request, true, 'Retention ended for this school');
    app(DeletionWorkflow::class)->decide(Lifecycle::staff(['tenant.approve_deletion']), $request, true, 'Second approval given');
    DB::connection('central')->table('export_jobs')->where('id', $request->pre_deletion_export_id)->update(['status' => 'failed']);

    expect(app(ExecuteTenantDeletion::class)($request->id))->toBe('failed')->and($request->refresh()->status)->toBe('failed')
        ->and(p13Counts($tenant))->toBe($before)->and($tenant->refresh()->status)->toBe(TenantStatus::PendingDeletion);
});

test('AC3 (OFF-04): the deletion job refuses a school database holding an unclassified table', function () {
    [$tenant, $request] = p13DeletionCandidate('unclassified');
    app(TenantDatabaseResolver::class)->run($tenant, ResolutionPurpose::Provisioning, fn () => Schema::connection('tenant')->create('rogue_notes', function ($t) {
        $t->id();
        $t->string('note');
    }));
    $before = p13Counts($tenant);
    app(DeletionWorkflow::class)->decide(Lifecycle::superAdmin(), $request, true, 'Retention ended for this school');
    app(DeletionWorkflow::class)->decide(Lifecycle::staff(['tenant.approve_deletion']), $request, true, 'Second approval given');
    Lifecycle::backupSucceeded($request->pre_deletion_export_id);

    expect(app(ExecuteTenantDeletion::class)($request->id))->toBe('failed')
        ->and($request->refresh()->error)->toContain('rogue_notes')
        ->and(p13Counts($tenant))->toBe($before)->and($tenant->refresh()->status)->toBe(TenantStatus::PendingDeletion);
});

test('AC3 (§9.10.4, Q-134): every Category 2 object is retained; only verified Category 1 tables are purged', function () {
    $c = app(DataClassifications::class);
    foreach (['migrations', 'audit_events', 'approval_requests', 'approval_decisions', 'document_number_patterns', 'student_id_sequences'] as $table) {
        expect($c->forTable($table)['category'] ?? null)->toBe(2)->and($c->treatment('table:'.$table))->not->toBe('purged');
    }
    foreach (['users', 'roles', 'user_roles', 'login_events', 'file_objects', 'school_settings'] as $table) {
        expect($c->forTable($table)['category'] ?? null)->toBe(1)->and($c->treatment('table:'.$table))->toBe('retained_unverified');
    }
    expect($c->treatment('files:school'))->toBe('retained_unverified');
    foreach (['user_sessions', 'password_resets', 'account_activations', 'recovery_codes', 'mfa_factors', 'idempotency_keys', 'permissions', 'setup_checklist_items'] as $table) {
        expect($c->forTable($table)['category'] ?? null)->toBe(1)->and($c->treatment('table:'.$table))->toBe('purged');
    }
});

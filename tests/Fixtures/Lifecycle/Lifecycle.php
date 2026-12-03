<?php

declare(strict_types=1);

namespace Tests\Fixtures\Lifecycle;

use App\Modules\Authorization\Models\Permission;
use App\Modules\Identity\Models\CentralRole;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\TenantLifecycle\Actions\LifecycleScheduler;
use App\Modules\TenantLifecycle\Actions\TenantLifecycle;
use App\Modules\TenantLifecycle\Models\DeletionRequest;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditSubject;
use App\Support\Publication\Publication;
use App\Support\Publication\Publisher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Onboarding\Onboarding;

/**
 * Prompt 13 fixtures: provisioned schools with a registry code and published public pages, platform staff with chosen
 * permissions, Platform Super Administrators, and the cancel → frozen clock path. Fictional data only.
 */
final class Lifecycle
{
    public static function school(string $label = 'a'): Tenant
    {
        Features::catalog();
        $tenant = Identities::school($label);
        self::publish($tenant);

        return $tenant;
    }

    /** The approved public profile and website of the school (the D-22 subjects: subject_type school, id = code). */
    public static function publish(Tenant $tenant): void
    {
        $approver = AuditActor::fromUser(self::staff([]));
        $publisher = app(Publisher::class);
        $publisher->publish('school_profile', AuditSubject::of('school', (string) $tenant->school_code), ['name' => 'Fixture school '.$tenant->school_code], $approver);
        $publisher->publish('school_website', AuditSubject::of('school', (string) $tenant->school_code), ['home' => 'Welcome'], $approver);
    }

    /** @return array<string, string> type => status */
    public static function publications(Tenant $tenant): array
    {
        return Publication::query()->where('subject_type', 'school')->where('subject_id', $tenant->school_code)
            ->whereIn('status', ['published', 'suspended'])->pluck('status', 'type')
            ->map(fn ($s) => $s instanceof \BackedEnum ? (string) $s->value : (string) $s)->all();
    }

    /** @param list<string> $permissions */
    public static function staff(array $permissions = ['tenant.lifecycle']): CentralUser
    {
        return Onboarding::staff($permissions);
    }

    /** @param list<string> $extra */
    public static function superAdmin(array $extra = []): CentralUser
    {
        $user = self::staff($extra);
        $user->roles()->attach(CentralRole::query()->where('key', 'platform_super_administrator')->value('id'));

        return $user;
    }

    /** A school user holding exactly the given permissions in the school. */
    public static function schoolUser(Tenant $tenant, array $permissions): SchoolUser
    {
        $user = Identities::schoolUser($tenant, [], ['p13_'.substr(md5(implode(',', $permissions).microtime()), 0, 8) => null]);
        Identities::in($tenant, function () use ($user, $permissions) {
            $role = $user->roles()->firstOrFail();
            $role->permissions()->sync(Permission::query()->whereIn('key', $permissions)->pluck('id')->all());
        });

        return $user;
    }

    /** Freezes the clock (§33.6 frozen-time tests). */
    public static function at(CarbonImmutable|string $when): CarbonImmutable
    {
        $at = $when instanceof CarbonImmutable ? $when : CarbonImmutable::parse($when, 'UTC');
        Carbon::setTestNow($at);
        CarbonImmutable::setTestNow($at);

        return $at;
    }

    /** Requests and confirms a cancellation now; returns the cancelled tenant. */
    public static function cancel(Tenant $tenant, ?CentralUser $by = null): Tenant
    {
        $by ??= self::staff();
        $lifecycle = app(TenantLifecycle::class);
        $lifecycle->requestCancellation($by, $tenant, 'school_request', 'The school asked to leave the platform');

        return $lifecycle->confirmCancellation($by, $tenant->refresh(), 'Cancellation confirmed by the school in writing');
    }

    /** Cancels at a frozen time and runs the clock to day 120: Pending Deletion with a raised deletion request. */
    public static function pendingDeletion(Tenant $tenant): DeletionRequest
    {
        $cancelledAt = self::at('2027-01-04 10:00:00');
        self::cancel($tenant);
        self::at($cancelledAt->addDays(120));
        app(LifecycleScheduler::class)->tick();

        return DeletionRequest::query()->where('tenant_id', $tenant->id)->latest('raised_at')->firstOrFail();
    }

    /** What the backup agent records when the pre-deletion export succeeds (tests/backup/run.sh proves the agent side). */
    public static function backupSucceeded(string $exportJobId): void
    {
        $db = DB::connection('central');
        $job = $db->table('export_jobs')->where('id', $exportJobId)->first();
        $run = strtolower((string) Str::ulid());
        $sum = hash('sha256', 'pre-deletion dump '.$exportJobId);
        $db->table('backup_runs')->insert([
            'id' => $run, 'kind' => 'tenant', 'trigger' => 'pre_deletion', 'tenant_id' => $job->tenant_id, 'database_name' => 'alt_tenant_fixture',
            'status' => 'succeeded', 'started_at' => now('UTC'), 'finished_at' => now('UTC'), 'checksum_sha256' => $sum,
            'snapshot_id' => hash('sha256', $run), 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
        ]);
        $db->table('export_jobs')->where('id', $exportJobId)->update([
            'status' => 'succeeded', 'backup_run_id' => $run, 'checksum_sha256' => $sum, 'size_bytes' => 1024,
            'storage_ref' => 'offsite-test:'.hash('sha256', $run), 'finished_at' => now('UTC'), 'updated_at' => now('UTC'),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Provisioning;

use App\Modules\Authorization\Catalog\CatalogSync;
use App\Modules\Authorization\Catalog\PermissionCatalog;
use App\Modules\Dashboard\Models\SetupChecklistItem;
use App\Modules\Dashboard\Setup\SetupChecklist;
use App\Modules\Dashboard\Setup\SetupItems;
use App\Modules\FeatureManagement\Models\Plan;
use App\Modules\FeatureManagement\Runtime\FeatureAction;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\FeatureManagement\Runtime\FeatureStateCache;
use App\Modules\FeatureManagement\Runtime\RuntimeFeatureGate;
use App\Modules\Identity\Activation\AccountActivations;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Mapping\Actions\SchoolLocations;
use App\Modules\Onboarding\Actions\OnboardingAuthority;
use App\Modules\Onboarding\Models\OnboardingRecord;
use App\Modules\Onboarding\Models\OnboardingStatus;
use App\Modules\Onboarding\Models\PrincipalContact;
use App\Modules\Onboarding\Models\ProvisioningRun;
use App\Modules\Onboarding\Models\ProvisioningStep;
use App\Modules\Onboarding\Models\School\DocumentNumberPattern;
use App\Modules\Onboarding\Models\School\SchoolSetting;
use App\Modules\Onboarding\Models\School\StudentIdSequence;
use App\Modules\Onboarding\Models\SchoolProfile;
use App\Modules\Onboarding\Models\SchoolProfileHistory;
use App\Modules\Onboarding\Notifications\OnboardingNotifier;
use App\Modules\Registry\Actions\RegistryActor;
use App\Modules\Registry\Actions\RegistryService;
use App\Modules\Registry\Codes\StudentIdPrefix;
use App\Modules\Registry\Models\School;
use App\Modules\SmsCredits\Api\SmsAccounts;
use App\Modules\Tenancy\Actions\RegisterTenant;
use App\Modules\Tenancy\Actions\TenantProvisioner;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Throwable;

/**
 * Provisioning orchestration for an APPROVED onboarding record (Prompt 12 task 4, §8.5 Figure 6, §9.3, §9.9, TEN-09,
 * PLT-02, AC2; ADR 0017 §3). Twelve steps in order. Each step is idempotent and recorded in provisioning_steps; a run
 * that stops resumes at the first unfinished step, so finished work is never repeated and nothing is created twice.
 *
 * Steps whose content belongs to a later prompt are recorded as pending_hook with a plain instruction and never faked
 * (academic structure: Prompt 15, Q-027; initial SMS allocation: Prompt 18). Grading and promotion rules are never
 * created here: the setup checklist marks them required before results can be finalized (§9.9, §10.4.8, Prompt 22).
 *
 * Runs only on the queue worker or the CLI (D5-2), as the person who started it: their tenant.provision permission is
 * re-checked when the run starts. Touches exactly one new school database (§11 of the prompt).
 */
final class ProvisionSchool
{
    /** @var array<string, string> step => plain label, in order */
    public const STEPS = [
        'allocate_code' => 'Give the school its permanent code',
        'create_tenant' => 'Create the school and its own database',
        'roles' => 'Add the default roles and permissions',
        'plan_features' => 'Apply the plan and the base features',
        'currency_numbering' => 'Set the currency and document-numbering defaults',
        'academic_structure' => 'Prepare the academic structure',
        'student_id_sequence' => 'Start the Student ID sequence',
        'setup_checklist' => 'Create the setup checklist',
        'profile' => 'Save the school profile and an unpublished public profile',
        'sms_allocation' => 'Initial SMS credit allocation',
        'first_admin' => 'Invite the first School Administrator',
        'audit' => 'Record the finished set-up',
    ];

    /** Default document types (§10.4.10 "Version 1.3 expanded document set") and their short codes (IMPL-REC, ADR 0017). */
    public const DOCUMENT_TYPES = [
        'report_card' => 'RC', 'transcript' => 'TR', 'recommendation_letter' => 'RL', 'character_letter' => 'CL',
        'transfer_certificate' => 'TC', 'enrollment_certificate' => 'EC', 'attendance_certificate' => 'AC', 'leaving_certificate' => 'LC',
        'examination_statement' => 'ES', 'admission_letter' => 'AL', 'diploma' => 'DP', 'clearance_document' => 'CD',
    ];

    /** §10.4.10 "prefix, document-type code, academic year, and running sequence" ("SCH-TR-2026-00045"). */
    public const DEFAULT_PATTERN = '{PREFIX}-{TYPE}-{YEAR}-{SEQ:5}';

    public function __construct(
        private readonly OnboardingAuthority $authority,
        private readonly RegistryService $registry,
        private readonly RegisterTenant $registerTenant,
        private readonly TenantProvisioner $tenants,
        private readonly TenantDatabaseResolver $resolver,
        private readonly AuditLogger $audit,
        private readonly OnboardingNotifier $notifier,
    ) {}

    /** N12-7: the internal tenant key of a new school (never shown to school users, who sign in with the code). */
    public static function tenantKey(string $schoolCode): string
    {
        return config('alt.onboarding.tenant_key_prefix').$schoolCode;
    }

    /** Creates the step rows of a new run (called inside the start transaction). */
    public function createSteps(ProvisioningRun $run): void
    {
        $run->forceFill(['status' => ProvisioningRun::QUEUED])->save();
        $position = 0;
        foreach (array_keys(self::STEPS) as $step) {
            (new ProvisioningStep)->forceFill(['provisioning_run_id' => $run->id, 'step' => $step, 'position' => ++$position, 'status' => ProvisioningStep::PENDING])->save();
        }
    }

    public function run(string $runId): ProvisioningRun
    {
        if (! app()->runningInConsole()) {
            throw new LogicException('Provisioning runs only on the queue worker or the CLI, never in a web request (decision D5-2).');
        }

        try {
            return Cache::lock(self::lockKey($runId), self::LOCK_SECONDS)->block(30, fn () => $this->runLocked($runId));
        } catch (LockTimeoutException) {
            // Another worker is running this set-up right now: leave it alone (code review C12-1).
            return ProvisioningRun::query()->findOrFail($runId);
        }
    }

    public const LOCK_SECONDS = 900;

    public static function lockKey(string $runId): string
    {
        return 'onboarding:provision:'.$runId;
    }

    /**
     * Called by ProvisionSchoolJob::failed() when the worker killed the run (timeout, restart) before it could record
     * its own failure (code review C12-1): the run and its running step become "failed", so a person can resume it.
     */
    public function recordKilled(string $runId, ?Throwable $e): void
    {
        $run = ProvisioningRun::query()->with('record')->find($runId);
        if ($run === null || $run->finished() || $run->status === ProvisioningRun::FAILED) {
            return;
        }
        $step = $run->steps()->where('status', ProvisioningStep::RUNNING)->first();
        $this->fail($run, $run->record, $step, $e ?? new ProvisioningRefused('The set-up job was stopped by the queue worker.'));
        Cache::lock(self::lockKey($runId))->forceRelease();
    }

    private function runLocked(string $runId): ProvisioningRun
    {
        $run = ProvisioningRun::query()->with('record')->findOrFail($runId);
        if ($run->finished()) {
            return $run;
        }

        $record = $run->record;
        $user = CentralUser::query()->find((string) $run->started_by);
        $current = null;

        try {
            if ($record->status !== OnboardingStatus::Provisioning) {
                throw new ProvisioningRefused('The onboarding record is not in provisioning.');
            }
            // The approval gate (AC1) is re-checked here: only an approved record that reached Provisioning runs.
            if ($record->decided_by === null || $record->decided_at === null) {
                throw new ProvisioningRefused('The onboarding record has no approval.');
            }
            if (! $user instanceof CentralUser || ! $this->authority->allows($user, OnboardingAuthority::PROVISION, FeatureAction::Write)) {
                throw new ProvisioningRefused('The person who started provisioning no longer holds tenant.provision.');
            }

            $run->forceFill(['status' => ProvisioningRun::RUNNING, 'attempts' => $run->attempts + 1, 'started_at' => $run->started_at ?? CarbonImmutable::now('UTC'), 'last_error' => null])->save();

            foreach ($run->steps()->get() as $step) {
                if ($step->finished()) {
                    continue;
                }
                $current = $step;
                Event::dispatch(new ProvisioningStepStarting($run->id, $step->step));
                $step->forceFill(['status' => ProvisioningStep::RUNNING, 'started_at' => CarbonImmutable::now('UTC'), 'error' => null])->save();

                [$status, $detail] = $this->{'step'.Str::studly($step->step)}($record->refresh(), $user, $run);

                $step->forceFill(['status' => $status, 'detail' => $detail, 'finished_at' => CarbonImmutable::now('UTC')])->save();
            }

            $pending = $run->steps()->where('status', ProvisioningStep::PENDING_HOOK)->exists();
            $run->forceFill(['status' => $pending ? ProvisioningRun::COMPLETED_WITH_PENDING : ProvisioningRun::COMPLETED, 'finished_at' => CarbonImmutable::now('UTC')])->save();
        } catch (Throwable $e) {
            $this->fail($run, $record, $current, $e);
        }

        return $run->refresh();
    }

    // ── Steps. Each returns [status, non-sensitive detail] and is safe to run again. ────────────────────────────────

    /** @return array{0: string, 1: array<string, mixed>} */
    private function stepAllocateCode(OnboardingRecord $record, CentralUser $user): array
    {
        $warnings = [];
        if ($record->school_id === null) {
            // The code and its link to the record commit together: a retry never allocates a second code.
            DB::connection('central')->transaction(function () use ($record, $user, &$warnings) {
                $fresh = OnboardingRecord::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
                if ($fresh->school_id !== null) {
                    return;
                }
                $registered = $this->registry->registerSchool(RegistryActor::provisioning($user), (string) $fresh->district_id, $fresh->school_name);
                $warnings = $registered->warnings;
                $fresh->forceFill(['school_id' => $registered->record->id])->save();
            });
            $record->refresh();
        }

        return [ProvisioningStep::DONE, ['school_code' => $this->school($record)->code, 'warnings' => $warnings]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function stepCreateTenant(OnboardingRecord $record): array
    {
        $school = $this->school($record);
        if ($record->tenant_id === null) {
            DB::connection('central')->transaction(function () use ($record, $school) {
                $fresh = OnboardingRecord::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
                if ($fresh->tenant_id !== null) {
                    return;
                }
                $tenant = ($this->registerTenant)(self::tenantKey($school->code), $fresh->plan_key);
                $tenant->forceFill(['school_code' => $school->code])->save();
                $fresh->forceFill(['tenant_id' => $tenant->id])->save();
            });
            $record->refresh();
        }

        // §11 of the prompt: provisioning touches exactly one NEW school database. A schema that already exists under
        // the new school's name before its registry entry does is never adopted (it could hold another school's data).
        $tenant = $this->tenant($record);
        if ($tenant->database()->doesntExist()) {
            $name = TenantProvisioner::databaseName($tenant);
            if ($this->tenants->schemaExists($tenant)) {
                throw new ProvisioningRefused("A database named {$name} already exists. Nothing was changed. An operator must check it before this school can be set up.");
            }
        }
        $database = $this->tenants->provision($tenant);

        return [ProvisioningStep::DONE, ['database_status' => $database->status->value, 'schema_version' => $database->schema_version]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function stepRoles(OnboardingRecord $record): array
    {
        return $this->inSchool($record, function () {
            app(CatalogSync::class)->syncSchool();
            if (! Role::query()->where('key', 'school_administrator')->exists()) {
                throw new ProvisioningRefused('The School Administrator role template is missing.');
            }

            return [ProvisioningStep::DONE, ['roles' => Role::query()->count(), 'catalog_version' => PermissionCatalog::VERSION]];
        });
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function stepPlanFeatures(OnboardingRecord $record): array
    {
        $tenant = $this->tenant($record);
        if ($record->plan_key !== null && ! Plan::query()->where('key', $record->plan_key)->where('is_active', true)->exists()) {
            throw new ProvisioningRefused('The plan chosen for this school is no longer active. Choose another plan on the plans screen, then resume.');
        }
        if ($tenant->plan_ref !== $record->plan_key) {
            $before = $tenant->plan_ref;
            $tenant->forceFill(['plan_ref' => $record->plan_key])->save();
            $this->audit->record('features.plan_assigned', null, before: ['plan' => $before], after: ['plan' => $record->plan_key], reason: 'Onboarding '.$record->reference,
                tenant: $tenant->tenantKey(), actor: AuditActor::system('Provisioning'));
        }
        app(FeatureStateCache::class)->forgetTenant($tenant->id);

        // Base features (D-49) follow from the active tenant; centrally activated modules are never switched on by
        // provisioning (activation is an explicit platform act, §8.7). Recorded for the step log.
        $snapshot = app(RuntimeFeatureGate::class)->snapshot($tenant);
        $active = array_keys(array_filter($snapshot->states, fn (FeatureState $state) => $state === FeatureState::Active));

        return [ProvisioningStep::DONE, ['plan' => $record->plan_key, 'active_features' => count($active)]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function stepCurrencyNumbering(OnboardingRecord $record): array
    {
        $code = $this->school($record)->code;
        $currency = (string) $record->operating_currency;

        return $this->inSchool($record, function () use ($code, $currency) {
            // Created once; a later change by the school is never overwritten by a resumed run.
            if (! SchoolSetting::query()->where('key', 'currency')->exists()) {
                (new SchoolSetting)->forceFill(['key' => 'currency', 'value' => ['operating' => $currency, 'supported' => ['LRD', 'USD']]])->save();
            }
            foreach (self::DOCUMENT_TYPES as $type => $typeCode) {
                if (! DocumentNumberPattern::query()->where('document_type', $type)->exists()) {
                    (new DocumentNumberPattern)->forceFill(['document_type' => $type, 'type_code' => $typeCode, 'pattern' => self::DEFAULT_PATTERN, 'prefix' => $code, 'is_default' => true])->save();
                }
            }

            return [ProvisioningStep::DONE, ['operating_currency' => $currency, 'document_types' => DocumentNumberPattern::query()->count()]];
        });
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function stepAcademicStructure(OnboardingRecord $record): array
    {
        $hook = config('alt.onboarding.academic_structure_hook');
        if (! is_string($hook) || $hook === '') {
            return [ProvisioningStep::PENDING_HOOK, ['instruction' => 'No academic structure is created (Q-027). The school sets its own year and structure from its setup checklist once Prompt 15 delivers the screen.', 'owner_prompt' => 15]];
        }

        return $this->inSchool($record, function () use ($hook) {
            // Prompt 15: the hook says what it did, recorded on the run (Q-027: an empty configuration, never invented).
            $detail = app()->call([app($hook), 'run']);

            return [ProvisioningStep::DONE, ['hook' => class_basename($hook), ...(is_array($detail) ? $detail : [])]];
        });
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function stepStudentIdSequence(OnboardingRecord $record): array
    {
        $prefix = StudentIdPrefix::fromSchoolCode($this->school($record)->code);

        return $this->inSchool($record, function () use ($prefix) {
            if (! StudentIdSequence::query()->where('prefix', $prefix)->exists()) {
                (new StudentIdSequence)->forceFill(['prefix' => $prefix, 'next_value' => 1])->save();
            }

            return [ProvisioningStep::DONE, ['prefix' => $prefix, 'issued' => 0]];
        });
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function stepSetupChecklist(OnboardingRecord $record): array
    {
        return $this->inSchool($record, function () {
            app(SetupChecklist::class)->seed();
            $count = SetupChecklistItem::query()->whereIn('key', array_map(fn ($i) => $i->key, SetupItems::all()))->count();

            return [ProvisioningStep::DONE, ['items' => $count, 'required_before_results' => ['grading_promotion' => 'The school must approve its own grading and promotion rules before results can be finalized (§9.9, §10.4.8; enforced in Prompt 22).']]];
        });
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function stepProfile(OnboardingRecord $record, CentralUser $user): array
    {
        $school = $this->school($record);
        $tenant = $this->tenant($record);

        $profile = DB::connection('central')->transaction(function () use ($record, $school, $tenant, $user) {
            $existing = SchoolProfile::query()->where('school_id', $school->id)->lockForUpdate()->first();
            if ($existing !== null) {
                return $existing;
            }

            $profile = new SchoolProfile;
            $profile->forceFill([
                'school_id' => $school->id, 'tenant_id' => $tenant->id, 'onboarding_record_id' => $record->id, 'category_id' => $record->category_id,
                // Prompt 14: the coordinates arrive through the first capture below, never copied unchecked.
                'address' => $record->address, 'latitude' => null, 'longitude' => null, 'location_status' => 'pending',
                'estimated_enrolment' => $record->estimated_enrolment, 'operating_currency' => $record->operating_currency,
                'principal_photo_file_id' => $record->principal_photo_file_id, 'school_photo_file_id' => $record->school_photo_file_id,
                'public_profile_status' => 'unpublished',
            ])->save();
            $profile->levels()->sync($record->level_ids ?? []);

            (new PrincipalContact)->forceFill([
                'school_profile_id' => $profile->id, 'name' => $record->principal_name, 'phone' => $record->principal_phone, 'email' => $record->principal_email,
                'effective_from' => CarbonImmutable::now('UTC')->startOfDay(), 'reason' => 'Recorded at onboarding '.$record->reference, 'recorded_by' => $user->id,
                'created_at' => CarbonImmutable::now('UTC'),
            ])->save();

            (new SchoolProfileHistory)->forceFill(['school_profile_id' => $profile->id, 'field' => 'profile', 'before' => null,
                'after' => ['created_from' => $record->reference], 'reason' => 'Created at provisioning', 'changed_by' => $user->id, 'changed_at' => CarbonImmutable::now('UTC')])->save();

            // §8.5, §8.8.2 (Prompt 14): the onboarding coordinates become the first capture, Pending until a different
            // person verifies them (D-60). In this transaction, so a resumed run never makes a second one.
            app(SchoolLocations::class)->captureFromOnboarding($record, $profile, $user);

            return $profile;
        });

        return [ProvisioningStep::DONE, ['location_status' => $profile->location_status, 'public_profile' => $profile->public_profile_status, 'levels' => count($record->level_ids ?? [])]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function stepSmsAllocation(OnboardingRecord $record): array
    {
        // Prompt 18 (D18-4): the school's SMS account is opened and listed on the platform SMS credits console as
        // "Initial allocation pending". The quantity is entered there by an authorized administrator: plan credit
        // quantities are not defined (no number is invented), so this step stays pending until that allocation.
        if ($record->tenant_id !== null) {
            app(SmsAccounts::class)->openForNewSchool($record->tenant_id);
        }

        return [ProvisioningStep::PENDING_HOOK, [
            'instruction' => 'Enter the school\'s initial SMS credits on the SMS credits console (Initial allocation pending). No quantity is set here: plan credit quantities are not defined yet.',
            'plan' => $record->plan_key, 'owner_prompt' => 18, 'account' => $record->tenant_id !== null ? 'opened' : 'not_opened',
        ]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function stepFirstAdmin(OnboardingRecord $record): array
    {
        $name = (string) $record->admin_name;
        $email = mb_strtolower((string) $record->admin_email);
        $phone = $record->admin_phone;

        return $this->inSchool($record, function () use ($name, $email, $phone) {
            // Account, role and audit commit together (code review C12-3): a retry never finds an account without its role.
            $user = DB::connection('tenant')->transaction(function () use ($name, $email, $phone) {
                $user = SchoolUser::query()->where('email', $email)->lockForUpdate()->first();
                $created = $user === null;
                if ($created) {
                    $user = new SchoolUser;
                    // A random password nobody knows: the person chooses their own through the invitation (D6-5).
                    $user->forceFill(['user_type' => 'staff', 'name' => $name, 'email' => $email, 'phone' => $phone,
                        'password' => Str::password(40), 'status' => 'active', 'activation_required' => true])->save();
                    $this->audit->record('identity.account.created', $user, after: ['type' => 'staff', 'roles' => ['school_administrator']], domain: AuditDomain::School, actor: AuditActor::system('Provisioning'));
                }
                $role = Role::query()->where('key', 'school_administrator')->firstOrFail();
                if (! $user->roles()->whereKey($role->id)->exists()) {
                    $user->roles()->attach($role->id);
                    $this->audit->record('authorization.role_assigned', $user, after: ['role' => 'school_administrator'], reason: 'First School Administrator (onboarding)',
                        domain: AuditDomain::School, actor: AuditActor::system('Provisioning'));
                }

                return $user;
            });

            // Always a fresh link (code review C12-2): a resumed run never assumes an earlier, possibly unsent link
            // reached the person. A new link replaces any older unused one. A send failure fails the step (resumable).
            if (! app(AccountActivations::class)->issue($user, AccountActivations::INVITATION, AuditActor::system('Provisioning'))) {
                throw new ProvisioningRefused('The invitation could not be sent: the first administrator has no email address.');
            }

            return [ProvisioningStep::DONE, ['account' => $user->opaqueRef(), 'invitation' => 'sent', 'mfa' => 'required at first sign-in']];
        });
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function stepAudit(OnboardingRecord $record, CentralUser $user, ProvisioningRun $run): array
    {
        $tenant = $this->tenant($record);
        $steps = $run->steps()->get()->mapWithKeys(fn (ProvisioningStep $s) => [$s->step => $s->step === 'audit' ? 'done' : $s->status])->all();

        DB::connection('central')->transaction(function () use ($record, $user, $tenant, $steps) {
            OnboardingRecord::query()->whereKey($record->id)->lockForUpdate()->firstOrFail()->forceFill(['status' => OnboardingStatus::Provisioned])->save();
            $this->audit->record('onboarding.provisioned', $record, after: ['school_code' => $this->school($record)->code, 'steps' => $steps],
                tenant: $tenant->tenantKey(), actor: AuditActor::fromUser($user));
        });

        try {
            $this->notifier->statusChanged($record->refresh(), OnboardingNotifier::PROVISIONED);
        } catch (Throwable $e) {
            report($e);
        }

        return [ProvisioningStep::DONE, ['steps' => count($steps)]];
    }

    // ── Helpers ─────────────────────────────────────────────────────────────────────────────────────────────────

    private function school(OnboardingRecord $record): School
    {
        return School::query()->find((string) $record->school_id) ?? throw new ProvisioningRefused('The school code is not allocated yet.');
    }

    private function tenant(OnboardingRecord $record): Tenant
    {
        return Tenant::query()->find((string) $record->tenant_id) ?? throw new ProvisioningRefused('The school is not created yet.');
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    private function inSchool(OnboardingRecord $record, \Closure $work): mixed
    {
        return $this->resolver->run($this->tenant($record), ResolutionPurpose::Provisioning, $work);
    }

    private function fail(ProvisioningRun $run, OnboardingRecord $record, ?ProvisioningStep $step, Throwable $e): void
    {
        $message = $this->sanitize($e);
        $step?->forceFill(['status' => ProvisioningStep::FAILED, 'error' => $message, 'finished_at' => CarbonImmutable::now('UTC')])->save();
        $run->forceFill(['status' => ProvisioningRun::FAILED, 'last_error' => ($step === null ? '' : $step->step.': ').$message])->save();

        Log::critical('onboarding.provisioning_failed', ['reference' => $record->reference, 'step' => $step?->step, 'error' => $e::class]);
        report($e); // the full detail goes to the server log only; the console shows the sanitized message
        $this->audit->record('onboarding.provisioning_failed', $record, after: ['step' => $step?->step, 'error' => class_basename($e)], actor: AuditActor::system('Provisioning'));
    }

    /**
     * A plain message without SQL, credentials, internal keys or stack details (§30.3; security review S12-1). Only the
     * module's own refusals and validation messages are shown as written; anything else gets a generic message and the
     * detail stays in the server log (Log::critical in fail()).
     */
    private function sanitize(Throwable $e): string
    {
        return match (true) {
            $e instanceof ProvisioningRefused => mb_substr($e->getMessage(), 0, 500),
            $e instanceof ValidationException => mb_substr(implode(' ', $e->validator->errors()->all()), 0, 500),
            $e instanceof QueryException => 'A database error stopped this step (SQLSTATE '.($e->errorInfo[0] ?? 'n/a').'). The details are in the server log.',
            default => 'This step stopped unexpectedly. The details are in the server log (reference: '.class_basename($e).').',
        };
    }
}

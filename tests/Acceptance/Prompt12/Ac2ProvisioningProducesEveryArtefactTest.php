<?php

declare(strict_types=1);

use App\Modules\Dashboard\Models\SetupChecklistItem;
use App\Modules\Dashboard\Setup\SetupItems;
use App\Modules\FeatureManagement\Models\Plan;
use App\Modules\Identity\Models\AccountActivation;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Onboarding\Actions\OnboardingRefused;
use App\Modules\Onboarding\Actions\OnboardingService;
use App\Modules\Onboarding\Models\OnboardingStatus;
use App\Modules\Onboarding\Models\PrincipalContact;
use App\Modules\Onboarding\Models\ProvisioningRun;
use App\Modules\Onboarding\Models\ProvisioningStep;
use App\Modules\Onboarding\Models\School\DocumentNumberPattern;
use App\Modules\Onboarding\Models\School\SchoolSetting;
use App\Modules\Onboarding\Models\School\StudentIdSequence;
use App\Modules\Onboarding\Models\SchoolProfile;
use App\Modules\Onboarding\Notifications\OnboardingNotifier;
use App\Modules\Onboarding\Provisioning\ProvisioningStepStarting;
use App\Modules\Onboarding\Provisioning\ProvisionSchool;
use App\Modules\Registry\Models\School;
use App\Modules\Tenancy\Models\TenantDatabaseStatus;
use App\Support\Audit\AuditEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Identity\RecordingMessenger;
use Tests\Fixtures\Onboarding\Onboarding;

// AC2 (TEN-09, PLT-02, §9.9, §8.5): provisioning produces every §9.9 artefact; grading-rule approval is enforced later
// and flagged on the checklist. Each step is idempotent and resumable.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->messages = RecordingMessenger::install();
});

test('AC2: provisioning an approved record produces every §9.9 artefact', function () {
    $record = Onboarding::provisioned();
    $run = Onboarding::run($record);
    $tenant = Onboarding::tenant($record);
    $school = School::query()->findOrFail($record->school_id);
    $steps = $run->steps()->pluck('status', 'step')->all();

    // The run: every step finished; the hook of a later prompt is recorded, not faked. Prompt 15 wired the
    // academic-structure hook (P12-F4; decision D15-9 in docs/decisions/2026-12-08-prompt-15-decisions.md), so only the
    // SMS allocation hook (Prompt 18) is still pending.
    expect($record->status)->toBe(OnboardingStatus::Provisioned)
        ->and($run->status)->toBe(ProvisioningRun::COMPLETED_WITH_PENDING)
        ->and(array_keys($steps))->toBe(array_keys(ProvisionSchool::STEPS))
        ->and(array_filter($steps, fn ($s) => $s !== ProvisioningStep::DONE))->toBe(['sms_allocation' => 'pending_hook']);

    // Registry record with a generated permanent code, and the tenant registry record linked to it.
    expect($school->code)->toMatch('/^\d{8}$/')->and(str_starts_with($school->code, $record->district->code))->toBeTrue()
        ->and($tenant->school_code)->toBe($school->code)->and($tenant->key)->toBe(ProvisionSchool::tenantKey($school->code))->and($tenant->key)->toEndWith('s'.$school->code);

    // A newly provisioned dedicated database.
    expect($tenant->database()->first()->status)->toBe(TenantDatabaseStatus::Ready);

    // Completed onboarding profile with county/district, Principal history and an unpublished public profile.
    $profile = SchoolProfile::forTenant($tenant->id);
    expect($profile)->not->toBeNull()->and($profile->location_status)->toBe('pending')->and($profile->public_profile_status)->toBe('unpublished')
        ->and($profile->levels()->count())->toBe(2)->and($profile->operating_currency)->toBe('LRD')
        ->and(PrincipalContact::query()->where('school_profile_id', $profile->id)->whereNull('effective_to')->first()->name)->toBe('Musu Kollie');

    Identities::in($tenant, function () use ($school) {
        // Default roles and permissions.
        expect(Role::query()->where('key', 'school_administrator')->exists())->toBeTrue()->and(Role::query()->count())->toBeGreaterThan(10);
        // Currency and document-numbering defaults.
        expect(SchoolSetting::query()->where('key', 'currency')->first()->value)->toBe(['operating' => 'LRD', 'supported' => ['LRD', 'USD']])
            ->and(DocumentNumberPattern::query()->count())->toBe(count(ProvisionSchool::DOCUMENT_TYPES))
            ->and(DocumentNumberPattern::query()->where('document_type', 'transcript')->first()->only(['type_code', 'prefix', 'pattern']))
            ->toBe(['type_code' => 'TR', 'prefix' => $school->code, 'pattern' => '{PREFIX}-{TYPE}-{YEAR}-{SEQ:5}']);
        // Student ID sequence initialised, nothing issued.
        expect(StudentIdSequence::query()->sole()->only(['prefix', 'next_value']))->toBe(['prefix' => substr($school->code, 0, 2).'-'.substr($school->code, 3, 2).'-0'.substr($school->code, 5, 3), 'next_value' => 1]);
        // Setup checklist, with grading and promotion rules still to be approved by the school.
        expect(SetupChecklistItem::query()->count())->toBe(count(SetupItems::all()))
            ->and(SetupChecklistItem::query()->where('key', 'grading_promotion')->value('status'))->toBe('pending');
        // First School Administrator: invited, must activate and enrol MFA.
        $admin = SchoolUser::query()->sole();
        expect($admin->activationRequired())->toBeTrue()->and($admin->roles()->pluck('key')->all())->toBe(['school_administrator'])
            ->and(AccountActivation::query()->where('user_id', $admin->id)->where('purpose', 'invitation')->whereNull('used_at')->count())->toBe(1);
    });

    // Grading rules are never created; the checklist step says why (§9.9, §10.4.8, Prompt 22).
    expect($run->steps()->where('step', 'setup_checklist')->first()->detail['required_before_results'])->toHaveKey('grading_promotion')
        ->and($run->steps()->where('step', 'sms_allocation')->first()->detail['owner_prompt'])->toBe(18)
        ->and($run->steps()->where('step', 'academic_structure')->first()->detail)->toMatchArray(['hook' => 'AcademicStructureHook', 'checklist_step' => 'pending'])
        ->and($run->steps()->where('step', 'academic_structure')->first()->detail['default_configuration'])->toStartWith('empty (Q-027)');

    // The invitation went to the administrator's email (Mailpit in development), with a single-use link.
    $invite = $this->messages->for('account_activation_invitation');
    expect($invite)->toHaveCount(1)->and($invite[0]->to)->toBe($record->admin_email)
        ->and($invite[0]->text)->toContain('/school/activate/'.$school->code.'/');

    // The whole run is audited, and the applicant contact is told.
    expect(AuditEvent::query()->where('action', 'onboarding.provisioned')->where('tenant_key', $tenant->key)->exists())->toBeTrue()
        ->and(app(OnboardingNotifier::class)->sent())->toContain(['reference' => $record->reference, 'event' => OnboardingNotifier::PROVISIONED]);
});

test('AC2: the school starts on the chosen plan with its base features; no centrally activated module is switched on', function () {
    Features::catalog();
    $plan = Plan::query()->create(['key' => 'starter-test', 'name' => 'Starter (test)', 'is_active' => true]);

    $record = Onboarding::provisioned(overrides: ['plan_key' => $plan->key]);

    expect(Onboarding::tenant($record)->plan_ref)->toBe('starter-test')
        ->and(Onboarding::run($record)->steps()->where('step', 'plan_features')->first()->detail['active_features'])->toBeGreaterThan(0)
        ->and(DB::connection('central')->table('tenant_feature_states')->where('tenant_id', $record->tenant_id)->where('state', 'active')->count())->toBe(0);
});

test('AC2: a run stopped by a failure resumes at the failed step; finished steps are not repeated and nothing is created twice', function () {
    $record = Onboarding::approved();
    $failOnce = true;
    Event::listen(ProvisioningStepStarting::class, function (ProvisioningStepStarting $e) use (&$failOnce) {
        if ($e->step === 'student_id_sequence' && $failOnce) {
            $failOnce = false;
            throw new RuntimeException('Injected failure for the resume test');
        }
    });
    $provisioner = Onboarding::staff(['tenant.provision']);

    app(OnboardingService::class)->startProvisioning($provisioner, $record);
    $run = Onboarding::run($record);
    $codeAfterFailure = $record->refresh()->school_id;
    expect($run->status)->toBe(ProvisioningRun::FAILED)->and($run->last_error)->toContain('student_id_sequence')
        ->and($run->steps()->where('step', 'student_id_sequence')->value('status'))->toBe('failed')
        ->and($run->steps()->where('step', 'currency_numbering')->value('status'))->toBe('done')
        ->and($record->status)->toBe(OnboardingStatus::Provisioning)
        ->and(AuditEvent::query()->where('action', 'onboarding.provisioning_failed')->exists())->toBeTrue();

    $finishedBefore = $run->steps()->where('step', 'create_tenant')->value('finished_at');
    app(OnboardingService::class)->startProvisioning($provisioner, $record);

    expect($run->refresh()->status)->toBe(ProvisioningRun::COMPLETED_WITH_PENDING)->and($run->attempts)->toBe(2)
        ->and($record->refresh()->status)->toBe(OnboardingStatus::Provisioned)
        ->and($record->school_id)->toBe($codeAfterFailure)
        ->and(School::query()->count())->toBe(1)
        ->and(DB::connection('central')->table('tenants')->count())->toBe(1)
        ->and((string) $run->steps()->where('step', 'create_tenant')->value('finished_at'))->toBe((string) $finishedBefore)
        ->and(AuditEvent::query()->where('action', 'onboarding.provisioning_resumed')->exists())->toBeTrue();
    Identities::in(Onboarding::tenant($record), fn () => expect(SchoolUser::query()->count())->toBe(1)->and(StudentIdSequence::query()->count())->toBe(1));
});

test('AC2: a finished run does nothing when started again (the web-request refusal is in tests/Feature/Onboarding/ProvisioningRobustnessTest.php)', function () {
    $record = Onboarding::provisioned();
    $run = Onboarding::run($record);
    $steps = $run->steps()->get()->mapWithKeys(fn ($s) => [$s->step => (string) $s->finished_at])->all();

    expect(app(ProvisionSchool::class)->run($run->id)->steps()->get()->mapWithKeys(fn ($s) => [$s->step => (string) $s->finished_at])->all())->toBe($steps);
    expect(fn () => app(OnboardingService::class)->startProvisioning(Onboarding::staff(['tenant.provision']), $record))->toThrow(OnboardingRefused::class, 'already set up');
});

test('AC2: provisioning touches exactly one NEW database: an existing schema under the new school\'s name is never adopted', function () {
    $record = Onboarding::approved();
    $code = $record->district->code.'001'; // the code the registry will issue next in this fresh district
    // The name is unique to this test (random tenant key prefix); the test stack's MySQL is discarded after the run.
    $name = config('alt.tenancy.database_prefix').str_replace('-', '_', ProvisionSchool::tenantKey($code));
    DB::connection('provisioner')->statement("CREATE DATABASE IF NOT EXISTS `{$name}`");

    app(OnboardingService::class)->startProvisioning(Onboarding::staff(['tenant.provision']), $record);
    $run = Onboarding::run($record);

    expect($run->status)->toBe(ProvisioningRun::FAILED)
        ->and($run->steps()->where('step', 'create_tenant')->value('error'))->toContain('already exists')
        ->and(Onboarding::tenant($record->refresh())->database()->exists())->toBeFalse();
});

test('AC2 (S12-1): an unexpected failure shows a generic message in the console; the detail stays in the server log', function () {
    $record = Onboarding::approved();
    Event::listen(ProvisioningStepStarting::class, function (ProvisioningStepStarting $e) {
        if ($e->step === 'roles') {
            throw new RuntimeException('Internal detail: alt_tenant_secretname host=10.0.0.5');
        }
    });

    app(OnboardingService::class)->startProvisioning(Onboarding::staff(['tenant.provision']), $record);
    $run = Onboarding::run($record);

    expect($run->status)->toBe(ProvisioningRun::FAILED)
        ->and($run->last_error)->toContain('stopped unexpectedly')->not->toContain('alt_tenant_secretname')->not->toContain('10.0.0.5')
        ->and($run->steps()->where('step', 'roles')->value('error'))->not->toContain('secretname');
});

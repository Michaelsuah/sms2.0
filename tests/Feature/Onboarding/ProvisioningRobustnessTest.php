<?php

declare(strict_types=1);

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Identity\Models\AccountActivation;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Onboarding\Actions\OnboardingRefused;
use App\Modules\Onboarding\Actions\OnboardingService;
use App\Modules\Onboarding\Models\OnboardingStatus;
use App\Modules\Onboarding\Models\ProvisioningRun;
use App\Modules\Onboarding\Models\ProvisioningStep;
use App\Modules\Onboarding\Provisioning\ProvisionSchool;
use App\Modules\Onboarding\Provisioning\ProvisionSchoolJob;
use App\Modules\Registry\Actions\RegistryActor;
use App\Modules\Registry\Actions\RegistryService;
use App\Modules\Registry\Models\RegistryStatus;
use App\Modules\Registry\Models\School;
use App\Support\Notifications\SecurityMessage;
use App\Support\Notifications\SecurityMessenger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Identity\RecordingMessenger;
use Tests\Fixtures\Onboarding\Onboarding;

// Prompt 12 code review C12-1, C12-2, C12-3, C12-6: provisioning survives killed workers, failed sends and revoked
// permissions; the provisioning registry actor can do nothing but register a school.

uses(RefreshDatabase::class);

test('C12-6: the provisioning registry actor may register a school and nothing else', function () {
    $district = Onboarding::district();
    $provisioner = Onboarding::staff(['tenant.provision']);
    $actor = RegistryActor::provisioning($provisioner);
    $registry = app(RegistryService::class);
    $school = $registry->registerSchool($actor, $district->id, 'Allowed Registration School')->record;

    expect(fn () => $registry->registerCounty($actor, 'Not Allowed County'))->toThrow(AuthorizationException::class)
        ->and(fn () => $registry->registerDistrict($actor, $district->county_id, 'Not Allowed District'))->toThrow(AuthorizationException::class)
        ->and(fn () => $registry->rename($actor, $school, 'Renamed School', 'Should be refused'))->toThrow(AuthorizationException::class)
        ->and(fn () => $registry->setStatus($actor, $school, RegistryStatus::Inactive, 'Should be refused'))->toThrow(AuthorizationException::class)
        ->and(fn () => $registry->registerSchool(RegistryActor::provisioning(Onboarding::staff(['onboarding.manage'])), $district->id, 'No Permission School'))->toThrow(AuthorizationException::class);
});

test('C12-6: a run whose starter lost tenant.provision fails closed and creates nothing', function () {
    Queue::fake();
    $record = Onboarding::approved();
    $provisioner = Onboarding::staff(['tenant.provision']);
    $run = app(OnboardingService::class)->startProvisioning($provisioner, $record);
    DB::connection('central')->table('central_user_roles')->where('user_id', $provisioner->id)->delete();
    app(Permissions::class)->flush(); // the queued job runs with a fresh, scoped instance

    $result = app(ProvisionSchool::class)->run($run->id);

    expect($result->status)->toBe(ProvisioningRun::FAILED)->and($result->last_error)->toContain('no longer holds tenant.provision')
        ->and(School::query()->count())->toBe(0);
});

test('C12-1: a run killed by the worker is marked failed by the job and can then be resumed', function () {
    Queue::fake();
    $record = Onboarding::approved();
    $provisioner = Onboarding::staff(['tenant.provision']);
    $run = app(OnboardingService::class)->startProvisioning($provisioner, $record);
    $run->forceFill(['status' => ProvisioningRun::RUNNING])->save();
    $run->steps()->where('step', 'allocate_code')->update(['status' => ProvisioningStep::RUNNING]);

    (new ProvisionSchoolJob($run->id))->failed(new RuntimeException('Job timed out'));

    expect($run->refresh()->status)->toBe(ProvisioningRun::FAILED)
        ->and($run->steps()->where('step', 'allocate_code')->value('status'))->toBe(ProvisioningStep::FAILED);
    Queue::assertPushed(ProvisionSchoolJob::class, 1);
    app(OnboardingService::class)->startProvisioning($provisioner, $record);
    Queue::assertPushed(ProvisionSchoolJob::class, 2);
});

test('C12-1: a run left "running" past the lock lifetime (worker died without its hook) can be resumed', function () {
    Queue::fake();
    $record = Onboarding::approved();
    $provisioner = Onboarding::staff(['tenant.provision']);
    $run = app(OnboardingService::class)->startProvisioning($provisioner, $record);
    $run->forceFill(['status' => ProvisioningRun::RUNNING])->save();

    expect(fn () => app(OnboardingService::class)->startProvisioning($provisioner, $record))->toThrow(OnboardingRefused::class, 'already running');

    $this->travel(ProvisionSchool::LOCK_SECONDS + 60)->seconds();
    app(OnboardingService::class)->startProvisioning($provisioner, $record);
    Queue::assertPushed(ProvisionSchoolJob::class, 2);
});

test('C12-2, C12-3: an invitation that failed to send is sent again on resume; account and role exist exactly once', function () {
    $messages = RecordingMessenger::install();
    $failing = new class($messages) implements SecurityMessenger
    {
        public bool $fail = true;

        public function __construct(private readonly SecurityMessenger $inner) {}

        public function send(SecurityMessage $message): void
        {
            if ($this->fail && $message->purpose === 'account_activation_invitation') {
                $this->fail = false;
                throw new RuntimeException('SMTP connection refused by mail.internal:25');
            }
            $this->inner->send($message);
        }
    };
    app()->instance(SecurityMessenger::class, $failing);
    $record = Onboarding::approved();
    $provisioner = Onboarding::staff(['tenant.provision']);

    app(OnboardingService::class)->startProvisioning($provisioner, $record);
    $run = Onboarding::run($record);
    expect($run->status)->toBe(ProvisioningRun::FAILED)
        ->and($run->steps()->where('step', 'first_admin')->value('status'))->toBe(ProvisioningStep::FAILED)
        ->and($run->last_error)->not->toContain('mail.internal')
        ->and($messages->for('account_activation_invitation'))->toHaveCount(0);

    app(OnboardingService::class)->startProvisioning($provisioner, $record);

    expect($run->refresh()->status)->toBe(ProvisioningRun::COMPLETED_WITH_PENDING)->and($record->refresh()->status)->toBe(OnboardingStatus::Provisioned)
        ->and($messages->for('account_activation_invitation'))->toHaveCount(1);
    Identities::in(Onboarding::tenant($record), function () {
        $admin = SchoolUser::query()->sole();
        expect($admin->roles()->where('key', 'school_administrator')->count())->toBe(1)
            ->and(AccountActivation::query()->whereNull('used_at')->count())->toBe(1);
    });
});

test('C12-6: provisioning refuses to run in a web request (D5-2)', function () {
    $record = Onboarding::approved();
    Queue::fake();
    $run = app(OnboardingService::class)->startProvisioning(Onboarding::staff(['tenant.provision']), $record);
    $app = app();
    $property = new ReflectionProperty($app, 'isRunningInConsole');
    $property->setValue($app, false);

    try {
        expect(fn () => app(ProvisionSchool::class)->run($run->id))->toThrow(LogicException::class, 'never in a web request');
    } finally {
        $property->setValue($app, true);
    }
});

<?php

declare(strict_types=1);

use App\Modules\FeatureManagement\Notices\FeatureNoticeChannel;
use App\Modules\LearnerIdentity\Notifications\IdentityReviewNotifier;
use App\Modules\Notifications\Adapters\EngineFeatureNoticeChannel;
use App\Modules\Notifications\Adapters\EngineIdentityReviewNotifier;
use App\Modules\Notifications\Adapters\EngineLifecycleNotifier;
use App\Modules\Notifications\Adapters\EngineOnboardingNotifier;
use App\Modules\Notifications\Security\EngineSecurityMessenger;
use App\Modules\Notifications\Security\EngineSmsGateway;
use App\Modules\Onboarding\Notifications\OnboardingNotifier;
use App\Modules\TenantLifecycle\Notifications\LifecycleNotifier;
use App\Support\Notifications\SecurityMessenger;
use App\Support\Notifications\SmsGateway;
use Tests\Fixtures\Notifications\DirectSending;

// Prompt 18 AC1 (NOT-01, §12 "every module raises notification requests to the engine"; prompt task 10): every module
// notification goes through the Notification Engine. (1) The architecture scan forbids direct mail, SMS and push
// outside the engine; (2) every notification port of the earlier prompts (Prompt 06 security messages and MFA SMS,
// Prompt 08 feature notices, Prompt 12 onboarding notices, Prompt 13 lifecycle and export notices, Prompt 16 identity
// review requests) resolves to the engine adapter; (3) the interim log and fake channels they used before are gone.
// The behaviour of each wired caller is proven in tests/Feature/Notifications/ConsoleAndCallersTest.php and the
// earlier prompts' own suites, which still pass through the engine.

test('AC1: the architecture scan finds no direct mail, SMS or push outside the Notification Engine', function () {
    expect(DirectSending::violations(base_path()))->toBe([])
        // The scan is not empty-handed by construction: it does catch a direct send.
        ->and(DirectSending::in('<?php use Illuminate\Support\Facades\Mail; Mail::raw("x", fn ($m) => $m);'))->not->toBe([]);
});

test('AC1: every notification port of the earlier prompts is served by the engine', function (string $port, string $adapter) {
    expect(app($port))->toBeInstanceOf($adapter);
})->with([
    'security messages (Prompt 06)' => [SecurityMessenger::class, EngineSecurityMessenger::class],
    'MFA SMS fallback (Prompt 06)' => [SmsGateway::class, EngineSmsGateway::class],
    'feature notices (Prompt 08)' => [FeatureNoticeChannel::class, EngineFeatureNoticeChannel::class],
    'onboarding notices (Prompt 12)' => [OnboardingNotifier::class, EngineOnboardingNotifier::class],
    'lifecycle and export notices (Prompt 13)' => [LifecycleNotifier::class, EngineLifecycleNotifier::class],
    'identity review requests (Prompt 16)' => [IdentityReviewNotifier::class, EngineIdentityReviewNotifier::class],
]);

test('AC1: the interim log and fake channels are removed', function (string $class) {
    expect(class_exists($class))->toBeFalse();
})->with([
    'App\Modules\FeatureManagement\Notices\LogFeatureNoticeChannel',
    'App\Modules\LearnerIdentity\Notifications\LogIdentityReviewNotifier',
    'App\Modules\Onboarding\Notifications\LogOnboardingNotifier',
    'App\Modules\TenantLifecycle\Notifications\LogLifecycleNotifier',
    'App\Support\Notifications\FakeSmsGateway',
    'App\Support\Notifications\DefaultSecurityMessenger',
]);

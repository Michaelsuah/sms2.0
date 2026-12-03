<?php

declare(strict_types=1);

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantStatus;
use App\Modules\TenantLifecycle\Public\LifecycleCapabilities;

// Prompt 13 task 6 (§9.10.6, §13.5, D-26, D-27): what still works while a school is suspended or gone. The consumers
// are Prompt 26 (subscription), Prompt 27 (document verification) and Prompt 28 (transfer codes).

dataset('statuses', [
    // status, subscription, verify documents, issuer inactive label, verify transfer codes, issue transfer codes
    'active' => [TenantStatus::Active, true, true, false, true, true],
    'cancellation requested' => [TenantStatus::CancellationRequested, true, true, false, true, true],
    'suspended' => [TenantStatus::Suspended, true, true, true, true, false],
    'archived' => [TenantStatus::Archived, true, true, true, true, false],
    'pending deletion' => [TenantStatus::PendingDeletion, false, true, true, false, false],
    'deleted' => [TenantStatus::Deleted, false, true, true, false, false],
]);

test('suspension keeps subscription payment, document verification and unexpired transfer codes; no new codes', function (TenantStatus $status, bool $subscription, bool $documents, bool $inactive, bool $verifyCodes, bool $issueCodes) {
    $tenant = (new Tenant)->forceFill(['status' => $status]);
    $c = new LifecycleCapabilities;

    expect($c->mayUseSubscription($tenant))->toBe($subscription)
        ->and($c->mayVerifyDocuments($tenant))->toBe($documents)
        ->and($c->issuerNoLongerActive($tenant))->toBe($inactive)
        ->and($c->mayVerifyTransferCodes($tenant))->toBe($verifyCodes)
        ->and($c->mayIssueTransferCodes($tenant))->toBe($issueCodes)
        ->and($c->mayOpenOffboardingPage($tenant))->toBe($subscription);
})->with('statuses');

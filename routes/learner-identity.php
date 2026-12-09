<?php

declare(strict_types=1);

use App\Modules\LearnerIdentity\Livewire\IdentityReviewPage;
use Illuminate\Support\Facades\Route;

/*
| Prompt 16 routes: the Learner Identity review screen (platform domain; §10.2.2 C, G; §16.1.1; LID-02, LID-04).
| learner_identity.review opens the page; proposing, approving and executing need learner_identity.manage, checked in
| the component and in IdentityChanges. Approvals re-confirm the person (identity.recent inside the action, Q-078).
| Governance and school accounts are refused by the domain middleware. Listed in tests/Authorization/matrix.php.
*/

$chain = fn (string $guard) => ['authz.domain:'.$guard, 'auth:'.$guard, 'identity.session:'.$guard, 'identity.device:'.$guard, 'identity.mfa:'.$guard];

Route::middleware(['web', ...$chain('platform')])->prefix('platform')->name('platform.')->group(function () {
    Route::livewire('/learner-identity', IdentityReviewPage::class)->middleware('authz.permission:platform,learner_identity.review')->name('learner_identity.index');
});

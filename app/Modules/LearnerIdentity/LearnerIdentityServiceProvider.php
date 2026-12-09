<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity;

use App\Modules\Authorization\Menus\DomainMenu;
use App\Modules\Authorization\Menus\MenuItem;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\LearnerIdentity\Notifications\IdentityReviewNotifier;
use App\Modules\LearnerIdentity\Notifications\LogIdentityReviewNotifier;
use App\Modules\LearnerIdentity\Service\IdentityAuthority;
use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Route;

/**
 * The central Learner Identity Service (Prompt 16; LID-01–LID-04; §9.2.1, §10.2.2; ADR 0021): registry, Learner ID
 * allocation, matching, reviews, corrections, merges and unmerges (D-60 row 3), and the platform review screen.
 * Routes: routes/learner-identity.php (platform). School screens are in the Students module.
 */
final class LearnerIdentityServiceProvider extends ModuleServiceProvider
{
    public function moduleKey(): string
    {
        return 'learner-identity';
    }

    public function register(): void
    {
        // Prompt 18 rebinds this to the Notification Engine (§12.6).
        $this->app->singleton(IdentityReviewNotifier::class, LogIdentityReviewNotifier::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(resource_path('views/learner-identity'), 'learner-identity');
        Route::group([], base_path('routes/learner-identity.php'));

        $this->app->make(DomainMenu::class)->register(new MenuItem(AuthGuard::Platform, 'Learner identity', 'platform.learner_identity.index', IdentityAuthority::REVIEW, IdentityAuthority::FEATURE, icon: 'shield-check'));
    }
}

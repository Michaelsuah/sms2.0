<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Widgets;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Geo\GeoLevel;
use App\Modules\Authorization\Geo\GeoScope;
use App\Modules\Authorization\Policies\FeatureGate;
use App\Modules\Authorization\Scope\AssignmentType;
use App\Modules\Authorization\Scope\GuardianLinks;
use App\Modules\Authorization\Scope\ScopeEvaluator;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Support\AuthGuard;
use Carbon\CarbonImmutable;

/**
 * "May this person see this widget?" (§30.2, §8.7.3, §16.2, §16.4). Permission (own domain catalog only) AND feature
 * state ('view') AND assignment/geographic scope, each failing closed. Placeholders additionally need the developer
 * flag. Presentation only: what a widget links to authorizes again on the server.
 */
final class WidgetVisibility
{
    public function __construct(
        private readonly Permissions $permissions,
        private readonly FeatureGate $features,
        private readonly GuardianLinks $guardians,
    ) {}

    public function allows(Identity $user, Widget $widget, ?CarbonImmutable $on = null): bool
    {
        if ($user->isSuspended()) {
            return false;
        }

        if ($widget->isPlaceholder() && ! self::placeholdersEnabled()) {
            return false;
        }

        if ($widget->permission !== null && ! $this->permissions->has($user, $widget->permission)) {
            return false;
        }

        if ($widget->feature !== null && ! $this->features->allows($widget->feature, 'view')) {
            return false;
        }

        return $this->scopeCovers($user, $widget->scope, $on ?? CarbonImmutable::now('UTC'));
    }

    /** Developer-only: the flag works in the local and testing environments only, whatever it is set to (SEC9-07). */
    public static function placeholdersEnabled(): bool
    {
        return app()->environment(['local', 'testing']) && (bool) config('alt.ui.dev_placeholders', false);
    }

    private function scopeCovers(Identity $user, WidgetScope $scope, CarbonImmutable $on): bool
    {
        return match ($scope) {
            WidgetScope::None => true,
            WidgetScope::ClassSubjectAssignment => $this->hasAssignment($user, [AssignmentType::ClassSubject], $on),
            WidgetScope::ClassSponsorAssignment => $this->hasAssignment($user, [AssignmentType::ClassSponsor, AssignmentType::AssistantSponsor], $on),
            WidgetScope::GeoDistrict => $this->hasGeo($user, GeoLevel::District, $on),
            WidgetScope::GeoCounty => $this->hasGeo($user, GeoLevel::County, $on),
            WidgetScope::GeoNational => $this->hasGeo($user, GeoLevel::National, $on),
            WidgetScope::OwnRecords => $user->authGuard() === AuthGuard::Student,
            WidgetScope::LinkedStudents => $user instanceof SchoolUser && $user->authGuard() === AuthGuard::Parent && $this->guardians->hasAnyLink($user),
        };
    }

    /** @param list<AssignmentType> $types */
    private function hasAssignment(Identity $user, array $types, CarbonImmutable $on): bool
    {
        if (! $user instanceof SchoolUser || $user->authGuard() !== AuthGuard::School) {
            return false;
        }
        foreach (app(ScopeEvaluator::class)->activeAssignments($user, $on) as $assignment) {
            if (in_array($assignment->type, $types, true)) {
                return true;
            }
        }

        return false;
    }

    private function hasGeo(Identity $user, GeoLevel $level, CarbonImmutable $on): bool
    {
        if (! $user instanceof CentralUser || $user->authGuard() !== AuthGuard::Governance) {
            return false;
        }

        $scope = GeoScope::for($user, $on);

        return $level === GeoLevel::National ? $scope->isNational() : $scope->refs($level) !== [];
    }
}

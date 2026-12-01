<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Widgets;

use App\Modules\Dashboard\Groups\DashboardGroup;
use App\Modules\Dashboard\Groups\GroupResolver;
use App\Modules\Identity\Contracts\Identity;
use Carbon\CarbonImmutable;

/**
 * Builds one person's dashboard (§30.2): a section per group they belong to, each with the widgets they may see.
 * A widget offered to several of their groups appears once, in the first. Sections with nothing visible are left
 * out, so nobody sees an empty heading.
 */
final class DashboardBuilder
{
    public function __construct(
        private readonly WidgetRegistry $registry,
        private readonly GroupResolver $groups,
        private readonly WidgetVisibility $visibility,
    ) {}

    /** @return list<array{group: DashboardGroup, widgets: list<Widget>}> */
    public function for(Identity $user, ?CarbonImmutable $on = null): array
    {
        $on ??= CarbonImmutable::now('UTC');
        $sections = [];
        $shown = [];

        foreach ($this->groups->groupsOf($user, $on) as $group) {
            $widgets = [];
            foreach ($this->registry->all() as $widget) {
                if (isset($shown[$widget->key]) || ! in_array($group, $widget->groups, true) || ! $this->visibility->allows($user, $widget, $on)) {
                    continue;
                }
                $widgets[] = $widget;
                $shown[$widget->key] = true;
            }

            if ($widgets !== []) {
                $sections[] = ['group' => $group, 'widgets' => $widgets];
            }
        }

        return $sections;
    }

    /** @return list<DashboardGroup> */
    public function groupsOf(Identity $user): array
    {
        return $this->groups->groupsOf($user);
    }
}

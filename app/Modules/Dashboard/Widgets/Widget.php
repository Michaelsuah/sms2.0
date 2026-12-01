<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Widgets;

use App\Modules\Dashboard\Groups\DashboardGroup;

/**
 * One dashboard widget (§30.2). Visible only when ALL hold: the viewer is in one of $groups, holds $permission (in
 * their own domain's catalog), the feature $feature permits viewing for their school (or is released, without a
 * school), and their assignment/geographic $scope covers it. $view is a Blade view or "livewire:<name>" for a
 * Livewire widget; it receives pre-authorized data only.
 *
 * $comingInPrompt marks a PLACEHOLDER for a module not built yet. Placeholders are shown only to developers
 * (config alt.ui.dev_placeholders, local environment) and are labelled "Coming in Prompt NN"; they are never shown
 * to users as working features (Prompt 09 task 4).
 */
final readonly class Widget
{
    /** @param list<DashboardGroup> $groups */
    public function __construct(
        public string $key,
        public string $title,
        public array $groups,
        public ?string $permission,
        public ?string $feature,
        public WidgetScope $scope = WidgetScope::None,
        public ?string $view = null,
        public ?int $comingInPrompt = null,
        public string $description = '',
        public string $icon = 'layout-dashboard',
        public string $size = 'md',
    ) {}

    public function isPlaceholder(): bool
    {
        return $this->comingInPrompt !== null;
    }
}

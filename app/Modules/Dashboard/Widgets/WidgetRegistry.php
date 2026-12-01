<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Widgets;

use App\View\Components\Alt\Icon;
use InvalidArgumentException;

/** Every dashboard widget. Modules register theirs in their service provider; keys are unique. */
final class WidgetRegistry
{
    /** @var array<string, Widget> */
    private array $widgets = [];

    public function register(Widget $widget): void
    {
        if (isset($this->widgets[$widget->key])) {
            throw new InvalidArgumentException("Dashboard widget [{$widget->key}] is already registered.");
        }

        $this->validate($widget);
        $this->widgets[$widget->key] = $widget;
    }

    /** An owning prompt replaces its placeholder with the working widget (same key). */
    public function replace(Widget $widget): void
    {
        if (! isset($this->widgets[$widget->key])) {
            throw new InvalidArgumentException("Dashboard widget [{$widget->key}] is not registered.");
        }

        $this->validate($widget);
        $this->widgets[$widget->key] = $widget;
    }

    private function validate(Widget $widget): void
    {
        if ($widget->comingInPrompt === null && $widget->view === null) {
            throw new InvalidArgumentException("Dashboard widget [{$widget->key}] needs a view or a 'coming in' prompt.");
        }

        if ($widget->groups === [] || ! Icon::exists($widget->icon)) {
            throw new InvalidArgumentException("Dashboard widget [{$widget->key}] needs at least one group and a known icon.");
        }
    }

    /** @return list<Widget> */
    public function all(): array
    {
        return array_values($this->widgets);
    }
}

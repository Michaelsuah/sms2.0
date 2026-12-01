<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Widgets;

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

        if ($widget->comingInPrompt === null && $widget->view === null) {
            throw new InvalidArgumentException("Dashboard widget [{$widget->key}] needs a view or a 'coming in' prompt.");
        }

        $this->widgets[$widget->key] = $widget;
    }

    /** @return list<Widget> */
    public function all(): array
    {
        return array_values($this->widgets);
    }

    public function replace(Widget $widget): void
    {
        $this->widgets[$widget->key] = $widget;
    }
}

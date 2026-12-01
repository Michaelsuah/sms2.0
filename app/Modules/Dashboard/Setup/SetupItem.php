<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Setup;

/**
 * Definition of one guided-setup step (§30.3). $route is the screen where the step is done, once that module exists
 * (null until then: the checklist then says the step opens later, never offering a link that does not work).
 * $permission is what the person needs to do the step; the link is offered only to holders.
 */
final readonly class SetupItem
{
    public function __construct(
        public string $key,
        public string $title,
        public string $description,
        public string $permission,
        public ?string $route,
        public int $builtInPrompt,
    ) {}
}

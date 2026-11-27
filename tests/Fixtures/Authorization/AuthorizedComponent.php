<?php

declare(strict_types=1);

namespace Tests\Fixtures\Authorization;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Livewire\AuthorizesComponent;
use App\Modules\Identity\Contracts\Identity;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** A Livewire component using the Prompt 07 trait: authorized in mount() and on every later request. */
final class AuthorizedComponent extends Component
{
    use AuthorizesComponent;

    public static bool $allowed = true;

    /** Actions that actually ran (survives a refused request, unlike the component state). */
    public static int $runs = 0;

    #[Locked]
    public string $recordId = '';

    public int $calls = 0;

    public function mount(string $recordId = 'r1'): void
    {
        $this->recordId = $recordId;
    }

    protected function authorizeComponent(): bool
    {
        $user = auth('platform')->user();

        return self::$allowed && $user instanceof Identity && app(Permissions::class)->has($user, 'support.access');
    }

    public function act(): void
    {
        $this->calls++;
        self::$runs++;
    }

    public function render(): string
    {
        return '<div>{{ $calls }}</div>';
    }
}

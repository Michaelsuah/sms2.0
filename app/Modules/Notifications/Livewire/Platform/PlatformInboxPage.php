<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Livewire\Platform;

use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Notifications\Models\Platform\PlatformInboxNotification;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/** An AfroLandTech user's notices (§12.1, §12.6): only their own, keyed by their account id. */
#[Layout('platform-admin::layout')]
#[Title('Notices')]
final class PlatformInboxPage extends Component
{
    use WithPagination;

    public bool $unreadOnly = false;

    public function mount(): void
    {
        $this->me();
    }

    public function hydrate(): void
    {
        $this->me();
    }

    public function markRead(string $id): void
    {
        PlatformInboxNotification::query()->whereKey($id)->where('user_id', $this->me()->id)->whereNull('read_at')->update(['read_at' => CarbonImmutable::now(), 'updated_at' => CarbonImmutable::now()]);
    }

    public function markAllRead(): void
    {
        PlatformInboxNotification::query()->where('user_id', $this->me()->id)->whereNull('read_at')->update(['read_at' => CarbonImmutable::now(), 'updated_at' => CarbonImmutable::now()]);
    }

    public function updatingUnreadOnly(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        return view('notifications::inbox', [
            'items' => PlatformInboxNotification::query()->where('user_id', $this->me()->id)->when($this->unreadOnly, fn ($q) => $q->whereNull('read_at'))->orderByDesc('created_at')->paginate(20),
        ]);
    }

    private function me(): CentralUser
    {
        $user = auth('platform')->user();
        if (! $user instanceof CentralUser || $user->authGuard() !== AuthGuard::Platform || $user->isSuspended()) {
            throw new AuthorizationException('You are not permitted to use this page.');
        }

        return $user;
    }
}

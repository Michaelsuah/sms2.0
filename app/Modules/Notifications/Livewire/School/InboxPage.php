<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Livewire\School;

use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Notifications\Models\InboxNotification;
use App\Modules\Tenancy\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * A school user's notices (§12.1 "in-app: always available"). Only the signed-in user's own notices, from the resolved
 * school's database; every query is keyed by the user's id, so another user's id in a request matches nothing.
 */
#[Layout('platform-admin::layout')]
#[Title('Notices')]
final class InboxPage extends Component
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
        InboxNotification::query()->whereKey($id)->where('user_id', $this->me()->id)->whereNull('read_at')->update(['read_at' => CarbonImmutable::now(), 'updated_at' => CarbonImmutable::now()]);
    }

    public function markAllRead(): void
    {
        InboxNotification::query()->where('user_id', $this->me()->id)->whereNull('read_at')->update(['read_at' => CarbonImmutable::now(), 'updated_at' => CarbonImmutable::now()]);
    }

    public function updatingUnreadOnly(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        return view('notifications::inbox', [
            'items' => InboxNotification::query()->where('user_id', $this->me()->id)->when($this->unreadOnly, fn ($q) => $q->whereNull('read_at'))->orderByDesc('created_at')->paginate(20),
        ]);
    }

    private function me(): SchoolUser
    {
        $user = auth('school')->user();
        if (! $user instanceof SchoolUser || $user->isSuspended() || $user->schoolTenantId() === null || $user->schoolTenantId() !== app(TenantContext::class)->tenantId()) {
            throw new AuthorizationException('You are not permitted to use this page.');
        }

        return $user;
    }
}

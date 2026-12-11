<div>
    <x-alt.page-header title="Notices" description="Messages for you from the system." />
    <div class="mb-3 flex flex-wrap items-end justify-between gap-2">
        <x-alt.field.checkbox name="unreadOnly" label="Show only unread" wire:model.live="unreadOnly" />
        <x-alt.button variant="secondary" size="sm" wire:click="markAllRead">Mark all as read</x-alt.button>
    </div>
    @if ($items->isEmpty())
        <x-alt.empty-state title="No notices" description="When something needs your attention, it appears here." icon="inbox" />
    @else
        <ul class="flex flex-col gap-2 text-sm" data-inbox>
            @foreach ($items as $n)
                <li class="rounded-control border {{ $n->read_at ? 'border-line' : 'border-brand-700' }} bg-surface p-3" data-notice-item="{{ $n->type_key }}" data-read="{{ $n->read_at ? '1' : '0' }}">
                    <div class="flex flex-wrap justify-between gap-2">
                        <span class="font-semibold">@unless ($n->read_at)<span class="sr-only">Unread: </span>@endunless{{ $n->title }}</span>
                        <span class="font-mono text-xs text-ink-muted">{{ $n->created_at->setTimezone('Africa/Monrovia')->format('Y-m-d H:i') }}</span>
                    </div>
                    <p class="mt-1 whitespace-pre-line">{{ $n->body }}</p>
                    @unless ($n->read_at)<x-alt.button variant="secondary" size="sm" class="mt-2" wire:click="markRead('{{ $n->id }}')">Mark as read</x-alt.button>@endunless
                </li>
            @endforeach
        </ul>
        <div class="mt-2">{{ $items->links() }}</div>
    @endif
</div>

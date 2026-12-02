<div>
    <x-alt.page-header title="Profile change requests" description="Changes schools have asked for (§8.5). Open the school to apply or decline each one." />
    @if ($requests->isEmpty())
        <x-alt.empty-state title="No open change requests" description="Schools ask for changes from their profile page." icon="inbox" />
    @else
        <ul class="flex flex-col gap-2" data-open-change-requests>
            @foreach ($requests as $r)
                @php($s = $schools->get($r->profile->school_id))
                <li class="flex flex-col gap-1 rounded-control border border-line bg-surface p-3 sm:flex-row sm:items-center sm:justify-between">
                    <span><span class="font-semibold">{{ $r->fieldLabel() }}</span> · {{ $s?->label() }} <span class="block text-sm text-ink-muted">{{ $r->reference }} · {{ $r->requested_at->format('j M Y H:i') }}</span></span>
                    @if ($s)<x-alt.button size="sm" variant="secondary" :href="route('platform.console.school', ['code' => $s->code])">Open the school</x-alt.button>@endif
                </li>
            @endforeach
        </ul>
    @endif
</div>

<div>
    <x-alt.page-header title="My support sessions" description="Read-only, time-limited access to one school with a written reason. Start one from the school's page in the platform console." />
    @if ($sessions->isEmpty())
        <x-alt.empty-state title="No support sessions" description="Open a school in the platform console to start one." icon="shield-check" />
    @else
        <ul class="flex flex-col gap-2" data-my-support-sessions>
            @foreach ($sessions as $s)
                <li class="rounded-control border border-line bg-surface p-3">
                    <span class="font-semibold">{{ $s->tenant->school_code }}</span> · {{ $s->started_at->format('j M Y H:i') }} to {{ ($s->ended_at ?? $s->expires_at)->format('H:i') }} UTC
                    · <x-alt.badge :status="$s->isOpen() ? 'warning' : 'neutral'">{{ $s->isOpen() ? 'Open' : ($s->end_reason === 'expired' ? 'Expired' : 'Ended') }}</x-alt.badge>
                    @if ($s->isOpen())<a class="alt-link ml-2" href="{{ route('platform.support.view', ['session' => $s->id]) }}">Open</a>@endif
                    <span class="block text-sm text-ink-muted">Reason: {{ $s->reason }}</span>
                </li>
            @endforeach
        </ul>
    @endif
</div>

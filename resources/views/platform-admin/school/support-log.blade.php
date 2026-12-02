<div>
    <x-alt.page-header title="AfroLandTech support access" description="Every time AfroLandTech staff opened your school's data for support: when, who, why, and when it ended. Support access is read-only." />
    @if ($events->isEmpty())
        <x-alt.empty-state title="No support access" description="AfroLandTech has not opened your school's data." icon="shield-check" />
    @else
        <ul class="flex flex-col gap-2 text-sm" data-school-support-log>
            @foreach ($events as $e)
                <li class="rounded-control border border-line bg-surface p-3">
                    <span class="font-mono">{{ $e->occurred_at->format('Y-m-d H:i') }} UTC</span> ·
                    {{ match ($e->action) { 'support.access_started' => 'Access started', 'support.access_ended' => 'Access ended', 'support.access_expired' => 'Access expired', default => $e->action } }}
                    · {{ $e->actor_display ?? 'AfroLandTech staff' }}
                    @if ($e->reason)<span class="block text-ink-muted">Reason: {{ $e->reason }}</span>@endif
                </li>
            @endforeach
        </ul>
    @endif
</div>

<div>
    <x-alt.page-header title="Registry history" description="Every change to counties, districts, schools and governance assignments, from the platform audit log." />
    @include('registry::partials.messages')
    <div class="mb-4 grid gap-3 sm:grid-cols-2">
        <x-alt.field.input name="code" label="Code (county, district or school)" wire:model.live.debounce.400ms="code" />
        <x-alt.field.select name="kind" label="Record" wire:model.live="kind" :options="$showAssignments ? ['county' => 'Counties', 'district' => 'Districts', 'school' => 'Schools', 'assignment' => 'Governance assignments'] : ['county' => 'Counties', 'district' => 'Districts', 'school' => 'Schools']" placeholder="All records" />
    </div>
    @if ($events->isEmpty())
        <x-alt.empty-state title="No changes recorded" icon="history" />
    @else
        <div class="overflow-x-auto rounded-card border border-line bg-surface">
            <table class="w-full border-collapse text-sm">
                <caption class="sr-only">Registry history</caption>
                <thead><tr class="border-b-2 border-line-strong bg-neutral-bg text-left"><th scope="col" class="p-3">When (UTC)</th><th scope="col" class="p-3">What</th><th scope="col" class="p-3">Who</th><th scope="col" class="p-3">Before</th><th scope="col" class="p-3">After</th><th scope="col" class="p-3">Reason</th></tr></thead>
                <tbody>
                @foreach ($events as $e)
                    <tr class="border-b border-line align-top" wire:key="e-{{ $e->id }}">
                        <td class="p-3 whitespace-nowrap">{{ $e->occurred_at->format('Y-m-d H:i') }}</td>
                        <td class="p-3">{{ str_replace(['registry.', 'governance.', '_'], ['', '', ' '], $e->action) }}</td>
                        <td class="p-3">{{ $e->actor_display ?? $e->actor_type }}</td>
                        <td class="p-3 font-mono text-xs">{{ $e->before ? json_encode($e->before, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '—' }}</td>
                        <td class="p-3 font-mono text-xs">{{ $e->after ? json_encode($e->after, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '—' }}</td>
                        <td class="p-3">{{ $e->reason ?? '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

<div>
    <x-alt.page-header title="Platform audit" description="Administrative actions across schools (§8.2). Values before and after a change are kept for investigations and not shown here." />
    <div class="mb-4 grid gap-3 sm:grid-cols-2">
        <x-alt.field.input name="action" label="Action starts with" wire:model.live.debounce.400ms="action" help="For example onboarding. or support." />
        <x-alt.field.input name="school" label="School key" wire:model.live.debounce.400ms="school" />
    </div>
    @if ($events->isEmpty())
        <x-alt.empty-state title="Nothing found" description="Change the filters." icon="history" />
    @else
        <div class="overflow-x-auto rounded-card border border-line bg-surface">
            <table class="w-full border-collapse text-sm" data-platform-audit>
                <caption class="sr-only">Platform audit entries</caption>
                <thead><tr class="border-b-2 border-line-strong text-left"><th scope="col" class="p-2">When (UTC)</th><th scope="col" class="p-2">Action</th><th scope="col" class="p-2">By</th><th scope="col" class="p-2">School</th><th scope="col" class="p-2">Reason</th></tr></thead>
                <tbody>
                @foreach ($events as $e)
                    <tr class="border-b border-line"><td class="p-2 font-mono">{{ $e->occurred_at->format('Y-m-d H:i:s') }}</td><td class="p-2">{{ $e->action }}</td>
                        <td class="p-2">{{ $e->actor_display ?? $e->actor_type }}</td><td class="p-2 font-mono">{{ $e->tenant_key ?? '—' }}</td><td class="p-2">{{ $e->reason }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $events->links() }}</div>
    @endif
</div>

<div class="overflow-x-auto rounded-card border border-line bg-surface shadow-card">
<table class="w-full border-collapse bg-surface text-sm" data-testid="history">
    <caption class="sr-only">Activation history</caption>
    <thead><tr class="border-b-2 border-line-strong bg-neutral-bg text-left">
        <th scope="col" class="p-2">When (UTC)</th><th scope="col" class="p-2">School</th><th scope="col" class="p-2">Feature</th><th scope="col" class="p-2">Event</th><th scope="col" class="p-2">From → to</th><th scope="col" class="p-2">By</th><th scope="col" class="p-2">Reason / impact</th>
    </tr></thead>
    <tbody>
    @forelse ($history as $h)
        <tr class="border-b border-line align-top">
            <td class="p-2">{{ $h->occurred_at->format('Y-m-d H:i') }}</td>
            <td class="p-2">{{ $tenantKeys[$h->tenant_id] ?? '—' }}</td>
            <td class="p-2"><code>{{ $h->feature_key }}</code></td>
            <td class="p-2">{{ str_replace('_', ' ', $h->event) }}</td>
            <td class="p-2">{{ $h->from_state?->label() ?? '—' }} → {{ $h->to_state?->label() ?? '—' }}</td>
            <td class="p-2">{{ $h->actor_display }}</td>
            <td class="p-2">{{ $h->notice_summary ?? $h->reason }}
                @if ($h->impact) <span class="block text-sm">Pending items: {{ $h->impact['pending_items'] ?? 0 }}; users affected: {{ $h->impact['affected_users'] ?? '—' }}</span> @endif
                @if ($h->resolutions) <span class="block text-sm">@foreach ($h->resolutions as $ref => $res) {{ $ref }}: {{ $res['action'] ?? '' }}@if (! $loop->last); @endif @endforeach</span> @endif
            </td>
        </tr>
    @empty
        <tr><td class="p-2" colspan="7">No changes yet.</td></tr>
    @endforelse
    </tbody>
</table>
</div>

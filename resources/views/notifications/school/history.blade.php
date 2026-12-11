<div>
    <x-alt.page-header title="SMS history" description="Every SMS your school sent, who received it, what it cost and whether it was delivered." />
    <div class="mb-4 grid gap-3 sm:grid-cols-4">
        <x-alt.field.date name="from" label="From" wire:model.live="from" />
        <x-alt.field.date name="to" label="To" wire:model.live="to" />
        <x-alt.field.select name="module" label="Sent by" wire:model.live="module" :options="$modules" placeholder="Every part of the system" />
        <x-alt.field.select name="status" label="Status" wire:model.live="status" :options="['scheduled' => 'Scheduled', 'queued' => 'Being sent', 'completed' => 'Finished', 'cancelled' => 'Cancelled']" placeholder="Any status" />
    </div>

    <x-alt.card title="Summary for these dates" class="mb-4">
        @if ($report->isEmpty())
            <p class="text-sm text-ink-muted">No SMS in these dates.</p>
        @else
            <table class="w-full text-left text-sm" data-report>
                <thead><tr><th class="py-1">Sent by</th><th>Messages</th><th>Recipients</th><th>Credits charged</th><th>Delivered</th><th>Failed</th></tr></thead>
                <tbody>
                    @foreach ($report as $r)
                        <tr class="border-t border-line" data-module="{{ $r->module }}">
                            <td class="py-1">{{ str_replace('_', ' ', $r->module) }}</td><td>{{ $r->messages }}</td><td>{{ $r->recipients }}</td><td data-credits>{{ (int) $r->credits }}</td>
                            <td>{{ (int) $r->delivered }} @if ((int) $r->accepted > 0)({{ intdiv(100 * (int) $r->delivered, (int) $r->accepted) }}% of accepted)@endif</td>
                            <td>{{ (int) $r->failed }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <details class="mt-2 text-sm"><summary class="cursor-pointer text-ink-muted">By day</summary>
                <ul class="mt-1">@foreach ($daily as $d)<li><span class="font-mono">{{ $d->day }}</span>: {{ $d->messages }} message(s), {{ (int) $d->credits }} credits</li>@endforeach</ul>
            </details>
            <p class="mt-2 text-xs text-ink-muted">Messages the network accepted but did not deliver are charged. Messages that could not be sent are never charged.</p>
        @endif
    </x-alt.card>

    @if ($messages->isEmpty())
        <x-alt.empty-state title="Nothing found" description="No messages match these filters." icon="history" />
    @else
        <ul class="flex flex-col gap-2 text-sm" data-history>
            @foreach ($messages as $m)
                <li class="rounded-control border border-line bg-surface p-3" data-message="{{ $m->id }}">
                    <div class="flex flex-wrap justify-between gap-2">
                        <span><span class="font-mono">{{ $m->created_at->setTimezone('Africa/Monrovia')->format('Y-m-d H:i') }}</span> ·
                            {{ $m->sender_id ? ($senders[$m->sender_id] ?? 'Former user') : 'Automatic ('.str_replace('_', ' ', $m->source_module).')' }} ·
                            {{ $m->recipient_count }} recipient(s) · {{ $m->cost_credits }} credits reserved</span>
                        <span>@if ($m->emergency)<x-alt.badge status="danger">Emergency</x-alt.badge>@endif <x-alt.badge>{{ ucfirst($m->status) }}</x-alt.badge></span>
                    </div>
                    <p class="mt-1 text-ink-muted">{{ $m->body }}</p>
                    <x-alt.button variant="secondary" size="sm" class="mt-2" wire:click="$set('opened', '{{ $opened === $m->id ? '' : $m->id }}')">{{ $opened === $m->id ? 'Hide recipients' : 'Recipients' }}</x-alt.button>
                    @if ($opened === $m->id)
                        <table class="mt-2 w-full text-left text-xs">
                            <thead><tr><th class="py-1">Recipient</th><th>Number</th><th>Parts</th><th>Status</th><th>Detail</th></tr></thead>
                            <tbody>
                                @foreach ($recipients as $r)
                                    <tr class="border-t border-line" data-recipient-status="{{ $r->status }}">
                                        <td class="py-1">{{ $r->recipient_label ?? '—' }}</td><td class="font-mono">{{ $r->address_hint ?? '—' }}</td><td>{{ $r->segments }}</td>
                                        <td>{{ ucfirst($r->status) }}</td>
                                        <td>@if ($r->status === 'failed'){{ $r->failure_class === 'post_acceptance' ? 'Not delivered by the network (charged)' : 'Not sent (not charged)' }}: {{ str_replace('_', ' ', (string) $r->failure_reason) }}@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </li>
            @endforeach
        </ul>
        <div class="mt-2">{{ $messages->links() }}</div>
    @endif
</div>

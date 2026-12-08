<div>
    <x-alt.page-header title="Audit log" description="Who did what in your school's system, and when, including every time AfroLandTech staff opened your data for support." />
    <div class="mb-4 grid gap-3 sm:grid-cols-4">
        <x-alt.field.select name="area" label="Area" wire:model.live="area" :options="$areas" placeholder="Everything" />
        <x-alt.field.date name="from" label="From" wire:model.live="from" />
        <x-alt.field.date name="to" label="To" wire:model.live="to" />
        <x-alt.field.input name="actor" label="Person" wire:model.live.debounce.400ms="actor" />
    </div>
    @if ($events->isEmpty())
        <x-alt.empty-state title="Nothing found" description="No entries match these filters." icon="search" />
    @else
        <ul class="flex flex-col gap-2 text-sm" data-audit>
            @foreach ($events as $e)
                <li class="rounded-control border border-line bg-surface p-3" data-action="{{ $e->action }}">
                    <span class="font-mono">{{ $e->occurred_at->format('Y-m-d H:i') }} UTC</span> ·
                    <span class="font-semibold">{{ str_replace(['.', '_'], [' — ', ' '], $e->action) }}</span> ·
                    {{ $e->actor_display ?? ($e->actor_type === 'system' ? 'System' : 'Unknown') }}
                    @if ($e->reason)<span class="block text-ink-muted">Reason: {{ $e->reason }}</span>@endif
                    @if ($e->before || $e->after)
                        <details class="mt-1"><summary class="cursor-pointer text-ink-muted">Details</summary>
                            <dl class="mt-1 grid gap-1 sm:grid-cols-[6rem_1fr]">
                                @foreach (['Before' => $e->before, 'After' => $e->after] as $heading => $values)
                                    @if ($values)
                                        <dt class="font-semibold">{{ $heading }}</dt>
                                        <dd><ul class="text-xs">@foreach (\Illuminate\Support\Arr::dot($values) as $k => $v)<li class="break-all"><span class="text-ink-muted">{{ str_replace('_', ' ', (string) $k) }}:</span> {{ is_bool($v) ? ($v ? 'yes' : 'no') : (is_scalar($v) ? $v : ($v === null ? '—' : '(empty)')) }}</li>@endforeach</ul></dd>
                                    @endif
                                @endforeach
                            </dl>
                        </details>
                    @endif
                </li>
            @endforeach
        </ul>
        <div class="mt-2">{{ $events->links() }}</div>
    @endif
</div>

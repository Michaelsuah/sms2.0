<div class="space-y-4">
    <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach ($stats as $stat)
            <div class="rounded-control border border-line p-3">
                <dt class="text-sm text-ink-muted">{{ $stat['label'] }}</dt>
                <dd class="text-2xl font-bold tabular-nums text-ink">{{ $stat['value'] }}</dd>
            </div>
        @endforeach
    </dl>
    <x-alt.button :href="$catalogUrl" variant="secondary" icon-right="arrow-right">Open the feature catalog</x-alt.button>
</div>

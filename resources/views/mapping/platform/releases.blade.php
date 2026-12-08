<div class="flex flex-col gap-6">
    <x-alt.page-header title="Map releases"
        description="Base-map data is prepared off-server and installed as versioned, checksummed releases (D-62). Changes follow the maps runbook."
        :breadcrumbs="[['School Network Map', route('platform.map.index')], ['Map releases', null]]" />
    @unless ($ev12Closed)
        <x-alt.alert type="info" title="Public map disabled">The map dataset and asset licences are not yet confirmed (EV-12). The map is internal only.</x-alt.alert>
    @endunless
    <div class="overflow-x-auto rounded-card border border-line">
        <table class="w-full text-left text-sm">
            <thead class="bg-neutral-bg"><tr><th scope="col" class="px-3 py-2">Version</th><th scope="col" class="px-3 py-2">Status</th><th scope="col" class="px-3 py-2">Source</th>
                <th scope="col" class="px-3 py-2">Size</th><th scope="col" class="px-3 py-2">Manifest SHA-256</th><th scope="col" class="px-3 py-2">Attribution</th></tr></thead>
            <tbody>
                @forelse ($releases as $r)
                    <tr class="border-t border-line" wire:key="r-{{ $r->id }}">
                        <td class="px-3 py-2">{{ $r->version }} <span class="block text-ink-muted">{{ $r->environment }}</span></td>
                        <td class="px-3 py-2"><x-alt.badge :status="$r->status === 'active' ? 'success' : 'neutral'">{{ ucfirst($r->status) }}</x-alt.badge>
                            @if ($r->previous_version) <span class="block text-ink-muted">rollback: {{ $r->previous_version }}</span> @endif</td>
                        <td class="px-3 py-2">{{ $r->source }} <span class="block text-ink-muted">{{ $r->source_date->format('j M Y') }} · {{ $r->tool }}</span></td>
                        <td class="px-3 py-2">{{ number_format($r->size_bytes / 1048576, 1) }} MB</td>
                        <td class="px-3 py-2 font-mono text-xs break-all">{{ $r->sha256 }}</td>
                        <td class="px-3 py-2">{{ $r->attribution }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-3 py-4 text-ink-muted">No map release is registered.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

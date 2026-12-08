{{-- School Network Map (§8.8.1, §8.8.4). MapLibre loads only here. If the tile service fails, "Map unavailable" and
     the list below remain (§8.8.4, §33.6). Points come from the authorized endpoint for the visible area and filters. --}}
@props(['geoUrl', 'styleUrl', 'query' => '', 'unverified' => false])
<section aria-labelledby="map-heading" class="flex flex-col gap-2" wire:ignore
         x-data="altSchoolMap({ geoUrl: @js($geoUrl), styleUrl: @js($styleUrl), query: @js($query) })"
         x-on:alt-map-filters.window="filtersChanged($event.detail)" data-school-map>
    <h2 id="map-heading" class="text-lg font-semibold">Map</h2>
    <div class="relative h-[60vh] min-h-72 overflow-hidden rounded-card border border-line bg-neutral-bg">
        <div x-ref="canvas" class="absolute inset-0" role="region" aria-label="Map of schools. Use the list below for the same schools as text."></div>
        <div x-show="state === 'loading'" class="absolute inset-0 flex items-center justify-center text-ink-muted" role="status">
            <x-alt.icon name="loader-circle" class="animate-spin" /> <span class="ml-2">Loading the map…</span>
        </div>
        <div x-show="state === 'unavailable'" x-cloak class="absolute inset-0 flex items-center justify-center p-4" data-map-unavailable>
            <x-alt.alert type="warning" title="Map unavailable">
                The map cannot be shown right now. Use the list below; locations can still be typed as coordinates.
            </x-alt.alert>
        </div>
        <div x-show="selected" x-cloak x-ref="detail" tabindex="-1" role="dialog" aria-label="School details" data-map-detail
             class="absolute bottom-2 left-2 right-2 max-w-sm rounded-card border border-line bg-surface p-3 shadow-lg sm:right-auto">
            <template x-if="selected">
                <div class="flex flex-col gap-1 text-sm">
                    <div class="flex items-start justify-between gap-2">
                        <p class="text-base font-semibold" x-text="selected.name"></p>
                        <button type="button" class="min-h-touch min-w-touch" x-on:click="selected = null" aria-label="Close details"><x-alt.icon name="x" /></button>
                    </div>
                    <p><span class="text-ink-muted">Code:</span> <span x-text="selected.id"></span></p>
                    <p><span class="text-ink-muted">County / district:</span> <span x-text="[selected.county, selected.district].filter(Boolean).join(' / ')"></span></p>
                    <p x-show="selected.category"><span class="text-ink-muted">Category:</span> <span x-text="selected.category"></span></p>
                    <p x-show="(selected.levels || []).length"><span class="text-ink-muted">Levels:</span> <span x-text="(selected.levels || []).join(', ')"></span></p>
                    <p x-show="selected.verification"><span class="text-ink-muted">Location:</span> <span x-text="statusLabel(selected.verification)"></span>
                        <span x-show="selected.correction_pending === true || selected.correction_pending === 'true'">(a correction is waiting)</span></p>
                    <p x-show="selected.tenant_status"><span class="text-ink-muted">School status:</span> <span x-text="selected.tenant_status"></span></p>
                    <a x-show="selected.url" x-bind:href="selected.url" class="alt-link mt-1">Open the school's profile</a>
                </div>
            </template>
        </div>
    </div>
    <p x-show="meta && meta.capped" x-cloak class="text-sm" role="status">
        Showing <span x-text="meta?.returned"></span> of <span x-text="meta?.total"></span> schools here. Zoom in or use the filters to see the rest, or use the list.
    </p>
    <p x-show="failed" x-cloak class="text-sm text-danger-fg" role="status">The schools could not be loaded for the map. The list below still works.</p>
    <ul class="flex flex-wrap gap-4 text-sm" aria-label="Map key">
        <li class="flex items-center gap-2"><span class="inline-block h-3 w-3 rounded-full border border-white bg-[#166534]"></span> Verified location</li>
        @if ($unverified) {{-- governance maps show verified locations only (Table 13) --}}
            <li class="flex items-center gap-2"><span class="inline-block h-3 w-3 rounded-full border-2 border-white bg-[#b45309] ring-1 ring-[#b45309]"></span> Not verified yet (thick ring)</li>
        @endif
        <li class="flex items-center gap-2"><span class="inline-block h-4 w-4 rounded-full bg-[#1e3a5f]"></span> Group of schools: select to zoom in</li>
    </ul>
</section>

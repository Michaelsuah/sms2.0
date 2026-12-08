{{-- Location capture (§8.8.2): device location, a pin on the map, or typed coordinates. The values live in the Livewire
     form (latitude, longitude, method, accuracy) and the server validates them. Works without the map. --}}
@props(['styleUrl', 'latField' => 'latitude', 'lonField' => 'longitude', 'methodField' => 'method', 'accuracyField' => 'accuracy'])
<fieldset class="flex flex-col gap-3 rounded-card border border-line p-3" data-location-picker
          x-data="altLocationPicker({ latitude: $wire.entangle(@js($latField)), longitude: $wire.entangle(@js($lonField)),
                   method: $wire.entangle(@js($methodField)), accuracy: $wire.entangle(@js($accuracyField)), styleUrl: @js($styleUrl) })">
    <legend class="px-1 font-semibold">School location</legend>
    <p class="text-sm text-ink-muted">Use the device's location while you are at the school, place a pin on the map, or type the
        coordinates. Device location can be unavailable or inaccurate (indoors, or a weak signal); you can always correct it.
        A location stays "not verified" until a different AfroLandTech person checks it.</p>
    <div class="flex flex-wrap gap-2">
        <x-alt.button variant="secondary" icon="locate-fixed" x-on:click="useDevice()" x-bind:disabled="busy">
            <span x-text="busy ? 'Finding the location…' : 'Use this device\'s location'"></span>
        </x-alt.button>
        <x-alt.button variant="secondary" icon="map-pin" x-on:click="openMap()">Place a pin on the map</x-alt.button>
    </div>
    <p x-show="message" x-cloak x-text="message" class="text-sm" role="status"></p>
    <div x-show="mapState !== 'closed'" x-cloak wire:ignore class="relative h-72 overflow-hidden rounded-card border border-line bg-neutral-bg">
        <div x-ref="canvas" class="absolute inset-0" role="region" aria-label="Map: select or drag the pin to the school"></div>
        <p x-show="mapState === 'loading'" class="absolute inset-0 flex items-center justify-center text-ink-muted">Loading the map…</p>
        <div x-show="mapState === 'unavailable'" class="absolute inset-0 flex items-center justify-center p-3" data-map-unavailable>
            <x-alt.alert type="warning" title="Map unavailable">The map cannot be shown right now. Type the coordinates below.</x-alt.alert>
        </div>
    </div>
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <x-alt.field.input :name="$latField" label="Latitude" inputmode="decimal" help="Decimal degrees, north is positive, for example 6.300774"
                           x-model="latitude" x-on:input="typed()" />
        <x-alt.field.input :name="$lonField" label="Longitude" inputmode="decimal" help="Decimal degrees, west is negative, for example -10.797160"
                           x-model="longitude" x-on:input="typed()" />
    </div>
    <p class="text-sm text-ink-muted">How it was taken:
        <span x-text="{ device: 'device location', pin: 'pin on the map', manual: 'typed' }[method] || 'typed'"></span><span x-show="accuracy"> · accuracy about <span x-text="Math.round(accuracy)"></span> m</span>.
        @unless (app(\App\Modules\Mapping\Geo\BoundaryData::class)->authoritative()) No boundary check is made: AfroLandTech does not yet hold authoritative boundary data. @endunless</p>
</fieldset>

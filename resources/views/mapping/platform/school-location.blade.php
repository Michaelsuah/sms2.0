<div class="flex flex-col gap-6">
    <x-alt.page-header :title="'Location of '.$profile->school->name" :description="'School code '.$profile->school->code.'. Coordinates are kept only in the AfroLandTech central database (§8.5).'"
        :breadcrumbs="[['School Network Map', route('platform.map.index')], [$profile->school->name, null]]" />
    @include('platform-admin::partials.messages')
    <x-alt.card>
        <h2 class="mb-2 text-lg font-semibold">Location in force</h2>
        @if ($profile->latitude === null)
            <x-alt.badge status="neutral">No location yet</x-alt.badge>
        @else
            <p data-location-in-force>{{ $profile->latitude }}, {{ $profile->longitude }}
                @if ($profile->location_status === 'verified') <x-alt.badge status="success">Verified</x-alt.badge>
                @else <x-alt.badge status="warning">Not verified yet</x-alt.badge> @endif</p>
        @endif
        @if ($pending)
            <p class="mt-2">Waiting for verification: {{ $pending->latitude }}, {{ $pending->longitude }} ({{ $pending->method->label() }}).
                @if ($canVerify) <a class="alt-link" href="{{ route('platform.map.verifications') }}">Open the verification list</a> @endif</p>
        @endif
    </x-alt.card>

    @if ($canCapture)
        <x-alt.card>
            <h2 class="mb-2 text-lg font-semibold">Capture or update the location</h2>
            <form wire:submit="capture" class="flex flex-col gap-3">
                @include('mapping::partials.picker', ['styleUrl' => $styleUrl])
                <x-alt.field.textarea name="note" label="Note for the verifier (optional)" wire:model="note" rows="2" />
                @if ($checkWarnings !== [])
                    @foreach ($checkWarnings as $w)<x-alt.alert type="warning">{{ $w }}</x-alt.alert>@endforeach
                    <x-alt.field.checkbox name="confirm_warnings" label="I checked the warning and the location is right" wire:model="confirm_warnings" />
                @endif
                <div><x-alt.button type="submit" icon="map-pin">Save for verification</x-alt.button></div>
            </form>
        </x-alt.card>
    @endif

    <x-alt.card>
        <h2 class="mb-2 text-lg font-semibold">History</h2>
        <ol class="flex flex-col gap-2 text-sm" data-location-history>
            @forelse ($history as $h)
                <li wire:key="h-{{ $h->id }}"><span class="font-semibold">{{ ucfirst(str_replace('_', ' ', $h->event)) }}</span>
                    · {{ $h->occurred_at->setTimezone('Africa/Monrovia')->format('j M Y H:i') }}
                    · {{ $h->from_latitude !== null ? $h->from_latitude.', '.$h->from_longitude : 'none' }} → {{ $h->to_latitude !== null ? $h->to_latitude.', '.$h->to_longitude : 'none' }}
                    · by {{ match ($h->actor_domain) { 'school' => 'the school', 'system' => 'the system', default => 'AfroLandTech' } }}
                    @if ($h->reason) · “{{ $h->reason }}” @endif</li>
            @empty
                <li class="text-ink-muted">No location changes yet.</li>
            @endforelse
        </ol>
    </x-alt.card>
</div>

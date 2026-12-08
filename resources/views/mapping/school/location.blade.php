<div class="flex flex-col gap-6">
    <x-alt.page-header title="School location"
        description="AfroLandTech keeps your school's location. You can ask for a correction; AfroLandTech checks it before it changes (§8.8.2)." />
    @if ($notice) <x-alt.alert type="success">{{ $notice }}</x-alt.alert> @endif
    @error('form')<x-alt.alert type="danger" data-form-error>{{ $message }}</x-alt.alert>@enderror
    <x-alt.card>
        <h2 class="mb-2 text-lg font-semibold">Current location</h2>
        @if ($profile === null || $profile->latitude === null)
            <x-alt.badge status="neutral">No location recorded yet</x-alt.badge>
        @else
            <p data-location-in-force>{{ $profile->latitude }}, {{ $profile->longitude }}
                @if ($profile->location_status === 'verified') <x-alt.badge status="success">Verified</x-alt.badge>
                @else <x-alt.badge status="warning">Not verified yet</x-alt.badge> @endif</p>
        @endif
    </x-alt.card>
    @if ($profile !== null)
        <x-alt.card>
            <h2 class="mb-2 text-lg font-semibold">Propose a correction</h2>
            <form wire:submit="submit" class="flex flex-col gap-3">
                @include('mapping::partials.picker', ['styleUrl' => $styleUrl])
                <x-alt.field.textarea name="reason" label="Why should the location change?" wire:model="reason" rows="2" required />
                <x-alt.field.file name="photo" label="Photo of the school (optional)" wire:model="photo" :accept="['jpg', 'jpeg', 'png', 'webp']" :max-kb="2048" />
                @if ($checkWarnings !== [])
                    @foreach ($checkWarnings as $w)<x-alt.alert type="warning">{{ $w }}</x-alt.alert>@endforeach
                    <x-alt.field.checkbox name="confirm_warnings" label="I checked the warning and the location is right" wire:model="confirm_warnings" />
                @endif
                <div><x-alt.button type="submit" icon="map-pin">Send the correction</x-alt.button></div>
            </form>
        </x-alt.card>
    @endif
    <x-alt.card>
        <h2 class="mb-2 text-lg font-semibold">Your correction requests</h2>
        <ul class="flex flex-col gap-2 text-sm" data-corrections>
            @forelse ($corrections as $c)
                <li wire:key="c-{{ $c->id }}">{{ $c->latitude }}, {{ $c->longitude }} · {{ $c->status->label() }} · {{ $c->submitted_at->setTimezone('Africa/Monrovia')->format('j M Y') }}
                    @if ($c->decision_reason && $c->status->value === 'rejected') · AfroLandTech's reason: “{{ $c->decision_reason }}” @endif
                    @if ($c->status->value === 'pending' && $c->captured_by === $userId)
                        <x-alt.button variant="ghost" size="sm" wire:click="withdraw('{{ $c->id }}')">Withdraw</x-alt.button>
                    @endif</li>
            @empty
                <li class="text-ink-muted">No correction requests.</li>
            @endforelse
        </ul>
    </x-alt.card>
</div>

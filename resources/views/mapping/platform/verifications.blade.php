<div class="flex flex-col gap-6">
    <x-alt.page-header title="Location verification"
        description="A location becomes the school's location only when a different person verifies it. Rejecting needs a reason; the previous verified location then stays in force (§8.8.2)."
        :breadcrumbs="[['School Network Map', route('platform.map.index')], ['Location verification', null]]" />
    @include('platform-admin::partials.messages')
    @forelse ($pending as $l)
        @php
            $profile = $l->profile;
            $distance = \App\Modules\Mapping\Livewire\VerificationsPage::distance($profile->location_status === 'verified' ? $profile->latitude : null, $profile->longitude, $l->latitude, $l->longitude);
        @endphp
        <x-alt.card wire:key="loc-{{ $l->id }}" data-verification="{{ $profile->school->code }}">
            <div class="flex flex-col gap-2 text-sm">
                <p class="text-base font-semibold">
                    <a class="alt-link" href="{{ route('platform.console.school.location', ['code' => $profile->school->code]) }}">{{ $profile->school->name }}</a>
                    <span class="font-normal text-ink-muted">{{ $profile->school->code }}</span>
                </p>
                <p><span class="text-ink-muted">Proposed:</span> {{ $l->latitude }}, {{ $l->longitude }} · {{ $l->method->label() }}
                    @if ($l->accuracy_m !== null) (accuracy about {{ (int) round((float) $l->accuracy_m) }} m) @endif
                    @if ($l->offline) · captured offline {{ $l->captured_at->setTimezone('Africa/Monrovia')->format('j M Y H:i') }} @endif</p>
                <p><span class="text-ink-muted">Location in force:</span>
                    @if ($profile->location_status === 'verified') {{ $profile->latitude }}, {{ $profile->longitude }} (verified)@if ($distance !== null) · the proposal is {{ number_format($distance) }} m away @endif
                    @else none verified yet @endif</p>
                <p><span class="text-ink-muted">From:</span> {{ match ($l->source) { 'school' => 'the school (correction request)', 'onboarding' => 'the onboarding record', default => 'AfroLandTech staff' } }}
                    · submitted {{ $l->submitted_at->setTimezone('Africa/Monrovia')->format('j M Y H:i') }}</p>
                @if ($l->correction) <p><span class="text-ink-muted">School's reason:</span> {{ $l->correction->reason }} @if ($l->photo_file_id) · <a class="underline" href="{{ route('platform.map.location.photo', $l->id) }}" target="_blank" rel="noopener">see the attached photo</a> @endif</p> @endif
                @if ($l->note) <p><span class="text-ink-muted">Note:</span> {{ $l->note }}</p> @endif
                @foreach ($l->checks ?? [] as $warning)
                    <x-alt.alert type="warning">{{ $warning }}</x-alt.alert>
                @endforeach
                @if ($own[$l->id])
                    <x-alt.badge status="info">You captured or entered this location, so someone else must verify it.</x-alt.badge>
                @endif
                @if ($canVerify && ! $own[$l->id])
                    <x-alt.field.textarea name="reasons.{{ $l->id }}" label="Reason or note (required)" wire:model="reasons.{{ $l->id }}" rows="2" />
                    @error('reason-'.$l->id)<x-alt.alert type="danger">{{ $message }}</x-alt.alert>@enderror
                    <div class="flex flex-wrap gap-2">
                        <x-alt.button icon="map-pin-check" wire:click="verify('{{ $l->id }}')">Verify this location</x-alt.button>
                        <x-alt.button variant="danger" wire:click="reject('{{ $l->id }}')">Reject</x-alt.button>
                    </div>
                @endif
                @if ($isMaker[$l->id])
                    <x-alt.field.textarea name="reasons.{{ $l->id }}" label="Reason for withdrawing" wire:model="reasons.{{ $l->id }}" rows="2" />
                    @error('reason-'.$l->id)<x-alt.alert type="danger">{{ $message }}</x-alt.alert>@enderror
                    <div><x-alt.button variant="secondary" wire:click="withdraw('{{ $l->id }}')">Withdraw my capture</x-alt.button></div>
                @endif
            </div>
        </x-alt.card>
    @empty
        <x-alt.empty-state title="Nothing to verify" description="No location is waiting for verification." icon="map-pin-check" />
    @endforelse
</div>

<div>
    <x-alt.page-header title="School profile" description="AfroLandTech keeps this record of your school (§8.5). To change something, send a request below; AfroLandTech applies it." />
    @if ($notice)<x-alt.alert type="success" class="mb-4">{{ $notice }}</x-alt.alert>@endif
    @error('form')<x-alt.alert type="danger" class="mb-4">{{ $message }}</x-alt.alert>@enderror

    @if (! $profile)
        <x-alt.empty-state title="No profile yet" description="Your school was set up before profiles existed. Contact AfroLandTech to complete it." icon="school" />
    @else
        <x-alt.card title="Your school" class="mb-4">
            <dl class="grid grid-cols-1 gap-x-4 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]" data-own-profile>
                <dt class="font-semibold">Name</dt><dd>{{ $school->name }}</dd>
                <dt class="font-semibold">School code</dt><dd class="font-mono">{{ $school->code }}</dd>
                <dt class="font-semibold">District</dt><dd>{{ $district?->label() ?? '—' }}</dd>
                <dt class="font-semibold">Category</dt><dd>{{ $profile->category->name }}</dd>
                <dt class="font-semibold">Levels</dt><dd>{{ implode(', ', $levels) }}</dd>
                <dt class="font-semibold">Address</dt><dd>{{ $profile->address ?? '—' }}</dd>
                <dt class="font-semibold">Location</dt><dd>{{ ucfirst($profile->location_status) }}</dd>
                <dt class="font-semibold">Estimated enrolment</dt><dd>{{ number_format($profile->estimated_enrolment) }} (planning estimate)</dd>
                <dt class="font-semibold">Principal</dt><dd>{{ $principal ?? '—' }}</dd>
                <dt class="font-semibold">Public profile</dt><dd>{{ ucfirst($profile->public_profile_status) }} — you complete it when the public directory opens</dd>
            </dl>
        </x-alt.card>

        <div class="mb-4 flex flex-wrap items-center gap-3">
            <x-alt.button wire:click="confirmProfile" icon="circle-check" variant="secondary">This profile is correct</x-alt.button>
            <span class="text-sm text-ink-muted">Marks the “School profile” step of your setup checklist as done.</span>
        </div>

        <x-alt.card title="Ask for a change" class="mb-4">
            <form wire:submit="submit" class="flex flex-col gap-4" novalidate>
                <x-alt.field.select name="field" label="What should change?" wire:model.live="field" :options="$fields" required />
                @if ($field === 'principal')
                    <div class="grid gap-4 sm:grid-cols-3">
                        <x-alt.field.input name="name" label="New Principal's full name" wire:model="name" required />
                        <x-alt.field.input name="phone" label="Phone" type="tel" wire:model="phone" help="Phone or email is required." />
                        <x-alt.field.input name="email" label="Email" type="email" wire:model="email" />
                    </div>
                @elseif ($field === 'school_name')
                    <x-alt.field.input name="name" label="Correct official name" wire:model="name" required />
                @elseif ($field === 'address')
                    <x-alt.field.input name="address" label="Address or community" wire:model="address" required />
                @elseif ($field === 'category')
                    <x-alt.field.select name="category_id" label="Category" wire:model="category_id" :options="$categories" required />
                @elseif ($field === 'levels')
                    <x-alt.field.choice-group name="level_ids" label="Levels" type="checkbox" wire:model="level_ids" :options="$levelOptions" :selected="$level_ids" required />
                @elseif ($field === 'estimated_enrolment')
                    <x-alt.field.input name="estimated_enrolment" label="Estimated enrolment" type="number" wire:model="estimated_enrolment" required />
                @endif
                <x-alt.field.textarea name="message" label="Message to AfroLandTech" wire:model="message" rows="3" :required="$field === 'other'" help="Explain the change. Required for “Something else”." />
                <div><x-alt.button type="submit" icon="check">Send request</x-alt.button></div>
            </form>
        </x-alt.card>

        <x-alt.card title="Your requests">
            @if ($requests->isEmpty())
                <p class="text-sm text-ink-muted">You have not asked for any change yet.</p>
            @else
                <ul class="flex flex-col gap-2 text-sm" data-own-requests>
                    @foreach ($requests as $r)
                        <li class="rounded-control border border-line p-2">
                            <span class="font-semibold">{{ $r->fieldLabel() }}</span> · <span class="font-mono">{{ $r->reference }}</span> · {{ $r->requested_at->format('j M Y') }}
                            · <x-alt.badge :status="match ($r->status) { 'applied' => 'success', 'declined' => 'danger', default => 'warning' }">{{ match ($r->status) { 'applied' => 'Applied', 'declined' => 'Declined', default => 'Waiting for AfroLandTech' } }}</x-alt.badge>
                            @if ($r->decision_reason)<span class="block text-ink-muted">AfroLandTech: {{ $r->decision_reason }}</span>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-alt.card>
    @endif
</div>

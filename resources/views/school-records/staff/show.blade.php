<div>
    <x-alt.page-header :title="$staff->fullName()" :description="'Employee number '.$staff->employee_number.' · '.$staff->employment_type->label()">
        <x-slot:actions><x-alt.button variant="secondary" :href="route('school.staff.index')" icon="arrow-left">All staff</x-alt.button></x-slot:actions>
    </x-alt.page-header>
    @include('school-records::partials.messages')
    @unless ($staff->isActive())
        <x-alt.alert type="info" class="mb-4">This person left the school on {{ $staff->end_date?->toDateString() }}. The record is kept read-only.</x-alt.alert>
    @endunless

    <div class="grid gap-4 lg:grid-cols-[2fr_1fr]">
        <x-alt.card title="Profile">
            @if ($editing)
                <form wire:submit="save" class="flex flex-col gap-3" novalidate>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <x-alt.field.input name="form.first_name" label="First name" wire:model="form.first_name" required />
                        <x-alt.field.input name="form.middle_name" label="Middle name" wire:model="form.middle_name" />
                        <x-alt.field.input name="form.last_name" label="Last name" wire:model="form.last_name" required />
                        <x-alt.field.select name="form.sex" label="Sex" :options="['female' => 'Female', 'male' => 'Male']" placeholder="Not recorded" wire:model="form.sex" />
                        <x-alt.field.date name="form.date_of_birth" label="Date of birth" wire:model="form.date_of_birth" />
                        <x-alt.field.select name="form.employment_type" label="Employment type" :options="$types" wire:model="form.employment_type" required />
                        <x-alt.field.input name="form.phone" label="Phone" type="tel" wire:model="form.phone" />
                        <x-alt.field.input name="form.email" label="Email" type="email" wire:model="form.email" />
                        <x-alt.field.date name="form.start_date" label="Start date" wire:model="form.start_date" required />
                    </div>
                    <x-alt.field.input name="form.address" label="Address" wire:model="form.address" />
                    <div class="grid gap-3 sm:grid-cols-3">
                        <x-alt.field.input name="form.emergency_contact_name" label="Emergency contact" wire:model="form.emergency_contact_name" />
                        <x-alt.field.input name="form.emergency_contact_relationship" label="Relationship" wire:model="form.emergency_contact_relationship" />
                        <x-alt.field.input name="form.emergency_contact_phone" label="Emergency phone" type="tel" wire:model="form.emergency_contact_phone" />
                    </div>
                    <div class="flex gap-2"><x-alt.button type="submit" icon="check">Save</x-alt.button><x-alt.button variant="secondary" wire:click="$set('editing', false)">Cancel</x-alt.button></div>
                </form>
            @else
                <dl class="grid gap-x-4 gap-y-1 text-sm sm:grid-cols-[12rem_1fr]" data-staff-profile>
                    <dt class="font-semibold">Employee number</dt><dd class="font-mono">{{ $staff->employee_number }}</dd>
                    <dt class="font-semibold">Sex</dt><dd>{{ $staff->sex ? ucfirst($staff->sex) : 'Not recorded' }}</dd>
                    <dt class="font-semibold">Date of birth</dt><dd>{{ $staff->date_of_birth?->toDateString() ?? 'Not recorded' }}</dd>
                    <dt class="font-semibold">Phone</dt><dd>{{ $staff->phone ?? '—' }}</dd>
                    <dt class="font-semibold">Email</dt><dd>{{ $staff->email ?? '—' }}</dd>
                    <dt class="font-semibold">Address</dt><dd>{{ $staff->address ?? '—' }}</dd>
                    <dt class="font-semibold">Emergency contact</dt><dd>{{ collect([$staff->emergency_contact_name, $staff->emergency_contact_relationship, $staff->emergency_contact_phone])->filter()->implode(' · ') ?: '—' }}</dd>
                    <dt class="font-semibold">Employment</dt><dd>{{ $staff->employment_type->label() }}, from {{ $staff->start_date->toDateString() }}{{ $staff->end_date ? ' to '.$staff->end_date->toDateString() : '' }}</dd>
                </dl>
                @if ($canManage)<x-alt.button class="mt-3" size="sm" variant="secondary" icon="pencil" wire:click="edit">Change details</x-alt.button>@endif
            @endif
        </x-alt.card>

        <x-alt.card title="Photo">
            @if ($photoUrl)<img src="{{ $photoUrl }}" alt="Photo of {{ $staff->fullName() }}" class="mb-3 h-40 w-32 rounded-control object-cover">@else<p class="mb-3 text-sm text-ink-muted">No photo.</p>@endif
            @if ($canManage)
                <form wire:submit="savePhoto" class="flex flex-col gap-2" novalidate>
                    <x-alt.field.file name="photo" label="New photo" :accept="['.jpg', '.jpeg', '.png']" :max-kb="2048" wire:model="photo" help="JPG or PNG, at most 2 MB. Location and camera details are removed." />
                    <x-alt.button type="submit" size="sm" icon="upload">Save photo</x-alt.button>
                </form>
            @endif
        </x-alt.card>

        <x-alt.card title="Positions">
            <ul class="mb-3 flex flex-col gap-1 text-sm" data-positions>
                @forelse ($staff->positions as $p)
                    <li>{{ $p->title }}{{ $p->department ? ' · '.$p->department->name : '' }} — from {{ $p->starts_on->toDateString() }}{{ $p->ends_on ? ' to '.$p->ends_on->toDateString() : ' (current)' }}</li>
                @empty
                    <li class="text-ink-muted">No position recorded.</li>
                @endforelse
            </ul>
            @if ($canManage)
                <form wire:submit="changePosition" class="grid gap-2 sm:grid-cols-3 sm:items-end" novalidate>
                    <x-alt.field.input name="position_title" label="New position" wire:model="position_title" />
                    <x-alt.field.select name="position_department" label="Department" :options="$departments" placeholder="None" wire:model="position_department" />
                    <x-alt.field.date name="position_from" label="From" wire:model="position_from" />
                    <div class="sm:col-span-3"><x-alt.button type="submit" size="sm" icon="check">Record position</x-alt.button></div>
                </form>
            @endif
        </x-alt.card>

        <x-alt.card title="Sign-in account">
            <p class="mb-2 text-sm">
                @if ($staff->user)Linked to <strong>{{ $staff->user->name }}</strong>.@else Not linked. Teachers need a linked account with a teaching role to be given classes and to sponsor a class.@endif
                @if ($isTeaching)<x-alt.badge status="success" icon="check">Can teach and sponsor</x-alt.badge>@endif
            </p>
            @if ($canManage)
                <form wire:submit="linkAccount" class="flex flex-col gap-2" novalidate>
                    <x-alt.field.select name="user_id" label="Account" :options="$accounts" placeholder="No account" wire:model="user_id" />
                    <x-alt.field.input name="link_reason" label="Reason" wire:model="link_reason" />
                    <x-alt.button type="submit" size="sm" icon="save">Save link</x-alt.button>
                </form>
            @endif
        </x-alt.card>

        <x-alt.card title="Teaching and sponsorship" class="lg:col-span-2">
            <ul class="flex flex-col gap-1 text-sm" data-staff-assignments>
                @foreach ($subjects as $a)
                    <li>{{ $a->subject->name }} in {{ $a->section->name }} — from {{ $a->effective_from->toDateString() }}{{ $a->effective_to ? ' to '.$a->effective_to->toDateString() : ' (current)' }}</li>
                @endforeach
                @foreach ($sponsorships as $a)
                    <li>{{ $a->type->label() }} of {{ $a->section->name }} — from {{ $a->effective_from->toDateString() }}{{ $a->effective_to ? ' to '.$a->effective_to->toDateString() : ' (current)' }}</li>
                @endforeach
                @if ($subjects->isEmpty() && $sponsorships->isEmpty())<li class="text-ink-muted">None.</li>@endif
            </ul>
        </x-alt.card>

        @if ($canManage)
            <x-alt.card title="Leaving the school" class="lg:col-span-2">
                <form wire:submit="recordLeaving" class="grid gap-2 sm:grid-cols-[12rem_1fr_auto] sm:items-end" novalidate>
                    <x-alt.field.date name="end_date" label="Last day" wire:model="end_date" />
                    <x-alt.field.input name="leave_reason" label="Reason" wire:model="leave_reason" />
                    <x-alt.button type="submit" variant="secondary" icon="log-out">Record leaving</x-alt.button>
                </form>
            </x-alt.card>
        @endif
    </div>
    {{-- Developer note: qualifications, contracts, leave, training, performance, disciplinary records and payroll are coming in Prompt 25 (§27 Phase 3). Not shown to users. --}}
</div>

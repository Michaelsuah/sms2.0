<div>
    <x-alt.page-header title="Academic years" description="Each school year has its own structure (for example semesters and periods). Changing next year's structure never changes this year's." />
    @include('academic-calendar::partials.nav', ['current' => 'years'])
    @if ($notice)<x-alt.alert type="success" class="mb-4">{{ $notice }}</x-alt.alert>@endif
    @error('form')<x-alt.alert type="danger" class="mb-4" data-form-error>{{ $message }}</x-alt.alert>@enderror
    @unless ($writable)<x-alt.alert type="warning" class="mb-4">Academic Year &amp; Session is read-only for your school. You can look, but not change anything.</x-alt.alert>@endunless

    @if ($levels === [])
        <x-alt.alert type="info" class="mb-4">
            First add the levels your school teaches (for example Primary or Junior Secondary School).
            <a class="font-semibold underline" href="{{ route('school.academic.levels') }}" wire:navigate>Add levels</a>
        </x-alt.alert>
    @endif

    @if ($years->isEmpty())
        <x-alt.empty-state title="No academic year yet" description="Create your first year below, for example 2026/2027." icon="calendar-days" />
    @endif

    <div class="flex flex-col gap-4" data-years>
        @foreach ($years as $year)
            <x-alt.card :title="'Academic year '.$year->label" data-year="{{ $year->label }}">
                <x-slot:actions>
                    <x-alt.badge :status="$year->status->badge()">{{ $year->status->label() }}</x-alt.badge>
                </x-slot:actions>
                <p class="mb-3 text-sm text-ink-muted">{{ $year->starts_on->format('j M Y') }} – {{ $year->ends_on->format('j M Y') }}</p>

                @if ($year->structures->isEmpty())
                    <p class="mb-3 text-sm">This year has no structure yet.</p>
                @else
                    <ul class="mb-3 flex flex-col gap-2 text-sm">
                        @foreach ($year->structures as $s)
                            <li class="flex flex-wrap items-center gap-2 rounded-control border border-line p-2" data-structure="{{ $s->name }}">
                                <span class="font-semibold">{{ $s->name }}</span>
                                <span class="text-ink-muted">· {{ $s->levels->pluck('name')->implode(', ') ?: 'no levels chosen' }} · version {{ $s->version }}</span>
                                @if ($s->locked_at)<x-alt.badge status="info" icon="lock">Locked</x-alt.badge>@endif
                                <x-alt.button size="sm" variant="secondary" :href="route('school.academic.structure', ['structure' => $s->id])" icon="{{ $s->locked_at || $year->status->value === 'closed' ? 'eye' : 'pencil' }}" wire:navigate>
                                    {{ $s->locked_at || $year->status->value === 'closed' ? 'View' : 'Open builder' }}
                                </x-alt.button>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($writable)
                    <div class="flex flex-wrap gap-2">
                        @if ($year->status->value === 'draft')
                            <x-alt.confirm action="activate" :args="[$year->id]" :title="'Start '.$year->label.'?'" text="Teachers can then record attendance, grades and examinations in this year. The structure locks as soon as the first record is made." confirm-text="Yes, start the year" icon="play">Start this year</x-alt.confirm>
                            <x-alt.confirm action="deleteYear" :args="[$year->id]" :title="'Delete '.$year->label.'?'" text="The year and its structures are removed. Nothing has been recorded in it yet." confirm-text="Yes, delete" danger icon="trash-2" variant="secondary">Delete</x-alt.confirm>
                        @elseif ($year->status->value === 'active')
                            <form wire:submit="close('{{ $year->id }}')" class="flex flex-wrap items-end gap-2">
                                <x-alt.field.input name="close_reason" label="Reason for closing" wire:model="close_reason" help="For example: year completed." />
                                <x-alt.button type="submit" variant="secondary" icon="archive">Close this year</x-alt.button>
                            </form>
                        @endif
                    </div>
                @endif
            </x-alt.card>
        @endforeach
    </div>

    @if ($writable)
        <div class="mt-6 grid gap-4 lg:grid-cols-2">
            <x-alt.card title="Create a year">
                <form wire:submit="createYear" class="flex flex-col gap-4" novalidate>
                    <x-alt.field.input name="label" label="Name of the year" wire:model="label" help="For example 2026/2027." required />
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-alt.field.date name="starts_on" label="First day" wire:model="starts_on" required />
                        <x-alt.field.date name="ends_on" label="Last day" wire:model="ends_on" required />
                    </div>
                    <div><x-alt.button type="submit" icon="plus">Create year</x-alt.button></div>
                </form>
            </x-alt.card>

            <x-alt.card title="Add a structure to a year" description="A structure is how the year is divided. Choose the levels that use it; levels with a different calendar (for example TVET) can have their own.">
                <form wire:submit="addStructure" class="flex flex-col gap-4" novalidate>
                    <x-alt.field.select name="structure_year" label="Year" wire:model="structure_year" :options="$openYears" required />
                    <x-alt.field.input name="structure_name" label="Name of the structure" wire:model="structure_name" required />
                    @if ($levels !== [])
                        <x-alt.field.choice-group name="structure_levels" label="Levels that use it" type="checkbox" wire:model="structure_levels" :options="$levels" :selected="$structure_levels" required />
                    @endif
                    <div><x-alt.button type="submit" icon="arrow-right">Continue to the builder</x-alt.button></div>
                </form>
            </x-alt.card>

            @if ($allStructures !== [])
                <x-alt.card title="Copy a structure to another year" description="The copy is a new, separate structure. Changing it never changes the original year.">
                    <form wire:submit="copyStructure" class="flex flex-col gap-4" novalidate>
                        <x-alt.field.select name="copy_source" label="Structure to copy" wire:model="copy_source" :options="$allStructures" required />
                        <x-alt.field.select name="copy_target" label="Copy into year" wire:model="copy_target" :options="$openYears" required />
                        <div><x-alt.button type="submit" variant="secondary" icon="copy">Copy</x-alt.button></div>
                    </form>
                </x-alt.card>
            @endif

            <x-alt.card title="Academic settings">
                <form wire:submit="saveConcurrent" class="flex flex-col gap-3">
                    <x-alt.field.checkbox name="concurrent" label="Allow more than one year in use at the same time" wire:model="concurrent"
                        help="Only for schools whose levels follow different calendars. Each level can still be in only one year in use." />
                    <div><x-alt.button type="submit" variant="secondary" icon="check">Save setting</x-alt.button></div>
                </form>
            </x-alt.card>
        </div>
    @endif
</div>

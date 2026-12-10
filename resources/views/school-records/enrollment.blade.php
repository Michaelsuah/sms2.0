<div>
    <x-alt.page-header title="Enrolment" description="Place each registered learner in a class for the academic year. Age is never a reason to refuse a learner." />
    @include('school-records::partials.nav', ['current' => 'enrollment'])
    @include('school-records::partials.messages')

    <div class="mb-4 grid gap-3 sm:grid-cols-2">
        <x-alt.field.select name="year" label="Academic year" :options="$years" wire:model.live="year" />
        <x-alt.field.select name="section" label="Class" :options="$sections" wire:model.live="section" />
    </div>

    @if ($current)
        <div class="grid gap-4 lg:grid-cols-[2fr_1fr]">
            <x-alt.card :title="$current->name.' — '.$enrolled->count().($current->capacity ? ' of '.$current->capacity : '').' learners'">
                @if ($full)<x-alt.alert type="warning" class="mb-3">This class is full. You can still enrol a learner by giving a reason.</x-alt.alert>@endif
                @if ($enrolled->isEmpty())
                    <p class="text-sm text-ink-muted">No learner enrolled yet.</p>
                @else
                    <ul class="flex flex-col gap-2 text-sm" data-class-list>
                        @foreach ($enrolled as $e)
                            <li class="rounded-control border border-line p-2" data-enrolled="{{ $e->student->student_id }}">
                                <span class="font-semibold">{{ $e->student->fullName() }}</span> <span class="font-mono">{{ $e->student->student_id }}</span> · from {{ $e->effective_from->toDateString() }}
                                @if ($e->over_capacity_reason)<x-alt.badge status="warning">Over capacity</x-alt.badge>@endif
                                @if ($writable)
                                    <span class="mt-1 flex gap-2">
                                        <x-alt.button size="sm" variant="secondary" wire:click="open('move:{{ $e->id }}')">Move to another class</x-alt.button>
                                        <x-alt.button size="sm" variant="secondary" wire:click="open('end:{{ $e->id }}')">End enrolment</x-alt.button>
                                    </span>
                                    @if ($mode === 'move:'.$e->id || $mode === 'end:'.$e->id)
                                        <form wire:submit="submit" class="mt-2 grid gap-2 sm:grid-cols-2 sm:items-end" novalidate>
                                            @if (str_starts_with($mode, 'move:'))
                                                <x-alt.field.select name="to_section" label="New class" :options="collect($sections)->except($current->id)->all()" wire:model="to_section" required />
                                                <x-alt.field.input name="over_capacity_reason" label="If the new class is full: reason (optional)" wire:model="over_capacity_reason" />
                                            @else
                                                <x-alt.field.select name="end_status" label="Why it ends" :options="$endStatuses" wire:model="end_status" required />
                                            @endif
                                            <x-alt.field.date name="effective_from" :label="str_starts_with($mode, 'move:') ? 'In the new class from' : 'Last day'" wire:model="effective_from" required />
                                            <x-alt.field.input name="reason" label="Reason" wire:model="reason" required />
                                            <div class="flex gap-2 sm:col-span-2"><x-alt.button type="submit" icon="check">Save</x-alt.button><x-alt.button variant="secondary" wire:click="$set('mode', '')">Cancel</x-alt.button></div>
                                        </form>
                                    @endif
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-alt.card>

            @if ($writable)
                <x-alt.card title="Enrol a learner">
                    <x-alt.field.input name="search" label="Find a registered learner" wire:model.live.debounce.400ms="search" help="At least 2 letters of the name, or the Student ID" />
                    <ul class="my-2 flex flex-col gap-1 text-sm" data-candidates>
                        @foreach ($candidates as $c)
                            <li><button type="button" class="min-h-11 w-full rounded-control border border-line px-2 text-left hover:bg-neutral-bg" wire:click="choose('{{ $c->id }}')" data-candidate="{{ $c->student_id }}">
                                {{ $c->fullName() }} · <span class="font-mono">{{ $c->student_id }}</span> · {{ $c->status->label() }}</button></li>
                        @endforeach
                    </ul>
                    @if ($chosen)
                        <form wire:submit="enroll" class="flex flex-col gap-2" novalidate data-enroll-form>
                            <p class="text-sm">Enrol <strong>{{ $chosen->fullName() }}</strong> in {{ $current->name }}.</p>
                            <x-alt.field.date name="effective_from" label="From" wire:model="effective_from" required />
                            <x-alt.field.input name="placement_reason" :label="$chosen->status->value === 're_enrolled' ? 'Placement reason (returning learner)' : 'Placement reason (optional)'" wire:model="placement_reason" :required="$chosen->status->value === 're_enrolled'" />
                            @if ($full)<x-alt.field.input name="over_capacity_reason" label="The class is full: reason" wire:model="over_capacity_reason" required />@endif
                            <x-alt.button type="submit" icon="check">Enrol</x-alt.button>
                        </form>
                    @endif
                </x-alt.card>
            @endif
        </div>
    @else
        <x-alt.empty-state title="Choose a class" description="Pick the academic year and the class." icon="clipboard-list" />
    @endif
</div>

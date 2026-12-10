<div>
    <x-alt.page-header title="Classes" description="Your class levels (for example Grade 10) and the classes of each academic year (for example Grade 10A)." />
    @include('school-records::partials.nav', ['current' => 'classes'])
    @include('school-records::partials.messages')

    <div class="grid gap-4 lg:grid-cols-2">
        <x-alt.card title="Class levels" description="Each class level belongs to one of your academic levels. Mark the classes that graduate (for example K-II or Grade 12).">
            <ul class="mb-3 flex flex-col gap-2 text-sm" data-class-levels>
                @forelse ($levels as $level)
                    <li class="rounded-control border border-line p-2" data-class-level="{{ $level->name }}">
                        @if ($edit_level === $level->id)
                            <form wire:submit="updateLevel" class="grid gap-2 sm:grid-cols-[1fr_6rem] sm:items-end" novalidate>
                                <x-alt.field.input name="edit_level_name" label="Name" wire:model="edit_level_name" />
                                <x-alt.field.input name="edit_position" label="Order" type="number" wire:model="edit_position" />
                                <x-alt.field.checkbox name="edit_graduating" label="Graduating class" wire:model="edit_graduating" />
                                <x-alt.button type="submit" size="sm" icon="check">Save</x-alt.button>
                            </form>
                        @else
                            <span class="font-semibold">{{ $level->name }}</span> · {{ $levelNames[$level->academic_level_id] ?? '—' }}
                            @if ($level->is_graduating)<x-alt.badge status="info" icon="graduation-cap">Graduating</x-alt.badge>@endif
                            @if ($level->retired_at)<x-alt.badge>No longer offered</x-alt.badge>@endif
                            @if ($writable)
                                <span class="mt-1 flex gap-2">
                                    <x-alt.button size="sm" variant="secondary" icon="pencil" wire:click="editLevel('{{ $level->id }}')">Change</x-alt.button>
                                    <x-alt.button size="sm" variant="secondary" wire:click="retireLevel('{{ $level->id }}', {{ $level->retired_at ? 'false' : 'true' }})">{{ $level->retired_at ? 'Offer again' : 'Stop offering' }}</x-alt.button>
                                </span>
                            @endif
                        @endif
                    </li>
                @empty
                    <li class="text-ink-muted">No class levels yet.</li>
                @endforelse
            </ul>
            @if ($writable)
                <form wire:submit="addLevel" class="grid gap-2 sm:grid-cols-2 sm:items-end" novalidate data-add-level>
                    <x-alt.field.select name="academic_level_id" label="Academic level" :options="$academicLevels" wire:model="academic_level_id" required />
                    <x-alt.field.input name="level_name" label="Class level name" wire:model="level_name" help="For example: Grade 10" required />
                    <x-alt.field.checkbox name="graduating" label="This is a graduating class" wire:model="graduating" />
                    <x-alt.button type="submit" icon="plus">Add class level</x-alt.button>
                </form>
            @endif
        </x-alt.card>

        <x-alt.card title="Classes of the year">
            <x-alt.field.select name="year" label="Academic year" :options="$years" wire:model.live="year" />
            <ul class="my-3 flex flex-col gap-2 text-sm" data-sections>
                @forelse ($sections as $s)
                    <li class="rounded-control border border-line p-2" data-section="{{ $s->name }}">
                        @if ($edit_section === $s->id)
                            <form wire:submit="updateSection" class="grid gap-2 sm:grid-cols-[1fr_8rem_auto] sm:items-end" novalidate>
                                <x-alt.field.input name="edit_section_name" label="Name" wire:model="edit_section_name" />
                                <x-alt.field.input name="edit_capacity" label="Capacity" type="number" wire:model="edit_capacity" />
                                <x-alt.button type="submit" size="sm" icon="check">Save</x-alt.button>
                            </form>
                        @else
                            <span class="font-semibold">{{ $s->name }}</span> · {{ $s->level->name }} ·
                            {{ $counts[$s->id] ?? 0 }} {{ $s->capacity ? 'of '.$s->capacity : '' }} learners
                            @if ($s->capacity && ($counts[$s->id] ?? 0) >= $s->capacity)<x-alt.badge status="warning">Full</x-alt.badge>@endif
                            @if ($writable)
                                <span class="mt-1 flex gap-2">
                                    <x-alt.button size="sm" variant="secondary" icon="pencil" wire:click="editSection('{{ $s->id }}')">Change</x-alt.button>
                                    <x-alt.confirm action="removeSection" :args="[$s->id]" title="Remove this class?" text="Only possible while it has no students, teachers, sponsor or lessons." confirm-text="Yes, remove" danger variant="secondary" icon="trash-2">Remove</x-alt.confirm>
                                </span>
                            @endif
                        @endif
                    </li>
                @empty
                    <li class="text-ink-muted">No classes for this year yet.</li>
                @endforelse
            </ul>
            @if ($writable && $year !== '')
                <form wire:submit="addSection" class="grid gap-2 sm:grid-cols-3 sm:items-end" novalidate data-add-section>
                    <x-alt.field.select name="class_level_id" label="Class level" :options="$levels->whereNull('retired_at')->pluck('name', 'id')->all()" wire:model="class_level_id" required />
                    <x-alt.field.input name="section_name" label="Class name" wire:model="section_name" help="For example: Grade 10A" required />
                    <x-alt.field.input name="capacity" label="Capacity (optional)" type="number" wire:model="capacity" />
                    <div class="sm:col-span-3"><x-alt.button type="submit" icon="plus">Add class</x-alt.button></div>
                </form>
            @endif
        </x-alt.card>
    </div>
</div>

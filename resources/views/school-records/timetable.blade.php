<div>
    <x-alt.page-header title="Timetable" description="The weekly lessons of each class: subject, teacher, room and time. A class, a teacher or a room can never be in two lessons at the same time." />
    @include('school-records::partials.nav', ['current' => 'timetable'])
    @include('school-records::partials.messages')

    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <x-alt.field.select name="year" label="Academic year" :options="$years" wire:model.live="year" />
        <x-alt.field.select name="view" label="Show" :options="$all ? ['class' => 'A class', 'teacher' => 'A teacher', 'student' => 'A student', 'mine' => 'My timetable'] : ['mine' => 'My timetable', 'class' => 'One of my classes']" wire:model.live="view" placeholder="" />
        @if ($view === 'class')<x-alt.field.select name="section" label="Class" :options="$sections" wire:model.live="section" />@endif
        @if ($view === 'teacher' && $all)<x-alt.field.select name="teacher" label="Teacher" :options="$teachers" wire:model.live="teacher" />@endif
        @if ($view === 'student' && $all)
            <div>
                <x-alt.field.input name="student_search" label="Find a student" wire:model.live.debounce.400ms="student_search" help="Name or Student ID" />
                @foreach ($students as $st)<button type="button" class="mt-1 block min-h-11 w-full rounded-control border border-line px-2 text-left" wire:click="$set('student', '{{ $st->id }}')">{{ $st->fullName() }} · {{ $st->student_id }}</button>@endforeach
            </div>
        @endif
    </div>
    @if ($view === 'mine' && ! $me)<x-alt.alert type="info" class="mb-4">Your sign-in account is not linked to a staff record, so you have no lessons of your own.</x-alt.alert>@endif
    @if ($studentRecord)<p class="mb-2 text-sm">Timetable of the class of <strong>{{ $studentRecord->fullName() }}</strong>.</p>@endif

    @if ($grid['slots']->isEmpty())
        <x-alt.empty-state title="Nothing to show" :description="$manage ? 'Add the time slots of the school day below, then place lessons.' : 'No lessons to show yet.'" icon="calendar" />
    @else
        {{-- Focusable so the week can be scrolled with the keyboard on a phone, even when it holds no buttons (WCAG 2.1.1). --}}
        <div class="overflow-x-auto rounded-lg border border-line" tabindex="0" role="region" aria-label="Weekly timetable">
            <table class="w-full min-w-[40rem] text-left text-sm" data-timetable-grid>
                <caption class="sr-only">Weekly timetable</caption>
                <thead class="bg-neutral-bg"><tr>@foreach ($days as $day => $slots)<th scope="col" class="px-2 py-2">{{ $dayNames[$day] }}</th>@endforeach</tr></thead>
                <tbody><tr class="align-top">
                    @foreach ($days as $day => $slots)
                        <td class="border-l border-line px-2 py-2"><ul class="flex flex-col gap-1">
                            @foreach ($slots as $slot)
                                @php $lesson = $grid['lessons'][$slot->id] ?? null; @endphp
                                <li @class(['rounded-control border p-1', 'border-dashed border-line text-ink-muted' => $slot->is_break || ! $lesson, 'border-brand-700 bg-brand-50' => $lesson]) data-slot="{{ $dayNames[$day] }} {{ $slot->label }}">
                                    <span class="block text-xs">{{ $slot->label }} · {{ $slot->timeRange() }}</span>
                                    @if ($slot->is_break) <span>Break</span>
                                    @elseif ($lesson)
                                        <span class="font-semibold" data-lesson>{{ $lesson->subject->name }}</span>
                                        <span class="block text-xs">{{ $view === 'teacher' || $view === 'mine' ? $lesson->section->name : $lesson->staff->fullName() }}{{ $lesson->room ? ' · '.$lesson->room->name : '' }}</span>
                                        @if ($manage)<button type="button" class="text-xs underline" wire:click="removeLesson('{{ $lesson->id }}')">Remove</button>@endif
                                    @else <span class="text-xs">Free</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul></td>
                    @endforeach
                </tr></tbody>
            </table>
        </div>
    @endif

    @if ($manage)
        @if ($view === 'class' && $section !== '' && $subjects !== [])
            <x-alt.card title="Place a lesson" class="mt-4">
                <form wire:submit="place" class="grid gap-2 sm:grid-cols-4 sm:items-end" novalidate data-place-lesson>
                    <x-alt.field.select name="slot_id" label="Free slot" :options="$freeSlots" wire:model="slot_id" required />
                    <x-alt.field.select name="subject_id" label="Subject and teacher" :options="$subjects" wire:model="subject_id" required />
                    <x-alt.field.select name="room_id" label="Room (optional)" :options="$rooms" placeholder="No room" wire:model="room_id" />
                    <x-alt.button type="submit" icon="plus">Place lesson</x-alt.button>
                </form>
            </x-alt.card>
        @endif

        @if ($attention->isNotEmpty())
            <x-alt.alert type="warning" class="mt-4" data-lessons-attention>
                <p class="font-semibold">Lessons whose teacher no longer teaches the subject in that class:</p>
                <ul class="mt-1 flex flex-col gap-1">
                    @foreach ($attention as $e)
                        @php $now = $currentTeachers[$e->class_section_id.'|'.$e->subject_id] ?? null; @endphp
                        <li>{{ $e->section->name }}, {{ $e->subject->name }}, {{ $e->slot->dayName() }} {{ $e->slot->label }} — {{ $e->staff->fullName() }}
                            @if ($now)<x-alt.button size="sm" variant="secondary" wire:click="moveLessons('{{ $now->id }}')">Give to the current teacher</x-alt.button>@endif</li>
                    @endforeach
                </ul>
            </x-alt.alert>
        @endif

        <div class="mt-4 grid gap-4 lg:grid-cols-2">
            <x-alt.card title="Time slots" description="The periods of each school day for this year. Slots of a day may not overlap.">
                <form wire:submit="addSlot" class="grid gap-2 sm:grid-cols-3 sm:items-end" novalidate data-add-slot>
                    <x-alt.field.select name="day" label="Day" :options="$dayNames" wire:model="day" placeholder="" />
                    <x-alt.field.input name="starts_at" label="Starts" type="time" wire:model="starts_at" />
                    <x-alt.field.input name="ends_at" label="Ends" type="time" wire:model="ends_at" />
                    <x-alt.field.input name="label" label="Label" wire:model="label" help="For example: Period 1" />
                    <x-alt.field.checkbox name="is_break" label="Break (no lessons)" wire:model="is_break" />
                    <x-alt.button type="submit" icon="plus">Add slot</x-alt.button>
                </form>
                <x-alt.button class="mt-2" size="sm" variant="secondary" icon="copy" wire:click="copyMonday">Copy Monday to Tuesday–Friday</x-alt.button>
                @if ($view === 'class' && $grid['slots']->isNotEmpty())
                    <ul class="mt-3 flex flex-col gap-1 text-sm">
                        @foreach ($grid['slots'] as $slot)<li>{{ $slot->dayName() }} {{ $slot->label }} {{ $slot->timeRange() }} <button type="button" class="underline" wire:click="removeSlot('{{ $slot->id }}')">Remove</button></li>@endforeach
                    </ul>
                @endif
            </x-alt.card>
            <x-alt.card title="Rooms">
                <p class="mb-2 text-sm">{{ $rooms ? implode(', ', $rooms) : 'No rooms yet. Rooms are optional.' }}</p>
                <form wire:submit="addRoom" class="grid gap-2 sm:grid-cols-[1fr_8rem_auto] sm:items-end" novalidate>
                    <x-alt.field.input name="room_name" label="Room" wire:model="room_name" />
                    <x-alt.field.input name="room_capacity" label="Seats" type="number" wire:model="room_capacity" />
                    <x-alt.button type="submit" icon="plus">Add</x-alt.button>
                </form>
            </x-alt.card>
        </div>
    @endif
</div>

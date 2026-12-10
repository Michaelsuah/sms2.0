<div>
    <x-alt.page-header title="Teachers by class" description="Choose who teaches each subject in a class. A teacher sees and grades only the subjects and classes given here." />
    @include('school-records::partials.nav', ['current' => 'class-subjects'])
    @include('school-records::partials.messages')

    <div class="mb-4 grid gap-3 sm:grid-cols-2">
        <x-alt.field.select name="year" label="Academic year" :options="$years" wire:model.live="year" />
        <x-alt.field.select name="section" label="Class" :options="$sections" wire:model.live="section" />
    </div>

    @if ($current)
        @if ($offered->isEmpty())
            <x-alt.empty-state title="No subjects for this class" description="Add subjects taught at this level on the Subjects page (and in the curriculum for this year, if you keep one)." icon="book-open" />
        @else
            <div class="overflow-x-auto rounded-lg border border-line" tabindex="0" role="region" aria-label="Subjects and teachers of {{ $current->name }}">
                <table class="w-full text-left text-sm" data-class-subjects>
                    <caption class="sr-only">Subjects and teachers of {{ $current->name }}</caption>
                    <thead class="bg-neutral-bg"><tr><th scope="col" class="px-3 py-2">Subject</th><th scope="col" class="px-3 py-2">Teacher</th><th scope="col" class="px-3 py-2"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($offered as $subject)
                            @php $a = $open[$subject->id] ?? null; @endphp
                            <tr class="border-t border-line align-top" data-class-subject="{{ $subject->code }}">
                                <td class="px-3 py-2 font-semibold">{{ $subject->name }}</td>
                                <td class="px-3 py-2">{{ $a ? $a->staff->fullName().' (from '.$a->effective_from->toDateString().')' : 'No teacher yet' }}</td>
                                <td class="px-3 py-2">
                                    @if ($writable)
                                        @if ($a)
                                            <x-alt.button size="sm" variant="secondary" wire:click="open('{{ $subject->id }}', 'change')">Change teacher</x-alt.button>
                                            <x-alt.button size="sm" variant="secondary" wire:click="open('{{ $subject->id }}', 'end')">End</x-alt.button>
                                        @else
                                            <x-alt.button size="sm" wire:click="open('{{ $subject->id }}', 'assign')">Assign teacher</x-alt.button>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                            @if ($subject_id === $subject->id)
                                <tr class="border-t border-line"><td colspan="3" class="px-3 py-3">
                                    <form wire:submit="submit" class="grid gap-2 sm:grid-cols-3 sm:items-end" novalidate data-class-subject-form>
                                        @if ($mode !== 'end')<x-alt.field.select name="staff_id" label="Teacher" :options="$teachers" wire:model="staff_id" help="Only staff linked to an account with a teaching role are listed." required />@endif
                                        <x-alt.field.date name="effective_from" :label="$mode === 'end' ? 'Last day' : 'From'" wire:model="effective_from" required />
                                        <x-alt.field.input name="reason" label="Reason" wire:model="reason" required />
                                        <div class="flex gap-2 sm:col-span-3"><x-alt.button type="submit" icon="check">Save</x-alt.button><x-alt.button variant="secondary" wire:click="$set('subject_id', '')">Cancel</x-alt.button></div>
                                    </form>
                                </td></tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @if ($history->isNotEmpty())
            <h2 class="mt-6 mb-2 font-semibold">Earlier teachers</h2>
            <ul class="flex flex-col gap-1 text-sm" data-class-subject-history>
                @foreach ($history as $h)
                    <li>{{ $h->subject->name }}: {{ $h->staff->fullName() }}, {{ $h->effective_from->toDateString() }} to {{ $h->effective_to?->toDateString() }} — {{ $h->end_reason }}</li>
                @endforeach
            </ul>
        @endif
    @else
        <x-alt.empty-state title="Choose a class" description="Pick the academic year and the class to see its subjects and teachers." icon="users" />
    @endif
</div>

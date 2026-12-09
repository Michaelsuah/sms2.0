<div>
    <x-alt.page-header title="Students" description="Every learner registered at your school. Each has an AfroLandTech Learner ID that follows them between schools, and a Student ID that belongs to your school.">
        @if ($canRegister)
            <x-slot:actions><x-alt.button :href="route('school.students.register')" icon="user-plus">Register a learner</x-alt.button></x-slot:actions>
        @endif
    </x-alt.page-header>

    <div class="mb-4 grid gap-3 sm:grid-cols-[1fr_14rem]">
        <x-alt.field.input name="search" label="Search" wire:model.live.debounce.400ms="search" help="Name, Student ID or Learner ID" />
        <x-alt.field.select name="status" label="Status" :options="$statuses" placeholder="All statuses" wire:model.live="status" />
    </div>

    @if ($students->isEmpty())
        <x-alt.empty-state title="No students found" :description="$search === '' && $status === '' ? 'No learner is registered yet.' : 'No learner matches your search.'" icon="users" />
    @else
        <div class="overflow-x-auto rounded-lg border border-line">
            <table class="w-full text-left text-sm" data-students>
                <caption class="sr-only">Students</caption>
                <thead class="bg-neutral-bg"><tr>
                    <th scope="col" class="px-3 py-2">Name</th><th scope="col" class="px-3 py-2">Student ID</th>
                    <th scope="col" class="px-3 py-2">Learner ID</th><th scope="col" class="px-3 py-2">Status</th>
                </tr></thead>
                <tbody>
                    @foreach ($students as $student)
                        <tr class="border-t border-line" data-student="{{ $student->student_id }}">
                            <td class="px-3 py-2"><a class="font-semibold text-brand-700 underline" href="{{ route('school.students.show', $student->id) }}" wire:navigate>{{ $student->fullName() }}</a></td>
                            <td class="px-3 py-2 font-mono">{{ $student->student_id }}</td>
                            <td class="px-3 py-2 font-mono">{{ $student->learner_id }}</td>
                            <td class="px-3 py-2"><x-alt.badge :status="$student->status->hasLeft() ? 'neutral' : 'success'">{{ $student->status->label() }}</x-alt.badge></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $students->links() }}</div>
    @endif
</div>

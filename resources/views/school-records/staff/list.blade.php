<div>
    <x-alt.page-header title="Staff" description="Your teachers and other staff. Each person gets an employee number from your school's pattern; it never changes and is never given to anyone else.">
        @if ($canManage)
            <x-slot:actions><x-alt.button icon="user-plus" wire:click="startCreate">Add a staff member</x-alt.button></x-slot:actions>
        @endif
    </x-alt.page-header>
    @include('school-records::partials.nav', ['current' => 'staff'])
    @include('school-records::partials.messages')

    @if ($creating)
        <x-alt.card title="New staff record" class="mb-4">
            <form wire:submit="create" class="flex flex-col gap-3" novalidate data-staff-form>
                <div class="grid gap-3 sm:grid-cols-3">
                    <x-alt.field.input name="form.first_name" label="First name" wire:model="form.first_name" required />
                    <x-alt.field.input name="form.middle_name" label="Middle name (optional)" wire:model="form.middle_name" />
                    <x-alt.field.input name="form.last_name" label="Last name" wire:model="form.last_name" required />
                    <x-alt.field.select name="form.sex" label="Sex (optional)" :options="['female' => 'Female', 'male' => 'Male']" placeholder="Not recorded" wire:model="form.sex" />
                    <x-alt.field.date name="form.date_of_birth" label="Date of birth (optional)" wire:model="form.date_of_birth" />
                    <x-alt.field.select name="form.employment_type" label="Employment type" :options="$types" wire:model="form.employment_type" required />
                    <x-alt.field.input name="form.phone" label="Phone (optional)" type="tel" wire:model="form.phone" help="For example 0770 123 456" />
                    <x-alt.field.input name="form.email" label="Email (optional)" type="email" wire:model="form.email" />
                    <x-alt.field.date name="form.start_date" label="Start date at the school" wire:model="form.start_date" required />
                    <x-alt.field.input name="form.position_title" label="Position (optional)" wire:model="form.position_title" help="For example: Mathematics teacher" />
                    <x-alt.field.select name="form.department_id" label="Department (optional)" :options="$departments->whereNull('retired_at')->pluck('name', 'id')->all()" placeholder="None" wire:model="form.department_id" />
                </div>
                <x-alt.field.input name="form.address" label="Address (optional)" wire:model="form.address" />
                <fieldset class="grid gap-3 sm:grid-cols-3">
                    <legend class="mb-1 font-semibold">Emergency contact (optional)</legend>
                    <x-alt.field.input name="form.emergency_contact_name" label="Name" wire:model="form.emergency_contact_name" />
                    <x-alt.field.input name="form.emergency_contact_relationship" label="Relationship" wire:model="form.emergency_contact_relationship" />
                    <x-alt.field.input name="form.emergency_contact_phone" label="Phone" type="tel" wire:model="form.emergency_contact_phone" />
                </fieldset>
                <div class="flex gap-2"><x-alt.button type="submit" icon="check">Save and give an employee number</x-alt.button>
                    <x-alt.button variant="secondary" wire:click="$set('creating', false)">Cancel</x-alt.button></div>
            </form>
        </x-alt.card>
    @endif

    <div class="mb-4 grid gap-3 sm:grid-cols-[1fr_14rem]">
        <x-alt.field.input name="search" label="Search" wire:model.live.debounce.400ms="search" help="Name or employee number" />
        <x-alt.field.select name="status" label="Show" :options="$statuses" placeholder="Everyone" wire:model.live="status" />
    </div>

    @if ($staff->isEmpty())
        <x-alt.empty-state title="No staff found" description="Add your teachers and other staff first; classes, subjects and sponsors are then assigned to them." icon="user-round" />
    @else
        <div class="overflow-x-auto rounded-lg border border-line" tabindex="0" role="region" aria-label="Staff">
            <table class="w-full text-left text-sm" data-staff>
                <caption class="sr-only">Staff</caption>
                <thead class="bg-neutral-bg"><tr>
                    <th scope="col" class="px-3 py-2">Name</th><th scope="col" class="px-3 py-2">Employee number</th>
                    <th scope="col" class="px-3 py-2">Position</th><th scope="col" class="px-3 py-2">Employment</th><th scope="col" class="px-3 py-2">Status</th>
                </tr></thead>
                <tbody>
                    @foreach ($staff as $s)
                        @php $position = $s->positions->whereNull('ends_on')->sortByDesc('starts_on')->first(); @endphp
                        <tr class="border-t border-line" data-staff-row="{{ $s->employee_number }}">
                            <td class="px-3 py-2"><a class="font-semibold text-brand-700 underline" href="{{ route('school.staff.show', $s->id) }}" wire:navigate>{{ $s->listName() }}</a></td>
                            <td class="px-3 py-2 font-mono">{{ $s->employee_number }}</td>
                            <td class="px-3 py-2">{{ $position?->title ?? '—' }}{{ $position?->department ? ' · '.$position->department->name : '' }}</td>
                            <td class="px-3 py-2">{{ $s->employment_type->label() }}</td>
                            <td class="px-3 py-2"><x-alt.badge :status="$s->isActive() ? 'success' : 'neutral'">{{ $s->status->label() }}</x-alt.badge></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $staff->links() }}</div>
    @endif

    <div class="mt-6 grid gap-4 lg:grid-cols-2">
        <x-alt.card title="Departments">
            <ul class="mb-3 flex flex-col gap-1 text-sm" data-departments>
                @forelse ($departments as $d)
                    <li class="flex items-center justify-between gap-2"><span><span class="font-mono">{{ $d->code }}</span> · {{ $d->name }} @if ($d->retired_at)<x-alt.badge>No longer used</x-alt.badge>@endif</span>
                        @if ($canManage && ! $d->retired_at)<x-alt.button size="sm" variant="secondary" wire:click="retireDepartment('{{ $d->id }}')">Stop using</x-alt.button>@endif</li>
                @empty
                    <li class="text-ink-muted">No departments yet.</li>
                @endforelse
            </ul>
            @if ($canManage)
                <form wire:submit="addDepartment" class="grid gap-2 sm:grid-cols-[8rem_1fr_auto] sm:items-end" novalidate>
                    <x-alt.field.input name="department_code" label="Code" wire:model="department_code" />
                    <x-alt.field.input name="department_name" label="Name" wire:model="department_name" />
                    <x-alt.button type="submit" icon="plus">Add</x-alt.button>
                </form>
            @endif
        </x-alt.card>
        <x-alt.card title="Employee number pattern">
            <p class="mb-2 text-sm">Use <code>{SEQ:4}</code> for the running number (3 to 6 digits) and, if you like, <code>{YEAR}</code> for the year it is given. A change applies to new staff only.</p>
            @if ($canManage)
                <form wire:submit="savePattern" class="grid gap-2 sm:grid-cols-[1fr_auto] sm:items-end" novalidate>
                    <x-alt.field.input name="pattern" label="Pattern" wire:model.live.debounce.500ms="pattern" :help="$patternExample ? 'The next new number looks like '.$patternExample : null" />
                    <x-alt.button type="submit" icon="check">Save pattern</x-alt.button>
                </form>
            @else
                <p class="font-mono">{{ $pattern }}</p>
            @endif
        </x-alt.card>
    </div>
</div>

<div>
    <x-alt.page-header title="Admissions" description="Applications to your school. An offer does not register anyone: a learner is registered only after the offer is accepted, with the same identity check as every learner." />
    @if ($notice)<x-alt.alert type="success" class="mb-4" data-notice>{{ $notice }}</x-alt.alert>@endif
    @error('form')<x-alt.alert type="danger" class="mb-4" data-form-error>{{ $message }}</x-alt.alert>@enderror

    <div class="grid gap-6 lg:grid-cols-[2fr_1fr]">
        <div>
            <div class="mb-4 max-w-xs"><x-alt.field.select name="filter" label="Show" :options="['open' => 'Waiting for a decision', 'accepted' => 'Accepted', 'rejected' => 'Not admitted', 'all' => 'All']" :placeholder="null" wire:model.live="filter" /></div>
            @if ($applicants->isEmpty())
                <x-alt.empty-state title="No applications" description="No application matches this view." icon="clipboard-list" />
            @endif
            <div class="flex flex-col gap-3">
                @foreach ($applicants as $a)
                    <x-alt.card :title="$a->fullName()" data-applicant="{{ $a->status->value }}">
                        <x-slot:actions><x-alt.badge :status="$a->status->value === 'rejected' ? 'neutral' : ($a->status->value === 'accepted' ? 'success' : 'info')">{{ $a->status->label() }}</x-alt.badge></x-slot:actions>
                        <p class="text-sm">Born {{ $a->date_of_birth->format('j M Y') }}@if ($a->guardian_name) · Guardian {{ $a->guardian_name }}@endif @if ($a->guardian_phone) · {{ $a->guardian_phone }}@endif</p>
                        @if ($a->offer_note)<p class="mt-1 text-sm"><strong>Offer:</strong> {{ $a->offer_note }}</p>@endif
                        @if ($writable && $a->status->isOpen())
                            <div class="mt-3 flex flex-col gap-2">
                                <x-alt.field.textarea name="notes.{{ $a->id }}" label="{{ $a->status->value === 'under_review' ? 'Offer or reason' : 'Note' }}" wire:model="notes.{{ $a->id }}" rows="2"
                                    help="An offer needs the offer text; not admitting needs a reason." />
                                @error('notes.'.$a->id.'.note')<p class="text-sm text-danger-fg" data-note-error>{{ $message }}</p>@enderror
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($a->status->next() as $to)
                                        <x-alt.button size="sm" :variant="$to->value === 'rejected' ? 'secondary' : 'primary'" wire:click="move('{{ $a->id }}', '{{ $to->value }}')">{{ ['under_review' => 'Start review', 'offered' => 'Make an offer', 'accepted' => 'Offer accepted', 'rejected' => 'Do not admit'][$to->value] }}</x-alt.button>
                                    @endforeach
                                </div>
                            </div>
                        @elseif ($a->status->value === 'accepted' && $a->registered_student_id === null && $canRegister)
                            <div class="mt-3"><x-alt.button size="sm" icon="user-plus" :href="route('school.students.register_applicant', $a->id)">Register this learner</x-alt.button></div>
                        @elseif ($a->registered_student_id)
                            <p class="mt-2 text-sm"><a class="text-brand-700 underline" href="{{ route('school.students.show', $a->registered_student_id) }}">Registered — open the record</a></p>
                        @endif
                    </x-alt.card>
                @endforeach
            </div>
            <div class="mt-4">{{ $applicants->links() }}</div>
        </div>

        @if ($writable)
            <x-alt.card title="Record an application">
                <form wire:submit="receive" class="flex flex-col gap-3" data-receive>
                    <x-alt.field.input name="form.first_name" label="First name" wire:model="form.first_name" required />
                    <x-alt.field.input name="form.middle_name" label="Middle name" wire:model="form.middle_name" />
                    <x-alt.field.input name="form.last_name" label="Family name" wire:model="form.last_name" required />
                    <x-alt.field.date name="form.date_of_birth" label="Date of birth" wire:model="form.date_of_birth" required />
                    <x-alt.field.select name="form.sex" label="Sex (optional)" :options="['female' => 'Female', 'male' => 'Male']" placeholder="Not recorded" wire:model="form.sex" />
                    <x-alt.field.input name="form.guardian_name" label="Parent or guardian" wire:model="form.guardian_name" />
                    <x-alt.field.input name="form.guardian_phone" label="Their phone" type="tel" wire:model="form.guardian_phone" />
                    <x-alt.field.select name="form.academic_level_id" label="Applying for" :options="$levels" placeholder="Not decided" wire:model="form.academic_level_id" />
                    <x-alt.field.select name="form.academic_year_id" label="Academic year" :options="$years" placeholder="Not decided" wire:model="form.academic_year_id" />
                    @foreach ($fields as $field)
                        @include('students::partials.custom-field', ['field' => $field, 'model' => 'form.custom.'.$field->key])
                    @endforeach
                    <div><x-alt.button type="submit" icon="plus">Record application</x-alt.button></div>
                </form>
            </x-alt.card>
        @endif
    </div>
</div>

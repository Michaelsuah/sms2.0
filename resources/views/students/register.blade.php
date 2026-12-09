<div>
    <x-alt.page-header title="Register a learner" description="Every learner gets one AfroLandTech Learner ID for life, and a Student ID from your school. Before a new Learner ID is made, we check whether the learner is already known in the AfroLandTech network."
        :breadcrumbs="[['Students', route('school.students.index')], ['Register', null]]" />
    @if ($notice)<x-alt.alert type="success" class="mb-4" data-notice>{{ $notice }}</x-alt.alert>@endif
    @error('form')<x-alt.alert type="danger" class="mb-4" data-form-error>{{ $message }}</x-alt.alert>@enderror

    @php($at = ['details' => 0, 'confirm' => 1, 'done' => 2][$step])
    <x-alt.stepper :steps="collect(['Details', 'Identity check', 'Done'])->map(fn ($label, $i) => ['label' => $label, 'status' => $i < $at ? 'done' : ($i === $at ? 'current' : 'upcoming')])->all()" class="mb-6" />

    @if ($step === 'details')
        <form wire:submit="check" class="flex flex-col gap-6" data-step="details">
            @if ($applicantId)<x-alt.alert type="info">You are registering an accepted application. Check the details, then continue.</x-alt.alert>@endif

            <x-alt.card title="The learner">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-alt.field.input name="first_name" label="First name" wire:model="form.first_name" required />
                    <x-alt.field.input name="middle_name" label="Middle name" wire:model="form.middle_name" />
                    <x-alt.field.input name="last_name" label="Family name" wire:model="form.last_name" required />
                    <x-alt.field.input name="preferred_name" label="Name the learner is called (optional)" wire:model="form.preferred_name" />
                    <x-alt.field.date name="date_of_birth" label="Date of birth" wire:model="form.date_of_birth" :max="$today" required help="There is no age limit: older learners are always welcome." />
                    <x-alt.field.select name="sex" label="Sex (optional)" :options="['female' => 'Female', 'male' => 'Male']" placeholder="Not recorded" wire:model="form.sex" />
                    <x-alt.field.date name="admitted_on" label="Admission date at your school" wire:model="form.admitted_on" required help="The year of this date is part of the Student ID." />
                    <x-alt.field.textarea name="variations" label="Other names the learner is known by (optional)" wire:model="form.variations" rows="2" help="One per line, for example a name used at a previous school." />
                </div>
            </x-alt.card>

            <x-alt.card title="Anything the family brought">
                <p class="mb-3 text-sm text-ink-muted">These help us find the learner if they were registered at another AfroLandTech school. Leave empty what you do not have.</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-alt.field.input name="learner_id" label="AfroLandTech Learner ID" wire:model="form.learner_id" help="Looks like ALT-2026-00000001. Only if the family shows it." />
                    <x-alt.field.input name="previous_school.school_name" label="Previous school name" wire:model="form.previous_school.school_name" />
                    <x-alt.field.input name="previous_school.school_code" label="Previous school code" wire:model="form.previous_school.school_code" help="8 digits, if known." />
                    <x-alt.field.input name="previous_school.student_id" label="Previous Student ID" wire:model="form.previous_school.student_id" help="For example 06-01-0001-24-0012." />
                    <x-alt.field.input name="previous_school.class" label="Previous class or grade" wire:model="form.previous_school.class" />
                </div>
                <div class="mt-4 flex flex-col gap-3">
                    <h3 class="text-sm font-semibold">Other identifiers (optional)</h3>
                    <p class="text-sm text-ink-muted">For example an examination candidate number. Never required.</p>
                    @foreach ($form['external_ids'] as $i => $row)
                        <div class="grid gap-3 sm:grid-cols-2" wire:key="ext-{{ $i }}">
                            <x-alt.field.input name="external_ids.{{ $i }}.authority" label="Issued by" wire:model="form.external_ids.{{ $i }}.authority" />
                            <x-alt.field.input name="external_ids.{{ $i }}.number" label="Number" wire:model="form.external_ids.{{ $i }}.number" />
                        </div>
                    @endforeach
                    @error('external_ids')<p class="text-sm text-danger-fg">{{ $message }}</p>@enderror
                    <div><x-alt.button variant="secondary" icon="plus" wire:click="addExternalRow">Add an identifier</x-alt.button></div>
                </div>
            </x-alt.card>

            <x-alt.card title="Parents and guardians">
                <div class="flex flex-col gap-6">
                    @foreach ($form['guardians'] as $i => $row)
                        <fieldset class="grid gap-3 sm:grid-cols-2" wire:key="guardian-{{ $i }}" data-guardian-row="{{ $i }}">
                            <legend class="mb-2 text-sm font-semibold">Guardian {{ $i + 1 }}</legend>
                            <x-alt.field.input name="guardians.{{ $i }}.first_name" label="First name" wire:model="form.guardians.{{ $i }}.first_name" />
                            <x-alt.field.input name="guardians.{{ $i }}.last_name" label="Family name" wire:model="form.guardians.{{ $i }}.last_name" />
                            <x-alt.field.input name="guardians.{{ $i }}.phone" label="Phone" type="tel" wire:model="form.guardians.{{ $i }}.phone" help="For example 0770 123 456." />
                            <x-alt.field.select name="guardians.{{ $i }}.relationship" label="Relationship" :options="$relationships" wire:model="form.guardians.{{ $i }}.relationship" />
                            <x-alt.field.checkbox name="guardians.{{ $i }}.primary" label="Main contact" wire:model="form.guardians.{{ $i }}.primary" />
                        </fieldset>
                    @endforeach
                    @error('guardians')<p class="text-sm text-danger-fg">{{ $message }}</p>@enderror
                    <div><x-alt.button variant="secondary" icon="plus" wire:click="addGuardianRow">Add another guardian</x-alt.button></div>
                </div>
            </x-alt.card>

            @if ($fields->isNotEmpty())
                <x-alt.card title="More details your school collects">
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach ($fields as $field)
                            @include('students::partials.custom-field', ['field' => $field, 'model' => 'form.custom.'.$field->key])
                        @endforeach
                    </div>
                </x-alt.card>
            @endif

            <div><x-alt.button type="submit" icon="search">Check identity</x-alt.button></div>
        </form>
    @elseif ($step === 'confirm')
        <div class="flex flex-col gap-6" data-step="confirm">
            <x-alt.card title="{{ $form['first_name'] }} {{ $form['last_name'] }}, born {{ $form['date_of_birth'] }}">
                <x-slot:actions><x-alt.button variant="secondary" icon="pencil" wire:click="edit">Change details</x-alt.button></x-slot:actions>
                <x-alt.alert type="info">
                    <strong>Why we ask you to confirm.</strong> Many learners share a name or a birthday. A similar name or the same date of birth is
                    <strong>never</strong> enough to decide that two records are the same learner. Choose an existing learner only when the family shows the
                    Learner ID, a transfer reference, or a document you can verify.
                </x-alt.alert>
            </x-alt.card>

            @if ($ownRecords !== [])
                <x-alt.card title="Already in your school?" data-own-records>
                    <p class="mb-3 text-sm">These records in your own school look similar. If one of them is this learner, open it instead of registering again. A learner returning to your school keeps the same Student ID.</p>
                    <ul class="flex flex-col gap-2 text-sm">
                        @foreach ($ownRecords as $own)
                            <li class="rounded-md border border-line p-3" data-own-record>
                                <strong>{{ $own['name'] }}</strong> — {{ $own['type'] === 'student' ? 'Student '.$own['studentId'] : 'Application' }} ({{ $own['status'] }}). {{ $own['reason'] }}.
                                @if ($own['type'] === 'student')<a class="ml-1 text-brand-700 underline" href="{{ route('school.students.show', $own['id']) }}">Open the record</a>@endif
                            </li>
                        @endforeach
                    </ul>
                </x-alt.card>
            @endif

            <x-alt.card title="{{ $candidates === [] ? 'No likely match in the network' : 'Possible matches in the network' }}" data-candidates>
                @if ($candidates === [])
                    <p class="text-sm">No learner in the AfroLandTech network matches these details. A new Learner ID will be created.</p>
                @else
                    <p class="mb-3 text-sm">For privacy you see only initials, the year of birth and the most recent school. Choose one only if you have verified it.</p>
                    <div class="flex flex-col gap-3" role="radiogroup" aria-label="Which learner is this?">
                        @foreach ($candidates as $c)
                            <label class="flex cursor-pointer items-start gap-3 rounded-md border border-line p-3" data-candidate="{{ $c['strength'] }}">
                                <input type="radio" name="choice" value="{{ $c['reference'] }}" wire:model.live="choice" class="mt-1" />
                                <span class="text-sm"><strong>{{ $c['initials'] }}</strong>, born {{ $c['birth_year'] }}@if ($c['school']), last at {{ $c['school'] }}@endif
                                    <x-alt.badge :status="$c['strength'] === 'reference' ? 'info' : 'warning'">{{ $c['strength_label'] }}</x-alt.badge>
                                    <span class="block text-ink-muted">{{ implode('; ', $c['reasons']) }}.</span>
                                    @if ($c['here'])<span class="block text-warning-fg">Already has a record at your school: open it from the list above instead.</span>@endif
                                </span>
                            </label>
                        @endforeach
                        <label class="flex cursor-pointer items-start gap-3 rounded-md border border-line p-3" data-candidate="new">
                            <input type="radio" name="choice" value="new" wire:model.live="choice" class="mt-1" />
                            <span class="text-sm"><strong>This is a new learner</strong> — none of these is the same person. We will ask AfroLandTech to double-check the similar records.</span>
                        </label>
                    </div>
                    @error('choice')<p class="mt-2 text-sm text-danger-fg">{{ $message }}</p>@enderror
                @endif

                @if ($choice !== '' && $choice !== 'new')
                    <div class="mt-4 flex flex-col gap-3" data-verify>
                        <x-alt.field.select name="method" label="How did you verify it is the same learner?" :options="$methods" wire:model.live="method" required />
                        @if ($method === 'learner_id_presented')
                            <x-alt.field.input name="presented" label="The Learner ID you were shown" wire:model="presented" required />
                        @endif
                        <x-alt.field.textarea name="note" label="What you checked" wire:model="note" rows="2" required help="For example: report card from the previous school, number 1234." />
                        <x-alt.field.checkbox name="confirmed" label="I have checked the evidence and this is the same learner." wire:model="confirmed" />
                    </div>
                @elseif ($choice === 'new' && $candidates !== [])
                    <div class="mt-4"><x-alt.field.checkbox name="confirmedNew" label="I checked the possible matches. None of them is this learner." wire:model="confirmedNew" /></div>
                @endif

                <div class="mt-4"><x-alt.button icon="check" wire:click="register" :disabled="$choice === ''">Register the learner</x-alt.button></div>
            </x-alt.card>
        </div>
    @else
        <x-alt.card title="{{ $issued['name'] ?? '' }} is registered" data-step="done">
            <dl class="grid gap-x-4 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]">
                <dt class="font-semibold">AfroLandTech Learner ID</dt><dd class="font-mono" data-learner-id>{{ $issued['learner_id'] ?? '' }}</dd>
                <dt class="font-semibold">Student ID</dt><dd class="font-mono" data-student-id>{{ $issued['student_id'] ?? '' }}</dd>
            </dl>
            <p class="mt-3 text-sm text-ink-muted">Give the Learner ID to the family. It stays the same if the learner moves to another AfroLandTech school.</p>
            <div class="mt-4 flex flex-wrap gap-2">
                @if ($registeredId)<x-alt.button :href="route('school.students.show', $registeredId)" icon="user">Open the record</x-alt.button>@endif
                <x-alt.button variant="secondary" icon="user-plus" wire:click="another">Register another learner</x-alt.button>
            </div>
        </x-alt.card>
    @endif
</div>

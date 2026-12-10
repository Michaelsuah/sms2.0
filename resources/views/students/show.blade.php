<div>
    <x-alt.page-header :title="$student->fullName()" :description="'Student ID '.$student->student_id.' · Learner ID '.$student->learner_id"
        :breadcrumbs="[['Students', route('school.students.index')], [$student->fullName(), null]]" />
    @if ($notice)<x-alt.alert type="success" class="mb-4" data-notice>{{ $notice }}</x-alt.alert>@endif
    @error('form')<x-alt.alert type="danger" class="mb-4" data-form-error>{{ $message }}</x-alt.alert>@enderror
    @if ($readOnly)
        <x-alt.alert type="warning" class="mb-4" data-read-only>This learner is {{ $student->status->label() }}. The record is kept and can be read, but not changed, until the learner is re-enrolled.</x-alt.alert>
    @endif

    <div class="grid gap-6 lg:grid-cols-[2fr_1fr]">
        <div class="flex flex-col gap-6">
            <x-alt.card title="Details" data-section="details">
                <form wire:submit="saveDetails" class="grid gap-4 sm:grid-cols-2">
                    <x-alt.field.input name="details.first_name" label="First name" wire:model="details.first_name" required />
                    <x-alt.field.input name="details.middle_name" label="Middle name" wire:model="details.middle_name" />
                    <x-alt.field.input name="details.last_name" label="Family name" wire:model="details.last_name" required />
                    <x-alt.field.input name="details.preferred_name" label="Name the learner is called" wire:model="details.preferred_name" />
                    @unless ($limited)
                        <x-alt.field.date name="details.date_of_birth" label="Date of birth" wire:model="details.date_of_birth" required />
                        <x-alt.field.select name="details.sex" label="Sex" :options="['female' => 'Female', 'male' => 'Male']" placeholder="Not recorded" wire:model="details.sex" />
                    @endunless
                    @if ($canEdit && ! $readOnly)<div class="sm:col-span-2"><x-alt.button type="submit" icon="save">Save details</x-alt.button></div>@endif
                </form>
                <p class="mt-3 text-sm text-ink-muted">These are your school's records. To correct the learner's AfroLandTech identity (name, date of birth), use "Ask AfroLandTech" below.</p>
            </x-alt.card>

            @if ($limited)
                <x-alt.alert type="info" data-limited-record>You see this learner because you teach or sponsor their class. Guardian contacts and other private details are kept by the school office.</x-alt.alert>
            @endif
            @if (! $limited && $fields->isNotEmpty())
                <x-alt.card title="More details" data-section="custom">
                    <form wire:submit="saveCustom" class="grid gap-4 sm:grid-cols-2">
                        @foreach ($fields as $field)
                            @include('students::partials.custom-field', ['field' => $field, 'model' => 'custom.'.$field->key])
                        @endforeach
                        @if ($canEdit && ! $readOnly)<div class="sm:col-span-2"><x-alt.button type="submit" icon="save">Save</x-alt.button></div>@endif
                    </form>
                </x-alt.card>
            @endif

            @unless ($limited)
            <x-alt.card title="Parents and guardians" data-section="guardians">
                @if ($student->guardians->isEmpty())<p class="text-sm">No guardian is linked yet.</p>@endif
                <ul class="flex flex-col gap-2 text-sm">
                    @foreach ($student->guardians as $g)
                        <li class="rounded-md border border-line p-3" data-guardian>
                            <strong>{{ $g->fullName() }}</strong> — {{ $relationships[$g->pivot->relationship] ?? $g->pivot->relationship }}, {{ $g->phone }}
                            @if ($g->pivot->is_primary)<x-alt.badge status="info">Main contact</x-alt.badge>@endif
                            @if ($canEdit && ! $readOnly)
                                <div class="mt-2 flex flex-wrap gap-2">
                                    @unless ($g->pivot->is_primary)<x-alt.button size="sm" variant="secondary" wire:click="makePrimary('{{ $g->id }}')">Make main contact</x-alt.button>@endunless
                                    <x-alt.button size="sm" variant="ghost" icon="x" wire:click="unlinkGuardian('{{ $g->id }}')">Unlink</x-alt.button>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if ($canEdit && ! $readOnly)
                    <x-alt.field.input name="unlink_reason" label="Reason for unlinking (needed to unlink)" wire:model="unlink_reason" />
                    <form wire:submit="addGuardian" class="mt-4 grid gap-3 sm:grid-cols-2" data-add-guardian>
                        <h3 class="text-sm font-semibold sm:col-span-2">Link a guardian</h3>
                        <x-alt.field.input name="guardian.first_name" label="First name" wire:model="guardian.first_name" required />
                        <x-alt.field.input name="guardian.last_name" label="Family name" wire:model="guardian.last_name" required />
                        <x-alt.field.input name="guardian.phone" label="Phone" type="tel" wire:model="guardian.phone" required help="For example 0770 123 456." />
                        <x-alt.field.select name="guardian.relationship" label="Relationship" :options="$relationships" wire:model="guardian.relationship" required />
                        <x-alt.field.checkbox name="guardian.primary" label="Main contact" wire:model="guardian.primary" />
                        <div class="sm:col-span-2"><x-alt.button type="submit" icon="user-plus">Link guardian</x-alt.button></div>
                    </form>
                @endif
            </x-alt.card>

            <x-alt.card title="Previous schools" data-section="previous">
                @forelse ($student->previousSchools as $p)
                    <p class="text-sm" data-previous-school>{{ $p->school_name }}@if ($p->school_code) ({{ $p->school_code }})@endif @if ($p->previous_student_id) — Student ID {{ $p->previous_student_id }}@endif @if ($p->previous_class) — {{ $p->previous_class }}@endif</p>
                @empty
                    <p class="text-sm">None recorded.</p>
                @endforelse
                @if ($canEdit && ! $readOnly)
                    <form wire:submit="addPreviousSchool" class="mt-4 grid gap-3 sm:grid-cols-2">
                        <x-alt.field.input name="previous_school.school_name" label="School name" wire:model="previous_school.school_name" required />
                        <x-alt.field.input name="previous_school.school_code" label="School code (8 digits, if known)" wire:model="previous_school.school_code" />
                        <x-alt.field.input name="previous_school.student_id" label="Student ID there" wire:model="previous_school.student_id" />
                        <x-alt.field.input name="previous_school.class" label="Class or grade" wire:model="previous_school.class" />
                        <x-alt.field.date name="previous_school.admitted_on" label="Admitted" wire:model="previous_school.admitted_on" />
                        <x-alt.field.date name="previous_school.departed_on" label="Left" wire:model="previous_school.departed_on" />
                        <div class="sm:col-span-2"><x-alt.button type="submit" icon="plus" variant="secondary">Add previous school</x-alt.button></div>
                    </form>
                @endif
            </x-alt.card>

            <x-alt.card title="History" data-section="history">
                <ol class="flex flex-col gap-1 text-sm">
                    @foreach ($student->statusHistory->sortByDesc('created_at') as $h)
                        <li data-status-history>{{ $h->effective_on->format('j M Y') }} — {{ $h->to_status->label() }}@if ($h->reason): {{ $h->reason }}@endif</li>
                    @endforeach
                </ol>
            </x-alt.card>
            @endunless
        </div>

        <div class="flex flex-col gap-6">
            <x-alt.card title="Identity" data-section="identity">
                <dl class="grid gap-y-2 text-sm">
                    <dt class="font-semibold">AfroLandTech Learner ID</dt><dd class="font-mono" data-learner-id>{{ $student->learner_id }}</dd>
                    <dt class="font-semibold">Student ID</dt><dd class="font-mono" data-student-id>{{ $student->student_id }}</dd>
                    <dt class="font-semibold">Admitted</dt><dd>{{ $student->admitted_on->format('j M Y') }}</dd>
                    <dt class="font-semibold">Status</dt><dd><x-alt.badge :status="$readOnly ? 'neutral' : 'success'">{{ $student->status->label() }}</x-alt.badge></dd>
                    @unless ($limited)<dt class="font-semibold">Age today</dt><dd>{{ $age }}</dd>@endunless
                    <dt class="font-semibold">Class</dt><dd data-student-class>{{ $enrolments->firstWhere('effective_to', null)?->class ?? 'Not enrolled in a class' }}</dd>
                </dl>
                @unless ($limited)
                    @if ($enrolments->isNotEmpty())
                        <h3 class="mt-3 text-sm font-semibold">Enrolment history</h3>
                        <ul class="text-sm" data-enrolment-history>@foreach ($enrolments as $e)<li>{{ $e->year }}: {{ $e->class }} ({{ $e->status }})</li>@endforeach</ul>
                    @endif
                @endunless
                @php($externals = $limited ? collect() : $student->identifiers->where('kind', 'external'))
                @if ($externals->isNotEmpty())
                    <h3 class="mt-3 text-sm font-semibold">Other identifiers</h3>
                    <ul class="text-sm">@foreach ($externals as $e)<li>{{ $e->authority }}: {{ $e->value }}</li>@endforeach</ul>
                @endif
                @if ($canEdit && ! $readOnly)
                    <form wire:submit="addExternal" class="mt-3 flex flex-col gap-2">
                        <x-alt.field.input name="external.authority" label="Issued by" wire:model="external.authority" />
                        <x-alt.field.input name="external.number" label="Number" wire:model="external.number" />
                        <x-alt.field.select name="external.method" label="How it was checked" :options="$externalMethods" wire:model="external.method" />
                        @error('external')<p class="text-sm text-danger-fg">{{ $message }}</p>@enderror
                        <div><x-alt.button type="submit" size="sm" variant="secondary" icon="plus">Add identifier</x-alt.button></div>
                    </form>
                @endif
            </x-alt.card>

            <x-alt.card title="Photo" data-section="photo">
                @if ($photoUrl)<img src="{{ $photoUrl }}" alt="Photo of {{ $student->fullName() }}" class="mb-3 max-h-48 rounded-md" />@else<p class="mb-3 text-sm">No photo.</p>@endif
                @if ($canEdit && ! $readOnly)
                    <form wire:submit="uploadPhoto" class="flex flex-col gap-2">
                        <x-alt.field.file name="photo" label="Choose a photo" :accept="['jpg', 'png']" :max-kb="2048" wire:model="photo" />
                        <div><x-alt.button type="submit" size="sm" icon="upload">Save photo</x-alt.button></div>
                    </form>
                @endif
            </x-alt.card>

            @if (($canEdit || $canRegister) && $nextStatuses !== [])
                <x-alt.card title="What happened?" data-section="lifecycle">
                    <form wire:submit="changeStatus" class="flex flex-col gap-3">
                        <x-alt.field.select name="status_to" label="New status" :options="$nextStatuses" wire:model.live="status_to" required />
                        @if ($status_to === 'enrolled')
                            <x-alt.field.select name="status_academic_year" label="Academic year" :options="$years" wire:model="status_academic_year" required />
                        @endif
                        <x-alt.field.date name="status_effective_on" label="Date" wire:model="status_effective_on" help="Leave empty for today." />
                        <x-alt.field.textarea name="status_reason" label="Reason" wire:model="status_reason" rows="2" :required="in_array($status_to, ['withdrawn', 're_enrolled'], true)" />
                        @if ($status_to === 'withdrawn')<p class="text-sm text-ink-muted">Withdrawing keeps the whole record. Nothing is deleted.</p>@endif
                        <div><x-alt.button type="submit" icon="check">Save</x-alt.button></div>
                    </form>
                </x-alt.card>
            @endif

            @if ($canEdit)
                <x-alt.card title="Ask AfroLandTech" data-section="identity-request">
                    <p class="mb-3 text-sm">Only AfroLandTech can change a Learner ID record. Two people there check every request.</p>
                    <form wire:submit="requestIdentityChange" class="flex flex-col gap-3">
                        <x-alt.field.select name="id_kind" label="What do you need?" :options="['correction' => 'Correct the name, date of birth or sex', 'duplicate' => 'This learner may have two Learner IDs']" wire:model.live="id_kind" />
                        @if ($id_kind === 'correction')
                            <x-alt.field.input name="id_after.first_name" label="Correct first name" wire:model="id_after.first_name" />
                            <x-alt.field.input name="id_after.middle_name" label="Correct middle name" wire:model="id_after.middle_name" />
                            <x-alt.field.input name="id_after.last_name" label="Correct family name" wire:model="id_after.last_name" />
                            <x-alt.field.date name="id_after.date_of_birth" label="Correct date of birth" wire:model="id_after.date_of_birth" />
                            <x-alt.field.select name="id_after.sex" label="Sex" :options="['female' => 'Female', 'male' => 'Male']" placeholder="Not recorded" wire:model="id_after.sex" />
                        @else
                            <x-alt.field.input name="id_other" label="The other Learner ID, if the family showed it" wire:model="id_other" />
                        @endif
                        <x-alt.field.textarea name="id_reason" label="Why" wire:model="id_reason" rows="2" required />
                        <x-alt.field.textarea name="id_evidence" label="Evidence you saw" wire:model="id_evidence" rows="2" required help="Which document, its number, who checked it." />
                        @foreach (['id_first_name', 'id_middle_name', 'id_last_name', 'id_date_of_birth', 'id_sex', 'id_after'] as $key)
                            @error($key)<p class="text-sm text-danger-fg">{{ $message }}</p>@enderror
                        @endforeach
                        <div><x-alt.button type="submit" icon="send" variant="secondary">Send request</x-alt.button></div>
                    </form>
                </x-alt.card>
            @endif
        </div>
    </div>
</div>

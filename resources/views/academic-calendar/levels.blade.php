<div>
    <x-alt.page-header title="Levels and curriculum" description="The levels your school teaches, how each is graded, and the subjects of each curriculum version." />
    @include('academic-calendar::partials.nav', ['current' => 'levels'])
    @if ($notice)<x-alt.alert type="success" class="mb-4">{{ $notice }}</x-alt.alert>@endif
    @error('form')<x-alt.alert type="danger" class="mb-4" data-form-error>{{ $message }}</x-alt.alert>@enderror
    <x-alt.alert type="info" class="mb-4" data-no-national-curriculum>
        <strong>No national curriculum is built in.</strong> You enter your own subjects. A curriculum change applies only to future years; past results keep the curriculum they were made under.
    </x-alt.alert>

    @if ($levels->isEmpty())
        <x-alt.empty-state title="No levels yet" description="Add the levels your school teaches below." icon="layers" />
    @endif

    <div class="flex flex-col gap-4" data-levels>
        @foreach ($levels as $level)
            <x-alt.card :title="$level->name" :description="$level->catalogName()" data-level="{{ $level->name }}">
                <x-slot:actions>
                    @if ($level->retired_at)<x-alt.badge status="neutral">No longer offered</x-alt.badge>@endif
                    <x-alt.badge :status="$level->grading_model->value === 'descriptive' ? 'info' : 'neutral'" :icon="$level->grading_model->value === 'descriptive' ? 'message-square-text' : 'hash'">{{ $level->grading_model->value === 'descriptive' ? 'Descriptive grading' : 'Numeric grading' }}</x-alt.badge>
                </x-slot:actions>

                @if ($edit_id === $level->id)
                    <form wire:submit="updateLevel" class="mb-3 grid gap-3 sm:grid-cols-2" novalidate>
                        <x-alt.field.input name="edit_name" label="Name" wire:model="edit_name" required />
                        <x-alt.field.select name="edit_grading_model" label="Grading" wire:model="edit_grading_model" :options="$gradingModels" required />
                        <div class="sm:col-span-2"><x-alt.button type="submit" icon="check">Save level</x-alt.button></div>
                    </form>
                @endif

                <dl class="mb-3 grid gap-x-4 gap-y-1 text-sm sm:grid-cols-[14rem_1fr]">
                    <dt class="font-semibold">Promotion rules</dt><dd>{{ $level->promotion_rule_set_ref ? 'Set' : 'Not set yet — set with grading and promotion rules' }}</dd>
                    <dt class="font-semibold">Graduation requirements</dt><dd>{{ $level->graduation_requirement_set_ref ? 'Set' : 'Not set yet — set with grading and promotion rules' }}</dd>
                </dl>

                <h3 class="mb-2 font-semibold">Curriculum versions</h3>
                @if ($level->curricula->isEmpty())
                    <p class="mb-2 text-sm text-ink-muted">None yet.</p>
                @else
                    <ul class="mb-2 flex flex-col gap-2 text-sm">
                        @foreach ($level->curricula->sortByDesc(fn ($c) => $c->effectiveYear->starts_on) as $c)
                            <li class="rounded-control border border-line p-2" data-curriculum="{{ $c->name }}">
                                <span class="font-semibold">{{ $c->name }}</span> · from {{ $c->effectiveYear->label }}
                                <span class="block text-ink-muted">{{ $c->subjects->map(fn ($s) => $s->name.' ('.$s->status->label().')')->implode(', ') ?: 'No subjects listed' }}</span>
                                @if ($writable)
                                    <span class="mt-1 flex flex-wrap gap-2">
                                        <x-alt.button size="sm" variant="secondary" icon="pencil" wire:click="editCurriculum('{{ $c->id }}')">Change</x-alt.button>
                                        <x-alt.confirm action="deleteCurriculum" :args="[$c->id]" title="Remove this curriculum version?" text="Only possible while every year it applies to has no records yet." confirm-text="Yes, remove" danger variant="secondary" icon="trash-2">Remove</x-alt.confirm>
                                    </span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($writable)
                    <div class="flex flex-wrap gap-2">
                        <x-alt.button size="sm" variant="secondary" icon="plus" wire:click="newCurriculum('{{ $level->id }}')">New curriculum version</x-alt.button>
                        <x-alt.button size="sm" variant="secondary" icon="pencil" wire:click="editLevel('{{ $level->id }}')">Change level</x-alt.button>
                        @if ($level->retired_at)
                            <x-alt.button size="sm" variant="secondary" icon="rotate-ccw" wire:click="restoreLevel('{{ $level->id }}')">Offer again</x-alt.button>
                        @else
                            <x-alt.confirm action="retireLevel" :args="[$level->id]" :title="'Stop offering '.$level->name.'?'" text="If the level was ever used it is kept for history and just hidden from new structures." confirm-text="Yes" variant="secondary" icon="archive">Stop offering</x-alt.confirm>
                        @endif
                    </div>
                @endif

                @if ($curriculum_level === $level->id)
                    <form wire:submit="saveCurriculum" class="mt-4 flex flex-col gap-3 rounded-control border border-line-strong p-3" novalidate data-curriculum-form>
                        <h3 class="font-semibold">{{ $curriculum_id ? 'Change curriculum version' : 'New curriculum version' }}</h3>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <x-alt.field.input name="curriculum_name" label="Name" wire:model="curriculum_name" help="For example: 2027 curriculum." required />
                            @if (! $curriculum_id)
                                <x-alt.field.select name="curriculum_year" label="First year it applies to" wire:model="curriculum_year" :options="$years->pluck('label', 'id')->all()" required />
                            @endif
                        </div>
                        <x-alt.field.textarea name="curriculum_notes" label="Notes (optional)" wire:model="curriculum_notes" rows="2" />
                        <fieldset class="flex flex-col gap-2">
                            <legend class="font-semibold">Subjects</legend>
                            @foreach ($subjects as $i => $s)
                                <div wire:key="subject-{{ $i }}" class="grid gap-2 sm:grid-cols-[8rem_1fr_10rem_auto] sm:items-end">
                                    <x-alt.field.input :name="'subjects.'.$i.'.subject_ref'" label="Code" wire:model="subjects.{{ $i }}.subject_ref" />
                                    <x-alt.field.input :name="'subjects.'.$i.'.name'" label="Subject" wire:model="subjects.{{ $i }}.name" />
                                    <x-alt.field.select :name="'subjects.'.$i.'.status'" label="Core or optional" wire:model="subjects.{{ $i }}.status" :options="$statuses" />
                                    <x-alt.button size="sm" variant="secondary" icon="x" wire:click="removeSubjectRow({{ $i }})" aria-label="Remove subject {{ $i + 1 }}">Remove</x-alt.button>
                                </div>
                            @endforeach
                            <div><x-alt.button size="sm" variant="secondary" icon="plus" wire:click="addSubjectRow">Add a subject</x-alt.button></div>
                        </fieldset>
                        <div class="flex gap-2"><x-alt.button type="submit" icon="check">Save curriculum</x-alt.button><x-alt.button variant="secondary" wire:click="cancelCurriculum">Cancel</x-alt.button></div>
                    </form>
                @endif
            </x-alt.card>
        @endforeach
    </div>

    @if ($writable)
        <x-alt.card title="Add a level" class="mt-6" description="Choose from the AfroLandTech list, then name it as your school does. Levels with different grading can be mixed in one school.">
            <form wire:submit="addLevel" class="grid gap-3 sm:grid-cols-3" novalidate>
                <x-alt.field.select name="catalog_key" label="Level" wire:model.live="catalog_key" :options="$catalog" required />
                <x-alt.field.input name="name" label="Your name for it" wire:model="name" :help="$catalog_key !== '' && isset($catalog[$catalog_key]) ? 'Leave empty to use “'.$catalog[$catalog_key].'”.' : 'Leave empty to use the name from the list.'" />
                <x-alt.field.select name="grading_model" label="Grading" wire:model="grading_model" :options="$gradingModels" required help="Descriptive is usual for early childhood and kindergarten." />
                <div class="sm:col-span-3"><x-alt.button type="submit" icon="plus">Add level</x-alt.button></div>
            </form>
        </x-alt.card>
    @endif
</div>

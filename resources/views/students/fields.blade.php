<div>
    <x-alt.page-header title="Student form fields" description="Add the extra details your school collects about learners and applicants. Name, date of birth and guardians are always on the form." />
    @if ($notice)<x-alt.alert type="success" class="mb-4" data-notice>{{ $notice }}</x-alt.alert>@endif
    @error('form')<x-alt.alert type="danger" class="mb-4" data-form-error>{{ $message }}</x-alt.alert>@enderror

    <div class="mb-4 max-w-sm"><x-alt.field.select name="scope" label="Which form?" :options="$scopes" :placeholder="null" wire:model.live="scope" /></div>

    <div class="grid gap-6 lg:grid-cols-[2fr_1fr]">
        <x-alt.card title="Fields on this form">
            @if ($fields->isEmpty())
                <x-alt.empty-state title="No extra fields" description="This form has only the standard fields." icon="list-checks" />
            @endif
            <ul class="flex flex-col gap-2">
                @foreach ($fields as $field)
                    <li class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-line p-3 text-sm" data-custom-field="{{ $field->key }}">
                        <span><strong>{{ $field->label }}</strong> — {{ $field->type->label() }}
                            <x-alt.badge :status="$field->active ? ($field->required ? 'info' : 'neutral') : 'warning'">{{ $field->active ? ($field->required ? 'Required' : 'Optional') : 'Removed' }}</x-alt.badge></span>
                        @if ($writable)
                            <span class="flex flex-wrap gap-1">
                                @if ($field->active)
                                    <x-alt.button size="sm" variant="ghost" icon="arrow-up" wire:click="move('{{ $field->id }}', -1)"><span class="sr-only">Move up</span></x-alt.button>
                                    <x-alt.button size="sm" variant="ghost" icon="arrow-down" wire:click="move('{{ $field->id }}', 1)"><span class="sr-only">Move down</span></x-alt.button>
                                    <x-alt.button size="sm" variant="secondary" wire:click="toggleRequired('{{ $field->id }}')">{{ $field->required ? 'Make optional' : 'Make required' }}</x-alt.button>
                                    <x-alt.button size="sm" variant="ghost" icon="archive" wire:click="retire('{{ $field->id }}')">Remove</x-alt.button>
                                @else
                                    <x-alt.button size="sm" variant="secondary" icon="rotate-ccw" wire:click="restore('{{ $field->id }}')">Put back</x-alt.button>
                                @endif
                            </span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </x-alt.card>

        @if ($writable)
            <x-alt.card title="Add a field">
                <form wire:submit="add" class="flex flex-col gap-3" data-add-field>
                    <x-alt.field.input name="label" label="Field name" wire:model="label" required help="For example: Religion, Blood group, Bus stop." />
                    <x-alt.field.select name="type" label="Kind of field" :options="$types" :placeholder="null" wire:model.live="type" required />
                    @if (in_array($type, ['select', 'multi_select'], true))
                        <x-alt.field.textarea name="options" label="Choices" wire:model="options" rows="4" required help="One choice per line." />
                    @endif
                    @if (in_array($type, ['text', 'long_text'], true))
                        <x-alt.field.input name="validation.max_length" label="Longest answer (characters, optional)" type="number" wire:model="validation.max_length" />
                    @endif
                    @if ($type === 'number')
                        <x-alt.field.input name="validation.min" label="Lowest value (optional)" type="number" wire:model="validation.min" />
                        <x-alt.field.input name="validation.max" label="Highest value (optional)" type="number" wire:model="validation.max" />
                    @endif
                    @error('validation')<p class="text-sm text-danger-fg">{{ $message }}</p>@enderror
                    <x-alt.field.input name="help_text" label="Help text (optional)" wire:model="help_text" />
                    <x-alt.field.checkbox name="required" label="People must fill this in" wire:model="required" />
                    <div><x-alt.button type="submit" icon="plus">Add field</x-alt.button></div>
                </form>
            </x-alt.card>
        @endif
    </div>

    <x-alt.card title="Student ID numbers" class="mt-6">
        <p class="mb-3 text-sm">Each Student ID ends with a number for the year the learner joined, for example 06-01-0001-26-<strong>0001</strong>. If your school will register more learners in one year than the number allows, make it longer. This changes new Student IDs only; IDs already given never change. It can be made longer but never shorter.</p>
        @if ($writable)
            <form wire:submit="widenStudentIds" class="flex flex-wrap items-end gap-3" data-student-id-width>
                <div class="min-w-64"><x-alt.field.select name="student_id_width" label="Length of the number" :options="$widths" :placeholder="null" wire:model="student_id_width" /></div>
                <x-alt.button type="submit" variant="secondary">Save length</x-alt.button>
            </form>
        @else
            <p class="text-sm" data-student-id-width-readonly>New Student IDs use {{ $student_id_width }} digits.</p>
        @endif
    </x-alt.card>
</div>

<div>
    <x-alt.page-header :title="$structure->name.' — '.$year->label" description="How this school year is divided. Use your school's own words: Semester, Period, Term, Quarter, Turn, Tenue or anything else." />
    @include('academic-calendar::partials.nav', ['current' => 'years'])
    @if ($notice)<x-alt.alert type="success" class="mb-4" data-notice>{{ $notice }}</x-alt.alert>@endif
    @error('form')<x-alt.alert type="danger" class="mb-4" data-form-error>{{ $message }}</x-alt.alert>@enderror

    @if ($locked)
        <x-alt.alert type="info" class="mb-4" data-locked>
            <strong>This structure is locked</strong> (version {{ $structure->version }}){{ $structure->locked_at ? ' because school records already use it' : ' because the year is closed' }}.
            It cannot be edited. If there is a genuine mistake, change the parts below and send a <strong>correction request</strong>: another authorized person must approve it, and both versions are kept.
            To use a different structure, set it up for a future year instead.
        </x-alt.alert>
        @if ($pending)
            <x-alt.alert type="warning" class="mb-4">Correction {{ $pending->reference }} is waiting for approval. <a class="font-semibold underline" href="{{ route('school.academic.corrections') }}" wire:navigate>See corrections</a></x-alt.alert>
        @endif
    @endif

    @php
        $labels = $locked ? ['Names and dates', 'Check and send'] : ['Start', 'How many', 'Names and dates', 'Check and save'];
        $offset = $locked ? 3 : 1;
        $steps = [];
        foreach ($labels as $i => $l) { $n = $i + $offset; $steps[] = ['label' => $l, 'status' => $n < $step ? 'done' : ($n === $step ? 'current' : 'upcoming')]; }
    @endphp
    <x-alt.stepper :steps="$steps" label="Structure builder steps" class="mb-6" />

    @if (! $writable)
        <x-alt.alert type="warning" class="mb-4">Academic Year &amp; Session is read-only for your school.</x-alt.alert>
    @endif

    @if ($step === 1)
        <x-alt.card title="Step 1: How is your year divided?" description="Start from an example and change anything, or start blank. These are examples only; nothing is fixed.">
            <div class="mb-6 grid gap-3 md:grid-cols-3" data-examples>
                @foreach ($examples as $key => $e)
                    <button type="button" wire:click="useExample('{{ $key }}')" class="rounded-control border border-line bg-surface p-3 text-left hover:border-brand-700 focus-visible:outline-2" data-example="{{ $key }}">
                        <span class="block font-semibold">{{ $e['title'] }}</span>
                        <span class="block text-sm text-ink-muted">{{ $e['description'] }}</span>
                    </button>
                @endforeach
            </div>
            <h3 class="mb-2 font-semibold">Or name the levels yourself, from the largest to the smallest</h3>
            <div class="flex flex-col gap-3">
                @foreach ($levels as $i => $l)
                    <div class="flex items-end gap-2">
                        <div class="flex-1"><x-alt.field.input :name="'levels.'.$i" :label="'Level '.($i + 1).($i === count($levels) - 1 ? ' (the periods grades are given for)' : '')" wire:model="levels.{{ $i }}" required /></div>
                        @if (count($levels) > 1)<x-alt.button variant="secondary" icon="x" wire:click="removeLevel({{ $i }})" aria-label="Remove level {{ $i + 1 }}">Remove</x-alt.button>@endif
                    </div>
                @endforeach
            </div>
            <div class="mt-4 flex flex-wrap gap-2">
                @if (count($levels) < 4)<x-alt.button variant="secondary" icon="plus" wire:click="addLevel">Add a level</x-alt.button>@endif
                <x-alt.button icon-right="arrow-right" wire:click="goTo(2)">Next</x-alt.button>
            </div>
        </x-alt.card>
    @elseif ($step === 2)
        <x-alt.card title="Step 2: How many?">
            <div class="flex flex-col gap-4">
                @foreach ($levels as $i => $l)
                    <x-alt.field.input type="number" min="1" max="24" :name="'counts.'.$i" :label="$i === 0 ? 'How many '.$l.'s in the year?' : 'How many '.$l.'s in each '.$levels[$i - 1].'?'" wire:model="counts.{{ $i }}" required />
                @endforeach
                @if (count($levels) > 1)
                    <x-alt.field.checkbox name="continuous" label="Keep counting across the year (for example Periods 1–3, then Periods 4–6)" wire:model="continuous" />
                    <x-alt.field.checkbox name="exams" :label="'Each '.$levels[0].' ends with a final examination'" wire:model="exams" help="A final examination is separate from the periods. You can rename or remove it in the next step." />
                @endif
            </div>
            <div class="mt-4 flex flex-wrap gap-2">
                <x-alt.button variant="secondary" icon="arrow-left" wire:click="goTo(1)">Back</x-alt.button>
                <x-alt.button icon-right="arrow-right" wire:click="generate">Make the list</x-alt.button>
            </div>
        </x-alt.card>
    @elseif ($step === 3)
        <x-alt.card title="{{ $locked ? 'Correct names and dates' : 'Step 3: Names and dates' }}" description="Rename any part. Dates are optional; when you give them they must be inside the year.">
            @if ($locked)
                <div class="mb-4 grid gap-3 sm:grid-cols-2">
                    @foreach ($levels as $i => $l)
                        <x-alt.field.input :name="'levels.'.$i" :label="'Name of level '.($i + 1)" wire:model="levels.{{ $i }}" required />
                    @endforeach
                </div>
            @endif
            @include('academic-calendar::partials.tree-edit', ['nodes' => $tree, 'path' => '', 'depth' => 0])
            <div class="mt-3">
                <x-alt.button size="sm" variant="secondary" icon="plus" wire:click="addPart('')">Add a {{ $levels[0] ?? 'part' }}</x-alt.button>
            </div>
            <div class="mt-4 flex flex-wrap gap-2">
                @unless ($locked)<x-alt.button variant="secondary" icon="arrow-left" wire:click="goTo(2)">Back</x-alt.button>@endunless
                <x-alt.button icon-right="arrow-right" wire:click="goTo(4)">Check</x-alt.button>
            </div>
        </x-alt.card>
    @else
        <x-alt.card title="{{ $locked ? 'Check the correction' : 'Step 4: Check and save' }}">
            <p class="mb-3 font-semibold" data-summary>{{ $summary }}</p>
            <div data-preview>@include('academic-calendar::partials.tree-preview', ['nodes' => $tree, 'levels' => $levels, 'yearLabel' => $year->label])</div>

            @if ($writable && ! $locked)
                <div class="mt-4">
                    <x-alt.field.choice-group name="structure_levels" label="Levels that use this structure" type="checkbox" wire:model="structure_levels" :options="$levelOptions" :selected="$structure_levels" />
                </div>
            @endif

            <div class="mt-4 flex flex-wrap items-end gap-2">
                @if ($writable)
                    <x-alt.button variant="secondary" icon="pencil" wire:click="goTo(3)">Change names and dates</x-alt.button>
                    @if (! $locked)
                        <x-alt.button variant="secondary" icon="rotate-ccw" wire:click="goTo(1)">Start again</x-alt.button>
                        <x-alt.button icon="save" wire:click="save" data-save>Save structure</x-alt.button>
                    @endif
                @endif
            </div>
            @if ($writable && $locked && ! $pending)
                <form wire:submit="requestCorrection" class="mt-4 flex flex-col gap-3" novalidate>
                    <x-alt.field.textarea name="reason" label="What mistake does this correct?" wire:model="reason" rows="3" required help="At least 10 characters. The approver and the audit log will see it." />
                    <div><x-alt.button type="submit" icon="send">Send correction for approval</x-alt.button></div>
                </form>
            @endif
        </x-alt.card>
    @endif
</div>

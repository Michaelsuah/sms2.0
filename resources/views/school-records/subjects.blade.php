<div>
    <x-alt.page-header title="Subjects" description="Your school's subjects and the levels where each is taught. Whether a subject is core or optional is set in each level's curriculum." />
    @include('school-records::partials.nav', ['current' => 'subjects'])
    @include('school-records::partials.messages')
    <x-alt.alert type="info" class="mb-4"><strong>No national curriculum is built in.</strong> You enter your own subjects. The subject code is permanent and is the code used in your curricula.</x-alt.alert>

    @if ($gaps !== [])
        <x-alt.alert type="warning" class="mb-4" data-curriculum-gaps>
            <p class="font-semibold">Subjects in a curriculum for this year that are not in your subject list yet:</p>
            <ul class="mt-1 flex flex-col gap-1">
                @foreach ($gaps as $g)
                    <li>{{ $g['name'] }} (<span class="font-mono">{{ $g['code'] }}</span>) — {{ $g['level'] }}
                        @if ($writable)<x-alt.button size="sm" variant="secondary" wire:click="prefill('{{ $g['code'] }}', @js($g['name']))">Add it</x-alt.button>@endif</li>
                @endforeach
            </ul>
        </x-alt.alert>
    @endif

    <div class="grid gap-4 lg:grid-cols-[2fr_1fr]">
        <x-alt.card title="Subject list">
            <div class="mb-3 max-w-xs"><x-alt.field.select name="year" label="Check curricula of" :options="$years" wire:model.live="year" /></div>
            @if ($subjects->isEmpty())
                <x-alt.empty-state title="No subjects yet" description="Add the subjects your school teaches." icon="book-open" />
            @else
                <ul class="flex flex-col gap-2 text-sm" data-subjects>
                    @foreach ($subjects as $s)
                        <li class="rounded-control border border-line p-2" data-subject="{{ $s->code }}">
                            @if ($edit_id === $s->id)
                                <form wire:submit="update" class="flex flex-col gap-2" novalidate>
                                    <x-alt.field.input name="edit_name" label="Name" wire:model="edit_name" />
                                    <x-alt.field.choice-group name="edit_levels" label="Taught at" type="checkbox" :options="$academicLevels" wire:model="edit_levels" />
                                    <x-alt.button type="submit" size="sm" icon="check">Save</x-alt.button>
                                </form>
                            @else
                                <span class="font-semibold">{{ $s->name }}</span> <span class="font-mono">{{ $s->code }}</span> · {{ implode(', ', $s->levelNames()) }}
                                @if ($s->retired_at)<x-alt.badge>No longer taught</x-alt.badge>@endif
                                @if ($writable)
                                    <span class="mt-1 flex gap-2">
                                        <x-alt.button size="sm" variant="secondary" icon="pencil" wire:click="edit('{{ $s->id }}')">Change</x-alt.button>
                                        <x-alt.button size="sm" variant="secondary" wire:click="retire('{{ $s->id }}', {{ $s->retired_at ? 'false' : 'true' }})">{{ $s->retired_at ? 'Teach again' : 'Stop teaching' }}</x-alt.button>
                                    </span>
                                @endif
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-alt.card>
        @if ($writable)
            <x-alt.card title="Add a subject">
                <form wire:submit="add" class="flex flex-col gap-2" novalidate data-add-subject>
                    <x-alt.field.input name="code" label="Code" wire:model="code" help="For example MATH. It never changes." required />
                    <x-alt.field.input name="name" label="Name" wire:model="name" required />
                    <x-alt.field.choice-group name="levels" label="Taught at" type="checkbox" :options="$academicLevels" wire:model="levels" required />
                    <x-alt.button type="submit" icon="plus">Add subject</x-alt.button>
                </form>
            </x-alt.card>
        @endif
    </div>
</div>

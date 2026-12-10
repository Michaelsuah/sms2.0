<div>
    <x-alt.page-header title="Class Sponsors" description="Each class has one Class Sponsor for the year, who sees all grade sheets and report cards of that class. Assistant Sponsors see only what you grant them. Sponsorship never lets anyone enter or change grades of subjects they do not teach." />
    @include('school-records::partials.nav', ['current' => 'sponsors'])
    @include('school-records::partials.messages')

    <div class="mb-4 grid gap-3 sm:grid-cols-[1fr_auto] sm:items-end">
        <x-alt.field.select name="year" label="Academic year" :options="$years" wire:model.live="year" />
        @if ($writable)
            <x-alt.button variant="secondary" icon="toggle-right" wire:click="toggleMultiple" data-multiple-sponsorships="{{ $multiple ? 'on' : 'off' }}">
                {{ $multiple ? 'A teacher may sponsor several classes: on' : 'A teacher may sponsor several classes: off' }}
            </x-alt.button>
        @endif
    </div>

    @if (count($unsponsored) > 0)
        <x-alt.alert type="warning" class="mb-4" data-unsponsored>{{ count($unsponsored) }} {{ count($unsponsored) === 1 ? 'class has' : 'classes have' }} no active Class Sponsor. Until one is assigned, class-wide reporting rests with administrators and any Assistant Sponsor you authorize.</x-alt.alert>
    @endif

    @if ($sections->isEmpty())
        <x-alt.empty-state title="No classes for this year" description="Add the classes of the year first." icon="school" />
    @endif

    <div class="flex flex-col gap-4">
        @foreach ($sections as $s)
            @php
                $rows = $assignments[$s->id] ?? collect();
                $primary = $rows->first(fn ($a) => $a->type->value === 'primary' && $a->effective_to === null);
                $assistants = $rows->filter(fn ($a) => $a->type->value === 'assistant' && $a->effective_to === null);
                $history = $rows->whereNotNull('effective_to');
            @endphp
            <x-alt.card :title="$s->name" :description="$s->level->name" data-sponsor-section="{{ $s->name }}">
                <x-slot:actions>
                    @if (in_array($s->id, $unsponsored, true))<x-alt.badge status="warning" icon="triangle-alert">No Class Sponsor</x-alt.badge>@endif
                </x-slot:actions>
                <p class="mb-2 text-sm"><span class="font-semibold">Class Sponsor:</span> {{ $primary ? $primary->staff->fullName().' (from '.$primary->effective_from->toDateString().')' : 'none' }}</p>
                @if ($writable)
                    <div class="mb-3 flex flex-wrap gap-2">
                        @if ($primary)
                            <x-alt.button size="sm" variant="secondary" wire:click="open('{{ $s->id }}', 'change')">Change sponsor</x-alt.button>
                            <x-alt.button size="sm" variant="secondary" wire:click="open('{{ $s->id }}', 'end:{{ $primary->id }}')">End sponsorship</x-alt.button>
                        @else
                            <x-alt.button size="sm" wire:click="open('{{ $s->id }}', 'primary')">Assign Class Sponsor</x-alt.button>
                        @endif
                        <x-alt.button size="sm" variant="secondary" icon="user-plus" wire:click="open('{{ $s->id }}', 'assistant')">Add Assistant Sponsor</x-alt.button>
                    </div>
                @endif

                @foreach ($assistants as $a)
                    <div class="mb-3 rounded-control border border-line p-2 text-sm" data-assistant="{{ $a->staff->employee_number }}">
                        <p><span class="font-semibold">Assistant Sponsor:</span> {{ $a->staff->fullName() }} (from {{ $a->effective_from->toDateString() }})
                            @if ($writable)<x-alt.button size="sm" variant="secondary" wire:click="open('{{ $s->id }}', 'end:{{ $a->id }}')">End</x-alt.button>
                                <x-alt.button size="sm" variant="secondary" icon="key-round" wire:click="open('{{ $s->id }}', 'grants:{{ $a->id }}')">Permissions</x-alt.button>@endif</p>
                        <p class="text-ink-muted">Granted: {{ $a->grants->map(fn ($g) => $reports[$g->report_type].' — '.$g->action)->implode('; ') ?: 'nothing yet' }}</p>
                        @if ($section === $s->id && $mode === 'grants:'.$a->id)
                            <div class="mt-2" data-grants-form>
                                <x-alt.field.input name="reason" label="Reason (needed for every change)" wire:model="reason" />
                                <table class="mt-2 w-full text-left text-sm">
                                    <caption class="sr-only">Report permissions of {{ $a->staff->fullName() }}</caption>
                                    <thead><tr><th scope="col" class="py-1">Report</th>@foreach ($actions as $action)<th scope="col" class="py-1 capitalize">{{ $action }}</th>@endforeach</tr></thead>
                                    <tbody>
                                        @foreach ($reports as $key => $label)
                                            <tr class="border-t border-line"><th scope="row" class="py-1 font-normal">{{ $label }}</th>
                                                @foreach ($actions as $action)
                                                    @php $on = $a->grants->contains(fn ($g) => $g->report_type === $key && $g->action === $action); @endphp
                                                    <td class="py-1"><button type="button" class="min-h-11 min-w-11 rounded-control border border-line px-2" aria-pressed="{{ $on ? 'true' : 'false' }}"
                                                        aria-label="{{ ($on ? 'Remove ' : 'Grant ').$action.' for '.$label }}" data-grant="{{ $key }}.{{ $action }}"
                                                        wire:click="toggleGrant('{{ $a->id }}', '{{ $key }}', '{{ $action }}')">{{ $on ? 'Granted' : 'No' }}</button></td>
                                                @endforeach
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                @endforeach

                @if ($section === $s->id && $mode !== '' && ! str_starts_with($mode, 'grants:'))
                    <form wire:submit="submit" class="grid gap-2 rounded-control border border-line-strong p-3 sm:grid-cols-3 sm:items-end" novalidate data-sponsor-form>
                        @unless (str_starts_with($mode, 'end:'))
                            <x-alt.field.select name="staff_id" :label="$mode === 'assistant' ? 'Assistant Sponsor' : 'Class Sponsor'" :options="$teachers" wire:model="staff_id" help="Only teachers (staff with a teaching role) are listed." required />
                        @endunless
                        <x-alt.field.date name="effective_from" :label="str_starts_with($mode, 'end:') ? 'Last day' : 'From'" wire:model="effective_from" required />
                        <x-alt.field.input name="reason" label="Reason" wire:model="reason" required />
                        <div class="flex gap-2 sm:col-span-3"><x-alt.button type="submit" icon="check">Save</x-alt.button><x-alt.button variant="secondary" wire:click="$set('mode', '')">Cancel</x-alt.button></div>
                    </form>
                @endif

                @if ($history->isNotEmpty())
                    <details class="mt-2 text-sm"><summary class="cursor-pointer">History</summary>
                        <ul class="mt-1 flex flex-col gap-1" data-sponsor-history>
                            @foreach ($history as $h)
                                <li>{{ $h->type->label() }}: {{ $h->staff->fullName() }}, {{ $h->effective_from->toDateString() }} to {{ $h->effective_to?->toDateString() }} — {{ $h->end_reason }}</li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </x-alt.card>
        @endforeach
    </div>
</div>

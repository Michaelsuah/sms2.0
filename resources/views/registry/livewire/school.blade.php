<div>
    <x-alt.page-header :title="$school->name" :description="'School code '.$school->code.' (permanent public identifier)'"
        :breadcrumbs="[['Schools', route('platform.registry.schools')], [$school->name, null]]" />
    @include('registry::partials.messages')
    <p class="mb-4">@include('registry::partials.status', ['status' => $school->status])</p>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-alt.card title="Codes">
                <dl class="grid gap-3 sm:grid-cols-2">
                    <div><dt class="text-sm text-ink-muted">School code</dt><dd class="font-mono text-lg">{{ $school->code }}</dd></div>
                    <div><dt class="text-sm text-ink-muted">Student ID prefix (§10.2.2)</dt><dd class="font-mono text-lg">{{ $prefix }}-YY-NNNN</dd></div>
                    <div><dt class="text-sm text-ink-muted">Registered in (code prefix, never changes)</dt><dd>{{ $school->registrationDistrict->code }} {{ $school->registrationDistrict->name }}, {{ $school->registrationDistrict->county->name }} County</dd></div>
                    <div><dt class="text-sm text-ink-muted">Current administrative district</dt><dd>{{ $current ? $current->code.' '.$current->name : '—' }}</dd></div>
                </dl>
            </x-alt.card>
            <x-alt.card title="District history" description="Every administrative district of this school, with dates (D-39). Reports use the district that applied on their date.">
                <ol class="space-y-3" aria-label="District history">
                    @foreach ($history as $h)
                        <li class="rounded-control border border-line p-3" wire:key="h-{{ $h->id }}">
                            <p class="font-semibold">{{ $h->district->code }} {{ $h->district->name }} ({{ $h->district->county->name }} County)</p>
                            <p class="text-sm">From {{ $h->effective_from->toDateString() }} {{ $h->effective_to ? 'to '.$h->effective_to->toDateString() : '— current' }}</p>
                            <p class="text-sm text-ink-muted">Reason: {{ $h->reason }}@if ($h->supporting_reference) · Reference: {{ $h->supporting_reference }}@endif</p>
                        </li>
                    @endforeach
                </ol>
            </x-alt.card>
        </div>
        <div class="space-y-6">
            <x-alt.card title="Change the administrative district" description="For redistricting, merges and splits. The school code and issued Student IDs never change.">
                <form wire:submit="reassign" class="space-y-3">
                    <x-alt.field.select name="toDistrict" label="New district" wire:model="toDistrict" :options="$districts" required />
                    <x-alt.field.date name="effectiveFrom" label="Effective from" wire:model="effectiveFrom" help="Leave empty for today." />
                    <x-alt.field.input name="moveReason" label="Reason" wire:model="moveReason" help="Kept in the history. Do not include personal or health details." required />
                    <x-alt.field.input name="supportingReference" label="Supporting reference" wire:model="supportingReference" help="For example the decision or letter number." />
                    <x-alt.button type="submit" icon="repeat">Change the district</x-alt.button>
                </form>
            </x-alt.card>
            @include('registry::partials.correct', ['active' => $school->isActive(), 'label' => $school->name])
        </div>
    </div>
</div>

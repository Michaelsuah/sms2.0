<div>
    <x-alt.page-header :title="$district->name" :description="'District code '.$district->code.' (permanent), '.$district->county->name.' County'"
        :breadcrumbs="[['Counties', route('platform.registry.counties')], [$district->county->name, route('platform.registry.county', ['county' => $district->county->code])], [$district->name, null]]" />
    @include('registry::partials.messages')
    <p class="mb-4">@include('registry::partials.status', ['status' => $district->status])</p>
    @if ($nearLimit)
        <x-alt.alert type="warning" title="This district is close to the 999-school limit" class="mb-4">{{ $issued }} of {{ $max }} school codes are used.</x-alt.alert>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section>
                <h2 class="mb-2 text-xl font-semibold">Schools in this district today</h2>
                <p class="mb-2 text-sm text-ink-muted">The current administrative district (D-39). It can differ from the district in the school code.</p>
                @if ($current->isEmpty())
                    <x-alt.empty-state title="No schools assigned to this district" icon="school" />
                @else
                    <ul class="divide-y divide-line rounded-card border border-line bg-surface">
                        @foreach ($current as $s)
                            <li class="flex items-center justify-between gap-3 p-3"><a class="alt-link" href="{{ route('platform.registry.school', ['schoolCode' => $s->code]) }}"><span class="font-mono">{{ $s->code }}</span> {{ $s->name }}</a>@include('registry::partials.status', ['status' => $s->status])</li>
                        @endforeach
                    </ul>
                @endif
            </section>
            <section>
                <h2 class="mb-2 text-xl font-semibold">Schools registered here ({{ $issued }} of {{ $max }} codes used)</h2>
                <p class="mb-2 text-sm text-ink-muted">Schools whose permanent code starts with {{ $district->code }}.</p>
                @if ($registered->isEmpty())
                    <x-alt.empty-state title="No schools registered yet" description="Register the first school of this district." icon="school" />
                @else
                    <ul class="divide-y divide-line rounded-card border border-line bg-surface">
                        @foreach ($registered as $s)
                            <li class="flex items-center justify-between gap-3 p-3"><a class="alt-link" href="{{ route('platform.registry.school', ['schoolCode' => $s->code]) }}"><span class="font-mono">{{ $s->code }}</span> {{ $s->name }}</a>@include('registry::partials.status', ['status' => $s->status])</li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
        <div class="space-y-6">
            <x-alt.card title="Register a school" description="The code is the district code followed by the next school number. The onboarding profile is completed in School Onboarding.">
                <form wire:submit="addSchool" class="space-y-3">
                    <x-alt.field.input name="schoolName" label="Official school name" wire:model="schoolName" required />
                    <x-alt.button type="submit" icon="plus" :disabled="! $district->isActive()">Register the school</x-alt.button>
                </form>
            </x-alt.card>
            @include('registry::partials.correct', ['active' => $district->isActive(), 'label' => $district->name])
        </div>
    </div>
</div>

<div>
    <x-alt.page-header title="Counties" description="Education counties and their permanent 2-digit codes (§8.5). Codes are generated in the order counties are added." />
    @include('registry::partials.messages')

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <div class="grid gap-3 sm:grid-cols-2">
                <x-alt.field.input name="search" label="Find a county by name or code" wire:model.live.debounce.400ms="search" />
                <x-alt.field.select name="status" label="Status" wire:model.live="status" :options="['active' => 'Active', 'inactive' => 'Inactive']" placeholder="Any status" />
            </div>
            @if ($counties->isEmpty())
                <x-alt.empty-state title="No counties yet" description="Add the first county, or import the list AfroLandTech specifies with registries:import-counties." icon="map" />
            @else
                <div class="overflow-x-auto rounded-card border border-line bg-surface">
                    <table class="w-full border-collapse text-sm">
                        <caption class="sr-only">Counties</caption>
                        <thead><tr class="border-b-2 border-line-strong bg-neutral-bg text-left"><th scope="col" class="p-3">Code</th><th scope="col" class="p-3">County</th><th scope="col" class="p-3">Districts</th><th scope="col" class="p-3">Status</th></tr></thead>
                        <tbody>
                        @foreach ($counties as $c)
                            <tr class="border-b border-line" wire:key="county-{{ $c->id }}">
                                <td class="p-3 font-mono">{{ $c->code }}</td>
                                <td class="p-3"><a class="alt-link" href="{{ route('platform.registry.county', ['county' => $c->code]) }}">{{ $c->name }}</a></td>
                                <td class="p-3">{{ $c->districts_count }} of 99</td>
                                <td class="p-3">@include('registry::partials.status', ['status' => $c->status])</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        <x-alt.card title="Add a county" description="{{ $count }} of {{ $max }} county codes used. The next code is generated automatically; you only type the name.">
            <form wire:submit="add" class="space-y-3">
                <x-alt.field.input name="name" label="County name" wire:model="name" required />
                <x-alt.button type="submit" icon="plus">Add the county</x-alt.button>
            </form>
        </x-alt.card>
    </div>
</div>

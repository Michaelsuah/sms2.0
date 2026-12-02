<div>
    <x-alt.page-header title="Districts" description="Education districts and their permanent 5-digit codes (county code + district number, §8.5). Add a district on its county's page." />
    @include('registry::partials.messages')
    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <x-alt.field.input name="search" label="Find by name or code" wire:model.live.debounce.400ms="search" />
        <x-alt.field.select name="county" label="County" wire:model.live="county" :options="$counties" placeholder="All counties" />
        <x-alt.field.select name="status" label="Status" wire:model.live="status" :options="['active' => 'Active', 'inactive' => 'Inactive']" placeholder="Any status" />
    </div>
    @if ($districts->isEmpty())
        <x-alt.empty-state title="No districts found" description="Change the filters, or add a district on a county's page." icon="map" />
    @else
        <div class="overflow-x-auto rounded-card border border-line bg-surface">
            <table class="w-full border-collapse text-sm">
                <caption class="sr-only">Districts</caption>
                <thead><tr class="border-b-2 border-line-strong bg-neutral-bg text-left"><th scope="col" class="p-3">Code</th><th scope="col" class="p-3">District</th><th scope="col" class="p-3">County</th><th scope="col" class="p-3">Schools registered</th><th scope="col" class="p-3">Status</th></tr></thead>
                <tbody>
                @foreach ($districts as $d)
                    <tr class="border-b border-line" wire:key="d-{{ $d->id }}">
                        <td class="p-3 font-mono">{{ $d->code }}</td>
                        <td class="p-3"><a class="alt-link" href="{{ route('platform.registry.district', ['district' => $d->code]) }}">{{ $d->name }}</a></td>
                        <td class="p-3">{{ $d->county->code }} {{ $d->county->name }}</td>
                        <td class="p-3">{{ $d->registered_schools_count }}</td>
                        <td class="p-3">@include('registry::partials.status', ['status' => $d->status])</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

<div>
    <x-alt.page-header :title="$county->name.' County'" :description="'County code '.$county->code.' (permanent)'"
        :breadcrumbs="[['Counties', route('platform.registry.counties')], [$county->name, null]]" />
    @include('registry::partials.messages')
    <p class="mb-4">@include('registry::partials.status', ['status' => $county->status])</p>

    @if ($nearLimit)
        <x-alt.alert type="warning" title="This county is close to the 99-district limit" class="mb-4">
            {{ $issued }} of {{ $max }} district codes are used. A county can never have more than 99 districts (D-52); the 100th is refused.
        </x-alt.alert>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <h2 class="text-xl font-semibold">Districts ({{ $issued }} of {{ $max }} codes used)</h2>
            @if ($districts->isEmpty())
                <x-alt.empty-state title="No districts yet" description="Add the first district of this county." icon="map" />
            @else
                <div class="overflow-x-auto rounded-card border border-line bg-surface">
                    <table class="w-full border-collapse text-sm">
                        <caption class="sr-only">Districts of {{ $county->name }}</caption>
                        <thead><tr class="border-b-2 border-line-strong bg-neutral-bg text-left"><th scope="col" class="p-3">Code</th><th scope="col" class="p-3">District</th><th scope="col" class="p-3">Schools registered</th><th scope="col" class="p-3">Status</th></tr></thead>
                        <tbody>
                        @foreach ($districts as $d)
                            <tr class="border-b border-line" wire:key="district-{{ $d->id }}">
                                <td class="p-3 font-mono">{{ $d->code }}</td>
                                <td class="p-3"><a class="alt-link" href="{{ route('platform.registry.district', ['district' => $d->code]) }}">{{ $d->name }}</a></td>
                                <td class="p-3">{{ $d->registered_schools_count }}</td>
                                <td class="p-3">@include('registry::partials.status', ['status' => $d->status])</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        <div class="space-y-6">
            <x-alt.card title="Add a district" description="The code is the county code followed by the next district number. At most 99 districts per county (D-52).">
                <form wire:submit="addDistrict" class="space-y-3">
                    <x-alt.field.input name="districtName" label="District name" wire:model="districtName" required />
                    <x-alt.button type="submit" icon="plus" :disabled="! $county->isActive()">Add the district</x-alt.button>
                </form>
            </x-alt.card>
            @include('registry::partials.correct', ['active' => $county->isActive(), 'label' => $county->name.' County'])
        </div>
    </div>
</div>

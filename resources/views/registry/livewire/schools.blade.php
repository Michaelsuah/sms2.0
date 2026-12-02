<div>
    <x-alt.page-header title="Schools" description="The school registry: permanent 8-digit codes (§8.5) with each school's current administrative district (D-39). Register a school on its district's page." />
    @include('registry::partials.messages')
    <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <x-alt.field.input name="search" label="Find by name or code" wire:model.live.debounce.400ms="search" />
        <x-alt.field.select name="county" label="County" wire:model.live="county" :options="$counties" placeholder="All counties" />
        <x-alt.field.select name="district" label="Current district" wire:model.live="district" :options="$districts" placeholder="All districts" />
        <x-alt.field.select name="status" label="Status" wire:model.live="status" :options="['active' => 'Active', 'inactive' => 'Inactive']" placeholder="Any status" />
    </div>
    @if ($schools->isEmpty())
        <x-alt.empty-state title="No schools found" description="Change the filters, or register a school on its district's page." icon="school" />
    @else
        <div class="overflow-x-auto rounded-card border border-line bg-surface">
            <table class="w-full border-collapse text-sm">
                <caption class="sr-only">Schools</caption>
                <thead><tr class="border-b-2 border-line-strong bg-neutral-bg text-left"><th scope="col" class="p-3">Code</th><th scope="col" class="p-3">School</th><th scope="col" class="p-3">Current district</th><th scope="col" class="p-3">County</th><th scope="col" class="p-3">Status</th></tr></thead>
                <tbody>
                @foreach ($schools as $s)
                    <tr class="border-b border-line" wire:key="s-{{ $s->code }}">
                        <td class="p-3 font-mono">{{ $s->code }}</td>
                        <td class="p-3"><a class="alt-link" href="{{ route('platform.registry.school', ['schoolCode' => $s->code]) }}">{{ $s->name }}</a></td>
                        <td class="p-3">{{ $s->district_code }} {{ $s->district_name }}</td>
                        <td class="p-3 font-mono">{{ $s->county_code }}</td>
                        <td class="p-3">@include('registry::partials.status', ['status' => $s->status])</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

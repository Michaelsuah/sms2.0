{{-- Map and list filters (§8.8.1). The same values drive the list (server) and the map request (browser). --}}
@props(['options', 'clearUrl'])
<form class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4" role="search" aria-label="Filter schools" wire:submit.prevent>
    <x-alt.field.input name="q" label="Search by name or code" wire:model.live.debounce.400ms="q" autocomplete="off" />
    <x-alt.field.select name="county" label="County" :options="$options['county']" placeholder="All counties" wire:model.live="county" />
    <x-alt.field.select name="district" label="District" :options="$options['district']" :placeholder="$options['district'] === [] ? 'Choose a county first' : 'All districts'" wire:model.live="district" />
    <x-alt.field.select name="category" label="Category" :options="$options['category']" placeholder="All categories" wire:model.live="category" />
    <x-alt.field.select name="level" label="Education level" :options="$options['level']" placeholder="All levels" wire:model.live="level" />
    @isset($options['onboarding'])
        <x-alt.field.select name="onboarding" label="Onboarding status" :options="$options['onboarding']" placeholder="Any" wire:model.live="onboarding" />
        <x-alt.field.select name="tenant_status" label="School status" :options="$options['tenant_status']" placeholder="Any" wire:model.live="tenant_status" />
        <x-alt.field.select name="verification" label="Location status" :options="$options['verification']" placeholder="Any" wire:model.live="verification" />
    @endisset
    <div class="flex items-end">{{-- A plain link to the page without filters: a view, not a Livewire action. --}}<x-alt.button variant="ghost" :href="$clearUrl">Clear filters</x-alt.button></div>
</form>

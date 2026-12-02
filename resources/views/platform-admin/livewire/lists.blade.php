<div>
    <x-alt.page-header title="School categories and levels" description="Lists offered on onboarding records and school profiles (§8.5). Entries are never deleted: switch one off to stop offering it." />
    @include('platform-admin::partials.messages')
    <div class="grid gap-4 lg:grid-cols-2">
        @foreach (['category' => [$categories, 'newCategory', 'addCategory', 'Categories', 'For example: Community'], 'level' => [$levels, 'newLevel', 'addLevel', 'Levels', 'For example: Kindergarten']] as $list => [$entries, $property, $action, $title, $example])
            <x-alt.card :title="$title">
                <ul class="mb-4 flex flex-col gap-2" data-list="{{ $list }}">
                    @foreach ($entries as $entry)
                        <li class="flex items-center justify-between gap-2 rounded-control border border-line p-2" wire:key="{{ $list }}-{{ $entry->id }}">
                            <span>{{ $entry->name }} <x-alt.badge :status="$entry->is_active ? 'success' : 'neutral'">{{ $entry->is_active ? 'Offered' : 'Switched off' }}</x-alt.badge></span>
                            <x-alt.button size="sm" variant="secondary" wire:click="toggle('{{ $list }}', '{{ $entry->id }}')">{{ $entry->is_active ? 'Switch off' : 'Offer again' }}</x-alt.button>
                        </li>
                    @endforeach
                </ul>
                <form wire:submit="{{ $action }}" class="flex flex-col gap-2 sm:flex-row sm:items-end" novalidate>
                    <div class="flex-1"><x-alt.field.input :name="$property" :label="'Add to '.strtolower($title)" wire:model="{{ $property }}" :help="$example" /></div>
                    <x-alt.button type="submit" icon="plus">Add</x-alt.button>
                </form>
            </x-alt.card>
        @endforeach
    </div>
</div>

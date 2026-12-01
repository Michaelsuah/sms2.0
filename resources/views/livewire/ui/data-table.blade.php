{{-- View of App\Livewire\Ui\DataTable (Prompt 09, §30.1 tables, §30.3, §30.5). Data arrives display-ready from the
     component; this view queries nothing. Rows: arrow keys / Home / End move between rows (roving tabindex). --}}
@php
    $ids = collect($rows->items())->pluck('id')->map(fn ($id) => (string) $id)->all();
    $selectable = $bulkActions !== [];
    $plural = \Illuminate\Support\Str::plural($recordName);
@endphp
<div class="space-y-4" data-table="{{ $recordName }}">
    {{-- Search, filters, page size --}}
    <div class="flex flex-col gap-3 md:flex-row md:flex-wrap md:items-end" data-print="hide">
        <div class="md:w-80">
            <label for="{{ $this->getId() }}-search" class="mb-1 block text-base font-semibold text-ink">Search {{ $plural }}</label>
            <div class="relative">
                <x-alt.icon name="search" class="pointer-events-none absolute left-3 top-3 text-ink-muted" />
                <input id="{{ $this->getId() }}-search" type="search" wire:model.live.debounce.400ms="search" maxlength="100" autocomplete="off"
                       class="alt-control pl-10" placeholder="Type a name or code" data-table-search>
            </div>
        </div>
        @foreach ($filterDefinitions as $filter)
            <div class="md:w-56">
                <label for="{{ $this->getId() }}-filter-{{ $filter->key }}" class="mb-1 block text-base font-semibold text-ink">{{ $filter->label }}</label>
                <select id="{{ $this->getId() }}-filter-{{ $filter->key }}" wire:model.live="filters.{{ $filter->key }}" class="alt-control">
                    <option value="">{{ $filter->allLabel }}</option>
                    @foreach ($filter->options as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach
                </select>
            </div>
        @endforeach
        @php($sortable = collect($columns)->filter(fn ($c) => $c->sortable))
        @if ($sortable->isNotEmpty())
            {{-- Phones have no column headers (cards): sorting is a select there (§30.1 responsive tables). --}}
            <div class="md:hidden">
                <label for="{{ $this->getId() }}-sort" class="mb-1 block text-base font-semibold text-ink">Sort by</label>
                <select id="{{ $this->getId() }}-sort" wire:model.live="sortChoice" class="alt-control" data-table-sort-select>
                    <option value="">Default order</option>
                    @foreach ($sortable as $column)
                        <option value="{{ $column->key }}:asc">{{ $column->label }} ({{ $column->type === 'number' ? 'lowest first' : 'A to Z' }})</option>
                        <option value="{{ $column->key }}:desc">{{ $column->label }} ({{ $column->type === 'number' ? 'highest first' : 'Z to A' }})</option>
                    @endforeach
                </select>
            </div>
        @endif
        <div class="md:w-36">
            <label for="{{ $this->getId() }}-per-page" class="mb-1 block text-base font-semibold text-ink">Rows per page</label>
            <select id="{{ $this->getId() }}-per-page" wire:model.live="perPage" class="alt-control">
                @foreach (\App\Livewire\Ui\DataTable::PER_PAGE_OPTIONS as $n)<option value="{{ $n }}">{{ $n }}</option>@endforeach
            </select>
        </div>
        @if ($filtering)
            <x-alt.button variant="ghost" icon="x" wire:click="clearFilters">Clear search and filters</x-alt.button>
        @endif
    </div>

    {{-- Bulk actions: shown once something is selected --}}
    @if ($selectable && $selected !== [])
        <div class="flex flex-wrap items-center gap-3 rounded-control border-2 border-brand-200 bg-brand-50 p-3" role="region" aria-label="Actions for selected {{ $plural }}" data-bulk-bar data-print="hide">
            <p class="font-semibold text-ink" aria-live="polite">{{ count($selected) }} {{ \Illuminate\Support\Str::plural($recordName, count($selected)) }} selected</p>
            @foreach ($bulkActions as $action)
                @if ($action->confirm)
                    <x-alt.confirm :action="'runBulk'" :args="[$action->key]" :title="$action->label.'?'" :text="$action->confirm" :danger="$action->danger" size="sm">{{ $action->label }}</x-alt.confirm>
                @else
                    <x-alt.button size="sm" variant="secondary" wire:click="runBulk('{{ $action->key }}')">{{ $action->label }}</x-alt.button>
                @endif
            @endforeach
            <x-alt.button size="sm" variant="ghost" wire:click="clearSelection">Clear selection</x-alt.button>
        </div>
    @endif

    <div wire:loading.delay class="text-sm text-ink-muted" role="status">Loading…</div>

    @if ($rows->isEmpty())
        @if ($filtering)
            <x-alt.empty-state icon="search" title="No {{ $plural }} match your search" description="Check the spelling, or clear the search and filters to see every {{ $recordName }}.">
                <x-alt.button variant="secondary" wire:click="clearFilters">Clear search and filters</x-alt.button>
            </x-alt.empty-state>
        @else
            <x-alt.empty-state :title="$empty['title']" :description="$empty['description'] ?? null">
                @if (! empty($empty['action']))<x-alt.button :href="$empty['action'][1]" icon="plus">{{ $empty['action'][0] }}</x-alt.button>@endif
            </x-alt.empty-state>
        @endif
    @else
        {{-- Table from md up --}}
        <div class="hidden overflow-x-auto rounded-card border border-line bg-surface shadow-card md:block" x-data="altTableKeys" x-on:keydown="key($event)">
            <table class="min-w-full divide-y divide-line text-left text-base">
                <caption class="sr-only">{{ $tableLabel }}@if ($sortColumn), sorted by {{ collect($columns)->firstWhere('key', $sortColumn)?->label }} {{ $sortDesc ? 'descending' : 'ascending' }}@endif</caption>
                <thead class="bg-neutral-bg">
                    <tr>
                        @if ($selectable)
                            <th scope="col" class="w-12 px-4 py-3">
                                <input type="checkbox" class="size-5 rounded border-2 border-line-strong accent-brand-700" aria-label="Select all {{ $plural }} on this page"
                                       @checked($ids !== [] && array_diff($ids, $selected) === [])
                                       wire:click="togglePage">
                            </th>
                        @endif
                        @foreach ($columns as $column)
                            @php($sorted = $sortColumn === $column->key)
                            <th scope="col" class="px-4 py-3 text-sm font-semibold text-ink {{ $column->type === 'number' ? 'text-right' : '' }}"
                                @if ($column->sortable) aria-sort="{{ $sorted ? ($sortDesc ? 'descending' : 'ascending') : 'none' }}" @endif>
                                @if ($column->sortable)
                                    <button type="button" wire:click="sort('{{ $column->key }}')" class="inline-flex min-h-touch items-center gap-1 font-semibold hover:text-brand-800" data-sort="{{ $column->key }}">
                                        <span>{{ $column->label }}</span>
                                        <x-alt.icon :name="$sorted ? ($sortDesc ? 'arrow-down' : 'arrow-up') : 'arrow-up-down'" size="1rem" />
                                        <span class="sr-only">{{ $sorted ? '' : ', sort' }}</span>
                                    </button>
                                @else
                                    {{ $column->label }}
                                @endif
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($rows as $row)
                        <tr wire:key="row-{{ $row['id'] }}" data-table-row tabindex="{{ $loop->first ? '0' : '-1' }}" class="hover:bg-neutral-bg focus-visible:bg-brand-50">
                            @if ($selectable)
                                <td class="px-4 py-2">
                                    <input type="checkbox" wire:model.live="selected" value="{{ $row['id'] }}" class="size-5 rounded border-2 border-line-strong accent-brand-700"
                                           aria-label="Select {{ $row[$primary->key] ?? $row['id'] }}">
                                </td>
                            @endif
                            @foreach ($columns as $column)
                                @php($value = $row[$column->key] ?? '')
                                @if ($column === $primary)
                                    <th scope="row" class="px-4 py-2 font-semibold text-ink">
                                        @if (\App\View\SafeUrl::href($row['url'] ?? null))<a href="{{ \App\View\SafeUrl::href($row['url']) }}" class="alt-link">{{ $value }}</a>@else{{ $value }}@endif
                                    </th>
                                @else
                                    <td class="px-4 py-2 {{ $column->type === 'number' ? 'text-right tabular-nums' : '' }}">
                                        @if ($column->type === 'status' && is_array($value))
                                            <x-alt.badge :status="$value['status'] ?? 'neutral'">{{ $value['text'] ?? '' }}</x-alt.badge>
                                        @else
                                            {{ $value }}
                                        @endif
                                    </td>
                                @endif
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- Cards below md (§30.1 "responsive card view on phones") --}}
        <ul class="space-y-3 md:hidden" aria-label="{{ $tableLabel }}" data-table-cards>
            @foreach ($rows as $row)
                <li wire:key="card-{{ $row['id'] }}" class="rounded-card border border-line bg-surface p-4 shadow-card">
                    <div class="flex items-start gap-3">
                        @if ($selectable)
                            <input type="checkbox" wire:model.live="selected" value="{{ $row['id'] }}" class="mt-1 size-6 rounded border-2 border-line-strong accent-brand-700"
                                   aria-label="Select {{ $row[$primary->key] ?? $row['id'] }}">
                        @endif
                        <div class="min-w-0 flex-1">
                            <p class="text-lg font-semibold text-ink">
                                @if (\App\View\SafeUrl::href($row['url'] ?? null))<a href="{{ \App\View\SafeUrl::href($row['url']) }}" class="alt-link">{{ $row[$primary->key] ?? '' }}</a>@else{{ $row[$primary->key] ?? '' }}@endif
                            </p>
                            <dl class="mt-2 grid grid-cols-1 gap-1 text-base">
                                @foreach ($columns as $column)
                                    @continue($column === $primary)
                                    @php($value = $row[$column->key] ?? '')
                                    <div class="flex flex-wrap justify-between gap-2">
                                        <dt class="text-ink-muted">{{ $column->label }}</dt>
                                        <dd class="font-medium text-ink">
                                            @if ($column->type === 'status' && is_array($value))<x-alt.badge :status="$value['status'] ?? 'neutral'">{{ $value['text'] ?? '' }}</x-alt.badge>@else{{ $value }}@endif
                                        </dd>
                                    </div>
                                @endforeach
                            </dl>
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>

        {{ $rows->links('components.alt.pagination', ['livewire' => true]) }}
    @endif
</div>

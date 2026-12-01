{{-- Tabs (WAI-ARIA tabs, arrow keys / Home / End). tabs: list of labels. Put one <x-alt.tab-panel :index="n"> per tab
     in the slot. Use tabs for views of the same record, not for steps of a task (use the stepper). --}}
@props(['tabs' => [], 'label' => 'Sections', 'selected' => 0, 'id'])
{{-- id is required (code review S7): two tab sets on one page must never share element ids. --}}
<div id="{{ $id }}" x-data="altTabs({ selected: {{ (int) $selected }} })" {{ $attributes }}>
    <div role="tablist" aria-label="{{ $label }}" class="flex gap-1 overflow-x-auto border-b-2 border-line" x-on:keydown="key($event)">
        @foreach ($tabs as $i => $tab)
            <button type="button" role="tab" id="{{ $id }}-tab-{{ $i }}" aria-controls="{{ $id }}-panel-{{ $i }}"
                    x-bind:aria-selected="selected === {{ $i }} ? 'true' : 'false'" x-bind:tabindex="selected === {{ $i }} ? 0 : -1"
                    x-on:click="select({{ $i }})" aria-selected="{{ $i === (int) $selected ? 'true' : 'false' }}"
                    class="-mb-0.5 min-h-touch whitespace-nowrap border-b-4 px-4 py-2 text-base font-semibold text-ink-muted aria-selected:border-brand-700 aria-selected:text-brand-800 border-transparent hover:text-ink">{{ $tab }}</button>
        @endforeach
    </div>
    <div class="pt-4">{{ $slot }}</div>
</div>

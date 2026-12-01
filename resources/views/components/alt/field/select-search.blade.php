{{-- Searchable select for long lists (§30.3), an ARIA combobox. options: [value => label]. The chosen value is posted
     in a hidden input named $name; in Livewire bind it with wire:model on this component (it is forwarded to the
     hidden input, which dispatches "input" when the choice changes). Type to filter; arrow keys and Enter choose. --}}
@props(['name', 'label', 'options' => [], 'help' => null, 'required' => false, 'id' => null, 'selected' => null, 'placeholder' => 'Type to search'])
@php
    $id ??= str_replace(['.', '[', ']'], ['-', '-', ''], $name);
    $errorKey = $attributes->wire('model')->value() ?: $name;
    $invalid = $errors->has($errorKey);
    $describedBy = trim(($help ? "{$id}-help " : '').($invalid ? "{$id}-error" : ''));
    $list = collect($options)->map(fn ($text, $value) => ['value' => (string) $value, 'label' => (string) $text])->values()->all();
@endphp
<x-alt.field :id="$id" :label="$label" :help="$help" :error-key="$errorKey" :required="$required">
    <div class="relative" x-data="altCombobox({ options: @js($list), value: @js($selected === null ? null : (string) $selected), name: @js($name) })"
         x-on:click.outside="close()" data-select-search="{{ $name }}">
        <input type="hidden" name="{{ $name }}" x-bind:value="value" x-init="$watch('value', () => $el.dispatchEvent(new Event('input', { bubbles: true })))" {{ $attributes->whereStartsWith('wire:model') }}>
        <input id="{{ $id }}" type="text" role="combobox" autocomplete="off" placeholder="{{ $placeholder }}"
               aria-autocomplete="list" aria-controls="{{ $id }}-listbox" x-bind:aria-expanded="open ? 'true' : 'false'" aria-expanded="false"
               x-bind:aria-activedescendant="open && filtered.length ? optionId(active) : null"
               @if ($required) aria-required="true" @endif @if ($invalid) aria-invalid="true" @endif @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
               x-model="query" x-on:focus="show()" x-on:input="show(); active = 0"
               x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)"
               x-on:keydown.enter.prevent="chooseActive()" x-on:keydown.escape="close()" x-on:keydown.tab="close()"
               {{ $attributes->whereDoesntStartWith('wire:model')->merge(['class' => 'alt-control pr-10']) }}>
        <x-alt.icon name="search" class="pointer-events-none absolute right-3 top-3 text-ink-muted" />
        <ul id="{{ $id }}-listbox" role="listbox" x-ref="listbox" x-show="open" x-cloak aria-label="{{ $label }}"
            class="absolute z-30 mt-1 max-h-64 w-full overflow-y-auto rounded-control border-2 border-line-strong bg-surface py-1 shadow-overlay">
            <template x-for="(option, index) in filtered" x-bind:key="option.value">
                <li role="option" x-bind:id="optionId(index)" x-bind:data-index="index" x-bind:aria-selected="String(option.value) === String(value) ? 'true' : 'false'"
                    x-on:mousedown.prevent="choose(option)" x-on:mousemove="active = index"
                    x-bind:class="index === active ? 'bg-brand-50 text-brand-900' : 'text-ink'"
                    class="flex min-h-touch cursor-pointer items-center justify-between gap-2 px-3 py-2 text-base">
                    <span x-text="option.label"></span>
                    <x-alt.icon name="check" x-show="String(option.value) === String(value)" />
                </li>
            </template>
            <li x-show="filtered.length === 0" class="px-3 py-2 text-base text-ink-muted" role="presentation">No match. Check the spelling.</li>
        </ul>
    </div>
</x-alt.field>

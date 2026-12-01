{{-- Dropdown (disclosure pattern, not an ARIA menu; Alpine: toggle, Escape, click outside, focus returns to the trigger). Slot: <x-alt.dropdown-item>s.
     The trigger is a button whose text says what the menu is for. --}}
@props(['label', 'icon' => 'chevron-down', 'align' => 'right', 'triggerClass' => ''])
<div class="relative" x-data="{ open: false }" x-on:keydown.escape.prevent.stop="open = false; $refs.trigger.focus()" x-on:click.outside="open = false" {{ $attributes }}>
    <button type="button" x-ref="trigger" x-on:click="open = ! open" x-bind:aria-expanded="open ? 'true' : 'false'" aria-expanded="false"
            class="inline-flex min-h-touch items-center gap-2 rounded-control border-2 border-line-strong bg-surface px-3 py-2 text-base font-semibold text-ink hover:bg-neutral-bg {{ $triggerClass }}">
        @isset($trigger){{ $trigger }}@else<span>{{ $label }}</span>@endisset<x-alt.icon :name="$icon" />
    </button>
    <div x-show="open" x-cloak x-transition.opacity
         class="absolute z-40 mt-2 w-60 rounded-card border border-line bg-surface py-1 shadow-overlay {{ $align === 'left' ? 'left-0' : 'right-0' }}">
        {{ $slot }}
    </div>
</div>
